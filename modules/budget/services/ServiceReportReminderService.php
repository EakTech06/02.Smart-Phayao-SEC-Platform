<?php

declare(strict_types=1);

namespace Modules\Budget\Services;

use Core\Database;
use Modules\CoreAdmin\Services\NotificationService;

/**
 * แจ้งเตือนรายวันของรายงาน ปว. (Phase 6.6)
 * - ใกล้ครบกำหนดส่ง (ค่าตั้ง remind_days ค่าเริ่มต้น 3, 1, 0 วัน) → ครูที่ยังไม่ส่ง (ไม่มีรายงาน / ยังเป็นร่าง) · อีเมลด้วย
 * - เลยกำหนดส่ง → ครูที่ยังไม่ส่ง (ครั้งเดียวต่องาน) + สรุปจำนวนให้ผู้ดูแลผู้รับผิดชอบรายงาน (ครั้งเดียวต่อรอบ)
 * - ค้างตรวจ (ค่าตั้ง review_stale_days) → ผู้ตรวจลำดับปัจจุบัน (ครั้งเดียวต่อรายงาน/รอบการส่ง/ลำดับ)
 * - ถูกส่งกลับแล้วยังไม่ส่งฉบับแก้ไขเกินจำนวนวันเดียวกัน → ครู (ครั้งเดียวต่อรอบการส่ง)
 * ถ้าระบบไม่ได้ตรวจในวันที่ตรงพอดี จะแจ้งระดับที่ใกล้ที่สุดแทน (เช่น ข้ามวัน d3 ไปตรวจตอนเหลือ 2 วัน → แจ้ง d3)
 * ตรวจวันละครั้ง (เรียกจากหน้า ปว. / แดชบอร์ด หรือ tools/budget_reminder.php ผ่าน cron)
 */
final class ServiceReportReminderService
{
    private const CHECKED_KEY = 'budget.service_reports.checked_on';

    /** ตรวจวันละครั้ง — ล้มเหลวได้โดยไม่กระทบหน้าที่เรียก @return int|null null = วันนี้ตรวจแล้ว */
    public static function runDaily(): ?int
    {
        $today = date('Y-m-d');
        try {
            $db = Database::instance();
            $db->query(
                "INSERT IGNORE INTO settings (setting_group, setting_key, setting_value, value_type, description)
                 VALUES ('budget', ?, NULL, 'string', 'วันที่ตรวจแจ้งเตือนรายงาน ปว. ครั้งล่าสุด (ระบบบันทึกเอง)')",
                [self::CHECKED_KEY]
            );
            $claimed = $db->query(
                'UPDATE settings SET setting_value = ? WHERE setting_key = ? AND (setting_value IS NULL OR setting_value <> ?)',
                [$today, self::CHECKED_KEY, $today]
            )->rowCount() === 1;

            return $claimed ? self::run($today) : null;
        } catch (\Throwable $e) {
            error_log('budget service report reminder failed: ' . $e->getMessage());

            return null;
        }
    }

    /** @return int จำนวนการแจ้งเตือนที่ส่ง */
    public static function run(?string $today = null): int
    {
        $today ??= date('Y-m-d');

        return self::deadlines($today) + self::staleReviews($today) + self::staleRevisions($today);
    }

    /** ระดับการเตือนตามจำนวนวันที่เหลือ (d3 / d1 / d0 / overdue) หรือ null เมื่อยังไม่ถึงช่วงเตือน */
    public static function alertKey(int $daysLeft): ?string
    {
        if ($daysLeft < 0) {
            return 'overdue';
        }
        $levels = ServiceReportLookup::remindDays();
        sort($levels);
        foreach ($levels as $level) {
            if ($daysLeft <= $level) {
                return 'd' . $level;
            }
        }

        return null;
    }

    /** เตือนกำหนดส่ง / เลยกำหนด ของรอบที่เปิดรับอยู่ */
    public static function deadlines(string $today): int
    {
        $db = Database::instance();
        $window = max([0, ...ServiceReportLookup::remindDays()]);
        $rows = $db->fetchAll(
            "SELECT a.id AS assignment_id, a.period_id, a.employee_id, a.room_code, a.room_name, a.teacher_name,
                    COALESCE(a.user_id, (SELECT u.id FROM users u WHERE u.employee_id = a.employee_id AND u.status = 'active' AND u.deleted_at IS NULL ORDER BY u.id LIMIT 1)) AS user_id,
                    p.report_month, p.due_date, DATEDIFF(p.due_date, ?) AS days_left, r.id AS report_id
             FROM budget_service_report_assignments a
             JOIN budget_service_report_periods p ON p.id = a.period_id AND p.deleted_at IS NULL AND p.status = 'open' AND p.opens_on <= ?
             LEFT JOIN budget_service_reports r ON r.assignment_id = a.id AND r.deleted_at IS NULL
             WHERE a.deleted_at IS NULL AND (r.id IS NULL OR r.status = 'draft') AND DATEDIFF(p.due_date, ?) <= ?
             ORDER BY p.id, a.id",
            [$today, $today, $today, $window]
        );
        $sent = 0;
        $overdueByPeriod = [];
        foreach ($rows as $row) {
            $level = self::alertKey((int) $row['days_left']);
            if ($level === null) {
                continue;
            }
            $month = ServiceReportLookup::monthLabel((string) $row['report_month']);
            $due = thai_date((string) $row['due_date'], false, true);
            // ไม่ใส่ report id ใน key: ครูสร้างร่างระหว่างช่วงเตือนต้องไม่ได้รับการเตือนระดับเดิมซ้ำ
            $ctx = ['period_id' => $row['period_id'], 'assignment_id' => $row['assignment_id']];
            if ($level === 'overdue') {
                $overdueByPeriod[(int) $row['period_id']][] = $row;
                $title = "เลยกำหนดส่งรายงาน ปว. เดือน{$month}: " . $row['room_code'];
                $message = "ครบกำหนดส่งเมื่อ {$due} ยังส่งได้ แต่ระบบจะบันทึกว่าส่งล่าช้า";
            } else {
                $days = (int) $row['days_left'];
                $title = 'ใกล้ครบกำหนดส่งรายงาน ปว. (' . ($days === 0 ? 'วันนี้' : "อีก {$days} วัน") . "): เดือน{$month} · " . $row['room_code'];
                $message = "ครบกำหนดส่ง {$due} · นักเรียนในความรับผิดชอบ " . $row['room_name'];
            }
            if ($row['user_id'] !== null) {
                $sent += ServiceReportNotifier::send([(int) $row['user_id']], $level, $ctx, [], $title, $message, true);
            }
        }
        foreach ($overdueByPeriod as $periodId => $list) {
            $sent += self::overdueSummary($periodId, $list);
        }

        return $sent;
    }

    /** สรุปผู้ยังไม่ส่งให้ผู้ดูแลผู้รับผิดชอบรายงาน (ครั้งเดียวต่อรอบ) */
    private static function overdueSummary(int $periodId, array $list): int
    {
        $managers = NotificationService::usersWithPermission(ServiceReportLookup::RESOURCE . '.manage_assignments_all');
        $first = $list[0];
        $teachers = count(array_unique(array_column($list, 'employee_id')));

        return ServiceReportNotifier::send($managers, 'overdue_summary', ['period_id' => $periodId], [],
            'เลยกำหนดส่งรายงาน ปว. เดือน' . ServiceReportLookup::monthLabel((string) $first['report_month']),
            "ยังไม่ส่ง {$teachers} คน (" . count($list) . ' ห้องบริการ) ครบกำหนดเมื่อ ' . thai_date((string) $first['due_date'], false, true),
            false, ServiceReportLookup::BASE_URL . '/periods/' . $periodId);
    }

    /** รายงานที่ค้างอยู่ในลำดับตรวจเกินกำหนด → ผู้ตรวจลำดับนั้น */
    public static function staleReviews(string $today): int
    {
        $stale = ServiceReportLookup::staleDays();
        if ($stale <= 0) {
            return 0;
        }
        $rows = Database::instance()->fetchAll(
            "SELECT r.*, a.room_code, a.teacher_name, p.report_month,
                    (SELECT MAX(rv.created_at) FROM budget_service_report_reviews rv WHERE rv.report_id = r.id AND rv.action <> 'opened') AS last_decision_at
             FROM budget_service_reports r
             JOIN budget_service_report_assignments a ON a.id = r.assignment_id
             JOIN budget_service_report_periods p ON p.id = r.period_id AND p.deleted_at IS NULL
             WHERE r.deleted_at IS NULL AND r.status IN ('submitted', 'under_review', 'reviewed', 'pending_final_approval')"
        );
        $sent = 0;
        foreach ($rows as $r) {
            $wait = self::daysSince(self::waitingSince($r), $today);
            $step = (int) $r['current_step'];
            if ($wait < $stale || !isset(ServiceReportReviewService::STEPS[$step])) {
                continue;
            }
            $sent += ServiceReportNotifier::send(ServiceReportNotifier::reviewersOf($step, (int) $r['user_id']), 'stale', $r,
                ['cycle' => (int) $r['cycle_no'], 'step' => $step],
                'รายงาน ปว. ค้าง' . ServiceReportReviewService::STEPS[$step]['label'] . " {$wait} วัน: " . ServiceReportLookup::monthLabel((string) $r['report_month']) . ' · ' . $r['room_code'],
                'ครู ' . $r['teacher_name'], false);
        }

        return $sent;
    }

    /** ถูกส่งกลับแล้วยังไม่ส่งฉบับแก้ไข → ครู */
    public static function staleRevisions(string $today): int
    {
        $stale = ServiceReportLookup::staleDays();
        if ($stale <= 0) {
            return 0;
        }
        $rows = Database::instance()->fetchAll(
            "SELECT r.*, a.room_code, p.report_month FROM budget_service_reports r
             JOIN budget_service_report_assignments a ON a.id = r.assignment_id AND a.deleted_at IS NULL
             JOIN budget_service_report_periods p ON p.id = r.period_id AND p.deleted_at IS NULL AND p.status = 'open'
             WHERE r.deleted_at IS NULL AND r.status = 'revision_required' AND r.status_changed_at IS NOT NULL"
        );
        $sent = 0;
        foreach ($rows as $r) {
            $days = self::daysSince((string) $r['status_changed_at'], $today);
            if ($days < $stale) {
                continue;
            }
            $sent += ServiceReportNotifier::send([(int) $r['user_id']], 'revision_stale', $r, ['cycle' => (int) $r['cycle_no']],
                'ยังไม่ส่งรายงาน ปว. ฉบับแก้ไข: ' . ServiceReportLookup::monthLabel((string) $r['report_month']) . ' · ' . $r['room_code'],
                "ถูกส่งกลับแก้ไขมาแล้ว {$days} วัน", true);
        }

        return $sent;
    }

    private static function waitingSince(array $r): ?string
    {
        $since = $r['last_decision_at'] ?? null;
        if ($since === null || ($r['last_submitted_at'] !== null && $r['last_submitted_at'] > $since)) {
            $since = $r['last_submitted_at'] ?? $r['status_changed_at'];
        }

        return $since !== null ? (string) $since : null;
    }

    private static function daysSince(?string $since, string $today): int
    {
        if ($since === null) {
            return 0;
        }

        return (int) (new \DateTimeImmutable(substr($since, 0, 10)))->diff(new \DateTimeImmutable($today))->format('%r%a');
    }
}
