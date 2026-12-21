<?php
declare(strict_types=1);

use Roundup\Profiles\{Action, ConfigError, DecisionReport, Engine, Loader};

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
ini_set('display_errors', '0');
ini_set('log_errors', '0');
require_once __DIR__ . '/profiles/Configuration.php';

try {
    if ($argc !== 3 || !extension_loaded('iconv')) {
        throw new ConfigError('Require iconv and arguments PRIVATE_DIRECTORY MAILBOX');
    }
    $config = Loader::load($argv[1]);
    $policy = $config->mailbox($argv[2]);
    foreach ($config->warnings as $warning) {
        fwrite(STDERR, "$warning\n");
    }
    $headers = stream_get_contents(STDIN, 262145);
    if ($headers === false) {
        throw new ConfigError('Cannot read header block');
    }
    $decision = (new Engine())->evaluate($policy, $headers);
    echo DecisionReport::json($decision) . PHP_EOL;
    exit($decision->action === Action::Review ? 2 : 0);
} catch (Throwable $e) {
    fwrite(STDERR, ($e instanceof ConfigError ? $e->getMessage() : 'Profile preview failed') . PHP_EOL);
    exit(1);
}
