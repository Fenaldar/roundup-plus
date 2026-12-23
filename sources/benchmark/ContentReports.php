<?php
declare(strict_types=1);

namespace Roundup\Benchmark;

trait ContentReports
{
    private array $csv = [], $stats = [], $matrix = [], $pairs = [], $clusters = [], $frequency = [];
    private int $clusterId = 0;

    private function open(string $dir, bool $private): void
    {
        $v = 'mailbox variant ';
        $pair = 'mailbox dataset before after ';
        $flags = 'new_spam lost_spam new_false_positive avoided_false_positive new_review resolved_review reason_only unchanged';
        $schemas = [
            'content-summary'=>$v . 'total spam inbox review spam_samples legitimate_samples detected false_positives detection_pct false_positive_pct review_pct hit_messages rule_hits errors',
            'incremental-detection'=>$v . 'blacklist brand de other new_spam manual_new_spam new_false_positive',
            'rule-summary'=>$v . 'dataset basis rule count',
            'group-summary'=>$v . 'dataset basis group messages',
            'feature-overlap'=>'dataset basis group_a group_b messages',
            'score-distribution'=>$v . 'dataset basis score messages',
            'threshold-comparison'=>$v . 'minimum score_hits applicable_hits new_spam new_false_positive',
            'diagnostics'=>'message dataset basis subject_language body_language authentication spf dkim dmarc score families status',
            'brand-locations'=>'message area brand',
            'campaign-summary'=>'kind cluster messages senders spam legitimate',
            'analysis-errors'=>'message dataset basis code',
            'decision-transitions'=>'mailbox message dataset basis before after old_action new_action old_reason new_reason ' . $flags,
            'transition-matrix'=>$pair . 'old_action new_action count','pair-summary'=>$pair . 'messages ' . $flags,
            'false-positives'=>$v . 'message basis reason','review-reasons'=>$v . 'message dataset basis reason',
        ];
        foreach (ContentRules::GROUPS as $group) {
            $name = match ($group) {'links'=>'link','attachments'=>'attachment',default=>$group};
            $schemas["$name-summary"] = 'dataset basis rule hits';
        }
        if ($private) {
            $schemas['private-evidence'] = 'message group rule points';
            $schemas['private-candidates'] = 'cluster messages senders spam legitimate rule_ids';
        }
        foreach ($schemas as $name=>$columns) {
            $this->csv[$name] = new Csv("$dir/$name.csv",explode(' ',$columns));
        }
    }

    private function countRow(string $file, array $keys): void
    {
        $key = implode('|',$keys);
        $this->frequency[$file][$key] = ($this->frequency[$file][$key] ?? 0) + 1;
    }

    private function diagnose(string $id, string $set, string $basis, ContentFeatures $f, array $hits): void
    {
        $this->csv['diagnostics']->row([$id,$set,$basis,$f->languages['subject'] ?? 'NA',
            $f->languages['body'] ?? 'NA',$f->mime->auth,...array_values($f->mime->authHints),
            ...ContentRules::score($hits),$f->mime->errors ? 'partial' : 'ok']);
        foreach ($f->mime->errors as $code=>$_) {
            $this->csv['analysis-errors']->row([$id,$set,$basis,$code]);
        }
        foreach ($f->brands as $where=>$brands) {
            foreach ($brands as $brand=>$_) {
                $this->csv['brand-locations']->row([$id,$where,$brand]);
            }
        }
        $groups = [];
        foreach ($hits as $rule=>[$group,,$weight]) {
            $name = match ($group) {'links'=>'link','attachments'=>'attachment',default=>$group};
            $this->countRow("$name-summary",[$set,$basis,$rule]);
            if (isset($this->csv['private-evidence'])) {
                $this->csv['private-evidence']->row([$id,$group,$rule,$weight]);
            }
            $groups[$group] = true;
        }
        foreach ($groups as $a=>$_) {
            foreach ($groups as $b=>$_) {
                if ($a < $b) {
                    $this->countRow('feature-overlap',[$set,$basis,$a,$b]);
                }
            }
        }
        if ($hits) {
            ksort($hits);
            $f->shapes['rules'] = implode(' ',array_keys($hits));
        }
        foreach ($f->shapes as $kind=>$shape) {
            $key = hash('sha256',$shape);
            $c = &$this->clusters[$kind][$key];
            $c ??= ['id'=>'K' . ++$this->clusterId,'spam'=>0,'legitimate'=>0,'senders'=>[],
                'rules'=>$kind === 'rules' ? $shape : ''];
            ++$c[$set];
            if ($f->sender !== '') {
                $c['senders'][$f->sender] = true;
            }
            unset($c);
        }
    }

    private function record(string $alias, string $variant, string $id, string $set, string $basis,
        string $old, string $action, string $reason, string $category, bool $error,
        array $active, int $points, array $previous): void
    {
        $key = [$alias,$variant];
        $s = &$this->stats[$alias][$variant];
        $s ??= array_fill_keys(['spam','inbox','review','fp','new','manual','new_fp','blacklist','brand','de','other',
            'hit','hits','errors','threshold','applicable'],0);
        ++$s[$action];
        $s['errors'] += (int)$error;
        $s['hit'] += (int)(bool)$active;
        $s['hits'] += count($active);
        if ($set === 'spam' && $old === 'spam') {
            ++$s[$category];
        }
        if ($action === 'review') {
            $this->csv['review-reasons']->row([...$key,$id,$set,$basis,$reason]);
        }
        if ($action === 'spam' && $set === 'legitimate') {
            ++$s['fp'];
            $s['new_fp'] += (int)($old !== 'spam');
            $this->csv['false-positives']->row([...$key,$id,$basis,$reason]);
        } elseif ($action === 'spam' && $old !== 'spam') {
            ++$s['new'];
            $s['manual'] += (int)($basis === 'manual');
        }
        if (str_contains($variant,'-scored-') && !$error && $points >= $this->variants[$variant]) {
            ++$s['threshold'];
            $s['applicable'] += (int)($old !== 'spam' && $action === 'spam');
        }
        foreach ($active as $rule=>$_) {
            $this->countRow('rule-summary',[...$key,$set,$basis,$rule]);
        }
        foreach (array_unique(array_column($active,0)) as $group) {
            $this->countRow('group-summary',[...$key,$set,$basis,$group]);
        }
        $this->countRow('score-distribution',[...$key,$set,$basis,$error ? 'NA' : $points]);
        foreach ($previous as $before=>[$from,$why]) {
            $pair = implode('|',[$alias,$set,$before,$variant]);
            $flags = BrandComparison::flags($set,$from,$action,$why,$reason);
            $flags[] = (int)($from === $action && $why === $reason);
            $this->csv['decision-transitions']->row([$alias,$id,$set,$basis,$before,$variant,$from,$action,$why,$reason,...$flags]);
            foreach ($flags as $i=>$value) {
                $this->pairs[$pair][$i] = ($this->pairs[$pair][$i] ?? 0) + $value;
            }
            $cell = &$this->matrix[$pair][$from][$action];
            $cell = ($cell ?? 0) + 1;
            unset($cell);
        }
    }

    private function finish(string $dir): void
    {
        $sizes = $this->manifest['datasets'];
        $total = array_sum($sizes);
        $pct = fn($n,$d)=>$d ? number_format(100 * $n / $d,4,'.','') : 'NA';
        $md = "# Experimentelle Inhaltsanalyse\n\nNur Entwicklung. Keine kalibrierte Wahrscheinlichkeit.\n\n"
            . "| Postfach | Variante | Erkannt | Zusätzlich | Fehlalarme | Review | Erkennung % | Fehlalarm % |\n"
            . "|---|---|---:|---:|---:|---:|---:|---:|\n";
        foreach ($this->stats as $alias=>$variants) {
            $previous = [];
            foreach ($variants as $variant=>$s) {
                $key = [$alias,$variant];
                demand($s['spam'] + $s['inbox'] + $s['review'] === $total, 'incomplete-variant');
                $detected = $s['spam'] - $s['fp'];
                $rates = [$pct($detected,$sizes['spam']),$pct($s['fp'],$sizes['legitimate'])];
                $this->csv['content-summary']->row([...$key,$total,$s['spam'],$s['inbox'],$s['review'],
                    $sizes['spam'],$sizes['legitimate'],$detected,$s['fp'],...$rates,$pct($s['review'],$total),
                    $s['hit'],$s['hits'],$s['errors']]);
                $this->csv['incremental-detection']->row([...$key,$s['blacklist'],$s['brand'],$s['de'],$s['other'],
                    $s['new'],$s['manual'],$s['new_fp']]);
                if (str_contains($variant,'-scored-')) {
                    $this->csv['threshold-comparison']->row([...$key,$this->variants[$variant],$s['threshold'],
                        $s['applicable'],$s['new'],$s['new_fp']]);
                }
                $md .= '| ' . implode(' | ', [...$key,$detected,$s['new'],$s['fp'],$s['review'],...$rates]) . " |\n";
                foreach ($previous as $before) {
                    foreach ($sizes as $set=>$n) {
                        $dims = [$alias,$set,$before,$variant];
                        $pair = implode('|',$dims);
                        $sum = 0;
                        foreach (['inbox','spam','review'] as $from) {
                            foreach (['inbox','spam','review'] as $to) {
                                $count = $this->matrix[$pair][$from][$to] ?? 0;
                                $this->csv['transition-matrix']->row([...$dims,$from,$to,$count]);
                                $sum += $count;
                            }
                        }
                        demand($sum === $n, 'incomplete-pair');
                        $this->csv['pair-summary']->row([...$dims,$sum,...($this->pairs[$pair] ?? array_fill(0,8,0))]);
                    }
                }
                $previous[] = $variant;
            }
        }
        foreach ($this->frequency as $name=>$rows) {
            ksort($rows);
            foreach ($rows as $key=>$count) {
                $this->csv[$name]->row([...explode('|',$key),$count]);
            }
        }
        foreach ($this->clusters as $kind=>$clusters) {
            foreach ($clusters as $c) {
                $n = $c['spam'] + $c['legitimate'];
                $row = [$c['id'],$n,count($c['senders']),$c['spam'],$c['legitimate']];
                $this->csv['campaign-summary']->row([$kind,...$row]);
                if ($kind === 'rules' && $n >= 2 && isset($this->csv['private-candidates'])) {
                    $this->csv['private-candidates']->row([...$row,$c['rules']]);
                }
            }
        }
        foreach ($this->csv as $csv) {
            $csv->close();
        }
        foreach (['comparison.md'=>$md,'run-manifest.json'=>json_encode($this->manifest,JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n"] as $file=>$data) {
            $f = fopen("$dir/$file",'xb');
            demand(fwrite($f,$data) === strlen($data) && fflush($f) && fclose($f), 'incomplete-write');
        }
        demand(fclose(fopen("$dir/COMPLETE",'xb')), 'completion-marker');
    }
}
