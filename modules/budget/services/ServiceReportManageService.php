<?php

declare(strict_types=1);

namespace Modules\Budget\Services;

use Core\Audit;
use Core\Auth;
use Core\Database;
use Core\Exceptions\HttpException;
use Core\Exceptions\ValidationException;
use Core\Validator;
use Modules\CoreAdmin\Services\FileService;

/**
 * ผู้ดูแลระบบจัดการรายงานที่ครูส่ง (สิทธิ์ manage_reports_all)
 * - แก้ไขวันที่จัดทำ · ดึงกลับให้แก้ไข (แนบไฟล์แทนได้) · ลบแบบซ่อน · กู้คืน ทุกอย่างต้องระบุเหตุผลและบันทึก Audit
 * - ไม่แตะไฟล์ ลายเซ็น และประวัติการตรวจ/อนุมัติ: ดึงกลับ = ยกเลิกลายเซ็น (เก็บแถวไว้) · ลบ = deleted_at เท่านั้น
 * - ผู้ดูแลลงนามแทนครูไม่ได้ ไฟล์ที่แทนให้เป็นร่าง ครูต้องลงนามและส่งเอง
 */
final class ServiceReportManageService
{
    /** สถานะที่ดึงกลับได้ (อนุมัติครบแล้วดึงกลับไม่ได้ เพราะเลขที่เอกสารและ QR ออกแล้ว ใช้ลบแล้วให้ส่งใหม่) */
    public static function canReturn(array $report): bool
    {
        return in_array($report['status'], ServiceReportReviewService::ACTIVE_STATUSES, true);
    }

    /** สถานะที่แทนไฟล์ได้ทันทีโดยไม่ต้องดึงกลับ */
    public static function canAttach(array $report): bool
    {
        return in_array($report['status'], ['draft', 'revision_required'], true);
    }

    /** ค่าที่ฟอร์มแนบมา: รายงานเปลี่ยนระหว่างเปิดหน้าค้างไว้ = ไม่บันทึก */
    public static function stateToken(array $report): string
    {
        return $report['status'] . ':' . (int) $report['current_step'] . ':' . (int) $report['cycle_no'] . ':' . (int) $report['current_version'];
    }

    /** แก้ไขวันที่จัดทำของฉบับที่ส่งล่าสุด (ไม่กระทบไฟล์และลายเซ็น) */
    public static function updatePreparedOn(int $reportId, array $input): void
    {
        self::load($reportId);
        $reason = self::reason($input, 'edit_reason');
        $date = trim((string) ($input['prepared_on'] ?? ''));
        if (!Validator::isDate($date) || $date > date('Y-m-d')) {
            throw new ValidationException(['prepared_on' => ['ระบุวันที่จัดทำรายงานที่ถูกต้องและไม่เกินวันนี้']]);
        }
        Database::instance()->transaction(static function (Database $db) use ($reportId, $input, $date, $reason): void {
            $r = self::lock($db, $reportId, $input);
            $v = $db->fetch('SELECT * FROM budget_service_report_files WHERE id = ?', [(int) $r['current_file_id']]);
            if ($v === null || $v['prepared_on'] === null) {
                throw new ValidationException(['prepared_on' => ['ฉบับปัจจุบันยังไม่ได้ส่ง ครูระบุวันที่จัดทำเองตอนลงนาม']]);
            }
            if ($v['prepared_on'] === $date) {
                throw new ValidationException(['prepared_on' => ['วันที่จัดทำเหมือนเดิม ไม่มีการเปลี่ยนแปลง']]);
            }
            $db->update('budget_service_report_files', ['prepared_on' => $date], ['id' => (int) $v['id']]);
            Audit::log('budget.report.edited', ServiceReportLookup::MODULE, 'budget_service_reports', $reportId,
                ['prepared_on' => $v['prepared_on']], ['prepared_on' => $date, 'version_no' => (int) $v['version_no'], 'reason' => $reason]);
        });
    }

    /**
     * ดึงกลับให้ครูแก้ไข และ/หรือแทนไฟล์ให้ครู
     * อัปโหลดขึ้น Google Drive ก่อนเปิดธุรกรรม บันทึกไม่สำเร็จ = ย้ายไฟล์ที่อัปโหลดไปถังขยะ
     * @param array|null $file $_FILES (null = ไม่แนบไฟล์)
     */
    public static function returnForRevision(int $reportId, array $input, ?array $file): void
    {
        ['assignment' => $a, 'report' => $report] = self::load($reportId);
        self::assertState($report, $input);
        $reason = self::reason($input, 'return_reason');
        $hasFile = $file !== null && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        $recall = self::canReturn($report);
        if (!$recall && !self::canAttach($report)) {
            throw new ValidationException(['return_reason' => ['รายงานที่อนุมัติแล้วดึงกลับไม่ได้ หากต้องแก้ไขให้ลบแล้วให้ครูส่งใหม่']]);
        }
        if (!$recall && !$hasFile) {
            throw new ValidationException(['file' => ['เลือกไฟล์รายงาน PDF']]);
        }
        $stored = null;
        $pages = null;
        if ($hasFile) {
            ServiceReportService::validatePdf($file);
            $pages = ServiceReportSigningService::pageCount((string) file_get_contents((string) $file['tmp_name']));
            $stored = FileService::upload($file, ServiceReportService::fileMeta($a, $reportId));
        }
        try {
            Database::instance()->transaction(static function (Database $db) use ($reportId, $input, $reason, $recall, $stored, $pages): void {
                $r = self::lock($db, $reportId, $input);
                if ($recall) {
                    ServiceReportReviewService::recall($db, $r, 'ผู้ดูแลระบบดึงกลับให้แก้ไข: ' . $reason);
                }
                if ($stored !== null) {
                    ServiceReportService::attachDraft($reportId, (int) $stored['id'], $pages);
                    Audit::log('budget.report.file_replaced_by_admin', ServiceReportLookup::MODULE, 'budget_service_reports', $reportId, null,
                        ['file_id' => (int) $stored['id'], 'reason' => $reason]);
                }
            });
        } catch (\Throwable $e) {
            if ($stored !== null) {
                FileService::delete($stored);
            }
            throw $e;
        }
        ServiceReportNotifier::safely(static fn () => $recall
            ? ServiceReportNotifier::decided($reportId, 'revision_required')
            : ServiceReportNotifier::fileReplaced($reportId, $reason));
    }

    /** ลบแบบซ่อน: หายจากรายการ คิวตรวจ สถิติ และหน้าตรวจสอบ QR · ครูส่งฉบับใหม่ได้ */
    public static function delete(int $reportId, array $input): void
    {
        self::load($reportId);
        $reason = self::reason($input, 'delete_reason');
        $r = Database::instance()->transaction(static function (Database $db) use ($reportId, $input, $reason): array {
            $r = self::lock($db, $reportId, $input);
            $now = Database::now();
            $db->update('budget_service_reports', ['deleted_at' => $now, 'deleted_by' => Auth::id(), 'delete_reason' => $reason], ['id' => $reportId]);
            Audit::log('budget.report.deleted', ServiceReportLookup::MODULE, 'budget_service_reports', $reportId,
                ['status' => $r['status'], 'current_step' => (int) $r['current_step'], 'doc_no' => $r['doc_no']], ['reason' => $reason]);

            return ['deleted_at' => $now] + $r;
        });
        ServiceReportNotifier::safely(static fn () => ServiceReportNotifier::deleted($reportId, (string) $r['deleted_at'], $reason));
    }

    /** กู้คืนพร้อมสถานะ ลายเซ็น และประวัติเดิม · ทำไม่ได้เมื่อครูส่งฉบับใหม่ของงานนี้แล้ว */
    public static function restore(int $reportId): int
    {
        self::assertManage();

        return Database::instance()->transaction(static function (Database $db) use ($reportId): int {
            $r = $db->fetch('SELECT * FROM budget_service_reports WHERE id = ? FOR UPDATE', [$reportId]);
            if ($r === null || $r['deleted_at'] === null) {
                throw new HttpException(404, 'ไม่พบรายงานที่ลบ');
            }
            // ล็อกงานที่มอบหมาย: กันครูสร้างรายงานใหม่พร้อมกัน (UNIQUE uq_bsr_reports_active กันซ้ำอีกชั้น)
            $a = $db->fetch('SELECT a.id, a.deleted_at, p.deleted_at AS period_deleted_at FROM budget_service_report_assignments a
                             JOIN budget_service_report_periods p ON p.id = a.period_id WHERE a.id = ? FOR UPDATE', [(int) $r['assignment_id']]);
            if ($a === null || $a['deleted_at'] !== null || $a['period_deleted_at'] !== null) {
                throw new ValidationException(['restore' => ['งานหรือรอบรายงานของฉบับนี้ถูกยกเลิกแล้ว กู้คืนไม่ได้']]);
            }
            if ($db->fetchColumn('SELECT id FROM budget_service_reports WHERE assignment_id = ? AND deleted_at IS NULL FOR UPDATE', [(int) $a['id']]) !== null) {
                throw new ValidationException(['restore' => ['งานนี้มีรายงานฉบับใหม่แล้ว ต้องลบฉบับใหม่ก่อนจึงกู้คืนฉบับนี้ได้']]);
            }
            $db->update('budget_service_reports', ['deleted_at' => null, 'deleted_by' => null, 'delete_reason' => null], ['id' => $reportId]);
            Audit::log('budget.report.restored', ServiceReportLookup::MODULE, 'budget_service_reports', $reportId,
                ['deleted_at' => $r['deleted_at'], 'reason' => $r['delete_reason']], ['status' => $r['status']]);

            return (int) $a['id'];
        });
    }

    /** รายงานที่ลบ (ใหม่ → เก่า) · ระบุงาน = เฉพาะงานนั้น */
    public static function deleted(?int $assignmentId = null): array
    {
        self::assertManage();

        return Database::instance()->fetchAll(
            "SELECT r.*, a.teacher_name, a.room_name, p.report_month,
                    COALESCE(NULLIF(TRIM(CONCAT(COALESCE(e.first_name, ''), ' ', COALESCE(e.last_name, ''))), ''), u.username) AS deleted_by_name,
                    (SELECT COUNT(*) FROM budget_service_report_signatures s WHERE s.report_id = r.id AND s.revoked_at IS NULL) AS signature_count,
                    EXISTS (SELECT 1 FROM budget_service_reports n WHERE n.assignment_id = r.assignment_id AND n.deleted_at IS NULL) AS has_new
             FROM budget_service_reports r
             JOIN budget_service_report_assignments a ON a.id = r.assignment_id
             JOIN budget_service_report_periods p ON p.id = r.period_id
             LEFT JOIN users u ON u.id = r.deleted_by
             LEFT JOIN employees e ON e.id = u.employee_id
             WHERE r.deleted_at IS NOT NULL" . ($assignmentId !== null ? ' AND r.assignment_id = ?' : '') . '
             ORDER BY r.deleted_at DESC, r.id DESC LIMIT 500',
            $assignmentId !== null ? [$assignmentId] : []
        );
    }

    /** @return array{assignment: array, report: array} */
    private static function load(int $reportId): array
    {
        self::assertManage();
        $assignmentId = Database::instance()->fetchColumn('SELECT assignment_id FROM budget_service_reports WHERE id = ? AND deleted_at IS NULL', [$reportId])
            ?? throw new HttpException(404, 'ไม่พบรายงาน');

        return ServiceReportService::context((int) $assignmentId);
    }

    private static function lock(Database $db, int $reportId, array $input): array
    {
        $r = $db->fetch('SELECT * FROM budget_service_reports WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$reportId])
            ?? throw new HttpException(404, 'ไม่พบรายงาน');
        self::assertState($r, $input);

        return $r;
    }

    private static function assertState(array $report, array $input): void
    {
        // submitted → under_review เกิดเองเมื่อผู้ตรวจเปิดอ่าน ไม่นับเป็นการเปลี่ยนแปลง
        $norm = static fn (string $s): string => str_replace('under_review:', 'submitted:', $s);
        if ($norm((string) ($input['state'] ?? '')) !== $norm(self::stateToken($report))) {
            throw new ValidationException(['state' => ['รายงานเปลี่ยนสถานะไปแล้ว โปรดตรวจสอบข้อมูลล่าสุดก่อนทำรายการอีกครั้ง']]);
        }
    }

    private static function reason(array $input, string $field): string
    {
        $reason = trim((string) ($input[$field] ?? ''));
        if ($reason === '') {
            throw new ValidationException([$field => ['ระบุเหตุผล']]);
        }
        if (mb_strlen($reason) > 500) {
            throw new ValidationException([$field => ['เหตุผลยาวไม่เกิน 500 ตัวอักษร']]);
        }

        return $reason;
    }

    private static function assertManage(): void
    {
        if (!ServiceReportLookup::canManageReports()) {
            throw new HttpException(403);
        }
    }
}
