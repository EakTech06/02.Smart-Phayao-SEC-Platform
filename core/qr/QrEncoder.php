<?php

declare(strict_types=1);

namespace Core\Qr;

/**
 * ตัวเข้ารหัส QR Code (ISO/IEC 18004 Model 2) แบบไม่ใช้ไลบรารีภายนอก
 * - เวอร์ชัน 1-40, ระดับแก้ไขข้อผิดพลาด L / M / Q / H
 * - โหมดไบต์ (UTF-8) เลือกเวอร์ชันเล็กที่สุดที่ใส่ข้อมูลได้ และเลือก mask ที่คะแนนโทษต่ำสุด
 *
 * ใช้: $m = QrEncoder::encode('ข้อความ', 'H'); // list<list<bool>> true = โมดูลเข้ม
 * (core/pdf/QrCode.php เดิมของระบบลงนามเอกสารคงไว้ตามเดิม ไม่ได้แก้ไข)
 */
final class QrEncoder
{
    public const LEVELS = ['L', 'M', 'Q', 'H'];

    /** บิต format ของแต่ละระดับ */
    private const FORMAT_BITS = ['L' => 1, 'M' => 0, 'Q' => 3, 'H' => 2];

    /** จำนวน EC codewords ต่อบล็อก [ระดับ][เวอร์ชัน] (index 0 ไม่ใช้) */
    private const ECC_PER_BLOCK = [
        'L' => [-1, 7, 10, 15, 20, 26, 18, 20, 24, 30, 18, 20, 24, 26, 30, 22, 24, 28, 30, 28, 28, 28, 28, 30, 30, 26, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
        'M' => [-1, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26, 26, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28],
        'Q' => [-1, 13, 22, 18, 26, 18, 24, 18, 22, 20, 24, 28, 26, 24, 20, 30, 24, 28, 28, 26, 30, 28, 30, 30, 30, 30, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
        'H' => [-1, 17, 28, 22, 16, 22, 28, 26, 26, 24, 28, 24, 28, 22, 24, 24, 30, 28, 28, 26, 28, 30, 24, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
    ];

    /** จำนวนบล็อก Reed-Solomon [ระดับ][เวอร์ชัน] */
    private const NUM_BLOCKS = [
        'L' => [-1, 1, 1, 1, 1, 1, 2, 2, 2, 2, 4, 4, 4, 4, 4, 6, 6, 6, 6, 7, 8, 8, 9, 9, 10, 12, 12, 12, 13, 14, 15, 16, 17, 18, 19, 19, 20, 21, 22, 24, 25],
        'M' => [-1, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16, 17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49],
        'Q' => [-1, 1, 1, 2, 2, 4, 4, 6, 6, 8, 8, 8, 10, 12, 16, 12, 17, 16, 18, 21, 20, 23, 23, 25, 27, 29, 34, 34, 35, 38, 40, 43, 45, 48, 51, 53, 56, 59, 62, 65, 68],
        'H' => [-1, 1, 1, 2, 4, 4, 4, 5, 6, 8, 8, 11, 11, 16, 16, 18, 16, 19, 21, 25, 25, 25, 34, 30, 32, 35, 37, 40, 42, 45, 48, 51, 54, 57, 60, 63, 66, 70, 74, 77, 81],
    ];

    private int $size = 0;
    /** @var list<list<bool>> */
    private array $modules = [];
    /** @var list<list<bool>> */
    private array $isFunction = [];

    private function __construct(private readonly string $level)
    {
    }

    /**
     * @return list<list<bool>>
     * @throws QrException เมื่อระดับไม่ถูกต้องหรือข้อมูลยาวเกินความจุ
     */
    public static function encode(string $data, string $level = 'M'): array
    {
        $level = strtoupper($level);
        if (!in_array($level, self::LEVELS, true)) {
            throw new QrException('ระดับการแก้ไขข้อผิดพลาดไม่ถูกต้อง');
        }

        return (new self($level))->build($data);
    }

    /** จำนวนไบต์สูงสุดที่ใส่ได้ (โหมดไบต์ เวอร์ชัน 40) ของแต่ละระดับ */
    public static function maxBytes(string $level): int
    {
        $level = strtoupper($level);
        $bits = self::dataCodewords(40, $level) * 8 - 4 - 16;

        return intdiv($bits, 8);
    }

    /** เวอร์ชันเล็กที่สุดที่ใส่ข้อมูลยาว $bytes ไบต์ได้ (0 = ใส่ไม่ได้) */
    public static function versionFor(int $bytes, string $level): int
    {
        for ($v = 1; $v <= 40; $v++) {
            $countBits = $v <= 9 ? 8 : 16;
            if ($bytes < (1 << $countBits) && 4 + $countBits + 8 * $bytes <= self::dataCodewords($v, $level) * 8) {
                return $v;
            }
        }

        return 0;
    }

    /** @return list<list<bool>> */
    private function build(string $data): array
    {
        $len = strlen($data);
        $version = self::versionFor($len, $this->level);
        if ($version === 0) {
            throw new QrException('ข้อมูลยาวเกินกว่าจะสร้าง QR Code ได้ (สูงสุด ' . number_format(self::maxBytes($this->level))
                . ' ไบต์ ที่ระดับ ' . $this->level . ') กรุณาลดข้อมูลหรือลดระดับการแก้ไขข้อผิดพลาด');
        }
        $capacity = self::dataCodewords($version, $this->level);

        // บิตข้อมูล: mode indicator (0100 = ไบต์) + ความยาว + ข้อมูล + terminator + padding
        $bits = '0100' . str_pad(decbin($len), $version <= 9 ? 8 : 16, '0', STR_PAD_LEFT);
        for ($i = 0; $i < $len; $i++) {
            $bits .= str_pad(decbin(ord($data[$i])), 8, '0', STR_PAD_LEFT);
        }
        $bits .= str_repeat('0', min(4, $capacity * 8 - strlen($bits)));
        $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
        $codewords = array_map('bindec', str_split($bits, 8));
        for ($pad = 0xEC; count($codewords) < $capacity; $pad ^= 0xEC ^ 0x11) {
            $codewords[] = $pad;
        }

        $this->size = 17 + 4 * $version;
        $this->modules = array_fill(0, $this->size, array_fill(0, $this->size, false));
        $this->isFunction = $this->modules;
        $this->drawFunctionPatterns($version);
        $this->placeData($this->interleave($codewords, $version));

        $base = $this->modules;
        $best = $base;
        $bestScore = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $this->modules = $base;
            $this->applyMask($mask);
            $this->drawFormat($mask);
            $score = $this->penalty();
            if ($score < $bestScore) {
                $bestScore = $score;
                $best = $this->modules;
            }
        }

        return $best;
    }

    private static function rawDataModules(int $version): int
    {
        $result = (16 * $version + 128) * $version + 64;
        if ($version >= 2) {
            $numAlign = intdiv($version, 7) + 2;
            $result -= (25 * $numAlign - 10) * $numAlign - 55;
            if ($version >= 7) {
                $result -= 36;
            }
        }

        return $result;
    }

    private static function dataCodewords(int $version, string $level): int
    {
        return intdiv(self::rawDataModules($version), 8)
            - self::ECC_PER_BLOCK[$level][$version] * self::NUM_BLOCKS[$level][$version];
    }

    /** @return list<int> */
    private static function alignmentPositions(int $version): array
    {
        if ($version === 1) {
            return [];
        }
        $numAlign = intdiv($version, 7) + 2;
        $step = intdiv($version * 8 + $numAlign * 3 + 5, $numAlign * 4 - 4) * 2;
        $result = [];
        for ($i = $numAlign - 1, $pos = $version * 4 + 10; $i >= 1; $i--, $pos -= $step) {
            $result[$i] = $pos;
        }
        $result[0] = 6;
        ksort($result);

        return array_values($result);
    }

    /**
     * แบ่งบล็อก + คำนวณ Reed-Solomon + สลับลำดับ codewords
     * @param list<int> $data
     * @return list<int>
     */
    private function interleave(array $data, int $version): array
    {
        $numBlocks = self::NUM_BLOCKS[$this->level][$version];
        $eccLen = self::ECC_PER_BLOCK[$this->level][$version];
        $rawCodewords = intdiv(self::rawDataModules($version), 8);
        $numShort = $numBlocks - $rawCodewords % $numBlocks;
        $shortLen = intdiv($rawCodewords, $numBlocks);

        $divisor = self::rsDivisor($eccLen);
        $blocks = [];
        $k = 0;
        for ($i = 0; $i < $numBlocks; $i++) {
            $datLen = $shortLen - $eccLen + ($i < $numShort ? 0 : 1);
            $dat = array_slice($data, $k, $datLen);
            $k += $datLen;
            $ecc = self::rsRemainder($dat, $divisor);
            if ($i < $numShort) {
                $dat[] = -1; // ตำแหน่งว่าง ให้บล็อกสั้นยาวเท่าบล็อกยาว
            }
            $blocks[] = array_merge($dat, $ecc);
        }

        $result = [];
        $blockLen = $shortLen + 1;
        for ($i = 0; $i < $blockLen; $i++) {
            foreach ($blocks as $j => $blk) {
                if ($i !== $shortLen - $eccLen || $j >= $numShort) {
                    $result[] = $blk[$i];
                }
            }
        }

        return $result;
    }

    private function set(int $x, int $y, bool $dark): void
    {
        $this->modules[$y][$x] = $dark;
        $this->isFunction[$y][$x] = true;
    }

    private function drawFunctionPatterns(int $version): void
    {
        $n = $this->size;
        for ($i = 0; $i < $n; $i++) {
            $this->set(6, $i, $i % 2 === 0);
            $this->set($i, 6, $i % 2 === 0);
        }
        foreach ([[3, 3], [$n - 4, 3], [3, $n - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $x = $cx + $dx;
                    $y = $cy + $dy;
                    if ($x >= 0 && $x < $n && $y >= 0 && $y < $n) {
                        $dist = max(abs($dx), abs($dy));
                        $this->set($x, $y, $dist !== 2 && $dist !== 4);
                    }
                }
            }
        }
        $pos = self::alignmentPositions($version);
        $count = count($pos);
        for ($i = 0; $i < $count; $i++) {
            for ($j = 0; $j < $count; $j++) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $count - 1) || ($i === $count - 1 && $j === 0)) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $this->set($pos[$i] + $dx, $pos[$j] + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }
        $this->drawFormat(0); // จองพื้นที่ format (วาดจริงตอนเลือก mask)
        if ($version >= 7) {
            $rem = $version;
            for ($i = 0; $i < 12; $i++) {
                $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
            }
            $bits = ($version << 12) | $rem;
            for ($i = 0; $i < 18; $i++) {
                $bit = (($bits >> $i) & 1) === 1;
                $a = $n - 11 + $i % 3;
                $b = intdiv($i, 3);
                $this->set($a, $b, $bit);
                $this->set($b, $a, $bit);
            }
        }
    }

    private function drawFormat(int $mask): void
    {
        $n = $this->size;
        $data = (self::FORMAT_BITS[$this->level] << 3) | $mask;
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;
        $bit = static fn (int $i): bool => (($bits >> $i) & 1) === 1;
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
            $this->set($n - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->set(8, $n - 15 + $i, $bit($i));
        }
        $this->set(8, $n - 8, true);
    }

    /** @param list<int> $codewords */
    private function placeData(array $codewords): void
    {
        $n = $this->size;
        $total = count($codewords) * 8;
        $i = 0;
        for ($right = $n - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $n; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $upward = (($right + 1) & 2) === 0;
                    $y = $upward ? $n - 1 - $vert : $vert;
                    if (!$this->isFunction[$y][$x] && $i < $total) {
                        $this->modules[$y][$x] = (($codewords[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }
    }

    private function applyMask(int $mask): void
    {
        $n = $this->size;
        for ($y = 0; $y < $n; $y++) {
            for ($x = 0; $x < $n; $x++) {
                if ($this->isFunction[$y][$x]) {
                    continue;
                }
                $invert = match ($mask) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => $x * $y % 2 + $x * $y % 3 === 0,
                    6 => ($x * $y % 2 + $x * $y % 3) % 2 === 0,
                    default => (($x + $y) % 2 + $x * $y % 3) % 2 === 0,
                };
                if ($invert) {
                    $this->modules[$y][$x] = !$this->modules[$y][$x];
                }
            }
        }
    }

    /** คะแนนโทษตามมาตรฐาน (กฎ 1-4) ใช้เลือก mask */
    private function penalty(): int
    {
        $n = $this->size;
        $m = $this->modules;
        $score = 0;
        for ($pass = 0; $pass < 2; $pass++) {
            for ($a = 0; $a < $n; $a++) {
                $line = '';
                for ($b = 0; $b < $n; $b++) {
                    $line .= ($pass === 0 ? $m[$a][$b] : $m[$b][$a]) ? '1' : '0';
                }
                // กฎ 1: สีเดียวกันติดกัน ≥ 5
                if (preg_match_all('/0{5,}|1{5,}/', $line, $runs) > 0) {
                    foreach ($runs[0] as $run) {
                        $score += strlen($run) - 2;
                    }
                }
                // กฎ 3: รูปแบบคล้าย finder 1:1:3:1:1 ติดพื้นว่าง 4 โมดูล (นอกขอบถือเป็นพื้นว่าง)
                $padded = '0000' . $line . '0000';
                $score += 40 * (preg_match_all('/(?=00001011101)/', $padded) + preg_match_all('/(?=10111010000)/', $padded));
            }
        }
        // กฎ 2: บล็อก 2x2 สีเดียวกัน + นับโมดูลเข้มสำหรับกฎ 4
        $dark = 0;
        for ($y = 0; $y < $n; $y++) {
            for ($x = 0; $x < $n; $x++) {
                $c = $m[$y][$x];
                $dark += $c ? 1 : 0;
                if ($x < $n - 1 && $y < $n - 1 && $c === $m[$y][$x + 1] && $c === $m[$y + 1][$x] && $c === $m[$y + 1][$x + 1]) {
                    $score += 3;
                }
            }
        }
        // กฎ 4: สัดส่วนโมดูลเข้มห่างจาก 50%
        $total = $n * $n;
        $k = (int) ceil(abs($dark * 20 - $total * 10) / $total) - 1;

        return $score + max(0, $k) * 10;
    }

    // ------------------------------------------------------------ Reed-Solomon (GF(256), poly 0x11D)

    /** @return list<int> */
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

    /** @param list<int> $data @param list<int> $divisor @return list<int> */
    private static function rsRemainder(array $data, array $divisor): array
    {
        $result = array_fill(0, count($divisor), 0);
        foreach ($data as $b) {
            $factor = $b ^ array_shift($result);
            $result[] = 0;
            if ($factor === 0) {
                continue;
            }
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
}
