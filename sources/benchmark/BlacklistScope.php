<?php
declare(strict_types=1);

namespace Roundup\Benchmark;

use Roundup\Profiles\Normalize;

final class BlacklistScope
{
    public const SHA = '6a36149fea1b3de9be7b4bc59fedc661d3322d95b477cd41117e179056653a30';
    private array $rules = [], $parents = [];

    public function __construct()
    {
        $data = file_get_contents(__DIR__ . '/suffixes.dat');
        demand(hash('sha256', $data) === self::SHA, 'suffix-data');
        foreach (explode("\n", rtrim($data)) as $line) {
            [$private,$rule] = explode(' ', $line);
            $host = Normalize::domain(ltrim($rule, '!.*'), true);
            $prefix = str_starts_with($rule, '*.') ? '*.' : ($rule[0] === '!' ? '!' : '');
            $this->rules[$prefix . $host] = (bool)$private;
            if ($prefix === '*.') {
                $this->parents[$host] = true;
            }
            while (($dot = strpos($host, '.')) !== false) {
                $host = substr($host, $dot + 1);
                $this->parents[$host] = true;
            }
        }
        // Reserved namespace for synthetic fixtures only. No implicit wildcard for unknown TLDs.
        $this->rules['test'] = false;
    }

    public function split(string $host): array
    {
        $parts = explode('.', $host);
        $suffix = null;
        $private = false;
        for ($i = count($parts) - 1; $i >= 0; --$i) {
            $name = implode('.', array_slice($parts, $i));
            if (isset($this->rules["!$name"])) {
                $suffix = $i + 1;
                $private = $this->rules["!$name"];
                break;
            }
            if (isset($this->rules[$name])) {
                $suffix = $i;
                $private = $this->rules[$name];
            }
            if ($i && isset($this->rules["*.$name"])) {
                $suffix = $i - 1;
                $private = $this->rules["*.$name"];
            }
        }
        if ($suffix === null) {
            return [null,null,false];
        }
        return [$suffix ? implode('.', array_slice($parts, $suffix - 1)) : null,
            implode('.', array_slice($parts, $suffix)), $private];
    }

    public function spansSuffix(string $host): bool
    {
        return isset($this->parents[$host]);
    }

    public static function host(string $entry): string
    {
        return substr($entry, 1 + (str_starts_with($entry, 'address:') ? strrpos($entry, '@') : strpos($entry, ':')));
    }

    public static function covers(string $rule, string $entry): bool
    {
        if ($rule === $entry) {
            return true;
        }
        $a = self::host($rule);
        $b = self::host($entry);
        return str_starts_with($rule, 'tree:') ? ($a === $b || str_ends_with($b, ".$a"))
            : (str_starts_with($rule, 'exact:') && str_starts_with($entry, 'address:') && $a === $b);
    }

    public static function overlaps(string $a, string $b): bool
    {
        return self::covers($a, $b) || self::covers($b, $a);
    }
}
