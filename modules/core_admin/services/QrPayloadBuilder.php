<?php

declare(strict_types=1);

namespace Modules\CoreAdmin\Services;

use Core\Exceptions\ValidationException;
use Core\Security;
use Core\Validator;

/**
 * สร้างข้อมูล (payload) ที่บรรจุใน QR Code ตามประเภท พร้อมตรวจความถูกต้องของข้อมูลทุกช่อง
 *
 *   $payload = QrPayloadBuilder::build('wifi', ['wifi_ssid' => 'SEC', 'wifi_password' => '...', 'wifi_encryption' => 'WPA']);
 *
 * ข้อผิดพลาดของผู้ใช้ → ValidationException (คีย์ = ชื่อช่องในฟอร์ม)
 */
final class QrPayloadBuilder
{
    /** ประเภท => [ชื่อ, ไอคอน Bootstrap Icons] */
    public const TYPES = [
        'url' => ['URL / เว็บไซต์', 'link-45deg'],
        'text' => ['ข้อความทั่วไป', 'card-text'],
        'wifi' => ['Wi-Fi', 'wifi'],
        'phone' => ['เบอร์โทรศัพท์', 'telephone'],
        'email' => ['อีเมล', 'envelope'],
        'sms' => ['SMS', 'chat-dots'],
        'line' => ['LINE Official Account', 'line'],
        'location' => ['Google Maps / ตำแหน่ง', 'geo-alt'],
        'vcard' => ['ข้อมูลติดต่อ (vCard)', 'person-vcard'],
        'promptpay' => ['พร้อมเพย์ (รับชำระเงิน)', 'qr-code-scan'],
    ];

    public const WIFI_ENCRYPTIONS = ['WPA' => 'WPA/WPA2/WPA3', 'WEP' => 'WEP', 'nopass' => 'ไม่มีรหัสผ่าน'];
    public const PROMPTPAY_TYPES = ['mobile' => 'เบอร์โทรศัพท์มือถือ', 'national_id' => 'เลขประจำตัวประชาชน / เลขผู้เสียภาษี', 'ewallet' => 'e-Wallet ID'];

    /** ช่องในฟอร์มของแต่ละประเภท (บันทึกเพื่อใช้แก้ไขภายหลัง) */
    public const FIELDS = [
        'url' => ['url'],
        'text' => ['text'],
        'wifi' => ['wifi_ssid', 'wifi_encryption', 'wifi_password', 'wifi_hidden'],
        'phone' => ['phone'],
        'email' => ['email_to', 'email_subject', 'email_body'],
        'sms' => ['sms_phone', 'sms_message'],
        'line' => ['line_id'],
        'location' => ['loc_url', 'loc_lat', 'loc_lng'],
        'vcard' => ['vc_first_name', 'vc_last_name', 'vc_organization', 'vc_title', 'vc_mobile', 'vc_phone', 'vc_email', 'vc_website', 'vc_address', 'vc_note'],
        'promptpay' => ['pp_type', 'pp_id', 'pp_amount'],
    ];

    /** ช่องที่ห้ามบันทึกลง Log/Audit (เช่น รหัสผ่าน Wi-Fi) */
    public const SENSITIVE_FIELDS = ['wifi_password'];

    /** @throws ValidationException */
    public static function build(string $type, array $input): string
    {
        if (!array_key_exists($type, self::TYPES)) {
            throw new ValidationException(['qr_type' => ['กรุณาเลือกประเภท QR Code']]);
        }

        return match ($type) {
            'url' => self::url($input),
            'text' => self::text($input),
            'wifi' => self::wifi($input),
            'phone' => self::phone($input),
            'email' => self::email($input),
            'sms' => self::sms($input),
            'line' => self::line($input),
            'location' => self::location($input),
            'vcard' => self::vcard($input),
            'promptpay' => self::promptpay($input),
        };
    }

    /** สรุปปลายทางแบบอ่านง่าย (ไม่รวมข้อมูลลับ เช่น รหัสผ่าน Wi-Fi) */
    public static function summary(string $type, array $input): string
    {
        $v = static fn (string $k): string => Security::clean((string) ($input[$k] ?? ''));

        return mb_substr(match ($type) {
            'url' => $v('url'),
            'text' => $v('text'),
            'wifi' => 'SSID: ' . $v('wifi_ssid'),
            'phone' => $v('phone'),
            'email' => $v('email_to'),
            'sms' => $v('sms_phone'),
            'line' => $v('line_id'),
            'location' => $v('loc_url') !== '' ? $v('loc_url') : $v('loc_lat') . ',' . $v('loc_lng'),
            'vcard' => trim($v('vc_first_name') . ' ' . $v('vc_last_name')),
            'promptpay' => (self::PROMPTPAY_TYPES[$v('pp_type')] ?? '') . ($v('pp_amount') !== '' ? ' ' . $v('pp_amount') . ' บาท' : ''),
            default => '',
        }, 0, 255);
    }

    // ------------------------------------------------------------------ ประเภทต่าง ๆ

    private static function url(array $in): string
    {
        $d = Validator::validate($in, ['url' => 'required|max:2000'], ['url' => 'URL']);
        $url = (string) $d['url'];
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $url) !== 1) {
            $url = 'https://' . $url;
        }

        return self::httpUrl($url, 'url', 'URL');
    }

    private static function text(array $in): string
    {
        $d = Validator::validate($in, ['text' => 'required|max:2000'], ['text' => 'ข้อความ']);

        return str_replace("\r\n", "\n", (string) $d['text']);
    }

    private static function wifi(array $in): string
    {
        $d = Validator::validate($in, [
            'wifi_ssid' => 'required|max:32',
            'wifi_encryption' => 'required|in:' . implode(',', array_keys(self::WIFI_ENCRYPTIONS)),
            'wifi_password' => 'raw|nullable|max:63',
        ], ['wifi_ssid' => 'ชื่อเครือข่าย (SSID)', 'wifi_encryption' => 'ประเภทการเข้ารหัส', 'wifi_password' => 'รหัสผ่าน Wi-Fi']);
        $enc = (string) $d['wifi_encryption'];
        $pass = (string) ($d['wifi_password'] ?? '');
        if (strlen((string) $d['wifi_ssid']) > 32) {
            throw new ValidationException(['wifi_ssid' => ['ชื่อเครือข่าย (SSID) ยาวเกิน 32 ไบต์']]);
        }
        if ($enc === 'WPA' && (strlen($pass) < 8 || strlen($pass) > 63)) {
            throw new ValidationException(['wifi_password' => ['รหัสผ่าน WPA ต้องมี 8-63 ตัวอักษร']]);
        }
        if ($enc === 'WEP' && !in_array(strlen($pass), [5, 10, 13, 26], true)) {
            throw new ValidationException(['wifi_password' => ['รหัสผ่าน WEP ต้องยาว 5, 13 ตัวอักษร หรือเลขฐานสิบหก 10, 26 หลัก']]);
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $pass) === 1) {
            throw new ValidationException(['wifi_password' => ['รหัสผ่าน Wi-Fi มีอักขระที่ไม่รองรับ']]);
        }
        $esc = static fn (string $s): string => (string) preg_replace('/([\\\\;,:"])/', '\\\\$1', $s);
        $hidden = !empty($in['wifi_hidden']) && $in['wifi_hidden'] !== '0';

        return 'WIFI:T:' . $enc . ';S:' . $esc((string) $d['wifi_ssid']) . ';'
            . ($enc !== 'nopass' ? 'P:' . $esc($pass) . ';' : '')
            . ($hidden ? 'H:true;' : '') . ';';
    }

    private static function phone(array $in): string
    {
        $d = Validator::validate($in, ['phone' => 'required|max:30'], ['phone' => 'เบอร์โทรศัพท์']);

        return 'tel:' . self::phoneNumber((string) $d['phone'], 'phone');
    }

    private static function email(array $in): string
    {
        $d = Validator::validate($in, [
            'email_to' => 'required|email|max:254',
            'email_subject' => 'nullable|max:200',
            'email_body' => 'nullable|max:1000',
        ], ['email_to' => 'อีเมลผู้รับ', 'email_subject' => 'หัวเรื่อง', 'email_body' => 'ข้อความ']);
        $query = [];
        if ($d['email_subject'] !== null) {
            $query[] = 'subject=' . rawurlencode((string) $d['email_subject']);
        }
        if ($d['email_body'] !== null) {
            $query[] = 'body=' . rawurlencode(str_replace("\r\n", "\n", (string) $d['email_body']));
        }

        return 'mailto:' . $d['email_to'] . ($query !== [] ? '?' . implode('&', $query) : '');
    }

    private static function sms(array $in): string
    {
        $d = Validator::validate($in, [
            'sms_phone' => 'required|max:30',
            'sms_message' => 'nullable|max:500',
        ], ['sms_phone' => 'เบอร์โทรศัพท์ผู้รับ', 'sms_message' => 'ข้อความ SMS']);

        return 'SMSTO:' . self::phoneNumber((string) $d['sms_phone'], 'sms_phone') . ':'
            . str_replace(["\r\n", "\n"], ' ', (string) ($d['sms_message'] ?? ''));
    }

    private static function line(array $in): string
    {
        $d = Validator::validate($in, ['line_id' => 'required|max:255'], ['line_id' => 'LINE ID / ลิงก์']);
        $id = (string) $d['line_id'];
        if (preg_match('#^https?://#i', $id) === 1) {
            $url = self::httpUrl($id, 'line_id', 'ลิงก์ LINE');
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            if (!in_array($host, ['line.me', 'page.line.me', 'lin.ee', 'liff.line.me'], true)) {
                throw new ValidationException(['line_id' => ['ลิงก์ต้องเป็นของ LINE (line.me หรือ lin.ee)']]);
            }

            return $url;
        }
        $id = ltrim($id, '@');
        if (preg_match('/^[a-z0-9._-]{2,30}$/i', $id) !== 1) {
            throw new ValidationException(['line_id' => ['LINE Official Account ID ไม่ถูกต้อง (เช่น @phayaosec)']]);
        }

        return 'https://line.me/R/ti/p/%40' . rawurlencode(strtolower($id));
    }

    private static function location(array $in): string
    {
        $mapsUrl = Security::clean((string) ($in['loc_url'] ?? ''));
        if ($mapsUrl !== '') {
            $url = self::httpUrl($mapsUrl, 'loc_url', 'ลิงก์ Google Maps');
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            $path = (string) parse_url($url, PHP_URL_PATH);
            $ok = in_array($host, ['maps.app.goo.gl', 'maps.google.com', 'maps.google.co.th'], true)
                || ($host === 'goo.gl' && str_starts_with($path, '/maps'))
                || (preg_match('/^(www\.)?google\.(com|co\.th)$/', $host) === 1 && str_starts_with($path, '/maps'));
            if (!$ok) {
                throw new ValidationException(['loc_url' => ['ลิงก์ต้องเป็นของ Google Maps (เช่น https://maps.app.goo.gl/...)']]);
            }

            return $url;
        }
        $d = Validator::validate($in, ['loc_lat' => 'required|max:20', 'loc_lng' => 'required|max:20'],
            ['loc_lat' => 'ละติจูด', 'loc_lng' => 'ลองจิจูด']);
        $errors = [];
        foreach (['loc_lat' => 90, 'loc_lng' => 180] as $k => $limit) {
            if (!is_numeric($d[$k]) || abs((float) $d[$k]) > $limit) {
                $errors[$k] = [($k === 'loc_lat' ? 'ละติจูดต้องอยู่ระหว่าง -90 ถึง 90' : 'ลองจิจูดต้องอยู่ระหว่าง -180 ถึง 180')];
            }
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $coord = rtrim(rtrim(number_format((float) $d['loc_lat'], 7, '.', ''), '0'), '.') . ','
            . rtrim(rtrim(number_format((float) $d['loc_lng'], 7, '.', ''), '0'), '.');

        return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($coord);
    }

    private static function vcard(array $in): string
    {
        $labels = [
            'vc_first_name' => 'ชื่อ', 'vc_last_name' => 'นามสกุล', 'vc_organization' => 'หน่วยงาน', 'vc_title' => 'ตำแหน่ง',
            'vc_mobile' => 'โทรศัพท์มือถือ', 'vc_phone' => 'โทรศัพท์ที่ทำงาน', 'vc_email' => 'อีเมล', 'vc_website' => 'เว็บไซต์',
            'vc_address' => 'ที่อยู่', 'vc_note' => 'หมายเหตุ',
        ];
        $d = Validator::validate($in, [
            'vc_first_name' => 'required|max:100', 'vc_last_name' => 'nullable|max:100', 'vc_organization' => 'nullable|max:200',
            'vc_title' => 'nullable|max:100', 'vc_mobile' => 'nullable|max:30', 'vc_phone' => 'nullable|max:30',
            'vc_email' => 'nullable|email|max:254', 'vc_website' => 'nullable|max:500', 'vc_address' => 'nullable|max:500',
            'vc_note' => 'nullable|max:500',
        ], $labels);
        $esc = static fn (?string $s): string => str_replace(["\\", "\r\n", "\n", ',', ';'], ['\\\\', '\\n', '\\n', '\\,', '\\;'], (string) $s);
        $first = (string) $d['vc_first_name'];
        $last = (string) ($d['vc_last_name'] ?? '');
        $lines = [
            'BEGIN:VCARD',
            'VERSION:3.0',
            'N:' . $esc($last) . ';' . $esc($first) . ';;;',
            'FN:' . $esc(trim($first . ' ' . $last)),
        ];
        if ($d['vc_organization'] !== null) {
            $lines[] = 'ORG:' . $esc($d['vc_organization']);
        }
        if ($d['vc_title'] !== null) {
            $lines[] = 'TITLE:' . $esc($d['vc_title']);
        }
        if ($d['vc_mobile'] !== null) {
            $lines[] = 'TEL;TYPE=CELL:' . self::phoneNumber((string) $d['vc_mobile'], 'vc_mobile');
        }
        if ($d['vc_phone'] !== null) {
            $lines[] = 'TEL;TYPE=WORK,VOICE:' . self::phoneNumber((string) $d['vc_phone'], 'vc_phone');
        }
        if ($d['vc_email'] !== null) {
            $lines[] = 'EMAIL;TYPE=INTERNET:' . $d['vc_email'];
        }
        if ($d['vc_website'] !== null) {
            $site = (string) $d['vc_website'];
            $lines[] = 'URL:' . self::httpUrl(preg_match('#^https?://#i', $site) === 1 ? $site : 'https://' . $site, 'vc_website', 'เว็บไซต์');
        }
        if ($d['vc_address'] !== null) {
            $lines[] = 'ADR;TYPE=WORK:;;' . $esc($d['vc_address']) . ';;;;';
        }
        if ($d['vc_note'] !== null) {
            $lines[] = 'NOTE:' . $esc($d['vc_note']);
        }
        $lines[] = 'END:VCARD';

        return implode("\r\n", $lines);
    }

    /**
     * พร้อมเพย์ตามมาตรฐาน EMVCo Merchant-Presented QR (Thai QR Payment)
     * Tag 29 = PromptPay Credit Transfer: AID A000000677010111 + 01 มือถือ / 02 เลขประจำตัว / 03 e-Wallet
     */
    private static function promptpay(array $in): string
    {
        $d = Validator::validate($in, [
            'pp_type' => 'required|in:' . implode(',', array_keys(self::PROMPTPAY_TYPES)),
            'pp_id' => 'required|max:30',
            'pp_amount' => 'nullable|max:15',
        ], ['pp_type' => 'ประเภทบัญชีพร้อมเพย์', 'pp_id' => 'หมายเลขพร้อมเพย์', 'pp_amount' => 'จำนวนเงิน']);
        $digits = (string) preg_replace('/[\s-]/', '', (string) $d['pp_id']);
        if (preg_match('/^\+?\d+$/', $digits) !== 1) {
            throw new ValidationException(['pp_id' => ['หมายเลขพร้อมเพย์ต้องเป็นตัวเลขเท่านั้น']]);
        }
        $digits = ltrim($digits, '+');
        switch ($d['pp_type']) {
            case 'mobile':
                if (preg_match('/^(?:0|66)([689]\d{8})$/', $digits, $m) !== 1) {
                    throw new ValidationException(['pp_id' => ['เบอร์โทรศัพท์มือถือไม่ถูกต้อง (เช่น 0812345678)']]);
                }
                $account = self::tlv('01', '0066' . $m[1]);
                break;
            case 'national_id':
                if (!Validator::isThaiId($digits)) {
                    throw new ValidationException(['pp_id' => ['เลขประจำตัวประชาชน/เลขผู้เสียภาษี 13 หลักไม่ถูกต้อง']]);
                }
                $account = self::tlv('02', $digits);
                break;
            default:
                if (preg_match('/^\d{15}$/', $digits) !== 1) {
                    throw new ValidationException(['pp_id' => ['e-Wallet ID ต้องเป็นตัวเลข 15 หลัก']]);
                }
                $account = self::tlv('03', $digits);
        }

        $amount = null;
        if ($d['pp_amount'] !== null) {
            $raw = str_replace(',', '', (string) $d['pp_amount']);
            if (preg_match('/^\d{1,9}(\.\d{1,2})?$/', $raw) !== 1 || (float) $raw <= 0 || (float) $raw > 999999999.99) {
                throw new ValidationException(['pp_amount' => ['จำนวนเงินไม่ถูกต้อง (มากกว่า 0 ทศนิยมไม่เกิน 2 ตำแหน่ง)']]);
            }
            $amount = number_format((float) $raw, 2, '.', '');
        }

        $payload = self::tlv('00', '01')
            . self::tlv('01', $amount === null ? '11' : '12') // 11 = ใช้ซ้ำได้, 12 = ระบุจำนวนเงิน
            . self::tlv('29', self::tlv('00', 'A000000677010111') . $account)
            . self::tlv('53', '764')
            . ($amount !== null ? self::tlv('54', $amount) : '')
            . self::tlv('58', 'TH')
            . '6304';

        return $payload . self::crc16($payload);
    }

    // ------------------------------------------------------------------ เครื่องมือ

    private static function tlv(string $tag, string $value): string
    {
        return $tag . str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT) . $value;
    }

    /** CRC-16/CCITT-FALSE (poly 0x1021, init 0xFFFF) ตามมาตรฐาน EMVCo */
    public static function crc16(string $data): string
    {
        $crc = 0xFFFF;
        $len = strlen($data);
        for ($i = 0; $i < $len; $i++) {
            $crc ^= ord($data[$i]) << 8;
            for ($b = 0; $b < 8; $b++) {
                $crc = ($crc & 0x8000) !== 0 ? (($crc << 1) ^ 0x1021) & 0xFFFF : ($crc << 1) & 0xFFFF;
            }
        }

        return sprintf('%04X', $crc);
    }

    private static function phoneNumber(string $value, string $field): string
    {
        $num = (string) preg_replace('/[\s().-]/', '', $value);
        if (preg_match('/^\+?\d{3,15}$/', $num) !== 1) {
            throw new ValidationException([$field => ['เบอร์โทรศัพท์ไม่ถูกต้อง (ตัวเลข 3-15 หลัก เช่น 054123456)']]);
        }

        return $num;
    }

    /** อนุญาตเฉพาะ http/https ที่มีโดเมนถูกต้อง (กัน javascript:, data: ฯลฯ) */
    private static function httpUrl(string $url, string $field, string $label): string
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true) || $host === '' || preg_match('/[\s<>"]/u', $url) === 1
            || preg_match('/^[\p{L}\p{N}.-]+$/u', $host) !== 1 || !str_contains($host, '.') && $host !== 'localhost') {
            throw new ValidationException([$field => [$label . ' ไม่ถูกต้อง (ต้องขึ้นต้นด้วย http:// หรือ https://)']]);
        }

        return $url;
    }
}
