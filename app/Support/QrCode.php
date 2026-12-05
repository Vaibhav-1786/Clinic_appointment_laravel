<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Minimal, dependency-free QR Code (Model 2) encoder: byte mode, error-correction level M, versions 1-10 (up to 213 bytes).
 * Enough for a public profile URL. No third-party package is needed (none is installed, and none may be added).
 * Output is an inline-able, scalable SVG.
 */
final class QrCode
{
    public const MAX_BYTES = 213;

    /** version => [ec codewords per block, [data codewords of each block]] for level M */
    private const BLOCKS = [
        1 => [10, [16]], 2 => [16, [28]], 3 => [26, [44]], 4 => [18, [32, 32]], 5 => [24, [43, 43]],
        6 => [16, [27, 27, 27, 27]], 7 => [18, [31, 31, 31, 31]], 8 => [22, [38, 38, 39, 39]],
        9 => [22, [36, 36, 36, 37, 37]], 10 => [26, [43, 43, 43, 43, 44]],
    ];

    private const ALIGN = [1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30], 6 => [6, 34], 7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50]];

    /** @var list<list<bool>> */
    private array $m = [];

    /** @var list<list<bool>> */
    private array $fn = [];

    private int $size;

    private function __construct(private readonly int $version) {}

    /** @return list<list<bool>> the module matrix (true = dark), without quiet zone */
    public static function matrix(string $text): array
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        $n = count($bytes);
        if ($n === 0 || $n > self::MAX_BYTES) {
            throw new InvalidArgumentException('QR payload must be 1-'.self::MAX_BYTES.' bytes.');
        }
        $version = 1;
        for (; $version <= 10; $version++) {
            $cap = array_sum(self::BLOCKS[$version][1]);
            $header = $version <= 9 ? 12 : 20;
            if ($n * 8 + $header <= $cap * 8) {
                break;
            }
        }
        $q = new self($version);

        return $q->build($bytes);
    }

    public static function svg(string $text, int $quiet = 4, string $dark = '#000000', string $light = '#ffffff', string $title = 'QR code'): string
    {
        $m = self::matrix($text);
        $s = count($m);
        $d = '';
        foreach ($m as $y => $row) {
            foreach ($row as $x => $on) {
                if ($on) {
                    $d .= 'M'.($x + $quiet).' '.($y + $quiet).'h1v1h-1z';
                }
            }
        }
        $t = $s + 2 * $quiet;

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$t.' '.$t.'" width="'.($t * 6).'" height="'.($t * 6).'" role="img" aria-label="'.htmlspecialchars($title, ENT_QUOTES).'" shape-rendering="crispEdges">'
            .'<title>'.htmlspecialchars($title, ENT_QUOTES).'</title><rect width="'.$t.'" height="'.$t.'" fill="'.$light.'"/><path d="'.$d.'" fill="'.$dark.'"/></svg>';
    }

    /** @param list<int> $data */
    private function build(array $data): array
    {
        $this->size = $this->version * 4 + 17;
        $this->m = array_fill(0, $this->size, array_fill(0, $this->size, false));
        $this->fn = $this->m;
        $this->drawFunctionPatterns();
        $codewords = $this->interleave($this->dataCodewords($data));
        $this->drawCodewords($codewords);

        $best = -1;
        $bestPenalty = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $this->applyMask($mask);
            $this->drawFormatBits($mask);
            $p = $this->penalty();
            if ($p < $bestPenalty) {
                $bestPenalty = $p;
                $best = $mask;
            }
            $this->applyMask($mask);   // undo (XOR)
        }
        $this->applyMask($best);
        $this->drawFormatBits($best);

        return $this->m;
    }

    /** @param list<int> $bytes @return list<int> */
    private function dataCodewords(array $bytes): array
    {
        $capacity = array_sum(self::BLOCKS[$this->version][1]);
        $bits = [];
        $put = function (int $val, int $len) use (&$bits) {
            for ($i = $len - 1; $i >= 0; $i--) {
                $bits[] = ($val >> $i) & 1;
            }
        };
        $put(0b0100, 4);
        $put(count($bytes), $this->version <= 9 ? 8 : 16);
        foreach ($bytes as $b) {
            $put($b, 8);
        }
        $put(0, min(4, $capacity * 8 - count($bits)));
        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }
        $out = [];
        for ($i = 0; $i < count($bits); $i += 8) {
            $v = 0;
            for ($j = 0; $j < 8; $j++) {
                $v = ($v << 1) | $bits[$i + $j];
            }
            $out[] = $v;
        }
        for ($pad = 0xEC; count($out) < $capacity; $pad ^= 0xEC ^ 0x11) {
            $out[] = $pad;
        }

        return $out;
    }

    /** @param list<int> $data @return list<int> */
    private function interleave(array $data): array
    {
        [$eccLen, $lens] = self::BLOCKS[$this->version];
        $divisor = $this->rsDivisor($eccLen);
        $blocks = [];
        $ecc = [];
        $k = 0;
        foreach ($lens as $len) {
            $chunk = array_slice($data, $k, $len);
            $k += $len;
            $blocks[] = $chunk;
            $ecc[] = $this->rsRemainder($chunk, $divisor);
        }
        $out = [];
        for ($i = 0, $max = max($lens); $i < $max; $i++) {
            foreach ($blocks as $b) {
                if ($i < count($b)) {
                    $out[] = $b[$i];
                }
            }
        }
        for ($i = 0; $i < $eccLen; $i++) {
            foreach ($ecc as $e) {
                $out[] = $e[$i];
            }
        }

        return $out;
    }

    private function gfMul(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }

        return $z & 0xFF;
    }

    /** @return list<int> */
    private function rsDivisor(int $degree): array
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = $this->gfMul($result[$j], $root);
                if ($j + 1 < $degree) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
            $root = $this->gfMul($root, 2);
        }

        return $result;
    }

    /** @param list<int> $data @param list<int> $divisor @return list<int> */
    private function rsRemainder(array $data, array $divisor): array
    {
        $result = array_fill(0, count($divisor), 0);
        foreach ($data as $b) {
            $factor = $b ^ array_shift($result);
            $result[] = 0;
            foreach ($divisor as $i => $coef) {
                $result[$i] ^= $this->gfMul($coef, $factor);
            }
        }

        return $result;
    }

    private function set(int $x, int $y, bool $dark): void
    {
        $this->m[$y][$x] = $dark;
        $this->fn[$y][$x] = true;
    }

    private function drawFunctionPatterns(): void
    {
        for ($i = 0; $i < $this->size; $i++) {
            $this->set(6, $i, $i % 2 === 0);
            $this->set($i, 6, $i % 2 === 0);
        }
        $this->finder(3, 3);
        $this->finder($this->size - 4, 3);
        $this->finder(3, $this->size - 4);
        $pos = self::ALIGN[$this->version];
        $n = count($pos);
        for ($i = 0; $i < $n; $i++) {
            for ($j = 0; $j < $n; $j++) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $n - 1) || ($i === $n - 1 && $j === 0)) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $this->set($pos[$i] + $dx, $pos[$j] + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }
        $this->drawFormatBits(0);
        $this->drawVersion();
    }

    private function finder(int $cx, int $cy): void
    {
        for ($dy = -4; $dy <= 4; $dy++) {
            for ($dx = -4; $dx <= 4; $dx++) {
                $dist = max(abs($dx), abs($dy));
                $x = $cx + $dx;
                $y = $cy + $dy;
                if ($x >= 0 && $x < $this->size && $y >= 0 && $y < $this->size) {
                    $this->set($x, $y, $dist !== 2 && $dist !== 4);
                }
            }
        }
    }

    private function drawFormatBits(int $mask): void
    {
        $data = (0 << 3) | $mask;            // level M = 00
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;
        $bit = fn (int $i): bool => (($bits >> $i) & 1) !== 0;
        for ($i = 0; $i <= 5; $i++) {
            $this->set(8, $i, $bit($i));
        }
        $this->set(8, 7, $bit(6));
        $this->set(8, 8, $bit(7));
        $this->set(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) {
            $this->set(14 - $i, 8, $bit($i));
        }
        for ($i = 0; $i < 8; $i++) {
            $this->set($this->size - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->set(8, $this->size - 15 + $i, $bit($i));
        }
        $this->set(8, $this->size - 8, true);
    }

    private function drawVersion(): void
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
            $on = (($bits >> $i) & 1) !== 0;
            $a = $this->size - 11 + $i % 3;
            $b = intdiv($i, 3);
            $this->set($a, $b, $on);
            $this->set($b, $a, $on);
        }
    }

    /** @param list<int> $data */
    private function drawCodewords(array $data): void
    {
        $i = 0;
        $total = count($data) * 8;
        for ($right = $this->size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $this->size; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $upward = (($right + 1) & 2) === 0;
                    $y = $upward ? $this->size - 1 - $vert : $vert;
                    if (! $this->fn[$y][$x] && $i < $total) {
                        $this->m[$y][$x] = (($data[$i >> 3] >> (7 - ($i & 7))) & 1) !== 0;
                        $i++;
                    }
                }
            }
        }
    }

    private function applyMask(int $mask): void
    {
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                $inv = match ($mask) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => $x * $y % 2 + $x * $y % 3 === 0,
                    6 => ($x * $y % 2 + $x * $y % 3) % 2 === 0,
                    default => (($x + $y) % 2 + $x * $y % 3) % 2 === 0,
                };
                if ($inv && ! $this->fn[$y][$x]) {
                    $this->m[$y][$x] = ! $this->m[$y][$x];
                }
            }
        }
    }

    private function penalty(): int
    {
        $s = $this->size;
        $p = 0;
        $lines = [];
        for ($y = 0; $y < $s; $y++) {
            $lines[] = $this->m[$y];
        }
        for ($x = 0; $x < $s; $x++) {
            $col = [];
            for ($y = 0; $y < $s; $y++) {
                $col[] = $this->m[$y][$x];
            }
            $lines[] = $col;
        }
        foreach ($lines as $line) {
            $run = 1;
            for ($i = 1; $i <= $s; $i++) {
                if ($i < $s && $line[$i] === $line[$i - 1]) {
                    $run++;
                } else {
                    if ($run >= 5) {
                        $p += 3 + ($run - 5);
                    }
                    $run = 1;
                }
            }
            $str = implode('', array_map(fn ($b) => $b ? '1' : '0', $line));
            $p += 40 * (substr_count($str, '10111010000') + substr_count($str, '00001011101'));
        }
        for ($y = 0; $y < $s - 1; $y++) {
            for ($x = 0; $x < $s - 1; $x++) {
                $c = $this->m[$y][$x];
                if ($c === $this->m[$y][$x + 1] && $c === $this->m[$y + 1][$x] && $c === $this->m[$y + 1][$x + 1]) {
                    $p += 3;
                }
            }
        }
        $dark = 0;
        foreach ($this->m as $row) {
            $dark += count(array_filter($row));
        }
        $total = $s * $s;
        $p += (int) (ceil(abs($dark * 20 - $total * 10) / $total) - 1) * 10;

        return $p;
    }
}
