<?php
declare(strict_types=1);

namespace Roundup\Benchmark;

use Roundup\Profiles\{Configuration, MailboxPolicy};

require_once __DIR__ . '/Report.php';
require_once __DIR__ . '/BrandStage.php';

final class BrandComparison
{
    private const ACTIONS = ['inbox','spam','review'];
    private const FLAGS = ['new_spam','lost_spam','new_false_positive','avoided_false_positive',
        'new_review','resolved_review','reason_only'];
    private BrandCatalog $catalog;
    private array $groups = ['nine','all','word','context','observe'];
    private array $policies = [], $rules = [], $stats = [], $counts = [], $matrix = [], $pairs = [];
    private array $files = [], $settings = [];

    public function __construct(Configuration $config, array $aliases, ?array $extra, ?string $directory)
    {
        $this->catalog = new BrandCatalog();
        [$edits,$names] = $directory === null ? [[],[]] : BrandCatalog::changes($directory);
        if ($names) {
            $this->groups[] = 'aliases';
        }
        if ($edits) {
            $this->groups[] = 'domains';
        }
        demand(count($aliases) >= 1 && count($aliases) <= 16, 'alias-count');
        foreach ($aliases as $alias) {
            $id = strtolower($alias);
            demand(!isset($this->policies[$id]), 'duplicate-alias');
            $base = $config->mailbox($id);
            $profile = $base->profile;
            $rules = $this->catalog->expand($profile);
            $this->rules[$id] = ['normal'=>$rules, 'domains'=>BrandCatalog::apply($rules, $edits),
                'aliases'=>BrandCatalog::aliases($rules, $names)];
            $this->policies[$id] = [$base];
            if ($extra !== null) {
                $lists = $base->lists;
                $lists['central-blacklist'] = array_values(array_unique(array_merge(
                    $lists['central-blacklist'] ?? [], $extra)));
                $this->policies[$id][] = new MailboxPolicy($profile, $lists);
            }
            $this->settings[$id] = ['profile'=>$config->profileIds[$id],
                'quotedmime'=>$profile->quotedMime,'invisiblebrands'=>$profile->invisibleBrands,
                'icu_base'=>array_map(fn($r) => $r['confusables'], array_intersect_key($rules, array_flip(BrandCatalog::BASE))),
                'icu_added'=>$rules['vwbank']['confusables'],
                'policy_sha256'=>array_map(fn($p) => hash('sha256', serialize($p)), $this->policies[$id]),
                'rules_sha256'=>hash('sha256', serialize($this->rules[$id]))];
        }
    }

    private static function revision(): string
    {
        $root = dirname(__DIR__, 2);
        $path = "$root/.git/HEAD";
        if (!is_file($path)) {
            $path = "$root/COMMIT";
        }
        demand(is_file($path), 'missing-revision');
        $sha = trim(file_get_contents($path));
        if (preg_match('~^ref: (refs/heads/[a-zA-Z0-9._/-]+)$~D', $sha, $m) && !str_contains($sha, '..')) {
            $ref = "$root/.git/$m[1]";
            if (is_file($ref)) {
                $sha = trim(file_get_contents($ref));
            } elseif (is_file("$root/.git/packed-refs")) {
                foreach (file("$root/.git/packed-refs", FILE_IGNORE_NEW_LINES) as $line) {
                    if (substr($line, 41) === $m[1]) {
                        $sha = substr($line, 0, 40);
                    }
                }
            }
        }
        demand(preg_match('/^[0-9a-f]{40}$/D', $sha) === 1, 'invalid-revision');
        return $sha;
    }

    private static function save(string $path, string $text): void
    {
        $file = fopen($path, 'xb');
        demand(fwrite($file, $text) === strlen($text) && fflush($file) && fclose($file), 'incomplete-write');
    }

    public function write(string $dir, array $datasets, Labels $labels): void
    {
        $manifest = ['git_commit'=>self::revision(),'php'=>PHP_VERSION,'icu'=>INTL_ICU_VERSION,
            'variants'=>$this->groups,'catalog_sha256'=>$this->catalog->fingerprint,
            'parser'=>'strict-profile-options','profiles'=>$this->settings];
        Report::newDirectory($dir);
        $key = ['mailbox','profile','extra_blacklist'];
        $group = [...$key,'variant'];
        $item = [...$key,'dataset','sha256'];
        $pair = [...$key,'dataset','before','after'];
        $schemas = [
            'summary'=>[...$group,'total','spam','inbox','review','spam_samples','legitimate_samples',
                'detected','false_positives','detection_pct','false_positive_pct','review_pct','diagnostic_hits'],
            'brand-summary'=>[...$group,'dataset','brand','hits'],
            'strategy-summary'=>[...$group,'dataset','strategy','hits'],
            'decision-reasons'=>[...$group,'dataset','action','reason','count'],
            'review-reasons'=>[...$group,'dataset','reason','count'],
            'brand-diagnostics'=>[...$item,'variant','brand','strategy','finding','diagnostic','action','reason'],
            'false-positives'=>[...$item,'variant','reason'],
            'decision-transitions'=>[...$item,'before','after','old_action','new_action','old_reason','new_reason',...self::FLAGS],
            'transition-matrix'=>[...$pair,'old_action','new_action','count'],
            'pair-summary'=>[...$pair,'total',...self::FLAGS],
        ];
        foreach ($schemas as $name => $columns) {
            $this->files[$name] = new Csv("$dir/$name.csv", $columns);
        }
        $audit = new Csv("$dir/assignments.csv", ['origin','source','sha256','dataset','sample_id','basis','status']);
        $truth = [];
        $duplicates = 0;
        foreach ($datasets as $origin => $path) {
            $number = 0;
            foreach (Samples::read($path, true, true) as [$raw,$hash]) {
                ++$number;
                $assignment = $labels->assign($hash, $origin, '', $audit);
                if ($assignment === null) {
                    ++$duplicates;
                    continue;
                }
                $truth[$hash] = $assignment[0];
                foreach ($this->policies as $alias => $runs) {
                    foreach ($runs as $extra => $policy) {
                        $this->sample($alias, $extra, $policy, $assignment[0], $hash, $raw);
                    }
                }
            }
            demand($number > 0, 'empty-dataset');
        }
        $labels->validate();
        $audit->close();
        ksort($truth);
        $manifest['unique_messages'] = count($truth);
        $manifest['duplicates'] = $duplicates;
        $manifest['datasets'] = array_count_values($truth) + ['spam'=>0,'legitimate'=>0];
        $manifest['classifications_sha256'] = hash('sha256', json_encode($truth, JSON_THROW_ON_ERROR));
        $markdown = $this->summarize($manifest['datasets']);
        foreach ($this->files as $csv) {
            $csv->close();
        }
        self::save("$dir/comparison.md", $markdown);
        self::save("$dir/run-manifest.json", json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
        demand(fclose(fopen("$dir/COMPLETE", 'xb')), 'completion-marker');
    }

    private function increment(string $report, array $dimensions): void
    {
        $k = implode('|', $dimensions);
        $this->counts[$report][$k] = ($this->counts[$report][$k] ?? 0) + 1;
    }

    private function sample(string $alias, int $extra, MailboxPolicy $policy, string $set, string $hash, string $raw): void
    {
        $key = [$alias,$this->settings[$alias]['profile'],$extra];
        $item = [...$key,$set,$hash];
        $previous = [];
        foreach ($this->groups as $variant) {
            $stage = new BrandStage($this->catalog, $variant, $this->rules[$alias][$variant] ?? $this->rules[$alias]['normal']);
            $decision = $stage->decide($policy, $raw);
            $action = $decision->action->value;
            $reason = $decision->reason;
            $dims = [...$key,$variant,$set];
            $idx = implode('|', [...$key,$variant]);
            $this->stats[$idx] ??= ['spam'=>0,'inbox'=>0,'review'=>0,'detected'=>0,'fp'=>0,'diagnostics'=>0];
            $stats = &$this->stats[$idx];
            ++$stats[$action];
            $this->increment('decision-reasons', [...$dims,$action,$reason]);
            if ($action === 'review') {
                $this->increment('review-reasons', [...$dims,$reason]);
            } elseif ($action === 'spam') {
                ++$stats[$set === 'spam' ? 'detected' : 'fp'];
                if ($set === 'legitimate') {
                    $this->files['false-positives']->row([...$item,$variant,$reason]);
                }
            }
            foreach ($stage->hits as $brand => [$strategy,$finding,$diag]) {
                $this->increment('brand-summary', [...$dims,$brand]);
                $this->increment('strategy-summary', [...$dims,$strategy]);
                $stats['diagnostics'] += (int)$diag;
                $this->files['brand-diagnostics']->row([...$item,$variant,$brand,$strategy,$finding,(int)$diag,$action,$reason]);
            }
            if (!$stage->hits) {
                $state = $stage->checked ? 'no-match' : ($action === 'review' ? 'parser-review' : 'not-reached');
                $this->files['brand-diagnostics']->row([...$item,$variant,'','',$state,0,$action,$reason]);
            }
            unset($stats);
            foreach ($previous as $before => [$old,$why]) {
                $pair = implode('|', [...$key,$set,$before,$variant]);
                $flags = self::flags($set, $old, $action, $why, $reason);
                $this->files['decision-transitions']->row([...$item,$before,$variant,$old,$action,$why,$reason,...$flags]);
                $this->matrix[$pair][$old][$action] = ($this->matrix[$pair][$old][$action] ?? 0) + 1;
                foreach ($flags as $i => $value) {
                    $this->pairs[$pair][$i] = ($this->pairs[$pair][$i] ?? 0) + $value;
                }
            }
            $previous[$variant] = [$action,$reason];
        }
    }

    public static function flags(string $set, string $old, string $new, string $why, string $reason): array
    {
        $gain = $old !== 'spam' && $new === 'spam';
        $loss = $old === 'spam' && $new !== 'spam';
        return array_map('intval', [$set === 'spam' && $gain, $set === 'spam' && $loss,
            $set === 'legitimate' && $gain, $set === 'legitimate' && $loss,
            $old !== 'review' && $new === 'review', $old === 'review' && $new !== 'review',
            $old === $new && $why !== $reason]);
    }

    private function summarize(array $sizes): string
    {
        $pct = fn($n,$total) => $total ? number_format(100 * $n / $total, 4, '.', '') : 'NA';
        $total = array_sum($sizes);
        $sizeText = "$total eindeutige Nachrichten, davon {$sizes['spam']} Spam und {$sizes['legitimate']} legitim.";
        $md = "# Markenvergleich\n\n$sizeText"
            . "\n\n| Postfach | Profil | Zusatzliste | Variante | Spam | Inbox | Review | Erkennung % | Fehlalarm % | Review % | Diagnosen |\n"
            . "|---|---|---|---|---:|---:|---:|---:|---:|---:|---:|\n";
        foreach ($this->stats as $idx => $s) {
            $key = explode('|', $idx);
            demand($total === $s['spam'] + $s['inbox'] + $s['review'], 'incomplete-group');
            $rates = [$pct($s['detected'],$sizes['spam']),$pct($s['fp'],$sizes['legitimate']),$pct($s['review'],$total)];
            $this->files['summary']->row([...$key,$total,$s['spam'],$s['inbox'],$s['review'],$sizes['spam'],
                $sizes['legitimate'],$s['detected'],$s['fp'],...$rates,$s['diagnostics']]);
            $md .= '| ' . implode(' | ', [...$key,$s['spam'],$s['inbox'],$s['review'],...$rates,$s['diagnostics']]) . " |\n";
        }
        foreach ($this->counts as $report => $counts) {
            ksort($counts);
            foreach ($counts as $idx => $count) {
                $this->files[$report]->row([...explode('|',$idx),$count]);
            }
        }
        foreach ($this->pairs as $idx => $numbers) {
            $pair = explode('|', $idx);
            $sum = 0;
            foreach (self::ACTIONS as $old) {
                foreach (self::ACTIONS as $new) {
                    $count = $this->matrix[$idx][$old][$new] ?? 0;
                    $sum += $count;
                    $this->files['transition-matrix']->row([...$pair,$old,$new,$count]);
                }
            }
            demand($sum === $sizes[$pair[3]], 'incomplete-pair');
            $this->files['pair-summary']->row([...$pair,$sum,...$numbers]);
        }
        return $md . "\nNA bedeutet fehlende Datengrundlage. Diagnosen zählen Marken pro Nachricht. "
            . "Die Vergleiche je Bestand stehen in pair-summary.csv und transition-matrix.csv.\n";
    }
}
