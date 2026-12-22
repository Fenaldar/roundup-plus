<?php
declare(strict_types=1);

namespace Roundup\Benchmark;

use Roundup\Profiles\{InvalidSender, ParserTrace, SenderParser};

final class ReviewDiagnostics
{
    private Csv $diagnostics;
    private array $counts = [];
    private array $last = [];
    private array $cache = [];

    public function __construct(private string $dir, private SenderParser $parser)
    {
        $this->diagnostics = new Csv("$dir/review-diagnostics.csv", [
            'dataset','sample_id','source','mailbox','profile','unicode_mode','extra_blacklist',
            'reason','stage','header','position','detail','fold','quote','comment','mime','codepoints','explanation','fold_target','indent',
        ]);
    }

    public function record(array $key, string $reason, string $raw): void
    {
        [$dataset,$id,,$alias,,$mode,$extra] = $key;
        if (($this->last[$dataset]['id'] ?? null) !== $id) {
            $this->last[$dataset] = ['id'=>$id];
            $this->cache = [];
        }
        // Count a sample once per reason across policy variants as well as
        // separately for each mailbox, Unicode mode and list variant.
        if (!isset($this->last[$dataset][$reason])) {
            $this->last[$dataset][$reason] = true;
            $this->increment($dataset, '*', '*', '*', $reason);
        }
        $this->increment($dataset, $alias, $mode, $extra, $reason);
        $trace = $this->cache[$reason] ??= $this->diagnose($raw, $reason);
        $this->diagnostics->row([...$key,$reason,$trace->stage,$trace->field,$trace->position,$trace->detail,
            (int)$trace->fold,(int)$trace->quote,(int)$trace->comment,(int)$trace->mime,
            implode(' ', array_keys($trace->points)),self::explain($reason),$trace->foldTarget,$trace->indent]);
    }

    private function increment(string $dataset, string $alias, string $mode, int|string $extra, string $reason): void
    {
        $k = implode('|', [$dataset,$alias,$mode,$extra,$reason]);
        $this->counts[$k] = ($this->counts[$k] ?? 0) + 1;
    }

    private function diagnose(string $raw, string $reason): ParserTrace
    {
        $trace = new ParserTrace();
        try {
            $this->parser->parse($raw, $trace);
        } catch (InvalidSender $e) {
            demand($e->getMessage() === $reason, 'diagnostic-mismatch');
            return $trace;
        }
        $trace->at('Engine::' . $reason);
        return $trace;
    }

    public function close(): void
    {
        $this->diagnostics->close();
        $csv = new Csv($this->dir . '/review-reasons.csv',
            ['dataset','mailbox','unicode_mode','extra_blacklist','reason','samples']);
        ksort($this->counts);
        foreach ($this->counts as $key => $count) {
            $csv->row([...explode('|', $key),$count]);
        }
        $csv->close();
    }

    // Inspect one completed historical run. Sample IDs restart in each run.
    // Never echo arbitrary CSV values, including unknown reason strings.
    public static function historical(string $directory): void
    {
        privatePath($directory, true);
        privatePath($directory . '/COMPLETE', false);
        $path = privatePath($directory . '/samples.csv', false);
        demand(filesize($path) <= 268435456, 'report-size');
        $file = fopen($path, 'rb');
        $names = fgetcsv($file, null, ',', '"', '');
        demand(is_array($names) && count(array_unique($names)) === count($names)
            && !array_diff(['dataset','sample_id','action','reason'], $names), 'report-columns');
        $seen = $reviews = $reasons = [];
        $decisions = 0;
        while (($cells = fgetcsv($file, 1048576, ',', '"', '')) !== false) {
            demand(count($cells) === count($names), 'report-row');
            $row = array_combine($names, $cells);
            if ($row['dataset'] !== 'spam') {
                continue;
            }
            $id = $row['sample_id'];
            demand(preg_match('/^spam-[0-9]{5}$/D', $id) === 1
                && in_array($row['action'], ['inbox','spam','review'], true), 'report-row');
            ++$decisions;
            $seen[$id] = ($seen[$id] ?? 0) + 1;
            if ($row['action'] !== 'review') {
                continue;
            }
            $reason = $row['reason'];
            if (self::explain($reason) === self::explain('')) {
                $reason = 'other';
            }
            $reviews[$id] = ($reviews[$id] ?? 0) + 1;
            $reasons[$reason][$id] = true;
        }
        demand(feof($file) && $seen && count(array_unique($seen)) === 1, 'incomplete-report');
        fclose($file);
        $always = count(array_intersect_assoc($reviews, $seen));
        printf("samples=%d decisions=%d review_any=%d review_all=%d\n",
            count($seen), $decisions, count($reviews), $always);
        ksort($reasons);
        foreach ($reasons as $reason => $ids) {
            printf("%s=%d\n", $reason, count($ids));
        }
    }

    private static function explain(string $reason): string
    {
        return match ($reason) {
            'invalid-header-block' => 'Kein vollständiger CRLF-Headerblock innerhalb 256 KiB.',
            'invalid-header-line' => 'Steuerbyte oder mehr als 998 Bytes in einer physischen Zeile.',
            'invalid-field' => 'Ungültiger Feldname oder fehlender Doppelpunkt.',
            'ambiguous-fold' => 'Verwaiste, leere oder wie ein neues Headerfeld aussehende Fortsetzung.',
            'multiple-from' => 'Mehrere From-Felder, keine eindeutige Auswahl.',
            'missing-from' => 'From fehlt oder ist leer.',
            'from-too-long' => 'Entfaltetes From-Feld überschreitet 8192 Bytes.',
            'invalid-quoted-text' => 'Nicht abgeschlossener Bereich oder unzulässiger MIME-Marker in Zitat oder Kommentar.',
            'invalid-escape' => 'Unvollständige oder nicht unterstützte Escape-Sequenz.',
            'comment-depth' => 'Mehr als acht Kommentarebenen.',
            'ambiguous-quote' => 'Anführungszeichen ohne sichere Wortgrenze.',
            'ambiguous-comment' => 'Dekodierter Kommentar enthält Strukturzeichen oder weiteren MIME-Marker.',
            'ambiguous-mailbox' => 'Adressliste, Sonderzeichen oder nicht unterstützte Adressform.',
            'ambiguous-display' => 'Strukturzeichen oder MIME-Endmarker im unquotierten Anzeigenamen.',
            'invalid-address' => 'Keine einzelne unterstützte Mailbox oder ungültiger bzw. zu langer Adressteil.',
            'invalid-domain' => 'Domain verletzt DNS- oder Längenregeln des Parsers.',
            'invalid-idn' => 'IDNA-Konvertierung oder Rückprüfung fehlgeschlagen.',
            'noncanonical-local' => 'Lokaler Teil nicht in NFC, keine automatische Umschreibung.',
            'invalid-unicode' => 'Ungültiges UTF-8, gesperrter Codepoint oder fehlgeschlagene Normalisierung.',
            'invalid-encoding' => 'MIME-Wort verletzt die unterstützte Syntax oder das Limit von 75 Bytes.',
            'invalid-base64' => 'Ungültiges oder nicht kanonisches Base64.',
            'invalid-q-word' => 'Ungültige Q-Kodierung oder unzulässige Zeichen.',
            'unsupported-charset' => 'Zeichensatz außerhalb der unterstützten Auswahl.',
            'invalid-charset-data' => 'Keine verlustfreie Zeichensatzkonvertierung möglich.',
            'unavailable-brands' => 'Absender gültig, Markenprüfung nicht eindeutig abschließbar.',
            default => 'Verarbeitung konnte nicht sicher abgeschlossen werden.',
        };
    }
}
