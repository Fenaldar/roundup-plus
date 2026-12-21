<?php
declare(strict_types=1);

require __DIR__ . '/../sources/roundup.php';

umask(0077);
$count = 0;
function expect(bool $ok): void
{
    global $count;
    ++$count;
    if (!$ok) {
        throw new RuntimeException("Assertion $count failed");
    }
}

function rejects(callable $call): void
{
    try {
        $call();
    } catch (Failure $failure) {
        expect(true);
        return;
    }
    expect(false);
}

class Fixture
{
    public array $events = [];
    public int $validity = 4;
    public string $fail = '';

    public function snapshot(): array
    {
        return [$this->validity, [7, 12, 19]];
    }

    private function record(string $event): void
    {
        $this->events[] = $event;
        check($event !== $this->fail, 'Simulated failure');
    }

    public function read(int $uid, int $limit): string
    {
        $this->record("read $uid");
        return [7 => 'trusted ad', 12 => 'ad', 19 => 'ordinary'][$uid];
    }

    public function junk(int $uid): void
    {
        $this->record("junk $uid");
    }

    public function copy(int $uid, string $target): void
    {
        $this->record("copy $uid $target");
    }

    public function appendSpam(int $uid, string $target, bool $junk): void
    {
        $this->record("append $uid $target" . ($junk ? ' marked' : ''));
    }

    public function close(): void
    {
        $this->record('close');
    }
}

rejects(fn() => options(['MOVE_MESSAGE' => 'yes']));
rejects(fn() => options(['OVERSIZE' => str_repeat('9', 30)]));
rejects(fn() => account('imaps://host.invalid:0 fixture placeholder'));
rejects(fn() => account('imaps://host.invalid?x fixture placeholder'));
rejects(fn() => uidNumber('4294967296'));
rejects(fn() => sequenceNumber('18446744073709551615'));
rejects(fn() => checkMessageSize(33554433));
rejects(fn() => checkMessageSize(262145, true));
rejects(fn() => message_decode_plain("Content-Type: multipart/mixed; boundary=\"x\"\n\n" . str_repeat("--x\nA: b\n\ntext\n", 520)));
rejects(fn() => spamMessage("A: b\nSubject: test\r\n\r\nbody"));
$values = ['A' => true, 'B' => false, 'C' => false];
expect((new Expression('a || b && c'))->matches($values));
expect(!(new Expression('(A || B) && C'))->matches($values));
expect((new Expression('!!A & !B | C'))->matches($values));
foreach (['', 'X', 'A B', 'A ||', '(A', 'A)', 'A();', 'A &&& B', 'A || X'] as $bad) {
    rejects(fn() => (new Expression($bad))->matches($values));
}
$examples = rules(file_get_contents(__DIR__ . '/../sources/roundup.filter.example'));
expect(count($examples['EXAMPLE-A']['INBOX']) === 5 && isset($examples['EXAMPLE-B']));
expect(firstMatch($examples['EXAMPLE-A']['INBOX'], 'List-Unsubscribe: yes')['target'] === 'Spam');
expect(str_contains(message_decode_plain("Content-Type: text/plain\r\nContent-Transfer-Encoding: base64\r\n\r\nSGVsbG8="), 'Hello'));
rejects(fn() => rules("A /a > /b\nX: /[/\nX"));
rejects(fn() => rules("A /a > /a\nX: /./\nX"));
rejects(fn() => options(['DRY_RUN' => 'typo']));
expect(options([])['dry'] && options([])['junk'] === null);
expect(str_contains(account('imap://example.invalid fixture placeholder')['server'], '/tls/validate-cert'));

$cycle = rules("A /a > /b\nX: /./\nX\n\nA /b > /a\nX: /./\nX");
rejects(fn() => validateRoutes([[account('imaps://example.invalid fixture placeholder'), $cycle['A']]]));
$state = [];
$fixture = new Fixture();
$save = static function (array $next): void {
    check($next['key']['uid'] !== 12, 'Checkpoint refused');
};
try {
    processMailbox($fixture, rules("A /a > /b\nX: /ad/\nX")['A']['a'],
        options(['DRY_RUN' => 'false']), $state, 'key', $save);
    expect(false);
} catch (Failure $failure) {
    expect($state['key']['uid'] === 7 && !in_array('read 19', $fixture->events, true));
}

$multipart = "Content-Type: multipart/mixed; boundary=\"x\"\r\n\r\n--x\r\n"
    . "Content-Type: text/plain\r\nContent-Transfer-Encoding: base64\r\n\r\nSGVsbG8=\r\n--x--\r\nignored";
expect(str_ends_with(message_decode_plain($multipart), 'Hello'));
$mime = "DKIM-Signature: v=1;\r\n\tb=sample\r\nContent-Type: multipart/mixed; boundary=\"part\"";
$body = "\r\n\r\n--part\r\nContent-Type: text/plain\r\n\r\nX-Spam-Flag: NO\r\n"
    . "--part\r\nContent-Disposition: attachment; filename=a.bin\r\n"
    . "Content-Transfer-Encoding: base64\r\n\r\nAAEC/w==\r\n--part--\r\n";
$expected = "$mime\r\nX-Spam-Flag: YES$body";
foreach (['', "\r\nX-Spam-Flag: NO", "\r\nX-Spam-Flag: YES",
    "\r\nx-spam-flag: NO\r\n\told\r\nX-Spam-Flag: YES\r\n more"] as $field) {
    expect(spamMessage($mime . $field . $body) === $expected);
}
expect(spamMessage("X-SPAM-FLAG: NO\nSubject: test\n\n") === "X-Spam-Flag: YES\nSubject: test\n\n");
rejects(fn() => spamMessage('Subject: truncated'));
rejects(fn() => options(['MARK_SPAM_HEADER' => 'typo']));
$routes = rules("A /a > NOTHING\nX: /trusted/\nX\n\nA /a > /Other\nX: /ad/\nX")['A']['a'];
foreach ([false, true] as $keyword) {
    foreach ([false, true] as $header) {
        $settings = ['JUNK_TARGET' => '/Other', 'MARK_JUNK' => $keyword ? 'true' : 'false',
            'MARK_SPAM_HEADER' => $header ? 'true' : 'false'];
        $box = new Fixture();
        $state = [];
        $saved = [];
        $save = static function ($next) use (&$saved) { $saved[] = $next['key']['uid']; };
        processMailbox($box, $routes, options($settings), $state, 'key', $save);
        expect(!$saved && !$state && $box->events === ['read 7', 'read 12', 'read 19']);
        $box->events = [];
        $live = options($settings + ['DRY_RUN' => 'false']);
        processMailbox($box, $routes, $live, $state, 'key', $save);
        $write = $header ? 'append 12 Other' . ($keyword ? ' marked' : '') : 'copy 12 Other';
        expect($box->events === array_merge(['read 7', 'read 12'], $keyword ? ['junk 12'] : [],
            [$write, 'read 19']) && $saved === [7, 7, 12, 19]);
    }
}
$state = $saved = [];
$box = new Fixture();
$box->fail = 'append 12 Other marked';
try {
    processMailbox($box, $routes, $live, $state, 'key', $save);
    expect(false);
} catch (Failure $failure) {
    expect($saved === [7, 7] && $state['key']['uid'] === 7 && !in_array('read 19', $box->events, true));
}
$box->fail = '';
rejects(fn() => processMailbox($box, $routes, $live, $state, 'key', $save));
expect(count(array_keys($box->events, 'append 12 Other marked')) === 1);
unset($state['key']['pending']); // Simulate operator reconciliation.
processMailbox($box, $routes, $live, $state, 'key', $save);
expect($saved === [7, 7, 7, 12, 19]);
$state = [];
$box->events = [];
processMailbox($box, $routes, options(['DRY_RUN' => 'false', 'MARK_SPAM_HEADER' => 'true']),
    $state, 'key', $save);
expect(in_array('copy 12 Other', $box->events, true));

expect(!options([])['move']);
rejects(fn() => options(['MOVE_MESSAGES' => 'typo']));
$moves = new class extends Fixture {
    public function move(int $uid, string $target, array $options, array $rules, callable $journal): void
    {
        $this->events[] = "move $uid $target";
        $journal(['source' => $uid]);
        throw new Failure('Disconnect after removal');
    }

    public function resume(array $pending, array $options, array $rules, callable $journal): void
    {
        $this->events[] = 'resume ' . $pending['source'];
    }
};
$state = $saved = [];
$live = options(['MOVE_MESSAGES' => 'true', 'DRY_RUN' => 'false']);
try {
    processMailbox($moves, $routes, $live, $state, 'key', $save);
    expect(false);
} catch (Failure $failure) {
    expect($state['key']['uid'] === 7 && $state['key']['pending']['source'] === 12);
}
$before = $state;
$moves->events = [];
processMailbox($moves, $routes, options(['MOVE_MESSAGES' => 'true']), $state, 'key', $save);
expect($state === $before && $moves->events === ['read 12', 'read 19']);
rejects(fn() => processMailbox($moves, $routes, options(['DRY_RUN' => 'false']), $state, 'key', $save));
++$moves->validity;
rejects(fn() => processMailbox($moves, $routes, $live, $state, 'key', $save));
--$moves->validity;
$moves->events = [];
processMailbox($moves, $routes, $live, $state, 'key', $save);
expect($moves->events === ['resume 12', 'read 19'] && $state['key'] === ['validity' => 4, 'uid' => 19]);

$dir = sys_get_temp_dir() . '/roundup-' . bin2hex(random_bytes(8));
mkdir($dir, 0700);
$ini = "$dir/roundup.ini";
$filter = "$dir/roundup.filter";
$data = "$dir/roundup.data";
$config = "[ACCOUNT]\nDEMO = \"imaps://example.invalid fixture placeholder\"\n[COMMON]\nMARK_JUNK=true\n";
$text = "Demo /INBOX > NOTHING\nA: /trusted/\nA\n\nDemo /INBOX > /Spam\nA: /ad/\nA";
file_put_contents($ini, $config);
file_put_contents($filter, $text);
$box = new Fixture();
$modes = [];
$open = function ($account, $source, $dry) use ($box, &$modes) {
    $modes[] = $dry;
    return $box;
};
try {
    expect(runRoundup($dir, $open) === 0);
    expect($modes === [true] && $box->events === ['read 7', 'read 12', 'read 19', 'close']);
    expect(count(scandir($dir)) === 4);
    $lock = fopen($dir, 'r');
    expect(flock($lock, LOCK_EX | LOCK_NB));
    rejects(fn() => runRoundup($dir, $open));
    fclose($lock);
    chmod($ini, 0644);
    clearstatcache();
    rejects(fn() => runRoundup($dir, $open));
    chmod($ini, 0600);
    file_put_contents($ini, $config . "DRY_RUN=false\n");
    foreach (['read 12', 'junk 12', 'copy 12 Spam'] as $failure) {
        $box->events = [];
        $box->fail = $failure;
        expect(runRoundup($dir, $open) === 1);
        expect(array_values(loadState($data))[0]['uid'] === 7);
        expect(!in_array('read 19', $box->events, true) && end($box->events) === 'close');
    }
    $box->events = [];
    $box->fail = '';
    expect(runRoundup($dir, $open) === 1 && $box->events === ['close']);
    $prior = loadState($data);
    unset($prior[array_key_first($prior)]['pending']);
    saveState($data, $prior);
    $box->events = [];
    expect(runRoundup($dir, $open) === 0);
    expect($box->events === ['read 12', 'junk 12', 'copy 12 Spam', 'read 19', 'close']);
    expect((fileperms($data) & 0777) === 0600);
    $box->events = [];
    expect(runRoundup($dir, $open) === 0 && $box->events === ['close']);
    ++$box->validity;
    file_put_contents($ini, $config);
    $before = privateFile($data);
    expect(runRoundup($dir, $open) === 0 && privateFile($data) === $before);
    expect(in_array('read 7', $box->events, true));
    file_put_contents($ini, $config . "DRY_RUN=false\n");
    expect(runRoundup($dir, $open) === 1 && privateFile($data) === $before);
    --$box->validity;
    file_put_contents($ini, $config . "dry_run=true\nDRY_RUN=false\n");
    rejects(fn() => runRoundup($dir, $open));
    file_put_contents($ini, str_replace('MARK_JUNK=true', 'MARK_JUNK=false', $config) . "DRY_RUN=false\n");
    file_put_contents($filter, $text . "\n\n" . str_replace('/INBOX', '/Other', $text));
    $box->events = [];
    expect(runRoundup($dir, $open) === 0 && count(loadState($data)) === 2);
    expect(!in_array('junk 12', $box->events, true));
    file_put_contents($data, 'invalid');
    rejects(fn() => runRoundup($dir, $open));
} finally {
    foreach ([$ini, $filter, $data] as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    rmdir($dir);
}
echo "$count assertions passed\n";
