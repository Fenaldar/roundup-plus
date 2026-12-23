<?php
declare(strict_types=1);

// Called by the synthetic CLI suite only. No production config or messages.
(static function (string $root): void {
    $base = "$root/brand-test";
    foreach ([$base,"$base/input","$base/legit","$base/edits"] as $dir) {
        mkdir($dir, 0700);
    }
    $config = "[central]\nblacklist = \"deny.list\"\nwhitelist = \"allow.list\"\n";
    $ids = [];
    foreach (['ADAC','DHL','PayPal','Amazon','DKB','Trade Republic','Consorsbank','Sparkasse','ING'] as $i=>$name) {
        $ids[] = "custom$i";
        $hosts = $name === 'Amazon' ? ['tree:amazon.es','exact:amazon.test'] : ["exact:brand$i.test"];
        $config .= "[brand custom$i]\nname = \"$name\"\nhosts = " . json_encode($hosts) . "\nconfusables = \"icu\"\n";
        if ($name === 'ING') {
            $config .= "titles = [\"Musterperson\"]\n";
        }
        if ($name === 'PayPal') {
            $config .= "aliases = [\"PRIVATEAlias\"]\n";
        }
    }
    foreach (['A'=>'spam','C'=>'inbox'] as $alias=>$default) {
        $stages = ['local-blacklist','central-blacklist','brands','central-whitelist'];
        if ($alias === 'A') {
            $stages[] = 'suffix';
        }
        $config .= "[profile $alias]\ndefault = \"$default\"\nbrands = " . json_encode($ids)
            . "\nenabled = " . json_encode($stages) . "\n" . ($alias === 'A' ? "suffixes = [\"de\"]\n" : '')
            . "[mailbox $alias]\nprofile = \"$alias\"\nblacklist = \"local.list\"\n";
    }
    file_put_contents("$base/profiles.conf", $config);
    file_put_contents("$base/deny.list", '["exact:blocked.test"]');
    file_put_contents("$base/local.list", '["exact:local.test"]');
    file_put_contents("$base/allow.list", '["exact:allow.test","exact:blocked.test","exact:local.test"]');
    file_put_contents("$base/extra.list", '["exact:extra.test"]');
    $changes = "vwbank add exact:partner.test\namazon remove exact:amazon.test\n";
    $edit = "$base/edits/brands.conf";
    file_put_contents($edit, $changes);
    $fixtures = [
        'Amazon <x@amazon.es>', 'Amazon <x@a.b.amazon.es>', 'ING <x@brand8.test>',
        'Ing. Musterperson <x@other.test>', 'PRIVATEAlias <x@allow.test>', 'VW Bank <x@partner.test>',
        'Volkswagen Bank <x@volkswagenbank.de.fake.test>', 'VW Bank <x@volkswagenbank.de>',
        'Bus N26 <x@other.test>', 'Avis de livraison <x@other.test>', 'Openbank <x@other.test>',
        'Amazon VW Bank <x@amazon.es>', 'PayPal <x@blocked.test>', 'PayPal <x@local.test>',
        'Amazon <x@amazon.test>', 'Neutral <x@extra.test>', 'Neutral <x@example.de>', 'broken@@test',
        "P\u{0430}yPal <x@foreign.test>", 'VW Bank <x@allow.test>', 'PayPal <x@foreign.test>',
        'Blue Stripe <x@other.test>', 'VW <x@other.test>', 'Frau Lidl <x@other.test>',
    ];
    $messages = $hash = [];
    foreach ($fixtures as $i=>$display) {
        $raw = "From: $display\r\nSubject: PRIVATE subject\r\n\r\nPRIVATE body $i";
        $name = sprintf('PRIVATE%02d.eml', $i);
        $messages[$name] = $raw;
        $hash[$i] = hash('sha256', $raw);
        file_put_contents("$base/input/$name", $raw);
    }
    $messages['duplicate.eml'] = $messages['PRIVATE00.eml'];
    file_put_contents("$base/input/duplicate.eml", $messages['duplicate.eml']);
    file_put_contents("$base/legit/one.eml", "From: PRIVATE <box@other.test>\r\n\r\nbody");
    $labels = "$base/manual.labels";
    file_put_contents($labels, "$hash[4] legitimate\n$hash[9] legitimate\n");
    $out = "$base/output";
    $args = ['--compare-brands','--labels',$labels,'--brand-dir',"$base/edits",$base,'A,C',
        "$base/input",$out,"$base/legit",'extra.list'];
    invokeBenchmark($args, true);
    invokeBenchmark($args, false);
    $manifest = json_decode(file_get_contents("$out/run-manifest.json"), true, 32, JSON_THROW_ON_ERROR);
    ensureBenchmark(is_file("$out/COMPLETE") && $manifest['unique_messages'] === 25 && $manifest['duplicates'] === 1
        && $manifest['datasets']['legitimate'] === 3 && strlen($manifest['git_commit']) === 40
        && strlen($manifest['classifications_sha256']) === 64, 'brand manifest and labels');
    $summary = readReport("$out/summary.csv");
    ensureBenchmark(count($summary) === 24 && array_unique(array_column($summary,'total')) === ['25'],
        'fixed input for all variants');
    $index = [];
    foreach (readReport("$out/brand-diagnostics.csv") as $row) {
        $index[$row['sha256']][$row['mailbox']][$row['extra_blacklist']][$row['variant']][] = $row;
    }
    $expect = function ($n,$group,$action,$reason,$box='c',$extra=0) use ($hash,$index): void {
        $row = $index[$hash[$n]][$box][$extra][$group][0];
        ensureBenchmark([$row['action'],$row['reason']] === [$action,$reason], "flow $n $box $group");
    };
    foreach ($manifest['variants'] as $v) {
        foreach ([0,1,2,3,22] as $n) {
            $expect($n,$v,'inbox','default');
        }
        $expect(1,$v,'spam','default','a');
        $expect(12,$v,'spam','central-blacklist');
        $expect(13,$v,'spam','local-blacklist');
        $expect(15,$v,'inbox','default');
        $expect(15,$v,'spam','central-blacklist','c',1);
        $expect(16,$v,'inbox','suffix','a');
        $expect(17,$v,'review','invalid-address');
    }
    $expect(4,'nine','spam','brands');
    $expect(5,'context','review','unavailable-brands');
    $expect(5,'domains','inbox','default');
    $expect(6,'nine','inbox','default');
    $expect(6,'all','spam','brands');
    $expect(7,'context','inbox','default');
    $expect(8,'all','review','unavailable-brands');
    $expect(8,'context','inbox','default');
    $expect(9,'observe','inbox','default');
    $expect(10,'context','review','unavailable-brands');
    $expect(10,'observe','inbox','default');
    $expect(14,'domains','review','unavailable-brands');
    $expect(18,'nine','spam','brands');
    $expect(19,'all','review','unavailable-brands');
    $expect(19,'observe','inbox','central-whitelist');
    ensureBenchmark(count($index[$hash[11]]['c'][0]['context']) === 2, 'two brand findings');
    $moves = readReport("$out/decision-transitions.csv");
    $matrix = readReport("$out/transition-matrix.csv");
    ensureBenchmark(count($moves) === 25 * 4 * 15 && count($matrix) === 4 * 2 * 15 * 9
        && array_sum(array_column($matrix,'count')) === count($moves), 'all pairs including unchanged');
    $types = [];
    foreach ($moves as $m) {
        $a = $m['old_action'];
        $b = $m['new_action'];
        $types["$a-$b"] = true;
        $spam = $m['dataset'] === 'spam';
        $gain = $a !== 'spam' && $b === 'spam';
        $loss = $a === 'spam' && $b !== 'spam';
        ensureBenchmark(array_map('intval', array_slice(array_values($m), -7)) === array_map('intval', [
            $gain && $spam,$loss && $spam,$gain && !$spam,$loss && !$spam,
            $b === 'review' && $a !== 'review',$a === 'review' && $b !== 'review',
            $a === $b && $m['old_reason'] !== $m['new_reason']]), 'paired labels and reasons');
    }
    ensureBenchmark(count($types) === 9 && array_sum(array_column($moves,'reason_only')) > 0, 'all transitions');
    foreach (glob("$out/*") as $file) {
        $data = file_get_contents($file);
        ensureBenchmark(!str_contains($data,'PRIVATE') && !str_contains($data,'@')
            && !str_contains($data,'partner.test') && !str_contains($data,$base), 'minimal local data');
    }
    if (class_exists(ZipArchive::class)) {
        makeArchive("$base/inputs.zip", $messages);
        $args[7] = "$base/inputs.zip";
        $args[8] = "$base/from-zip";
        invokeBenchmark($args, true);
        foreach (glob("$out/*") as $file) {
            ensureBenchmark(file_get_contents($file) === file_get_contents("$base/from-zip/" . basename($file)),
                'same EML and archive bytes');
        }
    }
    invokeBenchmark(['--compare-brands',$base,'C',"$base/input","$base/no-ham"], true);
    ensureBenchmark(readReport("$base/no-ham/summary.csv")[0]['false_positive_pct'] === 'NA'
        && readReport("$base/no-ham/summary.csv")[0]['total'] === '24', 'missing legitimate denominator');
    file_put_contents($edit, "stripe alias PRIVATEAliasTwo\n");
    invokeBenchmark(['--compare-brands','--brand-dir',"$base/edits",$base,'C',"$base/input","$base/alias"], true);
    ensureBenchmark(in_array('aliases', array_column(readReport("$base/alias/summary.csv"),'variant'), true)
        && !str_contains(file_get_contents("$base/alias/run-manifest.json"), 'PRIVATE'), 'isolated alias control');
    mkdir("$base/options", 0700);
    foreach (['PRIVATEAliasTwo','"=?UTF-8?Q?PayPal?="',"Pay\u{200B}Pal"] as $i=>$display) {
        file_put_contents("$base/options/$i.eml", "From: $display <x@other.test>\r\n\r\nbody");
    }
    file_put_contents("$base/profiles.conf", str_replace('[profile C]',
        "[profile C]\nquotedmime = \"on\"\ninvisiblebrands = \"on\"", $config));
    invokeBenchmark(['--compare-brands','--brand-dir',"$base/edits",$base,'C',"$base/options","$base/opt-run"], true);
    $options = array_column(readReport("$base/opt-run/summary.csv"), null, 'variant');
    ensureBenchmark($options['nine']['spam'] === '2' && $options['all']['spam'] === '2'
        && $options['context']['review'] === '2' && $options['observe']['review'] === '2'
        && $options['aliases']['review'] === '3', 'private alias isolated, parser review preserved');
    file_put_contents("$base/profiles.conf", $config);
    foreach (['vwbank alias VR','stripe alias PRIVATEAlias','unknown add exact:x.test','vwbank add tree:x.test','vwbank add exact:x.invalid',
        'vwbank add exact:amazonses.com','amazon remove exact:amazon.es','vwbank add exact:bad..test',
        "vwbank add exact:x.test\nvwbank remove exact:x.test",''] as $i=>$invalid) {
        file_put_contents($edit, $invalid);
        $args[8] = "$base/bad$i";
        invokeBenchmark($args, false);
        ensureBenchmark(!file_exists("$base/bad$i/COMPLETE"), 'bad edit rejected');
    }
    file_put_contents($edit, $changes);
    file_put_contents($labels, str_repeat('0',64) . " spam\n");
    $args[8] = "$base/incomplete";
    invokeBenchmark($args, false);
    ensureBenchmark(is_dir($args[8]) && !is_file("$base/incomplete/COMPLETE")
        && file_get_contents("$base/profiles.conf") === $config && file_get_contents($edit) === $changes,
        'late failure without completion or input writes');
    echo "Brand comparison: five controls plus private edits, all nine transitions passed\n";
})($root);
