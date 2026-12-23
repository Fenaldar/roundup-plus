<?php
declare(strict_types=1);

namespace Roundup\Benchmark;

use Roundup\Profiles\{Configuration, Engine, InvalidSender, Loader, MailboxPolicy, Normalize,
    NormalizedListMatcher, SenderParser, Stage};

require_once __DIR__ . '/BrandComparison.php';
require_once __DIR__ . '/BlacklistScope.php';
require_once __DIR__ . '/BlacklistRanking.php';
require_once __DIR__ . '/BlacklistComparison.php';

final class BlacklistAnalysis
{
    use BlacklistRanking, BlacklistComparison;

    private const SHARED = 'gmail.com googlemail.com gmx.de gmx.net gmx.com gmx.at gmx.ch web.de outlook.com outlook.de '
        . 'hotmail.com hotmail.de live.com live.de yahoo.com yahoo.de yahoo.co.uk icloud.com proton.me mail.com '
        . 'amazonses.com amazonaws.com salesforce.com exacttarget.com marketingcloudapps.com exacttarget.net '
        . 'sparkpostmail.com sparkpost.com elaine.de elaine-asp.de artegic.com artegic.de shopify.com myshopify.com '
        . 'mailchimp.com mailchi.mp mcdlv.net list-manage.com sendgrid.net sendgrid.com mailgun.org brevo.com '
        . 'cloudfront.net azure.com azurewebsites.net onmicrosoft.com googleusercontent.com google.com github.io '
        . 'wordpress.com strato.de ionos.de hetzner.com bund.de bundesregierung.de service.bund.de europa.eu '
        . 'sparkasse.de dkb.de ing.de deutsche-bank.de commerzbank.de paypal.com volkswagenbank.de';
    private BlacklistScope $scope;
    private BrandCatalog $catalog;
    private array $policies = [], $rules = [], $guards = [], $blocks = [], $csv = [], $ids = [];
    private array $messages = [], $groups = [], $baseline = [], $archives = [], $manifest = [];

    public static function run(array $args): void
    {
        demand(array_shift($args) === '--development', 'explicit-development-required');
        $options = [];
        while (isset($args[0]) && str_starts_with($args[0], '--')) {
            $key = array_shift($args);
            demand(!isset($options[$key]) && in_array($key, ['--labels','--protected','--variants',
                '--strategy','--brand-dir','--thresholds','--private','--selected'], true), 'invalid-option');
            $options[$key] = $key === '--private' ? true : array_shift($args);
            demand(!empty($options[$key]), 'missing-option');
        }
        demand(count($args) >= 4 && count($args) <= 6, 'invalid-arguments');
        [$config,$aliases,$spam,$out] = $args;
        $sets = ['spam'=>$spam];
        if (($args[4] ?? '-') !== '-') {
            demand($args[4] !== $spam, 'distinct-datasets-required');
            $sets['legitimate'] = $args[4];
        }
        [$loaded,$extra] = Loader::comparison(privatePath($config, true), $args[5] ?? null);
        $run = new self();
        $run->execute($loaded, explode(',', strtolower($aliases)), isset($args[5]) ? $extra : null,
            $sets, $out, $options);
    }

    private function id(string $key): string
    {
        return $this->ids[$key] ??= 'R' . (count($this->ids) + 1);
    }

    private static function save(string $path, string $data): void
    {
        $file = fopen($path, 'xb');
        demand(fwrite($file, $data) === strlen($data) && fflush($file) && fclose($file), 'incomplete-write');
    }

    public static function readList(string $path): array
    {
        privatePath($path, false);
        demand(str_ends_with($path, '.list') && filesize($path) <= 1048576, 'private-list');
        $raw = file_get_contents($path, false, null, 0, 1048577);
        demand(strlen($raw) === filesize($path), 'private-list-read');
        $list = json_decode($raw, false, 3, JSON_THROW_ON_ERROR);
        demand(is_array($list) && count($list) <= 10000, 'private-list-format');
        foreach ($list as $item) {
            demand(is_string($item) && strlen($item) <= 1024, 'private-list-item');
        }
        return $list;
    }

    private function setup(Configuration $config, array $aliases, ?array $extra, array $options): void
    {
        $strategy = $options['--strategy'] ?? 'nine';
        [$edits,$names] = isset($options['--brand-dir']) ? BrandCatalog::changes($options['--brand-dir']) : [[],[]];
        demand(in_array($strategy, ['nine','all','word','context','observe'], true)
            || ($strategy === 'domains' && $edits) || ($strategy === 'aliases' && $names), 'strategy');
        $this->catalog = new BrandCatalog();
        $this->scope = new BlacklistScope();
        $this->manifest = ['purpose'=>'development','git_commit'=>BrandComparison::revision(),
            'php'=>PHP_VERSION,'icu'=>INTL_ICU_VERSION,'psl_sha256'=>BlacklistScope::SHA,
            'catalog_sha256'=>$this->catalog->fingerprint,'strategy'=>$strategy];
        foreach (explode(' ', self::SHARED) as $host) {
            $this->guards["tree:$host"]['shared'] = true;
        }
        foreach (isset($options['--protected']) ? self::readList($options['--protected']) : [] as $host) {
            $this->guards['tree:' . Normalize::domain($host)]['protected'] = true;
        }
        foreach ($extra ?? [] as $rule) {
            $this->blocks[$rule]['existing-extra'] = true;
        }
        demand(count($aliases) <= 16, 'alias-count');
        foreach ($config->profileIds as $alias => $profile) {
            $policy = $config->mailbox((string)$alias);
            foreach ($policy->lists as $type => $entries) {
                foreach ($entries as $entry) {
                    if (str_ends_with($type, 'whitelist')) {
                        $this->guards[$entry]["$alias/$type"] = true;
                    } else {
                        $this->blocks[$entry]["$alias/$type"] = true;
                    }
                }
            }
            $this->guardBrands($policy->profile->brands);
        }
        $this->guardBrands($this->catalog->rules(false));
        foreach ($aliases as $alias) {
            demand(!isset($this->policies[$alias]), 'duplicate-alias');
            $policy = $this->policies[$alias] = $config->mailbox($alias);
            $rules = $strategy === 'nine' ? [] : $this->catalog->expand($policy->profile);
            $this->rules[$alias] = match ($strategy) {
                'domains'=>BrandCatalog::apply($rules, $edits),
                'aliases'=>BrandCatalog::aliases($rules, $names),
                default=>$rules,
            };
            $this->guardBrands($this->rules[$alias]);
            $this->manifest['profiles'][$alias] = [$config->profileIds[$alias],
                hash('sha256', serialize([$policy,$this->rules[$alias]]))];
        }
        $this->manifest['guards_sha256'] = hash('sha256', serialize($this->guards));
    }

    // Reuse the same parser, strategy gates and policies for a fixed content control.
    public static function control(Configuration $config, array $aliases, array $options): array
    {
        $run = new self();
        $run->setup($config, $aliases, null, $options);
        return [$run->policies,$run->decide(...),$run->manifest,$run->scope];
    }

    private function guardBrands(array $rules): void
    {
        foreach ($rules as $brand) {
            foreach ($brand['hosts'] as $entry) {
                $this->guards[$entry]['brand'] = true;
            }
        }
    }

    private function decide(string $alias, MailboxPolicy $policy, string $raw): array
    {
        $strategy = $this->manifest['strategy'];
        $decision = $strategy === 'nine' ? (new Engine())->evaluate($policy, $raw)
            : (new BrandStage($this->catalog, $strategy, $this->rules[$alias]))->decide($policy, $raw);
        return [$decision->action->value,$decision->reason];
    }

    private function execute(Configuration $config, array $aliases, ?array $extra, array $sets,
        string $out, array $options): void
    {
        $this->setup($config, $aliases, $extra, $options);
        $variants = explode(',', $options['--variants'] ?? 'baseline');
        $allowed = ['baseline','address-only','exact-only','tree-only','conservative','extended'];
        if ($extra !== null) {
            $allowed[] = 'existing-extra';
        }
        if (isset($options['--selected'])) {
            $allowed[] = 'selected';
            demand(in_array('selected', $variants, true), 'explicit-selection-required');
        }
        demand(!array_diff($variants, $allowed) && count(array_unique($variants)) === count($variants), 'variant');
        $thresholds = $options['--thresholds'] ?? '2,3,5,10';
        demand(preg_match('/^[1-9]\d{0,3}(,[1-9]\d{0,3}){0,15}$/D', $thresholds) === 1, 'thresholds');
        $this->manifest['thresholds'] = array_values(array_unique(array_map('intval', explode(',', $thresholds))));
        $this->manifest['extra_sha256'] = $extra === null ? null : self::digest($extra);
        $labels = new Labels($options['--labels'] ?? null);
        Report::newDirectory($out);
        foreach ($this->schemas() as $name => $columns) {
            $this->csv[$name] = new Csv("$out/$name.csv", explode(' ', $columns));
        }
        $this->collect($sets, $labels);
        $choices = $this->rank();
        $choices['baseline'] = [];
        $choices['existing-extra'] = $extra ?? [];
        if (isset($options['--selected'])) {
            $selected = self::readList($options['--selected']);
            demand($selected && !array_diff($selected, $choices['candidate']), 'unsafe-or-unknown-selection');
            $choices['selected'] = array_unique($selected);
        }
        $lists = ['baseline'=>[]] + array_intersect_key($choices, array_flip($variants));
        foreach ($lists as $name => &$entries) {
            sort($entries, SORT_STRING);
            $this->manifest['variants'][$name] = self::digest($entries);
        }
        unset($entries);
        if (isset($options['--private'])) {
            foreach (['candidate'=>$choices['candidate']] + $lists as $name => $entries) {
                if (in_array($name, ['baseline','existing-extra'], true)) {
                    continue;
                }
                sort($entries, SORT_STRING);
                $data = json_encode($entries, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
                demand(strlen($data) <= 1048576 && count($entries) <= 10000, 'export-limit');
                self::save("$out/$name-blacklist.list", $data);
            }
            $map = new Csv("$out/private-review.csv", ['id','observed_scope','eligible']);
            $pool = array_flip($choices['candidate']);
            foreach ($this->groups as $entry => $_) {
                $map->row([$this->id($entry),$entry,(int)isset($pool[$entry])]);
            }
            $map->close();
        }
        $md = $this->compare($sets, $lists);
        foreach ($this->csv as $csv) {
            $csv->close();
        }
        self::save("$out/comparison.md", $md);
        self::save("$out/run-manifest.json", json_encode($this->manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
        demand(fclose(fopen("$out/COMPLETE", 'xb')), 'completion-marker');
    }

    private static function digest(array $entries): string
    {
        return hash('sha256', json_encode($entries, JSON_THROW_ON_ERROR));
    }

    private static function features(string $raw): array
    {
        $header = preg_replace('/\r?\n[ \t]+/', ' ', $raw);
        $time = 'NA';
        if (preg_match_all('/^Date:[ \t]*(.+?)\r?$/mi', $header, $m) === 1
            && preg_match('/^(?:[A-Za-z]{3}, )?(\d{1,2} [A-Za-z]{3} \d{4} \d\d:\d\d:\d\d [+-]\d{4})$/D', $m[1][0], $d)) {
            $date = \DateTimeImmutable::createFromFormat('!j M Y H:i:s O', $d[1]);
            if ($date && !$date::getLastErrors()) {
                $time = gmdate('Y-m-d', $date->getTimestamp());
            }
        }
        $subject = preg_match('/^Subject:[ \t]*(.*)$/mi', $header, $m) ? strtolower($m[1]) : '';
        $shape = preg_replace('/https?:\/\/\S+|[a-z0-9]{12,}|\d+|[^a-z\x80-\xff]+/', ' ', $subject);
        return [$time,hash('sha256', trim($shape))];
    }

    private function collect(array $sets, Labels $labels): void
    {
        $parser = new SenderParser();
        $truth = [];
        $counts = ['spam'=>['manual'=>0,'dataset'=>0],'legitimate'=>['manual'=>0,'dataset'=>0]];
        $duplicates = 0;
        foreach ($sets as $origin => $path) {
            $count = 0;
            $multi = is_dir($path);
            foreach (Samples::read($path, true, true) as $name => [$raw,$hash]) {
                ++$count;
                $source = $origin . '/' . ($multi && str_contains($name, '/') ? explode('/', $name)[0] : '');
                $archive = $this->id("input:$source");
                $this->archives[$hash][$archive] = true;
                $assignment = $labels->assign($hash, $origin, '', null);
                if (!$assignment) {
                    ++$duplicates;
                    continue;
                }
                [$set,$id] = $assignment;
                $basis = $labels->basis($hash);
                ++$counts[$set][$basis];
                $truth[$hash] = [$set,$basis];
                [$day,$shape] = self::features($raw);
                $campaign = $this->id("campaign:$shape");
                $address = $host = $root = $suffix = null;
                $private = false;
                try {
                    $sender = $parser->parse($raw);
                    $host = $sender->domain;
                    $address = "address:$sender->local@$host";
                    [$root,$suffix,$private] = $this->scope->split($host);
                    if ($set === 'legitimate') {
                        $this->guards[$address]['legitimate'] = true;
                    }
                    $this->groups[$address][$hash] = true;
                    if ($root !== null) {
                        $this->groups["exact:$host"][$hash] = true;
                        $node = $host;
                        do {
                            $this->groups["tree:$node"][$hash] = true;
                            if ($node === $root) {
                                break;
                            }
                            $node = substr($node, strpos($node, '.') + 1);
                        } while (true);
                    }
                } catch (InvalidSender) {
                    // A brand-only recovery cannot provide a list identity.
                }
                $this->messages[$hash] = compact('id','set','basis','address','host','root','suffix','private','day','campaign','archive');
                foreach ($this->policies as $alias => $policy) {
                    [$action,$reason] = $this->baseline[$alias][$hash] = $this->decide($alias, $policy, $raw);
                    $hits = [];
                    foreach (['central-blacklist','local-blacklist','central-whitelist','local-whitelist'] as $type) {
                        $hits[] = (int)($address && (new NormalizedListMatcher())->matches($sender->mailbox(), $policy->lists[$type] ?? []));
                    }
                    $this->csv['observations']->row([$alias,$id,$set,$basis,$address ? $this->id($address) : 'NA',
                        $host ? $this->id("exact:$host") : 'NA',$root ? $this->id("tree:$root") : 'NA',
                        $root && $root !== $host ? $this->id("sub:$host") : 'NA',
                        $suffix ? $this->id("suffix:$suffix") : 'NA',(int)$private,$day,$campaign,...$hits,$action,$reason]);
                }
            }
            demand($count > 0, 'empty-dataset');
        }
        $labels->validate();
        ksort($truth);
        $this->manifest += ['unique_messages'=>count($truth),'duplicates'=>$duplicates,
            'datasets'=>array_count_values(array_column($truth, 0)) + ['spam'=>0,'legitimate'=>0],
            'classification_counts'=>$counts,'classifications_sha256'=>self::digest($truth)];
        $campaigns = [];
        foreach ($this->messages as $hash => $m) {
            $campaigns[$m['campaign']][] = $m;
            foreach ($this->archives[$hash] as $source => $_) {
                $this->csv['distribution']->row([$m['id'],$source,$m['day']]);
            }
        }
        foreach ($campaigns as $key => $rows) {
            $this->csv['campaign-summary']->row([$key,count($rows),...array_map(
                fn($field)=>count(array_unique(array_diff(array_column($rows, $field), [null,'NA']))),
                ['address','host','root','day','archive'])]);
        }
    }
}
