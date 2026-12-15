<?php

declare(strict_types=1);

namespace Core;

/**
 * Flash Message ส่วนกลาง สำหรับแสดงผ่าน SweetAlert2 (NotificationService.js) หลัง redirect (PRG)
 *
 * เก็บใน $_SESSION['flash_message'] = ['type' => ..., 'title' => ..., 'message' => ...]
 * แล้ว templates/flash_message.php ดึงออก (pull) ครั้งเดียว ส่งเป็น JSON ให้ JS แสดงผล
 * ข้อความจึงไม่แสดงซ้ำเมื่อ Refresh หน้าเว็บ
 *
 * ระบบเดิม Session::flash('success'|'error'|'warning'|'info', ...) ยังทำงานเหมือนเดิม
 * (แสดงเป็น Bootstrap Alert ผ่าน templates/alerts.php)
 *
 * ตัวอย่าง:
 *   Flash::success('บันทึกการแก้ไขเรียบร้อยแล้ว');
 *   Flash::error('ไม่สามารถบันทึกข้อมูลได้', 'บันทึกไม่สำเร็จ');
 *   return $this->redirect('/users');
 *
 * ข้อควรระวัง: ส่งข้อความสำหรับผู้ใช้เท่านั้น ห้ามส่ง SQL Error / Stack Trace (ให้เขียน log แยก)
 */
final class Flash
{
    public const SESSION_KEY = 'flash_message';

    public const TYPES = ['success', 'error', 'warning', 'info'];

    private const DEFAULT_TITLES = [
        'success' => 'สำเร็จ',
        'error' => 'ไม่สามารถดำเนินการได้',
        'warning' => 'คำเตือน',
        'info' => 'แจ้งให้ทราบ',
    ];

    private const MAX_TITLE = 120;
    private const MAX_MESSAGE = 500;
    private const MAX_QUEUE = 3;

    public static function success(string $message, ?string $title = null): void
    {
        self::set('success', $message, $title);
    }

    public static function error(string $message, ?string $title = null): void
    {
        self::set('error', $message, $title);
    }

    public static function warning(string $message, ?string $title = null): void
    {
        self::set('warning', $message, $title);
    }

    public static function info(string $message, ?string $title = null): void
    {
        self::set('info', $message, $title);
    }

    /**
     * เพิ่มข้อความเข้าคิว (สูงสุด MAX_QUEUE ข้อความ แสดงทีละหน้าต่างตามลำดับ)
     * ข้อความซ้ำ (ประเภท+ข้อความเดียวกัน) ไม่ถูกเพิ่มซ้ำ
     * รูปแบบใน Session ยังเป็นแบบเดียวกับเอกสาร: ['type','title','message'] เมื่อมีข้อความเดียว
     */
    public static function set(string $type, string $message, ?string $title = null): void
    {
        $type = in_array($type, self::TYPES, true) ? $type : 'info';
        $item = [
            'type' => $type,
            'title' => self::clip($title ?? self::DEFAULT_TITLES[$type], self::MAX_TITLE),
            'message' => self::clip($message, self::MAX_MESSAGE),
        ];
        $queue = self::queue();
        foreach ($queue as $existing) {
            if ($existing['type'] === $item['type'] && $existing['message'] === $item['message']) {
                return;
            }
        }
        $queue[] = $item;
        $queue = array_slice($queue, -self::MAX_QUEUE);
        $_SESSION[self::SESSION_KEY] = count($queue) === 1 ? $queue[0] : $queue;
    }

    public static function has(): bool
    {
        return self::queue() !== [];
    }

    /** อ่านแล้วลบทันที; คืนรายการข้อความที่ผ่านการตรวจรูปแบบแล้ว (ว่าง = ไม่มีข้อความ) */
    public static function pull(): array
    {
        $queue = self::queue();
        unset($_SESSION[self::SESSION_KEY]);

        return $queue;
    }

    public static function clear(): void
    {
        unset($_SESSION[self::SESSION_KEY]);
    }

    /** @return list<array{type:string,title:string,message:string}> */
    private static function queue(): array
    {
        $raw = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_array($raw)) {
            return [];
        }
        $items = array_key_exists('type', $raw) || array_key_exists('message', $raw) ? [$raw] : array_values($raw);
        $out = [];
        foreach ($items as $it) {
            if (!is_array($it)) {
                continue;
            }
            $type = in_array($it['type'] ?? null, self::TYPES, true) ? $it['type'] : 'info';
            $message = is_string($it['message'] ?? null) ? $it['message'] : '';
            $title = is_string($it['title'] ?? null) && $it['title'] !== '' ? $it['title'] : self::DEFAULT_TITLES[$type];
            if (trim($message) === '' && trim($title) === '') {
                continue;
            }
            $out[] = [
                'type' => $type,
                'title' => self::clip($title, self::MAX_TITLE),
                'message' => self::clip($message, self::MAX_MESSAGE),
            ];
        }

        return array_slice($out, -self::MAX_QUEUE);
    }

    private static function clip(string $text, int $max): string
    {
        $text = trim($text);

        return mb_strlen($text) > $max ? mb_substr($text, 0, $max - 1) . '…' : $text;
    }
}
