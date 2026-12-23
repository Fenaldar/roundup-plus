<?php
declare(strict_types=1);

namespace Roundup\Benchmark;

use ZipArchive;

// Only fixed diagnostic codes cross the CLI boundary.
final class Failure extends \RuntimeException {}

function demand(bool $ok, string $code): void
{
    if (!$ok) {
        throw new Failure($code);
    }
}

function privatePath(string $path, bool $directory): string
{
    demand(str_starts_with($path, '/') && realpath($path) === $path, 'canonical-absolute-path-required');
    $stat = lstat($path);
    demand($stat && ($stat['mode'] & 0170777) === ($directory ? 0040700 : 0100600)
        && ($directory || $stat['nlink'] === 1), 'private-permissions-required');
    for ($parent = $directory ? $path : dirname($path); $parent !== '/'; $parent = dirname($parent)) {
        demand(!@file_exists("$parent/.git") && $parent !== dirname(__DIR__, 2), 'outside-checkout-required');
    }
    return $path;
}

final class Samples
{
    private const COUNT = 2000;
    private const MESSAGE = 33554432;
    private const TOTAL = 536870912;
    private const ARCHIVE = 268435456;
    private const HEADER = 262144;

    public static function read(string $path, bool $zipDirectory = false, bool $identify = false, bool $content = false): \Generator
    {
        demand(str_starts_with($path, '/'), 'local-input-required');
        $members = $expanded = 0;
        if (is_dir($path)) {
            privatePath($path, true);
            $files = [];
            $archives = [];
            $total = 0;
            foreach (new \FilesystemIterator($path) as $entry) {
                if ($zipDirectory && strtolower($entry->getExtension()) === 'zip') {
                    demand(count($archives) < 64, 'archive-count');
                    $archives[] = privatePath($entry->getPathname(), false);
                    continue;
                }
                if (strtolower($entry->getExtension()) !== 'eml') {
                    continue;
                }
                $file = privatePath($entry->getPathname(), false);
                $size = filesize($file);
                demand($size <= self::MESSAGE && ($total += $size) <= self::TOTAL
                    && count($files) < self::COUNT, 'dataset-limit');
                $files[$file] = $size;
            }
            if ($archives) {
                demand(!$files, 'mixed-eml-and-zip');
                sort($archives, SORT_STRING);
                foreach ($archives as $archive) {
                    $found = false;
                    foreach (self::archive($archive, $members, $expanded, $identify, $content) as $entry => $header) {
                        $found = true;
                        yield basename($archive) . '/' . $entry => $header;
                    }
                    demand($found, 'empty-archive');
                }
                return;
            }
            ksort($files, SORT_STRING);
            foreach ($files as $file => $size) {
                $stream = fopen($file, 'rb');
                try {
                    $stat = fstat($stream);
                    $before = lstat($file);
                    demand($stat['ino'] === $before['ino'] && $stat['dev'] === $before['dev']
                        && $stat['size'] === $size, 'changed-input');
                    yield basename($file) => self::header($stream, $size, null, $identify, $content);
                } finally {
                    fclose($stream);
                }
            }
        } else {
            yield from self::archive(privatePath($path, false), $members, $expanded, $identify, $content);
        }
    }

    private static function archive(string $path, int &$members, int &$total, bool $identify, bool $content): \Generator
    {
        demand(class_exists(ZipArchive::class), 'zip-extension-required');
        $length = filesize($path);
        demand($length >= 22 && $length <= self::ARCHIVE, 'zip-size');
        // Bound central directory work before constructing libzip's entry table.
        // Accept ordinary, single-volume ZIPs only. ZIP64 is unnecessary at these limits.
        $tail = file_get_contents($path, false, null, -min($length, 65557));
        $offset = strrpos($tail, "PK\x05\x06");
        demand($offset !== false && strlen($tail) - $offset >= 22, 'zip-directory');
        $end = unpack('vdisk/vstart/vlocal/vcount/Vbytes/Vposition/vcomment', $tail, $offset + 4);
        demand(!$end['disk'] && !$end['start'] && $end['local'] === $end['count']
            && $end['count'] <= self::COUNT && $end['bytes'] <= 4194304
            && $end['position'] + $end['bytes'] + 22 + $end['comment'] === $length
            && strlen($tail) - $offset === 22 + $end['comment'], 'zip-directory');

        $zip = new ZipArchive();
        demand($zip->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS) === true, 'invalid-zip');
        try {
            demand($zip->numFiles === $end['count'], 'zip-count');
            demand(($members += $end['count']) <= self::COUNT, 'dataset-limit');
            $files = [];
            for ($i = 0; $i < $zip->numFiles; ++$i) {
                $info = $zip->statIndex($i);
                demand($info !== false && $zip->getExternalAttributesIndex($i, $os, $attr), 'zip-metadata');
                $name = $info['name'];
                $dir = str_ends_with($name, '/');
                demand(strlen($name) <= 512 && !str_contains($name, '\\')
                    && !preg_match('~[:\x00-\x1f\x7f]|^/|//|(?:^|/)\.{1,2}(?:/|$)~', $name)
                    && ($os !== ZipArchive::OPSYS_UNIX
                        || in_array(($attr >> 16) & 0170000, [0, $dir ? 0040000 : 0100000], true)),
                    'unsafe-zip-entry');
                $size = $info['size'];
                demand($size >= 0 && $size <= self::MESSAGE && ($total += $size) <= self::TOTAL
                    && $size <= 200 * max(1, $info['comp_size'])
                    && in_array($info['comp_method'], [ZipArchive::CM_STORE, ZipArchive::CM_DEFLATE], true)
                    && ($info['encryption_method'] ?? -1) === ZipArchive::EM_NONE, 'zip-entry-limit');
                if ($dir || !str_ends_with(strtolower($name), '.eml')) {
                    continue;
                }
                demand(!isset($files[$name]), 'duplicate-zip-entry');
                $files[$name] = [$i, $size, $info['crc']];
            }
            ksort($files, SORT_STRING);
            foreach ($files as $name => [$i, $size, $crc]) {
                $stream = $zip->getStreamIndex($i);
                demand(is_resource($stream), 'zip-stream');
                try {
                    yield $name => self::header($stream, $size, $crc, $identify, $content);
                } finally {
                    fclose($stream);
                }
            }
        } finally {
            $zip->close();
        }
    }

    // Only explicit content runs retain a bounded message. All ZIP bodies pass
    // through length and CRC checks without extraction.
    private static function header($stream, int $size, ?int $crc, bool $identify, bool $content): array
    {
        $message = $content && $size <= 4194304 ? '' : null;
        $prefix = '';
        $header = null;
        $read = 0;
        $hash = hash_init('crc32b');
        $identity = $identify ? hash_init('sha256') : null;
        while (!feof($stream)) {
            $chunk = fread($stream, min(65536, $size - $read + 1));
            demand($chunk !== false && ($chunk !== '' || feof($stream)), 'input-read');
            if ($message !== null) {
                $message .= $chunk;
            }
            $read += strlen($chunk);
            demand($read <= $size, 'expanded-size');
            if ($identify) {
                hash_update($identity, $chunk);
            }
            if ($crc !== null) {
                hash_update($hash, $chunk);
            }
            if ($header === null) {
                $prefix .= $chunk;
                if (str_starts_with($prefix, "\r\n") || str_starts_with($prefix, "\n")) {
                    $header = '';
                } elseif (preg_match('/\r?\n\r?\n/', $prefix, $separator, PREG_OFFSET_CAPTURE)) {
                    $end = $separator[0][1] + strlen($separator[0][0]);
                    $header = $end <= self::HEADER ? substr($prefix, 0, $end) : '';
                } elseif (strlen($prefix) >= self::HEADER) {
                    $header = '';
                }
                if (!$content && !$identify && $crc === null && $header !== null) {
                    return [$header, null];
                }
            }
        }
        demand($read === $size && ($crc === null || hexdec(hash_final($hash)) === $crc), 'input-integrity');
        $result = [$header ?? '', $identify ? hash_final($identity) : null];
        return $content ? [...$result, $message] : $result;
    }
}
