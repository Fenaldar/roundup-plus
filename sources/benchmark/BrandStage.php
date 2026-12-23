<?php
declare(strict_types=1);

namespace Roundup\Benchmark;

use Roundup\Profiles\{Action, BrandDetector, BrandTrace, Decision, DisplayBrandDetector,
    Engine, InvalidSender, MailboxPolicy, NormalizedListMatcher, SenderParser};

require_once __DIR__ . '/BrandCatalog.php';

final class BrandStage implements BrandDetector
{
    public array $hits = [];
    public bool $checked = false;

    public function __construct(private BrandCatalog $catalog, private string $group, private array $rules) {}

    public function decide(MailboxPolicy $policy, string $raw): Decision
    {
        if ($this->group === 'nine') {
            // The unmodified engine also owns the optional strict-parser retry.
            $trace = new BrandTrace();
            $decision = (new Engine(brands: new DisplayBrandDetector($trace)))->evaluate($policy, $raw);
            $this->checked = $trace->checked;
            if ($trace->labels) {
                $parser = new SenderParser();
                try {
                    $domain = $parser->parse($raw)->domain;
                } catch (InvalidSender) {
                    [, $domain] = $parser->brandComparison($raw, $policy->profile);
                }
                $this->recordBase($trace, $domain);
            }
            return $decision;
        }

        // Engine handles all non-brand stages. Its built-in retry accepts only
        // DisplayBrandDetector, so apply the same narrow parser gate here.
        $decision = (new Engine(brands: $this))->evaluate($policy, $raw);
        $p = $policy->profile;
        if (!$this->checked && (($p->quotedMime && $decision->reason === 'invalid-quoted-text')
            || ($p->invisibleBrands && $decision->reason === 'invalid-unicode'))) {
            try {
                [$name, $domain, $signal] = (new SenderParser())->brandComparison($raw, $p);
                $unique = (new DisplayBrandDetector())->impersonates($name, $domain, $this->rules, true);
                if ($this->impersonates($name, $domain, $p->brands) === true && $unique === true
                    && count($this->hits) === 1) {
                    return new Decision(Action::Spam, 'brands-' . $signal);
                }
            } catch (InvalidSender) {
                // A failed retry never continues into allow or default rules.
            }
        }
        return $decision;
    }

    private function recordBase(BrandTrace $trace, string $domain): void
    {
        foreach (BrandCatalog::BASE as $id) {
            $r = $this->rules[$id];
            if (in_array($r['name'], $trace->labels, true)) {
                $ok = NormalizedListMatcher::matchesHost($domain, $r['hosts']);
                $this->hits[$id] = ['legacy', $ok ? 'compatible' : 'legacy-match', false];
            }
        }
    }

    public function impersonates(string $display, string $domain, array $brands): ?bool
    {
        $this->checked = true;
        $block = $review = false;
        if ($this->group === 'all') {
            $trace = new BrandTrace();
            $legacy = (new DisplayBrandDetector($trace))->impersonates($display, $domain, $brands);
            $this->recordBase($trace, $domain);
            $block = $legacy === true;
            $review = $legacy === null;
        }
        foreach ($this->rules as $id => $r) {
            if ($this->group === 'all' && in_array($id, BrandCatalog::BASE, true)) {
                continue;
            }
            $trace = new BrandTrace();
            $match = (new DisplayBrandDetector($trace))->impersonates($display, $domain, [$r]);
            if (!$trace->labels && $match !== null) {
                continue;
            }
            $strategy = in_array($this->group, ['all','word'], true) ? 'word'
                : (BrandCatalog::STRATEGIES[$id] ?? 'word');
            $reason = !$trace->labels ? 'uncertain-match'
                : $this->catalog->classify($r, $id, $strategy, $display, $domain, $trace->unicode);
            if ($id === 'ing' && $match === false && $reason !== 'compatible') {
                $reason = 'title';
            }
            $diagnostic = in_array($reason, ['collision','partial','observe'], true)
                || ($this->group === 'observe' && !in_array($reason, ['compatible','title','deceptive-host'], true));
            $this->hits[$id] = [$strategy, $reason, $diagnostic];
            if ($reason === 'deceptive-host') {
                $block = true;
            } elseif (!$diagnostic && !in_array($reason, ['compatible','title'], true)) {
                $review = true;
            }
        }
        return $block ? true : ($review ? null : false);
    }
}
