<?php
declare(strict_types=1);

// Identical From and Subject, different body bytes, and two renamed copies.
$in = "$root/mixed-labels";
$other = "$root/also-legitimate";
mkdir($in, 0700);
mkdir($other, 0700);
$messages = [];
// Cross a read boundary without triggering the intentional 200:1 ZIP guard.
$body = implode('', array_map(fn($n) => hash('sha256', "fixture-$n"), range(1,1100)));
for ($i = 1; $i <= 24; ++$i) {
    $text = "From: PayPal <user@same.example.test>\r\nSubject: sample\r\n\r\n" . $body . $i;
    $messages[sprintf('%02d.eml', $i)] = $text;
}
$messages['renamed.eml'] = $messages['01.eml'];
foreach ($messages as $name => $raw) {
    file_put_contents("$in/$name", $raw);
}
file_put_contents("$other/copy.eml", $messages['02.eml']);
invokeBenchmark(['--inventory',$in,"$root/index",$other], true);
$index = readReport("$root/index/inventory.csv");
ensureBenchmark(count($index) === 26 && $index[24]['duplicate_of'] === 'spam-00001'
    && $index[25]['duplicate_of'] === 'spam-00002'
    && $index[0]['sha256'] === hash('sha256', $messages['01.eml'])
    && $index[0]['sha256'] !== $index[1]['sha256'], 'full EML identity and duplicates');
$path = "$root/manual.labels";
$manual = "# Synthetic labels\n";
foreach (array_slice($index, 0, 12) as $entry) {
    $manual .= $entry['sha256'] . " legitimate\n";
}
$manual .= strtoupper($index[0]['sha256']) . " legitimate\n";
file_put_contents($path, $manual);
$cmd = ['--labels',$path,$root,'A',$in,"$root/classified",$other];
invokeBenchmark($cmd, true);
$stats = readReport("$root/classified/summary.csv");
$byPopulation = array_column($stats, null, 'dataset');
ensureBenchmark(count($stats) === 6 && count(readReport("$root/classified/samples.csv")) === 72
    && $byPopulation['spam']['total'] === '12' && $byPopulation['legitimate']['total'] === '12'
    && $byPopulation['spam']['detection_pct'] === '100.0000'
    && $byPopulation['legitimate']['false_positive_pct'] === '100.0000'
    && $byPopulation['legitimate']['detection_pct'] === ''
    && $byPopulation['spam']['false_positive_pct'] === '', 'labels change truth only, not decisions');
$audit = readReport("$root/classified/assignments.csv");
ensureBenchmark(count($audit) === 26 && $audit[25]['status'] === 'duplicate'
    && $audit[25]['sample_id'] === $audit[1]['sample_id'], 'audit duplicates');
$cmd[5] = "$root/targeted-labels";
invokeBenchmark(['--compare-targeted', ...$cmd], true);
foreach (['strict','mime','fold','invisible','combined'] as $variant) {
    ensureBenchmark(readReport("$root/targeted-labels/$variant/summary.csv") === $stats, 'targeted ground truth');
}
ensureBenchmark(readReport("$root/targeted-labels/changes.csv") === [], 'no ordinary changes');
$cmd[5] = "$root/paired-labels";
invokeBenchmark(['--compare-review', ...$cmd], true);
foreach (['baseline','optimized'] as $name) {
    ensureBenchmark(readReport("$root/paired-labels/$name/summary.csv") === $stats, 'paired ground truth');
}
if (class_exists(ZipArchive::class)) {
    makeArchive("$root/labels.zip", $messages);
    $beforeZip = hash_file('sha256', "$root/labels.zip");
    $cmd[4] = "$root/labels.zip";
    $cmd[5] = "$root/zip-labels";
    invokeBenchmark($cmd, true);
    ensureBenchmark(readReport("$root/zip-labels/summary.csv") === $stats
        && hash_file('sha256', "$root/labels.zip") === $beforeZip, 'same labels on untouched ZIP');
}
ensureBenchmark(file_get_contents($path) === $manual && file_get_contents("$in/01.eml") === $messages['01.eml']
    && file_get_contents("$root/deny.list") === '[]', 'never change source, labels or rules');
foreach ([
    $manual . str_repeat('0',64) . ' spam', $manual . $index[1]['sha256'] . ' spam',
    $index[0]['sha256'] . ' maybe', 'unknown legitimate', '# unresolved cross-population conflict',
] as $i => $invalid) {
    file_put_contents($path, $invalid);
    $cmd[5] = "$root/invalid-labels-$i";
    $error = invokeBenchmark($cmd, false);
    ensureBenchmark(str_contains($error, 'invalid-private-configuration') && !is_file("$cmd[5]/COMPLETE"),
        'invalid labels fail closed');
}
file_put_contents($path, $index[1]['sha256'] . " spam\n");
invokeBenchmark(['--labels',$path,$root,'A',$in,"$root/override",$other], true);
$stats = readReport("$root/override/summary.csv");
ensureBenchmark(count($stats) === 3 && $stats[0]['dataset'] === 'spam' && $stats[0]['total'] === '24',
    'explicit spam label wins across populations');
echo "Manual labels, full-message SHA-256, duplicate and conflict tests passed\n";
