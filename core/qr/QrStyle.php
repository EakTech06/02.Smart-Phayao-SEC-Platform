<?php

declare(strict_types=1);

namespace Core\Qr;

/**
 * รูปแบบการแสดงผล QR Code (ค่าที่ผ่านการตรวจแล้วเท่านั้น)
 * สร้างจาก QrStyle::fromArray() ซึ่งแก้ค่าที่ไม่ถูกต้องเป็นค่าเริ่มต้นเสมอ (ไม่ throw)
 */
final class QrStyle
{
    public const DOT_STYLES = [
        'square' => 'สี่เหลี่ยม',
        'rounded' => 'มุมโค้งต่อเนื่อง',
        'dots' => 'จุดกลม',
        'diamond' => 'ข้าวหลามตัด',
    ];

    public const CORNER_STYLES = [
        'square' => 'สี่เหลี่ยม',
        'rounded' => 'มุมโค้ง',
        'circle' => 'วงกลม',
    ];

    public const CORNER_DOT_STYLES = [
        'square' => 'สี่เหลี่ยม',
        'rounded' => 'มุมโค้ง',
        'circle' => 'วงกลม',
    ];

    public const MIN_LOGO_RATIO = 0.10;
    public const MAX_LOGO_RATIO = 0.30;

    private function __construct(
        public readonly string $level,
        public readonly string $foreground,
        public readonly ?string $background, // null = โปร่งใส
        public readonly string $cornerColor,
        public readonly string $dotStyle,
        public readonly string $cornerStyle,
        public readonly string $cornerDotStyle,
        public readonly int $margin,
        public readonly ?string $logoFile,
        public readonly float $logoRatio,
    ) {
    }

    /**
     * @param array{level?:string,foreground?:string,background?:string|null,corner_color?:string|null,dot_style?:string,
     *   corner_style?:string,corner_dot_style?:string,margin?:int,logo_file?:string|null,logo_ratio?:float} $o
     */
    public static function fromArray(array $o): self
    {
        $level = strtoupper((string) ($o['level'] ?? 'M'));
        $fg = self::color($o['foreground'] ?? null) ?? '#000000';
        $bgRaw = $o['background'] ?? '#ffffff';
        $bg = $bgRaw === null ? null : (self::color($bgRaw) ?? '#ffffff');
        $logo = isset($o['logo_file']) && is_string($o['logo_file']) && is_file($o['logo_file']) ? $o['logo_file'] : null;
        $ratio = (float) ($o['logo_ratio'] ?? 0.22);

        return new self(
            in_array($level, QrEncoder::LEVELS, true) ? $level : 'M',
            $fg,
            $bg,
            self::color($o['corner_color'] ?? null) ?? $fg,
            array_key_exists((string) ($o['dot_style'] ?? ''), self::DOT_STYLES) ? (string) $o['dot_style'] : 'square',
            array_key_exists((string) ($o['corner_style'] ?? ''), self::CORNER_STYLES) ? (string) $o['corner_style'] : 'square',
            array_key_exists((string) ($o['corner_dot_style'] ?? ''), self::CORNER_DOT_STYLES) ? (string) $o['corner_dot_style'] : 'square',
            max(0, min(10, (int) ($o['margin'] ?? 4))),
            $logo,
            max(self::MIN_LOGO_RATIO, min(self::MAX_LOGO_RATIO, $ratio)),
        );
    }

    /** #rgb / #rrggbb → #rrggbb ตัวพิมพ์เล็ก, ไม่ถูกต้อง → null */
    public static function color(mixed $value): ?string
    {
        if (!is_string($value) || preg_match('/^#?([0-9a-f]{3}|[0-9a-f]{6})$/i', trim($value), $m) !== 1) {
            return null;
        }
        $hex = strtolower($m[1]);
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }

        return '#' . $hex;
    }

    /** @return array{int,int,int} */
    public static function rgb(string $hex): array
    {
        return [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
    }

    /** ความต่างความสว่างสัมพัทธ์ (WCAG contrast ratio) ระหว่างสองสี */
    public static function contrast(string $a, string $b): float
    {
        $lum = static function (string $hex): float {
            $c = array_map(static function (int $v): float {
                $s = $v / 255;

                return $s <= 0.03928 ? $s / 12.92 : (($s + 0.055) / 1.055) ** 2.4;
            }, self::rgb($hex));

            return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
        };
        $l1 = $lum($a);
        $l2 = $lum($b);

        return (max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05);
    }
}
