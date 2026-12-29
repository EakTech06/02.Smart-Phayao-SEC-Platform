<?php

declare(strict_types=1);

namespace Modules\Budget\Services;

use Core\Audit;
use Core\Auth;
use Core\Database;
use Core\Exceptions\HttpException;
use Core\Exceptions\ValidationException;
use Core\Rbac;
use Core\Validator;
use Modules\CoreAdmin\Services\FileService;

/**
 * อัปโหลดและส่งรายงาน ปว. (Phase 6.4)
 * - ครูส่งได้เฉพาะงานที่ตนได้รับมอบหมาย (submit_own) · 1 งาน = รายงานหลัก 1 ฉบับ
 * - อัปโหลด PDF เป็น "ร่าง" ก่อน แล้ววางกรอบลายเซ็น ดูตัวอย่าง และลงนามลำดับ 1 พร้อมส่ง (Phase 6.9.3 · ServiceReportSigningService)
 * - ชื่อ-สกุลและตำแหน่งผู้จัดทำมาจากข้อมูลบุคลากรของผู้ลงนาม ไม่รับจากฟอร์ม
 * - ไฟล์เก็บบน Google Shared Drive ผ่าน Core FileService (ref_type = budget_service_reports) ไม่ลบ ทุกเวอร์ชันคงไว้
 * - ส่งแล้วแก้ไฟล์ไม่ได้ · ถูกส่งกลับแก้ไขต้องอัปโหลดเวอร์ชันใหม่ แล้วเริ่มตรวจลำดับ 1 ใหม่ (cycle_no + 1)
 * - ส่งหลังกำหนด: ส่งได้ บันทึก is_late / late_days จากการส่งครั้งแรกเท่านั้น
 */
final class ServiceReportService
{
    public const REF_TYPE = 'budget_service_reports';

    /** สถานะที่ครูอัปโหลด/ส่งได้ */
    private const EDITABLE = ['draft', 'revision_required'];

    /** งานที่มอบหมาย + รอบ + รายงาน (ถ้ามี) · ตรวจสิทธิ์ดู (404 เมื่อไม่มีสิทธิ์ กัน IDOR) */
    public static function context(int $assignmentId): array
    {
        $db = Database::instance();
        $a = $db->fetch(
            'SELECT a.*, p.report_month, p.due_date, p.opens_on, p.status AS period_status, p.deleted_at AS period_deleted_at,
                    sl.name_th AS location_name, st.name_th AS type_name
             FROM budget_service_report_assignments a
             JOIN budget_service_report_periods p ON p.id = a.period_id
             LEFT JOIN service_locations sl ON sl.id = a.service_location_id
             LEFT JOIN service_types st ON st.id = a.service_type_id
             WHERE a.id = ?',
            [$assignmentId]
        );
        if ($a === null || $a['period_deleted_at'] !== null) {
            throw new HttpException(404, 'ไม่พบงานที่มอบหมาย');
        }
        $report = $db->fetch('SELECT * FROM budget_service_reports WHERE assignment_id = ? AND deleted_at IS NULL', [$assignmentId]);
        if (!self::canView($a, $report)) {
            throw new HttpException(404, 'ไม่พบงานที่มอบหมาย');
        }

        return ['assignment' => $a, 'report' => $report];
    }

    /** เจ้าของงาน: บัญชีที่ผูกไว้ หรือบุคลากรคนเดียวกัน (กรณีมีบัญชีหลังสร้างรายชื่อ) */
    public static function isOwner(array $assignment, ?int $userId = null): bool
    {
        $userId ??= Auth::id();
        if ($userId === null) {
            return false;
        }
        if ($assignment['user_id'] !== null) {
            return (int) $assignment['user_id'] === $userId;
        }
        $employeeId = Database::instance()->fetchColumn(
            "SELECT employee_id FROM users WHERE id = ? AND deleted_at IS NULL AND status = 'active'", [$userId]);

        return $employeeId !== null && (int) $employeeId === (int) $assignment['employee_id'];
    }

    /** ดูได้: เจ้าของ · ผู้ดูแลผู้รับผิดชอบ · ขอบเขต read ตามหน่วย · ผู้ตรวจ/ผู้อนุมัติ (เฉพาะรายงานที่ส่งแล้ว) */
    public static function canView(array $assignment, ?array $report, ?int $userId = null): bool
    {
        $userId ??= Auth::id();
        if ($userId === null) {
            return false;
        }
        if (self::isOwner($assignment, $userId) && Rbac::canAny([ServiceReportLookup::RESOURCE . '.read_own', ServiceReportLookup::RESOURCE . '.submit_own'], $userId)) {
            return true;
        }
        if (Rbac::canAny([ServiceReportLookup::RESOURCE . '.manage_assignments_all', ServiceReportLookup::RESOURCE . '.manage_reports_all'], $userId)) {
            return true;
        }
        if ($report !== null && $report['status'] !== 'draft' && Rbac::canAny([
            ServiceReportLookup::RESOURCE . '.review1_all', ServiceReportLookup::RESOURCE . '.review2_all', ServiceReportLookup::RESOURCE . '.approve_all',
        ], $userId)) {
            return true;
        }
        if ($userId !== Auth::id()) {
            return false; // canAccessRecord ตรวจเฉพาะผู้ใช้ปัจจุบัน
        }
        foreach (['all', 'service_unit', 'department'] as $scope) {
            if (Rbac::can(ServiceReportLookup::RESOURCE . '.read_' . $scope)) {
                return Rbac::canAccessRecord(ServiceReportLookup::RESOURCE, 'read', null,
                    $assignment['department_id'] !== null ? (int) $assignment['department_id'] : null);
            }
        }

        return false;
    }

    /** ครูอัปโหลด/ส่งได้หรือไม่ และเหตุผลเมื่อไม่ได้ (null = ได้) */
    public static function blockReason(array $assignment, ?array $report): ?string
    {
        if (!self::isOwner($assignment) || !Rbac::can(ServiceReportLookup::RESOURCE . '.submit_own')) {
            return 'เฉพาะครูผู้รับผิดชอบงานนี้เท่านั้นที่ส่งรายงานได้';
        }
        if ($assignment['deleted_at'] !== null) {
            return 'งานนี้ถูกยกเลิกแล้ว';
        }
        if ($report !== null && !in_array($report['status'], self::EDITABLE, true)) {
            return 'ส่งรายงานแล้ว แก้ไขไฟล์ได้เมื่อถูกส่งกลับแก้ไขเท่านั้น';
        }
        if ($assignment['period_status'] !== 'open') {
            return 'รอบรายงานนี้ปิดรับรายงานแล้ว';
        }
        if (date('Y-m-d') < (string) $assignment['opens_on']) {
            return 'รอบรายงานนี้เปิดรับตั้งแต่วันที่ ' . thai_date((string) $assignment['opens_on'], false);
        }

        return null;
    }

    /** ตรวจไฟล์ก่อนส่งต่อ FileService: PDF เท่านั้น (นามสกุล + finfo + ลายเซ็นไฟล์) และขนาดตามค่าตั้ง */
    public static function validatePdf(array $file): void
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        $max = ServiceReportLookup::maxMb();
        if ($error === UPLOAD_ERR_NO_FILE) {
            throw new ValidationException(['file' => ['เลือกไฟล์รายงาน PDF']]);
        }
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new ValidationException(['file' => ["ไฟล์ต้องมีขนาดไม่เกิน {$max} MB"]]);
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new ValidationException(['file' => ['อัปโหลดไฟล์ไม่สำเร็จ ลองใหม่อีกครั้ง']]);
        }
        if (strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION)) !== 'pdf') {
            throw new ValidationException(['file' => ['รองรับเฉพาะไฟล์ .pdf']]);
        }
        $path = (string) ($file['tmp_name'] ?? '');
        $size = is_file($path) ? (int) filesize($path) : 0;
        if ($size === 0) {
            throw new ValidationException(['file' => ['ไฟล์ว่างเปล่า']]);
        }
        if ($size > $max * 1024 * 1024) {
            throw new ValidationException(['file' => ["ไฟล์ต้องมีขนาดไม่เกิน {$max} MB"]]);
        }
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $head = (string) file_get_contents($path, false, null, 0, 1024);
        if ($mime !== 'application/pdf' || !str_contains($head, '%PDF-')) {
            throw new ValidationException(['file' => ['ไฟล์ไม่ใช่ PDF จริง (ตรวจจากเนื้อไฟล์)']]);
        }
    }

    /** อัปโหลดร่าง: ตรวจสิทธิ์/ไฟล์ → Google Drive (FileService) → ผูกกับรายงานเป็นเวอร์ชันใหม่สถานะ draft */
    public static function uploadDraft(int $assignmentId, array $file): int
    {
        ['assignment' => $a, 'report' => $report] = self::context($assignmentId);
        if (($reason = self::blockReason($a, $report)) !== null) {
            throw new ValidationException(['file' => [$reason]]);
        }
        self::validatePdf($file);
        $pages = ServiceReportSigningService::pageCount((string) file_get_contents((string) $file['tmp_name'])); // อ่านไม่ได้ = ลงนามไม่ได้
        $reportId = $report !== null ? (int) $report['id'] : self::createReport($a);
        $stored = FileService::upload($file, self::fileMeta($a, $reportId));

        return self::attachDraft($reportId, (int) $stored['id'], $pages);
    }

    /** ข้อมูลกำกับไฟล์รายงานใน Core files */
    public static function fileMeta(array $assignment, int $reportId): array
    {
        return [
            'module' => ServiceReportLookup::MODULE, 'ref_type' => self::REF_TYPE, 'ref_id' => $reportId, 'visibility' => 'private',
            'department_id' => $assignment['department_id'] !== null ? (int) $assignment['department_id'] : null,
            'title' => 'รายงาน ปว. ' . ServiceReportLookup::monthLabel((string) $assignment['report_month']) . ' ' . $assignment['room_name'],
        ];
    }

    /** ผูกไฟล์ (Core files) เป็นเวอร์ชันร่างใหม่ พร้อมกรอบลายเซ็นตั้งต้น · ร่างเดิมที่ยังไม่ส่งเปลี่ยนเป็น discarded (ไฟล์คงไว้) */
    public static function attachDraft(int $reportId, int $fileId, ?int $pageCount = null): int
    {
        return Database::instance()->transaction(static function (Database $db) use ($reportId, $fileId, $pageCount): int {
            $report = $db->fetch('SELECT * FROM budget_service_reports WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$reportId])
                ?? throw new HttpException(404);
            if (!in_array($report['status'], self::EDITABLE, true)) {
                throw new ValidationException(['file' => ['ส่งรายงานแล้ว แก้ไขไฟล์ได้เมื่อถูกส่งกลับแก้ไขเท่านั้น']]);
            }
            $db->query("UPDATE budget_service_report_files SET state = 'discarded' WHERE report_id = ? AND state = 'draft'", [$reportId]);
            $version = (int) $db->fetchColumn('SELECT COALESCE(MAX(version_no), 0) + 1 FROM budget_service_report_files WHERE report_id = ?', [$reportId]);
            $id = $db->insert('budget_service_report_files', [
                'report_id' => $reportId, 'version_no' => $version, 'file_id' => $fileId, 'state' => 'draft', 'uploaded_by' => Auth::id(),
            ]);
            $db->update('budget_service_reports', ['current_version' => $version, 'current_file_id' => $id], ['id' => $reportId]);
            if ($pageCount !== null) { // ไม่ทราบจำนวนหน้า: หน้าลงนามคำนวณจากไฟล์ภายหลัง
                ServiceReportSigningService::seedBoxes($reportId, $id, $pageCount);
            }
            Audit::log($report['status'] === 'revision_required' ? 'budget.report.revision_uploaded' : 'budget.report.uploaded',
                ServiceReportLookup::MODULE, 'budget_service_reports', $reportId, null, ['version_no' => $version, 'file_id' => $fileId]);

            return $id;
        });
    }

    /**
     * ลงนามลำดับ 1 และส่งรายงาน (ร่างล่าสุด) · กันส่งซ้ำด้วยการล็อกแถวและตรวจสถานะ
     * ประทับและอัปโหลดไฟล์ก่อนเปิดธุรกรรม (ไม่ล็อกแถวระหว่างรอ Google Drive) บันทึกไม่สำเร็จ = ทิ้งไฟล์ที่ประทับแล้ว
     * @param array{prepared_on?: string, confirm?: string, password?: string} $input
     * @param array<int|string, mixed> $boxInput ตำแหน่งกรอบที่ครูปรับ (ว่าง = ใช้ตำแหน่งที่บันทึกไว้)
     */
    public static function submit(int $assignmentId, array $input, array $boxInput = []): void
    {
        ['assignment' => $a, 'report' => $report, 'draft' => $draft] = ServiceReportSigningService::draftContext($assignmentId);
        $data = self::submitData($input);
        $signed = ServiceReportSigningService::signDraft($a, $draft, $boxInput, (string) ($input['password'] ?? ''));
        try {
            self::recordSubmission($a, $report, $draft, $data, $signed);
        } catch (\Throwable $e) {
            ServiceReportSigningService::discard($signed);
            throw $e;
        }
        // แจ้งผู้ตรวจลำดับ 1 (หลังบันทึกสำเร็จ · แจ้งไม่สำเร็จไม่กระทบการส่ง)
        ServiceReportNotifier::safely(static fn () => ServiceReportNotifier::submitted((int) $report['id']));
    }

    private static function recordSubmission(array $a, array $report, array $signedDraft, array $data, array $signed): void
    {
        Database::instance()->transaction(static function (Database $db) use ($a, $report, $signedDraft, $data, $signed): void {
            $r = $db->fetch('SELECT * FROM budget_service_reports WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [(int) $report['id']]);
            if ($r === null || !in_array($r['status'], self::EDITABLE, true)) {
                throw new ValidationException(['submit' => ['รายงานนี้ส่งแล้วหรือถูกลบโดยผู้ดูแลระบบ (ไม่ส่งซ้ำ)']]);
            }
            $draft = $db->fetch("SELECT * FROM budget_service_report_files WHERE report_id = ? AND state = 'draft' ORDER BY version_no DESC LIMIT 1",
                [(int) $r['id']]);
            if ($draft === null || (int) $draft['id'] !== (int) $signedDraft['id']) {
                throw new ValidationException(['file' => ['มีการอัปโหลดไฟล์ใหม่ระหว่างลงนาม กรุณาเปิดหน้าลงนามอีกครั้ง']]);
            }
            $now = Database::now();
            $cycle = (int) $r['cycle_no'] + 1;
            $update = [
                'status' => 'submitted', 'current_step' => 1, 'cycle_no' => $cycle, 'current_version' => (int) $draft['version_no'],
                'current_file_id' => (int) $draft['id'], 'last_submitted_at' => $now, 'status_changed_at' => $now,
            ];
            if ($r['first_submitted_at'] === null) {
                $late = self::lateDays((string) $a['due_date'], $now);
                $update += ['first_submitted_at' => $now, 'is_late' => $late > 0 ? 1 : 0, 'late_days' => $late];
            }
            // ฉบับก่อนหน้าที่ส่งแล้ว (ถูกส่งกลับ) คงสถานะ returned · ฉบับที่ส่งรอบนี้เป็น submitted
            $db->update('budget_service_report_files', [
                'state' => 'submitted', 'cycle_no' => $cycle, 'submitted_at' => $now, 'confirmed_at' => $now,
                'prepared_on' => $data['prepared_on'], 'signer_name' => $signed['name'], 'signer_position' => $signed['position'],
            ], ['id' => (int) $draft['id']]);
            ServiceReportSigningService::record($db, $draft, $cycle, 1, $signed);
            $db->update('budget_service_reports', $update, ['id' => (int) $r['id']]);
            Audit::log($r['status'] === 'revision_required' ? 'budget.report.resubmitted' : 'budget.report.submitted',
                ServiceReportLookup::MODULE, 'budget_service_reports', (int) $r['id'], ['status' => $r['status']],
                ['status' => 'submitted', 'cycle_no' => $cycle, 'version_no' => (int) $draft['version_no'],
                    'is_late' => $update['is_late'] ?? (int) $r['is_late']]);
        });
    }

    /** จำนวนวันที่ส่งเลยกำหนด (ส่งได้ถึงสิ้นวันกำหนดส่ง) */
    public static function lateDays(string $dueDate, string $at): int
    {
        if (!ServiceReportLookup::isPastDue($dueDate, $at)) {
            return 0;
        }

        return (int) (new \DateTimeImmutable($dueDate))->diff(new \DateTimeImmutable(substr($at, 0, 10)))->days;
    }

    /** ทุกเวอร์ชันของรายงาน (ใหม่ → เก่า) พร้อมข้อมูลไฟล์จาก Core */
    public static function versions(int $reportId): array
    {
        return Database::instance()->fetchAll(
            'SELECT v.*, f.uuid, f.original_name, f.size_bytes, u.username AS uploaded_by_username
             FROM budget_service_report_files v
             JOIN files f ON f.id = v.file_id
             LEFT JOIN users u ON u.id = v.uploaded_by
             WHERE v.report_id = ? ORDER BY v.version_no DESC',
            [$reportId]
        );
    }

    /** ไฟล์เวอร์ชันหนึ่งพร้อมตรวจสิทธิ์ (404 เมื่อไม่มีสิทธิ์) · ร่างดูได้เฉพาะเจ้าของและผู้ดูแล */
    public static function fileForDownload(int $reportFileId): array
    {
        $db = Database::instance();
        $v = $db->fetch(
            'SELECT v.*, r.assignment_id, r.status AS report_status FROM budget_service_report_files v
             JOIN budget_service_reports r ON r.id = v.report_id AND r.deleted_at IS NULL WHERE v.id = ?',
            [$reportFileId]
        ) ?? throw new HttpException(404, 'ไม่พบไฟล์');
        ['assignment' => $a, 'report' => $report] = self::context((int) $v['assignment_id']);
        if (in_array($v['state'], ['draft', 'discarded'], true) && !self::isOwner($a)
            && !ServiceReportLookup::canManageAssignments() && !ServiceReportLookup::canManageReports()) {
            throw new HttpException(404, 'ไม่พบไฟล์');
        }
        $file = $db->fetch('SELECT * FROM files WHERE id = ? AND deleted_at IS NULL', [(int) $v['file_id']])
            ?? throw new HttpException(404, 'ไม่พบไฟล์');

        return ['version' => $v, 'file' => $file, 'report' => $report];
    }

    /** นโยบายไฟล์แนบของ Core (/files/{uuid}): ใช้สิทธิ์เดียวกับหน้ารายงาน */
    public static function canViewAttachment(int $reportId, int $userId, array $file): bool
    {
        // ไฟล์ต้นฉบับ หรือฉบับที่ลงนามแล้วของเวอร์ชันนั้น
        $v = Database::instance()->fetch(
            'SELECT id FROM budget_service_report_files WHERE report_id = ? AND file_id = ?
             UNION SELECT report_file_id FROM budget_service_report_signatures WHERE report_id = ? AND signed_file_id = ?',
            [$reportId, (int) $file['id'], $reportId, (int) $file['id']]
        );
        if ($v === null || $userId !== Auth::id()) {
            return false;
        }
        try {
            self::fileForDownload((int) $v['id']);

            return true;
        } catch (HttpException) {
            return false;
        }
    }

    private static function createReport(array $a): int
    {
        if ($a['user_id'] === null) {
            Database::instance()->update('budget_service_report_assignments', ['user_id' => Auth::id()], ['id' => (int) $a['id']]);
        }
        Database::instance()->query(
            'INSERT IGNORE INTO budget_service_reports (assignment_id, period_id, user_id, employee_id, service_room_id, department_id, status)
             VALUES (?, ?, ?, ?, ?, ?, \'draft\')',
            [(int) $a['id'], (int) $a['period_id'], Auth::id(), (int) $a['employee_id'], (int) $a['service_room_id'],
                $a['department_id'] !== null ? (int) $a['department_id'] : null]
        );
        $id = (int) Database::instance()->fetchColumn('SELECT id FROM budget_service_reports WHERE assignment_id = ? AND deleted_at IS NULL', [(int) $a['id']]);
        Audit::log('budget.report.created', ServiceReportLookup::MODULE, 'budget_service_reports', $id, null, ['assignment_id' => (int) $a['id']]);

        return $id;
    }

    /** @return array{prepared_on: string} */
    private static function submitData(array $input): array
    {
        $errors = [];
        $prepared = trim((string) ($input['prepared_on'] ?? ''));
        if (!Validator::isDate($prepared)) {
            $errors['prepared_on'][] = 'ระบุวันที่จัดทำรายงาน';
        } elseif ($prepared > date('Y-m-d')) {
            $errors['prepared_on'][] = 'วันที่จัดทำรายงานต้องไม่เกินวันนี้';
        }
        if (($input['confirm'] ?? '') !== '1') {
            $errors['confirm'][] = 'ยืนยันข้อความรับรองก่อนส่งรายงาน';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return ['prepared_on' => $prepared];
    }
}
