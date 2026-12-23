<?php
declare(strict_types=1);

namespace Roundup\Benchmark;

use Roundup\Profiles\{Normalize, NormalizedListMatcher, Profile, Stage};

require_once __DIR__ . '/../profiles/Engine.php';

final class BrandCatalog
{
    public const BASE = ['adac','dhl','paypal','amazon','dkb','trade','consors','sparkasse','ing'];
    public const NAMES = [
        'adac' => ['ADAC', 'Allgemeiner Deutscher Automobil-Club'],
        'dhl' => ['DHL', 'DHL Express'],
        'paypal' => ['PayPal', 'PayPal Europe'],
        'amazon' => ['Amazon', 'Amazon Pay'],
        'dkb' => ['DKB', 'Deutsche Kreditbank'],
        'trade' => ['Trade Republic', 'TradeRepublic'],
        'consors' => ['Consorsbank', 'Consors Bank'],
        'sparkasse' => ['Sparkasse', 'Sparkassen-Finanzgruppe'],
        'ing' => ['ING', 'ING-DiBa'],
        'sumup' => ['SumUp', 'SumUp Payments'],
        'allinkl' => ['ALL-INKL', 'ALL-INKL.COM', 'ALL INKL.COM'],
        'vrbank' => ['Volksbank', 'Raiffeisenbank', 'Volksbanken Raiffeisenbanken', 'VR-Bank', 'VR Bank'],
        'elster' => ['ELSTER', 'Mein ELSTER'],
        'bzst' => ['Bundeszentralamt für Steuern', 'BZSt', 'BZStOnline-Portal'],
        'n26' => ['N26', 'N26 Bank'],
        'easybank' => ['easybank', 'easybank Deutschland'],
        'openbank' => ['Openbank', 'Open Bank S.A.'],
        'stripe' => ['Stripe', 'Stripe Payments'],
        'finom' => ['Finom', 'Finom Payments'],
        'mypos' => ['myPOS', 'myPOS Europe'],
        'doctolib' => ['Doctolib', 'Doctolib Patient'],
        'edeka' => ['EDEKA', 'EDEKA App'],
        'lidl' => ['Lidl', 'Lidl Plus'],
        'mercedes' => ['Mercedes-Benz', 'Mercedes Benz', 'Mercedes-Benz Financial Services'],
        'avis' => ['AVIS', 'Avis Rent a Car', 'Avis Preferred'],
        'ayvens' => ['Ayvens', 'Ayvens Carmarket'],
        'ninja' => ['NinjaTrader', 'NinjaTrader Brokerage', 'Ninja Trader'],
        'barclays' => ['Barclays', 'Barclays Bank', 'Barclays Consumer Bank Europe'],
        'vwbank' => ['Volkswagen Bank', 'VW Bank', 'Volkswagen Financial Services', 'VW Financial Services'],
    ];
    public const STRATEGIES = [
        'vwbank'=>'compound', 'trade'=>'compound', 'mercedes'=>'compound',
        'avis'=>'ambiguous', 'finom'=>'ambiguous', 'lidl'=>'ambiguous',
        'ing'=>'context', 'stripe'=>'context', 'n26'=>'exact',
        'vrbank'=>'diagnostic', 'sparkasse'=>'diagnostic', 'elster'=>'diagnostic',
    ];
    private array $hosts = [];
    private array $unresolved = [];

    public readonly string $fingerprint;

    public function __construct()
    {
        $file = fopen(__DIR__ . '/../../docs/brand-domain-research.csv', 'rb');
        $ctx = hash_init('sha256');
        $fields = fgetcsv($file, null, ',', '"', '');
        $seen = [];
        while (($cells = fgetcsv($file, null, ',', '"', '')) !== false) {
            hash_update($ctx, serialize($cells));
            $r = array_combine($fields, $cells);
            $id = $r['brand_id'];
            $domain = $r['domain'];
            $public = $r['status'] === 'bestätigt';
            $trial = in_array($domain, ['volkswagenbank.de','dkb.de'], true)
                && $r['status'] === 'unbestätigt, Sekundärhinweis'; // Synthetic hypothesis only.
            $host = $public || $trial ? "exact:$domain" : '';
            if (Normalize::domain($domain) !== $domain || (self::NAMES[$id][0] ?? null) !== $r['brand'] || isset($seen[$id][$domain])
                || $r['proposed_host'] !== $host || str_ends_with($domain, '.invalid')) {
                throw new \LogicException('Invalid research matrix');
            }
            $seen[$id][$domain] = true;
            if ($host !== '') {
                $this->hosts[$id][] = $domain;
            } else {
                $this->unresolved[$id][] = $domain;
            }
        }
        fclose($file);
        $this->fingerprint = hash_final($ctx);
        if (count($seen) !== 29 || count(self::NAMES) !== 29) {
            throw new \LogicException('Incomplete catalog');
        }
    }

    public function rules(bool $icu): array
    {
        $rules = [];
        foreach (self::NAMES as $id => $names) {
            $rules[$id] = ['name'=>$names[0], 'aliases'=>array_slice($names, 1),
                'hosts'=>array_map(fn($d) => "exact:$d", $this->hosts[$id] ?? []), 'confusables'=>$icu];
        }
        return $rules;
    }

    // Only the IDs are mapped. Never replace a loaded rule with the CSV's version.
    public function expand(Profile $profile): array
    {
        demand(in_array(Stage::Brands, $profile->enabled, true) && count($profile->brands) === 9,
            'nine-enabled-brands-required');
        $base = [];
        foreach ($profile->brands as $rule) {
            $id = array_search(strtolower($rule['name']), array_map(fn($n) => strtolower($n[0]), self::NAMES), true);
            demand(in_array($id, self::BASE, true) && !isset($base[$id]), 'unexpected-base-brand');
            foreach ($rule['hosts'] as $entry) {
                demand(!str_ends_with($entry, '.invalid'), 'placeholder-host');
            }
            $base[$id] = $rule;
        }
        // New names inherit ICU only when every base rule opts in. Mixed modes stay mixed.
        $icu = !array_filter($base, fn($r) => !$r['confusables']);
        return $base + $this->rules($icu);
    }

    public static function changes(string $directory): array
    {
        $file = privatePath(privatePath($directory, true) . '/brands.conf', false);
        $size = filesize($file);
        demand($size > 0 && $size <= 65536, 'brand-file-size');
        $stream = fopen($file, 'rb');
        $stat = fstat($stream);
        $before = lstat($file);
        demand($stat['dev'] === $before['dev'] && $stat['ino'] === $before['ino']
            && $stat['nlink'] === 1 && ($stat['mode'] & 0170777) === 0100600
            && flock($stream, LOCK_SH | LOCK_NB), 'brand-file-changed');
        $raw = stream_get_contents($stream, 65537);
        fclose($stream);
        demand(is_string($raw) && strlen($raw) === $size, 'brand-file-changed');
        $edits = $aliases = [];
        demand(preg_match('//u', $raw) === 1 && !preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $raw),
            'brand-file-encoding');
        foreach (explode("\n", $raw) as $line) {
            $line = trim($line, " \t\r");
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            if (preg_match('/^([a-z0-9]+) alias ([\p{L}\p{N}][\p{L}\p{N} .&-]{2,100})$/uD', $line, $m)) {
                [, $id, $alias] = $m;
                demand(isset(self::NAMES[$id]) && Normalize::unicode($alias) === $alias
                    && !str_contains($alias, '  ') && !in_array(strtolower(trim($alias, ' .-')), ['vw','vr'], true),
                    'invalid-brand-alias');
                $aliases[$id][] = $alias;
                continue;
            }
            demand(preg_match('/^([a-z0-9]+) (add|remove) exact:([a-z0-9.-]+)$/D', $line, $m) === 1,
                'brand-edit-syntax');
            [, $id, $op, $domain] = $m;
            demand(isset(self::NAMES[$id]) && Normalize::domain($domain) === $domain
                && !isset($edits[$id][$domain]) && !str_ends_with($domain, '.invalid')
                && !preg_match('/(?:^|\.)(?:amazonses\.com|sparkpostmail\.com|sparkpost\.com|exacttarget\.com|salesforce\.com|marketingcloud\.com|elaine\.io|artegic\.de|sendgrid\.net|mailgun\.org)$/D', $domain),
                'invalid-brand-edit');
            $edits[$id][$domain] = $op;
        }
        demand($edits || $aliases, 'empty-brand-edits');
        return [$edits, $aliases];
    }

    public static function aliases(array $rules, array $aliases): array
    {
        $seen = [];
        foreach ($rules as $rule) {
            foreach ([$rule['name'], ...$rule['aliases']] as $name) {
                $seen[mb_strtolower($name, 'UTF-8')] = true;
            }
        }
        foreach ($aliases as $id => $items) {
            foreach ($items as $name) {
                $key = mb_strtolower($name, 'UTF-8');
                demand(!isset($seen[$key]) && count($rules[$id]['aliases']) < 16, 'duplicate-or-excess-alias');
                $rules[$id]['aliases'][] = $name;
                $seen[$key] = true;
            }
        }
        return $rules;
    }

    public static function apply(array $rules, array $edits): array
    {
        foreach ($edits as $id => $commands) {
            foreach ($commands as $domain => $op) {
                $hosts = $rules[$id]['hosts'];
                $key = "exact:$domain";
                if ($op === 'add') {
                    demand(!NormalizedListMatcher::matchesHost($domain, $hosts), 'redundant-brand-add');
                    $hosts[] = $key;
                } else {
                    demand(in_array($key, $hosts, true) && !($id === 'amazon' && $domain === 'amazon.es'),
                        'unknown-or-protected-host');
                    $hosts = array_values(array_diff($hosts, [$key]));
                    demand(!NormalizedListMatcher::matchesHost($domain, $hosts), 'covered-by-tree');
                }
                $rules[$id]['hosts'] = $hosts;
            }
        }
        return $rules;
    }

    public function classify(array $rule, string $id, string $strategy, string $display, string $domain, bool $unicode): string
    {
        $hosts = $rule['hosts'];
        if (NormalizedListMatcher::matchesHost($domain, $hosts)) {
            return 'compatible';
        }
        if ($strategy === 'diagnostic') {
            return 'observe';
        }
        if ($strategy === 'context' && $id === 'ing' && preg_match('/^Ing\. \p{Lu}\p{Ll}+$/uD', $display)) {
            return 'context';
        }
        if ($strategy === 'context' && $id === 'stripe' && preg_match('/^Blue Stripe$/iuD', $display)) {
            return 'collision';
        }
        if ($strategy === 'ambiguous') {
            $collision = match ($id) {
                'avis' => '/^Avis de livraison$/iuD',
                'finom' => '/^Finom étel$/iuD',
                'lidl' => '/^(?:Frau|Herr) Lidl$/iuD',
            };
            return preg_match($collision, $display) ? 'collision' : 'context';
        }
        if ($strategy === 'exact' && strcasecmp($display, self::NAMES[$id][0]) !== 0) {
            return $unicode ? 'unicode' : 'partial';
        }
        // Compound rules have only complete multi-part names in NAMES, never VW or VR.
        if (!$hosts) {
            return 'no-host';
        }
        if (in_array($domain, $this->unresolved[$id] ?? [], true)) {
            return 'unresolved';
        }
        if ($unicode) {
            return 'unicode';
        }
        foreach ($hosts as $host) {
            [, $host] = explode(':', $host, 2);
            if (str_starts_with($domain, $host . '.')) {
                return 'deceptive-host';
            }
        }
        return 'different-host';
    }
}
