<?php
declare(strict_types=1);

namespace Roundup\Profiles;

final class InvalidSender extends \RuntimeException {}

final readonly class Sender
{
    public function __construct(public string $local, public string $domain, public string $display) {}
}

final class Normalize
{
    public static function domain(string $input, bool $suffix = false): string
    {
        if ($input === '' || strlen($input) > 1024 || !preg_match('//u', $input)
            || preg_match('/[\p{C}\p{Z}]/u', $input)) {
            throw new InvalidSender('invalid-domain');
        }
        if (preg_match('/[^\x00-\x7f]|(?:^|\.)xn--/i', $input)) {
            if (!function_exists('idn_to_ascii')) {
                throw new InvalidSender('intl-required');
            }
            $flags = IDNA_NONTRANSITIONAL_TO_ASCII | IDNA_USE_STD3_RULES | IDNA_CHECK_BIDI | IDNA_CHECK_CONTEXTJ;
            $input = idn_to_ascii($input, $flags, INTL_IDNA_VARIANT_UTS46, $info);
            if ($input === false || $info['errors'] !== 0) {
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

    public static function address(string $address, string $display = ''): Sender
    {
        $parts = explode('@', $address);
        if (count($parts) !== 2 || strlen($parts[0]) > 64
            || !preg_match('/^[a-z0-9!#$%&\'*+\/=?^_{}|~.-]+$/iD', $parts[0])
            || str_contains($parts[0], '..') || trim($parts[0], '.') !== $parts[0]) {
            throw new InvalidSender('invalid-address');
        }
        $domain = self::domain($parts[1]);
        if (strlen($parts[0] . '@' . $domain) > 254) {
            throw new InvalidSender('invalid-address');
        }
        return new Sender($parts[0], $domain, $display);
    }
}

final class SenderParser
{
    // One raw header block, including its terminating blank line. Never a decoded filter view.
    public function parse(string $headers): Sender
    {
        if (strlen($headers) > 262144 || !str_ends_with($headers, "\r\n\r\n")
            || strpos($headers, "\r\n\r\n") !== strlen($headers) - 4) {
            throw new InvalidSender('invalid-header-block');
        }
        $from = null;
        $field = null;
        foreach (explode("\r\n", substr($headers, 0, -4)) as $line) {
            if (strlen($line) > 998 || preg_match('/[\x00-\x08\x0a-\x1f\x7f]/', $line)) {
                throw new InvalidSender('invalid-header-line');
            }
            if (preg_match('/^[ \t]/', $line)) {
                if ($field === null || trim($line) === '' || preg_match('/^\s*from\s*:/i', $line)) {
                    throw new InvalidSender('ambiguous-fold');
                }
                if ($field === 'from') {
                    $from .= ' ' . trim($line);
                }
                continue;
            }
            if (!preg_match('/^([!-9;-~]+):(.*)$/D', $line, $match)) {
                throw new InvalidSender('invalid-field');
            }
            $field = strtolower($match[1]);
            if ($field === 'from') {
                if ($from !== null) {
                    throw new InvalidSender('multiple-from');
                }
                $from = trim($match[2]);
            }
        }
        if ($from === null || $from === '') {
            throw new InvalidSender('missing-from');
        }
        $from = trim($from);
        if (!str_contains($from, '<')) {
            return Normalize::address($from);
        }
        if (!preg_match('/^([^<>]*)<([^<>]+)>$/D', $from, $match)) {
            throw new InvalidSender('ambiguous-mailbox');
        }
        $name = trim($match[1]);
        if (preg_match('/^"([^"\\\\]*)"$/D', $name, $quoted)) {
            $name = $quoted[1];
        } elseif (strpbrk($name, "\"\\,;:@()[]") !== false) {
            throw new InvalidSender('ambiguous-display');
        }
        if (str_contains($name, '=?')) {
            // Accept complete encoded words only. iconv can silently skip damaged base64.
            foreach (preg_split('/[ \t]+/', $name) as $word) {
                if (!str_contains($word, '=?')) {
                    continue;
                }
                if (!preg_match('/^=\?[a-z0-9._-]+\?([bq])\?([!-~]+)\?=$/iD', $word, $encoded)
                    || str_contains($encoded[2], '?')
                    || (strtolower($encoded[1]) === 'b'
                        ? base64_decode($encoded[2], true) === false
                        : preg_match('/=(?![0-9a-f]{2})/i', $encoded[2]))) {
                    throw new InvalidSender('invalid-encoding');
                }
            }
            $name = @iconv_mime_decode($name, ICONV_MIME_DECODE_STRICT, 'UTF-8');
            if ($name === false || $name === '' || str_contains($name, '=?')) {
                throw new InvalidSender('invalid-encoding');
            }
        }
        if (!preg_match('//u', $name) || preg_match('/\p{C}/u', $name)) {
            throw new InvalidSender('invalid-display');
        }
        return Normalize::address($match[2], $name);
    }
}
