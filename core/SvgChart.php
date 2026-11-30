<?php

declare(strict_types=1);

namespace Core;

/**
 * กราฟ SVG ฝั่งเซิร์ฟเวอร์สำหรับรายงานที่พิมพ์ (คมชัดทุกขนาด ไม่ต้องใช้ JavaScript พิมพ์/บันทึก PDF ได้ตรงกับบนจอ)
 * ใช้ชุดสีคงที่ที่อ่านง่ายบนกระดาษขาว ตัวเลขทุกค่าแสดงในตารางคู่กราฟเสมอ (กราฟเป็นภาพประกอบ)
 */
final class SvgChart
{
    public const COLORS = ['#2f6fdb', '#e8833a', '#2fa36b', '#c0392b', '#8e5cc4', '#1aa3b8', '#d4a72c', '#7f8c8d', '#e05a9b', '#4b6584'];

    public static function color(int $i): string
    {
        return self::COLORS[$i % count(self::COLORS)];
    }

    /**
     * กราฟวงกลมแบบโดนัท (ตัวเลขรวมตรงกลาง)
     * @param list<array{label: string, value: int|float, color?: string}> $items
     */
    public static function donut(array $items, string $label, int $size = 180, string $unit = ''): string
    {
        $total = array_sum(array_map(static fn (array $it): float => max(0, (float) $it['value']), $items));
        $c = $size / 2;
        $r = $size / 2 - 4;
        $inner = $r * 0.58;
        $out = self::open($size, $size, $label);
        if ($total <= 0) {
            $out .= '<circle cx="' . $c . '" cy="' . $c . '" r="' . $r . '" fill="#eceff3"/>';
        } else {
            $angle = -M_PI / 2;
            foreach ($items as $i => $it) {
                $v = max(0, (float) $it['value']);
                if ($v <= 0) {
                    continue;
                }
                $color = self::h($it['color'] ?? self::color($i));
                $title = '<title>' . self::h($it['label'] . ': ' . self::num($v) . ' (' . number_format($v * 100 / $total, 1) . '%)') . '</title>';
                if ($v >= $total) {
                    $out .= '<circle cx="' . $c . '" cy="' . $c . '" r="' . $r . '" fill="' . $color . '">' . $title . '</circle>';
                    break;
                }
                $sweep = 2 * M_PI * $v / $total;
                $x1 = $c + $r * cos($angle);
                $y1 = $c + $r * sin($angle);
                $x2 = $c + $r * cos($angle + $sweep);
                $y2 = $c + $r * sin($angle + $sweep);
                $out .= sprintf('<path d="M%.2f %.2fL%.2f %.2fA%.2f %.2f 0 %d 1 %.2f %.2fZ" fill="%s" stroke="#fff" stroke-width="1.5">%s</path>',
                    $c, $c, $x1, $y1, $r, $r, $sweep > M_PI ? 1 : 0, $x2, $y2, $color, $title);
                $angle += $sweep;
            }
        }
        $out .= '<circle cx="' . $c . '" cy="' . $c . '" r="' . $inner . '" fill="#fff"/>';
        $out .= '<text x="' . $c . '" y="' . ($c + 2) . '" text-anchor="middle" font-size="' . round($size * 0.15) . '" font-weight="700" fill="#212529">' . self::num($total) . '</text>';
        if ($unit !== '') {
            $out .= '<text x="' . $c . '" y="' . ($c + $size * 0.12) . '" text-anchor="middle" font-size="' . round($size * 0.075) . '" fill="#6c757d">' . self::h($unit) . '</text>';
        }

        return $out . '</svg>';
    }

    /**
     * กราฟแท่งแนวนอน (ชื่อหมวดยาวภาษาไทยอ่านง่ายกว่าแนวตั้ง) รองรับหลายชุดข้อมูลเทียบกัน
     * @param list<string> $categories
     * @param list<array{name: string, values: list<int|float>, color?: string}> $series
     */
    public static function bars(array $categories, array $series, string $label, int $width = 640): string
    {
        $n = count($categories);
        $s = max(1, count($series));
        $barH = $s > 1 ? 11 : 16;
        $rowH = $barH * $s + 10;
        $legendH = $s > 1 ? 24 : 0;
        $labelW = (int) round($width * 0.42);
        $plotW = $width - $labelW - 46;
        $height = $legendH + max(1, $n) * $rowH + 8;
        $max = 0.0;
        foreach ($series as $se) {
            foreach ($se['values'] as $v) {
                $max = max($max, (float) $v);
            }
        }
        $scale = $max > 0 ? $plotW / $max : 0;

        $out = self::open($width, $height, $label);
        if ($s > 1) {
            $x = $labelW;
            foreach ($series as $j => $se) {
                $out .= '<rect x="' . $x . '" y="6" width="12" height="12" rx="2" fill="' . self::h($se['color'] ?? self::color($j)) . '"/>'
                    . '<text x="' . ($x + 17) . '" y="16" font-size="12" fill="#212529">' . self::h($se['name']) . '</text>';
                $x += 30 + (int) (mb_strlen($se['name']) * 7.5);
            }
        }
        // เส้นแกน
        $out .= '<line x1="' . $labelW . '" y1="' . $legendH . '" x2="' . $labelW . '" y2="' . ($height - 4) . '" stroke="#adb5bd"/>';
        foreach ($categories as $i => $cat) {
            $y0 = $legendH + $i * $rowH + 5;
            $text = mb_strlen($cat) > 44 ? mb_substr($cat, 0, 43) . '…' : $cat;
            $out .= '<text x="' . ($labelW - 6) . '" y="' . ($y0 + ($barH * $s) / 2 + 4) . '" text-anchor="end" font-size="12" fill="#212529"><title>'
                . self::h($cat) . '</title>' . self::h($text) . '</text>';
            foreach ($series as $j => $se) {
                $v = (float) ($se['values'][$i] ?? 0);
                $w = $v > 0 ? max(2, $v * $scale) : 0;
                $y = $y0 + $j * $barH;
                $out .= sprintf('<rect x="%d" y="%d" width="%.1f" height="%d" rx="2" fill="%s"><title>%s</title></rect>',
                    $labelW + 1, $y, $w, $barH - 2, self::h($se['color'] ?? self::color($s > 1 ? $j : 0)), self::h($cat . ' · ' . $se['name'] . ': ' . self::num($v)));
                $out .= '<text x="' . round($labelW + 5 + $w) . '" y="' . ($y + $barH - 4) . '" font-size="11" fill="#495057">' . self::num($v) . '</text>';
            }
        }

        return $out . '</svg>';
    }

    private static function open(int $w, int $h, string $label): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $w . ' ' . $h . '" width="100%" style="max-width:' . $w . 'px" role="img" aria-label="'
            . self::h($label) . '" font-family="Sarabun, Tahoma, sans-serif">';
    }

    private static function num(float $v): string
    {
        return number_format($v, fmod($v, 1.0) === 0.0 ? 0 : 1);
    }

    private static function h(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
