<?php
declare(strict_types=1);

namespace Roundup\Benchmark;

use Roundup\Profiles\{InvalidSender, Normalize, SenderParser};

final class ContentFeatures
{
    public array $flags = [], $brands = [], $areas = [], $shapes = [], $languages = [];
    public string $sender = '';
    private const LOOK = ['а'=>'a','е'=>'e','о'=>'o','р'=>'p','с'=>'c','у'=>'y','х'=>'x','і'=>'i','ӏ'=>'l',
        'α'=>'a','ο'=>'o','ρ'=>'p'];
    private const LANGUAGE = [
        'de'=>'der|die|das|sie|ihre?|und|bitte|für|rechnung|zahlung|konto|jetzt|dringend|passwort|gesperrt',
        'en'=>'the|your|please|and|for|invoice|payment|account|now|urgent|password|verify|suspended',
    ];

    public static function normalized(string $input): string
    {
        $s = \Normalizer::normalize($input, \Normalizer::FORM_KC);
        ContentMime::check(is_string($s) && strlen($s) <= 1048576, 'normalization-limit');
        $s = strtr(mb_strtolower($s, 'UTF-8'), self::LOOK);
        $s = preg_replace('/[\p{Cf}\x{034f}\x{fe00}-\x{fe0f}]/u', '', $s);
        $s = preg_replace('/\s+/u', ' ', $s);
        $s = preg_replace_callback('/\b(?:\pL[ ._-]){2,30}\pL\b/u', fn($m)=>str_replace([' ','.','_','-'], '', $m[0]), $s);
        $s = preg_replace('/(\pL)\1{3,}/u', '$1$1', $s);
        ContentMime::check(is_string($s), 'normalization');
        return trim($s);
    }

    private static function mentions(string $s): array
    {
        $found = [];
        foreach (BrandCatalog::NAMES as $id=>$names) {
            foreach ($names as $name) {
                if (preg_match('~(?<![\pL\pN])' . preg_quote(mb_strtolower($name), '~') . '(?![\pL\pN])~u', $s)) {
                    $found[$id] = true;
                    break;
                }
            }
        }
        return $found;
    }

    public function __construct(public ContentMime $mime, string $header, BlacklistScope $scope)
    {
        try {
            $input = $mime->text;
            $input['display'] = '';
            $fromRoot = null;
            try {
                $from = (new SenderParser())->parse($header);
                $this->sender = hash('sha256', "$from->local@$from->domain");
                $input['display'] = $from->display;
                $fromRoot = $scope->split($from->domain)[0];
            } catch (InvalidSender) {
                // No substitute sender or grant.
            }
            foreach ($input as $area=>$raw) {
                $mime->checkTime();
                $text = $this->areas[$area] = self::normalized($raw);
                $this->brands[$area] = self::mentions($text);
                if (!in_array($area, ['subject','body'], true)) {
                    continue;
                }
                $langs = [];
                foreach (self::LANGUAGE as $lang=>$words) {
                    if (preg_match("~\\b(?:$words)\\b~u", $text)) {
                        $langs[] = $lang;
                    }
                }
                $this->languages[$area] = implode('+', $langs) ?: 'unknown';
                if (preg_match('/\p{Cf}|[\x{034f}\x{fe00}-\x{fe0f}]|(?:\b\pL[ ._-]){3}|\p{Latin}\p{Cyrillic}|\p{Cyrillic}\p{Latin}|(\pL)\1{3}/u', $raw)) {
                    $this->flags["$area-obfuscated"] = true;
                    if ($this->brands[$area]) {
                        $this->flags["$area-manipulated-brand"] = true;
                    }
                }
                if ($text !== '') {
                    $this->shapes[$area] = preg_replace('~https?://\S+|\d+|[a-z0-9]{16,}~', '#', mb_substr($text, 0, 512));
                }
            }
            $subject = $input['subject'];
            if (preg_match('/[!?]{3,}|(.)\1{5}/u', $subject)) {
                $this->flags['punctuation'] = true;
            }
            if (mb_strlen($subject) > 160) {
                $this->flags['long'] = true;
            }
            $letters = preg_match_all('/\pL/u', $subject);
            if ($letters >= 12 && preg_match_all('/\p{Lu}/u', $subject) >= 0.8 * $letters) {
                $this->flags['caps'] = true;
            }
            if ($mime->tags) {
                $this->shapes['html'] = implode(',', array_slice($mime->tags, 0, 128));
            }
            $this->flags += $mime->features;
            $roots = [];
            foreach ($mime->urls as [$url,$label]) {
                $mime->checkTime();
                $root = $this->url($url, $label, $scope);
                if ($root !== null) {
                    $roots[$root] = true;
                    if ($fromRoot && $root !== $fromRoot) {
                        $this->flags['external'] = true;
                    }
                }
            }
            if ($roots) {
                ksort($roots);
                $this->shapes['domains'] = implode(',', array_keys($roots));
            }
            if ($mime->urls && isset($this->flags['attachment'])) {
                $this->flags['link-file'] = true;
            }
            if ($this->brands['display'] && $this->brands['body']
                && !array_intersect_key($this->brands['display'], $this->brands['body'])) {
                $this->flags['different-brands'] = true;
            }
        } catch (ContentIssue $e) {
            $mime->errors[$e->getMessage()] = true;
        }
    }

    private function url(string $url, string $label, BlacklistScope $scope): ?string
    {
        $url = trim($url);
        if (str_starts_with($url, '//')) {
            $url = "https:$url";
            $this->flags['relative'] = true;
        }
        if (preg_match('/[\x00-\x20\\\\]|%(?![0-9a-f]{2})/i', $url)) {
            throw new ContentIssue('url-syntax');
        }
        $parts = parse_url($url);
        ContentMime::check(is_array($parts), 'url-syntax');
        if (!isset($parts['scheme'])) {
            $this->flags['relative'] = true;
            return null;
        }
        if (!in_array(strtolower($parts['scheme']), ['http','https'], true)) {
            $this->flags['other-scheme'] = true;
            return null;
        }
        ContentMime::check(isset($parts['host']), 'url-host');
        if (isset($parts['user'])) {
            $this->flags['userinfo'] = true;
        }
        if (isset($parts['port']) && !in_array($parts['port'], [80,443], true)) {
            $this->flags['port'] = true;
        }
        $host = rawurldecode($parts['host']);
        if ($host !== $parts['host']) {
            $this->flags['encoded-host'] = true;
        }
        if (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP)) {
            $this->flags['ip'] = true;
            $root = $host;
        } else {
            try {
                $host = Normalize::domain(rtrim($host, '.'));
            } catch (InvalidSender) {
                throw new ContentIssue('url-host');
            }
            [$root] = $scope->split($host);
            if (!$root) {
                $this->flags['unresolved'] = true;
                $root = $host;
            }
            if (str_contains($host, 'xn--')) {
                $this->flags['idn'] = true;
            }
            if (substr_count($host, '.') - substr_count($root, '.') >= 3) {
                $this->flags['deep'] = true;
            }
            if (in_array($root, ['bit.ly','t.co','tinyurl.com','goo.gl'], true)) {
                $this->flags['shortener'] = true;
            }
            $unicode = self::normalized(idn_to_utf8($host, IDNA_NONTRANSITIONAL_TO_UNICODE) ?: $host);
            $rootLabel = explode('.', idn_to_utf8($root, IDNA_NONTRANSITIONAL_TO_UNICODE) ?: $root)[0];
            $foldedLabel = self::normalized($rootLabel);
            $hostBrands = self::mentions($unicode);
            $this->brands['domain'] = ($this->brands['domain'] ?? []) + $hostBrands;
            $pathBrands = self::mentions(self::normalized(mb_scrub(rawurldecode($parts['path'] ?? ''), 'UTF-8')));
            if (array_diff_key($pathBrands, $hostBrands)) {
                $this->flags['brand-path'] = true;
            }
            foreach (BrandCatalog::NAMES as $id=>$names) {
                $token = strtolower(str_replace(' ', '', $names[0]));
                if (strlen($token) < 4) {
                    continue;
                }
                if (isset($hostBrands[$id]) && !str_contains($root, $token)) {
                    $this->flags['brand-subdomain'] = true;
                }
                if ($token !== $rootLabel && levenshtein($token, $foldedLabel) <= 1) {
                    $this->flags['lookalike'] = true;
                }
            }
        }
        if (preg_match('~^(?:https?://)?([^/?#\s]+\\.[^/?#\s]+)~iu', trim($label), $m)) {
            try {
                $shown = Normalize::domain($m[1]);
                if ($shown !== $host) {
                    $this->flags['mismatch-link'] = true;
                    if (self::mentions($shown)) {
                        $this->flags['brand-conflict'] = true;
                    }
                }
            } catch (InvalidSender) {
                $this->flags['ambiguous-label'] = true;
            }
        }
        return $root;
    }
}
