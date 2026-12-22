<?php
declare(strict_types=1);

use Roundup\Profiles\{Normalize, Stage};

$catalog = file_get_contents(__DIR__ . '/test-catalog.md');
preg_match_all('/^\| RP2-(\d{3}) \| (.*)$/m', $catalog, $rows);
verify(array_map('intval', $rows[1]) === range(1, 126), 'all catalog IDs in order');
function fixture(int $id): string
{
    global $rows;
    $fields = explode(' | ', $rows[2][$id - 1]);
    return trim($fields[1], chr(96));
}

// Shared synthetic policies and expected decisions for both runners.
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

require_once __DIR__ . '/brands.php';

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
    1 => ['A'=>$suffix], 2 => ['A'=>$suffix], 3 => ['A'=>$suffix],
    4 => ['A'=>$spam], 5 => ['A'=>$spam], 6 => ['A'=>$spam], 7 => ['A'=>$spam],
    46 => ['A'=>$allow], 47 => ['A'=>$allow], 48 => ['A'=>$brand],
    49 => ['A'=>$brand], 50 => ['A'=>$brand], 51 => ['A'=>$suffix], 52 => ['A'=>$suffix],
    53 => ['A'=>$suffix], 54 => ['A'=>$suffix], 55 => ['A'=>$brand], 56 => ['A'=>$brand],
    105 => ['C'=>$brand], 106 => ['C'=>$brand], 107 => ['A'=>$allow], 108 => ['A'=>$allow],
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
foreach (range(28, 45) as $id) {
    $cases[$id] = ['A' => $id % 2 ? $brand : $allow];
}
foreach (range(99, 104) as $id) {
    $cases[$id] = ['A' => $suffix];
}
ksort($cases);
