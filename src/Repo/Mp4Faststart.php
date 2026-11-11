<?php
declare(strict_types=1);

namespace Sam\Repo;

/**
 * "Faststart" for MP4 without ffmpeg: puts the index box (moov) in front of the media data (mdat), so a browser can
 * start playing after the first bytes instead of fetching the end of the file first. Lossless: only the box order
 * changes and the chunk offsets in stco / co64 are shifted by the moov size. A file already in that order is copied.
 */
final class Mp4Faststart
{
    private const CONTAINERS = ['moov', 'trak', 'mdia', 'minf', 'stbl', 'edts', 'mvex', 'dinf'];

    public static function copy(string $src, string $dest): bool
    {
        $in = @fopen($src, 'rb');
        if ($in === false) {
            return false;
        }
        $size = (int) filesize($src);
        $top = self::boxes($in, 0, $size);
        $moov = null;
        $mdatPos = null;
        foreach ($top as $b) {
            if ($b['type'] === 'moov') {
                $moov = $b;
            } elseif ($b['type'] === 'mdat' && $mdatPos === null) {
                $mdatPos = $b['pos'];
            }
        }
        if ($moov === null || $mdatPos === null || $moov['pos'] < $mdatPos) {
            fclose($in);
            return @copy($src, $dest); // nothing to move (or not an MP4 we understand)
        }
        fseek($in, $moov['pos']);
        $moovData = (string) fread($in, $moov['size']);
        if (strlen($moovData) !== $moov['size'] || !self::shift($moovData, 0, strlen($moovData), $moov['size'])) {
            fclose($in);
            return false;
        }
        $out = @fopen($dest, 'wb');
        if ($out === false) {
            fclose($in);
            return false;
        }
        // ftyp (and anything before the first mdat) first, then moov, then the rest without the old moov.
        $written = false;
        foreach ($top as $b) {
            if ($b['type'] === 'moov') {
                continue;
            }
            if (!$written && $b['pos'] >= $mdatPos) {
                fwrite($out, $moovData);
                $written = true;
            }
            fseek($in, $b['pos']);
            stream_copy_to_stream($in, $out, $b['size']);
        }
        fclose($in);
        fclose($out);
        return filesize($dest) === $size;
    }

    /** @return list<array{type: string, pos: int, size: int, hdr: int}> */
    private static function boxes($fh, int $start, int $end): array
    {
        $out = [];
        $pos = $start;
        while ($pos + 8 <= $end) {
            fseek($fh, $pos);
            $h = (string) fread($fh, 16);
            if (strlen($h) < 8) {
                break;
            }
            $size = unpack('N', $h)[1];
            $hdr = 8;
            if ($size === 1) {
                $size = unpack('J', substr($h, 8, 8))[1];
                $hdr = 16;
            } elseif ($size === 0) {
                $size = $end - $pos;
            }
            if ($size < 8) {
                break;
            }
            $out[] = ['type' => substr($h, 4, 4), 'pos' => $pos, 'size' => $size, 'hdr' => $hdr];
            $pos += $size;
        }
        return $out;
    }

    /** Adds $delta to every stco / co64 entry inside $data[$start, $end). */
    private static function shift(string &$data, int $start, int $end, int $delta): bool
    {
        $pos = $start;
        while ($pos + 8 <= $end) {
            $size = unpack('N', $data, $pos)[1];
            $type = substr($data, $pos + 4, 4);
            $hdr = 8;
            if ($size === 1) {
                $size = unpack('J', $data, $pos + 8)[1];
                $hdr = 16;
            }
            if ($size < 8 || $pos + $size > $end) {
                return false;
            }
            if ($type === 'moov' || in_array($type, self::CONTAINERS, true)) {
                if (!self::shift($data, $pos + $hdr, $pos + $size, $delta)) {
                    return false;
                }
            } elseif ($type === 'stco' || $type === 'co64') {
                $n = unpack('N', $data, $pos + $hdr + 4)[1];
                $w = $type === 'stco' ? 4 : 8;
                for ($i = 0, $p = $pos + $hdr + 8; $i < $n; $i++, $p += $w) {
                    if ($type === 'stco') {
                        $v = unpack('N', $data, $p)[1] + $delta;
                        if ($v > 0xFFFFFFFF) {
                            return false;
                        }
                        $data = substr_replace($data, pack('N', $v), $p, 4);
                    } else {
                        $data = substr_replace($data, pack('J', unpack('J', $data, $p)[1] + $delta), $p, 8);
                    }
                }
            }
            $pos += $size;
        }
        return true;
    }
}
