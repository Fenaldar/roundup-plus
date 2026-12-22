<?php
declare(strict_types=1);

namespace Roundup\Tests;

use Roundup\Profiles\{BrandTrace, DisplayBrandDetector, InvalidSender, SenderParser};

require_once __DIR__ . '/../../sources/profiles/Engine.php';

// Test-only brand stage. "next" means continue the normal rules, never grant inbox access.
final class BrandPrototype
{
    public const GROUPS = ['nine', 'all', 'context', 'observe'];
    private const BASE = ['adac','dhl','paypal','amazon','dkb','trade','consors','sparkasse','ing'];
    private const NAMES = [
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
    private const STRATEGIES = [
        'vwbank'=>'compound', 'trade'=>'compound', 'mercedes'=>'compound',
        'avis'=>'ambiguous', 'finom'=>'ambiguous', 'lidl'=>'ambiguous',
        'ing'=>'context', 'stripe'=>'context', 'n26'=>'exact',
        'vrbank'=>'diagnostic', 'sparkasse'=>'diagnostic', 'elster'=>'diagnostic',
    ];
    private array $hosts = [];
    private array $unresolved = [];

    public function __construct()
    {
        $file = fopen(__DIR__ . '/../../docs/brand-domain-research.csv', 'rb');
        $fields = fgetcsv($file, null, ',', '"', '');
        $seen = [];
        while (($cells = fgetcsv($file, null, ',', '"', '')) !== false) {
            $r = array_combine($fields, $cells);
            $id = $r['brand_id'];
            $domain = $r['domain'];
            $public = $r['status'] === 'bestätigt';
            $trial = in_array($domain, ['volkswagenbank.de','dkb.de'], true)
                && $r['status'] === 'unbestätigt, Sekundärhinweis'; // Synthetic hypothesis only.
            $host = $public || $trial ? "exact:$domain" : '';
            if ((self::NAMES[$id][0] ?? null) !== $r['brand'] || isset($seen[$id][$domain])
                || $r['proposed_host'] !== $host || str_ends_with($domain, '.invalid')) {
                throw new \LogicException('Invalid synthetic research matrix');
            }
            $seen[$id][$domain] = true;
            if ($host !== '') {
                $this->hosts[$id][] = $domain;
            } else {
                $this->unresolved[$id][] = $domain;
            }
        }
        fclose($file);
        if (count($seen) !== 29 || count(self::NAMES) !== 29) {
            throw new \LogicException('Incomplete catalog');
        }
    }

    public function evaluate(string $headers, string $group): array
    {
        if (!in_array($group, self::GROUPS, true)) {
            throw new \InvalidArgumentException('Unknown group');
        }
        try {
            $sender = (new SenderParser())->parse($headers);
        } catch (InvalidSender $error) {
            return ['action'=>'review', 'reason'=>$error->getMessage(), 'hits'=>[]];
        }
        $hits = [];
        $action = 'next';
        foreach (self::NAMES as $id => $names) {
            if ($group === 'nine' && !in_array($id, self::BASE, true)) {
                continue;
            }
            $trace = new BrandTrace();
            $match = (new DisplayBrandDetector($trace))->impersonates($sender->display, $sender->domain, [[
                'name'=>$names[0], 'aliases'=>array_slice($names, 1), 'hosts'=>[], 'confusables'=>true,
            ]]);
            if (!$trace->labels && $match !== null) {
                continue;
            }
            $strategy = in_array($group, ['nine','all'], true) ? 'word' : (self::STRATEGIES[$id] ?? 'word');
            $reason = $match === null && !$trace->labels ? 'uncertain-match'
                : $this->classify($id, $strategy, $sender->display, $sender->domain, $trace->unicode);
            $hits[$id] = $reason;
            if ($reason === 'deceptive-host') {
                $action = 'spam';
            } elseif ($action === 'next' && $group !== 'observe'
                && in_array($reason, ['uncertain-match','no-host','unresolved','context','different-host','unicode'], true)) {
                $action = 'review';
            }
        }
        return ['action'=>$action, 'reason'=>$action === 'next' ? 'continue' : 'brands', 'hits'=>$hits];
    }

    private function classify(string $id, string $strategy, string $display, string $domain, bool $unicode): string
    {
        $hosts = $this->hosts[$id] ?? [];
        if (in_array($domain, $hosts, true)) {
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
            if (str_starts_with($domain, $host . '.')) {
                return 'deceptive-host';
            }
        }
        return 'different-host';
    }
}
