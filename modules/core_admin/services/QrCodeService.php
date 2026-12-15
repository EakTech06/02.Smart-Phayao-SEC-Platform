<?php

declare(strict_types=1);

namespace Modules\CoreAdmin\Services;

use Core\Audit;
use Core\Auth;
use Core\Exceptions\ValidationException;
use Core\Qr\QrEncoder;
use Core\Qr\QrException;
use Core\Qr\QrRenderer;
use Core\Qr\QrStyle;
use Core\Security;

/**
 * บริการกลาง: สร้าง QR Code (Static / Dynamic) ปรับแต่ง และดาวน์โหลด PNG / SVG / PDF
 *
 * โมดูลอื่นเรียกใช้ได้โดยตรง:
 *   QrCodeService::svg('https://...', ['level' => 'H', 'foreground' => '#0d6efd']);   // SVG สำหรับแสดงในหน้า
 *   QrCodeService::render('https://...', [...])->png(1024);                          // ไฟล์ภาพ
 * หรือ helper qr_svg() ใน core/helpers.php
 */
final class QrCodeService
{
    public const FORMATS = ['png' => 'PNG', 'svg' => 'SVG', 'pdf' => 'PDF'];
    public const PNG_SIZES = [256, 512, 1024, 2048, 4096];
    public const DPIS = [72, 150, 300, 600];
    public const PDF_PAGES = ['fit' => 'พอดีกับ QR Code', 'a4' => 'กึ่งกลางกระดาษ A4'];
    public const LEVEL_LABELS = [
        'L' => 'L — กู้คืนได้ ~7% (ข้อมูลมากที่สุด)',
        'M' => 'M — กู้คืนได้ ~15% (ทั่วไป)',
        'Q' => 'Q — กู้คืนได้ ~25%',
        'H' => 'H — กู้คืนได้ ~30% (แนะนำเมื่อใส่โลโก้)',
    ];

    private const LOGO_MAX_BYTES = 2 * 1024 * 1024;
    private const LOGO_MAX_SIDE = 512;
    private const LOGO_TTL = 86400; // ไฟล์โลโก้ชั่วคราวเก็บ 24 ชั่วโมง
    /** MIME ที่ finfo ตรวจได้ => ชื่อแสดงผล (ไม่รับ SVG เพราะฝังสคริปต์ได้) */
    private const LOGO_MIMES = ['image/png' => 'PNG', 'image/jpeg' => 'JPG', 'image/webp' => 'WEBP'];

    // ------------------------------------------------------------------ API สำหรับโมดูลอื่น

    /** @throws QrException */
    public static function render(string $data, array $style = []): QrRenderer
    {
        return QrRenderer::make($data, QrStyle::fromArray($style));
    }

    /** @throws QrException */
    public static function svg(string $data, array $style = [], int $px = 200, string $label = 'QR Code'): string
    {
        return self::render($data, $style)->svg($px, $label);
    }

    // ------------------------------------------------------------------ จากแบบฟอร์ม

    /**
     * ตรวจข้อมูลจากฟอร์มแล้วสร้างตัววาด QR
     * @return array{renderer: QrRenderer, payload: string, type: string}
     * @throws ValidationException
     */
    public static function fromInput(array $input): array
    {
        $type = (string) ($input['qr_type'] ?? '');
        $payload = QrPayloadBuilder::build($type, $input);
        $style = self::styleFromInput($input);
        // Dynamic: ภาพ QR บรรจุ URL กลาง ส่วน $payload (ปลายทางจริง) เก็บไว้ให้ระบบ Redirect
        $mode = ($input['mode'] ?? 'static') === 'dynamic' ? 'dynamic' : 'static';
        $code = null;
        $data = $payload;
        if ($mode === 'dynamic') {
            if (!QrDynamicService::supports($type)) {
                throw new ValidationException(['mode' => ['Dynamic QR ใช้ได้กับประเภท URL / เว็บไซต์, LINE Official Account และ Google Maps เท่านั้น']]);
            }
            $code = self::dynamicCode($input);
            $data = QrDynamicService::scanUrl($code ?? QrDynamicService::PLACEHOLDER);
        }
        $bytes = strlen($data);
        $max = QrEncoder::maxBytes($style->level);
        if ($bytes > $max) {
            throw new ValidationException(['_qr' => ['ข้อมูลยาว ' . number_format($bytes) . ' ไบต์ เกินกว่าที่ QR Code ระดับ '
                . $style->level . ' รองรับ (' . number_format($max) . ' ไบต์) ' . ($bytes <= QrEncoder::maxBytes('L') ? 'กรุณาลดข้อมูลหรือเลือกระดับที่ต่ำกว่า' : 'กรุณาลดข้อมูลลง')]]);
        }
        try {
            $renderer = QrRenderer::make($data, $style);
        } catch (QrException $e) {
            throw new ValidationException(['_qr' => [$e->getMessage()]]);
        }

        return ['renderer' => $renderer, 'payload' => $payload, 'data' => $data, 'type' => $type, 'mode' => $mode, 'code' => $code];
    }

    /** รหัสของ Dynamic QR ที่บันทึกแล้ว (หน้าแก้ไข) เฉพาะรายการที่ผู้ใช้มีสิทธิ์ดู · null = ยังไม่บันทึก */
    private static function dynamicCode(array $in): ?string
    {
        $id = (int) ($in['record_id'] ?? 0);
        if ($id <= 0) {
            return null;
        }
        $row = QrCodeRecordService::find($id);

        return $row !== null && $row['mode'] === 'dynamic' && (string) $row['short_code'] !== '' && QrCodeRecordService::canView($row)
            ? (string) $row['short_code'] : null;
    }

    public static function styleFromInput(array $in): QrStyle
    {
        $fg = QrStyle::color($in['fg_color'] ?? null) ?? '#000000';
        $transparent = ($in['bg_transparent'] ?? '') === '1';
        $logoFile = null;
        $token = (string) ($in['logo_token'] ?? '');
        if ($token !== '') {
            $logoFile = self::logoPath($token);
            if ($logoFile === null) {
                throw new ValidationException(['logo' => ['ไม่พบไฟล์โลโก้ (อาจหมดอายุ) กรุณาอัปโหลดใหม่']]);
            }
        }
        // โลโก้ของ QR ที่บันทึกไว้ (หน้าแก้ไข) เฉพาะ QR ที่ผู้ใช้มีสิทธิ์ดู · logo_remove = นำโลโก้ออก
        if ($logoFile === null && (int) ($in['logo_saved'] ?? 0) > 0 && ($in['logo_remove'] ?? '') !== '1') {
            $row = QrCodeRecordService::find((int) $in['logo_saved']);
            $logoFile = $row !== null && QrCodeRecordService::canView($row) ? QrCodeRecordService::logoFile($row) : null;
        }

        return QrStyle::fromArray([
            'level' => (string) ($in['error_correction'] ?? 'M'),
            'foreground' => $fg,
            'background' => $transparent ? null : (QrStyle::color($in['bg_color'] ?? null) ?? '#ffffff'),
            'corner_color' => ($in['corner_custom'] ?? '') === '1' ? QrStyle::color($in['corner_color'] ?? null) : null,
            'dot_style' => (string) ($in['dot_style'] ?? 'square'),
            'corner_style' => (string) ($in['corner_style'] ?? 'square'),
            'corner_dot_style' => (string) ($in['corner_dot_style'] ?? 'square'),
            'margin' => (int) ($in['margin'] ?? 4),
            'logo_file' => $logoFile,
            'logo_ratio' => ((int) ($in['logo_ratio'] ?? 22)) / 100,
        ]);
    }

    /**
     * สร้างไฟล์ดาวน์โหลด
     * @return array{body: string, mime: string, filename: string}
     * @throws ValidationException
     */
    public static function download(array $input): array
    {
        if (!array_key_exists((string) ($input['format'] ?? ''), self::FORMATS)) {
            throw new ValidationException(['format' => ['กรุณาเลือกรูปแบบไฟล์']]);
        }
        ['renderer' => $r, 'type' => $type, 'mode' => $mode, 'code' => $code] = self::fromInput($input);
        if ($mode === 'dynamic' && $code === null) {
            throw new ValidationException(['_qr' => ['Dynamic QR ต้องบันทึกก่อนจึงจะดาวน์โหลดได้ (รหัส URL กลางสร้างเมื่อบันทึก ภาพตัวอย่างยังใช้รหัสจำลอง)']]);
        }

        return self::export($r, $type, $input, null);
    }

    /**
     * ไฟล์ดาวน์โหลดจากตัววาดที่สร้างแล้ว (ใช้ทั้งหน้าสร้าง และ QR ที่บันทึกไว้)
     * @return array{body: string, mime: string, filename: string, format: string}
     * @throws ValidationException
     */
    public static function export(QrRenderer $r, string $type, array $input, ?int $recordId): array
    {
        $format = (string) ($input['format'] ?? '');
        if (!array_key_exists($format, self::FORMATS)) {
            throw new ValidationException(['format' => ['กรุณาเลือกรูปแบบไฟล์']]);
        }
        $name = self::filename((string) ($input['file_name'] ?? ''), $type);

        try {
            [$body, $mime, $meta] = match ($format) {
                'png' => (static function () use ($input, $r): array {
                    $px = self::intIn($input['size_px'] ?? 1024, QrRenderer::MIN_PX, QrRenderer::MAX_PX, 1024);
                    $dpi = self::intIn($input['dpi'] ?? 300, 72, 600, 300);

                    return [$r->png($px, $dpi), 'image/png', ['size_px' => $px, 'dpi' => $dpi]];
                })(),
                'svg' => (static function () use ($input, $r): array {
                    $px = self::intIn($input['size_px'] ?? 1024, QrRenderer::MIN_PX, QrRenderer::MAX_PX, 1024);

                    return ['<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $r->svg($px), 'image/svg+xml', ['size_px' => $px]];
                })(),
                default => (static function () use ($input, $r, $name): array {
                    $mm = (float) self::intIn($input['pdf_mm'] ?? 50, (int) QrRenderer::MIN_MM, (int) QrRenderer::MAX_MM, 50);
                    $page = array_key_exists((string) ($input['pdf_page'] ?? ''), self::PDF_PAGES) ? (string) $input['pdf_page'] : 'fit';

                    return [$r->pdf($mm, $page, $name), 'application/pdf', ['size_mm' => $mm, 'page' => $page]];
                })(),
            };
        } catch (QrException $e) {
            throw new ValidationException(['_qr' => [$e->getMessage()]]);
        }

        // บันทึกเฉพาะประเภทและรูปแบบไฟล์ ไม่บันทึกข้อมูลใน QR (อาจมีรหัสผ่าน Wi-Fi / ข้อมูลส่วนบุคคล)
        Audit::log('qrcode.download', 'core', 'qr_code', $recordId, null,
            ['qr_type' => $type, 'format' => $format, 'level' => $r->style->level] + $meta);

        return ['body' => $body, 'mime' => $mime, 'filename' => $name . '.' . $format, 'format' => $format];
    }

    /** ชื่อไฟล์ที่ปลอดภัย (ภาษาไทยได้) */
    public static function filename(string $name, string $type): string
    {
        $name = trim((string) preg_replace('/[^\p{L}\p{M}\p{N} _.-]+/u', '', Security::clean($name)), " .");
        $name = mb_substr($name, 0, 80);

        return $name !== '' ? $name : 'qrcode-' . $type . '-' . date('Ymd-His');
    }

    private static function intIn(mixed $v, int $min, int $max, int $default): int
    {
        $i = filter_var($v, FILTER_VALIDATE_INT);

        return $i === false ? $default : max($min, min($max, $i));
    }

    // ------------------------------------------------------------------ โลโก้

    /**
     * รับไฟล์โลโก้ ตรวจชนิด/ขนาด แล้วบันทึกใหม่เป็น PNG (ตัด metadata และสิ่งแปลกปลอมออก)
     * @return array{token: string, width: int, height: int}
     * @throws ValidationException
     */
    public static function storeLogo(array $file): array
    {
        $fail = static fn (string $m): ValidationException => new ValidationException(['logo' => [$m]]);
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
            throw $fail(($file['error'] ?? 0) === UPLOAD_ERR_INI_SIZE || ($file['error'] ?? 0) === UPLOAD_ERR_FORM_SIZE
                ? 'ไฟล์โลโก้ต้องมีขนาดไม่เกิน 2 MB' : 'กรุณาเลือกไฟล์โลโก้');
        }
        $tmp = (string) $file['tmp_name'];
        if ((int) filesize($tmp) > self::LOGO_MAX_BYTES) {
            throw $fail('ไฟล์โลโก้ต้องมีขนาดไม่เกิน 2 MB');
        }
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if (!array_key_exists($mime, self::LOGO_MIMES)) {
            throw $fail('รองรับเฉพาะไฟล์ภาพ ' . implode(', ', self::LOGO_MIMES));
        }
        $info = @getimagesize($tmp);
        if ($info === false || $info[0] < 16 || $info[1] < 16 || $info[0] > 6000 || $info[1] > 6000) {
            throw $fail('ไฟล์ภาพไม่ถูกต้อง หรือขนาดภาพไม่อยู่ในช่วง 16-6000 พิกเซล');
        }
        $src = match ($mime) {
            'image/png' => @imagecreatefrompng($tmp),
            'image/jpeg' => @imagecreatefromjpeg($tmp),
            default => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmp) : false,
        };
        if (!$src instanceof \GdImage) {
            throw $fail('อ่านไฟล์ภาพไม่ได้ กรุณาใช้ไฟล์อื่น');
        }
        [$w, $h] = [imagesx($src), imagesy($src)];
        $scale = min(1, self::LOGO_MAX_SIDE / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefilledrectangle($dst, 0, 0, $nw - 1, $nh - 1, imagecolorallocatealpha($dst, 255, 255, 255, 127));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($src);

        $dir = self::logoDir();
        self::purgeLogos($dir);
        $token = bin2hex(random_bytes(16));
        $ok = imagepng($dst, $dir . '/' . $token . '.png', 9);
        imagedestroy($dst);
        if (!$ok) {
            throw $fail('บันทึกไฟล์โลโก้ไม่สำเร็จ กรุณาลองใหม่');
        }

        return ['token' => $token, 'width' => $nw, 'height' => $nh];
    }

    public static function deleteLogo(string $token): void
    {
        $path = self::logoPath($token);
        if ($path !== null) {
            @unlink($path);
        }
    }

    /** ไฟล์โลโก้ของผู้ใช้ปัจจุบันเท่านั้น (token อยู่ในโฟลเดอร์ของผู้ใช้ เข้าถึงโลโก้ของผู้อื่นไม่ได้) */
    public static function logoPath(string $token): ?string
    {
        if (preg_match('/^[0-9a-f]{32}$/', $token) !== 1) {
            return null;
        }
        $path = self::logoDir() . '/' . $token . '.png';

        return is_file($path) && filemtime($path) > time() - self::LOGO_TTL ? $path : null;
    }

    private static function logoDir(): string
    {
        $dir = BASE_PATH . '/storage/qrcode/logos/' . (int) Auth::id();
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('สร้างโฟลเดอร์เก็บโลโก้ไม่ได้');
        }

        return $dir;
    }

    /** ลบโลโก้ชั่วคราวที่หมดอายุของผู้ใช้ */
    private static function purgeLogos(string $dir): void
    {
        foreach (glob($dir . '/*.png') ?: [] as $f) {
            if (filemtime($f) < time() - self::LOGO_TTL) {
                @unlink($f);
            }
        }
    }
}
