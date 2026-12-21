<?php
/**
 * Seanox Roundup, IMAP Background Filter and Washer
 * Copyright (C) 2022 Seanox Software Solutions
 *
 * Licensed under the Apache License, Version 2.0 (the "License"); you may not
 * use this file except in compliance with the License. You may obtain a copy of
 * the License at
 *
 * http://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS, WITHOUT
 * WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied. See the
 * License for the specific language governing permissions and limitations under
 * the License.
 *
 * Modified for Roundup Plus phase 1. CLI only.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

final class Failure extends RuntimeException {}

function check(bool $ok, string $reason): void
{
    if (!$ok) {
        throw new Failure($reason);
    }
}

// Precedence climbing preserves PHP's single and double operator precedence.
final class Expression
{
    private const POWER = ['||' => 1, '&&' => 2, '|' => 3, '&' => 4];
    private array $tokens;
    private int $index = 0;

    public function __construct(string $text)
    {
        preg_match_all('/\w+|&&|\|\||\S/', strtoupper($text), $matches);
        $this->tokens = $matches[0];
        check(count($this->tokens) <= 1024, 'Expression too long');
    }

    public function matches(array $values): bool
    {
        $this->index = 0;
        $result = $this->parse($values, 1);
        check($this->index === count($this->tokens), 'Unexpected token');
        return $result;
    }

    private function parse(array $values, int $min): bool
    {
        $token = $this->tokens[$this->index++] ?? '';
        if ($token === '(') {
            $left = $this->parse($values, 1);
            check(($this->tokens[$this->index++] ?? '') === ')', 'Missing parenthesis');
        } elseif ($token === '!') {
            $left = !$this->parse($values, 5);
        } else {
            check(isset($values[$token]), 'Missing or unknown variable');
            $left = $values[$token];
        }
        while (($power = self::POWER[$this->tokens[$this->index] ?? ''] ?? 0) >= $min) {
            $operator = $this->tokens[$this->index++];
            $right = $this->parse($values, $power + 1);
            $left = $operator[0] === '&' ? ($left && $right) : ($left || $right);
        }
        return $left;
    }
}

function folder(string $path): string
{
    $path = trim(urldecode($path), '/');
    check($path !== '' && !preg_match('/[.{}\x00-\x1f\x7f]/', $path), 'Invalid folder');
    return preg_replace('~/+~', '.', $path);
}

function rules(string $text): array
{
    $text = preg_replace('/^[ \t]*#.*\n?/m', '', str_replace(["\r\n", "\r"], "\n", $text));
    $groups = [];
    foreach (preg_split('/\n\s*\n/', trim($text)) as $i => $section) {
        $lines = explode("\n", preg_replace('/[ \t]*\n[ \t]+/', '', trim($section)));
        check(preg_match('~^([\w-]+)\s+(/\S+)\s*>\s*(/\S+|NOTHING)$~i', array_shift($lines), $m) === 1,
            'Invalid filter statement');
        $alias = strtoupper($m[1]);
        $source = folder($m[2]);
        $target = strtoupper($m[3]) === 'NOTHING' ? null : folder($m[3]);
        check($target === null || strcasecmp($source, $target) !== 0, 'Self-copy forbidden');
        check(count($lines) >= 2, 'Missing pattern or expression');
        $expression = new Expression(array_pop($lines));
        $patterns = [];
        foreach ($lines as $line) {
            check(preg_match('/^(\w+)\s*:\s*(.+)$/', trim($line), $pair) === 1
                && @preg_match($pair[2], '') !== false, 'Invalid pattern');
            $patterns[strtoupper($pair[1])] = $pair[2];
        }
        $expression->matches(array_fill_keys(array_keys($patterns), false));
        $groups[$alias][$source][] = compact('patterns', 'expression', 'target') + ['id' => $i + 1];
    }
    return $groups;
}

function firstMatch(array $rules, string $message): ?array
{
    foreach ($rules as $rule) {
        $values = [];
        foreach ($rule['patterns'] as $name => $pattern) {
            $match = @preg_match($pattern, $message);
            check($match !== false, 'Pattern execution failed');
            $values[$name] = (bool)$match;
        }
        if ($rule['expression']->matches($values)) {
            return $rule;
        }
    }
    return null;
}

function checkMessageSize(int $bytes, bool $header = false): void
{
    $limit = ini_parse_quantity(ini_get('memory_limit'));
    check($bytes >= 0 && $bytes <= ($header ? 262144 : 33554432)
        && ($limit < 0 || $bytes <= intdiv($limit - memory_get_usage(true) - 4194304, 8)),
        'Message exceeds safe processing budget');
}

function message_decode_plain($message, $depth = 0, &$remaining = null) {
    $remaining ??= 512;
    check(--$remaining >= 0, 'Too many MIME parts');
    check($depth < 32, "MIME nesting too deep");

    checkMessageSize(strlen($message));
    $head = "";
    $body = "";

    $message = preg_replace("/(\r\n)|(\n\r)|[\r\n]/s", "\n", $message);

    $parts = preg_split("/\n[ \t]*\n/", $message, 2);
    check($parts !== false, 'Invalid MIME structure');
    if ($parts && count($parts) > 1) {
        $head = trim($parts[0]);
        $body = trim($parts[1]);
    } else $head = trim($message);

    $head = preg_replace("/[\r\n]+/s", "\n", $head);
    $head = preg_replace("/\n+\t+/s", " ", $head);
    $head = preg_replace("/[\x01-\x09\x0B-\x20]+/", " ", $head);
    $head = preg_replace("/^\s+/m", "", $head);
    $head = preg_replace("/\s+$/m", "", $head);
    $head = preg_replace("/[\r\n]+/s", "\r\n", $head);
    $head = trim($head);

    $body = trim($body);

    $boundary = preg_match("/^Content-Type:\s*multipart.*\bboundary\s*=\s*\"(.*?)\".*$/im", $head, $match) ? $match[1] : FALSE;
    if ($boundary) {
        check(strlen($boundary) <= 70, 'MIME boundary too long');
        $delimiter = preg_quote($boundary, "/");
        $body = preg_split("/(?:^|\n)--$delimiter--[ \t]*(?:\n|$)/", $body, 2)[0];
        $parts = preg_split("/(^|\n)--{$delimiter}[ \t]*\n/", $body, 514);
        check($parts !== false && count($parts) <= 513, 'Invalid or excessive MIME parts');
        if (count($parts) > 1) {
            $message = "";
            foreach ($parts as $part) {
                $part = trim($part);
                if (!$part)
                    continue;
                $message .= "\r\n\r\n--$boundary\r\n\r\n" . message_decode_plain($part, $depth + 1, $remaining);
            }
            return trim("$head\r\n\r\n" . trim($message));
        }
    }

    $type = preg_match("/^Content-Type:\s*([^\s\;]+).*$/im", $head, $match) ? trim($match[1]) : FALSE;
    $encoding = preg_match("/^Content-Transfer-Encoding:\s*(.*)\s*$/im", $head, $match) ? trim($match[1]) : FALSE;
    if ($encoding && preg_match("/BASE64/i", $encoding)) {
        if (!$type) {
            $body = "DATA UNKNOWN";
        } elseif (!preg_match("/^text\/.*$/i", $type)) {
            $body = "DATA " . strtoupper($type);
        } else {
            $decode = @base64_decode($body);
            if ($decode)
                $body = trim($decode);
        }
    }

    $decode = @quoted_printable_decode($body);
    if ($decode)
        $body = $decode;
    $body = preg_replace("/[\x01-\x20]+/", " ", $body);
    $body = trim($body);
    if ($boundary)
        $body = "--$boundary\n\n$body";
    $body = preg_replace("/\n/", "\r\n", $body);
    $body = trim($body);

    return trim("$head\r\n\r\n$body");
}

function account(string $line): array
{
    $parts = preg_split('/\s+/', trim($line), 3);
    check(!preg_match('/[\x00-\x1f\x7f]/', $line)
        && preg_match('~^imaps?://[a-z0-9.-]+(?::[0-9]{1,5})?(?:/[^?#]*)?$~iD', $parts[0]),
        'Use endpoint followed by separate credentials');
    $url = parse_url($parts[0]);
    $scheme = strtolower($url['scheme'] ?? '');
    $host = strtolower($url['host'] ?? '');
    check(in_array($scheme, ['imap', 'imaps'], true)
        && preg_match('/^[a-z0-9][a-z0-9.-]*$/', $host) === 1, 'Invalid IMAP endpoint');
    $port = $url['port'] ?? ($scheme === 'imaps' ? 993 : 143);
    check($port > 0, 'Invalid IMAP port');
    $security = $scheme === 'imaps' ? 'ssl' : 'tls';
    $prefix = trim($url['path'] ?? '', '/');
    $prefix = $prefix === '' ? '' : folder($prefix) . '.';
    $server = '{' . "$host:$port/imap/$security/validate-cert}" . $prefix;
    $user = $parts[1] ?? '';
    $password = $parts[2] ?? '';
    check($user !== '' && $password !== '', 'Missing account credentials');
    return compact('server', 'prefix', 'user', 'password', 'host', 'port', 'scheme');
}

// Some c-client operations report failures through the error stack only.
function request(string $operation, callable $call): mixed
{
    imap_errors();
    imap_alerts();
    $result = @$call();
    $errors = imap_errors();
    imap_alerts();
    // A successful open can retain a failed IPv6 attempt before IPv4 fallback.
    check($result !== false && (!$errors || $operation === 'open'), "IMAP $operation failed");
    return $result;
}

function spamMessage(string $raw): string
{
    check(preg_match('/\r\n\r\n|\n\n/', $raw, $match, PREG_OFFSET_CAPTURE) === 1,
        'Missing message separator');
    [$separator, $end] = $match[0];
    $eol = $separator === "\n\n" ? "\n" : "\r\n";
    check($end <= 262144, 'Header too large');
    $lines = [];
    $found = $skip = false;
    foreach (explode($eol, substr($raw, 0, $end)) as $line) {
        check(strpbrk($line, "\r\n") === false, 'Mixed header line endings');
        if (preg_match('/^X-Spam-Flag[ \t]*:/i', $line)) {
            if (!$found) {
                $lines[] = 'X-Spam-Flag: YES';
            }
            $found = $skip = true;
        } elseif (!$skip || !preg_match('/^[ \t]/', $line)) {
            $lines[] = $line;
            $skip = false;
        }
    }
    if (!$found) {
        $lines[] = 'X-Spam-Flag: YES';
    }
    return implode($eol, $lines) . substr($raw, $end);
}

final class Mailbox
{
    private $connection;
    private string $name;

    public function __construct(private array $account, string $source, bool $dry)
    {
        $this->name = $account['server'] . $source;
        $this->connection = request('open', fn() => imap_open($this->name,
            $account['user'], $account['password'], $dry ? OP_READONLY : 0, 1));
    }

    public function close(): void
    {
        request('close', fn() => imap_close($this->connection));
    }

    public function snapshot(): array
    {
        $c = $this->connection;
        $status = request('status', fn() => imap_status($c, $this->name, SA_UIDVALIDITY | SA_MESSAGES));
        check(($status->uidvalidity ?? 0) > 0 && isset($status->messages), 'Incomplete mailbox status');
        // Keep only UIDs in memory. Fetch metadata for new messages on demand.
        $uids = $status->messages ? request('UID list', fn() => imap_search($c, 'ALL', SE_UID)) : [];
        check(count($uids) === $status->messages, 'Mailbox changed during scan');
        sort($uids, SORT_NUMERIC);
        $previous = 0;
        foreach ($uids as $uid) {
            check(is_int($uid) && $uid > $previous, 'Invalid UID list');
            $previous = $uid;
        }
        return [$status->uidvalidity, $uids];
    }

    private function overview(int $uid): object
    {
        $c = $this->connection;
        $rows = request('overview', fn() => imap_fetch_overview($c, (string)$uid, FT_UID));
        $row = $rows[0] ?? null;
        check(count($rows) === 1 && ($row->uid ?? 0) === $uid
            && isset($row->size, $row->deleted), 'Incomplete overview');
        check(!$row->deleted, 'Pending deletion blocks checkpoint');
        return $row;
    }

    public function read(int $uid, int $limit): string
    {
        $c = $this->connection;
        $size = $this->overview($uid)->size;
        $head = request('header', fn() => imap_fetchheader($c, $uid, FT_UID));
        checkMessageSize(strlen($head), true);
        if ($size < $limit) {
            checkMessageSize($size);
        }
        $body = $size < $limit
            ? request('body', fn() => imap_body($c, $uid, FT_UID | FT_PEEK))
            : "OVERSIZE $size";
        check($size >= strlen($head) && ($size >= $limit || strlen($head) + strlen($body) === $size),
            'Incomplete message for filtering');
        return filterView($head, $body);
    }

    public function junk(int $uid): void
    {
        $c = $this->connection;
        request('keyword', fn() => imap_setflag_full($c, (string)$uid, '$Junk', ST_UID));
        $marked = request('keyword verification', fn() => imap_search($c, 'KEYWORD $Junk', SE_UID));
        check(in_array($uid, $marked, true), 'Unconfirmed Junk keyword');
    }

    public function copy(int $uid, string $target): void
    {
        request('copy', fn() => imap_mail_copy($this->connection, (string)$uid,
            $this->account['prefix'] . $target, CP_UID));
    }

    public function appendSpam(int $uid, string $target, bool $junk): void
    {
        $c = $this->connection;
        $row = $this->overview($uid);
        check(isset($row->udate) && $row->udate > 0, 'Missing internal date');
        $date = gmdate('d-M-Y H:i:s O', $row->udate);
        $flags = [];
        foreach (['Seen', 'Answered', 'Flagged', 'Draft'] as $name) {
            $field = strtolower($name);
            check(isset($row->$field), 'Missing IMAP flags');
            if ($row->$field) {
                $flags[] = '\\' . $name;
            }
        }
        if ($junk) {
            $flags[] = '$Junk';
        }
        // Never serialize the decoded filtering view or its OVERSIZE placeholder.
        checkMessageSize($row->size);
        $head = request('header', fn() => imap_fetchheader($c, $uid, FT_UID));
        $body = request('body', fn() => imap_body($c, $uid, FT_UID | FT_PEEK));
        check(strlen($head) + strlen($body) === $row->size
            && preg_match('/(?:\r\n\r\n|\n\n)\z/', $head), 'Incomplete raw message');
        $raw = spamMessage($head . $body);
        request('append', fn() => imap_append($c, $this->account['server'] . $target,
            $raw, implode(' ', $flags), $date));
    }
}

function filterView(string $head, string $body): string
{
    $decoded = iconv_mime_decode_headers($head, ICONV_MIME_DECODE_CONTINUE_ON_ERROR);
    check((bool)$decoded, 'Header decoding failed');
    $message = preg_replace('/\r?\n[ \t]+/', ' ', trim($head));
    foreach ($decoded as $key => $values) {
        foreach ((array)$values as $value) {
            $message .= "\r\n$key: $value";
        }
    }
    return message_decode_plain($message . "\r\n\r\n" . $body);
}

require_once __DIR__ . '/move.php';

function processMailbox(object $box, array $rules, array $options, array &$state,
                        string $key, callable $save): void
{
    [$validity, $messages] = $box->snapshot();
    $cursor = $state[$key] ?? [];
    check($options['dry'] || !$cursor || $cursor['validity'] === $validity,
        'UIDVALIDITY changed, review before rescanning');
    $last = ($cursor['validity'] ?? null) === $validity ? $cursor['uid'] : 0;
    $commit = static function (int $uid, ?array $pending = null) use (&$state, $key, $validity, $save) {
        $next = $state;
        $next[$key] = compact('validity', 'uid');
        if ($pending !== null) {
            $next[$key]['pending'] = $pending;
        } elseif (!$uid) {
            unset($next[$key]);
        }
        $save($next);
        $state = $next;
    };
    if (isset($cursor['pending']) && !$options['dry']) {
        check(!isset($cursor['pending']['copy']), 'Unconfirmed copy requires manual review');
        check($options['move'] && $cursor['validity'] === $validity, 'Pending move requires original UIDVALIDITY and move mode');
        $pending = $cursor['pending'];
        $box->resume($pending, $options, $rules, fn($p) => $commit($last, $p));
        $last = $pending['source'];
        $commit($last);
    }
    foreach ($messages as $uid) {
        if ($uid <= $last) {
            continue;
        }
        $rule = firstMatch($rules, $box->read($uid, $options['limit']));
        if (isset($rule['target'])) {
            $mark = $options['junk'] === $rule['target'];
            $append = $options['spam'] === $rule['target'];
            $action = $append ? ($options['dry'] ? 'Would append' : 'Appending')
                : ($options['dry'] ? 'Would copy' : 'Copying');
            if ($options['move']) {
                $action = $options['dry'] ? 'Would move' : 'Moving';
            }
            echo $action . " rule #{$rule['id']}" . ($append ? ' with X-Spam-Flag: YES' : '')
                . ($mark ? ' with $Junk' : '') . PHP_EOL;
            if (!$options['dry'] && $options['move']) {
                $box->move($uid, $rule['target'], $options, $rules, fn($p) => $commit($last, $p));
            } elseif (!$options['dry']) {
                if ($mark) {
                    $box->junk($uid);
                }
                // ext-imap cannot distinguish a lost acknowledgement from refusal.
                $commit($last, ['copy' => true, 'source' => $uid, 'target' => $rule['target']]);
                if ($append) {
                    $box->appendSpam($uid, $rule['target'], $mark);
                } else {
                    $box->copy($uid, $rule['target']);
                }
            }
        }
        if (!$options['dry']) {
            $commit($uid);
            $last = $uid;
        }
    }
}

function flag(array $common, string $key, bool $default): bool
{
    if (!array_key_exists($key, $common)) {
        return $default;
    }
    $value = strtolower(trim($common[$key]));
    check($value !== '', 'Empty boolean option');
    $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    check($parsed !== null, 'Invalid boolean option');
    return $parsed;
}

function options(array $common): array
{
    check(!array_diff(array_keys($common), ['DRY_RUN', 'MOVE_MESSAGES', 'MARK_JUNK',
        'MARK_SPAM_HEADER', 'JUNK_TARGET', 'OVERSIZE']), 'Unknown configuration option');
    $dry = flag($common, 'DRY_RUN', true);
    $move = flag($common, 'MOVE_MESSAGES', false);
    $target = $common['JUNK_TARGET'] ?? '/Spam';
    check(str_starts_with($target, '/'), 'Invalid junk target');
    folder($target);
    $junk = flag($common, 'MARK_JUNK', false) ? folder($target) : null;
    $spam = flag($common, 'MARK_SPAM_HEADER', false) ? folder($target) : null;
    check(preg_match('/^(\d+)\s*([KM]?)$/i', $common['OVERSIZE'] ?? '4096K', $m) === 1,
        'Invalid size limit');
    check(strlen($m[1]) <= 10, 'Size limit overflow');
    $limit = (int)$m[1] * ['' => 1, 'K' => 1024, 'M' => 1048576][strtoupper($m[2])];
    check(is_int($limit), 'Size limit overflow');
    return compact('dry', 'junk', 'spam', 'limit', 'move');
}

function privateFile(string $path): string
{
    check(!is_link($path) && is_file($path) && stat($path)['nlink'] === 1 && (fileperms($path) & 0077) === 0,
        'Expected private regular file (0600)');
    $data = file_get_contents($path);
    check($data !== false, 'Private file read failed');
    return $data;
}

function saveState(string $path, array $state): void
{
    $json = json_encode($state, JSON_THROW_ON_ERROR);
    $tmp = tempnam(dirname($path), '.roundup-');
    check($tmp !== false, 'Cannot create checkpoint');
    try {
        check(dirname($tmp) === dirname($path) && chmod($tmp, 0600), 'Unsafe checkpoint path');
        $file = fopen($tmp, 'wb');
        check($file !== false, 'Checkpoint open failed');
        try {
            check(fwrite($file, $json) === strlen($json) && fflush($file) && fsync($file),
                'Checkpoint write failed');
        } finally {
            fclose($file);
        }
        check(rename($tmp, $path), 'Checkpoint replacement failed');
    } finally {
        if (is_file($tmp)) {
            unlink($tmp);
        }
    }
}

function loadState(string $path): array
{
    if (!file_exists($path) && !is_link($path)) {
        return [];
    }
    $state = json_decode(privateFile($path), true);
    check(is_array($state), 'Invalid checkpoint');
    foreach ($state as $key => $cursor) {
        check(preg_match('/^[a-f0-9]{64}$/D', (string)$key) && is_array($cursor)
            && !array_diff(array_keys($cursor), ['validity', 'uid', 'pending'])
            && (!array_key_exists('pending', $cursor) || is_array($cursor['pending'])), 'Invalid checkpoint key');
        foreach (['validity', 'uid'] as $field) {
            $minimum = $field === 'uid' && isset($cursor['pending']) ? 0 : 1;
            check(is_int($cursor[$field] ?? null) && $cursor[$field] <= 4294967295 && $cursor[$field] >= $minimum, 'Invalid checkpoint entry');
        }
        if (isset($cursor['pending'])) {
            $p = $cursor['pending'];
            if (isset($p['copy'])) {
                check($p['copy'] === true && is_int($p['source'] ?? null) && $p['source'] > $cursor['uid']
                    && is_string($p['target'] ?? null), 'Invalid pending copy');
                continue;
            }
            validatePending($cursor['pending'], $cursor['uid']);
        }
    }
    return $state;
}

// Reject copy loops, including those split across aliases of the same account.
function validateRoutes(array $groups): void
{
    $routes = [];
    foreach ($groups as [$account, $sources]) {
        $id = serialize([$account['host'], $account['user']]);
        foreach ($sources as $source => $filters) {
            $name = strtolower($account['prefix'] . $source);
            check(!isset($routes[$id][$name]), 'Duplicate mailbox source');
            $routes[$id][$name] = [];
            foreach ($filters as $rule) {
                if ($rule['target'] !== null) {
                    $routes[$id][$name][] = strtolower($account['prefix'] . $rule['target']);
                }
            }
        }
    }
    foreach ($routes as $graph) {
        $done = [];
        foreach (array_keys($graph) as $source) {
            visitRoute($graph, $source, $done);
        }
    }
}

function visitRoute(array $graph, string|int $source, array &$done): void
{
    if (isset($done[$source])) {
        check($done[$source], 'Copy cycle forbidden');
        return;
    }
    $done[$source] = false;
    foreach ($graph[$source] ?? [] as $target) {
        visitRoute($graph, $target, $done);
    }
    $done[$source] = true;
}

function runRoundup(string $dir, callable $open): int
{
    check(!is_link($dir) && is_dir($dir) && (fileperms($dir) & 0077) === 0, 'Use a private directory (0700)');
    // A directory lock survives atomic state replacement and creates no dry-run files.
    $lock = fopen($dir, 'r');
    check($lock !== false && flock($lock, LOCK_EX | LOCK_NB), 'Cannot lock private directory');
    try {
        $base = realpath($dir) . '/roundup';
        $config = privateFile("$base.ini");
        $seen = [];
        $section = '';
        foreach (preg_split('/\R/', $config) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === ';') {
                continue;
            }
            if (preg_match('/^\[(ACCOUNT|COMMON)\]\s*(?:;.*)?$/iD', $line, $match)) {
                $section = strtoupper($match[1]);
                check(!isset($seen[$section]), 'Repeated configuration section');
                $seen[$section] = [];
                continue;
            }
            check($section && preg_match('/^([\w-]+)\s*=/', $line, $match), 'Invalid configuration line');
            $name = strtoupper($match[1]);
            check(!isset($seen[$section][$name]), 'Repeated configuration option');
            $seen[$section][$name] = true;
        }
        $ini = parse_ini_string($config, true, INI_SCANNER_RAW);
        check(is_array($ini), 'Invalid configuration');
        $ini = array_change_key_case($ini, CASE_UPPER);
        $options = options(array_change_key_case($ini['COMMON'] ?? [], CASE_UPPER));
        $accounts = array_change_key_case($ini['ACCOUNT'] ?? [], CASE_UPPER);
        $text = privateFile("$base.filter");
        $groups = rules($text);
        $path = "$base.data";
        $state = loadState($path);
        $failed = false;
        echo $options['dry'] ? "Dry run\n" : "Live run\n";
        foreach ($groups as $alias => $sources) {
            check(isset($accounts[$alias]), 'Missing account');
            $groups[$alias] = [account($accounts[$alias]), $sources];
        }
        validateRoutes($groups);
        if (!$options['dry']) {
            $active = [];
            foreach ($groups as [$account, $sources]) {
                foreach (array_keys($sources) as $source) {
                    $active[hash('sha256', serialize([$account['server'], $account['user'], $source]))] = true;
                }
            }
            foreach (array_diff_key($state, $active) as $cursor) {
                check(!isset($cursor['pending']), 'Restore missing source for pending operation');
            }
        }
        foreach ($groups as [$account, $sources]) {
            foreach ($sources as $source => $filters) {
                try {
                    $key = hash('sha256', serialize([$account['server'], $account['user'], $source]));
                    $box = $open($account, (string)$source, $options['dry'], $options['move']);
                    try {
                        processMailbox($box, $filters, $options, $state, $key,
                            fn($next) => saveState($path, $next));
                    } finally {
                        $box->close();
                    }
                } catch (Throwable $e) {
                    $failed = true;
                    reportFailure($e);
                    if ($options['move'] && !$options['dry']) {
                        // A later source could move the pending destination away.
                        return 1;
                    }
                }
            }
        }
        return $failed ? 1 : 0;
    } finally {
        fclose($lock);
    }
}

function reportFailure(Throwable $error): void
{
    fwrite(STDERR, ($error instanceof Failure ? $error->getMessage() : 'Processing failed') . PHP_EOL);
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    umask(0077);
    ini_set('display_errors', '0');
    ini_set('log_errors', '0');
    set_error_handler(static function (int $level): bool {
        if (error_reporting() & $level) {
            throw new Failure('Runtime warning');
        }
        return true;
    });
    try {
        check(PHP_VERSION_ID >= 80200 && PHP_INT_SIZE >= 8, 'Require 64-bit PHP 8.2 or newer');
        check(extension_loaded('imap') && extension_loaded('iconv'), 'Require IMAP and iconv');
        $result = runRoundup(getenv('ROUNDUP_HOME') ?: __DIR__,
            fn($account, $source, $dry, $move) => $move && !$dry
                ? new MoveMailbox($account, $source) : new Mailbox($account, $source, $dry));
        exit($result);
    } catch (Throwable $error) {
        reportFailure($error);
        exit(1);
    }
}
