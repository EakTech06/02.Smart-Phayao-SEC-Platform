<?php

declare(strict_types=1);

// แจ้งเตือนรายงานผลการเข้ารับบริการ (ปว.): ใกล้ครบกำหนด (3/1/0 วัน) เลยกำหนด ค้างตรวจ และยังไม่ส่งฉบับแก้ไข
// ใช้กับ cron ได้ เช่น ทุกวัน 07:00 · ปกติระบบตรวจเองวันละครั้งเมื่อมีผู้เปิดหน้า ปว. หรือแดชบอร์ด
// php tools/budget_reminder.php          ตรวจถ้าวันนี้ยังไม่ได้ตรวจ
// php tools/budget_reminder.php --force  ตรวจทันที (แต่ละการแจ้งส่งครั้งเดียวอยู่แล้ว)

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/core/bootstrap.php';

use Modules\Budget\Services\ServiceReportReminderService;

$count = in_array('--force', $argv, true) ? ServiceReportReminderService::run() : ServiceReportReminderService::runDaily();
echo $count === null ? "วันนี้ตรวจแล้ว\n" : "แจ้งเตือน {$count} รายการ\n";
