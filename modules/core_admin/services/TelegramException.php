<?php

declare(strict_types=1);

namespace Modules\CoreAdmin\Services;

/** ข้อผิดพลาดจาก Telegram Bot API (permanent = ส่งซ้ำไม่ช่วย, blocked = ผู้ใช้บล็อก Bot, network = หยุดรอบนี้) */
final class TelegramException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly bool $permanent = false,
        public readonly bool $blocked = false,
        public readonly bool $network = false,
    ) {
        parent::__construct($message);
    }
}
