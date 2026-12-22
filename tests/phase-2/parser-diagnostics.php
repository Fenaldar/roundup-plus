<?php
declare(strict_types=1);

use Roundup\Profiles\{Action, Engine, InvalidSender, ParserTrace, SenderParser};

// Included in each sender extension combination. No private message excerpts.
$previous = new SenderParser(true);
$current = new SenderParser();
foreach ([
    ['"Example, Team" <a@example.test>', 'Example, Team'],
    ['"A \\"B\\" \\\\ C" <a@example.test>', 'A "B" \ C'],
    ["\"First\r\n\tLast\" <a@example.test>", 'First Last'],
    ["Team (outer (inner))\r\n \tService <a (note) @ example.test>", 'Team Service'],
    ["=?UTF-8?Q?Pay?=\r\n\t=?UTF-8?B?UGFs?= <a@example.test>", 'PayPal'],
    ['=?UTF-8*de?Q?Team?= <a@example.test>', 'Team', 'invalid-encoding'],
    ["=?UTF-8*en-US?Q?Pay?=\r\n =?UTF-8*en?Q?Pal?= <a@example.test>", 'PayPal', 'invalid-encoding'],
    ['Team (=?UTF-8?B?VGVzdA==?=) <a@example.test>', 'Team', 'invalid-quoted-text'],
    ["a@example.test (team\r\n =?US-ASCII?Q?office?=)", '', 'invalid-quoted-text'],
    ['PayPal (=?UTF-8?Q?Service?=) <a@example.test>', 'PayPal', 'invalid-quoted-text'],
    ...($intl ? [
        ['"李 明" <a@example.test>', '李 明'],
        ["=?UTF-8?Q?Mu?=\r\n =?UTF-8?Q?=CC=88ller?= <a@example.test>", 'Müller'],
        ["Mu\u{0308}ller <a@example.test>", 'Müller'],
        ['=?UTF-8*de?Q?M=C3=BCller?= <a@example.test>', 'Müller', 'invalid-encoding'],
        ['Team (=?UTF-8?Q?B=C3=BCro?=) <a@example.test>', 'Team', 'invalid-quoted-text'],
    ] : []),
] as $i => $item) {
    [$value,$expected] = $item;
    $raw = "From: $value\r\n\r\n";
    $parsed = $current->parse($raw);
    confirm([$parsed->display,$parsed->local,$parsed->domain] === [$expected,'a','example.test'], "valid grammar $i");
    try {
        confirm($previous->parse($raw) == $parsed && !isset($item[2]), "old identity $i");
    } catch (InvalidSender $e) {
        confirm($e->getMessage() === ($item[2] ?? null), "baseline rejection $i");
    }
}
foreach ([
    '"=?UTF-8?Q?Team?=" <a@example.test>',
    'Team (=?UTF-8?Q?name=40example=2Etest?=) <a@example.test>',
    'Team (=?UTF-8?Q?=0D=0A?=) <a@example.test>',
    'Team (=?UTF-8?Q?=E2=80=8B?=) <a@example.test>',
    'Team (nested (=?UTF-8?Q?X?=)) <a@example.test>',
    'Team (=?UTF-8?B?%%%?=) <a@example.test>',
    'Team (plain=?UTF-8?Q?X?=) <a@example.test>',
    'a@exa(=?UTF-8?Q?X?=)mple.test',
    '=?UTF-8*de?Q?Team?= <a@@example.test>',
    '=?UTF-8*de?Q?Team?= <a@example.test>, b@example.test',
    '=?UTF-8*de?Q?Team?= <a@example.test> <b@example.test>',
    '=?UTF-8*?Q?Team?= <a@example.test>',
    '=?UTF-8*de?Q?bad=Z0?= <a@example.test>',
    '=?UTF-8*de?Q?=0D=0A?= <a@example.test>',
    '=?UTF-8*de?Q?X?=@example.test',
    "a@example.test\r\nFrom: b@example.test",
    "a@example.test\r\n\tSender: b@example.test",
    "a@example.test\r\n \t\r\nSubject: sample",
    "x\u{00AD} <a@example.test>",
    "x\u{200B} <a@example.test>",
    "x\u{202E} <a@example.test>",
    "x\xff <a@example.test>",
] as $i => $value) {
    $raw = "From: $value\r\n\r\n";
    foreach ([$previous,$current] as $candidate) {
        confirm((new Engine($candidate))->evaluate($untrusted, $raw)->action === Action::Review, "review grammar $i");
    }
}
