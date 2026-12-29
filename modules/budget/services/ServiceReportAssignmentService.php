<?php

declare(strict_types=1);

namespace Modules\Budget\Services;

use Core\Audit;
use Core\Auth;
use Core\Database;
use Core\Exceptions\HttpException;
use Core\Exceptions\ValidationException;

/**
 * ผู้รับผิดชอบรายงาน ปว. ต่อรอบ: 1 งาน = ครูประจำตัวนักเรียน × ห้องบริการ
 *
 * ที่มา (source = auto): นักเรียนที่รับบริการในเดือนนั้น (ไม่ใช่ผู้สมัคร เริ่มรับบริการก่อน/ภายในเดือน และยังไม่ออกก่อนเดือน)
 * จากการรับบริการรายปีของปีการศึกษาของรอบ ใช้ค่า ณ วันอ้างอิง = สิ้นเดือน (หรือวันนี้ถ้าเดือนยังไม่จบ)
 * ถ้ามีการย้ายครู/ห้องหลังวันอ้างอิง ใช้ค่า "ก่อนย้าย" จาก academic_student_enrollment_changes (ตั้งรอบย้อนหลังได้ถูกต้อง)
 *
 * การสร้างซ้ำ (ปรับปรุงรายชื่อ) แตะเฉพาะงาน auto ที่ยังไม่มีรายงาน · งานที่มีรายงานแล้ว และงานที่ผู้ดูแลกำหนด/ยกเลิก (manual)
 * คงไว้ตามเดิมทั้งสำเนาข้อมูลและรายชื่อนักเรียน → เปลี่ยนครูภายหลังไม่ทำให้ประวัติรายงานเก่าเปลี่ยน
 */
final class ServiceReportAssignmentService
{
    /**
     * นักเรียนที่รับบริการในรอบนั้นพร้อมครู/ห้อง ณ วันอ้างอิง
     * @return array{as_of: string, groups: array<string, array>, incomplete: list<array>, no_year: bool}
     */
    public static function resolve(array $period): array
    {
        $month = (string) $period['report_month'];
        $end = ServiceReportLookup::monthEnd($month);
        $asOf = max($month, min($end, date('Y-m-d')));
        $result = ['as_of' => $asOf, 'groups' => [], 'incomplete' => [], 'no_year' => $period['academic_year_id'] === null];
        if ($result['no_year']) {
            return $result;
        }
        $db = Database::instance();
        $rows = $db->fetchAll(
            "SELECT en.id AS enrollment_id, en.student_id, en.service_type_id, en.service_location_id, en.service_room_id,
                    en.responsible_employee_id, en.department_id,
                    s.student_code, CONCAT(COALESCE(s.title_name, ''), s.first_name, ' ', s.last_name) AS student_name
             FROM academic_student_enrollments en
             JOIN academic_students s ON s.id = en.student_id AND s.deleted_at IS NULL
             WHERE en.academic_year_id = ?
               AND s.status <> 'applicant'
               AND (s.admitted_at IS NULL OR s.admitted_at <= ?)
               AND (s.left_at IS NULL OR s.left_at >= ?)
             ORDER BY s.student_code",
            [(int) $period['academic_year_id'], $end, $month]
        );
        if ($rows === []) {
            return $result;
        }

        // ค่าก่อนการย้ายครั้งแรกหลังวันอ้างอิง = ค่า ณ วันอ้างอิง
        $ids = array_map('intval', array_column($rows, 'enrollment_id'));
        $in = implode(',', array_fill(0, count($ids), '?'));
        $before = [];
        foreach ($db->fetchAll(
            "SELECT enrollment_id, from_service_type_id, from_service_location_id, from_service_room_id, from_responsible_employee_id
             FROM academic_student_enrollment_changes
             WHERE enrollment_id IN ({$in}) AND effective_date > ?
             ORDER BY effective_date, id",
            [...$ids, $asOf]
        ) as $c) {
            $before[(int) $c['enrollment_id']] ??= $c;
        }
        $locationDept = [];
        foreach ($db->fetchAll('SELECT id, department_id FROM service_locations') as $l) {
            $locationDept[(int) $l['id']] = $l['department_id'] !== null ? (int) $l['department_id'] : null;
        }

        foreach ($rows as $r) {
            $c = $before[(int) $r['enrollment_id']] ?? null;
            $teacher = $c !== null ? $c['from_responsible_employee_id'] : $r['responsible_employee_id'];
            $room = $c !== null ? $c['from_service_room_id'] : $r['service_room_id'];
            $type = $c !== null ? $c['from_service_type_id'] : $r['service_type_id'];
            $location = $c !== null ? $c['from_service_location_id'] : $r['service_location_id'];
            $dept = $location !== null ? ($locationDept[(int) $location] ?? null) : ($r['department_id'] !== null ? (int) $r['department_id'] : null);
            if ($teacher === null || $room === null) {
                $result['incomplete'][] = [
                    'student_id' => (int) $r['student_id'], 'student_code' => $r['student_code'], 'student_name' => $r['student_name'],
                    'missing' => array_values(array_filter([$teacher === null ? 'ครูประจำตัวนักเรียน' : null, $room === null ? 'ห้องบริการ' : null])),
                ];
                continue;
            }
            $key = (int) $teacher . '-' . (int) $room;
            $result['groups'][$key] ??= [
                'employee_id' => (int) $teacher, 'service_room_id' => (int) $room,
                'service_type_id' => $type !== null ? (int) $type : null,
                'service_location_id' => $location !== null ? (int) $location : null,
                'department_id' => $dept, 'students' => [],
            ];
            $result['groups'][$key]['students'][(int) $r['student_id']] = (int) $r['enrollment_id'];
        }

        return $result;
    }

    /**
     * สร้าง/ปรับปรุงรายชื่อผู้รับผิดชอบของรอบจากทะเบียนนักเรียน
     * @return array{added: int, updated: int, removed: int, kept: int, skipped: int, students: int, unassigned: int, incomplete: int, no_year: bool}
     */
    public static function generate(int $periodId, bool $system = false): array
    {
        $period = ServiceReportPeriodService::findOrFail($periodId);
        $resolved = self::resolve($period);
        $db = Database::instance();
        $summary = ['added' => 0, 'updated' => 0, 'removed' => 0, 'kept' => 0, 'skipped' => 0, 'students' => 0,
            'unassigned' => 0, 'incomplete' => count($resolved['incomplete']), 'no_year' => $resolved['no_year']];

        $db->transaction(static function (Database $db) use ($periodId, $resolved, $system, &$summary): void {
            // ล็อกรอบไว้ระหว่างปรับปรุง (กันสร้างซ้อนกัน)
            $db->fetch('SELECT id FROM budget_service_report_periods WHERE id = ? FOR UPDATE', [$periodId]);
            $existing = [];
            foreach ($db->fetchAll(
                'SELECT a.*, (SELECT COUNT(*) FROM budget_service_reports r WHERE r.assignment_id = a.id) AS report_count
                 FROM budget_service_report_assignments a WHERE a.period_id = ?',
                [$periodId]
            ) as $a) {
                $existing[(int) $a['employee_id'] . '-' . (int) $a['service_room_id']] = $a;
            }
            $frozen = static fn (array $a): bool => $a['source'] === 'manual' || (int) $a['report_count'] > 0;

            // นักเรียนในงานที่คงไว้ (มีรายงาน/ผู้ดูแลกำหนด) ไม่ย้ายไปงานอื่น · ล้างรายชื่อของงาน auto ที่ยังไม่มีรายงาน
            $mutable = array_map(static fn (array $a): int => (int) $a['id'], array_values(array_filter($existing, static fn (array $a): bool => !$frozen($a))));
            if ($mutable !== []) {
                $db->query('DELETE FROM budget_service_report_assignment_students WHERE assignment_id IN ('
                    . implode(',', array_fill(0, count($mutable), '?')) . ')', $mutable);
            }
            $taken = array_flip(array_map('intval', array_column($db->fetchAll(
                'SELECT student_id FROM budget_service_report_assignment_students WHERE period_id = ?', [$periodId]), 'student_id')));

            $snapshots = self::snapshots($resolved['groups']);
            foreach ($resolved['groups'] as $key => $g) {
                $students = array_diff_key($g['students'], $taken);
                $row = $existing[$key] ?? null;
                if ($row !== null && $frozen($row)) {
                    if ($row['deleted_at'] !== null) {
                        $summary['skipped']++; // ผู้ดูแลยกเลิก/เปลี่ยนผู้รับผิดชอบไว้
                        $summary['unassigned'] += count($students);
                    } else {
                        $summary['kept']++;
                    }
                    continue;
                }
                if ($students === []) {
                    continue; // นักเรียนทั้งหมดอยู่ในงานที่คงไว้แล้ว
                }
                $data = $snapshots[$key] + [
                    'service_type_id' => $g['service_type_id'], 'service_location_id' => $g['service_location_id'],
                    'department_id' => $g['department_id'], 'student_count' => count($students),
                ];
                if ($row === null) {
                    $id = $db->insert('budget_service_report_assignments', $data + [
                        'period_id' => $periodId, 'employee_id' => $g['employee_id'], 'service_room_id' => $g['service_room_id'],
                        'source' => 'auto', 'assigned_by' => $system ? null : Auth::id(),
                    ]);
                    $summary['added']++;
                } else {
                    $id = (int) $row['id'];
                    $db->update('budget_service_report_assignments', $data + ['deleted_at' => null], ['id' => $id]);
                    $summary['updated']++;
                    unset($existing[$key]);
                }
                foreach ($students as $studentId => $enrollmentId) {
                    $db->insert('budget_service_report_assignment_students', [
                        'assignment_id' => $id, 'period_id' => $periodId, 'student_id' => $studentId, 'enrollment_id' => $enrollmentId,
                    ]);
                    $taken[$studentId] = true;
                }
                $summary['students'] += count($students);
                unset($existing[$key]);
            }
            // งาน auto ที่ไม่มีนักเรียนแล้วและยังไม่มีรายงาน → ยกเลิก (ไม่ลบจริง)
            foreach ($existing as $a) {
                if (!$frozen($a) && $a['deleted_at'] === null) {
                    $db->update('budget_service_report_assignments', ['deleted_at' => Database::now(), 'student_count' => 0], ['id' => (int) $a['id']]);
                    $summary['removed']++;
                }
            }
            $db->update('budget_service_report_periods', ['assignments_generated_at' => Database::now()], ['id' => $periodId]);
        });

        Audit::log('budget.assignments.generated', ServiceReportLookup::MODULE, 'budget_service_report_periods', $periodId, null,
            $summary + ['as_of' => $resolved['as_of']]);

        return $summary;
    }

    /** ผู้ดูแลเพิ่มผู้รับผิดชอบเอง (เช่น ห้องที่ทะเบียนยังไม่ครบ) */
    public static function addManual(int $periodId, int $employeeId, int $roomId, string $reason): int
    {
        $period = ServiceReportPeriodService::findOrFail($periodId);
        $reason = self::reason($reason);
        self::assertActiveEmployee($employeeId);
        $room = self::room($period, $roomId);
        $db = Database::instance();
        $existing = $db->fetch('SELECT * FROM budget_service_report_assignments WHERE period_id = ? AND employee_id = ? AND service_room_id = ?',
            [$periodId, $employeeId, $roomId]);
        if ($existing !== null && $existing['deleted_at'] === null) {
            throw new ValidationException(['employee_id' => ['ครูคนนี้รับผิดชอบห้องนี้ในรอบนี้อยู่แล้ว']]);
        }
        $snapshot = self::snapshots([$employeeId . '-' . $roomId => ['employee_id' => $employeeId, 'service_room_id' => $roomId]])[$employeeId . '-' . $roomId];
        $data = $snapshot + [
            'service_type_id' => $room['service_type_id'], 'service_location_id' => $room['service_location_id'],
            'department_id' => $room['department_id'], 'source' => 'manual', 'assigned_by' => Auth::id(), 'reason' => $reason,
            'deleted_at' => null,
        ];
        if ($existing !== null) {
            $id = (int) $existing['id'];
            $db->update('budget_service_report_assignments', $data, ['id' => $id]);
        } else {
            $id = $db->insert('budget_service_report_assignments', $data + [
                'period_id' => $periodId, 'employee_id' => $employeeId, 'service_room_id' => $roomId, 'student_count' => 0,
            ]);
        }
        Audit::log('budget.assignment.added', ServiceReportLookup::MODULE, 'budget_service_report_assignments', $id, null,
            ['period_id' => $periodId, 'employee_id' => $employeeId, 'service_room_id' => $roomId, 'reason' => $reason]);

        return $id;
    }

    /** เปลี่ยนครูผู้รับผิดชอบ (ได้เฉพาะงานที่ยังไม่มีรายงาน): งานเดิมถูกยกเลิก งานใหม่รับรายชื่อนักเรียนไปทั้งหมด */
    public static function changeTeacher(int $assignmentId, int $newEmployeeId, string $reason): int
    {
        $reason = self::reason($reason);
        self::assertActiveEmployee($newEmployeeId);
        $db = Database::instance();

        return $db->transaction(static function (Database $db) use ($assignmentId, $newEmployeeId, $reason): int {
            $a = self::editable($assignmentId, true);
            if ((int) $a['employee_id'] === $newEmployeeId) {
                throw new ValidationException(['employee_id' => ['เลือกครูคนอื่นที่ไม่ใช่ผู้รับผิดชอบเดิม']]);
            }
            $target = $db->fetch('SELECT * FROM budget_service_report_assignments WHERE period_id = ? AND employee_id = ? AND service_room_id = ? FOR UPDATE',
                [(int) $a['period_id'], $newEmployeeId, (int) $a['service_room_id']]);
            if ($target !== null && $target['deleted_at'] === null) {
                throw new ValidationException(['employee_id' => ['ครูคนนี้รับผิดชอบห้องนี้ในรอบนี้อยู่แล้ว (ยกเลิกงานนี้แทน)']]);
            }
            $key = $newEmployeeId . '-' . (int) $a['service_room_id'];
            $snapshot = self::snapshots([$key => ['employee_id' => $newEmployeeId, 'service_room_id' => (int) $a['service_room_id']]])[$key];
            $data = $snapshot + [
                'service_type_id' => $a['service_type_id'], 'service_location_id' => $a['service_location_id'],
                'department_id' => $a['department_id'], 'student_count' => (int) $a['student_count'],
                'source' => 'manual', 'assigned_by' => Auth::id(), 'reason' => $reason, 'deleted_at' => null,
            ];
            if ($target !== null) {
                $newId = (int) $target['id'];
                $db->update('budget_service_report_assignments', $data, ['id' => $newId]);
                $db->query('DELETE FROM budget_service_report_assignment_students WHERE assignment_id = ?', [$newId]);
            } else {
                $newId = $db->insert('budget_service_report_assignments', $data + [
                    'period_id' => (int) $a['period_id'], 'employee_id' => $newEmployeeId, 'service_room_id' => (int) $a['service_room_id'],
                ]);
            }
            $db->query('UPDATE budget_service_report_assignment_students SET assignment_id = ? WHERE assignment_id = ?', [$newId, $assignmentId]);
            $db->update('budget_service_report_assignments', [
                'source' => 'manual', 'deleted_at' => Database::now(), 'student_count' => 0, 'assigned_by' => Auth::id(),
                'reason' => mb_substr('เปลี่ยนผู้รับผิดชอบเป็น ' . $snapshot['teacher_name'] . ': ' . $reason, 0, 255),
            ], ['id' => $assignmentId]);
            Audit::log('budget.assignment.teacher_changed', ServiceReportLookup::MODULE, 'budget_service_report_assignments', $assignmentId,
                ['employee_id' => (int) $a['employee_id']], ['employee_id' => $newEmployeeId, 'new_assignment_id' => $newId, 'reason' => $reason]);

            return $newId;
        });
    }

    /** ยกเลิกงานที่มอบหมาย (ได้เฉพาะงานที่ยังไม่มีรายงาน) ไม่ลบจริง และการปรับปรุงรายชื่อจะไม่สร้างกลับ */
    public static function cancel(int $assignmentId, string $reason): void
    {
        $reason = self::reason($reason);
        Database::instance()->transaction(static function (Database $db) use ($assignmentId, $reason): void {
            $a = self::editable($assignmentId, true);
            $db->query('DELETE FROM budget_service_report_assignment_students WHERE assignment_id = ?', [$assignmentId]);
            $db->update('budget_service_report_assignments', [
                'source' => 'manual', 'deleted_at' => Database::now(), 'student_count' => 0, 'assigned_by' => Auth::id(), 'reason' => $reason,
            ], ['id' => $assignmentId]);
            Audit::log('budget.assignment.cancelled', ServiceReportLookup::MODULE, 'budget_service_report_assignments', $assignmentId,
                ['employee_id' => (int) $a['employee_id'], 'service_room_id' => (int) $a['service_room_id']], ['reason' => $reason]);
        });
    }

    /** งานที่มอบหมายของรอบ (ตามขอบเขตสิทธิ์) พร้อมสถานะรายงาน */
    public static function forPeriod(array $period, bool $withCancelled = false): array
    {
        [$scopeSql, $params] = ServiceReportLookup::assignmentScope('a');
        $rows = Database::instance()->fetchAll(
            "SELECT a.*, sl.name_th AS location_name, st.name_th AS type_name, d.name_th AS department_name,
                    r.id AS report_id, r.status AS report_status, r.is_late, r.first_submitted_at,
                    u.status AS user_status, ab.username AS assigned_by_username
             FROM budget_service_report_assignments a
             LEFT JOIN service_locations sl ON sl.id = a.service_location_id
             LEFT JOIN service_types st ON st.id = a.service_type_id
             LEFT JOIN departments d ON d.id = a.department_id
             LEFT JOIN budget_service_reports r ON r.assignment_id = a.id AND r.deleted_at IS NULL
             LEFT JOIN users u ON u.id = a.user_id
             LEFT JOIN users ab ON ab.id = a.assigned_by
             WHERE a.period_id = ? AND {$scopeSql}" . ($withCancelled ? '' : ' AND a.deleted_at IS NULL') . '
             ORDER BY a.deleted_at IS NOT NULL, a.room_code, a.teacher_name',
            [(int) $period['id'], ...$params]
        );
        foreach ($rows as &$r) {
            $r['display_status'] = self::displayStatus($r['report_status'], (string) $period['due_date']);
        }

        return $rows;
    }

    /** งานที่มอบหมายของผู้ใช้ปัจจุบันทุกรอบ (ครูดูงานของตนเอง) */
    public static function mine(): array
    {
        $userId = Auth::id();
        $employeeId = (int) (Auth::user()['employee_id'] ?? 0);
        $rows = Database::instance()->fetchAll(
            'SELECT a.*, p.report_month, p.due_date, p.status AS period_status, r.id AS report_id, r.status AS report_status, r.is_late,
                    r.late_days, r.first_submitted_at, r.last_submitted_at, r.approved_at
             FROM budget_service_report_assignments a
             JOIN budget_service_report_periods p ON p.id = a.period_id AND p.deleted_at IS NULL
             LEFT JOIN budget_service_reports r ON r.assignment_id = a.id AND r.deleted_at IS NULL
             WHERE a.deleted_at IS NULL AND (a.user_id = ? OR a.employee_id = ?)
             ORDER BY p.report_month DESC, a.room_code',
            [$userId, $employeeId]
        );
        foreach ($rows as &$r) {
            $r['display_status'] = self::displayStatus($r['report_status'], (string) $r['due_date']);
        }

        return $rows;
    }

    /** สถานะที่แสดง: ยังไม่มีรายงาน/ร่าง + เลยกำหนด = overdue (คำนวณ ไม่ใช่สถานะ workflow) */
    public static function displayStatus(?string $reportStatus, string $dueDate): string
    {
        if ($reportStatus === null || $reportStatus === 'draft') {
            return ServiceReportLookup::isPastDue($dueDate) ? 'overdue' : ($reportStatus ?? 'not_submitted');
        }

        return $reportStatus;
    }

    /** ครูที่เลือกเป็นผู้รับผิดชอบได้ (บุคลากรที่ยังปฏิบัติงาน) */
    public static function employeeOptions(): array
    {
        return Database::instance()->fetchAll(
            "SELECT e.id, CONCAT(COALESCE(e.title_name, ''), e.first_name, ' ', e.last_name) AS name, e.position,
                    (SELECT COUNT(*) FROM users u WHERE u.employee_id = e.id AND u.deleted_at IS NULL AND u.status = 'active') AS has_user
             FROM employees e WHERE e.deleted_at IS NULL AND e.status = 'active' ORDER BY e.first_name, e.last_name"
        );
    }

    /** ห้องบริการของปีการศึกษาของรอบ */
    public static function roomOptions(array $period): array
    {
        if ($period['academic_year_id'] === null) {
            return [];
        }

        return Database::instance()->fetchAll(
            'SELECT r.id, r.room_code, r.name_th FROM service_rooms r WHERE r.academic_year_id = ? ORDER BY r.room_code',
            [(int) $period['academic_year_id']]
        );
    }

    public static function find(int $id): ?array
    {
        return Database::instance()->fetch('SELECT * FROM budget_service_report_assignments WHERE id = ?', [$id]);
    }

    /** งานที่แก้ได้: ยังไม่ยกเลิก และยังไม่มีรายงาน (ประวัติรายงานต้องไม่เปลี่ยน) */
    private static function editable(int $id, bool $lock): array
    {
        $db = Database::instance();
        $a = $db->fetch('SELECT * FROM budget_service_report_assignments WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id]);
        if ($a === null || $a['deleted_at'] !== null) {
            throw new HttpException(404, 'ไม่พบงานที่มอบหมาย');
        }
        ServiceReportPeriodService::findOrFail((int) $a['period_id']);
        if ((int) $db->fetchColumn('SELECT COUNT(*) FROM budget_service_reports WHERE assignment_id = ?', [$id]) > 0) {
            throw new ValidationException(['assignment' => ['งานนี้มีรายงานแล้ว (รวมฉบับที่ลบ) เปลี่ยนหรือยกเลิกผู้รับผิดชอบไม่ได้ (ประวัติรายงานต้องไม่เปลี่ยน)']]);
        }

        return $a;
    }

    /**
     * สำเนาชื่อ ตำแหน่ง บัญชีผู้ใช้ และห้อง ณ ตอนนี้
     * @param array<string, array{employee_id: int, service_room_id: int}> $groups
     * @return array<string, array>
     */
    private static function snapshots(array $groups): array
    {
        if ($groups === []) {
            return [];
        }
        $db = Database::instance();
        $empIds = array_values(array_unique(array_column($groups, 'employee_id')));
        $roomIds = array_values(array_unique(array_column($groups, 'service_room_id')));
        $employees = [];
        foreach ($db->fetchAll(
            "SELECT e.id, e.status, e.deleted_at, CONCAT(COALESCE(e.title_name, ''), e.first_name, ' ', e.last_name) AS name, e.position,
                    (SELECT u.id FROM users u WHERE u.employee_id = e.id AND u.deleted_at IS NULL AND u.status = 'active' LIMIT 1) AS user_id
             FROM employees e WHERE e.id IN (" . implode(',', array_fill(0, count($empIds), '?')) . ')',
            $empIds
        ) as $e) {
            $employees[(int) $e['id']] = $e;
        }
        $rooms = [];
        foreach ($db->fetchAll('SELECT id, room_code, name_th FROM service_rooms WHERE id IN ('
            . implode(',', array_fill(0, count($roomIds), '?')) . ')', $roomIds) as $r) {
            $rooms[(int) $r['id']] = $r;
        }
        $out = [];
        foreach ($groups as $key => $g) {
            $e = $employees[$g['employee_id']] ?? throw new ValidationException(['employee_id' => ['ไม่พบข้อมูลบุคลากร']]);
            $r = $rooms[$g['service_room_id']] ?? throw new ValidationException(['service_room_id' => ['ไม่พบห้องบริการ']]);
            $out[$key] = [
                'user_id' => $e['user_id'] !== null ? (int) $e['user_id'] : null,
                'teacher_name' => mb_substr(trim((string) $e['name']), 0, 255),
                'teacher_position' => $e['position'] !== null ? mb_substr((string) $e['position'], 0, 150) : null,
                'room_code' => (string) $r['room_code'],
                'room_name' => mb_substr((string) $r['name_th'], 0, 255),
            ];
        }

        return $out;
    }

    /** ห้องต้องเป็นของปีการศึกษาเดียวกับรอบ · หน่วยสิทธิ์ตามสถานที่ของห้อง */
    private static function room(array $period, int $roomId): array
    {
        $room = Database::instance()->fetch(
            'SELECT r.id, r.academic_year_id, r.service_type_id, r.service_location_id, sl.department_id
             FROM service_rooms r LEFT JOIN service_locations sl ON sl.id = r.service_location_id WHERE r.id = ?',
            [$roomId]
        );
        if ($room === null || (int) $room['academic_year_id'] !== (int) $period['academic_year_id']) {
            throw new ValidationException(['service_room_id' => ['เลือกห้องบริการของปีการศึกษาของรอบนี้']]);
        }

        return $room;
    }

    /** ผู้รับผิดชอบที่ผู้ดูแลเลือกต้องเป็นบุคลากรที่ยังปฏิบัติงาน */
    private static function assertActiveEmployee(int $employeeId): void
    {
        $ok = Database::instance()->fetchColumn(
            "SELECT id FROM employees WHERE id = ? AND deleted_at IS NULL AND status = 'active'", [$employeeId]);
        if ($ok === null) {
            throw new ValidationException(['employee_id' => ['เลือกบุคลากรที่ยังปฏิบัติงาน']]);
        }
    }

    private static function reason(string $reason): string
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new ValidationException(['reason' => ['ระบุเหตุผล']]);
        }

        return mb_substr($reason, 0, 200);
    }
}
