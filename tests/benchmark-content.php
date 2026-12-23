<?php
declare(strict_types=1);

use Roundup\Benchmark\{BlacklistScope, ContentFeatures, ContentMime, ContentRules};

require_once __DIR__ . '/../sources/benchmark/ContentRun.php';

(static function (string $root): void {
    $scope = new BlacklistScope();
    $rules = new ContentRules(null);
    $make = static fn($subject,$body,$type='text/plain',$other='',$from='x@lab.test')=>
        "From: $from\r\n" . ($subject === null ? '' : "Subject: $subject\r\n")
        . "Content-Type: $type\r\n$other\r\n$body";
    $probe = static function ($raw) use ($scope,$rules) {
        $header = substr($raw,0,strpos($raw,"\r\n\r\n")+4);
        $m = new ContentMime($header,$raw);
        $f = new ContentFeatures($m,$header,$scope);
        $hits = $rules->hits($f);
        return [$f,$hits,ContentRules::score($hits)];
    };
    [$f,$hits,$score] = $probe($make("=?ISO-8859-1?Q?Dringend_R=FCckerstattung?=\r\n\t=?UTF-8?B?IQ==?=",
        base64_encode("K\u{200b}onto gesperrt Rеchnung Z A H L U N G"),'text/plain; charset=UTF-8',
        "Content-Transfer-Encoding: base64\r\n"));
    ensureBenchmark(!$f->mime->errors && str_contains($f->areas['subject'],'rückerstattung')
        && $f->areas['body'] === 'konto gesperrt rechnung zahlung' && isset($hits['body-obfuscated']), 'encoded and normalized');
    [$f] = $probe($make('Invoice','F=FCr Ihre Rechnung','text/plain; charset=ISO-8859-1',
        "Content-Transfer-Encoding: quoted-printable\r\n"));
    ensureBenchmark($f->areas['body'] === 'für ihre rechnung' && $f->languages === ['subject'=>'en','body'=>'de'], 'languages');
    $multi = static fn($parts,$name='b')=>"--$name\r\n" . implode("\r\n--$name\r\n",$parts) . "\r\n--$name--\r\n";
    $alt = $multi(["Content-Type: text/plain\r\n\r\nPay now","Content-Type: text/html\r\n\r\n<p>Pay&#32;now</p>"]);
    [$f,,$score] = $probe($make('Pay now',$alt,'multipart/alternative; boundary="b"'));
    ensureBenchmark(!$f->mime->errors && $score === [2,1], 'no duplicate payment');
    $nested = $multi(["Content-Type: multipart/alternative; boundary=b\r\n\r\n$alt",
        "Content-Type: message/rfc822\r\n\r\n" . $make('Amazon','DHL urgent enter your password')],'outer');
    [$f,,$score] = $probe($make('Pay now',$nested,'multipart/related; boundary=outer'));
    ensureBenchmark(!$f->mime->errors && $score === [2,1] && isset($f->brands['embedded']['amazon']), 'embedded isolation');
    [$f,,$score] = $probe($make('Re: ING',"Hi\r\n> PayPal urgent pay now\r\n-- \r\nAmazon enter your password"));
    ensureBenchmark($score === [0,0] && isset($f->brands['quoted']['paypal'],$f->brands['footer']['amazon']), 'quote and footer');
    $html = '<head><style>body{}</style></head><script>enter your password</script>'
        . '<blockquote>Urgent pay now</blockquote><form><div hidden>Pay now</div></form>'
        . '<a href="https://paypal.de@foreign.test:8080/paypal.de?PRIVATE=hidden">paypal.de</a>'
        . '<a href="https://paypal.de.other.test">link</a><a href="http://[::1]/">IP</a>'
        . '<a href="https://bücher.de">IDN</a><a href="/abc">local</a><img src="https://PRIVATE.test/p">';
    [$f,$hits] = $probe($make('PayPal',$html,'text/html'));
    ensureBenchmark(!$f->mime->errors && !isset($hits['body-password']) && !isset($hits['body-pay'])
        && count($f->mime->urls) === 5 && isset($f->brands['visible']['paypal']), 'inert HTML');
    foreach (['relative','ip','idn','brand-path','userinfo','port','brand-subdomain','brand-conflict','form','hidden'] as $name) {
        ensureBenchmark(isset($hits[$name]), "feature $name");
    }
    [$f,$hits] = $probe($make('Invoice','http://127.0.0.1 https://xn--bcher-kva.de https://%70aypa1.test https://bit.ly/abc'));
    ensureBenchmark(isset($hits['ip'],$hits['idn'],$hits['encoded-host'],$hits['lookalike'],$hits['shortener']), 'host diagnostics');
    $file = $make('Info','harmless','application/pdf',"Content-Disposition: attachment; filename=\"note.pdf.exe\"\r\n");
    [, $hits,$score] = $probe($file);
    ensureBenchmark(isset($hits['double'],$hits['executable']) && $score === [5,2], 'metadata only');
    [,$hits] = $probe($make('Info',"PK\x03\x04\0\0\1\0",'application/zip; name="note.zip"'));
    ensureBenchmark(isset($hits['encrypted-archive']), 'ZIP flag only');
    [$f] = $probe($make('Hello','ok','text/plain',"Authentication-Results: mx; spf=pass; dkim=pass\r\nReceived-SPF: fail\r\n"));
    ensureBenchmark($f->mime->auth === 'conflicting-untrusted','untrusted auth');
    ensureBenchmark($f->mime->authHints === ['spf'=>'conflicting','dkim'=>'claimed-pass','dmarc'=>'absent'], 'authentication hints');
    [$f,$hits] = $probe($make('PаyPal!!!','<img src="https://private.test">','text/html'));
    ensureBenchmark(isset($hits['subject-manipulated-brand'],$hits['image-only'],$hits['punctuation'])
        && ContentRules::score($hits) === [0,0], 'weak diagnostics do not block');
    [$f,$hits] = $probe($make('Status','<p>Verify your account and enter your password</p>','text/html'));
    ensureBenchmark(ContentRules::score($hits) === [5,2], 'security combination');
    $deep = "Content-Type: text/plain\r\n\r\nHello";
    for ($i=0;$i<10;++$i) {
        $deep = "Content-Type: multipart/mixed; boundary=d$i\r\n\r\n" . $multi([$deep],"d$i");
    }
    foreach ([
        $make(null,'')=>'subject-missing',$make('','')=>'subject-empty',
        $make("one\r\nSubject: two",'')=>'subject-multiple',
        $make(str_repeat('A',8193),'')=>'subject-limit',
        $make('=?unknown?Q?abc?=','')=>'subject-encoding',
        $make('ok','text','text/plain; charset=NOTREAL')=>'charset',
        $make('ok','!!!!','text/plain',"Content-Transfer-Encoding: base64\r\n")=>'invalid-base64',
        $make('ok','=GG','text/plain',"Content-Transfer-Encoding: quoted-printable\r\n")=>'invalid-quoted-printable',
        $make('ok','--bad','multipart/mixed; boundary=missing')=>'boundary',
        $make('ok','cipher','multipart/encrypted')=>'encrypted',
        $make('ok','<!DOCTYPE x [<!ENTITY x SYSTEM "file:///x">]>','text/html')=>'html-declaration',
        $make('ok','<script>','text/html')=>'html-incomplete',
        $make('ok',str_repeat('https://a.test ',129))=>'url-limit',
        $make('ok',str_repeat('a',524289))=>'decoded-limit',
        $make('ok',$multi(array_fill(0,65,"Content-Type: text/plain\r\n\r\nX")),'multipart/mixed; boundary=b')=>'part-limit',
        "From: x@lab.test\r\nSubject: Info\r\n$deep"=>'part-limit',
    ] as $raw=>$error) {
        ensureBenchmark(isset($probe($raw)[0]->mime->errors[$error]),$error);
    }
    foreach (['Rechnung und Gutschrift','Mahnung Zahlung dringend','Angebot Bestellung','Ihre DHL Lieferung',
        'Kundenanfrage zu Amazon','Behörde Terminbestätigung','DKB ING Konto','Versicherung',
        'HR Personalverwaltung','Steuerberatung','Newsletter Sonderangebot','Kursanmeldung',
        'Re: PayPal Rechnung','Volkswagen Bank Finanzierung','Passwort','Your payment receipt'] as $subject) {
        [$f,,$score] = $probe($make($subject,'Thank you https://tracking.test/PRIVATE'));
        ensureBenchmark(!$f->mime->errors && $score[1] < 2, 'business cases');
    }
    $base = "$root/brand-test";
    $b = "$root/content";
    foreach ([$b,"$b/eml","$b/legit"] as $dir) {
        mkdir($dir,0700);
    }
    $messages = [
        'a.eml'=>$make('Urgent pay now','Enter your password'),
        'b.eml'=>$make('Urgent pay now','Enter your password','text/plain','','x@allow.test'),
        'c.eml'=>$make(null,'broken','text/plain','','x@blocked.test'),
        'd.eml'=>$make('Info','text','multipart/encrypted'),
        'e.eml'=>$make('Info','PRIVATE sentinel text','text/plain','','PayPal <x@fake.test>'),
        'f.eml'=>$make('Info','PRIVATE sentinel text','text/plain','','x@extra.test'),
        'g.eml'=>$make('PayPal',$html,'text/html'),
        'h.eml'=>$make('Info','PRIVATE sentinel text','text/plain','','bad@@test'),
        'i.eml'=>$file,
    ];
    $messages['j.eml'] = $messages['a.eml'];
    foreach ($messages as $name=>$raw) {
        file_put_contents("$b/eml/$name",$raw);
    }
    makeArchive("$b/data.zip",$messages);
    file_put_contents("$b/legit/one.eml",$make('Invoice','See attached PDF','application/pdf; name="a.pdf"'));
    file_put_contents("$b/dev.labels",hash('sha256',$messages['b.eml']) . " legitimate\n");
    $rule = ['id'=>'P001','area'=>'body','description'=>'PRIVATE trial','reason'=>'PRIVATE example',
        'family'=>'credentials','op'=>'phrase','value'=>'enter your password','points'=>3,
        'all'=>['body-password'],'any'=>['body-password'],'not'=>['body-pay']];
    file_put_contents("$b/rules.json",json_encode([$rule]));
    $regex = ['op'=>'regex','value'=>'enter your passwor d?|enter your password'] + $rule;
    file_put_contents("$b/regex.json",json_encode([$regex]));
    ensureBenchmark(isset((new ContentRules("$b/regex.json"))->hits($probe($messages['a.eml'])[0])['P001']), 'restricted regex');
    $args = ['--compare-content','--development','--labels',"$b/dev.labels",'--rules',"$b/rules.json",
        '--variants','subject,body,links,structure,attachments,combined,scored,observe,review',
        '--thresholds','3,5,8,10',$base,'A,C'];
    $run = [...$args,"$b/eml","$b/out","$b/legit",'extra.list'];
    invokeBenchmark($run,true);
    invokeBenchmark($run,false);
    invokeBenchmark([...$args,"$b/data.zip","$b/zip","$b/legit",'extra.list'],true);
    foreach (glob("$b/out/*") as $path) {
        $data = file_get_contents($path);
        ensureBenchmark(!preg_match('/PRIVATE[ =]|@|https?:|sentinel|\.test|note\.pdf|enter your|\.eml/i',$data)
            && $data === file_get_contents("$b/zip/" . basename($path)), 'content privacy and ZIP parity');
    }
    $read = fn($name)=>readReport("$b/out/$name.csv");
    $manifest = json_decode(file_get_contents("$b/out/run-manifest.json"),true);
    ensureBenchmark($manifest['unique_messages'] === 10 && $manifest['duplicates'] === 1
        && $manifest['datasets']['legitimate'] === 2 && is_file("$b/out/COMPLETE"), 'content inventory');
    $rows = fn($name)=>array_column(array_filter($read($name),fn($r)=>$r['mailbox']==='c'),null,'variant');
    $inc = $rows('incremental-detection');
    $summary = $rows('content-summary');
    ensureBenchmark($inc['baseline']['blacklist'] === '2' && $inc['baseline']['brand'] === '1'
        && $inc['A-subject']['new_false_positive'] === '1' && $inc['B-subject']['new_false_positive'] === '0'
        && $inc['A-scored-5']['new_spam'] > $inc['A-scored-10']['new_spam']
        && $inc['observe']['new_spam'] === '0' && $inc['A-body']['new_spam'] === '0', 'AB models and threshold');
    ensureBenchmark($summary['observe']['review'] === $summary['baseline']['review']
        && $summary['A-review']['review'] === '2' && $summary['baseline']['errors'] === '2', 'technical isolation');
    $pairs = 24 * 23 / 2;
    ensureBenchmark(count($read('transition-matrix')) == 2*2*9*$pairs && count($read('decision-transitions')) == 20*$pairs
        && in_array('P001',array_column($read('rule-summary'),'rule'),true), 'complete pairs and private rules');
    $mode = ['--analyze-content','--development'];
    file_put_contents("$b/fixed.list",'["exact:extra.test"]');
    invokeBenchmark([...$mode,'--strategy','context','--private','--blacklist',"$b/fixed.list",$base,'C',"$b/eml","$b/private"],true);
    ensureBenchmark(is_file("$b/private/private-candidates.csv") && !is_file("$b/out/private-evidence.csv")
        && readReport("$b/private/content-summary.csv")[0]['false_positive_pct'] === 'NA','private opt-in');
    mkdir("$b/big",0700);
    file_put_contents("$b/big/a.eml",$make('Info',str_repeat('x',4194305)));
    invokeBenchmark([...$mode,$base,'C',"$b/big","$b/large"],true);
    ensureBenchmark(readReport("$b/large/analysis-errors.csv")[0]['code'] === 'message-limit','stream cap');
    foreach ([['op'=>'regex','value'=>'(a+)+'],['points'=>4],['id'=>'PII'],['not'=>['unknown']],['extra'=>1]] as $i=>$bad) {
        file_put_contents("$b/rules.json",json_encode([$bad+$rule]));
        invokeBenchmark([...$mode,'--rules',"$b/rules.json",$base,'C',"$b/eml","$b/err$i"],false);
        ensureBenchmark(!is_file("$b/err$i/COMPLETE"),'bad private rules');
    }
    invokeBenchmark(['--compare-content','--development',$base,'C',"$b/eml","$b/implicit"],false);
    file_put_contents("$b/rules.json",str_replace('"points":3','"points":0,"points":3',json_encode([$rule])));
    invokeBenchmark([...$mode,'--rules',"$b/rules.json",$base,'C',"$b/eml","$b/duplicate-key"],false);
    invokeBenchmark(['--compare-content','--development','--variants','scored','--thresholds','0',$base,'C',"$b/eml","$b/zero"],false);
    invokeBenchmark(['--analyze-content','--validation',$base,'C',"$b/eml","$b/validation"],false);
    file_put_contents("$b/dev.labels",str_repeat('0',64) . " spam\n");
    invokeBenchmark([...$mode,'--labels',"$b/dev.labels",$base,'C',"$b/eml","$b/late"],false);
    ensureBenchmark(!file_exists("$b/late/COMPLETE"),'no marker after error');
    echo "Offline content analysis, two models and all paired transitions passed\n";
})($root);
