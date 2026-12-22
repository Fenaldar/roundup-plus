<?php
declare(strict_types=1);

use Roundup\Benchmark\{Failure, Report};
use Roundup\Profiles\{Confusables, ConfigError, Loader};
use function Roundup\Benchmark\{demand, privatePath};

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
ini_set('display_errors', '0');
ini_set('log_errors', '0');
umask(0077);
require_once __DIR__ . '/benchmark/Report.php';

set_error_handler(static function (int $level): bool {
    if (error_reporting() & $level) {
        throw new Failure('local-io-or-runtime-error');
    }
    return true;
});
try {
    demand(PHP_VERSION_ID >= 80300 && PHP_INT_SIZE === 8 && extension_loaded('iconv')
        && Confusables::available(), 'require-64bit-php83-iconv-intl-mbstring');
    if ($argc === 2 && $argv[1] === '--check') {
        echo 'PHP ', PHP_VERSION, ' CLI iconv intl ICU ', INTL_ICU_VERSION,
            ' mbstring OK, ZIP ', class_exists(ZipArchive::class) ? 'available' : 'unavailable', "\n";
        exit(0);
    }
    if ($argc === 3 && $argv[1] === '--count-reviews') {
        Roundup\Benchmark\ReviewDiagnostics::historical($argv[2]);
        exit(0);
    }
    $compare = ($argv[1] ?? '') === '--compare-review';
    if ($compare) {
        array_splice($argv, 1, 1);
        --$argc;
    }
    if ($argc < 5 || $argc > 7) {
        fwrite(STDERR, "Usage: php benchmark.php [--compare-review] CONFIG_DIR A,B SPAM NEW_OUTPUT [LEGITIMATE|-] [extra.list]\n");
        exit(1);
    }
    $datasets = ['spam'=>$argv[3]];
    if (($argv[5] ?? '-') !== '-') {
        demand($argv[5] !== $argv[3], 'distinct-datasets-required');
        $datasets['legitimate'] = $argv[5];
    }
    [$config, $extra] = Loader::comparison(privatePath($argv[1], true), $argv[6] ?? null);
    $report = new Report($config, explode(',', $argv[2]), isset($argv[6]) ? $extra : null);
    $report->write($argv[4], $datasets, $compare);
    echo "Private benchmark complete.\n";
} catch (Throwable $e) {
    $reason = $e instanceof Failure ? $e->getMessage()
        : ($e instanceof ConfigError ? 'invalid-private-configuration' : 'benchmark-error');
    fwrite(STDERR, "Benchmark failed ($reason). Discard incomplete reports.\n");
    exit(1);
}
