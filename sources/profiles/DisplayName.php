<?php
declare(strict_types=1);

namespace Roundup\Profiles;

final class DisplayName
{
    /** @param list<string> $words Already separated from the actual mailbox. */
    public static function decode(array $words, bool $baseline = false, ?ParserTrace $trace = null): string
    {
        $name = '';
        $previousEncoded = false;
        foreach ($words as $word) {
            $encoded = str_contains($word, '=?');
            if ($encoded) {
                $trace?->at('DisplayName::encodedWord');
                $part = self::encodedWord($word, $baseline);
                $trace?->inspect($part);
                $trace?->at('DisplayName::decode');
            } elseif ($word[0] === '"') {
                $part = preg_replace('/\\\\(.)/s', '$1', substr($word, 1, -1));
                $part = str_replace("\t", ' ', $part);
            } else {
                if (in_array($word, ['<', '>', '@'], true) || str_contains($word, '?=')) {
                    throw new InvalidSender('ambiguous-display');
                }
                $part = $word;
            }
            if ($name !== '' && !($encoded && $previousEncoded)) {
                $name .= ' ';
            }
            $name .= $part;
            $previousEncoded = $encoded;
        }
        // Normalize after joining words so combining marks can span encoded words.
        return Normalize::unicode($name);
    }

    // RFC 2047 section 5 allows encoded words in comments, never inside
    // quoted strings. Validate only flat, whitespace-delimited words. Their
    // decoded text is discarded and can never change mailbox structure.
    public static function validateComment(string $raw, ?ParserTrace $trace): void
    {
        $body = substr($raw, 1, -1);
        if (strpbrk($body, '()\\\\') !== false) {
            throw new InvalidSender('invalid-quoted-text');
        }
        foreach (preg_split('/[ \\t]+/', $body) as $word) {
            if (!str_contains($word, '=?')) {
                continue;
            }
            $decoded = self::encodedWord($word, false);
            $trace?->inspect($decoded);
            Normalize::unicode($decoded);
            if (strpbrk($decoded, '()<>@,;:"\\\\') !== false || str_contains($decoded, '=?')) {
                throw new InvalidSender('ambiguous-comment');
            }
        }
    }

    private static function encodedWord(string $word, bool $baseline): string
    {
        // RFC 2231 section 5. The optional language is metadata only.
        $language = $baseline ? '' : '(?:\\*[a-z]{2,3}(?:-[a-z]{4})?(?:-[a-z]{2}|-[0-9]{3})?)?';
        if (strlen($word) > 75 || !preg_match('/^=\\?([A-Za-z0-9._-]+)' . $language
            . '\\?([BQ])\\?([^?]+)\\?=$/iD', $word, $m)) {
            throw new InvalidSender('invalid-encoding');
        }
        $payload = $m[3];
        if (strtoupper($m[2]) === 'B') {
            $bytes = base64_decode($payload, true);
            if ($bytes === false || base64_encode($bytes) !== $payload) {
                throw new InvalidSender('invalid-base64');
            }
        } else {
            if (!preg_match('/^(?:[a-z0-9!*+\/_-]|=[0-9a-f]{2})+$/iD', $payload)) {
                throw new InvalidSender('invalid-q-word');
            }
            $bytes = quoted_printable_decode(str_replace('_', ' ', $payload));
        }

        // No platform-specific iconv options, guessing or lossy conversions.
        $charset = match (strtoupper($m[1])) {
            'UTF-8', 'UTF8' => 'UTF-8',
            'US-ASCII', 'ASCII' => 'US-ASCII',
            'ISO-8859-1', 'ISO-8859-15', 'WINDOWS-1252' => strtoupper($m[1]),
            default => throw new InvalidSender('unsupported-charset'),
        };
        if (!function_exists('iconv')) {
            throw new InvalidSender('iconv-required');
        }
        $decoded = @iconv($charset, 'UTF-8', $bytes);
        if ($decoded === false || $decoded === '' || @iconv('UTF-8', $charset, $decoded) !== $bytes) {
            throw new InvalidSender('invalid-charset-data');
        }
        return $decoded;
    }
}
