<?php
declare(strict_types=1);

use Roundup\Profiles\{ConfigError, Loader, OfflineRoutes, Stage};

require_once __DIR__ . '/../../sources/profiles/Offline.php';
require_once __DIR__ . '/../../sources/roundup.php';

// Included by run.php after the component checks.
verify(hash('sha256', $catalog) === '82050340ee221f0d9d52c2c7a3628a9c54dd26111c07f4c719583a0d2793f405',
    'intl and original catalog required');

function section(string $key, array $fields): string
{
    $text = "[$key]\n";
    foreach ($fields as $field => $value) {
        $text .= "$field = " . json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n";
    }
    return $text;
}

function headersFor(int $id): string
{
    global $rows;
    $fields = explode(' | ', $rows[2][$id - 1]);
    $address = fixture($id);
    $name = trim($fields[2], chr(96));
    $from = match ($id) {
        82,83 => "From: $address",
        84 => 'Reply-To: freigabe@einzel.rp2.test',
        85 => 'From: ' . str_replace(' + ', "\r\nFrom: ", $address),
        86 => 'From: ' . str_replace(' + ', ', ', $address),
        97,98 => "From: \"$name\" <$address>",
        default => "From: $name <$address>",
    };
    if (in_array($id, [88,89], true)) {
        $from .= "\r\nReply-To: " . explode(chr(96), $fields[3])[1];
    }
    return "$from\r\nSubject: $fields[3]\r\n\r\n";
}

function snapshot(string $dir, array $files): Roundup\Profiles\Configuration
{
    foreach ($files as $name => $contents) {
        $path = "$dir/$name";
        if ($contents === null) {
            if (is_file($path)) {
                unlink($path);
            }
            continue;
        }
        $data = is_string($contents) ? $contents : json_encode($contents, JSON_THROW_ON_ERROR);
        verify(file_put_contents($path, $data) === strlen($data), 'fixture write');
    }
    return Loader::load($dir);
}

$conf = section('central', ['whitelist'=>'allow.list', 'blacklist'=>'deny.list']);
foreach (catalogBrands() as $key => $rule) {
    $conf .= section("brand $key", $rule);
}
foreach ($disabled as $alias => $off) {
    $stages = array_values(array_filter(Stage::cases(), fn($s) => !in_array($s, $off, true)));
    $conf .= section("profile $alias", [
        'default'=>$alias === 'C' ? 'inbox' : 'spam', 'enabled'=>array_reverse($stages),
        'brands'=>array_keys(catalogBrands()), 'suffixes'=>['de'],
    ]);
    $conf .= section("mailbox $alias", ['engine'=>'profile', 'profile'=>$alias,
        'whitelist'=>in_array($alias, ['A','E','F'], true) ? 'local.list' : 'empty.list']);
}
$base = ['profiles.conf'=>$conf, 'allow.list'=>$central['central-whitelist'],
    'deny.list'=>$central['central-blacklist'], 'local.list'=>$local, 'empty.list'=>[]];
$cases += [
    57=>['A'=>$suffix], 58=>['A'=>$spam], 59=>['A'=>$suffix], 60=>['A'=>$suffix],
    80=>['C'=>$brand], 81=>['A'=>$allow], 82=>['A'=>$suffix], 83=>['A'=>$spam],
    84=>['A'=>'review/missing-from'], 85=>['A'=>'review/multiple-from'],
    86=>['A'=>'review/ambiguous-mailbox'], 87=>['A'=>'review/invalid-address','C'=>'review/invalid-address'],
    88=>['A'=>$suffix], 89=>['A'=>$spam], 90=>['A'=>$suffix], 91=>['C'=>$brand], 92=>['C'=>$inbox],
    96=>['A'=>'review/invalid-idn'], 97=>['A'=>$spam], 98=>['C'=>$brand],
    115=>['A'=>$allow], 116=>['A'=>$block], 117=>['A'=>$suffix], 118=>['A'=>$spam,'C'=>$inbox],
    121=>['A'=>$suffix], 126=>['A'=>$block],
];
foreach (range(61,65) as $id) {
    $cases[$id] = ['A'=>$spam];
}
$errors = [
    113=>['allow.list entry 1', 'invalid list entry'], 114=>['allow.list entry 1', 'invalid list entry'],
    119=>['profiles.conf requires', 'missing configuration'], 120=>['missing.list requires', 'missing list'],
    122=>['known profile', 'unknown profile'], 123=>['default must', 'invalid default'],
    124=>['repeated setting', 'duplicate setting'], 125=>['distinct target', 'missing target'],
];
$transport = [
    57=>'PDF bytes', 58=>'MIME parts and bytes', 59=>'unread original', 60=>'read original',
    61=>'unread target', 62=>'read target', 63=>'dry-run state', 64=>'failed delivery',
    65=>'repeat delivery', 116=>'single target action',
];

umask(0077);
$dir = sys_get_temp_dir() . '/rp2-' . bin2hex(random_bytes(12));
verify(mkdir($dir, 0700), 'private fixtures');
try {
    $matrix = file(__DIR__ . '/matrix.md', FILE_IGNORE_NEW_LINES);
    $recorded = array_values(array_filter($matrix, fn($line) => str_starts_with($line, '| RP2-')));
    $observed = [];
    echo "| ID | Alias | Enabled stages | Expected | Actual | Status | Transport pending |\n";
    echo "|---|---|---|---|---|---|---|\n";
    foreach (range(1,126) as $id) {
        $files = $base;
        if ($id >= 93 && $id <= 96) {
            $files['allow.list'][] = 'exact:xn--bcher-kva.rp2.test';
        }
        $files['profiles.conf'] = match ($id) {
            119 => null,
            120 => str_replace('allow.list', 'missing.list', $conf),
            121 => str_replace("whitelist = \"local.list\"\n", '', $conf),
            122 => str_replace('profile = "A"', 'profile = "unknown"', $conf),
            123 => preg_replace('/default = "spam"/', 'default = "UNBEKANNT"', $conf, 1),
            124 => str_replace('[profile A]', "[profile A]\nenabled = []", $conf),
            125 => $conf . section('delivery A', ['mode'=>'move']),
            default => $conf,
        };
        if ($id === 113 || $id === 114) {
            $files['allow.list'] = [$id === 113 ? 'address:probe@@rp2.test' : 'exact:*'];
        } elseif ($id === 115) {
            $files['allow.list'][] = 'exact:PARTNER.RP2.TEST';
        } elseif ($id === 116) {
            $files['deny.list'][] = $files['deny.list'][0];
        } elseif ($id === 117 || $id === 118) {
            $files['allow.list'] = $files['deny.list'] = $files['local.list'] = [];
        }
        $label = sprintf('RP2-%03d', $id);
        try {
            $cfg = snapshot($dir, $files);
        } catch (ConfigError $e) {
            verify(isset($errors[$id]) && str_contains($e->getMessage(), $errors[$id][0]), $label);
            $alias = in_array($id, [113,114,119,120], true) ? 'global' : 'A';
            $reason = 'reject/' . $errors[$id][1];
            $observed[] = "| $label | $alias | none | $reason | $reason | offline | — |";
            continue;
        }
        verify(isset($cases[$id]), "$label expected rejection");
        if ($id === 115 || $id === 116) {
            verify(count($cfg->warnings) === 1 && $cfg->mailbox('A')->lists === $central + ['local-whitelist'=>$local],
                "$label normalized duplicates");
        }
        $routes = new OfflineRoutes($cfg, []);
        foreach ($cases[$id] as $alias => $expected) {
            $enabled = $cfg->mailbox($alias)->profile->enabled;
            $names = implode(', ', array_column(array_reverse($enabled), 'value'));
            $run = $routes->profile($alias);
            $raw = headersFor($id);
            $decision = $run->evaluate($raw);
            $actual = $decision->action->value . '/' . $decision->reason;
            $status = isset($transport[$id]) ? 'partial' : 'offline';
            $remaining = $transport[$id] ?? '—';
            verify($actual === $expected && $decision == $run->evaluate($raw), "$label $alias $actual");
            $observed[] = "| $label | $alias | $names | $expected | $actual | $status | $remaining |";
        }
    }
    echo implode("\n", $observed) . "\n";
    verify($recorded === $observed, 'committed acceptance matrix matches observed rows');
    require __DIR__ . '/coexistence.php';
    if (extension_loaded('mbstring')) {
        require __DIR__ . '/advanced.php';
    }
} finally {
    foreach (array_keys($base) as $name) {
        if (is_file("$dir/$name")) {
            unlink("$dir/$name");
        }
    }
    rmdir($dir);
}
