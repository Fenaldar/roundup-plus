<?php
declare(strict_types=1);

use Roundup\Profiles\{Action, ConfigError, Engine, Loader};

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
    file_put_contents($path, $example);
    invalid('shared.list'); // RP2-120
    file_put_contents("$dir/empty.list", '[]');
    file_put_contents($list, '["address:probe@@rp2.test"]');
    invalid('shared.list entry 1'); // RP2-113
    file_put_contents($list, '["exact:*"]');
    invalid('shared.list entry 1'); // RP2-114
    file_put_contents($list, '["exact:bücher.rp2.test","exact:XN--BCHER-KVA.RP2.TEST"]');
    if (extension_loaded('intl')) {
        $idn = Loader::load($dir);
        test(count($idn->warnings) === 1 && $idn->mailbox('A')->lists['central-whitelist']
            === ['exact:xn--bcher-kva.rp2.test'], 'canonical IDN config');
    } else {
        invalid('intl-required');
    }
    file_put_contents($list, '["exact:partner.rp2.test","exact:PARTNER.RP2.TEST","tree:partner.rp2.test"]');
    $cfg = Loader::load($dir);
    test(count($cfg->warnings) === 1 && count($cfg->mailbox('A')->lists['central-whitelist']) === 2,
        'RP2-115 deduplicate while retaining distinct scope');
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
    $other = "From: a@example.com\r\n\r\n";
    test($engine->evaluate($cfg->mailbox('D'), $de)->reason === 'unavailable-brands', 'staged brand');
    file_put_contents($list, '[]');
    $cfg = Loader::load($dir);
    test($engine->evaluate($cfg->mailbox('A'), $de)->action === Action::Inbox, 'RP2-117');
    test($engine->evaluate($cfg->mailbox('A'), $other)->action === Action::Spam
        && $engine->evaluate($cfg->mailbox('C'), $other)->action === Action::Inbox, 'RP2-118');
    file_put_contents("$dir/empty.list", '["address:blocked@rp2.test","address:blocked@rp2.test"]');
    file_put_contents($list, '["address:blocked@rp2.test"]');
    $cfg = Loader::load($dir);
    test(count($cfg->warnings) === 1 && count($cfg->mailbox('D')->lists['central-blacklist']) === 1,
        'RP2-116 duplicate suppression, RP2-126 valid overlap');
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
    foreach ([[$de, 0, 'suffix'], ["From: private@@example.de\r\n\r\n", 2, 'invalid-address']] as [$input,$code,$reason]) {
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
