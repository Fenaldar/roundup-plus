<?php
declare(strict_types=1);

namespace Roundup\Benchmark;

use Roundup\Profiles\{AdditionalChecks, Evidence, Loader, MailboxAddress, MailboxPolicy, Normalize,
    SenderParser, SpamScorer, Stage};

require_once __DIR__ . '/BlacklistAnalysis.php';
require_once __DIR__ . '/ContentMime.php';
require_once __DIR__ . '/ContentFeatures.php';
require_once __DIR__ . '/ContentRules.php';
require_once __DIR__ . '/ContentReports.php';

final readonly class OfflineScore implements SpamScorer
{
    public function __construct(private int $points) {}
    public function score(MailboxAddress $from, Evidence $evidence): int
    {
        return $this->points;
    }
}

final class ContentRun
{
    use ContentReports;

    private array $variants = ['baseline'=>0], $manifest = [], $policies = [];
    private ContentRules $rules;
    private BlacklistScope $scope;
    private \Closure $decide;

    public static function run(array $args, bool $compare): void
    {
        foreach (['idn_to_ascii','idn_to_utf8','iconv_mime_decode','mb_scrub','filter_var','hash_init'] as $function) {
            demand(function_exists($function), 'missing-content-dependency');
        }
        demand(array_shift($args) === '--development', 'explicit-development-required');
        $options = [];
        while (isset($args[0]) && str_starts_with($args[0], '--')) {
            $key = array_shift($args);
            demand(!isset($options[$key]) && in_array($key, ['--labels','--strategy','--brand-dir','--blacklist',
                '--rules','--thresholds','--variants','--models','--private'], true), 'invalid-option');
            $options[$key] = $key === '--private' ? true : array_shift($args);
            demand(!empty($options[$key]), 'missing-option');
        }
        demand(count($args) >= 4 && count($args) <= 6, 'invalid-arguments');
        demand(!$compare ? !isset($options['--variants']) : isset($options['--variants']), 'explicit-variants');
        demand(!isset($args[5]) || !isset($options['--blacklist']), 'single-blacklist-required');
        [$config,$aliases,$spam,$output] = $args;
        $sets = ['spam'=>$spam];
        if (($args[4] ?? '-') !== '-') {
            demand($args[4] !== $spam, 'distinct-datasets-required');
            $sets['legitimate'] = $args[4];
        }
        [$loaded,$extra] = Loader::comparison(privatePath($config,true), $args[5] ?? null);
        if (isset($options['--blacklist'])) {
            $extra = BlacklistAnalysis::readList($options['--blacklist']);
            foreach ($extra as $rule) {
                [$kind,$value] = array_pad(explode(':',$rule,2),2,'');
                if ($kind === 'address') {
                    $a = Normalize::address($value);
                    demand("$a->local@$a->domain" === $value, 'noncanonical-list');
                } else {
                    demand(in_array($kind,['exact','tree'],true) && Normalize::domain($value) === $value, 'invalid-list');
                }
            }
        }
        $run = new self();
        [$run->policies,$run->decide,$run->manifest,$run->scope] =
            BlacklistAnalysis::control($loaded, explode(',',strtolower($aliases)), $options);
        foreach ($run->policies as $alias=>$policy) {
            $lists = $policy->lists;
            $central = array_unique(array_merge($lists['central-blacklist'] ?? [], $extra));
            sort($central,SORT_STRING);
            $lists['central-blacklist'] = $central;
            $run->policies[$alias] = new MailboxPolicy($policy->profile,$lists);
            $run->manifest['blacklist_sha256'][$alias] = hash('sha256',json_encode([$central,$lists['local-blacklist'] ?? []],JSON_THROW_ON_ERROR));
            $run->manifest['parser'][$alias] = ['strict'=>true,'quotedmime'=>$policy->profile->quotedMime,
                'invisiblebrands'=>$policy->profile->invisibleBrands];
        }
        $run->rules = new ContentRules($options['--rules'] ?? null);
        $run->configure($options);
        $run->write($output,$sets,new Labels($options['--labels'] ?? null),isset($options['--private']));
    }

    private function configure(array $options): void
    {
        $thresholds = $options['--thresholds'] ?? '3,5,8,10';
        demand(preg_match('/^[1-9]\d?(,[1-9]\d?){0,7}$/D',$thresholds) === 1, 'thresholds');
        $levels = array_values(array_unique(array_map('intval',explode(',',$thresholds))));
        $models = explode(',',$options['--models'] ?? 'A,B');
        demand(!array_diff($models,['A','B']) && count($models) === count(array_unique($models)), 'models');
        $variants = explode(',',$options['--variants'] ?? 'observe');
        demand(!array_diff($variants,[...ContentRules::GROUPS,'combined','scored','observe','review','baseline'])
            && count($variants) === count(array_unique($variants)), 'variants');
        foreach ($variants as $v) {
            if ($v === 'baseline' || $v === 'observe') {
                $this->variants[$v] = 0;
                continue;
            }
            foreach ($models as $model) {
                if ($v === 'scored') {
                    foreach ($levels as $level) {
                        $this->variants["$model-scored-$level"] = $level;
                    }
                } else {
                    $this->variants["$model-$v"] = 3;
                }
            }
        }
        $this->manifest += ['content_rules_sha256'=>$this->rules->digest(),'thresholds'=>$levels,
            'variants'=>array_keys($this->variants),'normalization'=>'NFKC-lower-lookalikes-space-v1',
            'pcre'=>PCRE_VERSION,'iconv'=>ICONV_VERSION,'models'=>$models];
    }

    private function write(string $dir, array $sets, Labels $labels, bool $private): void
    {
        Report::newDirectory($dir);
        $this->open($dir,$private);
        $truth = [];
        $dupes = 0;
        $counts = ['spam'=>['manual'=>0,'dataset'=>0],'legitimate'=>['manual'=>0,'dataset'=>0]];
        foreach ($sets as $origin=>$path) {
            $n = 0;
            foreach (Samples::read($path,true,true,true) as [$header,$hash,$raw]) {
                ++$n;
                $assignment = $labels->assign($hash,$origin,'',null);
                if (!$assignment) {
                    ++$dupes;
                    continue;
                }
                [$set,$id] = $assignment;
                $basis = $labels->basis($hash);
                $truth[$hash] = [$set,$basis];
                ++$counts[$set][$basis];
                $f = new ContentFeatures(new ContentMime($header,$raw),$header,$this->scope);
                $hits = $this->rules->hits($f);
                $this->diagnose($id,$set,$basis,$f,$hits);
                foreach ($this->policies as $alias=>$policy) {
                    $base = ($this->decide)($alias,$policy,$header);
                    $this->sample($alias,$policy,$header,$base,$id,$set,$basis,$hits,(bool)$f->mime->errors);
                }
                unset($f,$raw);
            }
            demand($n > 0, 'empty-dataset');
        }
        $labels->validate();
        ksort($truth);
        $this->manifest += ['unique_messages'=>count($truth),'duplicates'=>$dupes,
            'datasets'=>array_map('array_sum',$counts),'classification_counts'=>$counts,
            'classifications_sha256'=>hash('sha256',json_encode($truth,JSON_THROW_ON_ERROR)),'private'=>$private];
        $this->finish($dir);
    }

    private function sample(string $alias, MailboxPolicy $policy, string $header, array $base, string $id,
        string $set, string $basis, array $hits, bool $error): void
    {
        [$old,$why] = $base;
        $previous = [];
        $from = $old === 'inbox' ? (new SenderParser())->parse($header)->mailbox() : null;
        foreach ($this->variants as $variant=>$level) {
            [$model,$area] = array_pad(explode('-',$variant),2,'');
            $active = match ($area) {
                'combined','scored'=>$hits,
                ''=>$variant === 'observe' ? $hits : [],
                default=>array_filter($hits,fn($h)=>$h[0] === $area),
            };
            [$points,$families] = ContentRules::score($active);
            [$action,$reason] = $base;
            // Only inbox can reach a new action. Retain sender review, prior spam and brand decisions.
            $protected = $model === 'B' && str_ends_with($why,'whitelist');
            if ($from && !$protected && $level) {
                if ($error && $area === 'review') {
                    [$action,$reason] = ['review','content-unavailable'];
                } elseif (!$error && $families >= 2) {
                    $check = new AdditionalChecks(scorer:new OfflineScore($points),threshold:$level);
                    if ($check->evaluate($from,new Evidence())?->action->value === 'spam') {
                        [$action,$reason] = ['spam',"content-$area"];
                    }
                }
            }
            $category = match (true) {
                str_contains($why,'blacklist')=>'blacklist',
                str_starts_with($why,'brands')=>'brand',
                $why === 'default' && in_array(Stage::Suffix,$policy->profile->enabled,true)
                    && $policy->profile->suffixes === ['de']=>'de',
                default=>'other',
            };
            $this->record($alias,$variant,$id,$set,$basis,$old,$action,$reason,$category,$error,$active,$points,$previous);
            $previous[$variant] = [$action,$reason];
        }
    }
}
