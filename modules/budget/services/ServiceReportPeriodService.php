<?php

declare(strict_types=1);

namespace Modules\Budget\Services;

use Core\Audit;
use Core\Auth;
use Core\Database;
use Core\ErrorHandler;
use Core\Exceptions\HttpException;
use Core\Exceptions\ValidationException;
use Core\Validator;

/**
 * รอบรายงาน ปว. รายเดือน: 1 เดือน = 1 รอบ (UNIQUE report_month) กำหนดส่งค่าเริ่มต้นวันที่ 5 ของเดือนถัดไป
 * - สร้างรอบของเดือนปัจจุบันอัตโนมัติเมื่อมีผู้เปิดหน้า ปว. (ปิดได้ที่ตั้งค่า) พร้อมสร้างรายชื่อผู้รับผิดชอบ
 * - ผู้ดูแลสร้างรอบย้อนหลังได้ แก้กำหนดส่ง/วันเปิดรับ/สถานะได้ (บันทึก Audit) ลบได้เฉพาะรอบที่ยังไม่มีรายงาน และกู้คืนได้
 */
final class ServiceReportPeriodService
{
    public static function find(int $id, bool $withDeleted = false): ?array
    {
        return Database::instance()->fetch(
            'SELECT p.*, ay.name AS academic_year_name, fy.name AS fiscal_year_name
             FROM budget_service_report_periods p
             LEFT JOIN academic_years ay ON ay.id = p.academic_year_id
             LEFT JOIN fiscal_years fy ON fy.id = p.fiscal_year_id
             WHERE p.id = ?' . ($withDeleted ? '' : ' AND p.deleted_at IS NULL'),
            [$id]
        );
    }

    public static function findOrFail(int $id): array
    {
        return self::find($id) ?? throw new HttpException(404, 'ไม่พบรอบรายงาน');
    }

    /**
     * รายการรอบพร้อมจำนวนงานที่มอบหมายและรายงาน (นับเฉพาะงานในขอบเขตที่ผู้ใช้ดูได้)
     * @return list<array>
     */
    public static function listWithCounts(bool $withDeleted = false): array
    {
        [$scopeSql, $params] = ServiceReportLookup::assignmentScope('a');
        $sent = "'" . implode("','", ServiceReportLookup::SENT_STATUSES) . "'";

        return Database::instance()->fetchAll(
            "SELECT p.*, ay.name AS academic_year_name, fy.name AS fiscal_year_name,
                    COUNT(a.id) AS assignment_count,
                    COUNT(DISTINCT a.employee_id) AS teacher_count,
                    COALESCE(SUM(a.student_count), 0) AS student_count,
                    COUNT(CASE WHEN r.status IN ({$sent}) THEN 1 END) AS sent_count,
                    COUNT(CASE WHEN r.status = 'approved' THEN 1 END) AS approved_count
             FROM budget_service_report_periods p
             LEFT JOIN academic_years ay ON ay.id = p.academic_year_id
             LEFT JOIN fiscal_years fy ON fy.id = p.fiscal_year_id
             LEFT JOIN budget_service_report_assignments a ON a.period_id = p.id AND a.deleted_at IS NULL AND {$scopeSql}
             LEFT JOIN budget_service_reports r ON r.assignment_id = a.id AND r.deleted_at IS NULL
             WHERE " . ($withDeleted ? '1 = 1' : 'p.deleted_at IS NULL') . '
             GROUP BY p.id
             ORDER BY p.report_month DESC',
            $params
        );
    }

    /**
     * สร้างรอบของเดือนปัจจุบันถ้ายังไม่มี (ตามค่าตั้ง auto_generate) และสร้างรายชื่อผู้รับผิดชอบครั้งแรก
     * ล้มเหลวได้โดยไม่กระทบหน้าที่เรียก · คืน id รอบที่สร้างใหม่ (null = ไม่ได้สร้าง)
     */
    public static function ensureCurrentMonth(): ?int
    {
        if (!ServiceReportLookup::autoGenerate()) {
            return null;
        }
        $month = date('Y-m-01');
        try {
            $db = Database::instance();
            if ($db->fetchColumn('SELECT id FROM budget_service_report_periods WHERE report_month = ?', [$month]) !== null) {
                return null; // มีแล้ว (รวมรอบที่ถูกลบ: ไม่สร้างกลับเอง)
            }
            $id = self::insertPeriod($month, $month, ServiceReportLookup::defaultDueDate($month), null, null);
            if ($id === null) {
                return null; // มีคำขออื่นสร้างไปพร้อมกัน
            }
            Audit::log('budget.period.auto_created', ServiceReportLookup::MODULE, 'budget_service_report_periods', $id, null,
                ['report_month' => $month], null);
            ServiceReportAssignmentService::generate($id, true);

            return $id;
        } catch (\Throwable $e) {
            ErrorHandler::log($e);

            return null;
        }
    }

    /** @param array{report_month: string, opens_on?: ?string, due_date?: ?string, note?: ?string} $data */
    public static function create(array $data): int
    {
        $month = ServiceReportLookup::normalizeMonth((string) ($data['report_month'] ?? ''))
            ?? throw new ValidationException(['report_month' => ['เลือกเดือนที่รายงานให้ถูกต้อง']]);
        $existing = Database::instance()->fetch('SELECT id, deleted_at FROM budget_service_report_periods WHERE report_month = ?', [$month]);
        if ($existing !== null) {
            throw new ValidationException(['report_month' => [$existing['deleted_at'] !== null
                ? 'มีรอบ' . ServiceReportLookup::monthLabel($month) . 'ที่ถูกลบไว้ ให้กู้คืนรอบเดิมแทน (ข้อมูลเดิมไม่สูญหาย)'
                : 'มีรอบรายงาน' . ServiceReportLookup::monthLabel($month) . ' แล้ว']]);
        }
        [$opens, $due] = self::dates($month, $data);
        $note = self::note($data['note'] ?? null);
        $id = self::insertPeriod($month, $opens, $due, $note, Auth::id())
            ?? throw new ValidationException(['report_month' => ['มีรอบรายงาน' . ServiceReportLookup::monthLabel($month) . ' แล้ว']]);
        Audit::log('budget.period.created', ServiceReportLookup::MODULE, 'budget_service_report_periods', $id, null,
            ['report_month' => $month, 'opens_on' => $opens, 'due_date' => $due]);

        return $id;
    }

    /** แก้วันเปิดรับ กำหนดส่ง สถานะ หมายเหตุ (แก้กำหนดส่งบันทึก Audit แยก) */
    public static function update(int $id, array $data): void
    {
        $period = self::findOrFail($id);
        [$opens, $due] = self::dates((string) $period['report_month'], $data);
        $status = (string) ($data['status'] ?? $period['status']);
        if (!array_key_exists($status, ServiceReportLookup::PERIOD_STATUSES)) {
            throw new ValidationException(['status' => ['สถานะรอบไม่ถูกต้อง']]);
        }
        $new = ['opens_on' => $opens, 'due_date' => $due, 'status' => $status, 'note' => self::note($data['note'] ?? null)];
        $old = array_intersect_key($period, $new);
        if ($old == $new) {
            return;
        }
        Database::instance()->update('budget_service_report_periods', $new + ['updated_by' => Auth::id()], ['id' => $id]);
        if ($old['due_date'] !== $due) {
            Audit::log('budget.period.due_changed', ServiceReportLookup::MODULE, 'budget_service_report_periods', $id,
                ['due_date' => $old['due_date']], ['due_date' => $due]);
        }
        Audit::log('budget.period.updated', ServiceReportLookup::MODULE, 'budget_service_report_periods', $id, $old, $new);
    }

    /** ลบ (soft delete) ได้เฉพาะรอบที่ยังไม่มีรายงาน */
    public static function delete(int $id): void
    {
        $period = self::findOrFail($id);
        $db = Database::instance();
        if ((int) $db->fetchColumn('SELECT COUNT(*) FROM budget_service_reports WHERE period_id = ?', [$id]) > 0) {
            throw new ValidationException(['period' => ['รอบนี้มีรายงานแล้ว (รวมฉบับที่ลบ) ลบไม่ได้ (ปิดรับรายงานแทน)']]);
        }
        $db->update('budget_service_report_periods', ['deleted_at' => Database::now(), 'updated_by' => Auth::id()], ['id' => $id]);
        Audit::log('budget.period.deleted', ServiceReportLookup::MODULE, 'budget_service_report_periods', $id,
            ['report_month' => $period['report_month']], null);
    }

    public static function restore(int $id): void
    {
        $period = self::find($id, true) ?? throw new HttpException(404, 'ไม่พบรอบรายงาน');
        if ($period['deleted_at'] === null) {
            return;
        }
        Database::instance()->update('budget_service_report_periods', ['deleted_at' => null, 'updated_by' => Auth::id()], ['id' => $id]);
        Audit::log('budget.period.restored', ServiceReportLookup::MODULE, 'budget_service_report_periods', $id, null,
            ['report_month' => $period['report_month']]);
    }

    /** INSERT IGNORE กันสร้างเดือนซ้ำพร้อมกัน · คืน null เมื่อมีรอบเดือนนั้นแล้ว */
    private static function insertPeriod(string $month, string $opens, string $due, ?string $note, ?int $userId): ?int
    {
        $db = Database::instance();
        $end = ServiceReportLookup::monthEnd($month);
        $academicId = $db->fetchColumn(
            'SELECT id FROM academic_years WHERE start_date <= ? AND end_date >= ? ORDER BY start_date DESC LIMIT 1', [$end, $month]);
        $fiscalId = $db->fetchColumn(
            'SELECT id FROM fiscal_years WHERE start_date <= ? AND end_date >= ? ORDER BY start_date DESC LIMIT 1', [$end, $month]);
        $stmt = $db->query(
            'INSERT IGNORE INTO budget_service_report_periods (report_month, academic_year_id, fiscal_year_id, opens_on, due_date, note, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$month, $academicId !== null ? (int) $academicId : null, $fiscalId !== null ? (int) $fiscalId : null, $opens, $due, $note, $userId]
        );
        if ($stmt->rowCount() !== 1) {
            return null;
        }

        return (int) $db->pdo()->lastInsertId();
    }

    /** @return array{0: string, 1: string} [opens_on, due_date] ตรวจความถูกต้อง */
    private static function dates(string $month, array $data): array
    {
        $opens = trim((string) ($data['opens_on'] ?? ''));
        $due = trim((string) ($data['due_date'] ?? ''));
        $opens = $opens !== '' ? $opens : $month;
        $due = $due !== '' ? $due : ServiceReportLookup::defaultDueDate($month);
        $errors = [];
        if (!Validator::isDate($opens)) {
            $errors['opens_on'][] = 'วันเปิดรับรายงานไม่ถูกต้อง';
        }
        if (!Validator::isDate($due)) {
            $errors['due_date'][] = 'กำหนดส่งไม่ถูกต้อง';
        } elseif ($due <= $month) {
            $errors['due_date'][] = 'กำหนดส่งต้องอยู่หลังวันที่ 1 ของเดือนที่รายงาน';
        }
        if ($errors === [] && $opens > $due) {
            $errors['opens_on'][] = 'วันเปิดรับรายงานต้องไม่อยู่หลังกำหนดส่ง';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return [$opens, $due];
    }

    private static function note(mixed $note): ?string
    {
        $note = trim((string) $note);

        return $note !== '' ? mb_substr($note, 0, 255) : null;
    }
}
