<?php

declare(strict_types=1);

namespace Modules\Academic\Services;

/** ค่าคงที่ของงานวิจัยและพัฒนานวัตกรรม */
final class ResearchLookup
{
    public const PERM_SUBMIT = 'academic.research.submit_own';
    public const PERM_READ_ALL = 'academic.research.read_all';
    /** หัวหน้างานวิจัยฯ: มอบหมายผู้ตรวจ และตรวจได้ทุกงาน */
    public const PERM_REVIEW = 'academic.research.review_all';
    /** ผู้ตรวจ: ตรวจเฉพาะงานที่ได้รับมอบหมาย */
    public const PERM_REVIEW_ASSIGNED = 'academic.research.review_assigned';
    public const PERM_MANAGE = 'academic.research.manage_all';

    public const KINDS = [
        'research' => 'ประเภทงานวิจัย',
        'innovation' => 'ประเภทสื่อนวัตกรรม',
    ];

    /** สถานะงานวิจัย: [ชื่อ, สี Bootstrap, ไอคอน] (ส่ง 2 รอบ: โครงร่าง → ฉบับสมบูรณ์ ไม่มีการลงนาม) */
    public const STATUSES = [
        'draft' => ['ร่าง', 'secondary', 'pencil'],
        'submitted' => ['ส่งแล้ว (รอตรวจสอบ)', 'info', 'send'],
        'reviewing' => ['กำลังตรวจสอบ', 'primary', 'search'],
        'revision' => ['ส่งกลับแก้ไข', 'warning', 'arrow-return-left'],
        'resubmitted' => ['ส่งฉบับแก้ไขแล้ว', 'info', 'arrow-repeat'],
        'outline_passed' => ['โครงร่างผ่าน (รอส่งฉบับสมบูรณ์)', 'success', 'check-circle'],
        'approved' => ['ผ่านการตรวจ (ฉบับสมบูรณ์)', 'success', 'patch-check'],
        'failed' => ['ไม่ผ่าน', 'danger', 'x-circle'],
        'cancelled' => ['ยกเลิก', 'dark', 'slash-circle'],
    ];

    /** รอบการส่ง: 1 = โครงร่าง, 2 = ฉบับสมบูรณ์ */
    public const PHASES = [1 => 'รอบที่ 1 โครงร่าง', 2 => 'รอบที่ 2 ฉบับสมบูรณ์'];
    public const PHASE_SHORT = [1 => 'โครงร่าง', 2 => 'ฉบับสมบูรณ์'];

    /** รอผู้ตรวจดำเนินการ */
    public const PENDING_REVIEW = ['submitted', 'resubmitted', 'reviewing'];
    /** ผ่านการตรวจฉบับสมบูรณ์ */
    public const APPROVED = ['approved'];

    /** ผู้ตรวจเปลี่ยนสถานะได้: ผลการตรวจ => สถานะต้นทางที่อนุญาต (pass = โครงร่างผ่าน / ผ่านฉบับสมบูรณ์ ตามรอบ) */
    public const REVIEW_TRANSITIONS = [
        'reviewing' => ['submitted', 'resubmitted'],
        'revision' => ['submitted', 'resubmitted', 'reviewing'],
        'pass' => ['submitted', 'resubmitted', 'reviewing'],
        'failed' => ['submitted', 'resubmitted', 'reviewing'],
        'cancelled' => ['submitted', 'resubmitted', 'reviewing', 'revision'],
    ];
    /** ผลการตรวจที่ต้องระบุหมายเหตุ/เหตุผล */
    public const NOTE_REQUIRED = ['revision', 'failed', 'cancelled'];

    /** ครูแก้ข้อมูลและอัปโหลดไฟล์ใหม่ได้ (โครงร่างผ่าน = อัปโหลดฉบับสมบูรณ์) */
    public const OWNER_EDITABLE = ['draft', 'revision', 'outline_passed'];
    /** ครูยกเลิกงานของตนเองได้ */
    public const OWNER_CANCELLABLE = ['draft', 'submitted', 'revision', 'outline_passed'];

    /** พิการซ้อน: เลือกประเภทย่อยอย่างน้อยกี่ประเภท */
    public const MULTIPLE = 'multiple';
    public const MULTIPLE_MIN = 2;
    public const SEMESTERS = [1 => 'ภาคเรียนที่ 1', 2 => 'ภาคเรียนที่ 2'];

    public const MAX_BYTES = 10 * 1024 * 1024;
    public const MAX_KEYWORDS = 10;

    /** วันที่แจ้งเตือนก่อนครบกำหนดส่ง (ค่าเริ่มต้น ผู้ดูแลปรับได้ในหน้าตั้งค่า) */
    public const REMIND_DAYS = [7, 3, 1];
    public const REMIND_SETTING = 'research.remind_days';
    public const REMIND_MAX_DAY = 60;
    public const REMIND_MAX_COUNT = 5;

    public const NOTIFY_TYPE = 'research';

    /** วันที่แจ้งเตือนล่วงหน้าที่ตั้งไว้ เรียงจากมากไปน้อย เช่น [7, 3, 1] @return list<int> */
    public static function remindDays(): array
    {
        $days = self::parseRemindDays((string) \Core\Setting::get(self::REMIND_SETTING, ''));

        return $days ?? self::REMIND_DAYS;
    }

    /** แปลง "7, 3, 1" → [7, 3, 1] (ไม่ซ้ำ 1-60 วัน ไม่เกิน 5 ค่า) null = รูปแบบไม่ถูกต้อง @return list<int>|null */
    public static function parseRemindDays(string $raw): ?array
    {
        $parts = preg_split('/[\s,\/]+/', trim($raw), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($parts === []) {
            return null;
        }
        $days = [];
        foreach ($parts as $p) {
            if (preg_match('/^\d{1,2}$/', $p) !== 1 || (int) $p < 1 || (int) $p > self::REMIND_MAX_DAY) {
                return null;
            }
            $days[(int) $p] = (int) $p;
        }
        if (count($days) > self::REMIND_MAX_COUNT) {
            return null;
        }
        rsort($days);

        return array_values($days);
    }

    public static function statusLabel(string $status): string
    {
        return self::STATUSES[$status][0] ?? $status;
    }

    public static function statusBadge(string $status): string
    {
        [$label, $color, $icon] = self::STATUSES[$status] ?? [$status, 'secondary', 'circle'];

        return '<span class="badge text-bg-' . e($color) . '"><i class="bi bi-' . e($icon) . ' me-1"></i>' . e($label) . '</span>';
    }

    /** ผลการตรวจที่แสดงในฟอร์ม */
    public static function reviewLabel(string $to, int $phase): string
    {
        return $to === 'pass' ? ($phase === 1 ? 'โครงร่างผ่าน (ให้ส่งฉบับสมบูรณ์ต่อ)' : 'ผ่านการตรวจ (ฉบับสมบูรณ์)') : self::statusLabel($to);
    }

    public static function phaseLabel(int $phase): string
    {
        return self::PHASES[$phase] ?? (string) $phase;
    }

    public static function phaseBadge(int $phase): string
    {
        return '<span class="badge rounded-pill ' . ($phase === 2 ? 'text-bg-primary' : 'text-bg-light border') . '">' . e(self::phaseLabel($phase)) . '</span>';
    }

    /** ประเภทย่อยของพิการซ้อน (ทุกประเภทยกเว้นพิการซ้อน) @return array<string, string> */
    public static function multipleSubtypes(): array
    {
        return array_diff_key(StudentLookup::DISABILITY_TYPES, [self::MULTIPLE => true]);
    }

    /** ข้อความประเภทความพิการ เช่น "บุคคลพิการซ้อน (ทางการเห็น, ทางการได้ยิน)" */
    public static function disabilityText(?string $type, array $subtypes = []): string
    {
        if ($type === null || $type === '') {
            return '-';
        }
        $label = StudentLookup::DISABILITY_TYPES[$type] ?? $type;
        if ($type === self::MULTIPLE && $subtypes !== []) {
            $label .= ' (' . implode(', ', array_map(static fn (string $d): string => StudentLookup::DISABILITY_TYPES[$d] ?? $d, $subtypes)) . ')';
        }

        return $label;
    }

    public static function semesterLabel(int $semester): string
    {
        return self::SEMESTERS[$semester] ?? (string) $semester;
    }
}
