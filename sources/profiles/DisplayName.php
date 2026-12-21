<?php
declare(strict_types=1);

namespace Roundup\Profiles;

final class DisplayName
{
    /** @param list<string> $words Already separated from the actual mailbox. */
    public static function decode(array $words): string
    {
        $name = '';
        $previousEncoded = false;
        foreach ($words as $word) {
            $encoded = str_contains($word, '=?');
            if ($encoded) {
                $part = self::encodedWord($word);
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

    private static function encodedWord(string $word): string
    {
        if (strlen($word) > 75 || !preg_match('/^=\?([A-Za-z0-9._-]+)\?([BQ])\?([^?]+)\?=$/iD', $word, $m)) {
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
