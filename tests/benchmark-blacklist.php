<?php
declare(strict_types=1);

use Roundup\Benchmark\BlacklistScope;

require_once __DIR__ . '/../sources/benchmark/Report.php';
require_once __DIR__ . '/../sources/benchmark/BlacklistScope.php';

(static function (string $root): void {
    $psl = new BlacklistScope();
    foreach (['x.a.co.uk'=>'a.co.uk','co.uk'=>null,'github.io'=>null,'a.github.io'=>'a.github.io',
        'a.b.ck'=>'a.b.ck','www.ck'=>'www.ck','x.city.kawasaki.jp'=>'city.kawasaki.jp',
        'a.unknowninvalid'=>null,'xn--bcher-kva.de'=>'xn--bcher-kva.de'] as $host=>$domain) {
        ensureBenchmark($psl->split($host)[0] === $domain, "suffix $host");
    }
    ensureBenchmark(BlacklistScope::overlaps('tree:a.test','address:"a@b"@sub.a.test')
        && !BlacklistScope::overlaps('exact:a.test','tree:sub.a.test')
        && !BlacklistScope::overlaps('tree:a.test','exact:ba.test'), 'scope boundaries');
    $b = "$root/black-analysis";
    foreach ([$b,"$b/eml","$b/zips"] as $dir) {
        mkdir($dir, 0700);
    }
    $config = file_get_contents("$root/brand-test/profiles.conf");
    $config = str_replace('[mailbox A]', "[mailbox A]\nwhitelist = \"local-allow.list\"", $config);
    file_put_contents("$b/profiles.conf", $config);
    file_put_contents("$b/local-allow.list", '["address:unseen@local.test"]');
    file_put_contents("$b/allow.list", '["exact:sub.guard.test","tree:trusted.test"]');
    file_put_contents("$b/deny.list", '["exact:blocked.test","tree:blocked.test"]');
    file_put_contents("$b/local.list", '[]');
    file_put_contents("$b/extra.list", '["exact:extra.test"]');
    file_put_contents("$b/private.list", '["company.test"]');
    $messages = [];
    $add = static function ($from,$subject,$day) use (&$messages,$b) {
        $i = count($messages);
        $name = sprintf('PRIVATE%03d.eml', $i);
        $raw = "From: $from\r\nReply-To: private@forbidden.test\r\nSubject: PRIVATE $subject\r\n"
            . "Date: $day Jan 2025 13:15:00 +0000\r\n\r\nPRIVATE $i";
        file_put_contents("$b/eml/$name", $raw);
        $messages[$name] = $raw;
        return hash('sha256', $raw);
    };
    $manual = '';
    foreach (['orange','green','yellow','blue','red'] as $i=>$subject) {
        $hash = $add('Single@unique.co.uk',$subject,$i+1);
        if ($i < 2) {
            $manual .= "$hash spam\n";
        }
    }
    foreach (['gmail.com','shopify.com','amazonses.com','company.test','tenant.github.io','brand0.test',
        'trusted.test','blocked.test','extra.test','mixed.test','local.test','co.uk','github.io'] as $host) {
        $add("a@$host",'alpha',1);
        $add("b@$host",'beta',2);
    }
    $manual .= $add('good@mixed.test','letter',3) . " legitimate\n";
    $add('a@p.branch.test','alpha',1);
    $add('b@q.branch.test','beta',2);
    $add('a@guard.test','alpha',1);
    $add('b@q.guard.test','beta',2);
    $add('a@bücher.de','alpha',1);
    $add('a@xn--bcher-kva.de','beta',2);
    $add('a@notgmail.com','alpha',1);
    $add('b@notgmail.com','beta',2);
    $add('PayPal <b@fake.test>','beta',2);
    $add('bad@@fake.test','beta',2);
    for ($i = 1; $i <= 10; ++$i) {
        $add('a@burst.test',"invoice $i",1);
    }
    file_put_contents("$b/manual.labels", $manual);
    file_put_contents("$b/eml/duplicate.eml", $messages['PRIVATE000.eml']);
    $messages['duplicate.eml'] = $messages['PRIVATE000.eml'];
    makeArchive("$b/data.zip",$messages);
    makeArchive("$b/zips/a.zip",array_slice($messages,0,2,true));
    makeArchive("$b/zips/b.zip",array_slice($messages,2,null,true));
    $mode = ['--analyze-blacklist','--development'];
    $options = [...$mode,'--protected',"$b/private.list",'--labels',"$b/manual.labels"];
    $all = [...$options,'--variants','existing-extra,address-only,exact-only,tree-only,conservative,extended'];
    $args = [...$all,'--private',$b,'A,C',"$b/eml","$b/out",'-','extra.list'];
    invokeBenchmark($args,true);
    invokeBenchmark($args,false);
    $list = fn($name)=>json_decode(file_get_contents("$b/out/$name-blacklist.list"), true, 5, JSON_THROW_ON_ERROR);
    $pool = $list('candidate');
    foreach (['address:Single@unique.co.uk','address:a@xn--bcher-kva.de','tree:branch.test',
        'exact:notgmail.com','exact:extra.test'] as $entry) {
        ensureBenchmark(in_array($entry,$pool,true), "candidate $entry");
    }
    ensureBenchmark(count($pool) === 5 && $list('conservative') === ['address:Single@unique.co.uk'],
        'scope, public suffixes, protected, conflicts, campaigns, prior detection');
    $read = fn($name)=>readReport("$b/out/$name.csv");
    $manifest = json_decode(file_get_contents("$b/out/run-manifest.json"),true);
    ensureBenchmark($manifest['unique_messages'] === count($messages)-1 && $manifest['duplicates'] === 1
        && $manifest['datasets']['legitimate'] === 1 && file_exists("$b/out/COMPLETE"), 'inventory');
    ensureBenchmark(count($read('transition-matrix')) === 2*21*2*9
        && count($read('decision-transitions')) === 2*21*(count($messages)-1), 'all pairs');
    $c = array_column(array_filter($read('incremental-detection'),fn($r)=>$r['mailbox']==='c'),null,'variant');
    ensureBenchmark($c['extended']['new_spam'] === '13' && $c['extended']['manual_new_spam'] === '2'
        && $c['extended']['baseline_brand'] === '1' && $c['extended']['baseline_blacklist'] === '2'
        && $c['existing-extra']['new_spam'] === '2', 'open profile increment');
    ensureBenchmark($read('incremental-detection')[0]['baseline_de_default'] > 0
        && count($read('threshold-comparison')) === 8 && count($read('blacklist-overlap')) > 0, 'strict profile');
    $conflicts = array_column($read('whitelist-conflicts'),'source');
    foreach (['a/local-whitelist','a/central-whitelist','brand','legitimate'] as $source) {
        ensureBenchmark(in_array($source,$conflicts,true), "conflict $source");
    }
    invokeBenchmark([...$all,$b,'A,C',"$b/data.zip","$b/zip",'-','extra.list'],true);
    foreach (glob("$b/zip/*") as $path) {
        $data = file_get_contents($path);
        ensureBenchmark(!preg_match('/@|PRIVATE[0-9 ]|unique\.co|\.test|gmail\.com|\.list$/i',$data)
            && !str_ends_with($path,'.list') && $data === file_get_contents("$b/out/" . basename($path)), 'private ZIP parity');
    }
    invokeBenchmark([...$options,'--variants','selected','--selected',"$b/out/conservative-blacklist.list",
        $b,'C',"$b/zips","$b/selected"],true);
    ensureBenchmark(readReport("$b/selected/incremental-detection.csv")[1]['new_spam'] === '5'
        && readReport("$b/selected/address-candidates.csv")[array_search('high',
            array_column(readReport("$b/selected/address-candidates.csv"),'priority'), true)]['archives'] === '2', 'selection and archives');
    invokeBenchmark([...$mode,'--thresholds','4,9',$b,'C',"$b/eml","$b/alone"],true);
    ensureBenchmark(readReport("$b/alone/blacklist-summary.csv")[0]['false_positive_pct'] === 'NA'
        && count(readReport("$b/alone/threshold-comparison.csv")) === 2, 'missing denominator');
    foreach (['word','observe','context','all','domains'] as $strategy) {
        invokeBenchmark([...$mode,'--strategy',$strategy,'--brand-dir',"$root/brand-test/edits",
            $b,'C',"$b/eml","$b/$strategy"],true);
    }
    foreach ([[],['--validation'],['--development','--thresholds','0'],['--development','--variants','unknown'],
        ['--development','--variants','selected','--selected',"$b/private.list"],
        ['--development','--strategy','aliases']] as $i=>$bad) {
        invokeBenchmark(['--analyze-blacklist',...$bad,$b,'C',"$b/eml","$b/error$i"],false);
        ensureBenchmark(!file_exists("$b/error$i/COMPLETE"), 'fail closed');
    }
    ensureBenchmark(file_get_contents("$b/deny.list") === '["exact:blocked.test","tree:blocked.test"]'
        && file_get_contents("$b/profiles.conf") === $config, 'unchanged policies');
    echo "Blacklist analysis synthetic regressions passed\n";
})($root);
