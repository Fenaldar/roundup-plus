<?php
declare(strict_types=1);

use Roundup\Profiles\{AdditionalChecks, Authentication, AuthenticationRule, ContentMatcher,
    DecisionReport, Engine, Evidence, MailboxAddress, OfflineRoutes, OwnDomainRule, SpamScorer,
    Stage, SubjectMatcher};

// Included inside the private acceptance directory. Never log display strings.
$data = json_decode(file_get_contents(__DIR__ . '/advanced.json'), true, 8, JSON_THROW_ON_ERROR);
$settings = section('central', ['whitelist'=>'allow.list', 'blacklist'=>'deny.list']);
foreach ($data['brands'] as $id => $labels) {
    $settings .= section("brand $id", [
        'name'=>$labels[0], 'aliases'=>array_slice($labels, 1),
        'hosts'=>["exact:$id.advanced.test"], 'confusables'=>'icu',
    ] + ($id === 'ing' ? ['titles'=>['Musterperson']] : []));
}
$settings .= section('profile advanced', ['default'=>'inbox',
    'enabled'=>[Stage::CentralBlock, Stage::Brands, Stage::CentralAllow],
    'brands'=>array_keys($data['brands'])]);
$settings .= section('mailbox T', ['profile'=>'advanced', 'engine'=>'profile']);
$load = fn(string $text) => snapshot($dir, ['profiles.conf'=>$text] + $base);
$config = $load($settings);
$advanced = (new OfflineRoutes($config, []))->profile('T');
$off = (new OfflineRoutes($load(str_replace('"icu"', '"off"', $settings)), []))->profile('T');
verify($advanced->revision !== $off->revision, 'confusables change policy revision');
foreach ([
    ['"icu"', '"auto"', 'invalid confusables'],
    ['"VR Kundenservice"', '"sUmUP"', 'repeats a display name'],
    ['"VR Kundenservice"', '" VR Kundenservice"', 'invalid display name'],
] as [$find,$replace,$why]) {
    mustStop(fn() => $load(str_replace($find, $replace, $settings)), $why);
}

$checkAdvanced = static function ($run, string $label, string $name, string $expected, string $host = 'other'): void {
    $raw = "From: $name <probe@$host.advanced.test>\r\n\r\n";
    $original = $raw;
    $decision = $run->evaluate($raw);
    $actual = $decision->action->value . '/' . $decision->reason;
    verify($actual === $expected && $raw === $original && !str_contains(DecisionReport::json($decision), '@'),
        "$label expected=$expected actual=$actual");
};
$pairs = 0;
foreach ($data['brands'] as $id => $labels) {
    foreach ($labels as $label) {
        ++$pairs;
        $checkAdvanced($advanced, "$id foreign", $label, 'spam/brands');
        $checkAdvanced($advanced, "$id compatible", $label, 'inbox/default', $id);
    }
}
foreach ($data['cases'] as $number => $row) {
    $checkAdvanced($advanced, $number, ...$row);
}
$checkAdvanced($off, 'opt out', $data['cases']['U01'][0], 'inbox/default');
$checkAdvanced($off, 'alias independent', 'VR Kundenservice', 'spam/brands');
$encoded = '=?UTF-8?B?' . base64_encode($data['cases']['U01'][0]) . '?=';
$checkAdvanced($advanced, 'MIME spoof', $encoded, 'spam/brands');
$checkAdvanced($advanced, 'format opt out', $data['cases']['U10'][0], 'review/invalid-unicode');
$checkAdvanced($advanced, 'budget', str_repeat('Я ', 60), 'review/unavailable-brands');
verify($advanced->evaluate("From: Stripe <p@a\u{200B}.test>\r\n\r\n")->reason === 'invalid-unicode',
    'invalid address before spoof checks');
verify($advanced->evaluate("From: P\u{0430}yPal <freigabe@einzel.rp2.test>\r\n\r\n")->reason === 'brands',
    'spoof before whitelist');
echo count($data['cases']) . " synthetic Unicode cases and $pairs label pairs passed\n";

// Contract tests only. No subject, content, authentication or scoring policy ships enabled.
$sample = new class implements SubjectMatcher, ContentMatcher, AuthenticationRule, OwnDomainRule, SpamScorer {
    public function blocksSubject(string $subject): ?bool { return $subject === 'flag'; }
    public function blocksContent(string $content): ?bool
    {
        if ($content === 'error') {
            throw new RuntimeException('private detail');
        }
        return $content === 'flag';
    }
    public function blocksAuthentication(Authentication $authentication): ?bool
    {
        return $authentication === Authentication::AlignedFail;
    }
    public function blocksImpersonation(MailboxAddress $from, Authentication $authentication): ?bool
    {
        return $from->domain === 'partner.rp2.test' && $authentication !== Authentication::AlignedPass;
    }
    public function score(MailboxAddress $from, Evidence $evidence): ?int
    {
        return $evidence->subject === null ? null : strlen($evidence->subject);
    }
};
$policy = $config->mailbox('T');
$trusted = "From: Test <p@partner.rp2.test>\r\nAuthentication-Results: forged; dmarc=pass\r\n\r\n";
$fail = new Evidence('flag', 'flag', Authentication::AlignedFail);
$subject = new AdditionalChecks(subject:$sample);
$content = new AdditionalChecks(content:$sample);
$auth = new AdditionalChecks(authentication:$sample);
$own = new AdditionalChecks(ownDomain:$sample);
$score = new AdditionalChecks(scorer:$sample, threshold:4);
mustStop(fn() => new AdditionalChecks(scorer:$sample), 'threshold');
foreach ([
    [null,$fail,'inbox/central-whitelist'],
    [$subject,$fail,'spam/subject'], [$content,$fail,'spam/content'],
    [$auth,$fail,'spam/authentication'], [$own,$fail,'spam/own-domain'], [$score,$fail,'spam/score'],
    [$auth,new Evidence(),'review/unavailable-authentication'],
    [$own,new Evidence(),'review/unavailable-own-domain'],
    [$auth,new Evidence(authentication:Authentication::Indeterminate),'review/unavailable-authentication'],
    [$own,new Evidence(authentication:Authentication::Indeterminate),'review/unavailable-own-domain'],
    [$auth,new Evidence(authentication:Authentication::AlignedPass),'inbox/central-whitelist'],
    [$content,new Evidence(content:'error'),'review/unavailable-content'],
    [$subject,new Evidence(),'review/unavailable-subject'],
    [$score,new Evidence(),'review/unavailable-score'],
    [$score,new Evidence('abc'),'inbox/central-whitelist'],
    [$auth,$fail,'spam/central-blacklist',headersFor(20)],
    [$auth,$fail,'spam/brands',"From: Stripe <p@partner.rp2.test>\r\n\r\n"],
    [$subject,$fail,'review/missing-from',headersFor(84)],
] as $i => $case) {
    [$checks,$input,$expected] = $case;
    $result = (new Engine(checks:$checks))->evaluate($policy, $case[3] ?? $trusted, $input);
    verify($result->action->value . '/' . $result->reason === $expected, "additional check $i");
}

$strict = $load(str_replace('default = "inbox"', 'default = "spam"', $settings))->mailbox('T');
$pass = new Evidence(authentication:Authentication::AlignedPass);
$verdict = (new Engine(checks:$auth))->evaluate($strict, headersFor(4), $pass);
verify($verdict->action->value . '/' . $verdict->reason === 'spam/default', 'auth pass cannot grant inbox');
$verdict = (new Engine(checks:$subject))->evaluate($strict, headersFor(4), $fail);
verify($verdict->reason === 'subject', 'subject independent of local whitelist');
$verdict = $advanced->evaluate("From: P\u{0430}yPal <probe@other.advanced.test>\r\n\r\n");
verify($verdict->reason === 'brands', 'valid spoof reaches brand stage');
$verdict = $advanced->evaluate("From: P\u{0430}yPal <probe@@other.advanced.test>\r\n\r\n");
verify($verdict->action->value . '/' . $verdict->reason === 'review/invalid-address',
    'malformed mailbox takes precedence over spoof');
