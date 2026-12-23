<?php
declare(strict_types=1);

namespace Roundup\Tests;

use Roundup\Benchmark\{BrandCatalog, BrandStage};
use Roundup\Profiles\{InvalidSender, SenderParser};

require_once __DIR__ . '/../../sources/benchmark/BrandStage.php';

// Historical synthetic stage-only controls. The real benchmark uses loaded policies.
final class BrandPrototype
{
    public const GROUPS = ['nine', 'all', 'context', 'observe'];
    private BrandCatalog $catalog;

    public function __construct()
    {
        $this->catalog = new BrandCatalog();
    }

    public function evaluate(string $headers, string $group): array
    {
        try {
            $sender = (new SenderParser())->parse($headers);
        } catch (InvalidSender $error) {
            return ['action'=>'review', 'reason'=>$error->getMessage(), 'hits'=>[]];
        }
        $rules = $this->catalog->rules(true);
        if ($group === 'nine') {
            $rules = array_intersect_key($rules, array_flip(BrandCatalog::BASE));
        }
        $stage = new BrandStage($this->catalog, in_array($group, ['nine','all'], true) ? 'word' : $group, $rules);
        $match = $stage->impersonates($sender->display, $sender->domain, []);
        return ['action'=>match ($match) {true=>'spam', null=>'review', false=>'next'},
            'reason'=>$match === false ? 'continue' : 'brands',
            'hits'=>array_map(fn($hit) => $hit[1], $stage->hits)];
    }
}
