<?php
declare(strict_types=1);

use Roundup\Profiles\{Action, Engine, MailboxPolicy, Profile, Stage};

// Test data only. Host compatibility and list permission are independent.
function catalogBrands(): array
{
    $brands = [];
    foreach (['ADAC','DHL','PayPal','Amazon','DKB','Trade Republic','Consorsbank','Sparkasse','ING'] as $name) {
        $id = strtolower(str_replace(' ', '-', $name));
        $brands[$id] = ['name'=>$name, 'hosts'=>["exact:$id.marken.rp2.test"]];
    }
    $brands['amazon']['hosts'][] = 'tree:amazon.es';
    $brands['ing']['titles'] = ['Musterperson'];
    return $brands;
}

function brandEdges(): void
{
    $engine = new Engine();
    $rules = catalogBrands();
    $check = static function (string $display, string $expected, array $active, string $host = 'other.test')
        use ($engine): void {
        $policy = new MailboxPolicy(new Profile(Action::Spam, [Stage::Brands, Stage::Suffix], ['de'], $active), []);
        $headers = "From: \"$display\" <a@$host>\r\nReply-To: a@ing.marken.rp2.test\r\nSubject: ING\r\n\r\n";
        checkDecision($engine, $policy, $headers, 'brand edge', $expected);
    };
    foreach (['(Ing)', 'ING!', 'foo-ING', 'Ing.. Musterperson', 'Ing. Ing. Musterperson',
        'ING. Kundenservice', 'Ing. Amazon', 'Ing. DHL', 'TRADE    republic', 'DHL/PayPal'] as $name) {
        $check($name, 'spam/brands', $rules);
    }
    foreach (['ING_', '_ING', '2ING', 'ING5', 'Tradex Republic', 'Trade Republicans'] as $name) {
        $check($name, 'spam/default', $rules);
    }
    if (extension_loaded('intl')) {
        foreach (['äING', 'ING漢', 'ING٢', 'ING‿', "ING\u{0338}", "\u{0301}ING"] as $name) {
            $check($name, 'spam/default', $rules);
        }
        $check("Trade\u{00a0}Republic", 'spam/brands', $rules);
        $check('«ING»', 'spam/brands', $rules);
    }
    $check('Ing. Musterperson', 'spam/default', $rules);
    $check('Ing. Kundenservice', 'review/unavailable-brands', $rules, 'other.de');
    $check('Trade         Republic', 'review/unavailable-brands', $rules);
    $host = 'dhl.marken.rp2.test';
    $check('DHL', 'spam/default', $rules, $host);
    $check('DHL', 'spam/brands', $rules, "sub.$host");
    foreach ([$rules, array_reverse($rules)] as $active) {
        $check('DHL + PayPal', 'spam/brands', $active, $host);
        unset($active['paypal']);
        $check('DHL + PayPal', 'spam/default', $active, $host);
        $active['paypal'] = ['name'=>'PayPal', 'hosts'=>["exact:$host"]];
        $check('DHL + PayPal', 'spam/default', $active, $host);
    }
}
