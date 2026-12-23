<?php
declare(strict_types=1);

use Roundup\Profiles\{Configuration, Engine, Loader, Stage, Action};

require_once __DIR__ . '/../../sources/profiles/Configuration.php';

// Standalone synthetic catalog. No mailbox, network, operator inputs or list files.
function verifyBrandGrid(Configuration $config): void
{
    $engine = new Engine();
    $count = 0;
    $check = static function (string $display, string $domain, string $grid) use ($config, $engine, &$count): void {
        ++$count;
        foreach (str_split('ABCD') as $i => $alias) {
            $expected = match ($grid[$i]) {
                'B' => 'spam/brands',
                'D' => 'inbox/suffix',
                'X' => 'spam/default',
                'I' => 'inbox/default',
                'R' => 'review/unavailable-brands',
                'U' => 'review/invalid-unicode',
                'Q' => 'review/invalid-quoted-text',
            };
            $result = $engine->evaluate($config->mailbox($alias), "From: $display <fixture@$domain>\r\n\r\n");
            $actual = $result->action->value . '/' . $result->reason;
            if ($actual !== $expected) {
                throw new RuntimeException("Case $count $alias expected $expected got $actual");
            }
        }
    };
    $base = $config->mailbox('A')->profile->brands;
    $all = $config->mailbox('B')->profile->brands;
    if (array_keys($base) !== ['adac','dhl','paypal','amazon','dkb','trade','consors','sparkasse','ing']
        || count($all) !== 28 || array_intersect_key($all, $base) !== $base) {
        throw new RuntimeException('Unexpected brand groups');
    }
    foreach (str_split('ABCD') as $alias) {
        $box = $config->mailbox($alias);
        $p = $box->profile;
        $de = str_contains('AB', $alias);
        if ($p->brands !== (str_contains('AC', $alias) ? $base : $all)
            || $p->enabled !== ($de ? [Stage::Brands, Stage::Suffix] : [Stage::Brands])
            || $p->default !== ($de ? Action::Spam : Action::Inbox)
            || $p->suffixes !== ($de ? ['de'] : []) || $p->quotedMime || $p->invisibleBrands
            || array_filter($box->lists)) {
            throw new RuntimeException("Uncontrolled profile difference $alias");
        }
    }
    $table = fopen(__DIR__ . '/../../docs/brand-domain-research.csv', 'rb');
    $fields = fgetcsv($table, null, ',', '"', '');
    $approved = [];
    while (($row = fgetcsv($table, null, ',', '"', '')) !== false) {
        $r = array_combine($fields, $row);
        // Keep the 2.4.4a experiment reproducible as the research table evolves.
        if ($r['catalog_244a'] !== 'ja') {
            continue;
        }
        $id = $r['brand_id'];
        $domain = $r['domain'];
        $host = in_array("exact:$domain", $all[$id]['hosts'] ?? [], true) ? "exact:$domain" : '';
        if ($r['host_244a'] !== $host || !isset($all[$id]) || $all[$id]['name'] !== $r['brand']) {
            throw new RuntimeException('Research / rule mismatch');
        }
        if ($host !== '') {
            $approved[$id][] = $host;
            $check($r['brand'], $domain, str_ends_with($domain, '.de') ? 'DDII' : 'XXII');
        } else {
            // Expected treatment of unresolved senders, not a spam ground truth.
            $check($r['brand'], $domain, isset($base[$id]) ? 'BBBB' :
                (str_ends_with($domain, '.de') ? 'DBIB' : 'XBIB'));
        }
    }
    fclose($table);
    foreach ($all as $id => $brand) {
        if ($brand['hosts'] !== ($approved[$id] ?? ["exact:$id.invalid"]) || $brand['confusables']) {
            throw new RuntimeException("Unexpected host or Unicode mode $id");
        }
        $grid = isset($base[$id]) ? 'BBBB' : 'XBIB';
        foreach ([$brand['name'], ...$brand['aliases']] as $name) {
            $check($name, "$id-security.example.test", $grid);
        }
        $check('=?UTF-8?B?' . base64_encode($brand['name']) . '?=', 'other.example.test', $grid);
    }
    foreach (['Shipping', 'Engineering', 'VR Studio', 'Avisierung', 'pinstripe', 'Finometer',
        'Lidlington', 'N260', 'Open Banking', 'Sum up', 'Ninja Club', 'Mia Beispiel'] as $name) {
        $check($name, 'sender.example.test', 'XXII');
    }
    // Intentionally legitimate usages that reveal false positives.
    foreach (['Avis de livraison', 'Blue Stripe', 'Finom étel', 'Frau Lidl', 'Bus N26',
        'Die Elster', 'VR Bank Seminar'] as $name) {
        $check($name, 'sender.example.test', 'XBIB');
    }
    $check('Ing. Beispiel', 'sender.example.test', 'RRRR');
    $check('ING. Beispiel', 'sender.example.test', 'BBBB');
    $check('Amazon', 'notice.amazon.es', 'BBBB');
    $check('Amazon', 'amazon.es.example.test', 'BBBB');
    $check('Amazon', 'notamazon.es', 'BBBB');
    $check('DHL', 'dhl.de.example.test', 'BBBB');
    $check('PayPal Amazon', 'paypal.com', 'BBBB');
    $check('Amazon Stripe', 'amazon.es', 'XBIB');
    $check('Stripe Finom', 'stripe.com', 'XBIB');
    $check('DHL', 'DHL.DE', 'DDII');
    $check('=?UTF-8?Q?Trade_Republic?=', 'news.traderepublic.com', 'XXII');
    $check('"=?UTF-8?Q?Stripe?="', 'other.example.test', 'QQQQ');
    $check("Pay\u{200B}Pal", 'other.example.test', 'UUUU');
    $check("N\u{2060}26", 'other.example.test', 'UUUU');
    $check("P\u{0430}yPal", 'other.example.test', 'XXII'); // Cyrillic a, ICU off
    $check("Str\u{0456}pe", 'other.example.test', 'XXII');
    $check('Mia Beispiel', 'paypal-security.example.test', 'XXII');
    if ($count !== 238) {
        throw new RuntimeException('Historical fixture count changed');
    }
    echo "$count synthetic cases, ", 4 * $count, " decisions passed\n";
}

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    umask(0077);
    $dir = sys_get_temp_dir() . '/rp-grid-' . bin2hex(random_bytes(12));
    if (!mkdir($dir, 0700)) {
        throw new RuntimeException('Temporary directory unavailable');
    }
    try {
        $source = __DIR__ . '/../../examples/brands-244a.conf.example';
        if (!copy($source, "$dir/profiles.conf") || !chmod("$dir/profiles.conf", 0600)) {
            throw new RuntimeException('Fixture copy failed');
        }
        verifyBrandGrid(Loader::load($dir));
    } finally {
        if (is_file("$dir/profiles.conf")) {
            unlink("$dir/profiles.conf");
        }
        rmdir($dir);
    }
}
