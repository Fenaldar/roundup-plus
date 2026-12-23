<?php
declare(strict_types=1);

// Synthetic subprocess tests only. Never accept operator inputs here.
umask(0077);
$root = sys_get_temp_dir() . '/rp-bench-' . bin2hex(random_bytes(10));
mkdir($root, 0700);
function ensureBenchmark(bool $ok, string $test): void
{
    if (!$ok) {
        throw new RuntimeException("Benchmark test failed: $test");
    }
}
function invokeBenchmark(array $args, bool $success): string
{
    $child = proc_open([PHP_BINARY, __DIR__ . '/../sources/benchmark.php', ...$args],
        [['pipe','r'],['pipe','w'],['pipe','w']], $pipes);
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($child);
    ensureBenchmark(!str_contains($output, '@') && !str_contains($output, 'PRIVATE')
        && !str_contains($output, sys_get_temp_dir()), 'sanitized console');
    ensureBenchmark($status === ($success ? 0 : 1), basename(end($args)) . " $output");
    return $output;
}
function readReport(string $path): array
{
    ensureBenchmark((fileperms($path) & 0777) === 0600, 'report permissions');
    $file = fopen($path, 'rb');
    $keys = fgetcsv($file, null, ',', '"', '');
    $rows = [];
    while (($row = fgetcsv($file, null, ',', '"', '')) !== false) {
        $rows[] = array_combine($keys, $row);
    }
    fclose($file);
    return $rows;
}
function makeArchive(string $path, array $files): void
{
    $zip = new ZipArchive();
    ensureBenchmark($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL) === true, 'create archive');
    foreach ($files as $name => $raw) {
        $zip->addFromString($name, $raw);
    }
    $zip->close();
}
try {
    invokeBenchmark(['--check'], true);
    mkdir("$root/spam", 0700);
    mkdir("$root/ham", 0700);
    $config = <<<'CONF'
[central]
blacklist = "deny.list"
[brand paypal]
name = "PayPal"
hosts = ["exact:paypal.example.test"]
[profile open]
enabled = ["brands","central-blacklist"]
brands = ["paypal"]
default = "inbox"
[profile bypass]
enabled = []
default = "inbox"
[mailbox A]
profile = "open"
[mailbox B]
profile = "bypass"
CONF;
    file_put_contents("$root/profiles.conf", $config);
    file_put_contents("$root/deny.list", '[]');
    file_put_contents("$root/extra.list", '["exact:extra.example.test"]');
    $samples = [
        'a.eml'=>"From: P\u{0430}yPal <p@other.example.test>\r\nSubject: =?UTF-8?B?VMOpc3Q=?=\r\n\r\nPRIVATE",
        'b.EML'=>"From: \"=PRIVATE\" <+tag@extra.example.test>\r\nSubject: =1+1\r\n\r\nPRIVATE BODY",
        'c.eml'=>"From: broken@@example.test\r\n\r\nPRIVATE",
        'd.eml'=>"From: PayPal <p@foreign.example.test>\r\nSubject: Hello\r\n there\r\n\r\nPRIVATE",
    ];
    foreach ($samples as $name => $raw) {
        file_put_contents("$root/spam/$name", $raw);
    }
    file_put_contents("$root/ham/ok.eml", "From: Test <p@extra.example.test>\r\n\r\nPRIVATE");
    $args = [$root, 'A,B', "$root/spam", "$root/results", "$root/ham", 'extra.list'];
    invokeBenchmark($args, true);
    $csv = readReport("$root/results/samples.csv");
    $summary = readReport("$root/results/summary.csv");
    ensureBenchmark(count($csv) === 60 && count($summary) === 24 && is_file("$root/results/COMPLETE"), 'matrix');
    ensureBenchmark($csv[4]['unicode_signal'] === 'confusable' && $csv[4]['detected_brand'] === 'PayPal'
        && $csv[4]['subject'] === 'Tést' && $csv[4]['reason'] === 'brands', 'Unicode and MIME');
    ensureBenchmark($csv[12]['display_name'] === "'=PRIVATE" && $csv[12]['subject'] === "'=1+1"
        && $csv[12]['sender'] === "'+tag@extra.example.test" && $csv[12]['manual_review'] !== '', 'CSV defense');
    ensureBenchmark($csv[24]['sender'] === '' && $csv[24]['action'] === 'review'
        && $csv[36]['subject'] === 'Hello there' && $csv[48]['manual_review'] === '', 'review and legitimate');
    ensureBenchmark($summary[5]['spam'] === '3' && $summary[5]['review'] === '1'
        && $summary[5]['detection_pct'] === '75.0000' && $summary[5]['unicode_delta_pp'] === '25.0000'
        && $summary[5]['blacklist_delta_pp'] === '25.0000' && $summary[11]['spam'] === '0'
        && $summary[17]['false_positive_pct'] === '100.0000', 'paired rates and disabled stages');
    ensureBenchmark(!str_contains(file_get_contents("$root/results/samples.csv"), 'PRIVATE BODY'), 'header only');
    invokeBenchmark($args, false);
    invokeBenchmark([$root,'A',"$root/spam","$root/bad",'-','../extra.list'], false);
    ensureBenchmark(file_get_contents("$root/profiles.conf") === $config
        && file_get_contents("$root/deny.list") === '[]', 'configuration unchanged');
    foreach ($samples as $name => $raw) {
        ensureBenchmark(file_get_contents("$root/spam/$name") === $raw, 'unchanged EML');
    }
    mkdir("$root/batch", 0700);
    for ($i = 0; $i < 120; ++$i) {
        file_put_contents("$root/batch/$i.eml", array_values($samples)[$i % 4]);
    }
    invokeBenchmark([$root,'A,B',"$root/batch","$root/volume",'-','extra.list'], true);
    $bulk = readReport("$root/volume/summary.csv");
    ensureBenchmark(count(readReport("$root/volume/samples.csv")) === 1440 && count($bulk) === 12
        && $bulk[5]['total'] === '120' && $bulk[5]['spam'] === '90' && $bulk[5]['review'] === '30'
        && $bulk[5]['unicode_delta_pp'] === '25.0000' && $bulk[5]['blacklist_delta_pp'] === '25.0000',
        '120 sample volume and denominators');
    echo "120 synthetic messages, 1440 decisions and 12 paired totals passed\n";
    $history = invokeBenchmark(['--count-reviews', "$root/volume"], true);
    ensureBenchmark(str_contains($history, 'samples=120 decisions=1440 review_any=30 review_all=30')
        && str_contains($history, 'invalid-address=30'), 'historical frequency audit');
    invokeBenchmark(['--count-reviews', "$root/spam"], false);
    mkdir("$root/invalid", 0700);
    foreach (["From: a@foreign.test\n\nPRIVATE", "From: a@foreign.test\r\n",
        "From: a@foreign.test\r\n" . str_repeat("X: test\r\n", 30000) . "\r\nPRIVATE"] as $i => $bad) {
        file_put_contents("$root/invalid/$i.eml", $bad);
    }
    invokeBenchmark([$root,'A',"$root/invalid","$root/reviews"], true);
    ensureBenchmark(readReport("$root/reviews/summary.csv")[0]['review'] === '3', 'preserve invalid headers');
    if (class_exists(ZipArchive::class)) {
        $sparse = fopen("$root/large.zip", 'xb');
        ftruncate($sparse, 268435457);
        fclose($sparse);
        invokeBenchmark([$root,'A',"$root/large.zip","$root/oversize"], false);
        ensureBenchmark(!file_exists("$root/oversize/COMPLETE"), 'oversized archive rejected');
        makeArchive("$root/input.zip", $samples);
        $before = hash_file('sha256', "$root/input.zip");
        $args[2] = "$root/input.zip";
        $args[3] = "$root/zipped";
        invokeBenchmark($args, true);
        ensureBenchmark($before === hash_file('sha256', "$root/input.zip")
            && $csv === readReport("$root/zipped/samples.csv") && $summary === readReport("$root/zipped/summary.csv"),
            'archive equivalence');
        foreach (['../escape.eml','/abs.eml','dir\\bad.eml','bomb.eml'] as $i => $name) {
            makeArchive("$root/bad$i.zip", [$name=>$i === 3 ? str_repeat('x', 1000000) : $samples['a.eml']]);
            invokeBenchmark([$root,'A',"$root/bad$i.zip","$root/reject$i"], false);
            ensureBenchmark(!is_file("$root/reject$i/COMPLETE"), 'unsafe archive rejected');
        }
        echo "ZIP stream, path and compression tests passed\n";
    }
    mkdir("$root/target", 0700);
    foreach ([
        "From: \"=?UTF-8?Q?PayPal?=\" <a@other.test>",
        "From: Pay\u{200B}Pal <a@other.test>",
        "X-Test: ok\r\n Authentication-Results: hidden\r\nFrom: a@other.test",
        "From: \"=?UTF-8?Q?Plain?=\" <a@other.test>",
    ] as $i => $header) {
        file_put_contents("$root/target/$i.eml", "$header\r\n\r\nbody");
    }
    invokeBenchmark(['--compare-targeted',$root,'A',"$root/target","$root/grid"], true);
    $changes = readReport("$root/grid/changes.csv");
    // Each signal affects its isolated variant and combined, in three ICU modes.
    $counts = array_count_values(array_column($changes, 'variant'));
    ensureBenchmark($counts == ['mime'=>3,'fold'=>3,'invisible'=>3,'combined'=>9]
        && count($changes) === 18 && array_sum(array_column($changes, 'new_spam')) === 12
        && array_sum(array_column($changes, 'new_inbox')) === 0, 'paired decision deltas');
    $folds = readReport("$root/grid/fold/review-diagnostics.csv");
    ensureBenchmark(in_array('authentication-results', array_column($folds, 'fold_target'), true),
        'bounded continuation target');
    file_put_contents("$root/profiles.conf", str_replace('[profile open]',
        "[profile open]\nquotedmime = \"on\"\ninvisiblebrands = \"on\"", $config));
    invokeBenchmark([$root,'A',"$root/target","$root/options"], true);
    ensureBenchmark(readReport("$root/options/summary.csv")[0]['spam'] === '2', 'profile switches');
    file_put_contents("$root/profiles.conf", $config);
    require __DIR__ . '/review-diagnostics.php';
    require __DIR__ . '/benchmark-labels.php';
    require __DIR__ . '/benchmark-brands.php';
    require __DIR__ . '/benchmark-blacklist.php';
    require __DIR__ . '/benchmark-content.php';
    symlink("$root/ham/ok.eml", "$root/spam/link.eml");
    invokeBenchmark([$root,'A',"$root/spam","$root/linked"], false);
    echo 'Private benchmark synthetic tests passed on PHP ', PHP_VERSION, ' ICU ', INTL_ICU_VERSION, "\n";
} finally {
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) {
        if ($item->isLink() || !$item->isDir()) {
            unlink($item->getPathname());
        } else {
            rmdir($item->getPathname());
        }
    }
    rmdir($root);
}
