<?php
declare(strict_types=1);

use Roundup\Benchmark\{Failure, Labels, Report};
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
    if (($argv[1] ?? '') === '--inventory' && in_array($argc, [4,5], true)) {
        $inputs = ['spam'=>$argv[2]];
        if (isset($argv[4])) {
            $inputs['legitimate'] = $argv[4];
        }
        Labels::inventory($argv[3], $inputs);
        echo "Private inventory complete.\n";
        exit(0);
    }
    if (($argv[1] ?? '') === '--inventory' || ($argv[1] ?? '') === '--count-reviews') {
        throw new Failure('invalid-arguments');
    }
    if (in_array($argv[1] ?? '', ['--analyze-content','--compare-content'], true)) {
        require_once __DIR__ . '/benchmark/ContentRun.php';
        Roundup\Benchmark\ContentRun::run(array_slice($argv, 2), $argv[1] === '--compare-content');
        echo "Offline content analysis complete.\n";
        exit(0);
    }
    if (($argv[1] ?? '') === '--analyze-blacklist') {
        require_once __DIR__ . '/benchmark/BlacklistAnalysis.php';
        Roundup\Benchmark\BlacklistAnalysis::run(array_slice($argv, 2));
        echo "Development analysis complete. Manual review required.\n";
        exit(0);
    }
    $brands = ($argv[1] ?? '') === '--compare-brands';
    $targeted = ($argv[1] ?? '') === '--compare-targeted';
    $compare = $targeted || ($argv[1] ?? '') === '--compare-review';
    if ($compare || $brands) {
        array_splice($argv, 1, 1);
        --$argc;
    }
    $labels = null;
    if (($argv[1] ?? '') === '--labels') {
        demand($argc >= 7, 'missing-label-arguments');
        $labels = new Labels($argv[2]);
        array_splice($argv, 1, 2);
        $argc -= 2;
    }
    $private = null;
    if ($brands && ($argv[1] ?? '') === '--brand-dir') {
        demand($argc >= 7, 'missing-brand-arguments');
        $private = $argv[2];
        array_splice($argv, 1, 2);
        $argc -= 2;
    }
    if ($argc < 5 || $argc > 7) {
        fwrite(STDERR, "Usage: php benchmark.php [--compare-review|--compare-targeted|--compare-brands] [--labels FILE] [--brand-dir DIR] CONFIG_DIR A,B SPAM NEW_OUTPUT [LEGITIMATE|-] [extra.list]\n");
        exit(1);
    }
    $datasets = ['spam'=>$argv[3]];
    if (($argv[5] ?? '-') !== '-') {
        demand($argv[5] !== $argv[3], 'distinct-datasets-required');
        $datasets['legitimate'] = $argv[5];
    }
    [$config, $extra] = Loader::comparison(privatePath($argv[1], true), $argv[6] ?? null);
    if ($brands) {
        require_once __DIR__ . '/benchmark/BrandComparison.php';
        $run = new Roundup\Benchmark\BrandComparison($config, explode(',', $argv[2]),
            isset($argv[6]) ? $extra : null, $private);
        $run->write($argv[4], $datasets, $labels ?? new Labels(null));
        echo "Private brand comparison complete.\n";
        exit(0);
    }
    $report = new Report($config, explode(',', $argv[2]), isset($argv[6]) ? $extra : null);
    $report->write($argv[4], $datasets, $compare, $labels, $targeted);
    echo "Private benchmark complete.\n";
} catch (Throwable $e) {
    $reason = $e instanceof Failure ? $e->getMessage()
        : ($e instanceof ConfigError ? 'invalid-private-configuration' : 'benchmark-error');
    fwrite(STDERR, "Benchmark failed ($reason). Discard incomplete reports.\n");
    exit(1);
}
