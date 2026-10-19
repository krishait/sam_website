<?php
declare(strict_types=1);

namespace Sam\Security;

/**
 * Minimal QR code generator (byte mode, error correction M, versions 1-10 = up to 213 bytes),
 * rendered as SVG. Used for the authenticator setup, so the TOTP secret never leaves the
 * server (the old site sent it to api.qrserver.com to draw the picture).
 *
 * Follows the structure of Project Nayuki's reference implementation.
 */
final class Qr
{
    /** version => [total codewords, ec codewords per block, number of blocks] for level M */
    private const TABLE = [
        1 => [26, 10, 1], 2 => [44, 16, 1], 3 => [70, 26, 1], 4 => [100, 18, 2], 5 => [134, 24, 2],
        6 => [172, 16, 4], 7 => [196, 18, 4], 8 => [242, 22, 4], 9 => [292, 22, 5], 10 => [346, 26, 5],
    ];
    private const ALIGN = [
        1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30],
        6 => [6, 34], 7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50],
    ];

    private int $size;
    /** @var array<int, array<int, bool>> */
    private array $modules = [];
    /** @var array<int, array<int, bool>> */
    private array $isFunction = [];

    private function __construct(private readonly int $version)
    {
        $this->size = $version * 4 + 17;
        $row = array_fill(0, $this->size, false);
        $this->modules = array_fill(0, $this->size, $row);
        $this->isFunction = array_fill(0, $this->size, $row);
    }

    public static function svg(string $text, int $pixelsPerModule = 6): string
    {
        $qr = self::encode($text);
        $border = 4;
        $dim = $qr->size + $border * 2;
        $path = '';
        for ($y = 0; $y < $qr->size; $y++) {
            for ($x = 0; $x < $qr->size; $x++) {
                if ($qr->modules[$y][$x]) {
                    $path .= 'M' . ($x + $border) . ',' . ($y + $border) . 'h1v1h-1z';
                }
            }
        }
        $px = $dim * $pixelsPerModule;
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $dim . ' ' . $dim . '" width="' . $px . '" height="' . $px
            . '" shape-rendering="crispEdges" role="img" aria-label="QR code">'
            . '<rect width="100%" height="100%" fill="#fff"/><path d="' . $path . '" fill="#000"/></svg>';
    }

    private static function encode(string $text): self
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        $n = count($bytes);
        foreach (self::TABLE as $version => [$total, $ecLen, $blocks]) {
            $capacityBits = ($total - $ecLen * $blocks) * 8;
            $countBits = $version < 10 ? 8 : 16;
            $needed = 4 + $countBits + 8 * $n;
            if ($needed <= $capacityBits) {
                $bits = [];
                self::appendBits($bits, 0b0100, 4);
                self::appendBits($bits, $n, $countBits);
                foreach ($bytes as $b) {
                    self::appendBits($bits, $b, 8);
                }
                self::appendBits($bits, 0, min(4, $capacityBits - count($bits)));
                self::appendBits($bits, 0, (8 - count($bits) % 8) % 8);
                for ($pad = 0xEC; count($bits) < $capacityBits; $pad ^= 0xEC ^ 0x11) {
                    self::appendBits($bits, $pad, 8);
                }
                $data = [];
                foreach (array_chunk($bits, 8) as $chunk) {
                    $data[] = (int) bindec(implode('', $chunk));
                }
                $qr = new self($version);
                $qr->build(self::addEcc($data, $version));
                return $qr;
            }
        }
        throw new \LengthException('Text too long for a QR code');
    }

    private function build(array $codewords): void
    {
        // Function patterns
        for ($i = 0; $i < $this->size; $i++) {
            $this->setFunction(6, $i, $i % 2 === 0);
            $this->setFunction($i, 6, $i % 2 === 0);
        }
        $this->finder(3, 3);
        $this->finder($this->size - 4, 3);
        $this->finder(3, $this->size - 4);
        $pos = self::ALIGN[$this->version];
        $last = count($pos) - 1;
        foreach ($pos as $i => $px) {
            foreach ($pos as $j => $py) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $last) || ($i === $last && $j === 0)) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $this->setFunction($px + $dx, $py + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }
        $this->formatBits(0); // reserve the area, real bits come after masking
        $this->versionBits();

        // Data, zigzag from the bottom-right corner
        $i = 0;
        $totalBits = count($codewords) * 8;
        for ($right = $this->size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $this->size; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $upward = (($right + 1) & 2) === 0;
                    $y = $upward ? $this->size - 1 - $vert : $vert;
                    if (!$this->isFunction[$y][$x] && $i < $totalBits) {
                        $this->modules[$y][$x] = (($codewords[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }

        // Pick the mask with the lowest penalty
        $best = 0;
        $bestScore = PHP_INT_MAX;
        for ($m = 0; $m < 8; $m++) {
            $this->applyMask($m);
            $this->formatBits($m);
            $score = $this->penalty();
            if ($score < $bestScore) {
                $best = $m;
                $bestScore = $score;
            }
            $this->applyMask($m); // XOR again = undo
        }
        $this->applyMask($best);
        $this->formatBits($best);
    }

    private function finder(int $cx, int $cy): void
    {
        for ($dy = -4; $dy <= 4; $dy++) {
            for ($dx = -4; $dx <= 4; $dx++) {
                $x = $cx + $dx;
                $y = $cy + $dy;
                if ($x >= 0 && $x < $this->size && $y >= 0 && $y < $this->size) {
                    $d = max(abs($dx), abs($dy));
                    $this->setFunction($x, $y, $d !== 2 && $d !== 4);
                }
            }
        }
    }

    private function formatBits(int $mask): void
    {
        $data = (0 << 3) | $mask; // level M = 0b00
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;
        $bit = static fn (int $i): bool => (($bits >> $i) & 1) === 1;

        for ($i = 0; $i <= 5; $i++) {
            $this->setFunction(8, $i, $bit($i));
        }
        $this->setFunction(8, 7, $bit(6));
        $this->setFunction(8, 8, $bit(7));
        $this->setFunction(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) {
            $this->setFunction(14 - $i, 8, $bit($i));
        }
        for ($i = 0; $i < 8; $i++) {
            $this->setFunction($this->size - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->setFunction(8, $this->size - 15 + $i, $bit($i));
        }
        $this->setFunction(8, $this->size - 8, true); // always-dark module
    }

    private function versionBits(): void
    {
        if ($this->version < 7) {
            return;
        }
        $rem = $this->version;
        for ($i = 0; $i < 12; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
        }
        $bits = ($this->version << 12) | $rem;
        for ($i = 0; $i < 18; $i++) {
            $on = (($bits >> $i) & 1) === 1;
            $a = $this->size - 11 + $i % 3;
            $b = intdiv($i, 3);
            $this->setFunction($a, $b, $on);
            $this->setFunction($b, $a, $on);
        }
    }

    private function applyMask(int $mask): void
    {
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                if ($this->isFunction[$y][$x]) {
                    continue;
                }
                $invert = match ($mask) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => ($x * $y) % 2 + ($x * $y) % 3 === 0,
                    6 => (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0,
                    default => ((($x + $y) % 2) + ($x * $y) % 3) % 2 === 0,
                };
                if ($invert) {
                    $this->modules[$y][$x] = !$this->modules[$y][$x];
                }
            }
        }
    }

    /** Standard penalty rules; only used to choose a nicer mask, any mask is a valid code. */
    private function penalty(): int
    {
        $score = 0;
        $s = $this->size;
        $dark = 0;
        $finderA = [true, false, true, true, true, false, true, false, false, false, false];
        $finderB = array_reverse($finderA);
        for ($pass = 0; $pass < 2; $pass++) {
            for ($a = 0; $a < $s; $a++) {
                $line = [];
                for ($b = 0; $b < $s; $b++) {
                    $line[] = $pass === 0 ? $this->modules[$a][$b] : $this->modules[$b][$a];
                }
                $run = 1;
                for ($b = 1; $b <= $s; $b++) {
                    if ($b < $s && $line[$b] === $line[$b - 1]) {
                        $run++;
                    } else {
                        if ($run >= 5) {
                            $score += 3 + $run - 5;
                        }
                        $run = 1;
                    }
                }
                for ($b = 0; $b + 11 <= $s; $b++) {
                    $slice = array_slice($line, $b, 11);
                    if ($slice === $finderA || $slice === $finderB) {
                        $score += 40;
                    }
                }
            }
        }
        for ($y = 0; $y < $s; $y++) {
            for ($x = 0; $x < $s; $x++) {
                $c = $this->modules[$y][$x];
                if ($c) {
                    $dark++;
                }
                if ($x < $s - 1 && $y < $s - 1 && $c === $this->modules[$y][$x + 1]
                    && $c === $this->modules[$y + 1][$x] && $c === $this->modules[$y + 1][$x + 1]) {
                    $score += 3;
                }
            }
        }
        $total = $s * $s;
        $score += intdiv(abs($dark * 20 - $total * 10), $total) * 10;
        return $score;
    }

    private function setFunction(int $x, int $y, bool $dark): void
    {
        $this->modules[$y][$x] = $dark;
        $this->isFunction[$y][$x] = true;
    }

    /** @return list<int> data + Reed-Solomon codewords, interleaved */
    private static function addEcc(array $data, int $version): array
    {
        [$total, $ecLen, $numBlocks] = self::TABLE[$version];
        $numShort = $numBlocks - $total % $numBlocks;
        $shortLen = intdiv($total, $numBlocks);
        $divisor = self::rsDivisor($ecLen);

        $blocks = [];
        $k = 0;
        for ($i = 0; $i < $numBlocks; $i++) {
            $len = $shortLen - $ecLen + ($i < $numShort ? 0 : 1);
            $dat = array_slice($data, $k, $len);
            $k += $len;
            $blocks[] = [$dat, self::rsRemainder($dat, $divisor)];
        }

        $out = [];
        $maxData = $shortLen - $ecLen + 1;
        for ($i = 0; $i < $maxData; $i++) {
            foreach ($blocks as [$dat]) {
                if ($i < count($dat)) {
                    $out[] = $dat[$i];
                }
            }
        }
        for ($i = 0; $i < $ecLen; $i++) {
            foreach ($blocks as [, $ecc]) {
                $out[] = $ecc[$i];
            }
        }
        return $out;
    }

    private static function rsDivisor(int $degree): array
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = self::gfMul($result[$j], $root);
                if ($j + 1 < $degree) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
            $root = self::gfMul($root, 0x02);
        }
        return $result;
    }

    private static function rsRemainder(array $data, array $divisor): array
    {
        $result = array_fill(0, count($divisor), 0);
        foreach ($data as $b) {
            $factor = $b ^ array_shift($result);
            $result[] = 0;
            foreach ($divisor as $i => $coef) {
                $result[$i] ^= self::gfMul($coef, $factor);
            }
        }
        return $result;
    }

    private static function gfMul(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z & 0xFF;
    }

    private static function appendBits(array &$bits, int $value, int $len): void
    {
        for ($i = $len - 1; $i >= 0; $i--) {
            $bits[] = ($value >> $i) & 1;
        }
    }
}
