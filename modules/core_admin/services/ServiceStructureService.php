<?php

declare(strict_types=1);

namespace Modules\CoreAdmin\Services;

use Core\Audit;
use Core\Auth;
use Core\Database;
use Core\Exceptions\HttpException;
use Core\Exceptions\ValidationException;

/**
 * ข้อมูลห้องบริการ 3 ระดับ (มาตรฐานกลางของห้องเรียน/สถานที่ให้บริการ) จัดการที่ ข้อมูลพื้นฐาน > ข้อมูลห้องบริการ
 *   modes     = ระดับ 1 ประเภทการรับบริการ (service_modes)
 *   types     = ระดับ 2 ลักษณะการรับบริการ (service_types, อยู่ภายใต้ประเภท)
 *   locations = ระดับ 3 ห้องเรียน/หน่วยบริการ/สถานที่ให้บริการ (service_locations, อยู่ภายใต้ลักษณะ)
 * ข้อมูลอื่นอ้างถึงด้วย id เท่านั้น (ห้องบริการรายปี, การรับบริการรายปีของนักเรียน)
 * ไม่มีการลบ: ปิดการใช้งานแทน (รายการที่ปิดไม่แสดงในตัวเลือกใหม่ ข้อมูลเดิมยังอ้างถึงได้)
 * สถานที่ที่เป็นหน่วยเดียวกับสังกัดย่อยของบุคลากร ผูก department_id กับหน่วยสิทธิ์ชุดเดียวกัน (departments)
 */
final class ServiceStructureService
{
    public const LEVELS = [
        'modes' => 'ประเภทการรับบริการ',
        'types' => 'ลักษณะการรับบริการ',
        'locations' => 'ห้องเรียน/สถานที่ให้บริการ',
    ];

    /** ตาราง, คอลัมน์แม่, ตารางแม่ ของแต่ละระดับ */
    private const META = [
        'modes' => ['table' => 'service_modes', 'parent' => null, 'parentLevel' => null],
        'types' => ['table' => 'service_types', 'parent' => 'service_mode_id', 'parentLevel' => 'modes'],
        'locations' => ['table' => 'service_locations', 'parent' => 'service_type_id', 'parentLevel' => 'types'],
    ];

    public const CODE_PATTERN = '/^[A-Z0-9_-]{1,30}$/';

    public const LABELS = [
        'code' => 'รหัส',
        'name_th' => 'ชื่อ',
        'parent_id' => 'รายการระดับบน',
        'department_id' => 'หน่วยสิทธิ์ (สังกัดย่อยของบุคลากร)',
        'sort_order' => 'ลำดับที่',
        'is_active' => 'สถานะการใช้งาน',
    ];

    public static function rules(): array
    {
        return [
            'code' => 'required|max:30',
            'name_th' => 'required|max:191',
            'parent_id' => 'nullable|integer',
            'department_id' => 'nullable|integer',
            'sort_order' => 'nullable|integer',
            'is_active' => 'nullable|in:1',
        ];
    }

    public static function level(string $level): string
    {
        if (!isset(self::META[$level])) {
            throw new HttpException(404);
        }

        return $level;
    }

    public static function parentLevel(string $level): ?string
    {
        return self::META[self::level($level)]['parentLevel'];
    }

    // ---------------------------------------------------------------- อ่านข้อมูล

    /**
     * รายการทุกระดับพร้อมจำนวนที่ถูกนำไปใช้
     *   children = รายการระดับล่าง, rooms = ห้องบริการรายปี, students = การรับบริการรายปีของนักเรียน (ทุกปี)
     * @return array{modes: list<array>, types: list<array>, locations: list<array>}
     */
    public static function all(): array
    {
        $db = Database::instance();

        return [
            'modes' => $db->fetchAll(
                'SELECT m.*, (SELECT COUNT(*) FROM service_types t WHERE t.service_mode_id = m.id) AS children,
                        (SELECT COUNT(*) FROM service_rooms r JOIN service_types t ON t.id = r.service_type_id WHERE t.service_mode_id = m.id) AS rooms,
                        (SELECT COUNT(*) FROM academic_student_enrollments en JOIN service_types t ON t.id = en.service_type_id WHERE t.service_mode_id = m.id) AS students
                 FROM service_modes m ORDER BY m.sort_order, m.id'
            ),
            'types' => $db->fetchAll(
                'SELECT t.*, t.service_mode_id AS parent_id, m.name_th AS parent_name,
                        (SELECT COUNT(*) FROM service_locations l WHERE l.service_type_id = t.id) AS children,
                        (SELECT COUNT(*) FROM service_rooms r WHERE r.service_type_id = t.id) AS rooms,
                        (SELECT COUNT(*) FROM academic_student_enrollments en WHERE en.service_type_id = t.id) AS students
                 FROM service_types t JOIN service_modes m ON m.id = t.service_mode_id
                 ORDER BY m.sort_order, m.id, t.sort_order, t.id'
            ),
            'locations' => $db->fetchAll(
                'SELECT l.*, l.service_type_id AS parent_id, t.name_th AS parent_name, t.service_mode_id, d.name_th AS department_name,
                        0 AS children,
                        (SELECT COUNT(*) FROM service_rooms r WHERE r.service_location_id = l.id) AS rooms,
                        (SELECT COUNT(*) FROM academic_student_enrollments en WHERE en.service_location_id = l.id) AS students
                 FROM service_locations l JOIN service_types t ON t.id = l.service_type_id
                 JOIN service_modes m ON m.id = t.service_mode_id
                 LEFT JOIN departments d ON d.id = l.department_id
                 ORDER BY m.sort_order, m.id, t.sort_order, t.id, l.sort_order, l.id'
            ),
        ];
    }

    public static function find(string $level, int $id): ?array
    {
        $meta = self::META[self::level($level)];
        $parent = $meta['parent'] !== null ? ", {$meta['parent']} AS parent_id" : ', NULL AS parent_id';

        return Database::instance()->fetch("SELECT *{$parent} FROM {$meta['table']} WHERE id = ?", [$id]);
    }

    /**
     * ข้อมูลสำหรับช่องเลือกแบบต่อเนื่อง (ประเภท → ลักษณะ → สถานที่)
     * รายการที่ปิดใช้งานไม่แสดง ยกเว้น id ที่ระบุใน $keep (ค่าที่บันทึกไว้แล้ว) เพื่อไม่ให้ค่าเดิมหายตอนแก้ไข
     * @param array{modes?: list<int>, types?: list<int>, locations?: list<int>} $keep
     * @return array{modes: list<array>, types: list<array>, locations: list<array>}
     */
    public static function tree(array $keep = []): array
    {
        $db = Database::instance();
        $in = static function (array $ids): array {
            $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

            return [$ids === [] ? '0' : implode(',', array_fill(0, count($ids), '?')), $ids === [] ? [] : $ids];
        };
        [$mIn, $mIds] = $in($keep['modes'] ?? []);
        [$tIn, $tIds] = $in($keep['types'] ?? []);
        [$lIn, $lIds] = $in($keep['locations'] ?? []);

        return [
            'modes' => $db->fetchAll(
                "SELECT id, code, name_th, is_active FROM service_modes WHERE is_active = 1 OR id IN ({$mIn}) ORDER BY sort_order, id", $mIds
            ),
            'types' => $db->fetchAll(
                "SELECT t.id, t.service_mode_id, t.code, t.name_th, t.is_active FROM service_types t
                 JOIN service_modes m ON m.id = t.service_mode_id
                 WHERE (t.is_active = 1 AND m.is_active = 1) OR t.id IN ({$tIn}) ORDER BY m.sort_order, t.sort_order, t.id", $tIds
            ),
            'locations' => $db->fetchAll(
                "SELECT l.id, l.service_type_id, l.code, l.name_th, l.department_id, l.is_active FROM service_locations l
                 JOIN service_types t ON t.id = l.service_type_id JOIN service_modes m ON m.id = t.service_mode_id
                 WHERE (l.is_active = 1 AND t.is_active = 1 AND m.is_active = 1) OR l.id IN ({$lIn})
                 ORDER BY t.sort_order, l.sort_order, l.id", $lIds
            ),
        ];
    }

    /** ชื่อเต็ม "ประเภท › ลักษณะ › สถานที่" (ใช้แสดงผล/ส่งออก) */
    public static function pathLabel(?string $mode, ?string $type, ?string $location): string
    {
        $parts = array_filter([$mode, $type, $location], static fn ($v): bool => $v !== null && $v !== '');

        return $parts === [] ? '-' : implode(' › ', $parts);
    }

    /**
     * ตรวจความสัมพันธ์ลักษณะ → สถานที่ ฝั่ง Backend (ใช้กับห้องบริการรายปีและการรับบริการรายปี)
     *   - ลักษณะต้องมีอยู่ และเปิดใช้งาน (ยกเว้นเป็นค่าเดิม)
     *   - ถ้าลักษณะนั้นมีสถานที่ที่เปิดใช้งาน ต้องเลือกสถานที่ (รองรับลักษณะที่ไม่มีรายการย่อย)
     *   - สถานที่ต้องอยู่ภายใต้ลักษณะที่เลือก และเปิดใช้งาน (ยกเว้นเป็นค่าเดิม)
     * @param array{type?: ?int, location?: ?int} $current ค่าที่บันทึกไว้เดิม
     * @return array{type: ?array, location: ?array, errors: array<string, list<string>>}
     */
    public static function checkChain(?int $typeId, ?int $locationId, array $current, string $typeField, string $locationField, bool $typeRequired = true): array
    {
        $db = Database::instance();
        $errors = [];
        $type = null;
        $location = null;
        if ($typeId === null) {
            if ($typeRequired) {
                $errors[$typeField][] = 'กรุณาเลือกลักษณะการรับบริการ';
            }
        } else {
            $type = $db->fetch(
                'SELECT t.*, m.is_active AS mode_active FROM service_types t JOIN service_modes m ON m.id = t.service_mode_id WHERE t.id = ?', [$typeId]
            );
            if ($type === null) {
                $errors[$typeField][] = 'ไม่พบลักษณะการรับบริการที่เลือก';
            } elseif (($typeId !== ($current['type'] ?? null)) && ((int) $type['is_active'] !== 1 || (int) $type['mode_active'] !== 1)) {
                $errors[$typeField][] = 'ลักษณะการรับบริการที่เลือกปิดใช้งานแล้ว';
            }
        }
        if ($type !== null && !isset($errors[$typeField])) {
            if ($locationId !== null) {
                $location = $db->fetch('SELECT * FROM service_locations WHERE id = ?', [$locationId]);
                if ($location === null || (int) $location['service_type_id'] !== $typeId) {
                    $errors[$locationField][] = 'ห้องเรียน/สถานที่ให้บริการไม่อยู่ในลักษณะการรับบริการที่เลือก';
                    $location = null;
                } elseif ($locationId !== ($current['location'] ?? null) && (int) $location['is_active'] !== 1) {
                    $errors[$locationField][] = 'ห้องเรียน/สถานที่ให้บริการที่เลือกปิดใช้งานแล้ว';
                }
            } elseif ($db->fetchColumn('SELECT 1 FROM service_locations WHERE service_type_id = ? AND is_active = 1 LIMIT 1', [$typeId]) !== null) {
                $errors[$locationField][] = 'กรุณาเลือกห้องเรียน/หน่วยบริการ/สถานที่ให้บริการ';
            }
        }

        return ['type' => $type, 'location' => $location, 'errors' => $errors];
    }

    // ---------------------------------------------------------------- เพิ่ม / แก้ไข / เปิด-ปิด / จัดลำดับ

    public static function create(string $level, array $data): int
    {
        $meta = self::META[self::level($level)];
        $row = self::row($level, $data, null);
        $row['sort_order'] ??= self::nextSortOrder($level, $meta['parent'] !== null ? (int) $row[$meta['parent']] : null);
        $id = Database::instance()->insert($meta['table'], $row + ['created_by' => Auth::id()]);
        Audit::log('service_structure.created', 'core', $meta['table'], $id, null, self::snapshot($level, $id));

        return $id;
    }

    public static function update(string $level, array $current, array $data): void
    {
        $meta = self::META[self::level($level)];
        $id = (int) $current['id'];
        $before = self::snapshot($level, $id);
        $row = self::row($level, $data, $current);
        if ($row['sort_order'] === null) {
            unset($row['sort_order']);
        }
        Database::instance()->update($meta['table'], $row + ['updated_by' => Auth::id()], ['id' => $id]);
        Audit::log('service_structure.updated', 'core', $meta['table'], $id, $before, self::snapshot($level, $id));
    }

    public static function setActive(string $level, array $current, bool $active): void
    {
        $meta = self::META[self::level($level)];
        $id = (int) $current['id'];
        Database::instance()->update($meta['table'], ['is_active' => $active ? 1 : 0, 'updated_by' => Auth::id()], ['id' => $id]);
        Audit::log($active ? 'service_structure.activated' : 'service_structure.deactivated', 'core', $meta['table'], $id,
            ['is_active' => (int) $current['is_active']], ['is_active' => $active ? 1 : 0, 'name_th' => $current['name_th']]);
    }

    /** เลื่อนลำดับขึ้น/ลง ภายในรายการแม่เดียวกัน (สลับกับรายการข้างเคียง แล้วเรียงเลข 1..n ใหม่) */
    public static function move(string $level, array $current, string $direction): void
    {
        $meta = self::META[self::level($level)];
        $db = Database::instance();
        $where = $meta['parent'] !== null ? "{$meta['parent']} = ?" : '1 = 1';
        $params = $meta['parent'] !== null ? [(int) $current['parent_id']] : [];
        $db->transaction(static function (Database $db) use ($meta, $where, $params, $current, $direction): void {
            $ids = array_map('intval', array_column($db->fetchAll(
                "SELECT id FROM {$meta['table']} WHERE {$where} ORDER BY sort_order, id FOR UPDATE", $params
            ), 'id'));
            $i = array_search((int) $current['id'], $ids, true);
            $j = $direction === 'up' ? $i - 1 : $i + 1;
            if ($i === false || !isset($ids[$j])) {
                return;
            }
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
            foreach ($ids as $n => $id) {
                $db->update($meta['table'], ['sort_order' => $n + 1], ['id' => $id]);
            }
        });
        Audit::log('service_structure.moved', 'core', $meta['table'], (int) $current['id'], null, ['direction' => $direction, 'name_th' => $current['name_th']]);
    }

    public static function nextSortOrder(string $level, ?int $parentId): int
    {
        $meta = self::META[self::level($level)];
        $sql = "SELECT COALESCE(MAX(sort_order), 0) + 1 FROM {$meta['table']}";

        return (int) ($meta['parent'] !== null
            ? Database::instance()->fetchColumn("{$sql} WHERE {$meta['parent']} = ?", [(int) $parentId])
            : Database::instance()->fetchColumn($sql));
    }

    /** หน่วยสิทธิ์ที่ผูกกับสถานที่ได้: หน่วยย่อย (unit) ที่ยังไม่ถูกสถานที่อื่นผูก (ชุดเดียวกับสังกัดย่อยของบุคลากร) */
    public static function departmentOptions(?int $exceptLocationId = null): array
    {
        return Database::instance()->fetchAll(
            "SELECT d.id, d.name_th, p.name_th AS parent_name FROM departments d LEFT JOIN departments p ON p.id = d.parent_id
             WHERE d.type = 'unit' AND d.is_active = 1
               AND NOT EXISTS (SELECT 1 FROM service_locations l WHERE l.department_id = d.id AND l.id <> ?)
             ORDER BY d.sort_order, d.id",
            [$exceptLocationId ?? 0]
        );
    }

    private static function row(string $level, array $data, ?array $current): array
    {
        $meta = self::META[$level];
        $db = Database::instance();
        $errors = [];
        $id = $current !== null ? (int) $current['id'] : 0;

        $code = strtoupper(trim((string) ($data['code'] ?? '')));
        if (preg_match(self::CODE_PATTERN, $code) !== 1) {
            $errors['code'][] = 'รหัสใช้ตัวอักษรภาษาอังกฤษพิมพ์ใหญ่ ตัวเลข _ หรือ - ไม่เกิน 30 ตัว เช่น EI_1';
        } elseif ($db->fetchColumn("SELECT 1 FROM {$meta['table']} WHERE code = ? AND id <> ?", [$code, $id]) !== null) {
            $errors['code'][] = "รหัส {$code} มีอยู่แล้ว";
        }
        $name = trim((string) preg_replace('/\s+/u', ' ', (string) ($data['name_th'] ?? '')));
        if ($name === '') {
            $errors['name_th'][] = 'กรุณากรอกชื่อ';
        }

        $row = ['code' => $code, 'name_th' => $name];
        $parentId = null;
        if ($meta['parent'] !== null) {
            $parentId = !empty($data['parent_id']) ? (int) $data['parent_id'] : 0;
            $parentTable = self::META[$meta['parentLevel']]['table'];
            if ($db->fetchColumn("SELECT 1 FROM {$parentTable} WHERE id = ?", [$parentId]) === null) {
                $errors['parent_id'][] = 'กรุณาเลือก' . self::LEVELS[$meta['parentLevel']];
            } elseif ($current !== null && $parentId !== (int) $current['parent_id'] && self::inUse($level, $id)) {
                // ย้ายรายการที่มีห้อง/นักเรียนอ้างถึงแล้ว จะทำให้สายความสัมพันธ์ของข้อมูลเดิมผิด
                $errors['parent_id'][] = 'รายการนี้ถูกใช้ในห้องบริการหรือทะเบียนนักเรียนแล้ว ย้ายไปอยู่ใต้รายการอื่นไม่ได้ (เพิ่มรายการใหม่แทน)';
            }
            $row[$meta['parent']] = $parentId;
        }
        $dupSql = "SELECT 1 FROM {$meta['table']} WHERE name_th = ? AND id <> ?" . ($meta['parent'] !== null ? " AND {$meta['parent']} = ?" : '');
        if ($name !== '' && $db->fetchColumn($dupSql, array_merge([$name, $id], $meta['parent'] !== null ? [$parentId] : [])) !== null) {
            $errors['name_th'][] = "ชื่อ \"{$name}\" มีอยู่แล้ว" . ($meta['parent'] !== null ? 'ในรายการระดับบนเดียวกัน' : '');
        }

        if ($level === 'locations') {
            $deptId = !empty($data['department_id']) ? (int) $data['department_id'] : null;
            if ($deptId !== null && $deptId !== (int) ($current['department_id'] ?? 0)
                && !in_array($deptId, array_map('intval', array_column(self::departmentOptions($id ?: null), 'id')), true)) {
                $errors['department_id'][] = 'หน่วยสิทธิ์ไม่ถูกต้อง หรือผูกกับสถานที่อื่นแล้ว';
            }
            $row['department_id'] = $deptId;
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $sort = $data['sort_order'] ?? '';
        $row['sort_order'] = $sort !== '' && $sort !== null ? max(0, min(65535, (int) $sort)) : null;
        $row['is_active'] = ($data['is_active'] ?? '') === '1' ? 1 : 0;

        return $row;
    }

    private static function inUse(string $level, int $id): bool
    {
        $db = Database::instance();

        return match ($level) {
            'types' => $db->fetchColumn('SELECT (SELECT COUNT(*) FROM service_rooms WHERE service_type_id = ?) + (SELECT COUNT(*) FROM academic_student_enrollments WHERE service_type_id = ?)', [$id, $id]) > 0,
            'locations' => $db->fetchColumn('SELECT (SELECT COUNT(*) FROM service_rooms WHERE service_location_id = ?) + (SELECT COUNT(*) FROM academic_student_enrollments WHERE service_location_id = ?)', [$id, $id]) > 0,
            default => false,
        };
    }

    /** ค่าสำหรับ Audit (ใช้ item_code เพราะคีย์ code ถูกปิดบังใน Audit) */
    private static function snapshot(string $level, int $id): array
    {
        $row = self::find($level, $id) ?? [];

        return [
            'level' => $level,
            'item_code' => $row['code'] ?? null,
            'name_th' => $row['name_th'] ?? null,
            'parent_id' => isset($row['parent_id']) ? (int) $row['parent_id'] : null,
            'department_id' => isset($row['department_id']) ? (int) $row['department_id'] : null,
            'sort_order' => isset($row['sort_order']) ? (int) $row['sort_order'] : null,
            'is_active' => isset($row['is_active']) ? (int) $row['is_active'] : null,
        ];
    }
}
