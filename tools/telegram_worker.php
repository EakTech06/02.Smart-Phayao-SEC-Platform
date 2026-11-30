<?php

declare(strict_types=1);

// ส่งการแจ้งเตือน Telegram ที่ค้างในคิว และดึงข้อความ /start จาก Bot (เมื่อไม่ได้ตั้ง Webhook)
// ปกติระบบส่งเองทันทีหลังตอบหน้าเว็บ สคริปต์นี้ใช้กับ cron เพื่อส่งซ้ำข้อความที่ล้มเหลวชั่วคราว เช่น ทุก 5 นาที
// php tools/telegram_worker.php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/core/bootstrap.php';

use Modules\CoreAdmin\Services\TelegramException;
use Modules\CoreAdmin\Services\TelegramService;

if (!TelegramService::isConfigured()) {
    echo "ยังไม่ได้ตั้งค่า Telegram (config telegram.bot_token / bot_username)\n";
    exit(0);
}

$polled = 0;
try {
    $polled = TelegramService::poll();
} catch (TelegramException $e) {
    // 409 = ตั้ง Webhook ไว้ ข้อความเข้าทาง Webhook อยู่แล้ว
    if (!str_contains($e->getMessage(), '409')) {
        fwrite(STDERR, 'ดึงข้อความไม่สำเร็จ: ' . $e->getMessage() . "\n");
    }
}
$sent = TelegramService::flush(200);
echo "ส่ง {$sent} ข้อความ · ประมวลผลข้อความจาก Bot {$polled} รายการ\n";
