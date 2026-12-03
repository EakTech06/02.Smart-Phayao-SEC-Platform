-- ข้อมูลฝ่าย: สังกัดบุคลากร 3 ระดับ (สังกัดหลัก → สังกัดรอง → สังกัดย่อย)
-- ข้อมูลหลักอยู่ที่ตาราง personnel_affiliations (จัดการที่เมนู ข้อมูลพื้นฐาน > ข้อมูลฝ่าย) บุคลากรเก็บเป็น id เท่านั้น
--   level = main      สังกัดหลัก (parent_id = NULL)
--   level = secondary สังกัดรอง  (parent_id = NULL)
--   level = sub       สังกัดย่อย (parent_id = สังกัดรอง 1 รายการ)
-- department_id: ผูกกับฝ่าย/งานเดิม (departments) เพื่อคงขอบเขตสิทธิ์ของบัญชีผู้ใช้
--   บันทึกบุคลากรแล้ว employees.department_id = สังกัดหลักที่ผูกไว้ (ไม่ผูก = คงค่าเดิม)
--   employees.service_unit_id = สังกัดย่อยที่ผูกไว้ (เช่น หน่วยบริการรายอำเภอ) ไม่ผูก = ว่าง
-- คอลัมน์ employees.department_id / service_unit_id ยังใช้ต่อ (สิทธิ์ ผู้ใช้งาน งานวิจัย รายงาน) จึงไม่ลบ
-- รันซ้ำได้
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS personnel_affiliations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  level ENUM('main','secondary','sub') NOT NULL COMMENT 'main = สังกัดหลัก, secondary = สังกัดรอง, sub = สังกัดย่อย',
  parent_id INT UNSIGNED NULL COMMENT 'สังกัดย่อย: สังกัดรองที่อยู่ภายใต้',
  name_th VARCHAR(191) NOT NULL,
  department_id INT UNSIGNED NULL COMMENT 'ผูกฝ่าย/งานเดิม (ขอบเขตสิทธิ์): main → employees.department_id, sub → employees.service_unit_id',
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_paff_level (level, parent_id, sort_order),
  KEY idx_paff_department (department_id),
  CONSTRAINT fk_paff_parent FOREIGN KEY (parent_id) REFERENCES personnel_affiliations (id),
  CONSTRAINT fk_paff_department FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE employees
  ADD COLUMN IF NOT EXISTS affiliation_main_id INT UNSIGNED NULL COMMENT 'สังกัดหลัก (personnel_affiliations.id)' AFTER service_unit_id,
  ADD COLUMN IF NOT EXISTS affiliation_secondary_id INT UNSIGNED NULL COMMENT 'สังกัดรอง (personnel_affiliations.id)' AFTER affiliation_main_id,
  ADD COLUMN IF NOT EXISTS affiliation_sub_id INT UNSIGNED NULL COMMENT 'สังกัดย่อย (personnel_affiliations.id)' AFTER affiliation_secondary_id;

SET @has_fk := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND CONSTRAINT_NAME = 'fk_employees_aff_main');
SET @sql := IF(@has_fk = 0,
  'ALTER TABLE employees
     ADD KEY idx_employees_aff_main (affiliation_main_id),
     ADD KEY idx_employees_aff_secondary (affiliation_secondary_id),
     ADD KEY idx_employees_aff_sub (affiliation_sub_id),
     ADD CONSTRAINT fk_employees_aff_main FOREIGN KEY (affiliation_main_id) REFERENCES personnel_affiliations (id),
     ADD CONSTRAINT fk_employees_aff_secondary FOREIGN KEY (affiliation_secondary_id) REFERENCES personnel_affiliations (id),
     ADD CONSTRAINT fk_employees_aff_sub FOREIGN KEY (affiliation_sub_id) REFERENCES personnel_affiliations (id)',
  'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------- ข้อมูลตั้งต้น (เพิ่มเฉพาะเมื่อยังไม่มีข้อมูล)
SET @empty := (SELECT COUNT(*) = 0 FROM personnel_affiliations);

-- สังกัดหลัก: ผูกฝ่ายเดิม · กลุ่มอำนวยการ = สำนักงานผู้อำนวยการ (DIRECTOR) ยืนยันแล้ว
INSERT INTO personnel_affiliations (level, name_th, department_id, sort_order)
SELECT 'main', v.name_th, (SELECT id FROM departments WHERE code = v.code), v.sort_order
FROM (
  SELECT 'กลุ่มอำนวยการ' AS name_th, 'DIRECTOR' AS code, 1 AS sort_order UNION ALL
  SELECT 'ฝ่ายบริหารวิชาการ', 'ACADEMIC', 2 UNION ALL
  SELECT 'ฝ่ายบริหารงบประมาณ', 'BUDGET', 3 UNION ALL
  SELECT 'ฝ่ายบริหารทั่วไป', 'GENERAL', 4 UNION ALL
  SELECT 'ฝ่ายบริหารงานบุคคล', 'PERSONNEL', 5
) v WHERE @empty = 1;

INSERT INTO personnel_affiliations (level, name_th, sort_order)
SELECT 'secondary', v.name_th, v.sort_order
FROM (
  SELECT 'ที่ศูนย์ฯ' AS name_th, 1 AS sort_order UNION ALL
  SELECT 'ที่หน่วยบริการ', 2 UNION ALL
  SELECT 'ที่บ้าน', 3 UNION ALL
  SELECT 'ศูนย์การเรียนสำหรับเด็กในโรงพยาบาล', 4 UNION ALL
  SELECT 'ห้องเรียนคู่ขนานสำหรับบุคคลออทิสติก', 5
) v WHERE @empty = 1;

-- สังกัดย่อย: หน่วยบริการรายอำเภอผูกกับหน่วยบริการเดิม (departments) ตามรหัส
INSERT INTO personnel_affiliations (level, parent_id, name_th, department_id, sort_order)
SELECT 'sub', p.id, v.name_th, (SELECT id FROM departments WHERE code = v.code), v.sort_order
FROM (
  SELECT 'ที่ศูนย์ฯ' AS parent, 'ประจำห้อง' AS name_th, NULL AS code, 1 AS sort_order UNION ALL
  SELECT 'ที่ศูนย์ฯ', 'ประจำห้องเสริมหลักสูตร', NULL, 2 UNION ALL
  SELECT 'ที่ศูนย์ฯ', 'ฝ่ายสนับสนุน', NULL, 3 UNION ALL
  SELECT 'ที่หน่วยบริการ', 'หน่วยบริการดอกคำใต้', 'SU_DOKKHAMTAI', 1 UNION ALL
  SELECT 'ที่หน่วยบริการ', 'หน่วยบริการปง', 'SU_PONG', 2 UNION ALL
  SELECT 'ที่หน่วยบริการ', 'หน่วยบริการภูซาง', 'SU_PHUSANG', 3 UNION ALL
  SELECT 'ที่หน่วยบริการ', 'หน่วยบริการแม่ใจ', 'SU_MAECHAI', 4 UNION ALL
  SELECT 'ที่หน่วยบริการ', 'หน่วยบริการภูกามยาว', 'SU_PHUKAMYAO', 5 UNION ALL
  SELECT 'ที่หน่วยบริการ', 'หน่วยบริการจุน', 'SU_CHUN', 6 UNION ALL
  SELECT 'ที่หน่วยบริการ', 'หน่วยบริการเชียงคำ', 'SU_CHIANGKHAM', 7 UNION ALL
  SELECT 'ที่หน่วยบริการ', 'หน่วยบริการเชียงม่วน', 'SU_CHIANGMUAN', 8 UNION ALL
  SELECT 'ที่บ้าน', 'เครือข่ายให้บริการที่บ้าน 1', NULL, 1 UNION ALL
  SELECT 'ที่บ้าน', 'เครือข่ายให้บริการที่บ้าน 2', NULL, 2 UNION ALL
  SELECT 'ศูนย์การเรียนสำหรับเด็กในโรงพยาบาล', 'โรงพยาบาลพะเยา', NULL, 1 UNION ALL
  SELECT 'ห้องเรียนคู่ขนานสำหรับบุคคลออทิสติก', 'โรงเรียนอนุบาลพะเยา', NULL, 1 UNION ALL
  SELECT 'ห้องเรียนคู่ขนานสำหรับบุคคลออทิสติก', 'โรงเรียนบ้านพระนั่งดิน', NULL, 2
) v
JOIN personnel_affiliations p ON p.level = 'secondary' AND p.name_th = v.parent
WHERE @empty = 1;

-- ฐานข้อมูลที่รันรุ่นก่อนหน้า (กลุ่มอำนวยการยังไม่ผูก): ผูกกับสำนักงานผู้อำนวยการ
UPDATE personnel_affiliations SET department_id = (SELECT id FROM departments WHERE code = 'DIRECTOR')
WHERE level = 'main' AND name_th = 'กลุ่มอำนวยการ' AND department_id IS NULL;

-- ---------------------------------------------------------------- ย้ายข้อมูลเดิมของบุคลากร (เฉพาะที่ยังว่าง และเทียบได้แน่นอน)
-- สังกัดหลัก: ฝ่ายเดิม (department_id) ที่ผูกกับสังกัดหลักไว้ · งานหน่วยบริการ ไม่ย้าย (เว้นว่าง)
UPDATE employees e
JOIN personnel_affiliations a ON a.level = 'main' AND a.department_id = e.department_id
SET e.affiliation_main_id = a.id
WHERE e.affiliation_main_id IS NULL;

-- สังกัดรอง/ย่อย: หน่วยบริการเดิม (service_unit_id) → ที่หน่วยบริการ / หน่วยบริการรายอำเภอ
UPDATE employees e
JOIN personnel_affiliations s ON s.level = 'sub' AND s.department_id = e.service_unit_id
SET e.affiliation_secondary_id = s.parent_id, e.affiliation_sub_id = s.id
WHERE e.affiliation_secondary_id IS NULL AND e.affiliation_sub_id IS NULL;
