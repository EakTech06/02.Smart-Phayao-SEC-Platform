-- ข้อมูลฝ่าย: รวม "ฝ่าย/งาน (สิทธิ์ผู้ใช้งาน)" เข้ากับสังกัดหลัก-รอง-ย่อย
-- ทุกรายการใน personnel_affiliations มีหน่วยสิทธิ์ใน departments 1 รายการ (personnel_affiliations.department_id, ไม่ซ้ำ, ห้ามลบ)
-- ตาราง departments ยังอยู่ (สิทธิ์ผู้ใช้งาน ปฏิทิน ไฟล์ งานวิจัย นักเรียน อ้างถึง) แต่ไม่มีหน้าจัดการแยกแล้ว:
-- ระบบสร้าง/แก้ชื่อ/ลำดับ/สถานะ ให้ตามรายการสังกัดอัตโนมัติ (AffiliationService::syncDepartments)
--   สังกัดหลัก → ฝ่าย (division)  · สังกัดรอง → กลุ่มหน่วย (service_unit: หัวหน้าเห็นสังกัดย่อยภายใต้)
--   สังกัดย่อย → หน่วย (unit) ภายใต้หน่วยของสังกัดรอง
-- รันซ้ำได้
SET NAMES utf8mb4;

-- ที่หน่วยบริการ = งานหน่วยบริการเดิม
UPDATE personnel_affiliations SET department_id = (SELECT id FROM departments WHERE code = 'SERVICE_UNIT')
WHERE level = 'secondary' AND name_th = 'ที่หน่วยบริการ' AND department_id IS NULL;

-- รายการที่ยังไม่มีหน่วยสิทธิ์: สร้างใหม่ (รหัส AFF_<id>)
INSERT IGNORE INTO departments (code, name_th, type, sort_order, is_active)
SELECT CONCAT('AFF_', a.id), a.name_th,
       CASE a.level WHEN 'main' THEN 'division' WHEN 'secondary' THEN 'service_unit' ELSE 'unit' END,
       0, a.is_active
FROM personnel_affiliations a WHERE a.department_id IS NULL;

UPDATE personnel_affiliations a JOIN departments d ON d.code = CONCAT('AFF_', a.id)
SET a.department_id = d.id WHERE a.department_id IS NULL;

-- สังกัดรองเป็นกลุ่มหน่วย: สังกัดย่อยอยู่ภายใต้หน่วยของสังกัดรอง
UPDATE departments d JOIN personnel_affiliations a ON a.department_id = d.id AND a.level = 'secondary'
SET d.type = 'service_unit';
UPDATE departments d
JOIN personnel_affiliations s ON s.department_id = d.id AND s.level = 'sub'
JOIN personnel_affiliations p ON p.id = s.parent_id
SET d.parent_id = p.department_id, d.type = 'unit';

-- ชื่อ/สถานะตามรายการสังกัด · ลำดับ: สังกัดหลักก่อน แล้วสังกัดรองตามด้วยสังกัดย่อยภายใต้
UPDATE departments d JOIN personnel_affiliations a ON a.department_id = d.id
LEFT JOIN personnel_affiliations p ON p.id = a.parent_id
SET d.name_th = a.name_th, d.is_active = a.is_active,
    d.sort_order = CASE a.level
        WHEN 'main' THEN a.sort_order
        WHEN 'secondary' THEN 100 + a.sort_order * 100
        ELSE 100 + p.sort_order * 100 + a.sort_order END;

-- FK เดิม (ON DELETE SET NULL) เปลี่ยนเป็นห้ามลบหน่วยสิทธิ์ที่รายการสังกัดใช้อยู่
SET @has_fk := (SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'fk_paff_department' AND DELETE_RULE = 'SET NULL');
SET @sql := IF(@has_fk = 1, 'ALTER TABLE personnel_affiliations DROP FOREIGN KEY fk_paff_department', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

ALTER TABLE personnel_affiliations MODIFY department_id INT UNSIGNED NULL
  COMMENT 'หน่วยสิทธิ์ (departments.id) ที่ระบบสร้าง/ปรับตามรายการนี้อัตโนมัติ';

SET @has_fk := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'personnel_affiliations' AND CONSTRAINT_NAME = 'fk_paff_department');
SET @sql := IF(@has_fk = 0,
  'ALTER TABLE personnel_affiliations ADD CONSTRAINT fk_paff_department FOREIGN KEY (department_id) REFERENCES departments (id)', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_uq := (SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'personnel_affiliations' AND INDEX_NAME = 'uq_paff_department');
SET @sql := IF(@has_uq = 0, 'ALTER TABLE personnel_affiliations ADD UNIQUE KEY uq_paff_department (department_id)', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- บุคลากรที่ระบุสังกัดแล้ว: หน่วยสิทธิ์ตามสังกัด (ฝ่าย = สังกัดหลัก, หน่วย = สังกัดย่อย หรือสังกัดรองถ้าไม่มีสังกัดย่อย)
UPDATE employees e JOIN personnel_affiliations m ON m.id = e.affiliation_main_id
SET e.department_id = m.department_id;
UPDATE employees e
JOIN personnel_affiliations s ON s.id = COALESCE(e.affiliation_sub_id, e.affiliation_secondary_id)
SET e.service_unit_id = s.department_id;

-- บัญชีผู้ใช้ที่ผูกกับบุคลากร: หน่วยตามสังกัดเป็นฝ่ายรองของบัญชี (เหมือนตอนบันทึกข้อมูลบุคลากร)
INSERT IGNORE INTO user_departments (user_id, department_id, is_primary)
SELECT u.id, e.service_unit_id, 0 FROM employees e JOIN users u ON u.employee_id = e.id AND u.deleted_at IS NULL
WHERE e.service_unit_id IS NOT NULL AND e.deleted_at IS NULL;
