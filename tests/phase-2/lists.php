<?php
declare(strict_types=1);

use Roundup\Profiles\{Action, Engine, MailboxPolicy,
    Normalize, NormalizedListMatcher, Profile, Stage};

// Included by run.php. Only fixture IDs, aliases and decisions go into CI logs.
function checkDecision(Engine $engine, MailboxPolicy $policy, string $headers, string $label, string $expected): void
{
    $decision = $engine->evaluate($policy, $headers);
    $actual = $decision->action->value . '/' . $decision->reason;
    echo "$label expected=$expected actual=$actual\n";
    verify($actual === $expected, $label);
}

brandEdges();
foreach ($cases as $id => $aliases) {
    $address = fixture($id);
    $display = explode(' | ', $rows[2][$id - 1])[2];
    foreach ($aliases as $alias => $expected) {
        $enabled = array_values(array_filter(Stage::cases(),
            fn(Stage $stage) => !in_array($stage, $disabled[$alias], true)));
        $profile = new Profile($alias === 'C' ? Action::Inbox : Action::Spam, $enabled, ['de'], catalogBrands());
        $entries = $central + ['local-whitelist' => in_array($alias, ['A','E','F'], true) ? $local : []];
        if ($id >= 93 && $id <= 95 && $intl) {
            $entries['central-whitelist'][] = 'exact:xn--bcher-kva.rp2.test';
        }
        $label = sprintf('RP2-%03d %s', $id, $alias);
        if ($id >= 109) {
            // Exercise the real tree even when a brand hit would terminate evaluation first.
            $tree = new MailboxPolicy(new Profile(Action::Spam, [Stage::CentralAllow], [], []), $entries);
            checkDecision($engine, $tree, "From: $address\r\n\r\n", "$label tree", $id <= 110 ? $allow : $spam);
        }
        if (!$intl && in_array($id, [46,47,48,109,110,111,112], true)) {
            $expected = 'review/intl-required';
        }
        $subject = $id === 53 ? "Subject: ING im Betreff, neutraler Name\r\n" : '';
        checkDecision($engine, new MailboxPolicy($profile, $entries),
            "From: $display <$address>\r\n$subject\r\n", $label, $expected);
    }
}

$matcher = new NormalizedListMatcher();
foreach (['A.b+tag@EXAMPLE.TEST' => true, 'a.b+tag@example.test' => false,
    'Ab+tag@example.test' => false, 'A.b@example.test' => false, 'A.b+tag2@example.test' => false,
    'A.b+tag@sub.example.test' => false] as $input => $hit) {
    verify($matcher->matches(Normalize::address($input), ['address:A.b+tag@example.test']) === $hit,
        'address identity');
}
foreach (['example.test'=>true, 'a.example.test'=>true, 'b.a.example.test'=>true, 's.example.test'=>true,
    'xexample.test'=>false, 'example.test.other'=>false, 'other.test'=>false] as $host => $hit) {
    verify($matcher->matches(Normalize::address("u@$host"), ['tree:a.example.test','tree:example.test']) === $hit,
        'overlapping trees');
}
$ties = [
    'local-blacklist' => ['tree:example.test'], 'central-blacklist' => ['exact:sub.example.test'],
    'local-whitelist' => ['exact:sub.example.test'], 'central-whitelist' => ['address:u@sub.example.test'],
];
$header = "From: u@sub.example.test\r\n\r\n";
foreach ([
    [Stage::cases(), 'spam/local-blacklist'],
    [[Stage::CentralBlock, Stage::LocalAllow], $block],
    [[Stage::LocalBlock, Stage::CentralAllow], 'spam/local-blacklist'],
    [[Stage::CentralAllow, Stage::LocalAllow], $exception],
    [[Stage::CentralAllow], $allow], [[Stage::LocalAllow], $exception], [[], $spam],
    [[Stage::Brands, Stage::CentralAllow], 'review/unavailable-brands'],
] as $i => [$enabled, $expected]) {
    $policy = new MailboxPolicy(new Profile(Action::Spam, $enabled, [], catalogBrands()), $ties);
    checkDecision(new Engine(brands: null), $policy, $header, "scope-$i", $expected);
}
checkDecision($engine, $policy, "From: broken@@example.test\r\n\r\n", 'invalid', 'review/invalid-address');
