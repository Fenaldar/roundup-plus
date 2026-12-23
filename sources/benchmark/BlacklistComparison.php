<?php
declare(strict_types=1);

namespace Roundup\Benchmark;

use Roundup\Profiles\{MailboxPolicy, Stage};

trait BlacklistComparison
{
    private function compare(array $sets, array $lists): string
    {
        $runs = $stats = $seen = $matrix = $gains = [];
        foreach ($this->policies as $alias => $base) {
            foreach ($lists as $variant => $entries) {
                $active = $base->lists;
                $central = array_unique(array_merge($active['central-blacklist'] ?? [], $entries));
                sort($central, SORT_STRING);
                $active['central-blacklist'] = $central;
                $runs[$alias][$variant] = new MailboxPolicy($base->profile, $active);
                $this->manifest['effective_central_sha256'][$alias][$variant] = self::digest($central);
                $stats[$alias][$variant] = array_fill_keys(['spam','inbox','review','fp','blacklist','brand',
                    'de','other','new','manual','new_fp'], 0);
                $gains[$alias][$variant] = [];
            }
        }
        // Re-read bounded streams instead of retaining up to 4000 headers.
        foreach ($sets as $path) {
            foreach (Samples::read($path, true, true) as [$raw,$hash]) {
                demand(isset($this->messages[$hash]), 'changed-corpus');
                if (isset($seen[$hash])) {
                    continue;
                }
                $seen[$hash] = true;
                $m = $this->messages[$hash];
                $set = $m['set'];
                foreach ($runs as $alias => $policies) {
                    [$old,$why] = $this->baseline[$alias][$hash];
                    $previous = [];
                    foreach ($policies as $variant => $policy) {
                        [$action,$reason] = $variant === 'baseline' ? [$old,$why] : $this->decide($alias, $policy, $raw);
                        $s = &$stats[$alias][$variant];
                        ++$s[$action];
                        if ($set === 'legitimate' && $action === 'spam') {
                            ++$s['fp'];
                            $s['new_fp'] += (int)($old !== 'spam');
                            $this->csv['false-positives']->row([$alias,$variant,$m['id'],$m['basis'],$reason]);
                        }
                        if ($set === 'spam' && $old === 'spam') {
                            $category = match (true) {
                                str_ends_with($why, 'blacklist')=>'blacklist',
                                str_starts_with($why, 'brands')=>'brand',
                                $why === 'default' && in_array(Stage::Suffix, $policy->profile->enabled, true)
                                    && $policy->profile->suffixes === ['de']=>'de',
                                default=>'other',
                            };
                            ++$s[$category];
                        } elseif ($set === 'spam' && $action === 'spam') {
                            ++$s['new'];
                            $s['manual'] += (int)($m['basis'] === 'manual');
                            $gains[$alias][$variant][$hash] = true;
                        }
                        unset($s);
                        foreach ($previous as $before => [$from,$cause]) {
                            $this->csv['decision-transitions']->row([$alias,$m['id'],$set,$m['basis'],
                                $before,$variant,$from,$action,$cause,$reason]);
                            $cell = &$matrix[$alias][$before][$variant][$set][$from][$action];
                            $cell = ($cell ?? 0) + 1;
                            unset($cell);
                        }
                        $previous[$variant] = [$action,$reason];
                    }
                }
            }
        }
        demand(count($seen) === count($this->messages), 'changed-corpus');
        $sizes = $this->manifest['datasets'];
        $pct = fn($n,$d)=>$d ? number_format(100 * $n / $d, 4, '.', '') : 'NA';
        $md = "# Entwicklungsvergleich\n\nNur zur manuellen Prüfung. Fehlende legitime Fälle belegen keine Sicherheit.\n\n"
            . "| Postfach | Variante | Spam erkannt | zusätzlich | Fehlalarme | neu | Erkennung % | Fehlalarm % |\n"
            . "|---|---|---:|---:|---:|---:|---:|---:|\n";
        foreach ($stats as $alias => $variants) {
            foreach ($variants as $variant => $s) {
                $detected = $s['spam'] - $s['fp'];
                $rates = [$pct($detected,$sizes['spam']),$pct($s['fp'],$sizes['legitimate'])];
                $this->csv['blacklist-summary']->row([$alias,$variant,count($seen),$sizes['spam'],$sizes['legitimate'],
                    $detected,$s['fp'],...$rates,$s['inbox'],$s['review']]);
                $this->csv['incremental-detection']->row([$alias,$variant,$s['blacklist'],$s['brand'],$s['de'],
                    $s['other'],$s['new'],$s['manual'],$s['new_fp']]);
                $md .= '| ' . implode(' | ', [$alias,$variant,$detected,$s['new'],$s['fp'],$s['new_fp'],...$rates]) . " |\n";
            }
            foreach ($matrix[$alias] ?? [] as $before => $pairs) {
                foreach ($pairs as $after => $datasets) {
                    $a = $gains[$alias][$before];
                    $b = $gains[$alias][$after];
                    $this->csv['variant-overlap']->row([$alias,$before,$after,count(array_intersect_key($a,$b)),
                        count(array_diff_key($a,$b)),count(array_diff_key($b,$a))]);
                    foreach ($sizes as $set => $size) {
                        $total = 0;
                        foreach (['inbox','spam','review'] as $from) {
                            foreach (['inbox','spam','review'] as $to) {
                                $n = $datasets[$set][$from][$to] ?? 0;
                                $total += $n;
                                $this->csv['transition-matrix']->row([$alias,$set,$before,$after,$from,$to,$n]);
                            }
                        }
                        demand($total === $size, 'incomplete-matrix');
                    }
                }
            }
        }
        return $md . "\nNA = kein Nenner. Entwicklungsergebnisse sind keine unabhängige Validierung.\n";
    }
}
