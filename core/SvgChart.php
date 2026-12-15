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

    /**
     * กราฟแท่งแนวตั้งสำหรับข้อมูลตามลำดับเวลา (รายวัน/รายชั่วโมง) · แสดงป้ายแกน X ทุก $every แท่ง
     * @param list<string> $labels ป้ายใต้แท่ง
     * @param list<int|float> $values
     * @param list<string>|null $titles ข้อความเมื่อชี้ (ค่าเริ่มต้น = ป้าย)
     */
    public static function columns(array $labels, array $values, string $label, int $width = 720, int $height = 220, int $every = 1, ?array $titles = null, string $color = ''): string
    {
        $n = max(1, count($values));
        $padL = 34;
        $padB = 26;
        $plotW = $width - $padL - 6;
        $plotH = $height - $padB - 10;
        $max = max(1.0, (float) max($values ?: [0]));
        // เส้นแบ่งแกน Y เป็นจำนวนเต็มที่อ่านง่าย
        $step = max(1, (int) ceil($max / 4));
        $top = $step * (int) ceil($max / $step);
        $slot = $plotW / $n;
        $barW = max(1.0, min(28.0, $slot * 0.7));
        $fill = self::h($color !== '' ? $color : self::color(0));

        $out = self::open($width, $height, $label);
        for ($v = 0; $v <= $top; $v += $step) {
            $y = 10 + $plotH - $plotH * $v / $top;
            $out .= sprintf('<line x1="%d" y1="%.1f" x2="%d" y2="%.1f" stroke="%s"/>', $padL, $y, $width - 6, $y, $v === 0 ? '#adb5bd' : '#e9ecef')
                . sprintf('<text x="%d" y="%.1f" text-anchor="end" font-size="10" fill="#6c757d">%s</text>', $padL - 5, $y + 3.5, self::num((float) $v));
        }
        foreach ($values as $i => $value) {
            $v = max(0.0, (float) $value);
            $h = $plotH * $v / $top;
            $x = $padL + $slot * $i + ($slot - $barW) / 2;
            $title = self::h(($titles[$i] ?? $labels[$i] ?? '') . ': ' . self::num($v));
            $out .= sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="1.5" fill="%s"><title>%s</title></rect>',
                $x, 10 + $plotH - $h, $barW, max($v > 0 ? 1.0 : 0.0, $h), $fill, $title);
            if ($every > 0 && ($i % $every === 0 || ($i === $n - 1 && $i % $every >= $every / 2)) && isset($labels[$i])) {
                $out .= sprintf('<text x="%.1f" y="%d" text-anchor="middle" font-size="10" fill="#6c757d">%s</text>', $x + $barW / 2, $height - 8, self::h($labels[$i]));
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
