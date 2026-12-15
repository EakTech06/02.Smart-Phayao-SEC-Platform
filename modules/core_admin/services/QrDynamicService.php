<?php

declare(strict_types=1);

namespace Modules\CoreAdmin\Services;

use Core\Config;
use Core\Crypto;
use Core\Database;

/**
 * Dynamic QR Code: ภาพ QR บรรจุ URL กลางของระบบ ({ฐาน URL}/q/{short_code})
 * ระบบ Redirect ไปยังปลายทางที่บันทึกไว้ จึงเปลี่ยนปลายทาง ปิดใช้งาน และนับการสแกนได้โดยไม่ต้องพิมพ์ QR ใหม่
 *
 * ฐาน URL: app.qr_url → app.url → โฮสต์ของคำขอปัจจุบัน (คำนวณตอนวาดภาพ ไม่ฝังลงฐานข้อมูล
 * เมื่อขึ้นโดเมนจริงแล้วดาวน์โหลดใหม่ได้ทันที)
 *
 * ความเป็นส่วนตัวของผู้สแกน: ไม่เก็บ IP จริง เก็บ visitor_hash = HMAC(วันที่|IP|User-Agent) ซึ่งเปลี่ยนทุกวัน
 * ใช้นับผู้สแกนไม่ซ้ำภายในวันเท่านั้น ติดตามข้ามวันไม่ได้
 */
final class QrDynamicService
{
    /** ประเภทที่ปลายทางเป็น URL (http/https) จึงใช้ Redirect ได้ */
    public const TYPES = ['url', 'line', 'location'];

    public const CODE_LENGTH = 8;
    /** ตัวอักษรที่อ่าน/พิมพ์ไม่สับสน (ไม่มี 0 o 1 l i) */
    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';
    /** รหัสตัวอย่างความยาวเท่ารหัสจริง (ภาพตัวอย่างก่อนบันทึกมีขนาดเท่าของจริง) */
    public const PLACEHOLDER = 'xxxxxxxx';

    public const RANGES = [7 => '7 วัน', 30 => '30 วัน', 90 => '90 วัน', 365 => '1 ปี'];
    public const DEVICES = ['mobile' => 'โทรศัพท์มือถือ', 'tablet' => 'แท็บเล็ต', 'desktop' => 'คอมพิวเตอร์', 'other' => 'อื่น ๆ'];

    /** สแกนซ้ำจากผู้สแกนเดิมภายในเวลานี้ (วินาที) ไม่นับเพิ่ม เช่น เบราว์เซอร์โหลดซ้ำ/พรีโหลด */
    private const DEDUPE_SECONDS = 10;

    public static function supports(string $type): bool
    {
        return in_array($type, self::TYPES, true);
    }

    // ------------------------------------------------------------------ URL กลาง

    public static function baseUrl(): string
    {
        $base = rtrim((string) (Config::get('app.qr_url') ?: Config::get('app.url', '')), '/');
        if ($base === '') {
            $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
            $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
            $base = ($https ? 'https' : 'http') . '://' . ($host !== '' ? $host : 'localhost') . base_url();
        }

        return $base;
    }

    public static function scanUrl(string $code): string
    {
        return self::baseUrl() . '/q/' . $code;
    }

    /**
     * ฐาน URL ใช้ได้เฉพาะในเครื่อง/วงแลน (localhost, 127.x, IP ภายใน) → ควรแจ้งก่อนพิมพ์ใช้งานจริง
     */
    public static function baseIsLocal(): bool
    {
        $host = strtolower((string) parse_url(self::baseUrl(), PHP_URL_HOST));
        $host = trim($host, '[]');
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || str_ends_with($host, '.test')) {
            return true;
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
        }

        return false;
    }

    public static function generateCode(): string
    {
        $db = Database::instance();
        $max = strlen(self::ALPHABET) - 1;
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $code = '';
            for ($i = 0; $i < self::CODE_LENGTH; $i++) {
                $code .= self::ALPHABET[random_int(0, $max)];
            }
            if ($code !== self::PLACEHOLDER && $db->fetchColumn('SELECT COUNT(*) FROM qr_codes WHERE short_code = ?', [$code]) == 0) {
                return $code;
            }
        }
        throw new \RuntimeException('สร้างรหัส Dynamic QR ไม่สำเร็จ กรุณาลองใหม่');
    }

    public static function validCode(string $code): bool
    {
        return preg_match('/^[' . self::ALPHABET . ']{' . self::CODE_LENGTH . '}$/', $code) === 1;
    }

    // ------------------------------------------------------------------ Redirect (หน้าสาธารณะ)

    /** Dynamic QR จากรหัสใน URL (ไม่ตรวจสิทธิ์ผู้ใช้: ผู้สแกนเป็นบุคคลทั่วไป) */
    public static function findByCode(string $code): ?array
    {
        if (!self::validCode($code)) {
            return null;
        }

        return Database::instance()->fetch(
            "SELECT id, name, qr_type, qr_content, status FROM qr_codes WHERE short_code = ? AND mode = 'dynamic' LIMIT 1",
            [$code]
        );
    }

    /** ปลายทางที่ถอดรหัสแล้ว เฉพาะ http/https (กันการ Redirect ไป javascript: หรือ scheme อื่น) */
    public static function destination(array $row): ?string
    {
        try {
            $url = Crypto::decrypt((string) $row['qr_content']);
        } catch (\Throwable) {
            return null;
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) && filter_var($url, FILTER_VALIDATE_URL) !== false ? $url : null;
    }

    /**
     * บันทึกการสแกน · ไม่นับบอต/ตัวสร้างพรีวิวลิงก์ และไม่นับซ้ำจากผู้สแกนเดิมภายใน DEDUPE_SECONDS วินาที
     * @return bool นับเป็นการสแกนใหม่หรือไม่
     */
    public static function recordScan(int $qrId, string $userAgent, string $ip): bool
    {
        $ua = mb_substr(trim($userAgent), 0, 255);
        if (self::isBot($ua)) {
            return false;
        }
        $db = Database::instance();
        $now = Database::now();
        $hash = substr(hash_hmac('sha256', date('Y-m-d') . '|' . $ip . '|' . $ua, self::secret()), 0, 16);
        $recent = $db->fetchColumn(
            'SELECT COUNT(*) FROM qr_scan_logs WHERE qr_code_id = ? AND visitor_hash = ? AND scanned_at >= ?',
            [$qrId, $hash, date('Y-m-d H:i:s', time() - self::DEDUPE_SECONDS)]
        );
        if ((int) $recent > 0) {
            return false;
        }
        [$device, $os, $browser] = self::parseAgent($ua);
        $db->insert('qr_scan_logs', [
            'qr_code_id' => $qrId,
            'scanned_at' => $now,
            'device' => $device,
            'os' => $os,
            'browser' => $browser,
            'user_agent' => $ua !== '' ? $ua : null,
            'visitor_hash' => $hash,
        ]);
        $db->query('UPDATE qr_codes SET scan_count = scan_count + 1, last_scanned_at = ? WHERE id = ?', [$now, $qrId]);

        return true;
    }

    public static function isBot(string $ua): bool
    {
        if ($ua === '') {
            return false;
        }

        return preg_match('/bot\b|bot\/|crawler|spider|slurp|facebookexternalhit|facebookcatalog|embedly|preview|whatsapp|telegrambot|discordbot|'
            . 'skypeuripreview|bitlybot|curl\/|wget\/|python-requests|python-urllib|go-http-client|okhttp|java\/|libwww|httpclient|headlesschrome|lighthouse/i', $ua) === 1;
    }

    /** @return array{0:string,1:string,2:string} [device, os, browser] */
    public static function parseAgent(string $ua): array
    {
        $os = match (true) {
            (bool) preg_match('/iPhone|iPad|iPod/i', $ua) => 'iOS',
            (bool) preg_match('/Android/i', $ua) => 'Android',
            (bool) preg_match('/Windows/i', $ua) => 'Windows',
            (bool) preg_match('/Mac OS X|Macintosh/i', $ua) => 'macOS',
            (bool) preg_match('/CrOS/i', $ua) => 'ChromeOS',
            (bool) preg_match('/Linux/i', $ua) => 'Linux',
            default => 'อื่น ๆ',
        };
        $device = match (true) {
            (bool) preg_match('/iPad|Tablet|PlayBook|Silk|Kindle/i', $ua),
            str_contains($ua, 'Android') && !str_contains($ua, 'Mobile') => 'tablet',
            (bool) preg_match('/Mobi|iPhone|iPod|Android|Windows Phone/i', $ua) => 'mobile',
            in_array($os, ['Windows', 'macOS', 'Linux', 'ChromeOS'], true) => 'desktop',
            default => 'other',
        };
        // แอปที่สแกนแล้วเปิดในเบราว์เซอร์ของแอปเอง (LINE, Facebook) แยกให้เห็นชัด
        $browser = match (true) {
            (bool) preg_match('/\bLine\//', $ua) => 'LINE',
            (bool) preg_match('/FBAN|FBAV|FB_IAB/', $ua) => 'Facebook',
            (bool) preg_match('/Edg(e|A|iOS)?\//', $ua) => 'Edge',
            (bool) preg_match('/SamsungBrowser/', $ua) => 'Samsung',
            (bool) preg_match('/OPR\/|Opera/', $ua) => 'Opera',
            (bool) preg_match('/Firefox|FxiOS/', $ua) => 'Firefox',
            (bool) preg_match('/Chrome|CriOS/', $ua) => 'Chrome',
            (bool) preg_match('/Safari/', $ua) => 'Safari',
            default => 'อื่น ๆ',
        };

        return [$device, $os, $browser];
    }

    // ------------------------------------------------------------------ สถิติ

    /**
     * สถิติการสแกน
     * @param list<int>|null $qrIds null = ทุก QR (ผู้มีสิทธิ์ดูทั้งหมด), [] = ไม่มีรายการ
     * @return array{days:int, total:int, unique:int, today:int, daily:list<array{date:string,n:int}>, devices:array<string,int>,
     *               os:array<string,int>, browsers:array<string,int>, hours:list<int>, first:?string, last:?string}
     */
    public static function stats(?array $qrIds, int $days): array
    {
        $days = array_key_exists($days, self::RANGES) ? $days : 30;
        $from = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
        $empty = [
            'days' => $days, 'total' => 0, 'unique' => 0, 'today' => 0, 'daily' => self::emptyDaily($from, $days),
            'devices' => array_fill_keys(array_keys(self::DEVICES), 0), 'os' => [], 'browsers' => [], 'hours' => array_fill(0, 24, 0),
            'first' => null, 'last' => null,
        ];
        if ($qrIds === []) {
            return $empty;
        }
        [$scope, $params] = self::idScope($qrIds);
        $where = "{$scope} AND l.scanned_at >= ?";
        $params[] = $from . ' 00:00:00';
        $db = Database::instance();

        $sum = $db->fetch("SELECT COUNT(*) AS total, COUNT(DISTINCT l.visitor_hash, DATE(l.scanned_at)) AS uniq,
                COALESCE(SUM(DATE(l.scanned_at) = CURDATE()), 0) AS today, MIN(l.scanned_at) AS first, MAX(l.scanned_at) AS last
            FROM qr_scan_logs l WHERE {$where}", $params) ?? [];
        $out = $empty;
        $out['total'] = (int) ($sum['total'] ?? 0);
        $out['unique'] = (int) ($sum['uniq'] ?? 0);
        $out['today'] = (int) ($sum['today'] ?? 0);
        $out['first'] = $sum['first'] ?? null;
        $out['last'] = $sum['last'] ?? null;
        if ($out['total'] === 0) {
            return $out;
        }

        $daily = [];
        foreach ($db->fetchAll("SELECT DATE(l.scanned_at) AS d, COUNT(*) AS n FROM qr_scan_logs l WHERE {$where} GROUP BY DATE(l.scanned_at)", $params) as $r) {
            $daily[$r['d']] = (int) $r['n'];
        }
        foreach ($out['daily'] as $i => $d) {
            $out['daily'][$i]['n'] = $daily[$d['date']] ?? 0;
        }
        foreach ($db->fetchAll("SELECT l.device AS k, COUNT(*) AS n FROM qr_scan_logs l WHERE {$where} GROUP BY l.device", $params) as $r) {
            $out['devices'][$r['k']] = (int) $r['n'];
        }
        foreach (['os' => 'os', 'browsers' => 'browser'] as $key => $col) {
            foreach ($db->fetchAll("SELECT l.{$col} AS k, COUNT(*) AS n FROM qr_scan_logs l WHERE {$where} GROUP BY l.{$col} ORDER BY n DESC LIMIT 8", $params) as $r) {
                $out[$key][$r['k'] !== '' ? $r['k'] : 'อื่น ๆ'] = (int) $r['n'];
            }
        }
        foreach ($db->fetchAll("SELECT HOUR(l.scanned_at) AS h, COUNT(*) AS n FROM qr_scan_logs l WHERE {$where} GROUP BY HOUR(l.scanned_at)", $params) as $r) {
            $out['hours'][(int) $r['h']] = (int) $r['n'];
        }

        return $out;
    }

    /**
     * Dynamic QR ที่ถูกสแกนมากที่สุดในช่วงเวลา
     * @param list<int>|null $qrIds
     * @return list<array{id:int,name:string,qr_type:string,status:string,n:int}>
     */
    public static function top(?array $qrIds, int $days, int $limit = 10): array
    {
        if ($qrIds === []) {
            return [];
        }
        $days = array_key_exists($days, self::RANGES) ? $days : 30;
        [$scope, $params] = self::idScope($qrIds);
        $params[] = date('Y-m-d', strtotime('-' . ($days - 1) . ' days')) . ' 00:00:00';

        return Database::instance()->fetchAll(
            "SELECT q.id, q.name, q.qr_type, q.status, COUNT(*) AS n FROM qr_scan_logs l JOIN qr_codes q ON q.id = l.qr_code_id
             WHERE {$scope} AND l.scanned_at >= ? GROUP BY q.id, q.name, q.qr_type, q.status ORDER BY n DESC, q.id DESC LIMIT " . max(1, min(50, $limit)),
            $params
        );
    }

    /** การสแกนล่าสุดของ QR หนึ่งรายการ (ไม่มี IP / visitor_hash) @return list<array> */
    public static function recent(int $qrId, int $limit = 20): array
    {
        return Database::instance()->fetchAll(
            'SELECT scanned_at, device, os, browser FROM qr_scan_logs WHERE qr_code_id = ? ORDER BY id DESC LIMIT ' . max(1, min(100, $limit)),
            [$qrId]
        );
    }

    // ------------------------------------------------------------------ ภายใน

    /** @param list<int>|null $qrIds @return array{string, list<mixed>} */
    private static function idScope(?array $qrIds): array
    {
        if ($qrIds === null) {
            return ['1 = 1', []];
        }
        $ids = array_values(array_unique(array_map('intval', $qrIds)));

        return ['l.qr_code_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids];
    }

    /** @return list<array{date:string,n:int}> */
    private static function emptyDaily(string $from, int $days): array
    {
        $out = [];
        $t = strtotime($from);
        for ($i = 0; $i < $days; $i++) {
            $out[] = ['date' => date('Y-m-d', strtotime("+{$i} days", $t)), 'n' => 0];
        }

        return $out;
    }

    private static function secret(): string
    {
        // แยกคีย์ใช้งานจากคีย์เข้ารหัสหลัก (ไม่ใช้คีย์เดียวกันตรง ๆ)
        return hash_hmac('sha256', 'qr-scan-visitor', Crypto::key(), true);
    }
}
