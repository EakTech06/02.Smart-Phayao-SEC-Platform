<?php

declare(strict_types=1);

namespace Modules\Budget\Services;

use Core\Auth;
use Core\Database;
use Core\Exceptions\HttpException;
use Core\Rbac;

/**
 * สถิติ Dashboard และรายงาน ปว. (Phase 6.7)
 * หน่วยนับ = รายงานที่ต้องส่ง 1 ฉบับ = งานที่มอบหมาย (รอบ × ครู × ห้องบริการ) ที่ไม่ถูกยกเลิก
 * - ส่งแล้ว = เคยส่งตรวจอย่างน้อย 1 ครั้ง (first_submitted_at) แม้ภายหลังถูกส่งกลับแก้ไข
 * - ยังไม่ส่ง = ยังไม่เคยส่ง (ไม่มีรายงาน/ร่าง) · เลยกำหนด = ยังไม่ส่งและเลยกำหนดส่ง (คำนวณ ไม่ใช่สถานะ workflow)
 * - ส่งล่าช้า = ส่งครั้งแรกหลังกำหนด (is_late) · รอตรวจ = อยู่ในลำดับตรวจ 1-3 · ร้อยละการส่ง = ส่งแล้ว / ต้องส่ง
 * - ความสำเร็จ = อนุมัติแล้ว / ต้องส่ง
 * ขอบเขตข้อมูล: ผู้ดูแลผู้รับผิดชอบ / ผู้ตรวจ / read_all = ทั้งหมด · อื่น ๆ ตาม Rbac (หน่วยบริการ / ฝ่าย / ของตนเอง)
 */
final class ServiceReportStatsService
{
    public const FILTER_KEYS = ['month', 'year_be', 'academic_year_id', 'fiscal_year_id', 'period_id', 'service_room_id', 'service_location_id', 'employee_id', 'status'];

    public const SUMMARY_LABELS = [
        'required' => 'รายงานที่ต้องส่ง', 'teachers' => 'ครูที่ต้องส่ง', 'submitted' => 'ส่งแล้ว', 'not_submitted' => 'ยังไม่ส่ง',
        'overdue' => 'เลยกำหนดส่ง', 'late' => 'ส่งล่าช้า', 'pending' => 'รอตรวจสอบ', 'reviewed' => 'ตรวจสอบแล้ว',
        'revision' => 'ส่งกลับแก้ไข', 'approved' => 'อนุมัติแล้ว',
    ];

    /** ผู้ใช้เห็นข้อมูลภาพรวม (Dashboard ผู้ตรวจ/ผู้บริหาร และรายงาน) หรือไม่ */
    public static function canViewStats(): bool
    {
        return ServiceReportLookup::canManageAssignments() || ServiceReportReviewService::isReviewer()
            || in_array(ServiceReportLookup::readScope(), ['all', 'service_unit', 'department'], true);
    }

    public static function canExport(): bool
    {
        return Rbac::can(ServiceReportLookup::RESOURCE . '.export_all');
    }

    /** @return array<string, int|string> ตัวกรองที่ตรวจแล้ว (0 / '' = ไม่กรอง) */
    public static function filters(array $q): array
    {
        $int = static fn (string $k): int => max(0, (int) ($q[$k] ?? 0));
        $month = $int('month');
        $year = $int('year_be');
        $status = (string) ($q['status'] ?? '');

        return [
            'month' => $month >= 1 && $month <= 12 ? $month : 0,
            'year_be' => $year >= 2500 && $year <= 2700 ? $year : 0,
            'academic_year_id' => $int('academic_year_id'),
            'fiscal_year_id' => $int('fiscal_year_id'),
            'period_id' => $int('period_id'),
            'service_room_id' => $int('service_room_id'),
            'service_location_id' => $int('service_location_id'),
            'employee_id' => $int('employee_id'),
            'status' => isset(ServiceReportLookup::STATUSES[$status]) ? $status : '',
        ];
    }

    /** query string ของตัวกรองที่ใช้อยู่ (ลิงก์ส่งออก / สลับรูปแบบรายงาน) */
    public static function query(array $f, array $extra = []): string
    {
        return http_build_query(array_filter($f + $extra, static fn ($v): bool => $v !== 0 && $v !== '' && $v !== null));
    }

    /**
     * รายงานที่ต้องส่งทุกฉบับตามตัวกรองและขอบเขตสิทธิ์
     * @return list<array<string, mixed>>
     */
    public static function rows(array $f): array
    {
        if (!self::canViewStats() && ServiceReportLookup::readScope() === null && !Rbac::can(ServiceReportLookup::RESOURCE . '.submit_own')) {
            throw new HttpException(403);
        }
        [$scopeSql, $params] = self::scope();
        $where = ['a.deleted_at IS NULL', 'p.deleted_at IS NULL', $scopeSql];
        $map = [
            'academic_year_id' => 'p.academic_year_id', 'fiscal_year_id' => 'p.fiscal_year_id', 'period_id' => 'p.id',
            'service_room_id' => 'a.service_room_id', 'service_location_id' => 'a.service_location_id', 'employee_id' => 'a.employee_id',
        ];
        foreach ($map as $key => $col) {
            if ((int) $f[$key] > 0) {
                $where[] = "$col = ?";
                $params[] = (int) $f[$key];
            }
        }
        if ((int) $f['month'] > 0) {
            $where[] = 'MONTH(p.report_month) = ?';
            $params[] = (int) $f['month'];
        }
        if ((int) $f['year_be'] > 0) {
            $where[] = 'YEAR(p.report_month) = ?';
            $params[] = (int) $f['year_be'] - 543;
        }
        $rows = Database::instance()->fetchAll(
            'SELECT a.id AS assignment_id, a.period_id, a.employee_id, a.user_id, a.teacher_name, a.teacher_position, a.service_room_id,
                    a.room_code, a.room_name, a.service_location_id, a.student_count, sl.name_th AS location_name,
                    p.report_month, p.due_date, p.status AS period_status,
                    r.id AS report_id, r.status AS report_status, r.current_step, r.cycle_no, r.first_submitted_at, r.last_submitted_at,
                    r.is_late, r.late_days, r.revision_count, r.approved_at
             FROM budget_service_report_assignments a
             JOIN budget_service_report_periods p ON p.id = a.period_id
             LEFT JOIN budget_service_reports r ON r.assignment_id = a.id AND r.deleted_at IS NULL
             LEFT JOIN service_locations sl ON sl.id = a.service_location_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY p.report_month DESC, a.teacher_name, a.room_code',
            $params
        );
        foreach ($rows as &$r) {
            $r['display_status'] = ServiceReportAssignmentService::displayStatus($r['report_status'], (string) $r['due_date']);
        }
        unset($r);
        if ($f['status'] !== '') {
            $rows = array_values(array_filter($rows, static fn (array $r): bool => $r['display_status'] === $f['status']));
        }

        return $rows;
    }

    /** @return array<string, int|float> */
    public static function summary(array $rows): array
    {
        $s = array_fill_keys(array_keys(self::SUMMARY_LABELS), 0);
        $teachers = [];
        foreach ($rows as $r) {
            $s['required']++;
            $teachers[(int) $r['employee_id']] = true;
            foreach (self::flags($r) as $k => $on) {
                $s[$k] += $on ? 1 : 0;
            }
        }
        $s['teachers'] = count($teachers);
        $s['reviewed'] = self::reviewedCount($rows);
        $s['submit_pct'] = self::pct($s['submitted'], $s['required']);
        $s['success_pct'] = self::pct($s['approved'], $s['required']);

        return $s;
    }

    /** รายงานแยกตามห้องบริการ (ข้อ 11.1) */
    public static function byRoom(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $key = (int) $r['service_room_id'];
            $out[$key] ??= ['room_code' => $r['room_code'], 'room_name' => $r['room_name'], 'location_name' => $r['location_name'],
                'teachers' => [], 'required' => 0, 'submitted' => 0, 'not_submitted' => 0, 'late' => 0, 'approved' => 0];
            $o = &$out[$key];
            $o['teachers'][(int) $r['employee_id']] = true;
            $o['required']++;
            $flags = self::flags($r);
            foreach (['submitted', 'not_submitted', 'late', 'approved'] as $k) {
                $o[$k] += $flags[$k] ? 1 : 0;
            }
            unset($o);
        }
        foreach ($out as &$o) {
            $o['teachers'] = count($o['teachers']);
            $o['submit_pct'] = self::pct($o['submitted'], $o['required']);
        }
        unset($o);
        uasort($out, static fn (array $x, array $y): int => strcmp((string) $x['room_code'], (string) $y['room_code']));

        return array_values($out);
    }

    /** รายเดือน (เก่า → ใหม่) สำหรับกราฟ */
    public static function byMonth(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $m = (string) $r['report_month'];
            $out[$m] ??= ['month' => $m, 'required' => 0, 'submitted' => 0, 'late' => 0, 'approved' => 0];
            $flags = self::flags($r);
            $out[$m]['required']++;
            foreach (['submitted', 'late', 'approved'] as $k) {
                $out[$m][$k] += $flags[$k] ? 1 : 0;
            }
        }
        ksort($out);
        foreach ($out as &$o) {
            $o['submit_pct'] = self::pct($o['submitted'], $o['required']);
        }
        unset($o);

        return array_values($out);
    }

    /** จำนวนตามสถานะที่แสดง (เรียงตามลำดับสถานะ) */
    public static function byStatus(array $rows): array
    {
        $counts = array_fill_keys(array_keys(ServiceReportLookup::STATUSES), 0);
        foreach ($rows as $r) {
            $counts[$r['display_status']] = ($counts[$r['display_status']] ?? 0) + 1;
        }

        return array_filter($counts, static fn (int $n): bool => $n > 0);
    }

    /** ครูที่ยังไม่ส่ง (ไม่มีรายงาน/ร่าง) เรียงเลยกำหนดก่อน */
    public static function notSubmitted(array $rows): array
    {
        $list = array_values(array_filter($rows, static fn (array $r): bool => self::flags($r)['not_submitted']));
        usort($list, static fn (array $x, array $y): int => [$x['due_date'], $x['teacher_name']] <=> [$y['due_date'], $y['teacher_name']]);

        return $list;
    }

    /** รายงานเฉพาะบุคคล (ข้อ 11.2): เพิ่มผู้ตรวจ/วันที่ตรวจแต่ละลำดับของรอบการส่งล่าสุด */
    public static function persons(array $rows): array
    {
        $ids = array_values(array_filter(array_map(static fn (array $r): int => (int) $r['report_id'], $rows)));
        $reviews = [];
        if ($ids !== []) {
            $in = implode(',', array_fill(0, count($ids), '?'));
            foreach (Database::instance()->fetchAll(
                "SELECT rv.report_id, rv.cycle_no, rv.step, rv.action, rv.created_at, rv.via_delegation,
                        COALESCE(NULLIF(TRIM(CONCAT(COALESCE(e.first_name, ''), ' ', COALESCE(e.last_name, ''))), ''), u.username) AS reviewer_name
                 FROM budget_service_report_reviews rv
                 JOIN users u ON u.id = rv.reviewer_user_id
                 LEFT JOIN employees e ON e.id = u.employee_id
                 WHERE rv.report_id IN ($in) AND rv.action <> 'opened' ORDER BY rv.id",
                $ids
            ) as $rv) {
                $reviews[(int) $rv['report_id']][] = $rv;
            }
        }
        foreach ($rows as &$r) {
            $list = $reviews[(int) $r['report_id']] ?? [];
            $r['steps'] = [];
            foreach ($list as $rv) {
                if ((int) $rv['cycle_no'] === (int) $r['cycle_no']) {
                    $r['steps'][(int) $rv['step']] = $rv; // รอบการส่งล่าสุด
                }
            }
            $r['returns'] = array_values(array_filter($list, static fn (array $rv): bool => $rv['action'] === 'returned'));
        }
        unset($r);

        return $rows;
    }

    /** ตัวเลือกตัวกรอง */
    public static function options(): array
    {
        $db = Database::instance();
        [$scopeSql, $params] = self::scope();

        return [
            'years_be' => array_map('intval', array_column($db->fetchAll('SELECT DISTINCT YEAR(report_month) + 543 AS y FROM budget_service_report_periods WHERE deleted_at IS NULL ORDER BY y DESC'), 'y')),
            'academic_years' => $db->fetchAll('SELECT id, name FROM academic_years ORDER BY start_date DESC'),
            'fiscal_years' => $db->fetchAll('SELECT id, name FROM fiscal_years ORDER BY start_date DESC'),
            'rooms' => $db->fetchAll("SELECT DISTINCT a.service_room_id AS id, a.room_code, a.room_name FROM budget_service_report_assignments a WHERE a.deleted_at IS NULL AND $scopeSql ORDER BY a.room_code", $params),
            'locations' => $db->fetchAll("SELECT DISTINCT sl.id, sl.name_th FROM budget_service_report_assignments a JOIN service_locations sl ON sl.id = a.service_location_id WHERE a.deleted_at IS NULL AND $scopeSql ORDER BY sl.name_th", $params),
            'teachers' => $db->fetchAll("SELECT a.employee_id AS id, MAX(a.teacher_name) AS name FROM budget_service_report_assignments a WHERE a.deleted_at IS NULL AND $scopeSql GROUP BY a.employee_id ORDER BY name", $params),
        ];
    }

    /** ข้อความสรุปตัวกรอง (หัวรายงาน / Excel) */
    public static function filterText(array $f, array $options): string
    {
        $find = static function (array $list, int $id, string $col): ?string {
            foreach ($list as $row) {
                if ((int) $row['id'] === $id) {
                    return (string) $row[$col];
                }
            }

            return null;
        };
        $parts = [];
        if ($f['month'] > 0) {
            $parts[] = 'เดือน' . THAI_MONTHS[(int) $f['month']];
        }
        if ($f['year_be'] > 0) {
            $parts[] = 'ปี พ.ศ. ' . $f['year_be'];
        }
        if ($f['academic_year_id'] > 0 && ($n = $find($options['academic_years'], (int) $f['academic_year_id'], 'name')) !== null) {
            $parts[] = $n;
        }
        if ($f['fiscal_year_id'] > 0 && ($n = $find($options['fiscal_years'], (int) $f['fiscal_year_id'], 'name')) !== null) {
            $parts[] = $n;
        }
        if ($f['service_location_id'] > 0 && ($n = $find($options['locations'], (int) $f['service_location_id'], 'name_th')) !== null) {
            $parts[] = 'หน่วยบริการ ' . $n;
        }
        if ($f['service_room_id'] > 0 && ($n = $find($options['rooms'], (int) $f['service_room_id'], 'room_code')) !== null) {
            $parts[] = 'ห้อง ' . $n;
        }
        if ($f['employee_id'] > 0 && ($n = $find($options['teachers'], (int) $f['employee_id'], 'name')) !== null) {
            $parts[] = 'ครู ' . $n;
        }
        if ($f['status'] !== '') {
            $parts[] = 'สถานะ ' . ServiceReportLookup::STATUSES[$f['status']][0];
        }

        return $parts === [] ? 'ทุกรอบรายงาน' : implode(' · ', $parts);
    }

    /** แผ่นงาน Excel ทั้ง 3 รูปแบบ */
    public static function toSheets(array $rows, string $orgName, string $filterText): array
    {
        $s = self::summary($rows);
        $head = [[$orgName], ['รายงานผลการเข้ารับบริการ (ปว.) · ' . $filterText], ['ออกรายงานเมื่อ ' . thai_date(date('Y-m-d H:i:s'))], []];
        $overview = $head;
        $overview[] = ['รายการ', 'จำนวน'];
        foreach (['teachers', 'required', 'submitted', 'not_submitted', 'late', 'overdue', 'pending', 'revision', 'approved'] as $k) {
            $overview[] = [self::SUMMARY_LABELS[$k], $s[$k]];
        }
        $overview[] = ['ร้อยละการส่งรายงาน', $s['submit_pct']];
        $overview[] = ['ร้อยละความสำเร็จ (อนุมัติแล้ว)', $s['success_pct']];

        $rooms = $head;
        $rooms[] = ['รหัสห้อง', 'ห้องบริการ', 'หน่วยบริการ', 'จำนวนครู', 'ต้องส่ง', 'ส่งแล้ว', 'ยังไม่ส่ง', 'ส่งล่าช้า', 'อนุมัติแล้ว', 'ร้อยละการส่ง'];
        foreach (self::byRoom($rows) as $o) {
            $rooms[] = [$o['room_code'], $o['room_name'], (string) $o['location_name'], $o['teachers'], $o['required'], $o['submitted'], $o['not_submitted'], $o['late'], $o['approved'], $o['submit_pct']];
        }

        $people = $head;
        $people[] = ['ครู', 'ตำแหน่ง', 'ห้องบริการ', 'เดือนที่รายงาน', 'วันที่ส่ง', 'สถานะ', 'ส่งล่าช้า (วัน)',
            'ผู้ตรวจลำดับ 1', 'วันที่ตรวจลำดับ 1', 'ผู้ตรวจลำดับ 2', 'วันที่ตรวจลำดับ 2', 'ผู้อนุมัติ', 'วันที่อนุมัติ', 'ส่งกลับแก้ไข (ครั้ง)', 'ประวัติการส่งกลับ'];
        foreach (self::persons($rows) as $r) {
            $step = static fn (int $n, string $col): string => isset($r['steps'][$n]) ? (string) ($col === 'date' ? thai_date((string) $r['steps'][$n]['created_at']) : $r['steps'][$n]['reviewer_name']) : '';
            $people[] = [
                $r['teacher_name'], (string) $r['teacher_position'], $r['room_code'] . ' ' . $r['room_name'], ServiceReportLookup::monthLabel((string) $r['report_month']),
                $r['last_submitted_at'] ? thai_date((string) $r['last_submitted_at']) : '', ServiceReportLookup::STATUSES[$r['display_status']][0] ?? $r['display_status'],
                (int) $r['is_late'] === 1 ? (int) $r['late_days'] : '',
                $step(1, 'name'), $step(1, 'date'), $step(2, 'name'), $step(2, 'date'), $step(3, 'name'), $r['approved_at'] ? thai_date((string) $r['approved_at']) : '',
                (int) ($r['revision_count'] ?? 0),
                implode(' | ', array_map(static fn (array $rv): string => thai_date((string) $rv['created_at']) . ' ' . $rv['reviewer_name'], $r['returns'])),
            ];
        }

        $missing = $head;
        $missing[] = ['ครู', 'ห้องบริการ', 'เดือนที่รายงาน', 'กำหนดส่ง', 'สถานะ'];
        foreach (self::notSubmitted($rows) as $r) {
            $missing[] = [$r['teacher_name'], $r['room_code'] . ' ' . $r['room_name'], ServiceReportLookup::monthLabel((string) $r['report_month']),
                thai_date((string) $r['due_date'], false), ServiceReportLookup::STATUSES[$r['display_status']][0]];
        }

        return ['ภาพรวม' => $overview, 'แยกตามห้องบริการ' => $rooms, 'รายบุคคล' => $people, 'ครูที่ยังไม่ส่ง' => $missing];
    }

    /** @return array<string, bool> */
    public static function flags(array $r): array
    {
        $sent = $r['first_submitted_at'] !== null;
        $status = $r['report_status'];

        return [
            'submitted' => $sent,
            'not_submitted' => !$sent,
            'overdue' => !$sent && ServiceReportLookup::isPastDue((string) $r['due_date']),
            'late' => (int) ($r['is_late'] ?? 0) === 1,
            'pending' => in_array($status, ServiceReportReviewService::ACTIVE_STATUSES, true),
            'revision' => $status === 'revision_required',
            'approved' => $status === 'approved',
        ];
    }

    public static function pct(int $n, int $total): float
    {
        return $total > 0 ? round($n * 100 / $total, 1) : 0.0;
    }

    /** จำนวนรายงานที่มีผลการตรวจอย่างน้อย 1 ครั้ง */
    private static function reviewedCount(array $rows): int
    {
        $ids = array_values(array_filter(array_map(static fn (array $r): int => (int) $r['report_id'], $rows)));
        if ($ids === []) {
            return 0;
        }
        $in = implode(',', array_fill(0, count($ids), '?'));

        return (int) Database::instance()->fetchColumn(
            "SELECT COUNT(DISTINCT report_id) FROM budget_service_report_reviews WHERE report_id IN ($in) AND action <> 'opened'", $ids);
    }

    /** @return array{0: string, 1: array} */
    private static function scope(): array
    {
        if (ServiceReportLookup::canManageAssignments() || ServiceReportReviewService::isReviewer() || ServiceReportLookup::readScope() === 'all') {
            return ['1 = 1', []];
        }
        if (in_array(ServiceReportLookup::readScope(), [null, 'own'], true)) {
            // ครู (ของตนเอง): ตรงกับบัญชี หรือบุคลากรคนเดียวกันกรณีงานสร้างก่อนมีบัญชี
            return ['(a.user_id = ? OR a.employee_id = ?)', [Auth::id(), (int) (Auth::user()['employee_id'] ?? 0)]];
        }

        return ServiceReportLookup::assignmentScope('a');
    }
}
