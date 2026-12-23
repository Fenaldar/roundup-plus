<?php
declare(strict_types=1);

namespace Roundup\Benchmark;

use Roundup\Profiles\Stage;

trait BlacklistRanking
{
    private function schemas(): array
    {
        $candidate = 'mailbox id spam manual_spam legitimate manual_legitimate new_spam already_spam potential_fp '
            . 'senders hosts subdomains archives days campaigns overlapping_candidates blacklist_overlaps conflicts risk priority';
        $group = 'mailbox variant ';
        return [
            'address-candidates'=>$candidate,'domain-candidates'=>$candidate,'tree-candidates'=>$candidate,
            'observations'=>'mailbox message dataset basis address host registrable subdomain suffix private_suffix day campaign '
                . 'central_block local_block central_allow local_allow action reason',
            'distribution'=>'message source day',
            'campaign-summary'=>'campaign messages addresses hosts roots days archives',
            'whitelist-conflicts'=>'id rule source','protected-domains'=>'id source',
            'blacklist-overlap'=>'id rule source relation',
            'candidate-overlap'=>'id other shared_messages',
            'threshold-comparison'=>'mailbox minimum reached recurring_multi_sender eligible unique_new_spam',
            'blacklist-summary'=>$group . 'total spam_samples legitimate_samples detected false_positives detection_pct false_positive_pct inbox review',
            'incremental-detection'=>$group . 'baseline_blacklist baseline_brand baseline_de_default baseline_other new_spam manual_new_spam new_false_positive',
            'decision-transitions'=>'mailbox message dataset basis before after old_action new_action old_reason new_reason',
            'transition-matrix'=>'mailbox dataset before after old_action new_action count',
            'variant-overlap'=>'mailbox before after common_new_spam before_only after_only',
            'false-positives'=>$group . 'message basis reason',
        ];
    }

    private function conflicts(string $entry, array $row): array
    {
        $id = $this->id($entry);
        $protected = [];
        $conflicts = $blocks = 0;
        if ($row['private']) {
            $protected[] = 'private-suffix';
        }
        if (!$row['root']) {
            $protected[] = 'unknown-or-public-suffix';
        }
        if (str_starts_with($entry, 'tree:') && $this->scope->spansSuffix(BlacklistScope::host($entry))) {
            $protected[] = 'nested-suffix';
        }
        foreach ($this->guards as $rule => $sources) {
            if (!BlacklistScope::overlaps($entry, $rule)) {
                continue;
            }
            foreach ($sources as $source => $_) {
                if (in_array($source, ['shared','protected'], true)) {
                    $protected[] = $source;
                } else {
                    ++$conflicts;
                    $this->csv['whitelist-conflicts']->row([$id,$this->id($rule),$source]);
                }
            }
        }
        foreach (array_unique($protected) as $source) {
            $this->csv['protected-domains']->row([$id,$source]);
        }
        foreach ($this->blocks as $rule => $sources) {
            if (BlacklistScope::overlaps($entry, $rule)) {
                ++$blocks;
                foreach ($sources as $source => $_) {
                    $this->csv['blacklist-overlap']->row([$id,$this->id($rule),$source,
                        BlacklistScope::covers($rule, $entry) ? 'covered' : 'partial']);
                }
            }
        }
        return [$conflicts,(bool)$protected,$blocks];
    }

    private function rank(): array
    {
        $choices = array_fill_keys(['candidate','address-only','exact-only','tree-only','conservative','extended'], []);
        $index = $stats = $pool = [];
        foreach ($this->groups as $entry => $members) {
            foreach ($members as $hash => $_) {
                $index[$hash][] = $entry;
            }
        }
        ksort($this->groups, SORT_STRING);
        foreach ($this->groups as $entry => $members) {
            $kind = explode(':', $entry, 2)[0];
            $id = $this->id($entry);
            $rows = [];
            foreach ($members as $hash => $_) {
                $rows[$hash] = $this->messages[$hash];
            }
            $spam = array_filter($rows, fn($m)=>$m['set'] === 'spam');
            $legit = array_diff_key($rows, $spam);
            $manual = fn($set)=>count(array_filter($set, fn($m)=>$m['basis'] === 'manual'));
            $distinct = fn($field)=>count(array_unique(array_diff(array_column($spam, $field), ['NA'])));
            $n = count($spam);
            $senders = $distinct('address');
            $hosts = $distinct('host');
            $sub = count(array_unique(array_column(array_filter($spam, fn($m)=>$m['root'] !== $m['host']), 'host')));
            $archives = $distinct('archive');
            $days = $distinct('day');
            $campaigns = $distinct('campaign');
            $overlap = [];
            foreach ($members as $hash => $_) {
                foreach ($index[$hash] as $other) {
                    if ($other !== $entry) {
                        $overlap[$other] = ($overlap[$other] ?? 0) + 1;
                    }
                }
            }
            foreach ($overlap as $other => $count) {
                if (strcmp($entry, $other) < 0) {
                    $this->csv['candidate-overlap']->row([$id,$this->id($other),$count]);
                }
            }
            [$conflicts,$protected,$blocks] = $this->conflicts($entry, reset($rows));
            $wide = ($kind === 'exact' && $senders < 2) || ($kind === 'tree' && $hosts < 2);
            $repeat = $days >= 2 || $archives >= 2;
            $safe = !$protected && !$conflicts && !$legit && !$wide && $campaigns >= 2 && $n >= 2;
            $gains = [];
            foreach ($this->policies as $alias => $policy) {
                $enabled = in_array(Stage::CentralBlock, $policy->profile->enabled, true);
                $new = array_filter($spam, fn($m,$h)=>$this->baseline[$alias][$h][0] !== 'spam', ARRAY_FILTER_USE_BOTH);
                $already = $n - count($new);
                if (!$enabled) {
                    $new = [];
                }
                $narrower = $new && $kind !== 'address'
                    && count(array_unique(array_column($new, $kind === 'exact' ? 'address' : 'host'))) < 2;
                $priority = match (true) {
                    $conflicts > 0 || count($legit) > 0=>'conflict',
                    $protected=>'protected',
                    !$enabled=>'disabled',
                    !$n || $wide=>'insufficient',
                    !$new=>'covered',
                    !$safe || $narrower=>'insufficient',
                    $repeat && $n >= 5 && $manual($spam) >= 2 && $campaigns >= 3 && $kind !== 'tree'=>'high',
                    $repeat && $n >= 3=>'medium',
                    default=>'low',
                };
                $report = $kind === 'exact' ? 'domain' : $kind;
                $this->csv["$report-candidates"]->row([$alias,$id,$n,$manual($spam),count($legit),$manual($legit),
                    count($new),$already,count($legit),$senders,$hosts,$sub,$archives,$days,$campaigns,
                    count($overlap),$blocks,$conflicts,match ($kind) {
                        'address'=>'single','exact'=>'whole-host','tree'=>'all-descendants',
                    },$priority]);
                foreach ($this->manifest['thresholds'] as $min) {
                    $s = &$stats[$alias][$min];
                    $s ??= [0,0,0,[]];
                    if ($n >= $min) {
                        ++$s[0];
                        $s[1] += (int)($senders >= 2 && $archives >= 2);
                        if ($safe && !$narrower && $new) {
                            ++$s[2];
                            $s[3] += $new;
                        }
                    }
                    unset($s);
                }
                if ($safe && !$narrower) {
                    $gains += $new;
                }
            }
            if ($gains) {
                $choices['candidate'][] = $entry;
                $choices["$kind-only"][] = $entry;
                $pool[$entry] = [$gains,$repeat && $n >= 3 && $kind !== 'tree'];
            }
        }
        foreach ($this->policies as $alias => $_) {
            foreach ($this->manifest['thresholds'] as $min) {
                [$all,$multi,$eligible,$new] = $stats[$alias][$min] ?? [0,0,0,[]];
                $this->csv['threshold-comparison']->row([$alias,$min,$all,$multi,$eligible,count($new)]);
            }
        }
        // Address before host before tree. Prefer deeper trees at equal scope.
        uksort($pool, static function ($a,$b) {
            $depth = fn($x)=>[explode(':', $x, 2)[0],-substr_count($x, '.'),$x];
            return $depth($a) <=> $depth($b);
        });
        foreach (['conservative','extended'] as $name) {
            $covered = [];
            foreach ($pool as $entry => [$gains,$strong]) {
                if (($name === 'conservative' && !$strong) || !array_diff_key($gains, $covered)) {
                    continue;
                }
                $choices[$name][] = $entry;
                $covered += $gains;
            }
        }
        return $choices;
    }
}
