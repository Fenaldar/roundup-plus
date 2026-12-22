<?php
declare(strict_types=1);

use Roundup\Profiles\{Action, Engine, MailboxPolicy, Profile, Stage};

(function (bool $icu): void {
    $check = static function (string $from, string $expected = 'review', bool $mime = true,
        bool $invisible = true, string $prefix = '', bool $enabled = true) use ($icu): void {
        $brands = [
            ['name'=>'PayPal','hosts'=>['exact:paypal.test'],'confusables'=>$icu],
            ['name'=>'ING','hosts'=>['exact:ing.test'],'titles'=>['Musterperson']],
        ];
        $profile = new Profile(Action::Inbox, $enabled ? [Stage::Brands, Stage::Suffix] : [],
            ['test'], $brands, $mime, $invisible);
        $result = (new Engine())->evaluate(new MailboxPolicy($profile, []), $prefix . "From: $from\r\n\r\n");
        confirm($result->action->value === $expected, "$from expected $expected got $result->reason");
    };
    $address = ' <a@other.test>';
    $word = '"=?UTF-8?Q?PayPal?="';
    $check($word . $address, 'spam', true, false);
    $check("\"=?UTF-8?B?UGF5?=\r\n\t=?ASCII?Q?Pal?=\"" . $address, 'spam');
    $check($word . $address, 'review', false, false);
    $check($word . $address, 'review', false);
    $check($word . $address, enabled: false);
    $check($word . ' <a@paypal.test>');
    foreach (['bad','a@b@other.test','a..b@other.test',"a@oth\u{200B}er.test","a\u{200D}@other.test",
        'a@other.test>, <b@other.test','a@other.test> <b@other.test'] as $bad) {
        $check("$word <$bad>");
    }
    foreach (['=?UTF-8?B?%%%?=', '=?ASCII?Q?PayPal=ZZ?=', '=?unknown?Q?PayPal?=',
        '=?UTF-8?Q?PayPal?= text', '=?UTF-8?Q?PayPal?= =?ASCII?B?QQ?=',
        '=?UTF-8?Q?PayPal_' . str_repeat('x', 60) . '?='] as $bad) {
        $check('"' . $bad . '"' . $address);
    }
    $encode = fn($s) => '"=?UTF-8?B?' . base64_encode($s) . '?="';
    foreach (['"', '<a@other.test>', ',', ':', '\\', '=?ASCII?Q?x?=', "\r\nFrom: x", "\0", "\u{202E}"] as $bad) {
        $check($encode("PayPal $bad") . $address);
    }
    foreach (["\u{200B}", "\u{200C}", "\u{200D}", "\u{2060}", "\u{2060}\u{200D}"] as $c) {
        $name = "Pay{$c}Pal";
        $check($name . $address, 'spam', false);
        $check($name . $address, 'review', true, false);
        $check($name . ' <a@paypal.test>');
        $check($encode($name) . $address, 'spam');
        $check($encode($name) . $address, 'review', true, false);
        $check("I{$c}ng. Musterperson" . $address);
        $check("Ship{$c}ping" . $address);
        $check("ING $name" . $address);
        $check("Pay{$c}Pal\u{202E}" . $address);
    }
    $check("می\u{200C}روم" . $address);
    $check("क्\u{200D}ष" . $address);
    $check("P\u{0430}y\u{200B}Pal" . $address, $icu ? 'spam' : 'review');
    $check("=?UTF-8?Q?Pay?=\r\n =?UTF-8?Q?=E2=80=8BPal?=" . $address, 'spam');
    foreach (['From','sEnder','Reply-To','Authentication-Results','Subject','To'] as $field) {
        $check($word . $address, prefix: "X-Test: ok\r\n \t$field \t: hidden\r\n");
        $check('a@other.test', prefix: "Subject: ok\r\n $field: hidden\r\n");
    }
    $check($word . $address, prefix: "From: a@paypal.test\r\n");
    $check('a@other.test', 'inbox', prefix: "Subject: ok\r\n continued\r\n");
})(Roundup\Profiles\Confusables::available());
