<?php
declare(strict_types=1);

namespace Roundup\Profiles;

require_once __DIR__ . '/Confusables.php';

// Optional, per-decision diagnostics for the private benchmark only.
final class BrandTrace
{
    public array $labels = [];
    public bool $unicode = false;
    public bool $checked = false;
}

final class DisplayBrandDetector implements BrandDetector
{
    private const WORD = '[\p{L}\p{M}\p{N}\p{Pc}]';

    public function __construct(private readonly ?BrandTrace $trace = null) {}

    // null means the engine must stop for review before any allow rule.
    public function impersonates(string $display, string $domain, array $brands, bool $unique = false): ?bool
    {
        $hits = [];
        if ($this->trace !== null) {
            $this->trace->checked = true;
        }
        $checker = new Confusables();
        $uncertain = false;
        $compact = preg_replace('/\p{Zs}{9,}+/u', ' ', $display);
        if ($compact === null) {
            return null;
        }
        foreach ($brands as $rule) {
            if (!is_string($rule['name'] ?? null) || $rule['name'] === ''
                || !is_array($rule['hosts'] ?? null)) {
                $uncertain = true;
                continue;
            }
            foreach ([$rule['name'], ...($rule['aliases'] ?? [])] as $name) {
                $parts = preg_split('/\p{Zs}++/u', $name);
                if (!$parts || in_array('', $parts, true)) {
                    $uncertain = true;
                    continue;
                }
                $literal = implode('\p{Zs}{1,8}+', array_map(fn($part) => preg_quote($part, '~'), $parts));
                $pattern = '~(?<!' . self::WORD . ')' . $literal . '(?!' . self::WORD . ')~iu';
                $match = preg_match($pattern, $display);
                if ($match === 1) {
                    $hits[] = $rule;
                    break;
                } elseif ($match === false || (count($parts) > 1 && $compact !== $display
                    && preg_match($pattern, $compact) !== 0)) {
                    $uncertain = true;
                }
                if ($rule['confusables'] ?? false) {
                    $similar = $checker->matches($display, $name);
                    if ($similar === true) {
                        if ($this->trace !== null) {
                            $this->trace->unicode = true;
                        }
                        $hits[] = $rule;
                        break;
                    }
                    $uncertain = $uncertain || $similar === null;
                }
            }
        }

        if ($unique && ($uncertain || count($hits) !== 1)) {
            return null;
        }
        $spam = false;
        foreach ($hits as $rule) {
            if ($this->trace !== null) {
                $this->trace->labels[] = $rule['name'];
            }
            if (NormalizedListMatcher::matchesHost($domain, $rule['hosts'])) {
                continue;
            }
            // Only a sole ING hit can be a title. Capitalization alone cannot
            // distinguish a surname from a service label, so require local confirmation.
            if (count($hits) === 1 && strtolower($rule['name']) === 'ing'
                && preg_match('/^Ing\. (\p{Lu}\p{Ll}{2,39})$/uD', $display, $name)
                && $name[1] !== 'Ing') {
                if (!in_array($name[1], $rule['titles'] ?? [], true)) {
                    $uncertain = true;
                }
                continue;
            }
            $spam = true;
        }
        return $spam ? true : ($uncertain ? null : false);
    }
}
