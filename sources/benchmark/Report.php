<?php
declare(strict_types=1);

namespace Roundup\Benchmark;

use Roundup\Profiles\{Action, BrandTrace, Configuration, DisplayBrandDetector, Engine,
    InvalidSender, MailboxPolicy, Profile, SenderParser, Stage};

require_once __DIR__ . '/Samples.php';
require_once __DIR__ . '/Labels.php';
require_once __DIR__ . '/ReviewDiagnostics.php';
require_once __DIR__ . '/../profiles/Configuration.php';

final class Csv
{
    private $file;
    private int $bytes = 0;

    public function __construct(string $path, array $columns)
    {
        $this->file = fopen($path, 'xb');
        $this->row($columns);
    }

    private static function safe(string $value): string
    {
        $value = mb_scrub($value, 'UTF-8');
        $value = preg_replace('/[\p{C}\p{Zl}\p{Zp}]/u', ' ', $value);
        // CSV quoting alone does not disable spreadsheet formulas.
        if (preg_match('/^[\p{Z}\p{M}]*[=+@＝＋＠－-]/u', $value)) {
            $value = "'" . $value;
        }
        return $value;
    }

    public function row(array $values): void
    {
        $cells = array_map(fn($v) => self::safe((string)$v), $values);
        // Encode into memory first so a short write cannot produce a complete run.
        $line = '"' . implode('","', str_replace('"', '""', $cells)) . "\"\r\n";
        $length = strlen($line);
        demand(($this->bytes += $length) <= 268435456 && fwrite($this->file, $line) === $length,
            'report-size-or-write');
    }

    public function close(): void
    {
        demand(fflush($this->file) && fclose($this->file), 'report-close');
    }
}

final class Report
{
    private array $lastDecisions = [];
    private array $variants = [];
    private array $stats = [];
    private ?Csv $details = null;
    private ?ReviewDiagnostics $diagnostics = null;
    private SenderParser $parser;

    public function __construct(private Configuration $config, private array $aliases, private ?array $extra,
        ?bool $mime = null, ?bool $invisible = null)
    {
        demand(count($aliases) >= 1 && count($aliases) <= 16, 'alias-count');
        foreach ($aliases as $alias) {
            $key = strtolower($alias);
            demand(!isset($this->variants[$key]), 'duplicate-alias');
            $base = $config->mailbox($key);
            $profile = $base->profile;
            foreach (['configured', 'off', 'on'] as $mode) {
                $brands = $profile->brands;
                if ($mode !== 'configured') {
                    foreach ($brands as $id => $brand) {
                        $brands[$id]['confusables'] = $mode === 'on';
                    }
                }
                $variant = new Profile($profile->default, $profile->enabled, $profile->suffixes, $brands,
                    $mime ?? $profile->quotedMime, $invisible ?? $profile->invisibleBrands);
                $this->variants[$key][$mode][0] = new MailboxPolicy($variant, $base->lists);
                if ($extra !== null) {
                    $lists = $base->lists;
                    $lists['central-blacklist'] = array_values(array_unique(array_merge(
                        $lists['central-blacklist'] ?? [], $extra)));
                    $this->variants[$key][$mode][1] = new MailboxPolicy($variant, $lists);
                }
            }
        }
    }

    public static function newDirectory(string $output): void
    {
        demand(str_starts_with($output, '/') && basename($output) !== ''
            && !in_array(basename($output), ['.', '..'], true), 'output-path');
        $parent = privatePath(dirname($output), true);
        demand("$parent/" . basename($output) === $output && mkdir($output, 0700), 'new-directory-required');
    }

    public function write(string $output, array $datasets, bool $compare = false, ?Labels $labels = null, bool $targeted = false): void
    {
        self::newDirectory($output);
        $audit = $labels ? new Csv("$output/assignments.csv", [
            'original_dataset','source','sha256','dataset','sample_id','basis','status',
        ]) : null;
        $runs = $compare ? ["$output/baseline"=>clone $this, "$output/optimized"=>clone $this] : [$output=>$this];
        $changes = null;
        if ($targeted) {
            demand($compare, 'comparison-required');
            $changes = new Csv("$output/changes.csv", ['dataset','sample_id','mailbox','profile','unicode_mode',
                'extra_blacklist','variant','old_action','old_reason','action','reason','new_spam','new_inbox']);
            $runs = [];
            foreach (['strict'=>[false,false], 'mime'=>[true,false], 'fold'=>[false,false],
                'invisible'=>[false,true], 'combined'=>[true,true]] as $variant => [$mime,$invisible]) {
                $runs["$output/$variant"] = new self($this->config, $this->aliases, $this->extra, $mime, $invisible);
            }
        }
        foreach ($runs as $dir => $run) {
            // Reproduce the 2.4.3 fold guard only for isolated offline comparisons.
            $legacy = $targeted && in_array(basename($dir), ['strict','mime','invisible'], true);
            $run->parser = new SenderParser($dir === "$output/baseline", $legacy);
            if ($compare) {
                demand(mkdir($dir, 0700), 'new-directory-required');
                $run->diagnostics = new ReviewDiagnostics($dir, $run->parser);
            } else {
                $run->details = new Csv("$dir/samples.csv", ['dataset','sample_id','source','mailbox','profile',
                    'unicode_mode','extra_blacklist','sender','display_name','subject','action','reason',
                    'detected_brand','unicode_signal','manual_review']);
            }
        }
        foreach ($datasets as $dataset => $path) {
            $number = 0;
            foreach (Samples::read($path, $compare || $labels !== null, $labels !== null) as $name => [$raw,$hash]) {
                $id = sprintf('%s-%05d', $dataset, ++$number);
                $effective = $dataset;
                if ($labels) {
                    $assignment = $labels->assign($hash, $dataset, $name, $audit);
                    if ($assignment === null) {
                        continue;
                    }
                    [$effective,$id] = $assignment;
                }
                foreach ($runs as $dir => $run) {
                    $run->sample($effective, $id, $name, $raw);
                    if ($changes && $dir !== "$output/strict") {
                        $run->compare($runs["$output/strict"], $changes, basename($dir), $effective, $id);
                    }
                }
            }
            demand($number > 0, 'empty-dataset');
        }
        $labels?->validate();
        $audit?->close();
        $changes?->close();
        foreach ($runs as $dir => $run) {
            $run->details?->close();
            $run->diagnostics?->close();
            $run->summary("$dir/summary.csv");
        }
        $marker = fopen("$output/COMPLETE", 'xb');
        fclose($marker);
    }

    private function compare(self $strict, Csv $csv, string $variant, string $dataset, string $id): void
    {
        foreach ($this->lastDecisions as $index => [$alias,$mode,$extra,$action,$reason]) {
            [,,,$old,$before] = $strict->lastDecisions[$index];
            if ($old !== $action || $before !== $reason) {
                $csv->row([$dataset,$id,$alias,$this->config->profileIds[$alias],$mode,$extra,$variant,
                    $old,$before,$action,$reason,(int)($old !== 'spam' && $action === 'spam'),
                    (int)($old !== 'inbox' && $action === 'inbox')]);
            }
        }
    }

    private static function subject(string $raw): string
    {
        // Report only. Never pass decoded fields back into the engine.
        if (!str_ends_with($raw, "\r\n\r\n") || preg_match('/(?<!\r)\n|\r(?!\n)/', $raw)) {
            return '';
        }
        $flat = preg_replace('/\r\n[ \t]+/', ' ', $raw);
        if (!preg_match('/^Subject:([^\r\n]*)/mi', $flat, $match)) {
            return '';
        }
        $text = trim($match[1]);
        if (strlen($text) > 8192) {
            return '[subject too long]';
        }
        if (!str_contains($text, '=?')) {
            return $text;
        }
        $decoded = @iconv_mime_decode($text, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
        return $decoded === false ? $text : $decoded;
    }

    private function sample(string $dataset, string $id, string $name, string $raw): void
    {
        $this->lastDecisions = [];
        if ($this->details !== null) {
            $address = $display = '';
            try {
                $sender = $this->parser->parse($raw);
                $address = $sender->local . '@' . $sender->domain;
                $display = $sender->display;
            } catch (InvalidSender) {
                // The production engine returns the diagnostic. Never guess a mailbox.
            }
            $subject = self::subject($raw);
        }
        foreach ($this->variants as $alias => $modes) {
            foreach ($modes as $mode => $policies) {
                foreach ($policies as $extra => $policy) {
                    $trace = new BrandTrace();
                    $engine = new Engine(parser:$this->parser, brands: new DisplayBrandDetector($trace));
                    $decision = $engine->evaluate($policy, $raw);
                    $action = $decision->action->value;
                    $this->lastDecisions[] = [$alias,$mode,$extra,$action,$decision->reason];
                    if ($this->diagnostics !== null) {
                        if ($decision->action === Action::Review) {
                            $this->diagnostics->record([$dataset,$id,$name,$alias,$this->config->profileIds[$alias],
                                $mode,$extra], $decision->reason, $raw);
                        }
                    } else {
                        $signal = match (true) {
                            $decision->reason === 'invalid-unicode' => 'invalid-unicode',
                            $decision->reason === 'unavailable-brands' => 'uncertain',
                            !$trace->checked => 'not-evaluated',
                            $trace->unicode => 'confusable',
                            !array_filter($policy->profile->brands, fn($b) => $b['confusables'] ?? false) => 'off',
                            default => 'none',
                        };
                        $suggest = '';
                        if ($dataset === 'spam' && $decision->action === Action::Inbox) {
                            $suggest = 'Review exact sender before blocking: address:' . $address;
                        }
                        $this->details->row([$dataset,$id,$name,$alias,$this->config->profileIds[$alias],
                            $mode,$extra,$address,$display,$subject,$action,$decision->reason,
                            implode(' | ', $trace->labels),$signal,$suggest]);
                    }
                    $this->stats[$dataset][$alias][$mode][$extra] ??= ['spam'=>0,'inbox'=>0,'review'=>0];
                    ++$this->stats[$dataset][$alias][$mode][$extra][$action];
                }
            }
        }
    }

    private function summary(string $path): void
    {
        $csv = new Csv($path, ['dataset','mailbox','profile','unicode_mode','extra_blacklist',
            'brands_enabled','central_blacklist_enabled','total','spam','inbox','review',
            'detection_pct','false_positive_pct','unicode_delta_pp','blacklist_delta_pp','review_pct']);
        foreach ($this->stats as $dataset => $mailboxes) {
            foreach ($mailboxes as $alias => $modes) {
                $enabled = $this->config->mailbox($alias)->profile->enabled;
                foreach ($modes as $mode => $policies) {
                    foreach ($policies as $extra => $counts) {
                        $total = array_sum($counts);
                        $pct = fn(int $n) => number_format(100 * $n / $total, 4, '.', '');
                        $rate = $pct($counts['spam']);
                        $unicode = $mode === 'on' ? $pct($counts['spam'] - $modes['off'][$extra]['spam']) : '';
                        $blacklist = $extra ? $pct($counts['spam'] - $policies[0]['spam']) : '';
                        $csv->row([$dataset,$alias,$this->config->profileIds[$alias],$mode,$extra,
                            (int)in_array(Stage::Brands, $enabled, true),
                            (int)in_array(Stage::CentralBlock, $enabled, true),
                            $total,$counts['spam'],$counts['inbox'],$counts['review'],
                            $dataset === 'spam' ? $rate : '',$dataset === 'legitimate' ? $rate : '',
                            $unicode,$blacklist,$pct($counts['review'])]);
                    }
                }
            }
        }
        $csv->close();
    }
}
