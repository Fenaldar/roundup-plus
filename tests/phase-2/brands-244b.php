<?php
declare(strict_types=1);

use Roundup\Tests\BrandPrototype;

require_once __DIR__ . '/BrandPrototype.php';

// Each row is a synthetic display, From host, and expected stage results for
// nine / all / context / observe. Only local strings, no raw message inputs.
(static function (): void {
    $probe = new BrandPrototype();
    $count = 0;
    $check = static function (string $display, string $domain, string $grid, array $context,
        string $extra = '') use ($probe, &$count): void {
        ++$count;
        $block = "From: $display <fixture@$domain>\r\n$extra\r\n";
        foreach (BrandPrototype::GROUPS as $i => $group) {
            $result = $probe->evaluate($block, $group);
            $expected = ['N'=>'next', 'R'=>'review', 'S'=>'spam'][$grid[$i]];
            if ($result['action'] !== $expected || ($group === 'context' && $result['hits'] !== $context)) {
                throw new RuntimeException("Synthetic 244b #$count $group " . json_encode($result));
            }
        }
    };
    $vw = ['vwbank'=>'compatible'];
    foreach (['Volkswagen Bank','VW Bank','Volkswagen Financial Services','VW Financial Services',
        'Test Volkswagen Bank Service','=?UTF-8?Q?VW_Bank?='] as $name) {
        $check($name, 'volkswagenbank.de', 'NNNN', $vw);
        $check($name, 'volkswagenbank.de.fake.test', 'NSSS', ['vwbank'=>'deceptive-host']);
    }
    foreach (['VW','VW Club','Volkswagen','VR','VR Virtual Reality','Virtual Reality','VW Banking'] as $name) {
        $check($name, 'other.test', 'NNNN', []);
    }
    foreach (['vwbank.de','vwfs.de','vwfs.com'] as $host) {
        $check('VW Bank', $host, 'NRRN', ['vwbank'=>'unresolved']);
    }
    foreach (['volkswagenbank-de.test','voIkswagenbank.test','notice.volkswagenbank.de','reply.example.test','bounce.example.test'] as $host) {
        $check('VW Bank', $host, 'NRRN', ['vwbank'=>'different-host']);
    }
    $check("V\u{043E}lkswagen Bank", 'other.test', 'NRRN', ['vwbank'=>'unicode']);
    $check("VW B\u{0430}nk", 'other.test', 'NRRN', ['vwbank'=>'unicode']);
    $check("Volkswagen\u{2060} Bank", 'other.test', 'RRRR', []);
    $check('VW Bank', 'volkswagenbank.de', 'NNNN', $vw,
        "Reply-To: reply@service.test\r\nReturn-Path: <bounce@return.test>\r\nX-Test-Provider: Synthetic\r\n");

    // Provider names and self-asserted authentication never authorize a domain.
    foreach (['relay-a.test','relay-b.test','shared.test','tenant.test','bulk.test','outbound.test'] as $provider) {
        $meta = "X-Test-Provider: $provider\r\nReply-To: a@different.test\r\nReturn-Path: <x@bounce.test>\r\n";
        $check('DKB', 'dkb.de', 'NNNN', ['dkb'=>'compatible'], $meta);
        $check('DKB', 'emails.dkb.de', 'RRRN', ['dkb'=>'unresolved'], $meta);
        $check('DKB', 'dkb.de.fake.test', 'SSSS', ['dkb'=>'deceptive-host'], $meta);
    }
    $fake = "Authentication-Results: mx.test; dkim=pass header.d=fake.test; spf=pass smtp.mailfrom=fake.test;"
        . " dmarc=pass header.from=fake.test\r\n";
    $check('DKB', 'dkb.de.fake.test', 'SSSS', ['dkb'=>'deceptive-host'], $fake);
    $check('DKB', 'other.test', 'RRRN', ['dkb'=>'different-host'], $fake . $fake);
    $check('DKB', 'dkb.de', 'NNNN', ['dkb'=>'compatible'], "Authentication-Results: mx.test; dmarc=fail\r\n");
    $check('DKB', 'dkb.de', 'RRRR', [], "X-Test: value\r\n Authentication-Results: mx.test; spf=pass\r\n");
    $check('VW Bank', 'volkswagenbank.de', 'RRRR', [], "From: second@other.test\r\n");
    $check('Trade Republic', 'news.traderepublic.com', 'NNNN', ['trade'=>'compatible'],
        "Reply-To: example@reply.test\r\nReturn-Path: <x@other.test>\r\n");
    $check('ING', 'info.ing.de', 'RRRN', ['ing'=>'unresolved'], "Reply-To: example@reply.test\r\n");
    $check('ING', 'watchlistmailings.de', 'NNNN', ['ing'=>'compatible']);
    $check('ING', 'ing.de', 'RRRN', ['ing'=>'unresolved']);
    $check('ING', 'other.test', 'RRRN', ['ing'=>'different-host'], "Reply-To: x@watchlistmailings.de\r\n");

    // Known false positives: these are legitimate non-brand uses by construction.
    $check('Ing. Beispiel', 'other.test', 'RRRN', ['ing'=>'context']);
    foreach (['Avis de livraison'=>'avis','Blue Stripe'=>'stripe','Finom étel'=>'finom','Frau Lidl'=>'lidl'] as $name=>$id) {
        $check($name, 'other.test', 'NRNN', [$id=>'collision']);
    }
    $check('Bus N26', 'other.test', 'NRNN', ['n26'=>'partial']);
    $check('N26', 'other.test', 'NRRN', ['n26'=>'different-host']);
    $check('AVIS', 'other.test', 'NRRN', ['avis'=>'context']);
    $check('VR Bank', 'other.test', 'NRNN', ['vrbank'=>'observe']);
    $check('Sparkasse', 'haspa.de', 'RRNN', ['sparkasse'=>'observe']);
    foreach (['Openbank'=>'openbank','SumUp'=>'sumup','EDEKA'=>'edeka','NinjaTrader'=>'ninja',
        'BZSt'=>'bzst','Barclays'=>'barclays','Mercedes-Benz'=>'mercedes'] as $name=>$id) {
        $check($name, 'other.test', 'NRRN', [$id=>'no-host']);
    }
    $check('DKB VW Bank', 'dkb.de', 'NRRN', ['dkb'=>'compatible','vwbank'=>'different-host']);
    $check('VW Bank DKB', 'dkb.de.fake.test', 'SSSS', ['dkb'=>'deceptive-host','vwbank'=>'different-host']);
    $check('Volksbank DKB', 'dkb.de', 'NRNN', ['dkb'=>'compatible','vrbank'=>'observe']);
    $check('VW Bank Volkswagen Bank', 'volkswagenbank.de', 'NNNN', $vw);
    echo "$count synthetic 244b cases, ", 4 * $count, " stage decisions passed\n";
})();
