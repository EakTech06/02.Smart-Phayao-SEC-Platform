<?php

declare(strict_types=1);

namespace Modules\Academic\Services;

use Core\Exceptions\ValidationException;

/**
 * สร้างภาพที่จะประทับลง PDF ด้วย GD: กรอบลายเซ็น (ตามรูปแบบที่ผู้ลงนามเลือก) และท้ายเอกสาร (เลขที่เอกสาร)
 * ข้อความภาษาไทยใช้ฟอนต์ TrueType: resources/fonts/*.ttf ก่อน แล้วจึงฟอนต์ไทยของระบบปฏิบัติการ
 */
final class StampRenderer
{
    private const SYSTEM_FONTS = [
        'C:/Windows/Fonts/tahoma.ttf',
        'C:/Windows/Fonts/leelawad.ttf',
        '/usr/share/fonts/truetype/tlwg/Loma.ttf',
        '/usr/share/fonts/truetype/tlwg/Garuda.ttf',
        '/usr/share/fonts/truetype/tlwg/Norasi.ttf',
        '/usr/share/fonts/truetype/thai/Garuda.ttf',
        '/usr/share/fonts/thai-tlwg/Loma.ttf',
        '/usr/share/fonts/truetype/noto/NotoSansThai-Regular.ttf',
        '/usr/share/fonts/opentype/noto/NotoSansThai-Regular.ttf',
        '/usr/share/fonts/google-noto/NotoSansThai-Regular.ttf',
        '/System/Library/Fonts/Supplemental/Thonburi.ttf',
    ];

    /** ความละเอียดภาพ (พิกเซลต่อ pt) */
    private const SCALE = 4;
    /** ขนาดตัวอักษรของ GD เป็น pt ที่ 96 dpi: พิกเซล x 0.75 */
    private const PX = 0.75;

    public static function fontPath(): string
    {
        $configured = (string) config('research.signing_font', '');
        $candidates = array_merge(
            $configured !== '' ? [$configured] : [],
            glob(BASE_PATH . '/resources/fonts/*.ttf') ?: [],
            self::SYSTEM_FONTS
        );
        foreach ($candidates as $path) {
            if (is_file($path) && is_readable($path)) {
                return $path;
            }
        }
        throw new ValidationException(['status' => ['ไม่พบฟอนต์ภาษาไทยสำหรับประทับลายเซ็น กรุณาให้ผู้ดูแลระบบวางไฟล์ฟอนต์ .ttf ไว้ที่ resources/fonts']]);
    }

    /** กรอบลายเซ็นขนาด $wPt x $hPt (pt): ภาพลายเซ็นอย่างเดียว ย่อให้เต็มกรอบ คงสัดส่วน จัดกึ่งกลาง */
    public static function signatureOnly(\GdImage $signature, float $wPt, float $hPt): \GdImage
    {
        $s = min(self::SCALE, 1600 / max($wPt, 1), 900 / max($hPt, 1));
        $w = max(20, (int) round($wPt * $s));
        $h = max(10, (int) round($hPt * $s));
        $img = self::canvas($w, $h);
        $sw = imagesx($signature);
        $sh = imagesy($signature);
        $fit = min(($w * 0.95) / $sw, ($h * 0.95) / $sh);
        $dw = max(1, (int) round($sw * $fit));
        $dh = max(1, (int) round($sh * $fit));
        imagecopyresampled($img, $signature, (int) (($w - $dw) / 2), (int) (($h - $dh) / 2), 0, 0, $dw, $dh, $sw, $sh);

        return $img;
    }

    /**
     * กรอบลายเซ็นพร้อมข้อความใต้ภาพ: ภาพลายเซ็นอยู่ครึ่งบน ข้อความบรรทัดละ 1 รายการจัดกึ่งกลาง (ย่อให้พอดีกรอบ)
     * @param \GdImage|null $signature null = มีเฉพาะข้อความ
     * @param list<string> $lines
     */
    public static function signatureBlock(?\GdImage $signature, array $lines, float $wPt, float $hPt, float $maxLinePt = 18.0): \GdImage
    {
        if ($lines === [] && $signature !== null) {
            return self::signatureOnly($signature, $wPt, $hPt);
        }
        $font = self::fontPath();
        $s = min(self::SCALE, 1600 / max($wPt, 1), 900 / max($hPt, 1));
        $w = max(20, (int) round($wPt * $s));
        $h = max(10, (int) round($hPt * $s));
        $img = self::canvas($w, $h);
        // สูงต่อบรรทัดไม่เกิน $maxLinePt ข้อความรวมไม่เกินครึ่งกรอบเมื่อมีภาพลายเซ็น
        $lineH = min($maxLinePt * $s, $h * ($signature !== null ? 0.5 : 1.0) / count($lines));
        $textH = $lineH * count($lines);
        $top = $signature !== null ? $h - $textH : ($h - $textH) / 2;
        if ($signature !== null) {
            $sw = imagesx($signature);
            $sh = imagesy($signature);
            $fit = min(($w * 0.95) / $sw, ($top * 0.95) / $sh);
            $dw = max(1, (int) round($sw * $fit));
            $dh = max(1, (int) round($sh * $fit));
            imagecopyresampled($img, $signature, (int) (($w - $dw) / 2), (int) (($top - $dh) / 2), 0, 0, $dw, $dh, $sw, $sh);
        }
        $black = imagecolorallocate($img, 0, 0, 0);
        foreach (array_values($lines) as $i => $text) {
            $size = self::fit($font, $text, $lineH * 0.62 * self::PX, $w * 0.96);
            $box = imagettfbbox($size, 0, $font, $text);
            $x = (int) round(($w - ($box[2] - $box[0])) / 2 - $box[0]);
            self::text($img, $size, $x, (int) round($top + ($i + 0.72) * $lineH), $black, $font, $text);
        }

        return $img;
    }

    /** ท้ายเอกสาร: เลขที่เอกสาร + ข้อความตรวจสอบ (ข้างกรอบ QR Code) */
    public static function footer(array $lines, float $wPt, float $hPt): \GdImage
    {
        $font = self::fontPath();
        $s = self::SCALE;
        $w = (int) round($wPt * $s);
        $h = (int) round($hPt * $s);
        $img = self::canvas($w, $h, [255, 255, 255, 0]);
        $fontPt = min(7.5, $hPt / (count($lines) * 1.5));
        $lineH = $hPt / count($lines);
        foreach ($lines as $i => $text) {
            $size = $fontPt * $s * self::PX * ($i === 0 ? 1.12 : 1.0);
            $size = self::fit($font, $text, $size, $w * 0.98);
            $box = imagettfbbox($size, 0, $font, $text);
            $x = $w - ($box[2] - $box[0]) - (int) ($w * 0.01);
            $y = (int) round(($i + 0.78) * $lineH * $s);
            self::text($img, $size, $x, $y, $i === 0 ? imagecolorallocate($img, 0, 0, 0) : imagecolorallocate($img, 60, 60, 60), $font, $text);
        }

        return $img;
    }

    private static function canvas(int $w, int $h, array $bg = [255, 255, 255, 127]): \GdImage
    {
        $img = imagecreatetruecolor($w, $h);
        imagesavealpha($img, true);
        imagealphablending($img, false);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, $bg[0], $bg[1], $bg[2], $bg[3]));
        imagealphablending($img, true);

        return $img;
    }

    /**
     * วาดข้อความไทยโดยจัดสระบนและวรรณยุกต์เอง (GD ไม่จัดให้: "ที่" "ฝ่าย" วรรณยุกต์จะทับสระหรือหางพยัญชนะจนมองไม่เห็น)
     * วรรณยุกต์เหนือสระบน/สระอำ = ยกขึ้น · เครื่องหมายบนหลัง ป ฝ ฟ = เลื่อนซ้ายให้พ้นหาง · ระยะวัดจากฟอนต์ที่ใช้จริง
     */
    private static function text(\GdImage $img, float $size, int $x, int $y, int $color, string $font, string $text): void
    {
        $chars = mb_str_split($text);
        $scale = $size / 100;
        $gap = 4 * $scale;
        $measure = static fn (string $s): array => imagettfbbox(100, 0, $font, $s);
        // วัดที่ขนาดจริง: ความกว้างแต่ละตัวถูกปัดตาม hinting ถ้าคูณจากขนาดอื่นข้อความยาวจะเพี้ยน
        $advance = static fn (string $s): int => imagettfbbox($size, 0, $font, $s . '|')[2] - imagettfbbox($size, 0, $font, '|')[2];
        $plain = '';
        $base = '';
        $upper = '';
        foreach ($chars as $i => $c) {
            $isUpper = preg_match('/^[\x{0E31}\x{0E34}-\x{0E37}\x{0E47}\x{0E4D}]$/u', $c) === 1;
            $isTone = preg_match('/^[\x{0E48}-\x{0E4C}]$/u', $c) === 1;
            if (!$isUpper && !$isTone) {
                $plain .= $c;
                if (preg_match('/^[\x{0E38}-\x{0E3A}]$/u', $c) !== 1) { // สระล่างไม่เปลี่ยนพยัญชนะหลัก
                    [$base, $upper] = [$c, ''];
                }
                continue;
            }
            $box = $measure($c);
            $dx = 0.0;
            $dy = 0.0;
            if (in_array($base, ['ป', 'ฝ', 'ฟ'], true)) {
                // ขอบขวาของเครื่องหมายต้องไม่เลยขอบซ้ายของหาง (หางหนาประมาณ 14% ของขนาดอักษร)
                $tail = $measure($base)[2] - $measure($base . '|')[2] + $measure('|')[2] - 14;
                $dx = min(0, $tail - $box[2]) * $scale;
            }
            $below = $upper !== '' ? $upper : ($isTone && ($chars[$i + 1] ?? '') === 'ำ' ? "\u{0E4D}" : '');
            if ($isTone && $below !== '') {
                $dy = min(0, ($measure($below)[7] - $box[1]) * $scale - $gap);
            }
            if ($isUpper) {
                $upper = $c;
            }
            imagettftext($img, $size, 0, (int) round($x + $advance($plain) + $dx), (int) round($y + $dy), $color, $font, $c);
        }
        imagettftext($img, $size, 0, $x, $y, $color, $font, $plain);
    }

    /** ลดขนาดตัวอักษรให้ข้อความกว้างไม่เกิน $maxWidth */
    private static function fit(string $font, string $text, float $size, float $maxWidth): float
    {
        $box = imagettfbbox($size, 0, $font, $text);
        $tw = $box[2] - $box[0];

        return $tw > $maxWidth && $tw > 0 ? $size * $maxWidth / $tw : $size;
    }
}
