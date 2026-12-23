<?php
declare(strict_types=1);

namespace Roundup\Benchmark;

final class ContentIssue extends \RuntimeException {}

// No renderer, XML parser, filesystem extraction or network-capable URL resolver.
final class ContentMime
{
    public array $text = ['subject'=>'','body'=>'','quoted'=>'','footer'=>'','embedded'=>'','visible'=>''];
    public array $errors = [], $features = [], $urls = [], $tags = [];
    public string $auth = 'absent';
    public array $authHints = ['spf'=>'absent','dkim'=>'absent','dmarc'=>'absent'];
    private const CHARSETS = ['utf-8','utf8','us-ascii','iso-8859-1','iso-8859-15','windows-1252'];
    private int $parts = 0, $remaining = 524288, $deadline;

    public static function check(bool $ok, string $code): void
    {
        if (!$ok) {
            throw new ContentIssue($code);
        }
    }

    public function checkTime(): void
    {
        self::check(hrtime(true) <= $this->deadline, 'time-limit');
    }

    public function __construct(string $header, ?string $message)
    {
        $this->deadline = hrtime(true) + 2000000000;
        try {
            self::check($header !== '', 'header-invalid');
            $fields = self::headers($header);
            $this->authentication($fields);
            try {
                $this->text['subject'] = self::subject($fields);
            } catch (ContentIssue $e) {
                $this->errors[$e->getMessage()] = true;
            }
            self::check($message !== null, 'message-limit');
            $this->part($fields, substr($message, strlen($header)), 0, false);
        } catch (ContentIssue $e) {
            $this->errors[$e->getMessage()] = true;
        }
    }

    private static function headers(string $raw): array
    {
        self::check(strlen($raw) <= 262144 && !preg_match('/\x00|\r(?!\n)/', $raw), 'header-invalid');
        $unfolded = preg_replace('/\r?\n[ \t]+/', ' ', $raw);
        self::check($unfolded !== null && substr_count($unfolded, "\n") <= 1024, 'header-limit');
        $fields = [];
        foreach (explode("\n", rtrim($unfolded, "\r\n")) as $line) {
            if ($line === '') {
                continue;
            }
            self::check((bool)preg_match('/^([!-9;-~]{1,100}):(.*)$/D', $line, $m), 'header-syntax');
            $fields[strtolower($m[1])][] = trim($m[2]);
        }
        foreach (['content-type','content-transfer-encoding','content-disposition'] as $name) {
            self::check(count($fields[$name] ?? []) <= 1 && strlen($fields[$name][0] ?? '') <= 4096, 'mime-header');
        }
        return $fields;
    }

    private function authentication(array $fields): void
    {
        $seen = [];
        foreach (['authentication-results','received-spf','dkim-signature','arc-authentication-results'] as $name) {
            foreach ($fields[$name] ?? [] as $value) {
                $this->auth = 'untrusted';
                $value = strtolower(($name === 'received-spf' ? 'spf=' : '') . $value);
                preg_match_all('/\b(spf|dkim|dmarc)\s*=\s*(pass|fail|softfail)\b/', $value, $matches, PREG_SET_ORDER);
                foreach ($matches as $m) {
                    $seen[$m[1]][$m[2] === 'pass' ? 'pass' : 'fail'] = true;
                }
            }
        }
        if (isset($fields['dkim-signature'])) {
            $this->authHints['dkim'] = 'signature-only';
        }
        foreach ($seen as $method=>$states) {
            $this->authHints[$method] = 'claimed-' . array_key_first($states);
            if (count($states) > 1) {
                $this->authHints[$method] = 'conflicting';
                $this->auth = 'conflicting-untrusted';
            }
        }
    }

    private static function subject(array $fields): string
    {
        $values = $fields['subject'] ?? [];
        self::check($values !== [], 'subject-missing');
        self::check(count($values) === 1, 'subject-multiple');
        $s = $values[0];
        self::check(strlen($s) <= 8192, 'subject-limit');
        if (str_contains($s, '=?')) {
            $words = preg_match_all('~=\?([^? ]+)\?([bq])\?([^?]*)\?=~i', $s, $matches, PREG_SET_ORDER);
            self::check($words > 0 && $words <= 128, 'subject-encoding');
            foreach ($matches as [, $charset,$encoding,$data]) {
                self::check(in_array(strtolower($charset), self::CHARSETS, true), 'subject-encoding');
                if (strtolower($encoding) === 'b') {
                    self::check(base64_decode($data,true) !== false && strlen($data) % 4 === 0, 'subject-encoding');
                }
            }
            $s = @iconv_mime_decode($s, ICONV_MIME_DECODE_STRICT, 'UTF-8');
            self::check(is_string($s) && !str_contains($s, '=?'), 'subject-encoding');
        }
        self::check(mb_check_encoding($s, 'UTF-8') && !preg_match('/[\x00\r\n]/', $s), 'subject-encoding');
        self::check(trim($s) !== '', 'subject-empty');
        return $s;
    }

    private static function parameter(string $header, string $name): ?string
    {
        $ok = preg_match_all('~;\s*' . $name . '\s*=\s*(?:"([^"]*)"|([^;\s"]+))~i', $header, $m);
        self::check($ok !== false && $ok <= 1, 'mime-parameter');
        return $ok ? ($m[1][0] !== '' ? $m[1][0] : $m[2][0] ?? '') : null;
    }

    private static function decode(string $bytes, string $encoding): string
    {
        if ($encoding === 'base64') {
            $data = preg_replace('/[ \t\r\n]/', '', $bytes);
            self::check(is_string($data) && strlen($data) % 4 === 0, 'invalid-base64');
            $bytes = base64_decode($data, true);
            self::check(is_string($bytes), 'invalid-base64');
        } elseif ($encoding === 'quoted-printable') {
            self::check(preg_match('/=(?![a-f0-9]{2}|\r?\n)/i', $bytes) === 0, 'invalid-quoted-printable');
            $bytes = quoted_printable_decode($bytes);
        } else {
            self::check(in_array($encoding, ['7bit','8bit','binary',''], true), 'transfer-unsupported');
        }
        return $bytes;
    }

    private function part(array $fields, string $bytes, int $depth, bool $embedded): void
    {
        $this->checkTime();
        self::check($depth <= 8 && ++$this->parts <= 64, 'part-limit');
        $type = $fields['content-type'][0] ?? 'text/plain';
        $mime = strtolower(trim(explode(';', $type, 2)[0]));
        self::check((bool)preg_match('~^[a-z0-9.+_-]+/[a-z0-9.+_-]+$~D',$mime), 'mime-type');
        $disposition = $fields['content-disposition'][0] ?? '';
        $encoding = strtolower($fields['content-transfer-encoding'][0] ?? '');
        self::check(!in_array($mime, ['multipart/encrypted','application/pkcs7-mime',
            'application/x-pkcs7-mime','application/pgp-encrypted'], true)
            && !str_contains($bytes, '-----BEGIN PGP MESSAGE-----'), 'encrypted');
        if (str_starts_with(strtolower($disposition), 'attachment') && str_starts_with($mime, 'multipart/')) {
            $this->features['attachment'] = true;
            return;
        }
        if (str_starts_with($mime, 'multipart/')) {
            self::check(in_array($mime, ['multipart/alternative','multipart/mixed','multipart/related','multipart/signed'], true)
                && in_array($encoding, ['','7bit','8bit','binary'], true), 'multipart-unsupported');
            $boundary = self::parameter($type, 'boundary');
            self::check($boundary !== null && strlen($boundary) >= 1 && strlen($boundary) <= 70, 'boundary');
            $pattern = '~^--' . preg_quote($boundary, '~') . '(--)?[ \t]*\r?$~m';
            $offset = 0;
            $closed = false;
            $versions = [];
            while (($ok = preg_match($pattern, $bytes, $m, PREG_OFFSET_CAPTURE, $offset)) === 1) {
                [$marker,$pos] = $m[0];
                if ($offset > 0) {
                    $raw = substr($bytes, $offset, $pos - $offset);
                    $start = strlen($this->text['body']);
                    $this->nested($raw, $depth, $embedded);
                    $versions[] = trim(substr($this->text['body'], $start));
                }
                if (isset($m[1])) {
                    $closed = true;
                    break;
                }
                $offset = $pos + strlen($marker) + 1;
                self::check($offset <= strlen($bytes), 'boundary');
            }
            self::check($closed && $versions, 'boundary');
            if (!$embedded && $mime === 'multipart/alternative' && count($versions) > 1) {
                $tokens = static fn($s)=>array_unique(explode(' ', mb_strtolower(mb_substr($s, 0, 4096))));
                $a = $tokens($versions[0]);
                $b = $tokens(end($versions));
                if (count(array_intersect($a,$b)) * 4 < max(count($a),count($b))) {
                    $this->features['divergent'] = true;
                }
            }
            return;
        }
        if ($mime === 'message/rfc822') {
            self::check(strlen($bytes) <= 1048576, 'embedded-limit');
            $this->nested(self::decode($bytes, $encoding), $depth, true);
            return;
        }
        $file = self::parameter($disposition, 'filename\*?') ?? self::parameter($type, 'name\*?');
        if ($file !== null || str_starts_with(strtolower($disposition), 'attachment')
            || !in_array($mime, ['text/plain','text/html'], true)) {
            if (!$embedded) {
                $this->attachment($mime, $file ?? '', $bytes, $encoding);
            }
            return;
        }
        self::check(strlen($bytes) <= 1048576, 'encoded-limit');
        $data = self::decode($bytes, $encoding);
        $charset = strtolower(self::parameter($type, 'charset') ?? 'utf-8');
        self::check(in_array($charset, self::CHARSETS, true), 'charset');
        $text = @iconv($charset, 'UTF-8', $data);
        self::check(is_string($text) && !str_contains($text, "\0"), 'text-encoding');
        self::check(($this->remaining -= strlen($text)) >= 0, 'decoded-limit');
        if ($mime === 'text/html') {
            $text = $this->html($text, $embedded);
        }
        $area = $embedded ? 'embedded' : 'body';
        self::check(substr_count($text, "\n") < 16384, 'line-limit');
        foreach (explode("\n", $text) as $line) {
            if (!$embedded && preg_match('/^\s*(?:On .{1,240} wrote:|Am .{1,240} schrieb|[- ]*(?:original message|ursprüngliche nachricht|forwarded message|weitergeleitete nachricht)|From: |Von: )/iu', $line)) {
                $area = 'quoted';
            } elseif ($area === 'body' && preg_match('/^(?:--\s*$|mit freundlichen grüßen|best regards|unsubscribe\b|impressum\b)/iu', $line)) {
                $area = 'footer';
            }
            $where = !$embedded && str_starts_with(ltrim($line), '>') ? 'quoted' : $area;
            $this->text[$where] .= $line . "\n";
            if ($where === 'body' && $mime === 'text/plain') {
                self::check(strlen($line) <= 65536, 'line-limit');
                preg_match_all('~\bhttps?://[^\s<>"]+~i', $line, $links);
                foreach ($links[0] as $url) {
                    $this->link($url, '');
                }
            }
        }
    }

    private function nested(string $raw, int $depth, bool $embedded): void
    {
        self::check((bool)preg_match('/\r?\n\r?\n|^\r?\n/', $raw, $m, PREG_OFFSET_CAPTURE), 'part-header');
        $end = $m[0][1] + strlen($m[0][0]);
        $fields = self::headers(substr($raw, 0, $end));
        if ($embedded && isset($fields['subject'])) {
            $this->text['embedded'] .= self::subject($fields) . "\n";
        }
        $this->part($fields, substr($raw, $end), $depth + 1, $embedded);
    }

    private function attachment(string $mime, string $file, string $bytes, string $encoding): void
    {
        $file = strtolower(rawurldecode($file));
        $ext = pathinfo($file, PATHINFO_EXTENSION);
        $this->features['attachment'] = true;
        if ($mime === 'application/pdf' || $ext === 'pdf') {
            $this->features['pdf'] = true;
        }
        if (str_starts_with($mime, 'image/')) {
            $this->features['image-file'] = true;
        }
        $expected = ['pdf'=>'application/pdf','zip'=>'application/zip','png'=>'image/png','jpg'=>'image/jpeg',
            'docx'=>'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
        if (isset($expected[$ext]) && $expected[$ext] !== $mime && $mime !== 'application/octet-stream') {
            $this->features['mismatch'] = true;
        }
        if (preg_match('/\.[a-z0-9]{2,6}\.[a-z0-9]{2,6}$/D', $file)) {
            $this->features['double'] = true;
        }
        if (strlen($file) > 150 || preg_match('~[\\\\/\x00-\x1f]|\xE2\x80\xAE| {5}~', $file)) {
            $this->features['odd-name'] = true;
        }
        if (in_array($ext, ['exe','scr','js','vbs','bat','cmd','com','msi','ps1','lnk'], true)
            || in_array($mime, ['application/x-msdownload','application/x-dosexec','application/x-msdos-program'], true)) {
            $this->features['executable'] = true;
        }
        if (in_array($ext, ['rar','zip','7z','gz','tar'], true) || str_contains($mime, 'zip')) {
            $this->features['archive'] = true;
            $prefix = substr($bytes, 0, 128);
            if ($encoding === 'base64') {
                $prefix = base64_decode(substr(preg_replace('/\s/', '', $prefix), 0, 12), true) ?: '';
            }
            if (strlen($prefix) >= 8 && str_starts_with($prefix, "PK\x03\x04") && (ord($prefix[6]) & 1)) {
                $this->features['encrypted-archive'] = true;
            }
        }
    }

    private function link(string $url, string $label): void
    {
        self::check(count($this->urls) < 128 && strlen($url) <= 2048, 'url-limit');
        $this->urls[] = [$url,substr($label, 0, 2048)];
        $this->text['visible'] .= ' ' . substr($label, 0, 2048);
    }

    private function html(string $source, bool $embedded): string
    {
        self::check(!preg_match('~<!ENTITY|<!DOCTYPE[^>]*\[|<\?xml~i', $source), 'html-declaration');
        $out = '';
        $skip = $anchor = null;
        $contexts = [];
        $pos = $images = $count = 0;
        $decode = fn($s)=>html_entity_decode($s, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8');
        while ($pos < strlen($source)) {
            self::check(++$count <= 8192 && hrtime(true) <= $this->deadline, 'html-limit');
            $open = strpos($source, '<', $pos);
            $chunk = $decode(substr($source, $pos, ($open === false ? strlen($source) : $open) - $pos));
            if (!$skip) {
                if ($contexts) {
                    $this->text[end($contexts) === 'footer' ? 'footer' : 'quoted'] .= " $chunk";
                } else {
                    $out .= $chunk;
                }
            }
            if ($open === false) {
                break;
            }
            if (substr($source, $open, 4) === '<!--') {
                $end = strpos($source, '-->', $open + 4);
                self::check($end !== false, 'html-comment');
                $pos = $end + 3;
                continue;
            }
            $end = strpos($source, '>', $open);
            self::check($end !== false && $end - $open <= 4096, 'html-tag');
            $tag = substr($source, $open, $end - $open + 1);
            $pos = $end + 1;
            self::check(!str_contains(substr($tag,1), '<'), 'html-tag');
            if (preg_match('/^<!doctype\s+html\s*>$/i', $tag)) {
                continue;
            }
            self::check((bool)preg_match('~^<(/?)([a-z][a-z0-9:-]*)\b~i', $tag, $m), 'html-tag');
            $close = $m[1] !== '';
            $name = strtolower($m[2]);
            if ($skip) {
                if ($close && $skip === $name) {
                    $skip = null;
                }
                continue;
            }
            if (!$close && in_array($name, ['script','style','head','template','iframe','object'], true)) {
                $skip = $name;
                continue;
            }
            if (!$embedded && in_array($name, ['blockquote','footer'], true)) {
                if ($close) {
                    self::check(array_pop($contexts) === $name, 'html-context');
                } else {
                    $contexts[] = $name;
                }
                continue;
            }
            if ($contexts) {
                continue;
            }
            if (in_array($name, ['p','br','div','li','tr','td','hr'], true)) {
                $out .= "\n";
            }
            if ($embedded) {
                continue;
            }
            if (count($this->tags) < 128) {
                $this->tags[] = $name;
            }
            if (!$close && $name === 'form') {
                $this->features['form'] = true;
            }
            if (!$close && preg_match('~display\s*:\s*none|visibility\s*:\s*hidden|font-size\s*:\s*0\b|\shidden\b~i', $tag)) {
                $this->features['hidden'] = true;
                if (!in_array($name, ['input','img','br','hr','meta','link'], true)) {
                    $skip = $name;
                }
            }
            if ($name === 'img') {
                ++$images;
            }
            if ($name === 'a' && !$close) {
                self::check($anchor === null, 'html-anchor');
                if (preg_match('~\shref\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>"\']+))~i', $tag, $m)) {
                    $anchor = [$decode(end($m)),strlen($out)];
                } elseif (preg_match('/\shref\b/i', $tag)) {
                    throw new ContentIssue('html-anchor');
                }
            } elseif ($name === 'a' && $anchor !== null) {
                $this->link($anchor[0], substr($out, $anchor[1]));
                $anchor = null;
            }
        }
        self::check(!$skip && !$contexts && !$anchor, 'html-incomplete');
        if (!$embedded && $images && strlen(trim($out)) < 40) {
            $this->features['image-only'] = true;
        }
        return $out;
    }
}
