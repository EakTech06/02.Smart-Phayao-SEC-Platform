<?php

declare(strict_types=1);

namespace Modules\Budget\Services;

use Core\Audit;
use Core\Auth;
use Core\Database;
use Core\Exceptions\ValidationException;

/** ตั้งค่า ปว. (ตาราง settings ของ Core กลุ่ม budget) */
final class ServiceReportSettingsService
{
    /** @return array<string, mixed> ค่าปัจจุบันสำหรับฟอร์ม */
    public static function current(): array
    {
        return [
            'due_day' => ServiceReportLookup::dueDay(),
            'remind_days' => implode(', ', ServiceReportLookup::remindDays()),
            'review_stale_days' => ServiceReportLookup::staleDays(),
            'auto_generate' => ServiceReportLookup::autoGenerate(),
            'max_mb' => ServiceReportLookup::maxMb(),
            'confirm_text' => ServiceReportLookup::confirmText(),
        ];
    }

    public static function save(array $input): void
    {
        $errors = [];
        $int = static function (string $field, int $min, int $max, string $label) use ($input, &$errors): ?int {
            $raw = trim((string) ($input[$field] ?? ''));
            if (preg_match('/^\d{1,3}$/', $raw) !== 1 || (int) $raw < $min || (int) $raw > $max) {
                $errors[$field][] = "{$label} ต้องเป็นจำนวนเต็ม {$min} - {$max}";

                return null;
            }

            return (int) $raw;
        };
        $dueDay = $int('due_day', 1, 28, 'วันกำหนดส่ง');
        $stale = $int('review_stale_days', 1, 60, 'จำนวนวันค้างตรวจ');
        $maxMb = $int('max_mb', 1, 20, 'ขนาดไฟล์สูงสุด');
        $remind = ServiceReportLookup::parseRemindDays((string) ($input['remind_days'] ?? ''));
        if ($remind === null) {
            $errors['remind_days'][] = 'ใส่จำนวนวัน 0 - 30 คั่นด้วยจุลภาค ไม่เกิน 5 ค่า เช่น 3, 1, 0';
        }
        $confirm = trim((string) ($input['confirm_text'] ?? ''));
        if ($confirm === '' || mb_strlen($confirm) > 500) {
            $errors['confirm_text'][] = 'ข้อความยืนยันต้องมี 1 - 500 ตัวอักษร';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $new = [
            ServiceReportLookup::SETTING_DUE_DAY => [(string) $dueDay, 'int'],
            ServiceReportLookup::SETTING_REMIND_DAYS => [implode(',', $remind), 'string'],
            ServiceReportLookup::SETTING_STALE_DAYS => [(string) $stale, 'int'],
            ServiceReportLookup::SETTING_AUTO_GENERATE => [($input['auto_generate'] ?? '') === '1' ? '1' : '0', 'bool'],
            ServiceReportLookup::SETTING_MAX_MB => [(string) $maxMb, 'int'],
            ServiceReportLookup::SETTING_CONFIRM_TEXT => [$confirm, 'string'],
        ];
        $old = self::current();
        self::store($new);
        Audit::log('settings.updated', ServiceReportLookup::MODULE, 'settings', 'budget.service_reports', $old,
            array_map(static fn (array $v): string => $v[0], $new));
    }

    /** @param array<string, array{0: string, 1: string}> $values คีย์ => [ค่า, ชนิด] */
    public static function store(array $values): void
    {
        Database::instance()->transaction(static function (Database $db) use ($values): void {
            foreach ($values as $key => [$value, $type]) {
                $db->query(
                    "INSERT INTO settings (setting_group, setting_key, setting_value, value_type, updated_by)
                     VALUES ('budget', ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by), updated_at = NOW()",
                    [$key, $value, $type, Auth::id()]
                );
            }
        });
    }
}
