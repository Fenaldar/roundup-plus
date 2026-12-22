<?php
declare(strict_types=1);

namespace Roundup\Profiles;

require_once __DIR__ . '/DisplayName.php';
require_once __DIR__ . '/ParserTrace.php';

final class InvalidSender extends \RuntimeException {}

// List rules receive only this value. Never pass display text or message headers.
final readonly class MailboxAddress
{
    public function __construct(public string $local, public string $domain) {}
}

final readonly class Sender
{
    public function __construct(public string $local, public string $domain, public string $display) {}

    public function mailbox(): MailboxAddress
    {
        return new MailboxAddress($this->local, $this->domain);
    }
}

final class Normalize
{
    public static function unicode(string $value): string
    {
        $valid = function_exists('mb_check_encoding')
            ? mb_check_encoding($value, 'UTF-8') : preg_match('//u', $value);
        if (!$valid || preg_match('/[\p{C}\p{Zl}\p{Zp}\x{034F}\x{FE00}-\x{FE0F}\x{E0100}-\x{E01EF}]/u', $value)) {
            throw new InvalidSender('invalid-unicode');
        }
        if (!preg_match('/[^\x00-\x7f]/', $value)) {
            return $value;
        }
        if (!class_exists(\Normalizer::class)) {
            throw new InvalidSender('intl-required');
        }
        $normalized = \Normalizer::normalize($value, \Normalizer::FORM_C);
        if ($normalized === false) {
            throw new InvalidSender('invalid-unicode');
        }
        return $normalized;
    }

    public static function domain(string $input, bool $suffix = false): string
    {
        if ($input === '' || strlen($input) > 1024) {
            throw new InvalidSender('invalid-domain');
        }
        $input = self::unicode($input);
        if (preg_match('/\p{Z}/u', $input)) {
            throw new InvalidSender('invalid-domain');
        }
        if (preg_match('/[^\x00-\x7f]|(?:^|\.)xn--/i', $input)) {
            if (!function_exists('idn_to_ascii') || !function_exists('idn_to_utf8')) {
                throw new InvalidSender('intl-required');
            }
            $flags = IDNA_USE_STD3_RULES | IDNA_CHECK_BIDI | IDNA_CHECK_CONTEXTJ;
            $input = idn_to_ascii($input, $flags | IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46, $info);
            if ($input === false || $info['errors'] !== 0) {
                throw new InvalidSender('invalid-idn');
            }
            // Validate the Unicode form too, even for an ASCII-only A-label.
            $decoded = idn_to_utf8($input, $flags | IDNA_NONTRANSITIONAL_TO_UNICODE, INTL_IDNA_VARIANT_UTS46, $info);
            if ($decoded === false || $info['errors'] !== 0
                || idn_to_ascii(self::unicode($decoded), $flags | IDNA_NONTRANSITIONAL_TO_ASCII,
                    INTL_IDNA_VARIANT_UTS46) !== $input) {
                throw new InvalidSender('invalid-idn');
            }
        }
        if (strlen($input) > 253 || preg_match('/(?:^|\.)[0-9]+$/D', $input) || (!$suffix && !str_contains($input, '.'))) {
            throw new InvalidSender('invalid-domain');
        }
        foreach (explode('.', $input) as $label) {
            if (!preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/iD', $label)) {
                throw new InvalidSender('invalid-domain');
            }
        }
        return strtolower($input);
    }

    public static function address(string $address): MailboxAddress
    {
        $separator = strrpos($address, '@');
        if (!$separator || $separator > 64 || str_contains($address, '=?')) {
            throw new InvalidSender('invalid-address');
        }
        $local = substr($address, 0, $separator);
        // Never case-fold or silently rewrite a non-NFC local part into another identity.
        if (self::unicode($local) !== $local) {
            throw new InvalidSender('noncanonical-local');
        }
        if ($local[0] === '"') {
            if (!preg_match('/^"(?:[^"\\\\]|\\\\[ -~])+"$/uD', $local)) {
                throw new InvalidSender('invalid-address');
            }
            $content = preg_replace('/\\\\([ -~])/', '$1', substr($local, 1, -1));
            $local = self::atom($content) ? $content : '"' . addcslashes($content, "\\\"") . '"';
        } elseif (!self::atom($local)) {
            throw new InvalidSender('invalid-address');
        }
        $domain = self::domain(substr($address, $separator + 1));
        if (strlen($local . '@' . $domain) > 254) {
            throw new InvalidSender('invalid-address');
        }
        return new MailboxAddress($local, $domain);
    }

    private static function atom(string $value): bool
    {
        return !str_contains($value, '..') && trim($value, '.') === $value
            && !preg_match('/\p{Z}/u', $value)
            && preg_match('/^[a-z0-9!#$%&\'*+\/=?^_{}|\x60~.\x{80}-\x{10ffff}-]+$/iuD', $value);
    }
}

final class SenderParser
{
    // Only the offline comparison runner opts into the 214abe4 grammar.
    public function __construct(private readonly bool $baseline = false, private readonly bool $legacyFolds = false) {}

    public function parse(string $headers, ?ParserTrace $trace = null): Sender
    {
        $text = $this->from($headers, $trace);
        $trace?->at('SenderParser::tokens');
        $tokens = $this->tokens($text, $trace);
        $trace?->at('SenderParser::parse');
        $count = count($tokens);
        $display = '';
        if ($count >= 5 && $tokens[$count - 5] === '<' && $tokens[$count - 1] === '>') {
            $trace?->at('DisplayName::decode');
            $display = DisplayName::decode(array_slice($tokens, 0, -5), $this->baseline, $trace);
            $trace?->at('SenderParser::parse');
            $tokens = array_slice($tokens, -4, 3);
        }
        if (count($tokens) !== 3 || $tokens[1] !== '@') {
            throw new InvalidSender('invalid-address');
        }
        $trace?->at('Normalize::address');
        $address = Normalize::address(implode('', $tokens));
        return new Sender($address->local, $address->domain, $display);
    }

    /** Restricted retry for brand evidence only. Keep the mailbox outside all decoding. */
    public function brandComparison(string $headers, Profile $profile): array
    {
        $text = $this->from($headers, null);
        if ($this->baseline || !preg_match('/^([^<>]+?)[ \t]*<([^<> \t()"]+)>$/D', $text, $parts)) {
            throw new InvalidSender('ambiguous-mailbox');
        }
        $address = Normalize::address($parts[2]);
        $display = $parts[1];
        $quoted = $profile->quotedMime && str_starts_with($display, '"=?') && str_ends_with($display, '?="');
        if ($quoted) {
            $words = preg_split('/[ \t]+/', substr($display, 1, -1));
            foreach ($words as $word) {
                if (!str_starts_with($word, '=?')) {
                    throw new InvalidSender('invalid-encoding');
                }
            }
        } else {
            if (strpbrk($display, '()') !== false) {
                throw new InvalidSender('ambiguous-display');
            }
            $words = $this->tokens($display, null);
        }
        [$name, $signal] = DisplayName::comparison($words, $profile->invisibleBrands, $quoted);
        return [$name, $address->domain, $signal];
    }

    // Only the raw header block is accepted. Unfold by removing CRLF, retaining WSP.
    private function from(string $headers, ?ParserTrace $trace): string
    {
        if (strlen($headers) > 262144 || !str_ends_with($headers, "\r\n\r\n")
            || strpos($headers, "\r\n\r\n") !== strlen($headers) - 4) {
            throw new InvalidSender('invalid-header-block');
        }
        $from = null;
        $field = null;
        foreach (explode("\r\n", substr($headers, 0, -4)) as $index => $line) {
            $trace?->line($line, $index + 1, $field);
            if (strlen($line) > 998 || preg_match('/[\\x00-\\x08\\x0a-\\x1f\\x7f]/', $line, $bad, PREG_OFFSET_CAPTURE)) {
                if ($trace) {
                    $trace->position .= ', byte ' . (strlen($line) > 998 ? 999 : $bad[0][1] + 1);
                    $trace->detail = strlen($line) > 998 ? 'line-limit' : 'control-byte';
                }
                throw new InvalidSender('invalid-header-line');
            }
            if (preg_match('/^[ \t]/', $line)) {
                $like = preg_match('/^[ \t]+(from|reply-to|sender|return-path|cc|bcc|to|subject|authentication-results)[ \t]*:/i',
                    $line, $candidate);
                $target = $like ? strtolower($candidate[1]) : '';
                if ($field === null || trim($line) === ''
                    || ($like && !($this->legacyFolds && $target === 'authentication-results'))) {
                    if ($trace) {
                        $trace->fold = true;
                        $trace->foldTarget = $target;
                        $trace->indent = $line[0] === "\t" ? 'tab' : 'space';
                        $trace->detail = $field === null ? 'orphan-fold' :
                            (trim($line) === '' ? 'blank-fold' : 'header-like-fold');
                    }
                    throw new InvalidSender('ambiguous-fold');
                }
                if ($field === 'from') {
                    $from .= $line;
                }
            } else {
                if (!preg_match('/^([!-9;-~]+):(.*)$/D', $line, $match)) {
                    throw new InvalidSender('invalid-field');
                }
                $field = strtolower($match[1]);
                if ($field === 'from') {
                    if ($from !== null) {
                        throw new InvalidSender('multiple-from');
                    }
                    $from = $match[2];
                }
            }
            if (strlen($from ?? '') > 8192) {
                throw new InvalidSender('from-too-long');
            }
        }
        if ($from === null || trim($from) === '') {
            $trace?->at('SenderParser::from');
            throw new InvalidSender('missing-from');
        }
        return trim($from);
    }

    // Delimiters in quoted strings or comments cannot change mailbox structure.
    private function tokens(string $text, ?ParserTrace $trace): array
    {
        $result = [];
        $length = strlen($text);
        for ($i = 0; $i < $length;) {
            $trace?->at('SenderParser::tokens', 'unfolded token byte ' . ($i + 1));
            $c = $text[$i];
            if ($c === ' ' || $c === "\t") {
                ++$i;
                continue;
            }
            if ($c === '(' || $c === '"') {
                $start = $i++;
                $depth = 1;
                while ($i < $length && $depth > 0) {
                    $byte = $text[$i++];
                    if ($byte === '\\') {
                        if ($i === $length || ord($text[$i++]) > 126) {
                            throw new InvalidSender('invalid-escape');
                        }
                    } elseif ($c === '(' && $byte === '(') {
                        if (++$depth > 8) {
                            throw new InvalidSender('comment-depth');
                        }
                    } elseif ($byte === ($c === '(' ? ')' : '"')) {
                        --$depth;
                    }
                }
                $raw = substr($text, $start, $i - $start);
                if ($depth || (str_contains($raw, '=?') && ($c === '"' || $this->baseline))) {
                    if ($trace) {
                        $trace->detail = $depth ? 'unclosed-delimiter' :
                            ($c === '"' ? 'mime-in-quotes' : 'mime-in-comment');
                    }
                    throw new InvalidSender('invalid-quoted-text');
                }
                if ($c === '"' && (($start && !str_contains(" \t)<", $text[$start - 1]))
                    || ($i < $length && !str_contains(" \t(@<", $text[$i])))) {
                    throw new InvalidSender('ambiguous-quote');
                }
                if ($c === '(') {
                    if (str_contains($raw, '=?')) {
                        $trace?->at('DisplayName::validateComment', 'unfolded token byte ' . ($start + 1));
                        DisplayName::validateComment($raw, $trace);
                    }
                    Normalize::unicode(str_replace("\t", ' ', $raw));
                } else {
                    $result[] = $raw;
                }
            } elseif (str_contains('<>@', $c)) {
                $result[] = $c;
                ++$i;
            } else {
                $size = strcspn($text, " \t()<>@,;:\\\"[]", $i);
                if (!$size) {
                    throw new InvalidSender('ambiguous-mailbox');
                }
                $result[] = substr($text, $i, $size);
                $i += $size;
            }
        }
        return $result;
    }
}
