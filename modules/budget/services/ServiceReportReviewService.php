<?php

declare(strict_types=1);

namespace Modules\Budget\Services;

use Core\Audit;
use Core\Auth;
use Core\Database;
use Core\Exceptions\HttpException;
use Core\Exceptions\ValidationException;
use Core\Rbac;

/**
 * การตรวจสอบ 3 ลำดับ / ส่งกลับแก้ไข / อนุมัติ (Phase 6.5)
 *
 *   submitted (รอลำดับ 1) → under_review (ลำดับ 1 เปิดตรวจแล้ว)
 *     → reviewed (ผ่านลำดับ 1 รอลำดับ 2) → pending_final_approval (ผ่านลำดับ 2 รอลำดับ 3) → approved
 *   ทุกลำดับ → revision_required → ครูส่งฉบับใหม่ → cycle_no + 1 → submitted (เริ่มลำดับ 1 ใหม่)
 *
 * - ผู้ตรวจแต่ละลำดับกำหนดรายบุคคลผ่านสิทธิ์ของ Core (user_permissions) · มอบหมายแทนชั่วคราว = สิทธิ์ที่มีวันหมดอายุ
 * - ประวัติการตรวจเพิ่มอย่างเดียว ไม่แก้ไข/ลบ · UNIQUE (report, cycle, step, decision) กันตัดสินซ้ำ
 * - "ผ่าน"/อนุมัติ = ลงนามใน PDF ลำดับ 2-4 ในขั้นเดียว (ยืนยันรหัสผ่าน) · ส่งกลับ = ยกเลิกลายเซ็นของฉบับนั้น (Phase 6.9.4)
 * - ล็อกแถวรายงาน (FOR UPDATE) และตรวจลำดับ/รอบที่ฟอร์มส่งมา กันข้ามลำดับและกดซ้ำ
 * - ผู้ส่งรายงานตรวจรายงานของตนเองไม่ได้
 */
final class ServiceReportReviewService
{
    public const STEPS = [
        1 => ['permission' => 'budget.service_reports.review1_all', 'label' => 'ตรวจสอบลำดับที่ 1', 'holder' => 'หัวหน้างานศูนย์ข้อมูลและระบบสารสนเทศ',
            'pass_label' => 'ผ่านและลงนาม', 'pass_to' => 'reviewed'],
        2 => ['permission' => 'budget.service_reports.review2_all', 'label' => 'ตรวจสอบลำดับที่ 2', 'holder' => 'หัวหน้าฝ่ายบริหารงบประมาณ',
            'pass_label' => 'ผ่านและลงนาม', 'pass_to' => 'pending_final_approval'],
        3 => ['permission' => 'budget.service_reports.approve_all', 'label' => 'อนุมัติขั้นสุดท้าย', 'holder' => 'รองผู้อำนวยการสถานศึกษาฝ่ายบริหารงบประมาณ',
            'pass_label' => 'อนุมัติและลงนาม', 'pass_to' => 'approved'],
    ];

    /** สถานะที่รอการตรวจ (มีลำดับปัจจุบัน 1-3) */
    public const ACTIVE_STATUSES = ['submitted', 'under_review', 'reviewed', 'pending_final_approval'];

    public const ACTIONS = [
        'opened' => ['เปิดตรวจ', 'secondary', 'eye'],
        'passed' => ['ผ่าน', 'success', 'check-circle'],
        'returned' => ['ส่งกลับแก้ไข', 'warning', 'arrow-return-left'],
    ];

    /** ลำดับที่ผู้ใช้มีสิทธิ์ตรวจ */
    public static function stepsFor(?int $userId = null): array
    {
        $steps = [];
        foreach (self::STEPS as $step => $s) {
            if (Rbac::can($s['permission'], $userId)) {
                $steps[] = $step;
            }
        }

        return $steps;
    }

    public static function isReviewer(?int $userId = null): bool
    {
        return self::stepsFor($userId) !== [];
    }

    /** ผู้ใช้ตรวจรายงานนี้ในลำดับปัจจุบันได้หรือไม่ */
    public static function canAct(array $report, ?int $userId = null): bool
    {
        $userId ??= Auth::id();
        $step = (int) $report['current_step'];

        return $userId !== null
            && $report['deleted_at'] === null
            && in_array($report['status'], self::ACTIVE_STATUSES, true)
            && isset(self::STEPS[$step])
            && (int) $report['user_id'] !== $userId
            && Rbac::can(self::STEPS[$step]['permission'], $userId);
    }

    /** เหตุผลที่ตรวจไม่ได้ (null = ตรวจได้ หรือไม่ใช่ผู้ตรวจของลำดับนี้) — ใช้แสดงข้อความในหน้ารายงาน */
    public static function ownReportNotice(array $report, ?int $userId = null): ?string
    {
        $userId ??= Auth::id();
        $step = (int) $report['current_step'];
        if (isset(self::STEPS[$step]) && in_array($report['status'], self::ACTIVE_STATUSES, true)
            && (int) $report['user_id'] === $userId && Rbac::can(self::STEPS[$step]['permission'], $userId)) {
            return 'รายงานนี้เป็นของคุณ ผู้ส่งรายงานตรวจรายงานของตนเองไม่ได้ ผู้ตรวจลำดับนี้คนอื่นต้องเป็นผู้ตรวจ';
        }

        return null;
    }

    /** บันทึกการเปิดตรวจ (ครั้งแรกของผู้ตรวจในลำดับ/รอบนั้น) · ลำดับ 1 เปลี่ยน submitted → under_review */
    public static function open(int $reportId): void
    {
        Database::instance()->transaction(static function (Database $db) use ($reportId): void {
            $r = $db->fetch('SELECT * FROM budget_service_reports WHERE id = ? FOR UPDATE', [$reportId]);
            if ($r === null || !self::canAct($r)) {
                return;
            }
            $step = (int) $r['current_step'];
            $seen = $db->fetchColumn(
                "SELECT 1 FROM budget_service_report_reviews WHERE report_id = ? AND cycle_no = ? AND step = ? AND action = 'opened' AND reviewer_user_id = ?",
                [$reportId, (int) $r['cycle_no'], $step, Auth::id()]
            );
            if ($seen !== null) {
                return;
            }
            $to = $step === 1 && $r['status'] === 'submitted' ? 'under_review' : $r['status'];
            self::record($db, $r, 'opened', null, $to);
            if ($to !== $r['status']) {
                $db->update('budget_service_reports', ['status' => $to, 'status_changed_at' => Database::now()], ['id' => $reportId]);
            }
        });
    }

    /**
     * ผ่าน / อนุมัติ / ส่งกลับแก้ไข
     * @param array{decision?: string, comment?: string, step?: string|int, cycle?: string|int, password?: string} $input
     * @param array<int|string, mixed> $boxInput ตำแหน่งกรอบลายเซ็นของผู้ตรวจ (ว่าง = ใช้ตำแหน่งที่บันทึกไว้)
     */
    public static function decide(int $reportId, array $input, array $boxInput = []): string
    {
        $decision = (string) ($input['decision'] ?? '');
        $comment = trim((string) ($input['comment'] ?? ''));
        if (!in_array($decision, ['passed', 'returned'], true)) {
            throw new ValidationException(['decision' => ['เลือกผลการตรวจ']]);
        }
        if ($decision === 'returned' && $comment === '') {
            throw new ValidationException(['comment' => ['ระบุเหตุผล/สิ่งที่ต้องแก้ไขเมื่อส่งกลับ']]);
        }
        if (mb_strlen($comment) > 2000) {
            throw new ValidationException(['comment' => ['ความคิดเห็นยาวไม่เกิน 2,000 ตัวอักษร']]);
        }

        self::assertDecidable(Database::instance()->fetch('SELECT * FROM budget_service_reports WHERE id = ?', [$reportId]), $input);
        if ($decision === 'returned') {
            $to = self::commitDecision($reportId, $input, $decision, $comment, null, null);
        } else {
            $ctx = ServiceReportSigningService::reviewContext($reportId);
            ServiceReportSigningService::confirmReview($ctx, $boxInput, (string) ($input['password'] ?? ''));
            // ประทับและอัปโหลดก่อนเปิดธุรกรรม (ไม่ล็อกแถวระหว่างรอ Google Drive) บันทึกไม่สำเร็จ = ทิ้งไฟล์ที่ประทับแล้ว
            $sign = static function (?array $document) use ($reportId, $input, $decision, $comment, $ctx): string {
                $signed = ServiceReportSigningService::signReview($ctx, $document) + ['version' => $ctx['version'], 'order' => $ctx['order']];
                try {
                    return self::commitDecision($reportId, $input, $decision, $comment, $signed, $document);
                } catch (\Throwable $e) {
                    ServiceReportSigningService::discard($signed);
                    throw $e;
                }
            };
            $to = $ctx['order'] === 4 ? ServiceReportSigningService::withDocumentNumber($sign) : $sign(null);
        }
        // แจ้งผู้ตรวจลำดับถัดไป / ครู (หลังบันทึกสำเร็จ · แจ้งไม่สำเร็จไม่กระทบผลการตรวจ)
        ServiceReportNotifier::safely(static fn () => ServiceReportNotifier::decided($reportId, $to));

        return $to;
    }

    /** ลำดับ/รอบตรงกับที่ฟอร์มเปิดไว้ และผู้ใช้เป็นผู้ตรวจลำดับปัจจุบัน (ตรวจก่อนลงนาม และตรวจซ้ำหลังล็อกแถว) */
    private static function assertDecidable(?array $r, array $input): void
    {
        if ($r === null) {
            throw new HttpException(404, 'ไม่พบรายงาน');
        }
        // ฟอร์มเปิดค้างไว้แล้วรายงานเปลี่ยนลำดับ/รอบ (มีผู้ตรวจคนอื่นตัดสินก่อน หรือครูส่งฉบับใหม่) → ไม่บันทึกทับ
        if ((int) ($input['step'] ?? 0) !== (int) $r['current_step'] || (int) ($input['cycle'] ?? 0) !== (int) $r['cycle_no']) {
            throw new ValidationException(['decision' => ['สถานะรายงานเปลี่ยนไปแล้ว (มีผู้ตรวจบันทึกผลก่อน หรือมีการส่งฉบับใหม่) โปรดตรวจสอบอีกครั้ง']]);
        }
        if (!self::canAct($r)) {
            throw new HttpException(403, 'คุณไม่มีสิทธิ์ตรวจรายงานนี้ในลำดับปัจจุบัน');
        }
    }

    /**
     * @param array|null $signed ผลจาก signReview() + version, order (null = ส่งกลับ)
     * @param array{doc_no: string, verify_token: string}|null $document
     */
    private static function commitDecision(int $reportId, array $input, string $decision, string $comment, ?array $signed, ?array $document): string
    {
        return Database::instance()->transaction(static function (Database $db) use ($reportId, $decision, $comment, $input, $signed, $document): string {
            $r = $db->fetch('SELECT * FROM budget_service_reports WHERE id = ? FOR UPDATE', [$reportId]);
            self::assertDecidable($r, $input);
            $step = (int) $r['current_step'];
            $now = Database::now();
            if ($decision === 'returned') {
                $to = 'revision_required';
                $update = ['status' => $to, 'current_step' => 0, 'revision_count' => (int) $r['revision_count'] + 1, 'status_changed_at' => $now];
                $fileState = 'returned';
            } else {
                $to = self::STEPS[$step]['pass_to'];
                $update = ['status' => $to, 'current_step' => $step + 1, 'status_changed_at' => $now];
                if ($to === 'approved') {
                    $update += ['approved_at' => $now, 'approved_by' => Auth::id(), 'signed_file_id' => (int) $signed['file']['id']] + $document;
                }
                $fileState = $to === 'approved' ? 'approved' : null;
            }
            $reviewId = self::record($db, $r, $decision, $comment !== '' ? $comment : null, $to);
            if ($signed !== null) {
                ServiceReportSigningService::record($db, $signed['version'], (int) $r['cycle_no'], $signed['order'], $signed, $reviewId);
            } else {
                ServiceReportSigningService::revoke($db, $r, 'ส่งกลับแก้ไข: ' . $comment);
            }
            $db->update('budget_service_reports', $update, ['id' => $reportId]);
            if ($fileState !== null && $r['current_file_id'] !== null) {
                $db->update('budget_service_report_files', ['state' => $fileState], ['id' => (int) $r['current_file_id']]);
            }
            Audit::log('budget.report.' . ($decision === 'returned' ? 'returned' : ($to === 'approved' ? 'approved' : 'passed')),
                ServiceReportLookup::MODULE, 'budget_service_reports', $reportId,
                ['status' => $r['status'], 'current_step' => $step],
                ['status' => $to, 'current_step' => $update['current_step'], 'cycle_no' => (int) $r['cycle_no'], 'comment' => $comment] + ($document !== null ? ['doc_no' => $document['doc_no']] : []));

            return $to;
        });
    }

    /**
     * ผู้ดูแลระบบดึงรายงานที่อยู่ระหว่างตรวจกลับให้ครูแก้ไข (ผลเหมือนผู้ตรวจส่งกลับ) เรียกภายในธุรกรรมที่ล็อกแถวรายงานแล้ว
     * ตรวจสิทธิ์ที่ ServiceReportManageService
     */
    public static function recall(Database $db, array $r, string $comment): void
    {
        if (!in_array($r['status'], self::ACTIVE_STATUSES, true)) {
            throw new ValidationException(['state' => ['รายงานนี้ไม่ได้อยู่ระหว่างการตรวจ']]);
        }
        $to = 'revision_required';
        self::record($db, $r, 'returned', $comment, $to);
        ServiceReportSigningService::revoke($db, $r, $comment);
        $db->update('budget_service_reports', ['status' => $to, 'current_step' => 0, 'revision_count' => (int) $r['revision_count'] + 1,
            'status_changed_at' => Database::now()], ['id' => (int) $r['id']]);
        $db->update('budget_service_report_files', ['state' => 'returned'], ['id' => (int) $r['current_file_id']]);
        Audit::log('budget.report.recalled', ServiceReportLookup::MODULE, 'budget_service_reports', (int) $r['id'],
            ['status' => $r['status'], 'current_step' => (int) $r['current_step']], ['status' => $to, 'cycle_no' => (int) $r['cycle_no'], 'comment' => $comment]);
    }

    /** ประวัติการตรวจทั้งหมด (เก่า → ใหม่) */
    public static function history(int $reportId): array
    {
        return Database::instance()->fetchAll(
            'SELECT rv.*, u.username, COALESCE(NULLIF(TRIM(CONCAT(COALESCE(e.first_name, \'\'), \' \', COALESCE(e.last_name, \'\'))), \'\'), u.username) AS reviewer_name,
                    v.version_no
             FROM budget_service_report_reviews rv
             JOIN users u ON u.id = rv.reviewer_user_id
             LEFT JOIN employees e ON e.id = u.employee_id
             LEFT JOIN budget_service_report_files v ON v.id = rv.report_file_id
             WHERE rv.report_id = ? ORDER BY rv.id',
            [$reportId]
        );
    }

    /** ความเห็นล่าสุดตอนส่งกลับ (ให้ครูเห็นว่าต้องแก้อะไร) */
    public static function lastReturn(int $reportId): ?array
    {
        $rows = array_filter(self::history($reportId), static fn (array $h): bool => $h['action'] === 'returned');

        return $rows === [] ? null : end($rows);
    }

    /** ผู้ถือสิทธิ์ตรวจของแต่ละลำดับ (บทบาท + สิทธิ์รายบุคคลที่ยังไม่หมดอายุ − สิทธิ์ที่ถูกระงับ) · delegated = สิทธิ์ชั่วคราว */
    public static function holders(): array
    {
        $db = Database::instance();
        $now = Database::now();
        $out = [];
        foreach (self::STEPS as $step => $s) {
            $out[$step] = $db->fetchAll(
                "SELECT u.id, u.username,
                        COALESCE(NULLIF(TRIM(CONCAT(COALESCE(e.first_name, ''), ' ', COALESCE(e.last_name, ''))), ''), u.username) AS name,
                        IF(SUM(src.expires_at IS NULL) > 0, NULL, MAX(src.expires_at)) AS expires_at, MAX(src.via_role) AS via_role
                 FROM (
                    SELECT ur.user_id, NULL AS expires_at, 1 AS via_role FROM user_roles ur
                    JOIN roles r ON r.id = ur.role_id AND r.is_active = 1
                    JOIN role_permissions rp ON rp.role_id = r.id JOIN permissions p ON p.id = rp.permission_id AND p.code = ?
                    UNION ALL
                    SELECT up.user_id, up.expires_at, 0 FROM user_permissions up JOIN permissions p ON p.id = up.permission_id AND p.code = ?
                    WHERE up.effect = 'allow' AND (up.expires_at IS NULL OR up.expires_at > ?)
                 ) src
                 JOIN users u ON u.id = src.user_id AND u.status = 'active' AND u.deleted_at IS NULL
                 LEFT JOIN employees e ON e.id = u.employee_id
                 WHERE NOT EXISTS (SELECT 1 FROM user_permissions d JOIN permissions dp ON dp.id = d.permission_id AND dp.code = ?
                                   WHERE d.user_id = u.id AND d.effect = 'deny' AND (d.expires_at IS NULL OR d.expires_at > ?))
                 GROUP BY u.id, u.username, e.first_name, e.last_name
                 ORDER BY via_role DESC, name",
                [$s['permission'], $s['permission'], $now, $s['permission'], $now]
            );
        }

        return $out;
    }

    /** คิวรายงานที่รอผู้ใช้ตรวจ (ลำดับที่ตนมีสิทธิ์ ไม่รวมรายงานของตนเอง) */
    public static function queue(?int $userId = null): array
    {
        $userId ??= Auth::id();
        $steps = self::stepsFor($userId);
        if ($steps === [] || $userId === null) {
            return [];
        }
        $in = implode(',', array_fill(0, count($steps), '?'));
        $status = implode(',', array_fill(0, count(self::ACTIVE_STATUSES), '?'));

        return Database::instance()->fetchAll(
            "SELECT r.*, a.teacher_name, a.room_code, a.room_name, a.student_count, p.report_month, p.due_date,
                    (SELECT MAX(rv.created_at) FROM budget_service_report_reviews rv WHERE rv.report_id = r.id AND rv.action <> 'opened') AS last_decision_at
             FROM budget_service_reports r
             JOIN budget_service_report_assignments a ON a.id = r.assignment_id
             JOIN budget_service_report_periods p ON p.id = r.period_id AND p.deleted_at IS NULL
             WHERE r.deleted_at IS NULL AND r.current_step IN ($in) AND r.status IN ($status) AND r.user_id <> ?
             ORDER BY r.current_step, r.last_submitted_at",
            [...$steps, ...self::ACTIVE_STATUSES, $userId]
        );
    }

    /** รายงานที่ผู้ใช้ตัดสินแล้วล่าสุด */
    public static function recentDecisions(int $limit = 30, ?int $userId = null): array
    {
        $userId ??= Auth::id();

        return Database::instance()->fetchAll(
            "SELECT rv.*, r.status AS report_status, r.assignment_id, a.teacher_name, a.room_name, p.report_month
             FROM budget_service_report_reviews rv
             JOIN budget_service_reports r ON r.id = rv.report_id AND r.deleted_at IS NULL
             JOIN budget_service_report_assignments a ON a.id = r.assignment_id
             JOIN budget_service_report_periods p ON p.id = r.period_id
             WHERE rv.reviewer_user_id = ? AND rv.action <> 'opened'
             ORDER BY rv.id DESC LIMIT " . max(1, min(200, $limit)),
            [$userId]
        );
    }

    /** วันที่รายงานค้างอยู่ในลำดับปัจจุบัน (นับจากการตัดสินครั้งล่าสุด หรือวันที่ส่ง) */
    public static function waitingDays(array $row): int
    {
        $since = $row['last_decision_at'] ?? null;
        if ($since === null || ($row['last_submitted_at'] !== null && $row['last_submitted_at'] > $since)) {
            $since = $row['last_submitted_at'] ?? $row['status_changed_at'];
        }
        if ($since === null) {
            return 0;
        }

        return (int) (new \DateTimeImmutable(substr((string) $since, 0, 10)))->diff(new \DateTimeImmutable(date('Y-m-d')))->days;
    }

    /** ตรวจด้วยสิทธิ์มอบหมายแทนหรือไม่: ไม่ได้มาจากบทบาท และสิทธิ์รายบุคคลมีวันหมดอายุ */
    public static function viaDelegation(string $permission, int $userId): bool
    {
        $db = Database::instance();
        $byRole = $db->fetchColumn(
            'SELECT 1 FROM user_roles ur JOIN roles r ON r.id = ur.role_id AND r.is_active = 1
             JOIN role_permissions rp ON rp.role_id = r.id JOIN permissions p ON p.id = rp.permission_id AND p.code = ?
             WHERE ur.user_id = ? LIMIT 1',
            [$permission, $userId]
        );
        if ($byRole !== null) {
            return false;
        }

        return $db->fetchColumn(
            "SELECT 1 FROM user_permissions up JOIN permissions p ON p.id = up.permission_id AND p.code = ?
             WHERE up.user_id = ? AND up.effect = 'allow' AND up.expires_at IS NOT NULL AND up.expires_at > ? LIMIT 1",
            [$permission, $userId, Database::now()]
        ) !== null && $db->fetchColumn(
            "SELECT 1 FROM user_permissions up JOIN permissions p ON p.id = up.permission_id AND p.code = ?
             WHERE up.user_id = ? AND up.effect = 'allow' AND up.expires_at IS NULL LIMIT 1",
            [$permission, $userId]
        ) === null;
    }

    private static function record(Database $db, array $r, string $action, ?string $comment, string $to): int
    {
        $step = (int) $r['current_step'];
        if ($r['current_file_id'] === null) {
            throw new ValidationException(['decision' => ['รายงานนี้ไม่มีไฟล์ที่ส่งตรวจ']]);
        }
        try {
            return $db->insert('budget_service_report_reviews', [
                'report_id' => (int) $r['id'], 'report_file_id' => (int) $r['current_file_id'], 'cycle_no' => (int) $r['cycle_no'],
                'step' => $step, 'action' => $action, 'comment' => $comment, 'from_status' => $r['status'], 'to_status' => $to,
                'reviewer_user_id' => Auth::id(), 'via_delegation' => self::viaDelegation(self::STEPS[$step]['permission'], (int) Auth::id()) ? 1 : 0,
            ]);
        } catch (\PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                throw new ValidationException(['decision' => ['ลำดับนี้บันทึกผลการตรวจไปแล้ว (ไม่บันทึกซ้ำ)']]);
            }
            throw $e;
        }
    }
}
