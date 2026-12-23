<?php
declare(strict_types=1);

namespace Roundup\Profiles;

// Construct once for a diagnostic replay. No header values or user-defined
// field names are retained. Locations refer to bytes, never visual columns.
final class ParserTrace
{
    public string $stage = 'SenderParser::from';
    public string $field = 'header-block';
    public string $position = '';
    public string $detail = '';
    public string $foldTarget = '';
    public string $indent = '';
    public bool $fold = false;
    public bool $quote = false;
    public bool $mime = false;
    public bool $comment = false;
    public array $points = [];

    public function line(string $text, int $number, ?string $previous): void
    {
        $continuation = preg_match('/^[ \t]/', $text);
        $field = $continuation ? $previous : strtolower(explode(':', $text, 2)[0]);
        $this->field = in_array($field, ['from','subject','sender','reply-to','return-path','cc','bcc','to',
            'date','received','message-id','content-type','authentication-results','dkim-signature','arc-message-signature','arc-seal',
            'arc-authentication-results','domainkey-signature'], true) ? $field : 'other';
        $this->position = "line $number";
        if ($field === 'from') {
            $this->fold = $this->fold || $continuation;
            $this->quote = $this->quote || str_contains($text, '"');
            $this->mime = $this->mime || str_contains($text, '=?');
            $this->comment = $this->comment || str_contains($text, '(');
            if (strlen($text) <= 998) {
                $this->inspect($text);
            }
        }
    }

    public function inspect(string $text): void
    {
        if (!preg_match('//u', $text)) {
            $this->points['invalid-utf8'] = true;
            return;
        }
        // Never reconstruct text from a list of ordinary letters or numbers.
        preg_match_all('/[\p{M}\x00-\x08\x0a-\x1f\x7f-\x9f\p{Cf}\p{Zl}\p{Zp}\p{Co}\p{Cn}\x{00a0}\x{202f}]/u', $text, $matches);
        foreach ($matches[0] as $char) {
            if (count($this->points) >= 12) {
                break;
            }
            $this->points[sprintf('U+%04X', \IntlChar::ord($char))] = true;
        }
    }

    public function at(string $stage, string $position = ''): void
    {
        $this->stage = $stage;
        $this->field = 'from';
        $this->position = $position;
    }
}
