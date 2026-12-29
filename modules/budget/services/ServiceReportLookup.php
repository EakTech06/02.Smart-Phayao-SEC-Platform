<?php

declare(strict_types=1);

namespace Modules\Budget\Services;

use Core\Exceptions\HttpException;
use Core\Rbac;
use Core\Setting;

/** ค่าคงที่ ค่าตั้งค่า และตัวช่วยร่วมของรายงานผลการเข้ารับบริการ (ปว.) */
final class ServiceReportLookup
{
    public const MODULE = 'budget';
    public const RESOURCE = 'budget.service_reports';
    public const BASE_URL = '/budget/service-reports';

    public const SETTING_DUE_DAY = 'budget.service_reports.due_day';
    public const SETTING_REMIND_DAYS = 'budget.service_reports.remind_days';
    public const SETTING_STALE_DAYS = 'budget.service_reports.review_stale_days';
    public const SETTING_AUTO_GENERATE = 'budget.service_reports.auto_generate';
    public const SETTING_MAX_MB = 'budget.service_reports.max_mb';
    public const SETTING_CONFIRM_TEXT = 'budget.service_reports.confirm_text';

    public const SETTING_SIGN_BOXES = 'budget.service_reports.sign_boxes';
    public const SETTING_SIGN_TEMPLATE = 'budget.service_reports.sign_template_file_id';

    public const SETTING_DOC_PREFIX = 'budget.service_reports.doc_prefix';
    public const DOC_LABEL = 'รายงานผลการเข้ารับบริการ (ปว.)';

    /** ผู้ลงนามใน PDF 4 ลำดับ (1 = ครู ลงนามตอนส่ง · 2-4 = ผู้ตรวจลำดับ 1-3) */
    public const SIGN_ORDERS = [
        1 => 'ครูผู้จัดทำ',
        2 => 'หัวหน้างานศูนย์ข้อมูลและระบบสารสนเทศ',
        3 => 'หัวหน้าฝ่ายบริหารงบประมาณ',
        4 => 'รองผู้อำนวยการสถานศึกษาฝ่ายบริหารงบประมาณ',
    ];

    /** รูปแบบที่ประทับเพิ่มเติม (ไม่บังคับ) แต่ละรายการมีกรอบของตัวเองแยกจากลายเซ็น */
    public const SIGN_EXTRAS = ['name' => 'ชื่อ-สกุล', 'position' => 'ตำแหน่ง', 'date' => 'วันที่ลงนาม'];
    /** ขนาดเล็กสุดของกรอบเพิ่มเติม (สัดส่วนของหน้า) ข้อความบรรทัดเดียวจึงเล็กกว่ากรอบลายเซ็นได้ */
    public const EXTRA_MIN_W = 0.05;
    public const EXTRA_MIN_H = 0.012;

    public const DEFAULT_CONFIRM_TEXT = 'ข้าพเจ้าขอยืนยันว่ารายงานการเข้ารับบริการของนักเรียนฉบับนี้ได้รับการตรวจสอบความถูกต้อง จัดทำครบถ้วน และลงนามอิเล็กทรอนิกส์ด้วยตนเอง';

    public const PERIOD_STATUSES = [
        'open' => ['เปิดรับรายงาน', 'success'],
        'closed' => ['ปิดรับรายงาน', 'secondary'],
    ];

    /** สถานะรายงาน (not_submitted / overdue คำนวณ ไม่เก็บในตาราง) */
    public const STATUSES = [
        'not_submitted' => ['ยังไม่ส่ง', 'secondary'],
        'draft' => ['ร่างรายงาน', 'light'],
        'submitted' => ['ส่งรายงานแล้ว', 'primary'],
        'under_review' => ['อยู่ระหว่างตรวจสอบ', 'info'],
        'revision_required' => ['ส่งกลับแก้ไข', 'warning'],
        'reviewed' => ['ผ่านการตรวจสอบ', 'info'],
        'pending_final_approval' => ['รออนุมัติขั้นสุดท้าย', 'primary'],
        'approved' => ['อนุมัติแล้ว', 'success'],
        'overdue' => ['เลยกำหนดส่ง', 'danger'],
    ];

    /** สถานะที่ถือว่า "ส่งแล้ว" (เข้าสู่การตรวจหรือผ่านแล้ว) */
    public const SENT_STATUSES = ['submitted', 'under_review', 'reviewed', 'pending_final_approval', 'approved'];

    /** วันที่ของเดือนถัดไปที่เป็นกำหนดส่ง (1-28 เพื่อให้มีทุกเดือน) */
    public static function dueDay(): int
    {
        $day = (int) Setting::get(self::SETTING_DUE_DAY, 5);

        return $day >= 1 && $day <= 28 ? $day : 5;
    }

    /** @return list<int> วันก่อนครบกำหนดที่แจ้งเตือน (0 = วันครบกำหนด) เรียงมากไปน้อย */
    public static function remindDays(): array
    {
        return self::parseRemindDays((string) Setting::get(self::SETTING_REMIND_DAYS, '3,1,0')) ?? [3, 1, 0];
    }

    /** @return list<int>|null null = รูปแบบไม่ถูกต้อง */
    public static function parseRemindDays(string $raw): ?array
    {
        $parts = array_filter(array_map('trim', explode(',', $raw)), static fn (string $p): bool => $p !== '');
        if ($parts === [] || count($parts) > 5) {
            return null;
        }
        $days = [];
        foreach ($parts as $p) {
            if (preg_match('/^\d{1,2}$/', $p) !== 1 || (int) $p > 30) {
                return null;
            }
            $days[] = (int) $p;
        }
        $days = array_values(array_unique($days));
        rsort($days);

        return $days;
    }

    public static function staleDays(): int
    {
        $d = (int) Setting::get(self::SETTING_STALE_DAYS, 3);

        return $d >= 1 && $d <= 60 ? $d : 3;
    }

    public static function autoGenerate(): bool
    {
        return (bool) Setting::get(self::SETTING_AUTO_GENERATE, true);
    }

    public static function maxMb(): int
    {
        $mb = (int) Setting::get(self::SETTING_MAX_MB, 20);

        return $mb >= 1 && $mb <= 20 ? $mb : 20; // FileService รับไม่เกิน 20 MB
    }

    public static function confirmText(): string
    {
        $t = trim((string) Setting::get(self::SETTING_CONFIRM_TEXT, ''));

        return $t !== '' ? $t : self::DEFAULT_CONFIRM_TEXT;
    }

    /** กำหนดส่งตามค่าตั้ง: วันที่ dueDay ของเดือนถัดจากเดือนที่รายงาน (ใช้วันจริง รองรับเดือน 28-31 วัน) */
    public static function defaultDueDate(string $reportMonth): string
    {
        $next = (new \DateTimeImmutable($reportMonth))->modify('first day of next month');

        return $next->setDate((int) $next->format('Y'), (int) $next->format('n'), self::dueDay())->format('Y-m-d');
    }

    /** 'YYYY-MM' หรือ 'YYYY-MM-DD' → วันที่ 1 ของเดือน (null = ไม่ถูกต้อง) */
    public static function normalizeMonth(string $value): ?string
    {
        if (preg_match('/^(\d{4})-(\d{2})(?:-\d{2})?$/', trim($value), $m) !== 1) {
            return null;
        }
        $year = (int) $m[1];
        $month = (int) $m[2];
        if ($year > 2400) {
            $year -= 543; // ผู้ใช้กรอกปี พ.ศ.
        }
        if ($month < 1 || $month > 12 || $year < 2000 || $year > 2100) {
            return null;
        }

        return sprintf('%04d-%02d-01', $year, $month);
    }

    /** "ตุลาคม 2569" */
    public static function monthLabel(string $reportMonth, bool $full = true): string
    {
        $ts = strtotime($reportMonth);
        if ($ts === false) {
            return '-';
        }
        $months = $full ? THAI_MONTHS : THAI_MONTHS_SHORT;

        return $months[(int) date('n', $ts)] . ' ' . ((int) date('Y', $ts) + 543);
    }

    public static function monthEnd(string $reportMonth): string
    {
        return (new \DateTimeImmutable($reportMonth))->modify('last day of this month')->format('Y-m-d');
    }

    /** เลยกำหนดส่งแล้วหรือไม่ (ส่งได้ถึงสิ้นวันกำหนดส่ง) */
    public static function isPastDue(string $dueDate, ?string $at = null): bool
    {
        return ($at ?? date('Y-m-d H:i:s')) > $dueDate . ' 23:59:59';
    }

    public static function statusBadge(string $status): string
    {
        [$label, $color] = self::STATUSES[$status] ?? [$status, 'secondary'];
        $text = in_array($color, ['light', 'warning', 'info'], true) ? ' text-dark' : '';

        return '<span class="badge text-bg-' . e($color) . $text . '">' . e($label) . '</span>';
    }

    /** ขอบเขตการดูที่กว้างที่สุด (all / service_unit / department / own / null) */
    public static function readScope(): ?string
    {
        return Rbac::scope(self::RESOURCE, 'read');
    }

    public static function canManagePeriods(): bool
    {
        return Rbac::can(self::RESOURCE . '.manage_periods_all');
    }

    /** แก้ไข ดึงกลับ ลบ และกู้คืนรายงานที่ครูส่ง */
    public static function canManageReports(): bool
    {
        return Rbac::can(self::RESOURCE . '.manage_reports_all');
    }

    public static function canManageAssignments(): bool
    {
        return Rbac::can(self::RESOURCE . '.manage_assignments_all');
    }

    /** เงื่อนไข SQL ของงานที่มอบหมายที่ผู้ใช้ดูได้ (alias ของ budget_service_report_assignments) */
    public static function assignmentScope(string $alias = 'a'): array
    {
        if (self::canManageAssignments()) {
            return ['1 = 1', []];
        }
        if (self::readScope() === null) {
            throw new HttpException(403);
        }

        return Rbac::scopeCondition(self::RESOURCE, 'read', $alias . '.department_id', $alias . '.user_id');
    }

    /** ดูงานที่มอบหมายรายการนี้ได้หรือไม่ (กัน IDOR) */
    public static function canViewAssignment(array $assignment): bool
    {
        return self::canManageAssignments() || Rbac::canAccessRecord(
            self::RESOURCE, 'read',
            $assignment['user_id'] !== null ? (int) $assignment['user_id'] : null,
            $assignment['department_id'] !== null ? (int) $assignment['department_id'] : null
        );
    }
}
