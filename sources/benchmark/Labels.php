<?php
declare(strict_types=1);

namespace Roundup\Benchmark;

use Roundup\Profiles\ConfigError;

// A label is evaluation ground truth for one exact byte sequence. No policy
// or address is passed to this class, and there is no configuration writer.
final class Labels
{
    private array $manual = [];
    private array $seen = [];
    private array $numbers = [];

    public function __construct(?string $path)
    {
        if ($path === null) {
            return; // Brand comparison also deduplicates runs without overrides.
        }
        privatePath($path, false);
        if (!str_ends_with($path, '.labels') || filesize($path) > 1048576) {
            throw new ConfigError('Invalid label file');
        }
        $contents = file_get_contents($path, false, null, 0, 1048577);
        if ($contents === false || strlen($contents) !== filesize($path)) {
            throw new ConfigError('Incomplete label file');
        }
        foreach (explode("\n", $contents) as $line) {
            $line = trim($line, " \t\r");
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            if (!preg_match('/^([a-fA-F0-9]{64})[ \t]+(spam|legitimate)$/D', $line, $match)) {
                throw new ConfigError('Invalid label');
            }
            $hash = strtolower($match[1]);
            if (isset($this->manual[$hash]) && $this->manual[$hash] !== $match[2]) {
                throw new ConfigError('Conflicting labels');
            }
            $this->manual[$hash] = $match[2];
        }
    }

    public static function inventory(string $output, array $datasets): void
    {
        Report::newDirectory($output);
        $csv = new Csv("$output/inventory.csv", ['dataset','source_id','source','sha256','duplicate_of']);
        $seen = [];
        foreach ($datasets as $dataset => $path) {
            $number = 0;
            foreach (Samples::read($path, true, true) as $name => [, $hash]) {
                $id = sprintf('%s-%05d', $dataset, ++$number);
                $csv->row([$dataset,$id,$name,$hash,$seen[$hash] ?? '']);
                $seen[$hash] ??= $id;
            }
            demand($number > 0, 'empty-dataset');
        }
        $csv->close();
        fclose(fopen("$output/COMPLETE", 'xb'));
    }

    public function basis(string $hash): string
    {
        return isset($this->manual[$hash]) ? 'manual' : 'dataset';
    }

    public function assign(string $hash, string $origin, string $source, ?Csv $audit): ?array
    {
        $effective = $this->manual[$hash] ?? $origin;
        $duplicate = isset($this->seen[$hash]);
        if ($duplicate && $this->seen[$hash][0] !== $effective) {
            throw new ConfigError('Conflicting datasets require explicit label');
        }
        if (!$duplicate) {
            $this->numbers[$effective] = ($this->numbers[$effective] ?? 0) + 1;
            $this->seen[$hash] = [$effective, sprintf('%s-%05d', $effective, $this->numbers[$effective])];
        }
        $audit?->row([$origin,$source,$hash,$effective,$this->seen[$hash][1],
            isset($this->manual[$hash]) ? 'manual' : 'dataset', $duplicate ? 'duplicate' : 'counted']);
        return $duplicate ? null : $this->seen[$hash];
    }

    public function validate(): void
    {
        if (array_diff_key($this->manual, $this->seen)) {
            throw new ConfigError('Unknown sample hash');
        }
    }
}
