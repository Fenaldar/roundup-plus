<?php
declare(strict_types=1);

namespace Roundup\Benchmark;

final class ContentRules
{
    public const GROUPS = ['subject','body','links','structure','attachments'];
    // ID, evidence family, points, bounded expression. Identical families never add.
    private const WORDS = [
        'urgent'=>['pressure',1,'dringend|sofort|letzte warnung|urgent|immediately|act now'],
        'locked'=>['account',2,'konto (?:wurde |wird )?gesperrt|account (?:is )?(?:locked|suspended)'],
        'pay'=>['payment',2,'jetzt (?:zahlen|bezahlen)|zahlung (?:sofort|erforderlich)|pay now|payment required'],
        'refund'=>['payment',1,'rückerstattung|claim your refund'],
        'winner'=>['reward',2,'sie haben gewonnen|you have won'],
        'parcel'=>['delivery',1,'paket wartet|zustellung fehlgeschlagen|delivery failed|parcel pending'],
        'sale'=>['sales',1,'nur heute|sonderangebot|limited offer|buy now|discount code'],
        'password'=>['credentials',3,'passwort (?:eingeben|bestätigen)|enter your password|confirm your password'],
        'personal'=>['credentials',3,'persönliche daten bestätigen|verify your identity|confirm your details'],
        'security'=>['account',2,'sicherheitsüberprüfung|security check|verify your account'],
        'transfer'=>['payment',3,'überweisen sie sofort|wire (?:the )?funds|zahlung per gutschein'],
        'invest'=>['reward',2,'garantierte rendite|guaranteed returns'],
    ];
    private const FLAGS = [
        'subject'=>['caps'=>0,'long'=>0,'punctuation'=>0,'subject-obfuscated'=>0,'subject-manipulated-brand'=>0],
        'body'=>['body-obfuscated'=>0,'body-manipulated-brand'=>0,'different-brands'=>0],
        'links'=>['external'=>0,'unresolved'=>0,'relative'=>0,'other-scheme'=>0,'userinfo'=>3,'port'=>1,
            'encoded-host'=>1,'ip'=>2,'idn'=>0,'deep'=>1,'shortener'=>0,'brand-path'=>1,'brand-subdomain'=>2,
            'lookalike'=>2,'mismatch-link'=>3,'brand-conflict'=>3,'ambiguous-label'=>0],
        'structure'=>['form'=>2,'hidden'=>1,'image-only'=>0,'divergent'=>1,'link-file'=>0],
        'attachments'=>['attachment'=>0,'pdf'=>0,'image-file'=>0,'double'=>2,'odd-name'=>1,'archive'=>0,'encrypted-archive'=>1,
            'executable'=>3,'mismatch'=>1],
    ];
    public array $catalog = [];
    private array $private = [];

    public function __construct(?string $path)
    {
        foreach (['subject','body'] as $area) {
            foreach (self::WORDS as $key=>[$family,$points,$expr]) {
                $this->catalog["$area-$key"] = [$area,$family,$points,$expr,'phrase indicator'];
            }
        }
        foreach (self::FLAGS as $area=>$flags) {
            foreach ($flags as $id=>$points) {
                $family = match ($id) {
                    'mismatch-link','brand-conflict','brand-subdomain','brand-path','lookalike'=>'deception',
                    'userinfo','encoded-host','deep','port','ip'=>'routing',
                    'odd-name','double','mismatch'=>'filename',
                    default=>$id,
                };
                $this->catalog[$id] = [$area,$family,$points,$id,$points ? 'structural evidence' : 'diagnostic'];
            }
        }
        if ($path === null) {
            return;
        }
        privatePath($path, false);
        demand(str_ends_with($path, '.json') && filesize($path) <= 65536, 'rule-path');
        $raw = file_get_contents($path, false, null, 0, 65537);
        demand(strlen($raw) === filesize($path), 'rule-read');
        $rules = json_decode($raw, false, 6, JSON_THROW_ON_ERROR);
        demand(is_array($rules) && count($rules) >= 1 && count($rules) <= 64, 'rule-list');
        // The schema contains only flat objects. json_decode alone silently drops repeated keys.
        $tokens = preg_match_all('~"(?:[^"\\\\]++|\\\\.)*+"(\s*:)?~', $raw, $fields);
        demand($tokens !== false && count(array_filter($fields[1])) === array_sum(array_map(
            static fn($item)=>count((array)$item), $rules)), 'duplicate-or-nested-field');
        foreach ($rules as $r) {
            demand(is_object($r) && !array_diff(array_keys((array)$r),
                ['id','description','reason','area','family','points','op','value','all','any','not']), 'rule-fields');
            foreach (['id','description','reason','area','family','op','value'] as $key) {
                demand(is_string($r->$key ?? null) && trim($r->$key) !== '' && strlen($r->$key) <= 192
                    && !preg_match('/\p{C}/u', $r->$key), 'rule-field');
            }
            demand(preg_match('/^P[0-9]{3}$/D', $r->id) === 1 && !isset($this->catalog[$r->id])
                && in_array($r->area, ['subject','body'], true)
                && in_array($r->family, array_column(self::WORDS, 0), true)
                && is_int($r->points ?? null) && $r->points >= 0 && $r->points <= 3
                && in_array($r->op, ['exact','word','phrase','regex'], true), 'rule-definition');
            foreach (['all','any','not'] as $key) {
                $refs = property_exists($r,$key) ? $r->$key : [];
                demand(is_array($refs) && count($refs) <= 12, 'rule-references');
                foreach ($refs as $ref) {
                    demand(is_string($ref) && isset($this->catalog[$ref]) && $this->catalog[$ref][0] === $r->area,
                        'rule-reference');
                }
                $r->$key = $refs;
            }
            if ($r->op === 'regex') {
                // Restricted alternatives and optional characters. No recursion, groups or unbounded quantifiers.
                demand(preg_match('~^[\pL\pN .?|_-]+$~uD', $r->value) === 1
                    && substr_count($r->value,'?') <= 4 && substr_count($r->value,'|') <= 5
                    && !preg_match('/\?\?|^\?|\|\?/', $r->value)
                    && self::match($r->value, '') === false, 'rule-regex');
            } else {
                $r->value = ContentFeatures::normalized($r->value);
                demand($r->value !== '', 'rule-empty');
            }
            $this->private[] = $r;
            $this->catalog[$r->id] = [$r->area,$r->family,$r->points,$r->description,$r->reason];
        }
    }

    public function digest(): string
    {
        return hash('sha256', serialize([$this->catalog,$this->private]));
    }

    private static function match(string $expr, string $text): bool
    {
        $ok = preg_match('~(*LIMIT_MATCH=100000)(*LIMIT_DEPTH=128)(?:' . $expr . ')~u', $text);
        ContentMime::check($ok !== false, 'regex-limit');
        return $ok === 1;
    }

    public function hits(ContentFeatures $f): array
    {
        $hits = array_intersect_key($this->catalog, $f->flags);
        try {
            foreach (['subject','body'] as $area) {
                $f->mime->checkTime();
                $s = mb_substr($f->areas[$area] ?? '', 0, 65536);
                foreach (self::WORDS as $key=>[,,$expr]) {
                    if (self::match('\b(?:' . $expr . ')\b', $s)) {
                        $hits["$area-$key"] = $this->catalog["$area-$key"];
                    }
                }
            }
            foreach ($this->private as $r) {
                $f->mime->checkTime();
                $s = mb_substr($f->areas[$r->area] ?? '', 0, 65536);
                $matches = match ($r->op) {
                    'exact'=>$s === $r->value,
                    'word','phrase'=>self::match('\b' . preg_quote($r->value,'~') . '\b', $s),
                    'regex'=>self::match($r->value,$s),
                };
                if ($matches && !array_diff($r->all,array_keys($hits))
                    && (!$r->any || array_intersect($r->any,array_keys($hits)))
                    && !array_intersect($r->not,array_keys($hits))) {
                    $hits[$r->id] = $this->catalog[$r->id];
                }
            }
            $f->mime->checkTime();
        } catch (ContentIssue $e) {
            $f->mime->errors[$e->getMessage()] = true;
        }
        return $hits;
    }

    public static function score(array $hits): array
    {
        $families = [];
        foreach ($hits as [,$family,$points]) {
            if ($points) {
                $families[$family] = max($points,$families[$family] ?? 0);
            }
        }
        return [array_sum($families),count($families)];
    }
}
