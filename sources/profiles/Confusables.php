<?php
declare(strict_types=1);

namespace Roundup\Profiles;

// Per evaluation only. Never return a transformed identity to a caller.
final class Confusables
{
    private const WORD = '[\p{L}\p{M}\p{N}\p{Pc}]';
    private const OVERLAY = '/[\x{0334}-\x{0338}\x{20D2}\x{20D3}\x{20E5}\x{20E6}]/u';
    private int $remaining = 1024;
    private ?\Spoofchecker $icu = null;

    public static function available(): bool
    {
        return class_exists(\Spoofchecker::class) && class_exists(\Normalizer::class)
            && function_exists('mb_strtolower');
    }

    public function matches(string $display, string $name): ?bool
    {
        if (!self::available()) {
            return null;
        }
        // Capture entire word runs with the label's punctuation and spacing.
        // Lookahead allows overlapping candidates. No substring or global transliteration.
        $pieces = preg_split('/(' . self::WORD . '++|\p{Zs}++)/u', $name, -1,
            PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        if (!$pieces) {
            return null;
        }
        $shape = '';
        foreach ($pieces as $piece) {
            $shape .= match (true) {
                preg_match('/^' . self::WORD . '/u', $piece) === 1 => self::WORD . '++',
                preg_match('/^\p{Zs}/u', $piece) === 1 => '\p{Zs}++',
                default => preg_quote($piece, '~'),
            };
        }
        $pattern = '~(?<!' . self::WORD . ')(?=(' . $shape . ')(?!' . self::WORD . '))~u';
        if (preg_match_all($pattern, $display, $windows) === false) {
            return null;
        }
        $target = preg_replace('/\p{Zs}++/u', ' ', $name);
        $uncertain = false;
        foreach ($windows[1] as $window) {
            // Gate on a local script or mark signal. A foreign word elsewhere
            // in the display must never turn an ASCII near-match into a hit.
            if (preg_match('/[\p{Greek}\p{Cyrillic}\p{M}]/u', $window) === 0) {
                continue;
            }
            if (--$this->remaining < 0 || strlen($window) > 1024) {
                return null;
            }
            $candidate = preg_replace('/\p{Zs}++/u', ' ', $window);
            $clean = preg_replace(self::OVERLAY, '', $candidate);
            $nfd = \Normalizer::normalize($clean, \Normalizer::FORM_D);
            if ($nfd === false) {
                return null;
            }
            $reduced = preg_replace('/\p{Mn}{2,}+/u', '', $nfd);
            $stacked = $nfd !== $reduced;
            if ($clean === $candidate && !$stacked && !preg_match('/[\p{Greek}\p{Cyrillic}]/u', $clean)) {
                continue;
            }
            $view = \Normalizer::normalize($reduced, \Normalizer::FORM_C);
            if ($view === false) {
                return null;
            }
            try {
                $this->icu ??= new \Spoofchecker();
                foreach ([[$view, $target], [mb_strtolower($view, 'UTF-8'), mb_strtolower($target, 'UTF-8')]] as [$a,$b]) {
                    $error = 0;
                    $same = $a === $b || $this->icu->areConfusable($a, $b, $error);
                    if ($same) {
                        if ($stacked || preg_match('/\p{Zs}{9}/u', $window)) {
                            $uncertain = true;
                            break;
                        }
                        return true;
                    }
                    if ($error) {
                        return null;
                    }
                }
            } catch (\IntlException) {
                return null;
            }
        }
        return $uncertain ? null : false;
    }
}
