<?php
declare(strict_types=1);

use Roundup\Profiles\{ConfigError, Configuration, Engine, Loader};

require_once __DIR__ . '/../../sources/profiles/Configuration.php';
umask(0077);
$dir = sys_get_temp_dir() . '/profile-' . bin2hex(random_bytes(8));
mkdir($dir, 0700);
$count = 0;
function test(bool $ok, string $label): void
{
    global $count;
    ++$count;
    if (!$ok) {
        throw new RuntimeException("Failed $label");
    }
}
function expectDecision(Configuration $cfg, string $alias, string $from, string $expected, string $label): void
{
    $result = (new Engine())->evaluate($cfg->mailbox($alias), "From: $from\r\n\r\n");
    $actual = $result->action->value . '/' . $result->reason;
    echo "$label $alias expected=$expected actual=$actual\n";
    test($actual === $expected, $label);
}
function invalid(string $message): void
{
    global $dir;
    try {
        Loader::load($dir);
        test(false, "expected $message");
    } catch (ConfigError $e) {
        test(str_contains($e->getMessage(), $message) && !str_contains($e->getMessage(), '@'), $message);
    }
}
$path = "$dir/profiles.conf";
$list = "$dir/shared.list";
$example = file_get_contents(__DIR__ . '/../../examples/profiles.conf.example');
try {
    invalid('profiles.conf'); // RP2-119
    require_once __DIR__ . '/brands-244a.php';
    copy(__DIR__ . '/../../examples/brands-244a.conf.example', $path);
    chmod($path, 0600);
    if (extension_loaded('intl')) {
        verifyBrandGrid(Loader::load($dir));
        if (extension_loaded('mbstring')) {
            require __DIR__ . '/brands-244b.php';
        }
    } else {
        invalid('intl-required'); // Unicode in the official BZSt name
    }
    file_put_contents($path, $example);
    invalid('shared.list'); // RP2-120
    file_put_contents("$dir/empty.list", '[]');
    file_put_contents($list, '["address:probe@@rp2.test"]');
    invalid('shared.list entry 1'); // RP2-113
    file_put_contents($list, '["exact:*"]');
    invalid('shared.list entry 1'); // RP2-114
    foreach (['', '{}', '["tree:*.example.test"]', '["tree:example..test"]', '["exact:example.test."]'] as $bad) {
        file_put_contents($list, $bad);
        invalid('shared.list');
    }
    file_put_contents($list, '["exact:bücher.rp2.test","exact:XN--BCHER-KVA.RP2.TEST"]');
    if (extension_loaded('intl')) {
        $idn = Loader::load($dir);
        test(count($idn->warnings) === 1 && $idn->mailbox('A')->lists['central-whitelist']
            === ['exact:xn--bcher-kva.rp2.test'], 'canonical IDN config');
        foreach (['bücher', 'xn--bcher-kva', 'bucher'] as $i => $label) {
            expectDecision($idn, 'A', "probe@$label.rp2.test", $i === 2 ? 'spam/default' : 'inbox/central-whitelist',
                'RP2-0' . (93 + $i));
        }
    } else {
        invalid('intl-required');
        file_put_contents($list, '["tree:xn--bcher-kva.rp2.test"]');
        invalid('intl-required');
    }
    file_put_contents($list, '["exact:partner.rp2.test","exact:PARTNER.RP2.TEST"]');
    $cfg = Loader::load($dir);
    test($cfg->warnings === ['shared.list entry 2 duplicate ignored']
        && count($cfg->mailbox('A')->lists['central-whitelist']) === 1, 'RP2-115 deduplicate');
    expectDecision($cfg, 'A', 'probe@partner.rp2.test', 'inbox/central-whitelist', 'RP2-115');
    file_put_contents($path, str_replace('whitelist = "empty.list"', '', $example));
    expectDecision(Loader::load($dir), 'A', 'probe@rp2-fixture-73c.de', 'inbox/suffix', 'RP2-121');
    file_put_contents($path, $example);
    test($cfg->mailbox('a')->profile === $cfg->mailbox('B')->profile, 'shared profile');
    test(!isset($cfg->mailbox('B')->lists['local-whitelist'])
        && $cfg->mailbox('A')->lists['local-whitelist'] === [], 'RP2-121 local reference optional');
    test(array_keys($cfg->mailbox('D')->profile->brands) === ['sample'], 'individual brand selection');
    $engine = new Engine();
    foreach (['x.de','x.at','x.co.uk','sub.x.co.uk','x.notde','x.de.test','x.notco.uk'] as $i => $domain) {
        $decision = $engine->evaluate($cfg->mailbox('A'), "From: p@$domain\r\n\r\n");
        test($decision->reason === ($i < 4 ? 'suffix' : 'default'), "boundary $domain");
    }
    $de = "From: a@example.de\r\n\r\n";

    test($engine->evaluate($cfg->mailbox('D'), $de)->reason === 'suffix', 'neutral display');
    test($engine->evaluate($cfg->mailbox('D'), "From: Sample Brand <a@example.de>\r\n\r\n")->reason
        === 'brands', 'selected brand before suffix');
    $titleConfig = str_replace('name = "Sample Brand"', "name = \"ING\"\ntitles = [\"Musterperson\"]", $example);
    file_put_contents($path, $titleConfig);
    $titlePolicy = Loader::load($dir)->mailbox('D');
    test($engine->evaluate($titlePolicy, "From: Ing. Musterperson <a@example.de>\r\n\r\n")->reason
        === 'suffix', 'configured engineering title');
    file_put_contents($path, str_replace('Musterperson', 'Ing. Service', $titleConfig));
    invalid('invalid title surname');
    if (!Roundup\Profiles\Confusables::available()) {
        file_put_contents($path, str_replace('[brand sample]', "[brand sample]\nconfusables = \"icu\"", $example));
        invalid('requires ICU');
    }
    file_put_contents($list, '[]');
    file_put_contents($path, str_replace('enabled = []',
        'enabled = ["central-whitelist","local-whitelist","central-blacklist","local-blacklist"]', $example));
    $cfg = Loader::load($dir);
    expectDecision($cfg, 'A', 'probe@rp2-fixture-73c.de', 'inbox/suffix', 'RP2-117');
    expectDecision($cfg, 'A', 'probe@rp2-fixture-73c.com', 'spam/default', 'RP2-118');
    expectDecision($cfg, 'C', 'probe@rp2-fixture-73c.com', 'inbox/default', 'RP2-118');

    $custom = str_replace(['"suffix",', 'whitelist = "empty.list"'],
        ['"local-blacklist", "suffix",', "whitelist = \"allow.list\"\nblacklist = \"deny.list\""], $example);
    file_put_contents($path, $custom);
    invalid('allow.list');
    file_put_contents("$dir/allow.list", '["address:Local+tag@RP2.TEST","address:Local+tag@rp2.test"]');
    invalid('deny.list');
    file_put_contents("$dir/deny.list", '["tree:PRIVATE.partner.rp2.test"]');
    file_put_contents("$dir/empty.list", '["address:gesperrt@rp2-fixture-73c.de","address:gesperrt@rp2-fixture-73c.de",
        "address:konflikt@partner.rp2.test"]');
    file_put_contents($list, '["exact:partner.rp2.test","tree:partner.rp2.test"]');
    $cfg = Loader::load($dir);
    test($cfg->warnings === ['empty.list entry 2 duplicate ignored', 'allow.list entry 2 duplicate ignored']
        && count($cfg->mailbox('A')->lists['central-blacklist']) === 2, 'RP2-116 duplicate suppression');
    expectDecision($cfg, 'A', 'gesperrt@rp2-fixture-73c.de', 'spam/central-blacklist', 'RP2-116');
    expectDecision($cfg, 'A', 'konflikt@partner.rp2.test', 'spam/central-blacklist', 'RP2-126');
    foreach (['A', 'B', 'A'] as $alias) {
        expectDecision($cfg, $alias, 'Local+tag@rp2.test',
            $alias === 'A' ? 'inbox/local-whitelist' : 'spam/default', 'local allow isolation');
        expectDecision($cfg, $alias, 'p@sub.private.partner.rp2.test',
            $alias === 'A' ? 'spam/local-blacklist' : 'inbox/central-whitelist', 'local block isolation');
        expectDecision($cfg, $alias, 'konflikt@partner.rp2.test', 'spam/central-blacklist', 'shared block');
    }
    file_put_contents($path, $example);
    file_put_contents("$dir/empty.list", '[]');
    foreach ([
        ['profile = "strict"', 'profile = "missing"', 'known profile'], // RP2-122
        ['default = "spam"', 'default = "UNBEKANNT"', 'default'], // RP2-123
        ['enabled = []', "enabled = []\nenabled = [\"brands\"]", 'repeated'], // RP2-124
        ["mode = \"copy\"\ntarget = \"/Spam\"", 'mode = "move"', 'distinct target'], // RP2-125
        ['mode = "copy"', 'mode = "delete"', 'distinct target'],
        ['[brand sample]', "[brand other]\nname = \"SAMPLE BRAND\"\nhosts = [\"exact:other.example.test\"]\n[brand sample]", 'repeats a display name'],
        ['[mailbox B]', '[mailbox a]', 'duplicate section'],
        ['"shared.list"', '"../shared.list"', 'filename'],
        ['"shared.list"', '"roundup.ini"', 'filename'],
        ['"strict"', 'null', 'JSON'],
        ['"strict"', '{}', 'JSON'],
        ['enabled = []', 'enabled = ["unknown"]', 'switch'],
        ['enabled = []', 'enabled = ["suffix"]', 'missing suffixes'],
        ['brands = ["sample"]', 'brands = ["missing"]', 'unknown or repeated brand'],
        ['"de", "at"', '"de", "DE"', 'repeated suffix'],
        ['"de", "at"', '"de", "*.at"', 'invalid-domain'],
        ['[central]', "[central]\npassword = \"secret\"", 'unknown'],
    ] as [$find, $replace, $error]) {
        file_put_contents($path, str_replace($find, $replace, $example));
        invalid($error);
    }
    file_put_contents($path, $example);
    chmod($path, 0644);
    invalid('0600');
    chmod($path, 0600);
    chmod($dir, 0755);
    clearstatcache();
    invalid('0700');
    chmod($dir, 0700);
    clearstatcache();
    $lock = fopen($dir, 'r');
    flock($lock, LOCK_EX);
    invalid('lock');
    fclose($lock);
    link($list, "$dir/other");
    invalid('0600');
    unlink("$dir/other");
    unlink($list);
    symlink("$dir/empty.list", $list);
    invalid('0600');
    unlink($list);
    copy(__DIR__ . '/../../examples/shared.list.example', $list);
    file_put_contents("$dir/roundup.data", 'synthetic checkpoint');
    $before = scandir($dir);
    foreach ([[$de, 0, 'suffix'], ["From: a@sub.group.example.test\r\n\r\n", 0, 'central-whitelist'],
        ["From: private@@example.de\r\n\r\n", 2, 'invalid-address']] as [$input,$code,$reason]) {
        $child = proc_open([PHP_BINARY, __DIR__ . '/../../sources/profile-preview.php', $dir, 'A'],
            [['pipe','r'],['pipe','w'],['pipe','w']], $pipes);
        fwrite($pipes[0], $input);
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        test(proc_close($child) === $code && $err === '' && !str_contains($out, '@')
            && json_decode($out, true)['reason'] === $reason && scandir($dir) === $before
            && file_get_contents("$dir/roundup.data") === 'synthetic checkpoint', 'offline CLI');
    }
} finally {
    foreach (glob("$dir/*") as $file) {
        unlink($file);
    }
    rmdir($dir);
}
echo "$count private configuration assertions passed\n";
