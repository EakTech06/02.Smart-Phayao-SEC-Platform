<?php

declare(strict_types=1);

namespace Modules\Budget\Services;

use Core\Database;
use Modules\CoreAdmin\Services\NotificationService;

/**
 * แจ้งเตือนตามเหตุการณ์ของรายงาน ปว. (Phase 6.6) ผ่าน Core NotificationService (กระดิ่ง + Telegram, บางเรื่องส่งอีเมล)
 * - ส่งรายงาน / ส่งฉบับแก้ไข → ผู้ตรวจลำดับ 1
 * - ผ่านลำดับ 1 / 2 → ผู้ตรวจลำดับถัดไป
 * - ส่งกลับแก้ไข / อนุมัติ → ครูเจ้าของรายงาน (อีเมลด้วย)
 * ทุกการแจ้งจองแถวใน budget_service_report_reminders ก่อน (dedupe_key UNIQUE) จึงไม่แจ้งซ้ำแม้เรียกซ้ำ
 * แจ้งไม่สำเร็จต้องไม่ทำให้การส่ง/ตรวจรายงานล้ม (ผู้เรียกครอบ try/catch ผ่าน safely())
 */
final class ServiceReportNotifier
{
    public const TYPE = 'budget';

    /** ครูส่งรายงาน (cycle 1) หรือส่งฉบับแก้ไข (cycle > 1) */
    public static function submitted(int $reportId): int
    {
        $r = self::report($reportId);
        if ($r === null) {
            return 0;
        }
        $resubmit = (int) $r['cycle_no'] > 1;
        $alert = $resubmit ? 'resubmitted' : 'new';

        return self::send(self::reviewersOf(1, (int) $r['user_id']), $alert, $r, ['cycle' => (int) $r['cycle_no'], 'step' => 1],
            ($resubmit ? 'รายงาน ปว. ฉบับแก้ไขรอตรวจ: ' : 'รายงาน ปว. รอตรวจ: ') . self::subject($r),
            ServiceReportReviewService::STEPS[1]['label'] . ($resubmit ? ' · ส่งครั้งที่ ' . (int) $r['cycle_no'] : '') . ((int) $r['is_late'] === 1 ? ' · ส่งล่าช้า ' . (int) $r['late_days'] . ' วัน' : ''),
            false);
    }

    /** ผลการตรวจ: $to = สถานะใหม่ของรายงาน */
    public static function decided(int $reportId, string $to): int
    {
        $r = self::report($reportId);
        if ($r === null) {
            return 0;
        }
        $cycle = (int) $r['cycle_no'];
        $owner = [(int) $r['user_id']];
        if ($to === 'revision_required') {
            $last = ServiceReportReviewService::lastReturn($reportId);
            $step = (int) ($last['step'] ?? 0);

            return self::send($owner, 'returned', $r, ['cycle' => $cycle, 'step' => $step],
                'รายงาน ปว. ถูกส่งกลับแก้ไข: ' . self::subject($r),
                'เหตุผล: ' . mb_substr((string) ($last['comment'] ?? ''), 0, 500) . ' · อัปโหลดฉบับแก้ไข แล้วลงนามและส่งอีกครั้ง', true);
        }
        if ($to === 'approved') {
            return self::send($owner, 'approved', $r, ['cycle' => $cycle, 'step' => 3],
                'รายงาน ปว. ได้รับอนุมัติแล้ว: ' . self::subject($r), $r['doc_no'] !== null ? 'ลงนามครบ 4 ลำดับ · เลขที่เอกสาร ' . $r['doc_no'] : null, true);
        }
        $next = (int) $r['current_step'];
        if (!isset(ServiceReportReviewService::STEPS[$next])) {
            return 0;
        }

        return self::send(self::reviewersOf($next, (int) $r['user_id']), 'next_step', $r, ['cycle' => $cycle, 'step' => $next],
            'รายงาน ปว. รอ' . ServiceReportReviewService::STEPS[$next]['label'] . ': ' . self::subject($r),
            'ผ่าน' . ServiceReportReviewService::STEPS[$next - 1]['label'] . 'แล้ว', false);
    }

    /** ผู้ดูแลระบบอัปโหลดไฟล์แทนให้ (รายงานยังไม่ส่ง) */
    public static function fileReplaced(int $reportId, string $reason): int
    {
        $r = self::report($reportId);

        return $r === null ? 0 : self::send([(int) $r['user_id']], 'file_replaced', $r, ['version' => (int) $r['current_version']],
            'ผู้ดูแลระบบเปลี่ยนไฟล์รายงาน ปว. ให้แล้ว: ' . self::subject($r), 'เหตุผล: ' . $reason . ' · ตรวจสอบไฟล์ แล้วลงนามและส่งรายงาน', true);
    }

    /** ผู้ดูแลระบบลบรายงาน */
    public static function deleted(int $reportId, string $deletedAt, string $reason): int
    {
        $r = self::report($reportId, true);

        return $r === null ? 0 : self::send([(int) $r['user_id']], 'deleted', $r, ['at' => $deletedAt],
            'รายงาน ปว. ถูกลบโดยผู้ดูแลระบบ: ' . self::subject($r), 'เหตุผล: ' . $reason . ' · หากต้องส่งใหม่ เปิดหน้ารายงานแล้วอัปโหลดไฟล์อีกครั้ง', true);
    }

    /** เรียกแจ้งเตือนโดยไม่ให้ข้อผิดพลาดกระทบงานหลัก */
    public static function safely(callable $fn): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            error_log('[budget notify] ' . $e->getMessage());
        }
    }

    /**
     * ผู้ตรวจของลำดับ: ใช้ผู้ที่ได้รับมอบหมายรายบุคคล (สิทธิ์รายบุคคล รวมผู้ปฏิบัติแทน) ก่อน
     * ถ้าไม่มีจึงแจ้งผู้มีสิทธิ์ผ่านบทบาท (เช่น ผู้ดูแลระบบสูงสุด) · ไม่แจ้งเจ้าของรายงาน
     * @return list<int>
     */
    public static function reviewersOf(int $step, ?int $excludeUserId = null): array
    {
        $holders = ServiceReportReviewService::holders()[$step] ?? [];
        $assigned = array_filter($holders, static fn (array $h): bool => (int) $h['via_role'] === 0);
        $ids = array_map(static fn (array $h): int => (int) $h['id'], $assigned !== [] ? $assigned : $holders);

        return array_values(array_filter($ids, static fn (int $id): bool => $id !== $excludeUserId));
    }

    /**
     * จองแล้วแจ้ง: ผู้รับแต่ละคนจองแถว dedupe ก่อน (INSERT IGNORE) แจ้งเฉพาะคนที่จองสำเร็จ
     * @param list<int> $userIds
     * @param array<string, int|string> $context ส่วนของ dedupe key นอกจาก alert/report/ผู้รับ
     */
    public static function send(array $userIds, string $alert, array $r, array $context, string $title, ?string $message, bool $email,
        ?string $link = null): int
    {
        $db = Database::instance();
        $link ??= ServiceReportLookup::BASE_URL . '/assignments/' . (int) $r['assignment_id'];
        $sent = 0;
        foreach (array_unique(array_map('intval', $userIds)) as $userId) {
            if ($userId <= 0) {
                continue;
            }
            $key = hash('sha256', implode('|', [$alert, (int) ($r['period_id'] ?? 0), (int) ($r['assignment_id'] ?? 0), (int) ($r['id'] ?? 0),
                json_encode($context), $userId]));
            $claimed = $db->query(
                'INSERT IGNORE INTO budget_service_report_reminders
                   (dedupe_key, alert_key, period_id, assignment_id, report_id, recipient_user_id, channels)
                 VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$key, $alert, $r['period_id'] ?? null, $r['assignment_id'] ?? null, $r['id'] ?? null, $userId, $email ? 'app+email' : 'app']
            )->rowCount() === 1;
            if (!$claimed) {
                continue;
            }
            if (NotificationService::notify([$userId], self::TYPE, $title, $message, $link, $email) === 0) {
                continue; // บัญชีไม่ใช้งาน: เก็บแถวจองไว้ (ไม่พยายามซ้ำ)
            }
            $sent++;
            $nid = $db->fetchColumn('SELECT MAX(id) FROM notifications WHERE user_id = ? AND type = ? AND title = ?',
                [$userId, self::TYPE, mb_substr($title, 0, 255)]);
            if ($nid !== null) {
                $db->query('UPDATE budget_service_report_reminders SET notification_id = ? WHERE dedupe_key = ?', [(int) $nid, $key]);
            }
        }

        return $sent;
    }

    /** ประวัติการแจ้งเตือนของงาน/รายงาน (ใหม่ → เก่า) */
    public static function historyFor(int $assignmentId): array
    {
        return Database::instance()->fetchAll(
            "SELECT m.*, COALESCE(NULLIF(TRIM(CONCAT(COALESCE(e.first_name, ''), ' ', COALESCE(e.last_name, ''))), ''), u.username) AS recipient_name
             FROM budget_service_report_reminders m
             JOIN users u ON u.id = m.recipient_user_id
             LEFT JOIN employees e ON e.id = u.employee_id
             WHERE m.assignment_id = ? ORDER BY m.id DESC LIMIT 100",
            [$assignmentId]
        );
    }

    public const ALERT_LABELS = [
        'new' => 'แจ้งผู้ตรวจ: มีรายงานใหม่', 'resubmitted' => 'แจ้งผู้ตรวจ: ส่งฉบับแก้ไข', 'next_step' => 'แจ้งผู้ตรวจลำดับถัดไป',
        'returned' => 'แจ้งครู: ส่งกลับแก้ไข', 'approved' => 'แจ้งครู: อนุมัติแล้ว',
        'file_replaced' => 'แจ้งครู: ผู้ดูแลเปลี่ยนไฟล์', 'deleted' => 'แจ้งครู: ผู้ดูแลลบรายงาน',
        'd3' => 'เตือนก่อนครบกำหนด 3 วัน', 'd1' => 'เตือนก่อนครบกำหนด 1 วัน', 'd0' => 'เตือนวันครบกำหนด', 'overdue' => 'แจ้งเลยกำหนดส่ง',
        'overdue_summary' => 'สรุปผู้ยังไม่ส่ง', 'stale' => 'เตือนผู้ตรวจ: ค้างตรวจ', 'revision_stale' => 'เตือนครู: ยังไม่ส่งฉบับแก้ไข',
    ];

    public static function alertLabel(string $key): string
    {
        return self::ALERT_LABELS[$key] ?? (preg_match('/^d(\d+)$/', $key, $m) === 1 ? 'เตือนก่อนครบกำหนด ' . $m[1] . ' วัน' : $key);
    }

    private static function report(int $reportId, bool $withDeleted = false): ?array
    {
        return Database::instance()->fetch(
            'SELECT r.*, a.room_name, a.teacher_name, p.report_month, p.due_date
             FROM budget_service_reports r
             JOIN budget_service_report_assignments a ON a.id = r.assignment_id
             JOIN budget_service_report_periods p ON p.id = r.period_id
             WHERE r.id = ?' . ($withDeleted ? '' : ' AND r.deleted_at IS NULL'),
            [$reportId]
        );
    }

    private static function subject(array $r): string
    {
        return ServiceReportLookup::monthLabel((string) $r['report_month']) . ' · ' . $r['room_name'] . ' · ' . $r['teacher_name'];
    }
}
