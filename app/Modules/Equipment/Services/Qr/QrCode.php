<?php

declare(strict_types=1);

namespace App\Modules\Equipment\Services\Qr;

use InvalidArgumentException;

/**
 * QR Code byte mode, error correction M, versions 1–10.
 * Drawn entirely in process. Never calls a network service.
 */
final class QrCode
{
    /** @var array<int, array{0: int, 1: int, 2: int}> data codewords, ecc per block, blocks */
    private const VERSION = [
        1 => [16, 10, 1],
        2 => [28, 16, 1],
        3 => [44, 26, 1],
        4 => [64, 18, 2],
        5 => [86, 24, 2],
        6 => [108, 16, 4],
        7 => [124, 18, 4],
        8 => [154, 22, 4],
        9 => [182, 22, 5],
        10 => [216, 26, 5],
    ];

    /** @var array<int, list<int>> */
    private const ALIGN = [
        1 => [],
        2 => [6, 18],
        3 => [6, 22],
        4 => [6, 26],
        5 => [6, 30],
        6 => [6, 34],
        7 => [6, 22, 38],
        8 => [6, 24, 42],
        9 => [6, 26, 46],
        10 => [6, 28, 50],
    ];

    /** @var list<int> */
    private array $exp = [];

    /** @var array<int, int> */
    private array $log = [];

    public static function dataCodewords(string $text): array
    {
        $built = (new self())->prepare($text);

        return $built['data'];
    }

    /**
     * @return list<list<bool>>
     */
    public static function modules(string $text): array
    {
        return (new self())->prepare($text)['modules'];
    }

    public static function consistent(string $text): bool
    {
        $built = (new self())->prepare($text);

        return $built['codewords'] === $built['read'];
    }

    public static function eccIsValid(string $text): bool
    {
        return (new self())->prepare($text)['ecc_ok'];
    }

    /**
     * @return array{width: int, height: int, pixels: string}
     */
    public static function gray(string $text, int $scale = 4, int $border = 4): array
    {
        $modules = self::modules($text);
        $scale = max(1, $scale);
        $border = max(0, $border);
        $n = count($modules);
        $size = ($n + $border * 2) * $scale;
        $pixels = '';
        for ($y = 0; $y < $size; $y++) {
            $my = intdiv($y, $scale) - $border;
            for ($x = 0; $x < $size; $x++) {
                $mx = intdiv($x, $scale) - $border;
                $dark = $mx >= 0 && $my >= 0 && $mx < $n && $my < $n && $modules[$my][$mx];
                $pixels .= $dark ? "\x00" : "\xff";
            }
        }

        return ['width' => $size, 'height' => $size, 'pixels' => $pixels];
    }

    public static function png(string $text, int $scale = 6, int $border = 4): string
    {
        $image = self::gray($text, $scale, $border);
        $raw = '';
        $width = $image['width'];
        for ($y = 0; $y < $image['height']; $y++) {
            $raw .= "\x00" . substr($image['pixels'], $y * $width, $width);
        }
        $ihdr = pack('NN', $image['width'], $image['height']) . chr(8) . chr(0) . chr(0) . chr(0) . chr(0);

        return "\x89PNG\r\n\x1a\n"
            . self::chunk('IHDR', $ihdr)
            . self::chunk('IDAT', gzcompress($raw, 9))
            . self::chunk('IEND', '');
    }

    private function __construct()
    {
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            $this->exp[$i] = $x;
            $this->log[$x] = $i;
            $x <<= 1;
            if (($x & 0x100) !== 0) {
                $x ^= 0x11D;
            }
        }
        for ($i = 255; $i < 512; $i++) {
            $this->exp[$i] = $this->exp[$i - 255];
        }
    }

    /**
     * @return array{
     *   data: list<int>,
     *   codewords: list<int>,
     *   modules: list<list<bool>>,
     *   read: list<int>,
     *   ecc_ok: bool
     * }
     */
    private function prepare(string $text): array
    {
        if ($text === '') {
            throw new InvalidArgumentException('QR payload is empty');
        }
        $version = 0;
        $data = [];
        foreach (self::VERSION as $candidate => $spec) {
            $encoded = $this->encodeBytes($text, $candidate, $spec[0]);
            if ($encoded !== null) {
                $version = $candidate;
                $data = $encoded;
                break;
            }
        }
        if ($version === 0) {
            throw new InvalidArgumentException('QR payload is too long');
        }

        [$eccPerBlock, $blocks] = [self::VERSION[$version][1], self::VERSION[$version][2]];
        $codewords = $this->interleave($data, $eccPerBlock, $blocks);
        $size = 21 + ($version - 1) * 4;
        [$base, $function] = $this->functionPattern($version, $size);

        $best = $base;
        $bestMask = 0;
        $bestScore = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $modules = $base;
            $this->paintFormat($modules, $size, $mask);
            $this->paintData($modules, $function, $size, $codewords, $mask);
            $score = $this->penalty($modules);
            if ($score < $bestScore) {
                $bestScore = $score;
                $best = $modules;
                $bestMask = $mask;
            }
        }

        $read = $this->readCodewords($best, $function, $size, $bestMask, count($codewords));

        return [
            'data' => $data,
            'codewords' => $codewords,
            'modules' => $best,
            'read' => $read,
            'ecc_ok' => $this->blocksHoldRoots($data, $eccPerBlock, $blocks),
        ];
    }

    /**
     * @return list<int>|null
     */
    private function encodeBytes(string $text, int $version, int $capacity): ?array
    {
        $countBits = $version <= 9 ? 8 : 16;
        $length = strlen($text);
        if ($length >= (1 << $countBits)) {
            return null;
        }
        $bits = '0100' . str_pad(decbin($length), $countBits, '0', STR_PAD_LEFT);
        for ($i = 0; $i < $length; $i++) {
            $bits .= str_pad(decbin(ord($text[$i])), 8, '0', STR_PAD_LEFT);
        }
        $capacityBits = $capacity * 8;
        if (strlen($bits) > $capacityBits) {
            return null;
        }
        $bits .= str_repeat('0', min(4, $capacityBits - strlen($bits)));
        if (strlen($bits) % 8 !== 0) {
            $bits .= str_repeat('0', 8 - (strlen($bits) % 8));
        }
        if (strlen($bits) > $capacityBits) {
            return null;
        }
        $bytes = [];
        $bitLength = strlen($bits);
        for ($i = 0; $i < $bitLength; $i += 8) {
            $bytes[] = bindec(substr($bits, $i, 8));
        }
        $pad = 0;
        while (count($bytes) < $capacity) {
            $bytes[] = ($pad % 2 === 0) ? 0xEC : 0x11;
            $pad++;
        }

        return $bytes;
    }

    /**
     * @param list<int> $data
     * @return list<int>
     */
    private function interleave(array $data, int $eccPerBlock, int $blocks): array
    {
        $shortLen = intdiv(count($data), $blocks);
        $shortCount = $blocks - (count($data) % $blocks);
        $offset = 0;
        $dataBlocks = [];
        $eccBlocks = [];
        for ($b = 0; $b < $blocks; $b++) {
            $len = $shortLen + ($b >= $shortCount ? 1 : 0);
            $block = array_slice($data, $offset, $len);
            $offset += $len;
            $dataBlocks[] = $block;
            $eccBlocks[] = $this->reedSolomon($block, $eccPerBlock);
        }
        $out = [];
        $max = $shortLen + 1;
        for ($i = 0; $i < $max; $i++) {
            foreach ($dataBlocks as $block) {
                if ($i < count($block)) {
                    $out[] = $block[$i];
                }
            }
        }
        for ($i = 0; $i < $eccPerBlock; $i++) {
            foreach ($eccBlocks as $block) {
                $out[] = $block[$i];
            }
        }

        return $out;
    }

    /**
     * @param list<int> $data
     */
    private function blocksHoldRoots(array $data, int $eccPerBlock, int $blocks): bool
    {
        $shortLen = intdiv(count($data), $blocks);
        $shortCount = $blocks - (count($data) % $blocks);
        $offset = 0;
        for ($b = 0; $b < $blocks; $b++) {
            $len = $shortLen + ($b >= $shortCount ? 1 : 0);
            $block = array_slice($data, $offset, $len);
            $offset += $len;
            $ecc = $this->reedSolomon($block, $eccPerBlock);
            $poly = array_merge($block, $ecc);
            for ($i = 0; $i < $eccPerBlock; $i++) {
                if ($this->evalPoly($poly, $this->exp[$i]) !== 0) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param list<int> $coeffs highest degree first
     */
    private function evalPoly(array $coeffs, int $x): int
    {
        $y = 0;
        foreach ($coeffs as $coef) {
            $y = $this->mul($y, $x) ^ $coef;
        }

        return $y;
    }

    /**
     * @param list<int> $data
     * @return list<int>
     */
    private function reedSolomon(array $data, int $eccLen): array
    {
        $gen = [1];
        for ($i = 0; $i < $eccLen; $i++) {
            $next = array_fill(0, count($gen) + 1, 0);
            foreach ($gen as $j => $coef) {
                $next[$j] ^= $coef;
                $next[$j + 1] ^= $this->mul($coef, $this->exp[$i]);
            }
            $gen = $next;
        }
        $result = array_merge($data, array_fill(0, $eccLen, 0));
        $dataLen = count($data);
        for ($i = 0; $i < $dataLen; $i++) {
            $factor = $result[$i];
            if ($factor === 0) {
                continue;
            }
            for ($j = 1; $j <= $eccLen; $j++) {
                $result[$i + $j] ^= $this->mul($gen[$j], $factor);
            }
        }

        return array_slice($result, $dataLen);
    }

    private function mul(int $a, int $b): int
    {
        if ($a === 0 || $b === 0) {
            return 0;
        }

        return $this->exp[$this->log[$a] + $this->log[$b]];
    }

    /**
     * @return array{0: list<list<bool>>, 1: list<list<bool>>}
     */
    private function functionPattern(int $version, int $size): array
    {
        $modules = [];
        $function = [];
        for ($y = 0; $y < $size; $y++) {
            $modules[$y] = array_fill(0, $size, false);
            $function[$y] = array_fill(0, $size, false);
        }
        $this->drawFinder($modules, $function, $size, 0, 0);
        $this->drawFinder($modules, $function, $size, $size - 7, 0);
        $this->drawFinder($modules, $function, $size, 0, $size - 7);
        foreach (self::ALIGN[$version] as $cy) {
            foreach (self::ALIGN[$version] as $cx) {
                if ($this->alignmentHitsFunction($function, $size, $cx, $cy)) {
                    continue;
                }
                $this->drawAlignment($modules, $function, $cx, $cy);
            }
        }
        for ($i = 8; $i < $size - 8; $i++) {
            $dark = $i % 2 === 0;
            if (!$function[6][$i]) {
                $modules[6][$i] = $dark;
                $function[6][$i] = true;
            }
            if (!$function[$i][6]) {
                $modules[$i][6] = $dark;
                $function[$i][6] = true;
            }
        }
        $modules[$size - 8][8] = true;
        $function[$size - 8][8] = true;
        foreach ($this->formatPositions($size) as [$x, $y]) {
            $function[$y][$x] = true;
        }
        if ($version >= 7) {
            $bits = $this->versionBits($version);
            for ($i = 0; $i < 18; $i++) {
                $on = (($bits >> $i) & 1) === 1;
                $a = $size - 11 + ($i % 3);
                $b = intdiv($i, 3);
                $modules[$b][$a] = $on;
                $function[$b][$a] = true;
                $modules[$a][$b] = $on;
                $function[$a][$b] = true;
            }
        }

        return [$modules, $function];
    }

    /**
     * @param list<list<bool>> $modules
     * @param list<list<bool>> $function
     */
    private function drawFinder(array &$modules, array &$function, int $size, int $x, int $y): void
    {
        for ($dy = -1; $dy <= 7; $dy++) {
            for ($dx = -1; $dx <= 7; $dx++) {
                $xx = $x + $dx;
                $yy = $y + $dy;
                if ($xx < 0 || $yy < 0 || $xx >= $size || $yy >= $size) {
                    continue;
                }
                $inside = $dx >= 0 && $dx <= 6 && $dy >= 0 && $dy <= 6;
                $dark = $inside && (
                    $dx === 0 || $dx === 6 || $dy === 0 || $dy === 6
                    || ($dx >= 2 && $dx <= 4 && $dy >= 2 && $dy <= 4)
                );
                $modules[$yy][$xx] = $dark;
                $function[$yy][$xx] = true;
            }
        }
    }

    /**
     * @param list<list<bool>> $function
     */
    private function alignmentHitsFunction(array $function, int $size, int $cx, int $cy): bool
    {
        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                $x = $cx + $dx;
                $y = $cy + $dy;
                if ($x < 0 || $y < 0 || $x >= $size || $y >= $size || $function[$y][$x]) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param list<list<bool>> $modules
     * @param list<list<bool>> $function
     */
    private function drawAlignment(array &$modules, array &$function, int $cx, int $cy): void
    {
        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                $dist = max(abs($dx), abs($dy));
                $modules[$cy + $dy][$cx + $dx] = $dist === 2 || $dist === 0;
                $function[$cy + $dy][$cx + $dx] = true;
            }
        }
    }

    /**
     * @return list<array{0: int, 1: int}>
     */
    private function formatPositions(int $size): array
    {
        $coords = [];
        for ($i = 0; $i <= 5; $i++) {
            $coords[] = [8, $i];
        }
        $coords[] = [8, 7];
        $coords[] = [8, 8];
        $coords[] = [7, 8];
        for ($i = 9; $i < 15; $i++) {
            $coords[] = [14 - $i, 8];
        }
        for ($i = 0; $i < 8; $i++) {
            $coords[] = [$size - 1 - $i, 8];
        }
        for ($i = 8; $i < 15; $i++) {
            $coords[] = [8, $size - 15 + $i];
        }

        return $coords;
    }

    /**
     * @param list<list<bool>> $modules
     */
    private function paintFormat(array &$modules, int $size, int $mask): void
    {
        $bits = $this->formatBits($mask);
        $coords = $this->formatPositions($size);
        foreach ($coords as $i => [$x, $y]) {
            $bitIndex = $i % 15;
            $modules[$y][$x] = (($bits >> $bitIndex) & 1) === 1;
        }
    }

    private function formatBits(int $mask): int
    {
        $data = (1 << 3) | $mask;
        $rem = $data << 10;
        for ($i = 14; $i >= 10; $i--) {
            if ((($rem >> $i) & 1) !== 0) {
                $rem ^= 0x537 << ($i - 10);
            }
        }

        return (($data << 10) | $rem) ^ 0x5412;
    }

    private function versionBits(int $version): int
    {
        $rem = $version << 12;
        for ($i = 17; $i >= 12; $i--) {
            if ((($rem >> $i) & 1) !== 0) {
                $rem ^= 0x1F25 << ($i - 12);
            }
        }

        return ($version << 12) | $rem;
    }

    /**
     * @param list<list<bool>> $modules
     * @param list<list<bool>> $function
     * @param list<int> $codewords
     */
    private function paintData(array &$modules, array $function, int $size, array $codewords, int $mask): void
    {
        $i = 0;
        $total = count($codewords) * 8;
        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            $upward = (($right + 1) & 2) === 0;
            for ($vert = 0; $vert < $size; $vert++) {
                $y = $upward ? $size - 1 - $vert : $vert;
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    if ($function[$y][$x]) {
                        continue;
                    }
                    $dark = false;
                    if ($i < $total) {
                        $byte = $codewords[intdiv($i, 8)];
                        $dark = (($byte >> (7 - ($i % 8))) & 1) === 1;
                        if ($this->maskBit($mask, $x, $y)) {
                            $dark = !$dark;
                        }
                        $i++;
                    }
                    $modules[$y][$x] = $dark;
                }
            }
        }
    }

    /**
     * @param list<list<bool>> $modules
     * @param list<list<bool>> $function
     * @return list<int>
     */
    private function readCodewords(array $modules, array $function, int $size, int $mask, int $count): array
    {
        $bits = '';
        $total = $count * 8;
        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            $upward = (($right + 1) & 2) === 0;
            for ($vert = 0; $vert < $size; $vert++) {
                $y = $upward ? $size - 1 - $vert : $vert;
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    if ($function[$y][$x] || strlen($bits) >= $total) {
                        continue;
                    }
                    $dark = $modules[$y][$x];
                    if ($this->maskBit($mask, $x, $y)) {
                        $dark = !$dark;
                    }
                    $bits .= $dark ? '1' : '0';
                }
            }
        }
        $bytes = [];
        for ($n = 0; $n < $count; $n++) {
            $bytes[] = bindec(substr($bits, $n * 8, 8));
        }

        return $bytes;
    }

    private function maskBit(int $mask, int $x, int $y): bool
    {
        return match ($mask) {
            0 => ($x + $y) % 2 === 0,
            1 => $y % 2 === 0,
            2 => $x % 3 === 0,
            3 => ($x + $y) % 3 === 0,
            4 => (intdiv($y, 2) + intdiv($x, 3)) % 2 === 0,
            5 => (($x * $y) % 2 + ($x * $y) % 3) === 0,
            6 => (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0,
            default => (($x + $y) % 2 + ($x * $y) % 3) % 2 === 0,
        };
    }

    /**
     * @param list<list<bool>> $modules
     */
    private function penalty(array $modules): int
    {
        $size = count($modules);
        $score = 0;
        for ($y = 0; $y < $size; $y++) {
            $score += $this->runPenalty($modules[$y]);
        }
        for ($x = 0; $x < $size; $x++) {
            $column = [];
            for ($y = 0; $y < $size; $y++) {
                $column[] = $modules[$y][$x];
            }
            $score += $this->runPenalty($column);
        }
        for ($y = 0; $y < $size - 1; $y++) {
            for ($x = 0; $x < $size - 1; $x++) {
                $value = $modules[$y][$x];
                if (
                    $value === $modules[$y][$x + 1]
                    && $value === $modules[$y + 1][$x]
                    && $value === $modules[$y + 1][$x + 1]
                ) {
                    $score += 3;
                }
            }
        }
        $dark = 0;
        foreach ($modules as $row) {
            foreach ($row as $cell) {
                if ($cell) {
                    $dark++;
                }
            }
        }
        $total = $size * $size;
        $score += intdiv(abs($dark * 20 - $total * 10), $total) * 10;

        return $score;
    }

    /**
     * @param list<bool> $line
     */
    private function runPenalty(array $line): int
    {
        $score = 0;
        $runColor = $line[0];
        $run = 1;
        $count = count($line);
        $bits = $line[0] ? '1' : '0';
        for ($i = 1; $i < $count; $i++) {
            $bits .= $line[$i] ? '1' : '0';
            if ($line[$i] === $runColor) {
                $run++;
                if ($run === 5) {
                    $score += 3;
                } elseif ($run > 5) {
                    $score++;
                }
            } else {
                $runColor = $line[$i];
                $run = 1;
            }
        }
        foreach (['10111010000', '00001011101'] as $pattern) {
            $offset = 0;
            while (($found = strpos($bits, $pattern, $offset)) !== false) {
                $score += 40;
                $offset = $found + 1;
            }
        }

        return $score;
    }

    private static function chunk(string $type, string $data): string
    {
        return pack('N', strlen($data)) . $type . $data . pack('N', hexdec(hash('crc32b', $type . $data)));
    }
}
