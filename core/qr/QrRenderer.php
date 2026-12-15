<?php

declare(strict_types=1);

namespace Core\Qr;

/**
 * วาด QR Code ตามรูปแบบ (QrStyle) ออกเป็น SVG / PNG (GD) / PDF (เขียน PDF เอง ไม่ใช้ไลบรารีภายนอก)
 *
 * รูปทรงทั้งหมดคำนวณครั้งเดียวในหน่วย "โมดูล" (shapes()) แล้วแต่ละรูปแบบไฟล์แปลงตามสเกลของตน
 * จึงได้ภาพเหมือนกันทุกรูปแบบ
 *
 *   $r = QrRenderer::make('https://example.com', QrStyle::fromArray(['level' => 'H']));
 *   $r->svg(512); $r->png(1024, 300); $r->pdf(50.0, 'fit');
 */
final class QrRenderer
{
    public const MIN_PX = 128;
    public const MAX_PX = 4096;
    public const MIN_MM = 10.0;
    public const MAX_MM = 300.0;

    /** อัตราส่วนพื้นที่ที่ถูกโลโก้บังได้อย่างปลอดภัยของแต่ละระดับ (ประมาณครึ่งหนึ่งของความสามารถกู้คืน) */
    private const LOGO_SAFE_AREA = ['L' => 0.03, 'M' => 0.07, 'Q' => 0.12, 'H' => 0.15];

    private int $n;
    private int $units;
    /** @var array{0:int,1:int,2:float,3:float,4:float,5:float}|null [w, h, x, y, drawW, drawH] (หน่วยโมดูล) */
    private ?array $logoBox = null;
    private int $hiddenModules = 0;

    /** @param list<list<bool>> $matrix */
    private function __construct(private readonly array $matrix, public readonly QrStyle $style)
    {
        $this->n = count($matrix);
        $this->units = $this->n + 2 * $style->margin;
        $this->prepareLogo();
    }

    /** @throws QrException */
    public static function make(string $data, QrStyle $style): self
    {
        if ($data === '') {
            throw new QrException('ไม่มีข้อมูลสำหรับสร้าง QR Code');
        }

        return new self(QrEncoder::encode($data, $style->level), $style);
    }

    /** เวอร์ชัน QR (1-40) */
    public function version(): int
    {
        return intdiv($this->n - 17, 4);
    }

    public function modules(): int
    {
        return $this->n;
    }

    /** คำเตือนที่ควรแสดงต่อผู้ใช้ (ไม่ทำให้สร้างไม่ได้) @return list<string> */
    public function warnings(): array
    {
        $warnings = [];
        $s = $this->style;
        if ($s->background !== null && QrStyle::contrast($s->foreground, $s->background) < 3.0) {
            $warnings[] = 'สี QR กับสีพื้นหลังใกล้เคียงกันเกินไป อาจสแกนไม่ได้ ควรใช้สีเข้มบนพื้นสีอ่อน';
        }
        if ($s->background !== null && $this->luma($s->foreground) > $this->luma($s->background)) {
            $warnings[] = 'สี QR อ่อนกว่าสีพื้นหลัง (กลับสี) แอปสแกนบางตัวอ่านไม่ได้';
        }
        if ($this->logoBox !== null) {
            $ratio = $this->hiddenModules / ($this->n * $this->n);
            if ($ratio > self::LOGO_SAFE_AREA[$s->level]) {
                $warnings[] = 'โลโก้บังพื้นที่มากเกินกว่าระดับการแก้ไขข้อผิดพลาด ' . $s->level
                    . ' จะรองรับได้ ควรเลือกระดับ H หรือลดขนาดโลโก้ แล้วทดลองสแกนก่อนนำไปใช้';
            }
        }

        return $warnings;
    }

    // ------------------------------------------------------------------ รูปทรง

    /**
     * รูปทรงทั้งหมด: กลุ่มละสี, part = ['rr', x, y, w, h, [tl, tr, br, bl]] หรือ ['poly', [[x, y], ...]]
     * holes = ส่วนเจาะ (อยู่ภายในกลุ่มเดียวกันเสมอ เติมแบบ even-odd)
     * @return list<array{color:string,parts:list<array>,holes:list<array>,crisp:bool}>
     */
    private function shapes(): array
    {
        $s = $this->style;
        $m = $s->margin;
        $n = $this->n;
        $dark = fn (int $x, int $y): bool => $x >= 0 && $y >= 0 && $x < $n && $y < $n && $this->matrix[$y][$x] && !$this->inFinder($x, $y);

        $dots = [];
        if ($s->dotStyle === 'square') {
            // รวมโมดูลที่ติดกันในแถวเป็นสี่เหลี่ยมเดียว (ไฟล์เล็กลง และไม่มีรอยต่อ)
            for ($y = 0; $y < $n; $y++) {
                $x = 0;
                while ($x < $n) {
                    if (!$this->visible($x, $y)) {
                        $x++;
                        continue;
                    }
                    $start = $x;
                    while ($x < $n && $this->visible($x, $y)) {
                        $x++;
                    }
                    $dots[] = ['rr', $start + $m, $y + $m, $x - $start, 1, [0, 0, 0, 0]];
                }
            }
        } else {
            for ($y = 0; $y < $n; $y++) {
                for ($x = 0; $x < $n; $x++) {
                    if (!$this->visible($x, $y)) {
                        continue;
                    }
                    $px = $x + $m;
                    $py = $y + $m;
                    $dots[] = match ($s->dotStyle) {
                        'dots' => ['rr', $px + 0.05, $py + 0.05, 0.9, 0.9, [0.45, 0.45, 0.45, 0.45]],
                        'diamond' => ['poly', [[$px + 0.5, $py], [$px + 1, $py + 0.5], [$px + 0.5, $py + 1], [$px, $py + 0.5]]],
                        // rounded: มุมที่ไม่มีโมดูลข้างเคียงทั้งสองด้านจะโค้ง
                        default => ['rr', $px, $py, 1, 1, [
                            !$dark($x - 1, $y) && !$dark($x, $y - 1) ? 0.5 : 0,
                            !$dark($x + 1, $y) && !$dark($x, $y - 1) ? 0.5 : 0,
                            !$dark($x + 1, $y) && !$dark($x, $y + 1) ? 0.5 : 0,
                            !$dark($x - 1, $y) && !$dark($x, $y + 1) ? 0.5 : 0,
                        ]],
                    };
                }
            }
        }

        $frames = [];
        $frameHoles = [];
        $eyes = [];
        foreach ([[0, 0], [$n - 7, 0], [0, $n - 7]] as [$fx, $fy]) {
            $x = $fx + $m;
            $y = $fy + $m;
            [$outerR, $innerR] = match ($s->cornerStyle) {
                'circle' => [3.5, 2.5],
                'rounded' => [2.2, 1.4],
                default => [0, 0],
            };
            $frames[] = ['rr', $x, $y, 7, 7, array_fill(0, 4, $outerR)];
            $frameHoles[] = ['rr', $x + 1, $y + 1, 5, 5, array_fill(0, 4, $innerR)];
            $eyeR = match ($s->cornerDotStyle) {
                'circle' => 1.5,
                'rounded' => 0.8,
                default => 0,
            };
            $eyes[] = ['rr', $x + 2, $y + 2, 3, 3, array_fill(0, 4, $eyeR)];
        }

        return [
            ['color' => $s->foreground, 'parts' => $dots, 'holes' => [], 'crisp' => $s->dotStyle === 'square'],
            ['color' => $s->cornerColor, 'parts' => $frames, 'holes' => $frameHoles, 'crisp' => $s->cornerStyle === 'square'],
            ['color' => $s->cornerColor, 'parts' => $eyes, 'holes' => [], 'crisp' => $s->cornerDotStyle === 'square'],
        ];
    }

    private function inFinder(int $x, int $y): bool
    {
        $n = $this->n;

        return ($x < 7 && $y < 7) || ($x >= $n - 7 && $y < 7) || ($x < 7 && $y >= $n - 7);
    }

    /** โมดูลข้อมูลที่ต้องวาด (ไม่ใช่ finder และไม่ถูกโลโก้บัง) */
    private function visible(int $x, int $y): bool
    {
        return $this->matrix[$y][$x] && !$this->inFinder($x, $y) && !$this->underLogo($x, $y);
    }

    private function underLogo(int $x, int $y): bool
    {
        if ($this->logoBox === null) {
            return false;
        }
        [, , $lx, $ly, $lw, $lh] = $this->logoBox;
        $pad = 0.5;
        $cx = $x + 0.5;
        $cy = $y + 0.5;

        return $cx > $lx - $pad && $cx < $lx + $lw + $pad && $cy > $ly - $pad && $cy < $ly + $lh + $pad;
    }

    private function prepareLogo(): void
    {
        $file = $this->style->logoFile;
        if ($file === null) {
            return;
        }
        $info = @getimagesize($file);
        if ($info === false || $info[0] < 1 || $info[1] < 1) {
            return;
        }
        [$w, $h] = $info;
        $box = $this->n * $this->style->logoRatio;
        $scale = $box / max($w, $h);
        $dw = $w * $scale;
        $dh = $h * $scale;
        // ตำแหน่งในหน่วยโมดูล (ไม่รวมขอบ)
        $this->logoBox = [$w, $h, ($this->n - $dw) / 2, ($this->n - $dh) / 2, $dw, $dh];
        $count = 0;
        for ($y = 0; $y < $this->n; $y++) {
            for ($x = 0; $x < $this->n; $x++) {
                if (!$this->inFinder($x, $y) && $this->underLogo($x, $y)) {
                    $count++;
                }
            }
        }
        $this->hiddenModules = $count;
    }

    private function luma(string $hex): float
    {
        [$r, $g, $b] = QrStyle::rgb($hex);

        return 0.299 * $r + 0.587 * $g + 0.114 * $b;
    }

    // ------------------------------------------------------------------ SVG

    public function svg(int $px = 512, string $label = 'QR Code'): string
    {
        $px = max(self::MIN_PX, min(self::MAX_PX, $px));
        $u = $this->units;
        $out = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" version="1.1" viewBox="0 0 ' . $u . ' ' . $u
            . '" width="' . $px . '" height="' . $px . '" role="img" aria-label="' . htmlspecialchars($label, ENT_QUOTES | ENT_XML1, 'UTF-8') . '">';
        if ($this->style->background !== null) {
            $out .= '<rect width="' . $u . '" height="' . $u . '" fill="' . $this->style->background . '"/>';
        }
        foreach ($this->shapes() as $g) {
            $d = '';
            foreach (array_merge($g['parts'], $g['holes']) as $part) {
                $d .= $this->svgPart($part);
            }
            if ($d !== '') {
                $out .= '<path fill="' . $g['color'] . '" fill-rule="evenodd"' . ($g['crisp'] ? ' shape-rendering="crispEdges"' : '')
                    . ' d="' . $d . '"/>';
            }
        }
        if ($this->logoBox !== null) {
            $png = $this->logoPng();
            if ($png !== null) {
                [, , $lx, $ly, $lw, $lh] = $this->logoBox;
                $m = $this->style->margin;
                $out .= '<image x="' . self::num($lx + $m) . '" y="' . self::num($ly + $m) . '" width="' . self::num($lw) . '" height="' . self::num($lh)
                    . '" preserveAspectRatio="xMidYMid meet" xlink:href="data:image/png;base64,' . base64_encode($png) . '"/>';
            }
        }

        return $out . '</svg>';
    }

    private function svgPart(array $p): string
    {
        if ($p[0] === 'poly') {
            $pts = array_map(static fn (array $pt): string => self::num($pt[0]) . ' ' . self::num($pt[1]), $p[1]);

            return 'M' . implode('L', $pts) . 'Z';
        }
        [, $x, $y, $w, $h, [$tl, $tr, $br, $bl]] = $p;
        if ($tl + $tr + $br + $bl == 0) {
            return 'M' . self::num($x) . ' ' . self::num($y) . 'h' . self::num($w) . 'v' . self::num($h) . 'h' . self::num(-$w) . 'Z';
        }
        $arc = static fn (float $r, float $ex, float $ey): string => $r > 0
            ? 'A' . self::num($r) . ' ' . self::num($r) . ' 0 0 1 ' . self::num($ex) . ' ' . self::num($ey)
            : 'L' . self::num($ex) . ' ' . self::num($ey);

        return 'M' . self::num($x + $tl) . ' ' . self::num($y)
            . 'L' . self::num($x + $w - $tr) . ' ' . self::num($y) . $arc($tr, $x + $w, $y + $tr)
            . 'L' . self::num($x + $w) . ' ' . self::num($y + $h - $br) . $arc($br, $x + $w - $br, $y + $h)
            . 'L' . self::num($x + $bl) . ' ' . self::num($y + $h) . $arc($bl, $x, $y + $h - $bl)
            . 'L' . self::num($x) . ' ' . self::num($y + $tl) . $arc($tl, $x + $tl, $y) . 'Z';
    }

    private static function num(float|int $v): string
    {
        $s = rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');

        return $s === '-0' || $s === '' ? '0' : $s;
    }

    // ------------------------------------------------------------------ PNG

    /** @throws QrException */
    public function png(int $px = 1024, int $dpi = 72): string
    {
        $img = $this->gdImage($px);
        imageresolution($img, max(72, min(1200, $dpi)));
        ob_start();
        imagepng($img, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($img);

        return $png;
    }

    /** @throws QrException */
    private function gdImage(int $px): \GdImage
    {
        if (!function_exists('imagecreatetruecolor')) {
            throw new QrException('เซิร์ฟเวอร์ไม่ได้เปิดใช้ส่วนขยาย GD จึงสร้างไฟล์ PNG ไม่ได้');
        }
        $px = max(self::MIN_PX, min(self::MAX_PX, $px));
        // วาดที่ความละเอียดสูงกว่าแล้วย่อ เพื่อให้ขอบโค้งเรียบ (anti-alias)
        $ss = max(1, min(4, intdiv(4096, $px)));
        $size = $px * $ss;
        $big = imagecreatetruecolor($size, $size);
        if ($big === false) {
            throw new QrException('หน่วยความจำไม่พอสำหรับสร้างภาพขนาดนี้ กรุณาลดขนาดภาพ');
        }
        $transparent = $this->style->background === null;
        imagealphablending($big, false);
        imagesavealpha($big, true);
        $clear = $transparent
            ? imagecolorallocatealpha($big, 255, 255, 255, 127)
            : imagecolorallocate($big, ...QrStyle::rgb($this->style->background));
        imagefilledrectangle($big, 0, 0, $size - 1, $size - 1, $clear);

        $u = $size / $this->units;
        foreach ($this->shapes() as $g) {
            $color = imagecolorallocate($big, ...QrStyle::rgb($g['color']));
            foreach ($g['parts'] as $part) {
                $this->gdPart($big, $part, $u, $color);
            }
            foreach ($g['holes'] as $part) {
                $this->gdPart($big, $part, $u, $clear);
            }
        }

        if ($ss > 1) {
            $img = imagecreatetruecolor($px, $px);
            imagealphablending($img, false);
            imagesavealpha($img, true);
            imagecopyresampled($img, $big, 0, 0, 0, 0, $px, $px, $size, $size);
            imagedestroy($big);
        } else {
            $img = $big;
        }

        if ($this->logoBox !== null && ($logo = $this->logoGd()) !== null) {
            [$w, $h, $lx, $ly, $lw, $lh] = $this->logoBox;
            $scale = $px / $this->units;
            $m = $this->style->margin;
            imagealphablending($img, true);
            imagecopyresampled($img, $logo, (int) round(($lx + $m) * $scale), (int) round(($ly + $m) * $scale), 0, 0,
                max(1, (int) round($lw * $scale)), max(1, (int) round($lh * $scale)), $w, $h);
            imagedestroy($logo);
        }

        return $img;
    }

    private function gdPart(\GdImage $img, array $p, float $u, int $color): void
    {
        if ($p[0] === 'poly') {
            $pts = [];
            foreach ($p[1] as [$x, $y]) {
                $pts[] = (int) round($x * $u);
                $pts[] = (int) round($y * $u);
            }
            imagefilledpolygon($img, $pts, $color);

            return;
        }
        [, $x, $y, $w, $h, $r] = $p;
        if (array_sum($r) == 0) {
            imagefilledrectangle($img, (int) round($x * $u), (int) round($y * $u), (int) round(($x + $w) * $u) - 1, (int) round(($y + $h) * $u) - 1, $color);

            return;
        }
        if ($w == $h && min($r) * 2 >= $w) {
            $d = (int) round($w * $u);
            imagefilledellipse($img, (int) round(($x + $w / 2) * $u), (int) round(($y + $h / 2) * $u), $d, $d, $color);

            return;
        }
        // สี่เหลี่ยมมุมโค้ง: ประมาณเส้นโค้งด้วยรูปหลายเหลี่ยม
        $pts = [];
        $corners = [
            [$x + $w - $r[1], $y + $r[1], $r[1], -90],
            [$x + $w - $r[2], $y + $h - $r[2], $r[2], 0],
            [$x + $r[3], $y + $h - $r[3], $r[3], 90],
            [$x + $r[0], $y + $r[0], $r[0], 180],
        ];
        foreach ($corners as [$cx, $cy, $rad, $start]) {
            $steps = $rad > 0 ? 12 : 1;
            for ($i = 0; $i <= ($rad > 0 ? $steps : 0); $i++) {
                $a = deg2rad($start + 90 * $i / $steps);
                $pts[] = (int) round(($cx + $rad * cos($a)) * $u);
                $pts[] = (int) round(($cy + $rad * sin($a)) * $u);
            }
        }
        imagefilledpolygon($img, $pts, $color);
    }

    private function logoGd(): ?\GdImage
    {
        $file = $this->style->logoFile;
        $data = $file !== null ? @file_get_contents($file) : false;
        $img = $data !== false ? @imagecreatefromstring($data) : false;

        return $img instanceof \GdImage ? $img : null;
    }

    private function logoPng(): ?string
    {
        $file = $this->style->logoFile;
        if ($file === null) {
            return null;
        }
        $data = @file_get_contents($file);
        if ($data === false) {
            return null;
        }
        if (str_starts_with($data, "\x89PNG")) {
            return $data;
        }
        $img = @imagecreatefromstring($data);
        if (!$img instanceof \GdImage) {
            return null;
        }
        ob_start();
        imagepng($img);
        imagedestroy($img);

        return (string) ob_get_clean();
    }

    // ------------------------------------------------------------------ PDF

    /**
     * PDF แบบเวกเตอร์ (คมชัดทุกขนาดพิมพ์)
     * @param float $mm ความกว้าง QR (รวมขอบว่าง) หน่วยมิลลิเมตร
     * @param string $page fit = หน้ากระดาษพอดี QR, a4 = กึ่งกลางกระดาษ A4
     */
    public function pdf(float $mm = 50.0, string $page = 'fit', string $title = 'QR Code'): string
    {
        $mm = max(self::MIN_MM, min(self::MAX_MM, $mm));
        $qrPt = $mm * 72 / 25.4;
        if ($page === 'a4') {
            $pw = 595.28;
            $ph = 841.89;
            $qrPt = min($qrPt, $pw - 36);
        } else {
            $pw = $ph = $qrPt;
        }
        $ox = ($pw - $qrPt) / 2;
        $oy = ($ph - $qrPt) / 2;
        $k = $qrPt / $this->units;

        // กลับแกน y ให้ตรงกับหน่วยโมดูล (บนลงล่าง)
        $c = 'q ' . self::num($k) . ' 0 0 ' . self::num(-$k) . ' ' . self::num($ox) . ' ' . self::num($oy + $qrPt) . " cm\n";
        if ($this->style->background !== null) {
            $c .= $this->pdfColor($this->style->background) . ' 0 0 ' . $this->units . ' ' . $this->units . " re f\n";
        }
        foreach ($this->shapes() as $g) {
            if ($g['parts'] === []) {
                continue;
            }
            $c .= $this->pdfColor($g['color']) . "\n";
            foreach (array_merge($g['parts'], $g['holes']) as $part) {
                $c .= $this->pdfPart($part);
            }
            $c .= "f*\n";
        }

        $image = null;
        if ($this->logoBox !== null && ($logo = $this->logoGd()) !== null) {
            $image = $this->pdfImage($logo);
            imagedestroy($logo);
            [, , $lx, $ly, $lw, $lh] = $this->logoBox;
            $m = $this->style->margin;
            $c .= 'q ' . self::num($lw) . ' 0 0 ' . self::num(-$lh) . ' ' . self::num($lx + $m) . ' ' . self::num($ly + $m + $lh) . " cm /Im1 Do Q\n";
        }
        $c .= "Q\n";

        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
        $resources = $image !== null ? '/XObject << /Im1 5 0 R >>' : '';
        $objects[3] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::num($pw) . ' ' . self::num($ph) . '] /Resources << ' . $resources
            . ' >> /Contents 4 0 R >>';
        $stream = (string) gzcompress($c, 9);
        $objects[4] = '<< /Length ' . strlen($stream) . " /Filter /FlateDecode >>\nstream\n" . $stream . "\nendstream";
        if ($image !== null) {
            $objects[5] = '<< /Type /XObject /Subtype /Image /Width ' . $image['w'] . ' /Height ' . $image['h']
                . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /FlateDecode /SMask 6 0 R /Length ' . strlen($image['rgb'])
                . " >>\nstream\n" . $image['rgb'] . "\nendstream";
            $objects[6] = '<< /Type /XObject /Subtype /Image /Width ' . $image['w'] . ' /Height ' . $image['h']
                . ' /ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode /Length ' . strlen($image['alpha'])
                . " >>\nstream\n" . $image['alpha'] . "\nendstream";
        }
        $infoId = count($objects) + 1;
        $objects[$infoId] = '<< /Title ' . self::pdfText($title) . ' /Producer (Smart Phayao SEC Platform) /CreationDate (D:' . date('YmdHis') . ') >>';

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . ($infoId + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $infoId; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        return $pdf . 'trailer << /Size ' . ($infoId + 1) . ' /Root 1 0 R /Info ' . $infoId . " 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
    }

    private function pdfColor(string $hex): string
    {
        [$r, $g, $b] = QrStyle::rgb($hex);

        return self::num($r / 255) . ' ' . self::num($g / 255) . ' ' . self::num($b / 255) . ' rg';
    }

    private function pdfPart(array $p): string
    {
        $n = self::num(...);
        if ($p[0] === 'poly') {
            $s = '';
            foreach ($p[1] as $i => [$x, $y]) {
                $s .= $n($x) . ' ' . $n($y) . ($i === 0 ? ' m ' : ' l ');
            }

            return $s . "h\n";
        }
        [, $x, $y, $w, $h, [$tl, $tr, $br, $bl]] = $p;
        if ($tl + $tr + $br + $bl == 0) {
            return $n($x) . ' ' . $n($y) . ' ' . $n($w) . ' ' . $n($h) . " re\n";
        }
        $kk = 0.5523;
        $s = $n($x + $tl) . ' ' . $n($y) . ' m ';
        $s .= $n($x + $w - $tr) . ' ' . $n($y) . ' l ';
        if ($tr > 0) {
            $s .= $n($x + $w - $tr + $tr * $kk) . ' ' . $n($y) . ' ' . $n($x + $w) . ' ' . $n($y + $tr - $tr * $kk) . ' ' . $n($x + $w) . ' ' . $n($y + $tr) . ' c ';
        }
        $s .= $n($x + $w) . ' ' . $n($y + $h - $br) . ' l ';
        if ($br > 0) {
            $s .= $n($x + $w) . ' ' . $n($y + $h - $br + $br * $kk) . ' ' . $n($x + $w - $br + $br * $kk) . ' ' . $n($y + $h) . ' ' . $n($x + $w - $br) . ' ' . $n($y + $h) . ' c ';
        }
        $s .= $n($x + $bl) . ' ' . $n($y + $h) . ' l ';
        if ($bl > 0) {
            $s .= $n($x + $bl - $bl * $kk) . ' ' . $n($y + $h) . ' ' . $n($x) . ' ' . $n($y + $h - $bl + $bl * $kk) . ' ' . $n($x) . ' ' . $n($y + $h - $bl) . ' c ';
        }
        $s .= $n($x) . ' ' . $n($y + $tl) . ' l ';
        if ($tl > 0) {
            $s .= $n($x) . ' ' . $n($y + $tl - $tl * $kk) . ' ' . $n($x + $tl - $tl * $kk) . ' ' . $n($y) . ' ' . $n($x + $tl) . ' ' . $n($y) . ' c ';
        }

        return $s . "h\n";
    }

    /** @return array{w:int,h:int,rgb:string,alpha:string} */
    private function pdfImage(\GdImage $img): array
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $rgb = '';
        $alpha = '';
        $true = imageistruecolor($img);
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($img, $x, $y);
                if (!$true) {
                    $c = imagecolorsforindex($img, $c);
                    $c = ($c['alpha'] << 24) | ($c['red'] << 16) | ($c['green'] << 8) | $c['blue'];
                }
                $rgb .= chr(($c >> 16) & 0xFF) . chr(($c >> 8) & 0xFF) . chr($c & 0xFF);
                $alpha .= chr((int) round((127 - (($c >> 24) & 0x7F)) * 255 / 127));
            }
        }

        return ['w' => $w, 'h' => $h, 'rgb' => (string) gzcompress($rgb, 6), 'alpha' => (string) gzcompress($alpha, 6)];
    }

    /** ข้อความใน PDF แบบ UTF-16BE (รองรับภาษาไทยในชื่อเอกสาร) */
    private static function pdfText(string $text): string
    {
        return '<FEFF' . strtoupper(bin2hex((string) mb_convert_encoding($text, 'UTF-16BE', 'UTF-8'))) . '>';
    }
}
