<?php

declare(strict_types=1);

namespace Modules\CoreAdmin\Services;

use Core\Audit;
use Core\Database;
use Core\Exceptions\ValidationException;
use Core\Rbac;

/**
 * สังกัดบุคลากร 3 ระดับ (ตาราง personnel_affiliations) จัดการที่ ข้อมูลพื้นฐาน > ข้อมูลฝ่าย
 *   main = สังกัดหลัก, secondary = สังกัดรอง, sub = สังกัดย่อย (อยู่ภายใต้สังกัดรอง 1 รายการ)
 * บุคลากรเก็บเป็น id (employees.affiliation_*_id) ข้อความเป็นเพียงป้ายชื่อ
 * ไม่มีการลบ: รายการที่เลิกใช้ให้ปิดการใช้งาน (ข้อมูลบุคลากรเดิมยังอ้างถึงได้)
 *
 * ทุกรายการเป็นหน่วยสิทธิ์ด้วย: department_id = หน่วยใน departments ที่ระบบสร้าง/ปรับให้อัตโนมัติ (syncDepartments)
 *   บุคลากร: employees.department_id = หน่วยของสังกัดหลัก, service_unit_id = หน่วยของสังกัดย่อย (หรือสังกัดรอง) — ดู legacyColumns()
 */
final class AffiliationService
{
    public const LEVELS = [
        'main' => 'สังกัดหลัก',
        'secondary' => 'สังกัดรอง',
        'sub' => 'สังกัดย่อย',
    ];

    /** ฟิลด์ของบุคลากร ตามระดับ */
    public const FIELDS = [
        'main' => 'affiliation_main_id',
        'secondary' => 'affiliation_secondary_id',
        'sub' => 'affiliation_sub_id',
    ];

    public const LABELS = [
        'sort_order' => 'ลำดับที่',
        'name_th' => 'ชื่อ',
        'parent_id' => 'สังกัดรอง',
        'is_active' => 'สถานะการใช้งาน',
    ];

    public static function rules(): array
    {
        return [
            'sort_order' => 'required|integer',
            'name_th' => 'required|max:191',
            'parent_id' => 'nullable|integer',
            'is_active' => 'nullable|in:1',
        ];
    }

    /** ทุกรายการ เรียงตามระดับ/สังกัดรอง/ลำดับ พร้อมจำนวนบุคลากร (ไม่รวมบัญชีผู้ดูแลระบบสูงสุด) */
    public static function all(): array
    {
        $count = static fn (string $col): string => "(SELECT COUNT(*) FROM employees e WHERE e.{$col} = a.id AND e.deleted_at IS NULL AND "
            . PersonnelService::countableSql() . ')';

        return Database::instance()->fetchAll(
            "SELECT a.*, p.name_th AS parent_name, p.sort_order AS parent_sort,
                    CASE a.level WHEN 'main' THEN {$count('affiliation_main_id')}
                                 WHEN 'secondary' THEN {$count('affiliation_secondary_id')}
                                 ELSE {$count('affiliation_sub_id')} END AS employee_count
             FROM personnel_affiliations a
             LEFT JOIN personnel_affiliations p ON p.id = a.parent_id
             ORDER BY FIELD(a.level, 'main', 'secondary', 'sub'), COALESCE(p.sort_order, 0), a.parent_id, a.sort_order, a.id"
        );
    }

    /** @return array<string, list<array>> รายการแยกตามระดับ */
    public static function grouped(): array
    {
        $out = ['main' => [], 'secondary' => [], 'sub' => []];
        foreach (self::all() as $row) {
            $out[$row['level']][] = $row;
        }

        return $out;
    }

    public static function find(int $id): ?array
    {
        return Database::instance()->fetch('SELECT * FROM personnel_affiliations WHERE id = ?', [$id]);
    }

    public static function nextSortOrder(string $level, ?int $parentId): int
    {
        return (int) Database::instance()->fetchColumn(
            'SELECT COALESCE(MAX(sort_order), 0) + 1 FROM personnel_affiliations WHERE level = ? AND parent_id <=> ?', [$level, $parentId]
        );
    }

    /**
     * หน่วยสิทธิ์ (departments) ของทุกรายการสังกัด: สร้างให้รายการที่ยังไม่มี (รหัส AFF_<id>)
     * แล้วปรับชื่อ สถานะ ลำดับ ประเภท และหน่วยแม่ ให้ตรงกับรายการสังกัด
     *   สังกัดหลัก = ฝ่าย (คงประเภทเดิม) · สังกัดรอง = กลุ่มหน่วย (service_unit) · สังกัดย่อย = หน่วย (unit) ภายใต้หน่วยของสังกัดรอง
     * เรียกทุกครั้งที่เพิ่ม/แก้/เปิด-ปิด/จัดลำดับ (ตาราง departments ไม่มีหน้าจัดการแยกแล้ว)
     */
    public static function syncDepartments(): void
    {
        $db = Database::instance();
        $db->transaction(static function (Database $db): void {
            foreach ($db->fetchAll('SELECT id, level, name_th, is_active FROM personnel_affiliations WHERE department_id IS NULL') as $a) {
                $deptId = $db->insert('departments', [
                    'code' => 'AFF_' . (int) $a['id'],
                    'name_th' => $a['name_th'],
                    'type' => ['main' => 'division', 'secondary' => 'service_unit', 'sub' => 'unit'][$a['level']],
                    'sort_order' => 0,
                    'is_active' => (int) $a['is_active'],
                ]);
                $db->update('personnel_affiliations', ['department_id' => $deptId], ['id' => (int) $a['id']]);
            }
            $rows = $db->fetchAll(
                'SELECT a.id, a.level, a.name_th, a.is_active, a.sort_order, a.department_id,
                        p.sort_order AS parent_sort, p.department_id AS parent_department
                 FROM personnel_affiliations a LEFT JOIN personnel_affiliations p ON p.id = a.parent_id'
            );
            foreach ($rows as $a) {
                $sort = (int) $a['sort_order'];
                $row = ['name_th' => $a['name_th'], 'is_active' => (int) $a['is_active']];
                if ($a['level'] === 'main') {
                    $row['sort_order'] = min($sort, 99);
                } elseif ($a['level'] === 'secondary') {
                    $row += ['sort_order' => min(100 + $sort * 100, 65535), 'type' => 'service_unit'];
                } else {
                    $row += ['sort_order' => min(100 + (int) $a['parent_sort'] * 100 + min($sort, 99), 65535), 'type' => 'unit',
                        'parent_id' => $a['parent_department'] !== null ? (int) $a['parent_department'] : null];
                }
                $db->update('departments', $row, ['id' => (int) $a['department_id']]);
            }
        });
    }

    public static function create(string $level, array $data): int
    {
        $row = self::row($level, $data, null);
        $id = Database::instance()->insert('personnel_affiliations', $row);
        self::syncDepartments();
        Audit::log('affiliation.created', 'core', 'personnel_affiliations', $id, null, $row);

        return $id;
    }

    public static function update(array $current, array $data): void
    {
        $id = (int) $current['id'];
        $row = self::row((string) $current['level'], $data, $current);
        Database::instance()->update('personnel_affiliations', $row, ['id' => $id]);
        self::syncDepartments();
        Audit::log('affiliation.updated', 'core', 'personnel_affiliations', $id, self::snapshot($current), $row);
    }

    public static function setActive(array $current, bool $active): void
    {
        $id = (int) $current['id'];
        Database::instance()->update('personnel_affiliations', ['is_active' => $active ? 1 : 0], ['id' => $id]);
        self::syncDepartments();
        Audit::log($active ? 'affiliation.enabled' : 'affiliation.disabled', 'core', 'personnel_affiliations', $id,
            ['is_active' => (int) $current['is_active']], ['is_active' => $active ? 1 : 0]);
    }

    /**
     * เลื่อนลำดับขึ้น/ลงหนึ่งตำแหน่งภายในกลุ่มเดียวกัน (ระดับเดียวกัน และสังกัดรองเดียวกันสำหรับสังกัดย่อย)
     * จัดเลขลำดับใหม่ 1..n ทั้งกลุ่ม เพื่อให้ลำดับไม่ซ้ำกัน
     */
    public static function move(array $current, string $direction): void
    {
        $db = Database::instance();
        $parentId = $current['parent_id'] !== null ? (int) $current['parent_id'] : null;
        $ids = array_map('intval', array_column($db->fetchAll(
            'SELECT id FROM personnel_affiliations WHERE level = ? AND parent_id <=> ? ORDER BY sort_order, id',
            [$current['level'], $parentId]
        ), 'id'));
        $pos = array_search((int) $current['id'], $ids, true);
        $swap = $direction === 'up' ? $pos - 1 : $pos + 1;
        if ($pos === false || $swap < 0 || $swap >= count($ids)) {
            return;
        }
        [$ids[$pos], $ids[$swap]] = [$ids[$swap], $ids[$pos]];
        $before = (int) $current['sort_order'];
        $db->transaction(static function (Database $db) use ($ids): void {
            foreach ($ids as $i => $id) {
                $db->update('personnel_affiliations', ['sort_order' => $i + 1], ['id' => $id]);
            }
        });
        self::syncDepartments();
        Audit::log('affiliation.reordered', 'core', 'personnel_affiliations', (int) $current['id'],
            ['sort_order' => $before], ['sort_order' => $swap + 1]);
    }

    private static function row(string $level, array $data, ?array $current): array
    {
        $db = Database::instance();
        $errors = [];
        $id = $current !== null ? (int) $current['id'] : 0;
        $parentId = $level === 'sub' && !empty($data['parent_id']) ? (int) $data['parent_id'] : null;
        if ($level === 'sub') {
            $parent = $parentId !== null ? self::find($parentId) : null;
            if ($parent === null || $parent['level'] !== 'secondary') {
                $errors['parent_id'][] = 'กรุณาเลือกสังกัดรองที่สังกัดย่อยนี้อยู่ภายใต้';
            } elseif ($current !== null && (int) $current['parent_id'] !== $parentId && $db->fetchColumn(
                'SELECT 1 FROM employees WHERE affiliation_sub_id = ? LIMIT 1', [$id]
            ) !== null) {
                // บุคลากรเก็บสังกัดรองแยกไว้ ย้ายสังกัดย่อยข้ามกลุ่มแล้วข้อมูลจะไม่ตรงกัน
                $errors['parent_id'][] = 'ย้ายไปสังกัดรองอื่นไม่ได้ เนื่องจากมีบุคลากรเลือกสังกัดย่อยนี้แล้ว — เพิ่มรายการใหม่และปิดการใช้งานรายการนี้แทน';
            }
        }
        $name = trim((string) $data['name_th']);
        if ($name !== '' && $db->fetchColumn(
            'SELECT 1 FROM personnel_affiliations WHERE level = ? AND parent_id <=> ? AND name_th = ? AND id <> ?',
            [$level, $parentId, $name, $id]
        ) !== null) {
            $errors['name_th'][] = 'มี' . self::LEVELS[$level] . "ชื่อ \"{$name}\" อยู่แล้ว" . ($level === 'sub' ? 'ในสังกัดรองนี้' : '');
        }
        $sort = (int) $data['sort_order'];
        if ($sort < 0 || $sort > 65535) {
            $errors['sort_order'][] = 'ลำดับที่ต้องอยู่ระหว่าง 0-65535';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return [
            'level' => $level,
            'parent_id' => $parentId,
            'name_th' => $name,
            'sort_order' => $sort,
            'is_active' => ($data['is_active'] ?? null) === '1' ? 1 : 0,
        ];
    }

    private static function snapshot(array $a): array
    {
        return array_intersect_key($a, array_flip(['level', 'parent_id', 'name_th', 'sort_order', 'is_active']));
    }

    // ------------------------------------------------------------------ ใช้กับข้อมูลบุคลากร

    /**
     * ตัวเลือกในฟอร์มบุคลากร: รายการที่เปิดใช้งาน + รายการที่บุคลากรคนนี้บันทึกไว้แล้ว (แม้ปิดใช้งาน)
     * สังกัดหลักสำหรับผู้มีสิทธิ์รายฝ่าย: เฉพาะสังกัดหลักที่เป็นฝ่ายของตน (ไม่ย้ายบุคลากรออกนอกขอบเขตสิทธิ์)
     * @return array{main: list<array>, secondary: list<array>, sub: list<array>}
     */
    public static function formOptions(?array $employee = null): array
    {
        $keep = [];
        foreach (self::FIELDS as $field) {
            if (!empty($employee[$field])) {
                $keep[] = (int) $employee[$field];
            }
        }
        $rows = Database::instance()->fetchAll(
            'SELECT a.id, a.level, a.parent_id, a.name_th, a.department_id, a.is_active FROM personnel_affiliations a
             LEFT JOIN personnel_affiliations p ON p.id = a.parent_id
             ORDER BY COALESCE(p.sort_order, 0), a.parent_id, a.sort_order, a.id'
        );
        $mainAllowed = self::allowedMainIds();
        $out = ['main' => [], 'secondary' => [], 'sub' => []];
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            $kept = in_array($id, $keep, true);
            if ((int) $r['is_active'] !== 1 && !$kept) {
                continue;
            }
            if ($r['level'] === 'main' && $mainAllowed !== null && !in_array($id, $mainAllowed, true) && !$kept) {
                continue;
            }
            $out[$r['level']][] = $r;
        }

        return $out;
    }

    /** null = เลือกสังกัดหลักได้ทุกรายการ (สิทธิ์ระดับทั้งหน่วยงาน) */
    public static function allowedMainIds(): ?array
    {
        if (Rbac::canAny(['core.employees.create_all', 'core.employees.update_all', 'core.employees.import_all'])) {
            return null;
        }
        $depts = Rbac::departmentIds();
        $rows = Database::instance()->fetchAll("SELECT id, department_id FROM personnel_affiliations WHERE level = 'main'");

        return array_values(array_map('intval', array_column(array_filter($rows,
            static fn (array $r): bool => $r['department_id'] !== null && in_array((int) $r['department_id'], $depts, true)), 'id')));
    }

    /**
     * ตรวจสังกัด 3 ระดับของบุคลากร (ฟอร์มและ CSV ใช้ร่วมกัน)
     *   - สังกัดหลักและสังกัดรองต้องเลือก, สังกัดย่อยต้องเลือกเมื่อสังกัดรองนั้นมีสังกัดย่อยที่เปิดใช้งาน
     *   - สังกัดย่อยต้องอยู่ภายใต้สังกัดรองที่เลือก
     *   - รายการที่ปิดใช้งานเลือกไม่ได้ ยกเว้นเป็นค่าเดิมที่บันทึกไว้แล้วของบุคลากรคนนี้
     * $locked: ระดับที่ผู้ใช้แก้ไม่ได้ (ใช้ค่าเดิมโดยไม่บังคับกรอก)
     * @return array{affiliation_main_id: ?int, affiliation_secondary_id: ?int, affiliation_sub_id: ?int}
     */
    public static function validate(array $data, ?array $current, array $locked = []): array
    {
        $ids = [];
        foreach (self::FIELDS as $level => $field) {
            $raw = in_array($level, $locked, true) ? ($current[$field] ?? null) : ($data[$field] ?? null);
            $ids[$level] = $raw !== null && $raw !== '' && ctype_digit((string) $raw) ? (int) $raw : null;
        }
        $rows = [];
        $errors = [];
        foreach ($ids as $level => $id) {
            if ($id === null) {
                continue;
            }
            $row = self::find($id);
            $field = self::FIELDS[$level];
            $isCurrent = $current !== null && $current[$field] !== null && (int) $current[$field] === $id;
            if ($row === null || $row['level'] !== $level) {
                $errors[$field][] = 'ไม่พบ' . self::LEVELS[$level] . 'ที่เลือก';
            } elseif ((int) $row['is_active'] !== 1 && !$isCurrent) {
                $errors[$field][] = self::LEVELS[$level] . ' "' . $row['name_th'] . '" ปิดการใช้งานแล้ว เลือกรายการอื่น';
            } elseif ($level === 'main' && !$isCurrent && ($allowed = self::allowedMainIds()) !== null && !in_array($id, $allowed, true)) {
                $errors[$field][] = 'คุณไม่มีสิทธิ์เลือกสังกัดหลักนี้';
            } else {
                $rows[$level] = $row;
            }
        }
        foreach (['main', 'secondary'] as $level) {
            if ($ids[$level] === null && !in_array($level, $locked, true)) {
                $errors[self::FIELDS[$level]][] = 'กรุณาเลือก' . self::LEVELS[$level];
            }
        }
        if (isset($rows['sub'], $rows['secondary']) && (int) $rows['sub']['parent_id'] !== (int) $rows['secondary']['id']) {
            $errors['affiliation_sub_id'][] = 'สังกัดย่อยที่เลือกไม่อยู่ภายใต้ "' . $rows['secondary']['name_th'] . '"';
        } elseif (isset($rows['sub']) && $ids['secondary'] === null) {
            $errors['affiliation_sub_id'][] = 'เลือกสังกัดรองก่อนสังกัดย่อย';
        }
        if ($ids['sub'] === null && isset($rows['secondary']) && !in_array('sub', $locked, true)
            && Database::instance()->fetchColumn(
                "SELECT 1 FROM personnel_affiliations WHERE level = 'sub' AND parent_id = ? AND is_active = 1 LIMIT 1", [(int) $rows['secondary']['id']]
            ) !== null) {
            $errors['affiliation_sub_id'][] = 'กรุณาเลือกสังกัดย่อยของ "' . $rows['secondary']['name_th'] . '"';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return [
            'affiliation_main_id' => $ids['main'],
            'affiliation_secondary_id' => $ids['secondary'],
            'affiliation_sub_id' => $ids['sub'],
        ];
    }

    /**
     * คอลัมน์ฝ่าย/งานเดิมที่ตั้งจากสังกัด (ขอบเขตสิทธิ์ของผู้ใช้ งานวิจัย รายงาน ยังอ่านคอลัมน์เหล่านี้)
     *   department_id: หน่วยของสังกัดหลัก (ไม่มีสังกัดหลัก = คงค่าเดิม)
     *   service_unit_id: หน่วยของสังกัดย่อย หรือของสังกัดรองเมื่อไม่มีสังกัดย่อย
     * @return array{department_id: ?int, service_unit_id: ?int}
     */
    public static function legacyColumns(array $aff, ?array $current): array
    {
        $link = static function (?int $id): ?int {
            if ($id === null) {
                return null;
            }
            $v = Database::instance()->fetchColumn('SELECT department_id FROM personnel_affiliations WHERE id = ?', [$id]);

            return $v !== null ? (int) $v : null;
        };
        $dept = $link($aff['affiliation_main_id']);

        return [
            'department_id' => $dept ?? ($current !== null && $current['department_id'] !== null ? (int) $current['department_id'] : null),
            'service_unit_id' => $link($aff['affiliation_sub_id']) ?? $link($aff['affiliation_secondary_id']),
        ];
    }

    /** "สังกัดหลัก → สังกัดรอง → สังกัดย่อย" (ข้ามระดับที่ว่าง) */
    public static function path(array $row): string
    {
        return implode(' → ', array_filter([
            $row['affiliation_main_name'] ?? null,
            $row['affiliation_secondary_name'] ?? null,
            $row['affiliation_sub_name'] ?? null,
        ], static fn ($v): bool => $v !== null && $v !== ''));
    }

    /**
     * จำนวนบุคลากรตามสังกัดหลัก/สังกัดรอง (เฉพาะสถานะปฏิบัติงาน ไม่รวมบัญชีผู้ดูแลระบบสูงสุด)
     * $scope = [where, params] จาก Rbac::scopeCondition (alias e = employees, u = users)
     * @return array{main: list<array>, secondary: list<array>, matrix: array<int, array<int, int>>, unassigned: int}
     */
    public static function counts(array $scope = ['1=1', []]): array
    {
        [$where, $params] = $scope;
        $db = Database::instance();
        $rows = $db->fetchAll(
            "SELECT e.affiliation_main_id AS m, e.affiliation_secondary_id AS s, COUNT(*) AS total
             FROM employees e LEFT JOIN users u ON u.employee_id = e.id AND u.deleted_at IS NULL
             WHERE e.deleted_at IS NULL AND e.status = 'active' AND {$where} AND " . PersonnelService::countableSql() . '
             GROUP BY e.affiliation_main_id, e.affiliation_secondary_id',
            $params
        );
        $matrix = [];
        $unassigned = 0;
        foreach ($rows as $r) {
            if ($r['m'] === null || $r['s'] === null) {
                $unassigned += (int) $r['total'];
            }
            $matrix[(int) $r['m']][(int) $r['s']] = ($matrix[(int) $r['m']][(int) $r['s']] ?? 0) + (int) $r['total'];
        }
        $list = static fn (string $level): array => $db->fetchAll(
            'SELECT id, name_th, is_active FROM personnel_affiliations WHERE level = ? ORDER BY sort_order, id', [$level]
        );

        return ['main' => $list('main'), 'secondary' => $list('secondary'), 'matrix' => $matrix, 'unassigned' => $unassigned];
    }

    /**
     * ตารางไขว้ สังกัดหลัก (แถว) × สังกัดรอง (คอลัมน์) สำหรับรายงาน/Excel
     * รายการที่ปิดใช้งานและไม่มีบุคลากรไม่แสดง · บุคลากรที่ยังไม่ระบุสังกัดรวมไว้ในแถว/คอลัมน์ "ยังไม่ระบุ"
     * @return array{columns: list<string>, rows: list<array{name: string, cells: list<int>, total: int}>, totals: list<int>, total: int, unassigned: int}
     */
    public static function crossTable(array $counts): array
    {
        $m = $counts['matrix'];
        $colIds = [];
        $columns = [];
        foreach ($counts['secondary'] as $s) {
            $sum = array_sum(array_map(static fn (array $r): int => $r[(int) $s['id']] ?? 0, $m));
            if ((int) $s['is_active'] === 1 || $sum > 0) {
                $colIds[] = (int) $s['id'];
                $columns[] = $s['name_th'];
            }
        }
        if (array_sum(array_map(static fn (array $r): int => $r[0] ?? 0, $m)) > 0) {
            $colIds[] = 0;
            $columns[] = 'ยังไม่ระบุ';
        }
        $rowDefs = [];
        foreach ($counts['main'] as $a) {
            if ((int) $a['is_active'] === 1 || array_sum($m[(int) $a['id']] ?? []) > 0) {
                $rowDefs[(int) $a['id']] = $a['name_th'];
            }
        }
        if (array_sum($m[0] ?? []) > 0) {
            $rowDefs[0] = 'ยังไม่ระบุ';
        }
        $rows = [];
        $totals = array_fill(0, count($colIds), 0);
        foreach ($rowDefs as $id => $name) {
            $cells = array_map(static fn (int $c): int => $m[$id][$c] ?? 0, $colIds);
            foreach ($cells as $i => $n) {
                $totals[$i] += $n;
            }
            $rows[] = ['name' => $name, 'cells' => $cells, 'total' => array_sum($cells)];
        }

        return ['columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'total' => array_sum($totals), 'unassigned' => $counts['unassigned']];
    }
}
