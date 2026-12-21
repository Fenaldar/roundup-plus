<?php
declare(strict_types=1);

use Roundup\Profiles\{Action, BrandDetector, DecisionReport, Engine, ListMatcher,
    MailboxAddress, MailboxPolicy, Profile, SenderParser, Stage};

require_once __DIR__ . '/../../sources/profiles/Configuration.php';

$checks = 0;
function confirm(bool $ok, string $label): void
{
    global $checks;
    ++$checks;
    if (!$ok) {
        throw new RuntimeException("Failed $label");
    }
}

$intl = extension_loaded('intl');
$mb = extension_loaded('mbstring');
$environment = ($intl ? 'intl' : 'no-intl') . '/' . ($mb ? 'mb' : 'no-mb');
if (isset($argv[1]) && $environment !== $argv[1]) {
    throw new RuntimeException('Unexpected extension matrix');
}

// Synthetic probes for the catalog only. No production brand or list logic.
$probe = new class implements BrandDetector, ListMatcher {
    public array $calls = [];
    public function matches(MailboxAddress $sender, array $entries): bool
    {
        $this->calls[] = ['list', $sender->local, $sender->domain];
        return in_array($sender->domain, $entries, true)
            || in_array($sender->local . '@' . $sender->domain, $entries, true);
    }
    public function impersonates(string $display, string $domain, array $brands): bool
    {
        $this->calls[] = ['brand', $display, $domain];
        return match ($display) {
            'ING Kundenservice' => $domain !== 'ing.marken.rp2.test',
            'PayPal Service' => $domain !== 'paypal.marken.rp2.test',
            'DHL Kundenservice (probe@dhl.marken.rp2.test)' => $domain !== 'dhl.marken.rp2.test',
            default => false,
        };
    }
};
$parser = new SenderParser();
$engine = new Engine($parser, $probe, $probe);
$catalog = file(__DIR__ . '/test-catalog.md', FILE_IGNORE_NEW_LINES);
$seen = [];
foreach ($catalog as $line) {
    if (!preg_match('/^\| RP2-(08\d|09[0-8]) \| /', $line, $m)) {
        continue;
    }
    $id = (int)$m[1];
    $seen[] = $id;
    $label = 'RP2-' . $m[1];
    $fields = explode(' | ', $line);
    $actual = trim($fields[2], chr(96));
    $name = trim($fields[3], chr(96));
    $from = match ($id) {
        82,83 => "From: $actual",
        84 => 'Reply-To: freigabe@einzel.rp2.test',
        85 => 'From: ' . str_replace(' + ', "\r\nFrom: ", $actual),
        86 => 'From: ' . str_replace(' + ', ', ', $actual),
        97,98 => "From: \"$name\" <$actual>",
        default => "From: $name <$actual>",
    };
    if (in_array($id, [88,89], true)) {
        $from .= "\r\nReply-To: " . explode(chr(96), $fields[4])[1];
    }
    $headers = "Return-Path: <trusted@example.de>\r\nSender: fallback@example.de\r\n$from\r\n\r\n";
    $open = in_array($id, [80,91,92,98], true);
    $allow = ['ing.marken.rp2.test', 'freigabe@einzel.rp2.test'];
    if ($id >= 93 && $id <= 96) {
        $allow[] = 'xn--bcher-kva.rp2.test';
    }
    $policy = new MailboxPolicy(new Profile($open ? Action::Inbox : Action::Spam,
        [Stage::Brands, Stage::CentralAllow, Stage::Suffix], $open ? [] : ['de'], ['fixture']),
        ['central-whitelist' => $allow]);
    $probe->calls = [];
    $result = $engine->evaluate($policy, $headers);
    $expected = match ($id) {
        80,91,98 => 'spam/brands',
        81 => 'inbox/central-whitelist',
        82,88,90 => 'inbox/suffix',
        83,89,95,97 => 'spam/default',
        92 => 'inbox/default',
        93,94 => $intl ? 'inbox/central-whitelist' : 'review',
        84,85,86,87,96 => 'review',
    };
    if ($expected === 'review') {
        confirm($result->action === Action::Review && !$probe->calls, "$label no fallback");
    } else {
        confirm($result->action->value . '/' . $result->reason === $expected, "$label decision");
        [$local, $domain] = explode('@', $actual);
        $domain = $id === 93 ? 'xn--bcher-kva.rp2.test' : $domain;
        $display = match ($id) {
            80,81 => 'ING Kundenservice',
            82,83 => '',
            default => $name,
        };
        $calls = [['brand', $display, $domain]];
        if ($result->reason !== 'brands') {
            $calls[] = ['list', $local, $domain];
        }
        confirm($probe->calls === $calls, "$label exact matcher inputs");
    }
}
confirm($seen === range(80, 98), 'all 19 sender rows');

foreach ([
    ['A.Test+news@EXAMPLE.test', 'A.Test+news', ''],
    ['"a@b, c"@Example.Test', '"a@b, c"', ''],
    ['"a\"b"@example.test', '"a\"b"', ''],
    ['"User"@example.test', 'User', ''],
    ['"Boss <trusted@safe.de>, \"Jane\"" <"x y"@example.test>', '"x y"', 'Boss <trusted@safe.de>, "Jane"'],
    ['(a (nested) comment) <a@example.test> (ignored)', 'a', ''],
    ['Team (comment) Member <a (note) @ example.test>', 'a', 'Team Member'],
    ["=?UTF-8?Q?Sample_?=\r\n\t=?UTF-8?B?VGVhbQ==?= <a@example.test>", 'a', 'Sample Team'],
    ['=?US-ASCII?Q?Fake=40example=2Ede?= <a@example.test>', 'a', 'Fake@example.de'],
    ['=?UTF-8?Q?=3Cfoo=40example=2Ede=3E?= <a@example.test>', 'a', '<foo@example.de>'],
    ["Jane\r\n Doe <a@example.test>", 'a', 'Jane Doe'],
    ["a@example.test\r\nDate: Tue, 1 Jan 2030\r\n 12:00:00 +0000", 'a', ''],
    ['<a@example.test>', 'a', ''],
    [str_repeat('a',64) . '@example.test', str_repeat('a',64), ''],
] as $i => [$value, $local, $display]) {
    $sender = $parser->parse("fRoM: $value\r\nReply-To: other@example.de\r\n\r\n");
    confirm([$sender->local, $sender->domain, $sender->display] === [$local,'example.test',$display], "valid $i");
}
$untrusted = new MailboxPolicy(new Profile(Action::Inbox, [Stage::CentralBlock], [], []),
    ['central-blacklist' => ['fake@example.de']]);
$probe->calls = [];
$original = "From: \"fake@example.de\" <Real@example.test>\r\nReply-To: fake@example.de\r\n"
    . "Sender: fake@example.de\r\nReturn-Path: <fake@example.de>\r\n\r\n";
$copy = $original;
confirm($engine->evaluate($untrusted, $original)->action === Action::Inbox && $copy === $original
    && $probe->calls === [['list','Real','example.test']], 'blacklist receives only actual mailbox');

$invalid = [
    'From: a@b.test, b@c.test', 'From: A <a@example.de>, B <b@example.de>',
    'From: a@example.de <b@example.test>', 'From: Team: a@example.de;',
    'From: <a@example.de> <b@example.test>', 'From: "missing <a@example.test>',
    'From: "Jane"Smith <a@example.de>', 'From: =?UTF-8?Q?OK?="bad" <a@example.de>',
    'From: "quoted"more@example.test', 'From: "a"@example.test, "b"@example.de',
    'From: a@ex(comment)ample.test', 'From: a@example.de (unclosed',
    'From: a@example.de ' . str_repeat('(',9) . str_repeat(')',9),
    'From: ..@example.de', 'From: .a@example.de', 'From: a.@example.de',
    'From: a@-host.test', 'From: a@ex_ample.test', 'From: a@a..test',
    'From: a@example.test.', 'From: a@xn--.test', 'From: a@xn--a.test',
    'From: a@' . str_repeat('a',64) . '.test', 'From: ' . str_repeat('a',65) . '@example.test',
    "From: a@exa\u{200B}mple.test", "From: a@exa\u{00AD}mple.test", "From: x\u{202E} <a@example.de>",
    "From: x\u{2028}Bcc <a@example.de>", "From: a@\xC0\xAF.test", "From: x\xff <a@example.de>",
    "From: A\r\n Bcc: user@example.test", "From: a@example.de\nBcc: other@example.test",
    "From: a@example.de\rBcc: b@example.test", " From: hidden@example.de", 'From : a@example.de',
    "From: a@example.de\r\n From: b@example.test", "From: a@example.de\r\nFROM: a@example.de",
    "From: a@example.de\r\n\r\nbody", "From: a@example.de\0", 'Return-Path: <a@example.de>',
    "Sender: a@example.de\r\nReply-To: a@example.de", 'From: "a@example.de"',
    'From: ' . str_repeat('x', 993), 'From: a@example.de' . str_repeat("\r\n " . str_repeat('x', 900), 10),
    str_repeat("X: " . str_repeat('x', 990) . "\r\n", 265) . 'From: a@example.de',
    'From: =?UTF-8?Q?foo?=@example.test',
];
foreach ([
    '=?UTF-8?B?YQ?=', '=?UTF-8?B?YR==?=', '=?UTF-8?B?////?=', '=?UTF-8?Q?bad=Z0?=',
    '=?UTF-8?Q?=0D=0ABcc=3A?=', '=?UTF-8?Q?=00?=', '=?UTF-8?Q?=FF?=', '=?UTF-8?Q?a b?=',
    '=?UTF-8?Q??=', '=?UTF-8?X?test?=', '=?UNKNOWN?Q?abc?=', '=?US-ASCII?Q?=FF?=',
    '=?UTF-8?Q?bad', '"=?UTF-8?Q?bad?="', '=?UTF-8?B?YQ==?==?UTF-8?Q?b?=',
    '=?UTF-8?Q?' . str_repeat('a', 64) . '?=',
] as $word) {
    $invalid[] = "From: $word <a@example.de>";
}
foreach ($invalid as $i => $block) {
    $probe->calls = [];
    $raw = "$block\r\n\r\n";
    $result = $engine->evaluate($untrusted, $raw);
    confirm($result->action === Action::Review && !$probe->calls
        && !str_contains(DecisionReport::json($result), '@') && $raw === "$block\r\n\r\n", "reject $i");
}

foreach ([
    ["Bu\u{308}cher <a@BU\u{308}CHER.test>", 'Bücher', 'xn--bcher-kva.test'],
    ['=?ISO-8859-1?Q?B=FCcher?= <a@example.test>', 'Bücher', 'example.test'],
    ['=?UTF-8?Q?Bu?= =?UTF-8?Q?=CC=88cher?= <a@example.test>', 'Bücher', 'example.test'],
    ['名 <用户@例子.测试>', '名', 'xn--fsqu00a.xn--0zwm56d'],
    ['a@XN--BCHER-KVA.TEST', '', 'xn--bcher-kva.test'],
    ['a@faß.test', '', 'xn--fa-hia.test'],
    ['a@bücher。test', '', 'xn--bcher-kva.test'],
] as $i => [$value,$name,$domain]) {
    $block = "From: $value\r\n\r\n";
    if ($intl) {
        $sender = $parser->parse($block);
        confirm($sender->display === $name && $sender->domain === $domain, "Unicode $i");
    } else {
        confirm($engine->evaluate($untrusted, $block)->reason === 'intl-required', "fallback $i");
    }
}
confirm($engine->evaluate($untrusted, "From: u\u{308}@example.test\r\n\r\n")->action === Action::Review,
    'never merge decomposed local parts');
echo "$checks sender assertions passed ($environment), RP2-080 through RP2-098\n";
