<?php

declare(strict_types=1);

/**
 * แจ้งเตือนผ่าน Telegram Bot (ค่าจริงใส่ใน config/local.php ไม่เก็บใน Git)
 * - สร้าง Bot กับ @BotFather แล้วนำ token และชื่อผู้ใช้ของ Bot มาใส่
 * - driver: 'api' ส่งจริงผ่าน api.telegram.org, 'log' เขียนลง storage/logs/telegram.log (เครื่อง local/ทดสอบ)
 * - รับข้อความ /start จาก Bot ได้ 2 แบบ: ตั้ง Webhook (โฮสต์ต้องเป็น HTTPS) จากหน้าตั้งค่าระบบ
 *   หรือไม่ตั้ง Webhook แล้วระบบดึงข้อความเอง (getUpdates) เมื่อผู้ใช้กด "ตรวจสอบการเชื่อม" / รัน tools/telegram_worker.php
 */
return [
    'driver' => 'api',
    'bot_token' => '',
    'bot_username' => '', // ไม่ต้องมี @ เช่น PhayaoSecBot
    // คีย์ลับสำหรับ Webhook (ตรวจ header X-Telegram-Bot-Api-Secret-Token) ว่างไว้ = ใช้ค่าที่สร้างจาก app.key
    'webhook_secret' => '',
    'timeout' => 8,
];
