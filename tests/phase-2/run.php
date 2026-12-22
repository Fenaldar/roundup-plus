<?php
declare(strict_types=1);

use Roundup\Profiles\{Action, BrandDetector, DecisionReport, Engine, InvalidSender,
    ListMatcher, MailboxPolicy, Normalize, Profile, MailboxAddress, SenderParser, Stage};

require_once __DIR__ . '/../../sources/profiles/Configuration.php';

$count = 0;
function verify(bool $condition, string $test): void
{
    global $count;
    ++$count;
    if (!$condition) {
        throw new RuntimeException("Failed $test");
    }
}

$catalog = file_get_contents(__DIR__ . '/test-catalog.md');
preg_match_all('/^\| RP2-(\d{3}) \| (.*)$/m', $catalog, $rows);
verify(array_map('intval', $rows[1]) === range(1, 126), 'all catalog IDs in order');
function fixture(int $id): string
{
    global $rows;
    $fields = explode(' | ', $rows[2][$id - 1]);
    return trim($fields[1], chr(96));
}

$parser = new SenderParser();
$engine = new Engine();
$strict = new MailboxPolicy(new Profile(Action::Spam, [Stage::Suffix], ['de'], []), []);
$open = new MailboxPolicy(new Profile(Action::Inbox, [], [], []), []);
foreach ([1,2,3,4,5,6,7,82,83,88,89,90,97] as $id) {
    $from = fixture($id);
    $extra = match ($id) {
        88 => "Reply-To: antwort@fremd.rp2.test\r\n",
        89 => "Reply-To: freigabe@einzel.rp2.test\r\n",
        default => '',
    };
    if ($id === 97) {
        $from = '"Musterkontakt (freigabe@einzel.rp2.test)" <' . $from . '>';
    }
    $result = $engine->evaluate($strict, "From: $from\r\n$extra\r\n");
    $inbox = in_array($id, [1,2,3,82,88,90], true);
    verify($result->action === ($inbox ? Action::Inbox : Action::Spam)
        && $result->reason === ($inbox ? 'suffix' : 'default'), "RP2-$id suffix/default component");
}
foreach ([
    84 => 'Reply-To: a@example.de',
    85 => "From: a@example.de\r\nfRoM: b@example.test",
    86 => 'From: a@example.de, b@example.test',
    87 => 'From: ' . fixture(87),
    96 => 'From: ' . fixture(96),
    'mixed' => "From: a@example.de\nFrom: b@example.test",
    'fold' => "Subject: x\r\n From: other@example.test\r\nFrom: a@example.de",
    'multiple' => 'From: A <a@example.de>, B <b@example.test>',
    'injection' => "From: a@example.de\r\n\r\nFrom: b@example.test",
    'encoded' => 'From: =?UTF-8?B?broken <a@example.de>',
    'bad-base64' => 'From: =?UTF-8?B?%%%?= <a@example.de>',
    'bad-quoted-printable' => 'From: =?UTF-8?Q?bad=Z0?= <a@example.de>',
    'numeric-host' => 'From: a@127.0.0.1',
    'trailing' => 'From: Person <a@example.de> b@other.test',
    'invalid' => 'From: A <a@example..de>',
    'control' => "From: a@\0example.de",
    'missing' => 'From:',
] as $case => $raw) {
    foreach ([$strict, $open] as $policy) {
        $result = $engine->evaluate($policy, "$raw\r\n\r\n");
        verify($result->action === Action::Review && !str_contains(DecisionReport::json($result), '@'),
            "sender diagnostic $case");
    }
}
foreach ([80,81] as $id) {
    $encoded = trim(explode(' | ', $rows[2][$id - 1])[2], chr(96));
    $sender = $parser->parse("From: $encoded\r\n <" . fixture($id) . ">\r\n\r\n");
    verify($sender->display === 'ING Kundenservice', "RP2-$id decoded display");
}
verify($parser->parse("From: \"Doe, Jane\" <User@EXAMPLE.DE>\r\n\r\n")->local === 'User', 'local case');
foreach ([93,94] as $id) {
    $block = 'From: ' . fixture($id) . "\r\n\r\n";
    if (function_exists('idn_to_ascii')) {
        verify($parser->parse($block)->domain === 'xn--bcher-kva.rp2.test', "RP2-$id IDN component");
    } else {
        verify($engine->evaluate($open, $block)->reason === 'intl-required', 'missing intl diagnostic');
    }
}
verify(Normalize::address(fixture(95))->domain === 'bucher.rp2.test', 'RP2-095 distinct label');

// Controlled answers isolate orchestration from the real matcher.
$fake = new class implements ListMatcher, BrandDetector {
    public array $calls = [];
    public string $hit = '';
    public function matches(MailboxAddress $sender, array $entries): bool
    {
        $this->calls[] = $entries[0];
        return $this->hit === $entries[0];
    }
    public function impersonates(string $display, string $domain, array $brands): bool
    {
        $this->calls[] = 'brands';
        return $this->hit === 'brands';
    }
};
$injected = new Engine($parser, $fake, $fake);
$order = ['local-blacklist','central-blacklist','brands','local-whitelist','central-whitelist'];
$lists = [];
foreach ($order as $key) {
    $lists[$key] = [$key];
}
$all = new MailboxPolicy(new Profile(Action::Spam, array_reverse(Stage::cases()), ['de'], ['sample']), $lists);
$header = "From: Some Brand <a@example.de>\r\n\r\n";
foreach ($order as $i => $key) {
    $fake->hit = $key;
    $fake->calls = [];
    $decision = $injected->evaluate($all, $header);
    verify($fake->calls === array_slice($order, 0, $i + 1) && $decision->reason === $key
        && $decision->action === ($i < 3 ? Action::Spam : Action::Inbox), "priority $key");
}
$fake->calls = [];
$quoted = $parser->parse('From: "DHL Kundenservice (probe@dhl.marken.rp2.test)" <' . fixture(98) . ">\r\n\r\n");
verify($quoted->domain === 'fremd.rp2.test' && str_starts_with($quoted->display, 'DHL '), 'RP2-098 actual domain');
verify($injected->evaluate($all, "From: invalid\r\n\r\n")->action === Action::Review && !$fake->calls,
    'invalid sender before plugins');
verify((new Engine(lists: null))->evaluate($all, $header)->reason === 'unavailable-local-blacklist', 'missing matcher');
verify($injected->evaluate($open, $header)->reason === 'default' && !$fake->calls, 'disabled filters');
require __DIR__ . '/catalog.php';
require __DIR__ . '/lists.php';
if ($intl) {
    require __DIR__ . '/acceptance.php';
}
echo "$count offline profile assertions passed\n";
