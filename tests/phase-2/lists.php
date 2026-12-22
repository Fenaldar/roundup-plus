<?php
declare(strict_types=1);

use Roundup\Profiles\{Action, BrandDetector, Engine, MailboxPolicy,
    Normalize, NormalizedListMatcher, Profile, Stage};

// Included by run.php. Only fixture IDs, aliases and decisions go into CI logs.
function checkDecision(Engine $engine, MailboxPolicy $policy, string $headers, string $label, string $expected): void
{
    $decision = $engine->evaluate($policy, $headers);
    $actual = $decision->action->value . '/' . $decision->reason;
    echo "$label expected=$expected actual=$actual\n";
    verify($actual === $expected, $label);
}

$central = [
    'central-whitelist' => ['address:freigabe@einzel.rp2.test', 'exact:partner.rp2.test',
        'exact:belege.lieferant.rp2.test', 'tree:gruppe.rp2.test', 'tree:amazon.es'],
    'central-blacklist' => ['address:gesperrt@rp2-fixture-73c.de', 'address:konflikt@partner.rp2.test',
        'address:konflikt@ausnahme.rp2.test', 'exact:stopp.rp2-fixture-73c.de'],
];
foreach (range(28, 44, 2) as $hostId) {
    $central['central-whitelist'][] = 'exact:' . Normalize::address(fixture($hostId))->domain;
}
$local = ['address:lokal@ausnahme.rp2.test', 'address:konflikt@ausnahme.rp2.test'];

// Synthetic brand double for these fixtures only. No production brand acceptance.
$synthetic = new Engine(brands: new class implements BrandDetector {
    public function impersonates(string $display, string $domain, array $brands): bool
    {
        return in_array($display, ['DHL Kundenservice', 'PayPal Service'], true)
            || ($display === 'Amazon España' && in_array($domain,
                ['fremdamazon.es', 'amazon.es.fremd.rp2.test'], true));
    }
});
$disabled = [
    'A' => [], 'B' => [], 'C' => [Stage::Suffix], 'D' => [Stage::Brands],
    'E' => [Stage::CentralAllow], 'F' => [Stage::LocalAllow],
    'G' => [Stage::LocalBlock, Stage::CentralBlock], 'H' => [Stage::Suffix],
];
$allow = 'inbox/central-whitelist';
$exception = 'inbox/local-whitelist';
$block = 'spam/central-blacklist';
$spam = 'spam/default';
$inbox = 'inbox/default';
$suffix = 'inbox/suffix';
$brand = 'spam/brands';
$intl = extension_loaded('intl');
$cases = [
    8 => ['A'=>$allow,'B'=>$allow], 9 => ['A'=>$spam], 10 => ['A'=>$spam],
    11 => ['A'=>$allow,'B'=>$allow], 12 => ['A'=>$spam], 13 => ['A'=>$allow,'B'=>$allow],
    14 => ['A'=>$spam], 15 => ['A'=>$allow], 16 => ['A'=>$allow], 17 => ['A'=>$spam],
    18 => ['A'=>$exception], 19 => ['B'=>$spam], 20 => ['A'=>$block], 21 => ['A'=>$suffix],
    22 => ['A'=>$block], 23 => ['A'=>$block], 24 => ['A'=>$block], 25 => ['A'=>$brand],
    26 => ['A'=>$brand], 27 => ['A'=>$allow],
    66 => ['A'=>$suffix], 67 => ['A'=>$spam,'C'=>$inbox], 68 => ['A'=>$allow],
    69 => ['A'=>$brand,'D'=>$suffix], 70 => ['D'=>$spam], 71 => ['C'=>$brand],
    72 => ['A'=>$allow,'E'=>$spam], 73 => ['A'=>$exception,'E'=>$exception],
    74 => ['A'=>$exception,'F'=>$spam], 75 => ['F'=>$allow],
    76 => ['A'=>$block,'C'=>$block,'G'=>$suffix], 77 => ['C'=>$inbox,'H'=>$spam],
    78 => ['H'=>$spam,'A'=>$suffix], 79 => ['C'=>$brand,'H'=>$brand],
    93 => ['A'=>$intl ? $allow : 'review/intl-required'],
    94 => ['A'=>$intl ? $allow : 'review/intl-required'], 95 => ['A'=>$spam],
    109 => ['A'=>$allow], 110 => ['A'=>$allow], 111 => ['A'=>$brand,'C'=>$brand], 112 => ['C'=>$brand],
];
foreach ($cases as $id => $aliases) {
    $address = fixture($id);
    $display = explode(' | ', $rows[2][$id - 1])[2];
    foreach ($aliases as $alias => $expected) {
        $enabled = array_values(array_filter(Stage::cases(),
            fn(Stage $stage) => !in_array($stage, $disabled[$alias], true)));
        $profile = new Profile($alias === 'C' ? Action::Inbox : Action::Spam, $enabled, ['de'], ['synthetic']);
        $entries = $central + ['local-whitelist' => in_array($alias, ['A','E','F'], true) ? $local : []];
        if ($id >= 93 && $id <= 95 && $intl) {
            $entries['central-whitelist'][] = 'exact:xn--bcher-kva.rp2.test';
        }
        $label = sprintf('RP2-%03d %s', $id, $alias);
        if ($id >= 109) {
            // Exercise the real tree even when a brand hit would terminate evaluation first.
            $tree = new MailboxPolicy(new Profile(Action::Spam, [Stage::CentralAllow], [], []), $entries);
            checkDecision($engine, $tree, "From: $address\r\n\r\n", "$label tree", $id <= 110 ? $allow : $spam);
            if (!$intl) {
                continue; // Non-ASCII display requires intl. Only the tree component ran.
            }
        }
        checkDecision($synthetic, new MailboxPolicy($profile, $entries),
            "From: $display <$address>\r\n\r\n", "$label synthetic-brand", $expected);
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
    $policy = new MailboxPolicy(new Profile(Action::Spam, $enabled, [], ['sample']), $ties);
    checkDecision($engine, $policy, $header, "scope-$i", $expected);
}
checkDecision($engine, $policy, "From: broken@@example.test\r\n\r\n", 'invalid', 'review/invalid-address');
