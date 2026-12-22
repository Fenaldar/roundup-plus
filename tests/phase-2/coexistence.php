<?php
declare(strict_types=1);

use Roundup\Profiles\{Action, ConfigError, Mode, OfflineRoutes, UidSimulation};

function mustStop(callable $attempt, string $reason): void
{
    try {
        $attempt();
    } catch (ConfigError|LogicException $e) {
        verify(str_contains($e->getMessage(), $reason), "unexpected failure for $reason");
        return;
    }
    throw new RuntimeException("Expected $reason");
}

$groups = rules("B /INBOX > NOTHING\nX: /trusted/\nX\n\nB /INBOX > /Spam\nX: /ad/\nX");
$cfg = snapshot($dir, $base);
mustStop(fn() => new OfflineRoutes($cfg, $groups), 'Conflicting');
foreach (['', "engine = \"legacy\"\n"] as $selection) {
    $mixed = str_replace("[mailbox B]\nengine = \"profile\"\n", "[mailbox B]\n$selection", $conf);
    $routes = new OfflineRoutes(snapshot($dir, ['profiles.conf'=>$mixed] + $base), $groups);
    verify($routes->mode('b') === Mode::Legacy && $routes->mode('A') === Mode::Profile, 'selection');
    $legacy = $routes->legacy('b', 'INBOX');
    $first = firstMatch($legacy, 'trusted ad');
    verify($first['id'] === 1 && $first['target'] === null && firstMatch($legacy, 'ad')['target'] === 'Spam'
        && firstMatch($legacy, 'neutral') === null, 'legacy NOTHING, order and no hit');
    mustStop(fn() => $routes->profile('B'), 'inactive');
    mustStop(fn() => $routes->legacy('a', 'INBOX'), 'inactive');
}
foreach ([
    [str_replace('[mailbox B]', "[mailbox B]\nengine = \"legacy\"", $conf), 'repeated'],
    [str_replace('engine = "profile"', 'engine = "auto"', $conf), 'invalid engine'],
    [$conf . "[mailbox b]\n", 'duplicate section'],
    [str_replace('profile = "H"', 'profile = "missing"', $conf), 'known profile'],
    [str_replace('allow.list', 'missing.list', $conf), 'missing.list'],
    [$conf . section('delivery H', ['mode'=>'copy','target'=>'/inbox']), 'distinct target'],
    [$conf . section('delivery X', ['mode'=>'move','target'=>'/Spam']), 'requires a mailbox'],
] as [$bad, $why]) {
    mustStop(fn() => snapshot($dir, ['profiles.conf'=>$bad] + $base), $why);
}

$routes = new OfflineRoutes($cfg, []);
$a = $routes->profile('a');
$b = $routes->profile('B');
verify($a->evaluate(headersFor(18))->action === Action::Inbox
    && $b->evaluate(headersFor(18))->action === Action::Spam
    && $a->evaluate(headersFor(18))->action === Action::Inbox, 'A B A isolation');

// Enable a local block on A only, with the same central block still present.
$withLocal = str_replace('[mailbox A]', "[mailbox A]\nblacklist = \"local.list\"", $conf);
$overlap = new OfflineRoutes(snapshot($dir, ['profiles.conf'=>$withLocal,
    'local.list'=>['address:' . fixture(20), 'address:' . fixture(1)]] + $base), []);
verify($overlap->profile('A')->evaluate(headersFor(20))->reason === 'local-blacklist'
    && $overlap->profile('B')->evaluate(headersFor(20))->reason === 'central-blacklist'
    && $overlap->profile('A')->evaluate(headersFor(1))->reason === 'local-blacklist'
    && $overlap->profile('B')->evaluate(headersFor(1))->reason === 'suffix', 'local block priority and isolation');

$raw = headersFor(87);
$stream = [4=>headersFor(1), 9=>$raw, 13=>headersFor(2)];
$original = $stream;
$scan = new UidSimulation(71, 2);
verify($scan->scan($a, 71, [9=>$raw, 4=>headersFor(1)]) === ['review/uid-order']
    && $scan->cursor() === 2, 'reject unordered batch before evaluation');
verify($scan->scan($a, 71, $stream) === [4=>'inbox/suffix',9=>'review/invalid-address']
    && $scan->cursor() === 4 && $stream === $original, 'sanitized stop');
$restart = clone $scan;
foreach ([$stream, [13=>headersFor(2)], []] as $batch) {
    verify($restart->scan($a, 71, $batch) === [9=>'review/operator-required']
        && $restart->cursor() === 4, 'review survives restart and missing UID');
}
verify($restart->scan($a, 72, $stream) === ['review/uidvalidity'], 'validity barrier');
foreach ([[$a,72,9,$raw], [$a,71,13,$raw], [$b,71,9,$raw], [$a,71,9,headersFor(1)]] as $args) {
    mustStop(fn() => $restart->confirmLeave(...$args), 'mismatch');
}
$restart->confirmLeave($a, 71, 9, $raw);
verify($restart->scan($a, 71, $stream) === [13=>'inbox/suffix'] && $restart->cursor() === 13
    && $restart->scan($a, 71, $stream) === [], 'explicit resolution and idempotent restart');
mustStop(fn() => $restart->confirmLeave($a, 71, 9, $raw), 'mismatch');

$pending = new UidSimulation(71, 4);
$batch = [9=>headersFor(4),13=>headersFor(1)];
verify($pending->scan($a, 71, $batch) === [9=>'spam/default'], 'simulate pending delivery');
foreach ([
    ['allow.list'=>['exact:rp2-fixture-73c.com']],
    ['local.list'=>[]],
    ['profiles.conf'=>str_replace('default = "spam"', 'default = "inbox"', $conf)],
    ['profiles.conf'=>str_replace('tree:amazon.es', 'exact:amazon.es', $conf)],
    ['profiles.conf'=>$conf . section('delivery A', ['mode'=>'move','target'=>'/Spam'])],
] as $change) {
    $other = (new OfflineRoutes(snapshot($dir, $change + $base), []))->profile('A');
    verify($pending->scan($other, 71, $batch) === ['review/policy-changed']
        && $scan->scan($other, 71, $stream) === ['review/policy-changed']
        && $pending->cursor() === 4, 'pin policy before replay');
}
$restored = (new OfflineRoutes(snapshot($dir, $base), []))->profile('A');
verify($pending->scan($restored, 71, $batch) === [9=>'review/pending-delivery']
    && $pending->cursor() === 4, 'restoring policy cannot authorize replay');
mustStop(fn() => $pending->confirmLeave($restored, 71, 9, $batch[9]), 'mismatch');
