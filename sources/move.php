<?php
declare(strict_types=1);

// Live moves need tagged UIDPLUS results and conditional STORE, unavailable in ext-imap.
final class StorageRejected extends RuntimeException {}

function uidNumber(string $value): int
{
    check((string)(int)$value === $value && (int)$value > 0 && (int)$value <= 4294967295,
        'Invalid IMAP UID metadata');
    return (int)$value;
}

function sequenceNumber(string $value): int
{
    check((string)(int)$value === $value && (int)$value > 0, 'Unsupported modification sequence');
    return (int)$value;
}

final class MoveConnection
{
    private $stream;
    private int $serial = 0;
    private int $validity = 0;

    public function __construct(array $account)
    {
        $host = $account['host'];
        $context = stream_context_create(['ssl' => [
            'verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host,
            'allow_self_signed' => false, 'crypto_method' => STREAM_CRYPTO_METHOD_TLS_CLIENT,
        ]]);
        $this->stream = @stream_socket_client("tcp://$host:" . $account['port'], $errno, $error,
            20, STREAM_CLIENT_CONNECT, $context);
        check((bool)$this->stream, 'Move connection failed');
        stream_set_timeout($this->stream, 30);
        if ($account['scheme'] === 'imap') {
            $this->greeting();
            check(in_array('STARTTLS', $this->capabilities(), true), 'STARTTLS unavailable');
            $this->command('STARTTLS');
        }
        check(@stream_socket_enable_crypto($this->stream, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) === true,
            'Move TLS validation failed');
        if ($account['scheme'] === 'imaps') {
            $this->greeting();
        }
        $this->command('LOGIN ' . self::quote($account['user']) . ' ' . self::quote($account['password']));
        $caps = $this->capabilities();
        foreach (['UIDPLUS', 'CONDSTORE'] as $required) {
            check(in_array($required, $caps, true), "Safe move requires $required");
        }
    }

    private function greeting(): void
    {
        check(str_starts_with(strtoupper($this->line()), '* OK '), 'Invalid move greeting');
    }

    private function capabilities(): array
    {
        [$lines] = $this->command('CAPABILITY');
        foreach ($lines as $line) {
            if (str_starts_with(strtoupper($line), '* CAPABILITY ')) {
                return explode(' ', strtoupper($line));
            }
        }
        throw new Failure('Missing IMAP capabilities');
    }

    private static function quote(string $value): string
    {
        check(!preg_match('/[\x00-\x1f\x7f]/', $value), 'Invalid IMAP string');
        return '"' . addcslashes($value, "\\\"") . '"';
    }

    public function close(): void
    {
        // Drop the transport without CLOSE, EXPUNGE or a library close callback.
        fclose($this->stream);
    }

    private function line(): string
    {
        $line = fgets($this->stream, 8388608);
        check($line !== false && str_ends_with($line, "\r\n"), 'Move response interrupted or too long');
        return substr($line, 0, -2);
    }

    private function write(string $data): void
    {
        for ($offset = 0; $offset < strlen($data); $offset += $written) {
            $written = fwrite($this->stream, substr($data, $offset, 65536));
            check($written > 0, 'Move write interrupted');
        }
    }

    // Keep literal bytes outside the response parser, even when they resemble tags.
    private function command(string $command, ?string $send = null, bool $storage = false): array
    {
        $tag = 'R' . ++$this->serial;
        $this->write("$tag $command\r\n");
        $lines = $literals = [];
        $budget = 8388608;
        while (true) {
            $line = $this->line();
            $budget -= strlen($line);
            check($budget >= 0 && count($lines) < 10000 && strpbrk($line, "\r\0") === false,
                'Invalid or excessive IMAP response');
            if (str_starts_with($line, '+')) {
                check($send !== null, 'Unexpected IMAP continuation');
                $this->write($send);
                $this->write("\r\n");
                $send = null;
                continue;
            }
            if (preg_match('/\{(\d+)\}$/', $line, $m)) {
                check(preg_match('/^\* \d+ FETCH \(.*BODY\[(?:HEADER)?\] \{\d+\}$/i', $line) === 1,
                    'Unsupported move literal');
                check(!$literals && str_starts_with($command, 'UID FETCH '), 'Unexpected literal');
                $length = (int)$m[1];
                checkMessageSize($length, str_contains($command, '[HEADER]'));
                $bytes = '';
                while (strlen($bytes) < $length) {
                    $chunk = fread($this->stream, min(65536, $length - strlen($bytes)));
                    check($chunk !== false && $chunk !== '', 'Incomplete move literal');
                    $bytes .= $chunk;
                }
                $literals[count($lines)] = $bytes;
                $tail = $this->line();
                check(str_ends_with($tail, ')'), 'Unexpected literal suffix');
                $line .= $tail;
            }
            check(!preg_match('/^\* (BYE|NO|BAD)\b/i', $line), 'IMAP move session refused');
            check(!preg_match('/^\S+ OK \[(?:NOMODSEQ|MODIFIED)\b/i', $line)
                && (str_starts_with($command, 'EXAMINE ') || !preg_match('/^\S+ OK \[READ-ONLY\b/i', $line)),
                'Conflicting IMAP status');
            if (preg_match('/^\S+ OK \[UIDVALIDITY\b/i', $line)) {
                check(preg_match('/^\S+ OK \[UIDVALIDITY (\d+)\]/i', $line, $m) === 1, 'Invalid UIDVALIDITY');
                check($this->validity ? $this->validity === uidNumber($m[1]) : str_starts_with($line, '* '), 'UIDVALIDITY changed during move');
            }
            if (str_starts_with($line, "$tag ")) {
                if ($storage && preg_match("/^$tag (NO|BAD) /i", $line)) {
                    throw new StorageRejected();
                }
                check($send === null && preg_match("/^$tag OK /i", $line)
                    && !preg_match('/ OK \[MODIFIED\b/i', $line), 'IMAP move rejected or source changed');
                return [$lines, $line, $literals];
            }
            check(str_starts_with($line, '* '), 'Unexpected IMAP response');
            $lines[] = $line;
        }
    }

    public function select(string $name, bool $source, ?int $expected = null): array
    {
        $this->validity = 0;
        [$lines, $ok] = $this->command(($source ? 'SELECT ' : 'EXAMINE ') . self::quote($name) . ' (CONDSTORE)');
        $codes = [];
        foreach ($lines as $line) {
            if (preg_match('/^\* OK \[(UIDVALIDITY|UIDNEXT|HIGHESTMODSEQ) (\d+)\]/i', $line, $m)) {
                $key = strtoupper($m[1]);
                check(!isset($codes[$key]), 'Conflicting mailbox metadata');
                $codes[$key] = $key === 'HIGHESTMODSEQ' ? sequenceNumber($m[2]) : uidNumber($m[2]);
            }
        }
        $this->validity = $codes['UIDVALIDITY'] ?? 0;
        check($this->validity > 0 && ($expected === null || $this->validity === $expected),
            'Move UIDVALIDITY mismatch');
        check(($codes['UIDNEXT'] ?? 0) > 0, 'Missing UIDNEXT');
        check(!$source || (($codes['HIGHESTMODSEQ'] ?? 0) > 0 && preg_match('/^\S+ OK \[READ-WRITE\]/i', $ok)),
            'Move needs writable source with persistent CONDSTORE');
        return [$this->validity, $codes['UIDNEXT']];
    }

    public function search(string $criteria): array
    {
        [$lines] = $this->command("UID SEARCH $criteria");
        $ids = null;
        foreach ($lines as $line) {
            if (preg_match('/^\* SEARCH\b/i', $line)) {
                check(preg_match('/^\* SEARCH((?: [1-9]\d*)*)$/i', $line, $m)
                    && substr_count($line, ' ') <= 100001, 'Invalid or excessive search results');
                check($ids === null, 'Conflicting UID search');
                $ids = $m[1] === '' ? [] : array_map('uidNumber', explode(' ', trim($m[1])));
            }
        }
        check($ids !== null && count(array_unique($ids)) === count($ids), 'Invalid UID search');
        sort($ids, SORT_NUMERIC);
        return $ids;
    }

    // Consume every field once. Keywords inside FLAGS are never metadata.
    private static function fields(string $line): array
    {
        check(preg_match('/^\* [1-9]\d* FETCH \((.*)\)$/iD', $line, $match) === 1, 'Invalid FETCH');
        $rest = $match[1];
        $fields = [];
        while ($rest !== '') {
            check(preg_match('/^([A-Z0-9.\[\]]+) (\([^()]*\)|"[^"]*"|\d+|\{\d+\})(?: |$)/iD', $rest, $m)
                && count($fields) < 6, 'Unsupported FETCH data');
            $key = strtoupper($m[1]);
            check(!isset($fields[$key]), 'Duplicate FETCH field');
            $fields[$key] = $m[2];
            $rest = substr($rest, strlen($m[0]));
        }
        check(preg_match('/^\(([1-9]\d*)\)$/D', $fields['MODSEQ'] ?? '', $seq)
            && preg_match('/^\(([^()]*)\)$/D', $fields['FLAGS'] ?? '', $flags), 'Missing flags or MODSEQ');
        sequenceNumber($seq[1]);
        $fields['MODSEQ'] = $seq[1];
        $fields['FLAGS'] = $flags[1];
        return $fields;
    }

    public function fetch(int $uid, bool $header = false): array
    {
        $part = $header ? 'HEADER' : '';
        [$lines, , $literals] = $this->command("UID FETCH $uid (UID FLAGS MODSEQ INTERNALDATE RFC822.SIZE BODY.PEEK[$part])");
        check(count($literals) === 1, 'Expected one move literal');
        $index = array_key_first($literals);
        $line = $lines[$index];
        $raw = $literals[$index];
        $fields = self::fields($line);
        $size = uidNumber($fields['RFC822.SIZE'] ?? '');
        check(($fields['UID'] ?? '') === (string)$uid
            && preg_match('/^"([ 0-3]\d-[a-z]{3}-\d{4} \d\d:\d\d:\d\d [+-]\d{4})"$/iD',
                $fields['INTERNALDATE'] ?? '', $date)
            && ($fields["BODY[$part]"] ?? '') === '{' . strlen($raw) . '}'
            && ($header ? strlen($raw) <= $size : strlen($raw) === $size), 'Incomplete move metadata');
        $names = [];
        foreach (explode(' ', strtolower($fields['FLAGS'])) as $flag) {
            if ($flag === '' || $flag === '\\recent') {
                continue;
            }
            check(preg_match('/^\\\\?(?:[a-z0-9._$+-]+)$/D', $flag) === 1, 'Unsupported move flag');
            $names[] = $flag;
        }
        sort($names);
        return ['raw' => $raw, 'flags' => $names, 'seq' => $fields['MODSEQ'], 'date' => $date[1], 'size' => $size];
    }

    public function store(int $uid, string $target, array $message, bool $append, int $validity): int
    {
        $name = self::quote($target);
        if ($append) {
            $flags = implode(' ', $message['flags']);
            $length = strlen($message['raw']);
            [, $ok] = $this->command("APPEND $name ($flags) \"{$message['date']}\" {{$length}}",
                $message['raw'], true);
            $code = "APPENDUID $validity";
        } else {
            [, $ok] = $this->command("UID COPY $uid $name", null, true);
            $code = "COPYUID $validity $uid";
        }
        check(preg_match("/^\\S+ OK \\[$code ([1-9]\\d*)\\]/i", $ok, $m) === 1,
            'Missing or inconsistent destination UID mapping');
        return uidNumber($m[1]);
    }

    public function markDeleted(int $uid, string $seq): string
    {
        [$lines] = $this->command("UID STORE $uid (UNCHANGEDSINCE $seq) +FLAGS (\\Deleted)");
        $updated = null;
        foreach ($lines as $line) {
            if (preg_match('/^\* \d+ FETCH /i', $line)) {
                $fields = self::fields($line);
                check($updated === null && ($fields['UID'] ?? '') === (string)$uid
                    && in_array('\\deleted', explode(' ', strtolower($fields['FLAGS'])), true)
                    && sequenceNumber($fields['MODSEQ']) > sequenceNumber($seq), 'Conflicting STORE result');
                $updated = $fields['MODSEQ'];
            }
        }
        check($updated !== null, 'Unconfirmed deletion flag');
        return $updated;
    }

    public function remove(int $uid): void
    {
        $this->command("UID EXPUNGE $uid");
    }
}

function validatePending(array $p, int $last): void
{
    foreach (['source', 'validity', 'next'] as $key) {
        check(is_int($p[$key] ?? null) && $p[$key] > 0 && $p[$key] <= 4294967295, 'Invalid pending UID metadata');
    }
    check(is_string($p['seq'] ?? null), 'Invalid pending sequence');
    sequenceNumber($p['seq']);
    if (isset($p['marked'])) {
        check($p['removing'] && sequenceNumber($p['marked']) > sequenceNumber($p['seq']), 'Invalid removal sequence');
    }
    check($p['source'] > $last && is_string($p['target'] ?? null)
        && is_string($p['seq'] ?? null) && preg_match('/^[1-9]\d*$/D', $p['seq'])
        && is_int($p['dest'] ?? null) && $p['dest'] <= 4294967295 && ($p['dest'] === 0 || $p['dest'] >= $p['next'])
        && is_bool($p['removing'] ?? null) && (!$p['removing'] || $p['dest'])
        && is_bool($p['spam'] ?? null) && is_bool($p['junk'] ?? null), 'Invalid pending move');
    foreach (['original', 'expected'] as $key) {
        check(is_string($p[$key] ?? null) && preg_match('/^[a-f0-9]{64}$/D', $p[$key]), 'Invalid move fingerprint');
    }
}

final class MoveMailbox
{
    private MoveConnection $imap;
    private int $validity;
    private array $candidate;

    public function __construct(private array $account, private string $source)
    {
        $this->imap = new MoveConnection($account);
    }

    public function close(): void
    {
        $this->imap->close();
    }

    private function selectSource(): void
    {
        [$this->validity] = $this->imap->select($this->account['prefix'] . $this->source,
            true, $this->validity ?? null);
    }

    public function snapshot(): array
    {
        $this->selectSource();
        return [$this->validity, $this->imap->search('UNDELETED')];
    }

    private static function view(array $message, int $limit): string
    {
        $parts = preg_split('/\r\n\r\n|\n\n/', $message['raw'], 2);
        check(count($parts) === 2, 'Missing move message separator');
        return filterView($parts[0] . "\r\n\r\n",
            $message['size'] < $limit ? $parts[1] : 'OVERSIZE ' . $message['size']);
    }

    public function read(int $uid, int $limit): string
    {
        $message = $this->imap->fetch($uid, true);
        if ($message['size'] < $limit) {
            $message = $this->imap->fetch($uid);
        }
        check(!in_array('\\deleted', $message['flags'], true), 'Source pending deletion');
        $this->candidate = [$uid, $message['seq']];
        return self::view($message, $limit);
    }

    private static function fingerprint(array $message): string
    {
        $timestamp = strtotime(trim($message['date']));
        check($timestamp !== false, 'Invalid move date');
        return hash('sha256', serialize([$timestamp, $message['flags'], hash('sha256', $message['raw'])]));
    }

    public function move(int $uid, string $target, array $options, array $rules, callable $journal): void
    {
        $msg = $this->imap->fetch($uid);
        check($this->candidate === [$uid, $msg['seq']] && !in_array('\\deleted', $msg['flags'], true)
            && (firstMatch($rules, self::view($msg, $options['limit']))['target'] ?? null) === $target,
            'Move source changed after filtering');
        $original = self::fingerprint($msg);
        $spam = $target === $options['spam'];
        $junk = $target === $options['junk'];
        if ($spam) {
            $msg['raw'] = spamMessage($msg['raw']);
        }
        if ($junk && !in_array('$junk', $msg['flags'], true)) {
            $msg['flags'][] = '$junk';
            sort($msg['flags']);
        }
        $name = $this->account['prefix'] . $target;
        [$validity, $next] = $this->imap->select($name, false);
        $this->selectSource();
        $p = compact('target', 'original', 'spam', 'junk', 'validity', 'next') + [
            'source' => $uid, 'seq' => $msg['seq'], 'expected' => self::fingerprint($msg),
            'dest' => 0, 'removing' => false,
        ];
        $journal($p);
        try {
            $dest = $this->imap->store($uid, $name, $msg, $spam || $junk, $validity);
        } catch (StorageRejected $e) {
            // Only a definitive tagged refusal permits an automatic fresh attempt.
            $journal(null);
            throw new Failure('Move destination refused storage');
        }
        unset($msg);
        check($dest >= $next, 'Destination UID predates move');
        $p['dest'] = $dest;
        $journal($p);
        $this->resume($p, $options, $rules, $journal);
    }

    private function destination(array $p): void
    {
        $this->imap->select($this->account['prefix'] . $p['target'], false, $p['validity']);
        check(self::fingerprint($this->imap->fetch($p['dest'])) === $p['expected'],
            'Move destination verification failed');
        $this->selectSource();
    }

    public function resume(array $p, array $options, array $rules, callable $journal): void
    {
        $uid = $p['source'];
        check(in_array($p['target'], array_column($rules, 'target'), true)
            && $p['spam'] === ($options['spam'] === $p['target'])
            && $p['junk'] === ($options['junk'] === $p['target']), 'Pending move configuration changed');

        // Even a single identical new message could belong to another writer.
        check($p['dest'] > 0, 'Missing destination mapping requires manual review');
        $this->destination($p);
        $found = $this->imap->search("UID $uid");
        if (!$found) {
            check(isset($p['marked']), 'Source disappeared without confirmed STORE');
            return;
        }
        check($found === [$uid], 'Unexpected source search');
        $msg = $this->imap->fetch($uid);
        $deleted = in_array('\\deleted', $msg['flags'], true);
        $msg['flags'] = array_values(array_diff($msg['flags'], ['\\deleted']));
        check(self::fingerprint($msg) === $p['original']
            && (firstMatch($rules, self::view($msg, $options['limit']))['target'] ?? null) === $p['target'],
            'Move source changed');
        if (!$deleted) {
            check($msg['seq'] === $p['seq'], 'Source modification sequence changed');
            $p['removing'] = true;
            $journal($p);
            $p['marked'] = $this->imap->markDeleted($uid, $p['seq']);
            $journal($p);
        }
        unset($msg);
        check(isset($p['marked']), 'Unconfirmed deletion requires manual review');
        $this->destination($p);
        $current = $this->imap->fetch($uid);
        check($current['seq'] === $p['marked'] && in_array('\\deleted', $current['flags'], true),
            'Source deletion flag or sequence changed');
        $current['flags'] = array_values(array_diff($current['flags'], ['\\deleted']));
        check(self::fingerprint($current) === $p['original'], 'Source changed before UID EXPUNGE');
        $this->imap->remove($uid);
        check($this->imap->search("UID $uid") === [], 'Source removal unconfirmed');
        $this->destination($p);
    }
}
