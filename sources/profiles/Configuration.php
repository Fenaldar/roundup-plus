<?php
declare(strict_types=1);

namespace Roundup\Profiles;

require_once __DIR__ . '/Engine.php';

final class ConfigError extends \RuntimeException {}

enum Mode: string
{
    case Legacy = 'legacy';
    case Profile = 'profile';
}

final readonly class Configuration
{
    public function __construct(
        private array $mailboxes,
        public array $warnings,
        public array $deliveryPlans,
        public array $modes = [],
        public array $profileIds = [],
    ) {}

    public function mailbox(string $alias): MailboxPolicy
    {
        return $this->mailboxes[strtolower($alias)] ?? throw new ConfigError('Unknown mailbox alias');
    }
}

final class Loader
{
    private const SCHEMA = [
        'central' => ['whitelist', 'blacklist'],
        'mailbox' => ['engine', 'profile', 'whitelist', 'blacklist'],
        'profile' => ['default', 'enabled', 'suffixes', 'brands', 'quotedmime', 'invisiblebrands'],
        'brand' => ['name', 'hosts', 'titles', 'aliases', 'confusables'],
        'delivery' => ['mode', 'target'],
    ];
    private array $warnings = [];
    private array $cache = [];
    private int $remaining = 4194304;

    private function __construct(private readonly string $dir) {}

    public static function load(string $directory): Configuration
    {
        return self::comparison($directory, null)[0];
    }

    // One lock and the same file, size, grammar and normalization checks.
    // The optional list never becomes part of the active Configuration.
    public static function comparison(string $directory, ?string $extra): array
    {
        $directory = rtrim($directory, '/');
        clearstatcache();
        if (!str_starts_with($directory, '/') || is_link($directory) || !is_dir($directory)
            || (@fileperms($directory) & 0777) !== 0700) {
            throw new ConfigError('Use an absolute private directory (0700)');
        }
        $lock = @fopen($directory, 'r');
        if (!$lock || !@flock($lock, LOCK_SH | LOCK_NB)) {
            throw new ConfigError('Cannot lock profile directory');
        }
        try {
            $loader = new self($directory);
            $snapshot = $loader->build($loader->read('profiles.conf'));
            $entries = $extra === null ? [] :
                $loader->lists(['blacklist'=>$extra], 'central')['central-blacklist'];
            return [$snapshot, $entries];
        } finally {
            fclose($lock);
        }
    }

    private function read(string $name): string
    {
        $path = $this->dir . '/' . $name;
        clearstatcache(true, $path);
        $stat = @lstat($path);
        if (!$stat || ($stat['mode'] & 0170777) !== 0100600 || $stat['nlink'] !== 1) {
            throw new ConfigError("$name requires a private regular file (0600)");
        }
        $file = @fopen($path, 'rb');
        if (!$file) {
            throw new ConfigError("$name cannot be read");
        }
        try {
            $opened = fstat($file);
            foreach (['dev', 'ino', 'mode', 'nlink'] as $field) {
                if ($stat[$field] !== $opened[$field]) {
                    throw new ConfigError("$name changed during open");
                }
            }
            $data = stream_get_contents($file, min(1048576, $this->remaining) + 1);
            if ($data === false || strlen($data) !== $opened['size']
                || ($this->remaining -= strlen($data)) < 0 || strlen($data) > 1048576) {
                throw new ConfigError("$name incomplete or too large");
            }
            return $data;
        } finally {
            fclose($file);
        }
    }

    private static function sections(string $text): array
    {
        $all = [];
        $type = null;
        foreach (explode("\n", $text) as $index => $line) {
            $where = 'profiles.conf line ' . ($index + 1);
            $line = trim($line, " \t\r");
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            if (preg_match('/^\[(central|profile|mailbox|brand|delivery)(?: ([a-zA-Z][a-zA-Z0-9_-]{0,63}))?\]$/D', $line, $m)) {
                $type = $m[1];
                $id = strtolower($m[2] ?? '');
                if (($type === 'central') !== ($id === '') || isset($all[$type][$id])) {
                    throw new ConfigError("$where invalid or duplicate section");
                }
                $all[$type][$id] = [];
                continue;
            }
            if (!$type || !preg_match('/^([a-z]+)\s*=\s*(.+)$/D', $line, $m)
                || !in_array($m[1], self::SCHEMA[$type], true)
                || array_key_exists($m[1], $all[$type][$id])) {
                throw new ConfigError("$where unknown or repeated setting");
            }
            $value = json_decode($m[2], false, 4);
            if (!is_string($value) && !is_array($value)) {
                throw new ConfigError("$where expected a JSON string or list");
            }
            $all[$type][$id][$m[1]] = $value;
        }
        if (empty($all['profile']) || empty($all['mailbox'])) {
            throw new ConfigError('profiles.conf requires profile and mailbox sections');
        }
        return $all;
    }

    private static function strings(mixed $values, string $where): array
    {
        if (!is_array($values) || count($values) > 10000) {
            throw new ConfigError("$where expected a list of up to 10000 entries");
        }
        foreach ($values as $i => $value) {
            if (!is_string($value) || $value === '' || strlen($value) > 1024) {
                throw new ConfigError("$where invalid string at entry " . ($i + 1));
            }
        }
        return $values;
    }

    private function entries(mixed $values, string $where, bool $hostsOnly = false): array
    {
        $unique = [];
        foreach (self::strings($values, $where) as $i => $value) {
            $location = "$where entry " . ($i + 1);
            [$kind, $input] = array_pad(explode(':', $value, 2), 2, '');
            try {
                if ($kind === 'address' && !$hostsOnly) {
                    $sender = Normalize::address($input);
                    $key = "address:$sender->local@$sender->domain";
                } elseif (in_array($kind, ['exact', 'tree'], true)) {
                    $key = "$kind:" . Normalize::domain($input);
                } else {
                    throw new ConfigError("$location invalid entry type");
                }
            } catch (InvalidSender $e) {
                throw new ConfigError("$location " . $e->getMessage());
            }
            if (isset($unique[$key])) {
                $this->warnings[] = "$location duplicate ignored";
            }
            $unique[$key] = true;
        }
        return array_keys($unique);
    }

    private function lists(array $section, string $scope): array
    {
        $lists = [];
        foreach (['whitelist', 'blacklist'] as $key) {
            if (!isset($section[$key])) {
                continue;
            }
            $file = $section[$key];
            if (!is_string($file) || !preg_match('/^[a-z][a-z0-9_-]{0,63}\.list$/D', $file)) {
                throw new ConfigError("$scope $key requires a simple .list filename");
            }
            $lists["$scope-$key"] = $this->cache[$file] ??=
                $this->entries(json_decode($this->read($file), false, 4), $file);
        }
        return $lists;
    }

    private function build(string $text): Configuration
    {
        $all = self::sections($text);
        $central = $this->lists($all['central'][''] ?? [], 'central');
        $names = $brands = $profiles = $mailboxes = $plans = $modes = $profileIds = [];
        foreach ($all['brand'] ?? [] as $id => $section) {
            $name = $section['name'] ?? null;
            $hosts = $this->entries($section['hosts'] ?? null, "brand $id hosts", true);
            if (!is_string($name) || trim($name) === '' || trim($name) !== $name || strlen($name) > 256
                || preg_match('/\p{C}/u', $name) || !$hosts) {
                throw new ConfigError("Brand $id requires a name and hosts");
            }
            $key = strtolower($name);
            $titles = self::strings($section['titles'] ?? [], "brand $id titles");
            foreach ($titles as $surname) {
                if ($key !== 'ing' || !preg_match('/^\p{Lu}\p{Ll}{2,39}$/uD', $surname)) {
                    throw new ConfigError("Brand $id invalid title surname");
                }
            }
            $aliases = self::strings($section['aliases'] ?? [], "brand $id aliases");
            $mode = $section['confusables'] ?? 'off';
            if (!in_array($mode, ['off', 'icu'], true) || count($aliases) > 16) {
                throw new ConfigError("Brand $id invalid confusables setting or too many aliases");
            }
            $confusables = $mode === 'icu';
            if ($confusables && !Confusables::available()) {
                throw new ConfigError("Brand $id requires ICU spoof checking and mbstring");
            }
            foreach ([$name, ...$aliases] as $i => $label) {
                try {
                    $label = Normalize::unicode($label);
                } catch (InvalidSender $e) {
                    throw new ConfigError("Brand $id " . $e->getMessage());
                }
                if (strlen($label) > 256 || preg_match('/^\p{Zs}|\p{Zs}$/uD', $label)) {
                    throw new ConfigError("Brand $id invalid display name");
                }
                $canonical = preg_replace('/\p{Zs}++/u', ' ', $label);
                $canonical = function_exists('mb_strtolower')
                    ? mb_strtolower($canonical, 'UTF-8') : strtolower($canonical);
                if (isset($names[$canonical])) {
                    throw new ConfigError("Brand $id repeats a display name");
                }
                $names[$canonical] = true;
                if ($i === 0) {
                    $name = $label;
                } else {
                    $aliases[$i - 1] = $label;
                }
            }
            $brands[$id] = compact('name', 'hosts', 'titles', 'aliases', 'confusables');
        }
        foreach ($all['profile'] as $id => $section) {
            $where = "profile $id";
            $default = $section['default'] ?? null;
            if (!in_array($default, ['inbox', 'spam'], true)) {
                throw new ConfigError("$where default must be inbox or spam");
            }
            $enabled = $selected = $suffixes = [];
            foreach (self::strings($section['enabled'] ?? null, "$where enabled") as $key) {
                $stage = Stage::tryFrom($key);
                if (!$stage || isset($enabled[$key])) {
                    throw new ConfigError("$where unknown or repeated switch");
                }
                if (str_starts_with($key, 'central-') && !isset($central[$key])) {
                    throw new ConfigError("$where missing $key file reference");
                }
                $enabled[$key] = $stage;
            }
            foreach (self::strings($section['brands'] ?? [], "$where brands") as $brand) {
                $key = strtolower($brand);
                if (!isset($brands[$key]) || isset($selected[$key])) {
                    throw new ConfigError("$where unknown or repeated brand");
                }
                $selected[$key] = $brands[$key];
            }
            foreach (self::strings($section['suffixes'] ?? [], "$where suffixes") as $suffix) {
                try {
                    $key = Normalize::domain($suffix, true);
                } catch (InvalidSender $e) {
                    throw new ConfigError("$where suffix " . $e->getMessage());
                }
                if (isset($suffixes[$key])) {
                    throw new ConfigError("$where repeated suffix");
                }
                $suffixes[$key] = true;
            }
            foreach (['brands' => 'brands', 'suffix' => 'suffixes'] as $switch => $field) {
                if (isset($enabled[$switch]) && !isset($section[$field])) {
                    throw new ConfigError("$where missing $field list");
                }
            }
            foreach (['quotedmime', 'invisiblebrands'] as $option) {
                if (!in_array($section[$option] ?? 'off', ['off', 'on'], true)) {
                    throw new ConfigError("$where invalid $option");
                }
            }
            $profiles[$id] = new Profile(Action::from($default), array_values($enabled), array_keys($suffixes),
                $selected, ($section['quotedmime'] ?? 'off') === 'on', ($section['invisiblebrands'] ?? 'off') === 'on');
        }
        foreach ($all['mailbox'] as $alias => $section) {
            $mode = $section['engine'] ?? 'legacy';
            if (!is_string($mode) || Mode::tryFrom($mode) === null) {
                throw new ConfigError("Mailbox $alias invalid engine");
            }
            $modes[$alias] = Mode::from($mode);
            $ref = $section['profile'] ?? null;
            if (!is_string($ref) || !isset($profiles[strtolower($ref)])) {
                throw new ConfigError("Mailbox $alias requires a known profile");
            }
            $profileIds[$alias] = strtolower($ref);
            $mailboxes[$alias] = new MailboxPolicy($profiles[strtolower($ref)],
                $central + $this->lists($section, 'local'));
        }
        // Validate proposed transport settings separately. Never execute them here.
        foreach ($all['delivery'] ?? [] as $alias => $plan) {
            $target = $plan['target'] ?? null;
            if (!isset($mailboxes[$alias]) || !in_array($plan['mode'] ?? null, ['copy', 'move'], true)
                || !is_string($target) || !preg_match('~^/[a-z0-9_-]+(?:/[a-z0-9_-]+)*$~iD', $target)
                || strcasecmp($target, '/INBOX') === 0) {
                throw new ConfigError("Delivery $alias requires a mailbox, copy or move, and a distinct target");
            }
            $plans[$alias] = $plan;
        }
        return new Configuration($mailboxes, $this->warnings, $plans, $modes, $profileIds);
    }
}
