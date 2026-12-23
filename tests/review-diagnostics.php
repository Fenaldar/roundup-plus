<?php
declare(strict_types=1);

// Included by tests/benchmark.php within its isolated fixture directory.
$cases = [
    '01.eml'=>"From: \"=?UTF-8?Q?PRIVATE?=\" <x@example.test>",
    '02.eml'=>"From: PRIVATE <x@example.test>\r\n From: y@example.test",
    '03.eml'=>"From: =?UTF-8?Q?PRI=E2=80=8BVATE?= <x@example.test>",
    '04.eml'=>"From: PRIVATE <x@@example.test>",
    '05.eml'=>"From: =?broken <x@example.test>",
    '06.eml'=>"From: PRIVATE <x@example.test>\r\nSubject: \x01PRIVATE",
    '07.eml'=>"From: PayPal (=?UTF-8?Q?PRIVATE?=) <x@example.test>",
    '08.eml'=>"From: =?UTF-8*de?Q?PayPal?= <x@example.test>",
    '09.eml'=>"From: PRIVATE <x@example.test>",
    '10.eml'=>"From: PayPal <x@example.test>",
    '11.eml'=>"From: PRIVATE <x@example.test>\r\nSubject: PRIVATE\r\n To: z@example.test",
    '12.eml'=>"From: PRIVATE <x@example.test>\r\nX-PRIVATE: \x02PRIVATE",
];
mkdir("$root/diag", 0700);
foreach ($cases as $name => $block) {
    $cases[$name] = "$block\r\n\r\nPRIVATE BODY";
    file_put_contents("$root/diag/$name", $cases[$name]);
}
$command = ['--compare-review',$root,'A,B',"$root/diag","$root/compare","$root/ham",'extra.list'];
invokeBenchmark($command, true);
invokeBenchmark($command, false);
ensureBenchmark(is_file("$root/compare/COMPLETE"), 'comparison complete');
foreach (['baseline'=>10,'optimized'=>8] as $revision => $count) {
    $dir = "$root/compare/$revision";
    $diagnostics = readReport("$dir/review-diagnostics.csv");
    $totals = readReport("$dir/summary.csv");
    $reasons = readReport("$dir/review-reasons.csv");
    ensureBenchmark(count($diagnostics) === 12 * $count && count($totals) === 24, 'one row per review');
    ensureBenchmark(!file_exists("$dir/samples.csv") && !str_contains(json_encode($diagnostics), 'PRIVATE')
        && !str_contains(json_encode($diagnostics), '@'), 'no header data');
    ensureBenchmark($totals[0]['total'] === '12' && (int)$totals[0]['review'] === $count
        && (int)$totals[0]['spam'] === 11 - $count && $totals[0]['inbox'] === '1'
        && $totals[0]['review_pct'] === ($count === 10 ? '83.3333' : '66.6667')
        && $totals[0]['detection_pct'] === ($count === 10 ? '8.3333' : '25.0000')
        && $totals[13]['false_positive_pct'] === '100.0000', 'paired rates and denominators');
    $unique = array_filter($reasons, fn($row) => $row['mailbox'] === '*');
    ensureBenchmark(array_sum(array_column($unique, 'samples')) === $count
        && array_column($unique, 'samples', 'reason')['ambiguous-fold'] === '2', 'deduplicate variants');
    $byId = array_column($diagnostics, null, 'sample_id');
    ensureBenchmark($byId['spam-00001']['detail'] === 'mime-in-quotes'
        && $byId['spam-00001']['quote'] === '1' && $byId['spam-00001']['mime'] === '1'
        && $byId['spam-00002']['position'] === 'line 2' && $byId['spam-00002']['fold'] === '1'
        && $byId['spam-00003']['codepoints'] === 'U+200B'
        && $byId['spam-00004']['stage'] === 'SenderParser::parse'
        && $byId['spam-00005']['stage'] === 'DisplayName::encodedWord'
        && $byId['spam-00006']['position'] === 'line 2, byte 10'
        && $byId['spam-00011']['header'] === 'subject' && $byId['spam-00012']['header'] === 'other',
        'safe location and metadata');
}
if (class_exists(ZipArchive::class)) {
    makeArchive("$root/diag.zip", $cases);
    $command[3] = "$root/diag.zip";
    $command[4] = "$root/compare-zip";
    invokeBenchmark($command, true);
    foreach (['baseline','optimized'] as $revision) {
        foreach (['summary.csv','review-reasons.csv','review-diagnostics.csv'] as $file) {
            ensureBenchmark(file_get_contents("$root/compare/$revision/$file")
                === file_get_contents("$root/compare-zip/$revision/$file"), 'diagnostic ZIP equivalence');
        }
    }
    mkdir("$root/archives", 0700);
    makeArchive("$root/archives/one.zip", array_slice($cases, 0, 6, true));
    makeArchive("$root/archives/two.ZIP", array_slice($cases, 6, null, true));
    $command[3] = "$root/archives";
    $command[4] = "$root/collection";
    invokeBenchmark($command, true);
    ensureBenchmark(readReport("$root/collection/optimized/summary.csv") === $totals
        && readReport("$root/collection/optimized/review-diagnostics.csv")[0]['source'] === 'one.zip/01.eml',
        'multi-archive sample accounting');
    file_put_contents("$root/archives/sample.eml", $cases['01.eml']);
    $command[4] = "$root/mixed";
    invokeBenchmark($command, false);
    $command[3] = "$root/bad0.zip";
    $command[4] = "$root/diagnostic-reject";
    invokeBenchmark($command, false);
}
echo "Review comparison, diagnostic privacy and frequency checks passed\n";
