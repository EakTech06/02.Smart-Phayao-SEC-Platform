-- ข้อมูลห้องบริการ 3 ระดับ (มาตรฐานกลางของห้องเรียน/สถานที่ให้บริการ)
--   ระดับ 1 service_modes      ประเภทการรับบริการ (ที่ศูนย์ / นอกศูนย์)
--   ระดับ 2 service_types      ลักษณะการรับบริการ (ประจำ, ไป-กลับ, ที่หน่วยบริการ, ...)
--   ระดับ 3 service_locations  ห้องเรียน/หน่วยบริการ/สถานที่ให้บริการ
--     department_id = หน่วยสิทธิ์เดียวกับสังกัดย่อยของบุคลากร (departments ที่ personnel_affiliations ผูกไว้)
--     จึงใช้รายการหน่วยบริการชุดเดียวกันทั้งบุคลากรและนักเรียน ไม่สร้างหน่วยซ้ำ
-- ห้องบริการรายปี (service_rooms: รหัส R### + ครูประจำชั้น) อ้างถึงระดับ 2/3 ด้วย id
-- การรับบริการรายปีของนักเรียน (academic_student_enrollments) เก็บ service_type_id / service_location_id แทน enum service_type
--   และบันทึกการเปลี่ยนห้อง/หน่วยระหว่างปีใน academic_student_enrollment_changes
-- นำเข้าผ่าน phpMyAdmin ได้ (รันซ้ำได้)
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS service_modes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(30) NOT NULL,
  name_th VARCHAR(150) NOT NULL,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by INT UNSIGNED NULL,
  updated_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_service_modes_code (code),
  UNIQUE KEY uq_service_modes_name (name_th)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='ระดับ 1 ประเภทการรับบริการ';

CREATE TABLE IF NOT EXISTS service_types (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  service_mode_id INT UNSIGNED NOT NULL,
  code VARCHAR(30) NOT NULL,
  name_th VARCHAR(150) NOT NULL,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by INT UNSIGNED NULL,
  updated_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_service_types_code (code),
  UNIQUE KEY uq_service_types_name (service_mode_id, name_th),
  KEY idx_service_types_mode (service_mode_id, sort_order),
  CONSTRAINT fk_service_types_mode FOREIGN KEY (service_mode_id) REFERENCES service_modes (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='ระดับ 2 ลักษณะการรับบริการ';

CREATE TABLE IF NOT EXISTS service_locations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  service_type_id INT UNSIGNED NOT NULL,
  code VARCHAR(30) NOT NULL,
  name_th VARCHAR(191) NOT NULL,
  department_id INT UNSIGNED NULL COMMENT 'หน่วยสิทธิ์ (departments) เดียวกับสังกัดย่อยของบุคลากร ถ้ามี',
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by INT UNSIGNED NULL,
  updated_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_service_locations_code (code),
  UNIQUE KEY uq_service_locations_name (service_type_id, name_th),
  UNIQUE KEY uq_service_locations_department (department_id),
  KEY idx_service_locations_type (service_type_id, sort_order),
  CONSTRAINT fk_service_locations_type FOREIGN KEY (service_type_id) REFERENCES service_types (id) ON DELETE RESTRICT,
  CONSTRAINT fk_service_locations_department FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='ระดับ 3 ห้องเรียน/หน่วยบริการ/สถานที่ให้บริการ';

-- ---------------------------------------------------------------- ข้อมูลเริ่มต้น (ตามเอกสารระบบจัดการข้อมูลห้องเรียนและสถานที่ให้บริการ)
INSERT IGNORE INTO service_modes (code, name_th, sort_order) VALUES
('CENTER', 'รับบริการที่ศูนย์', 1),
('OUTREACH', 'รับบริการนอกศูนย์', 2);

INSERT IGNORE INTO service_types (service_mode_id, code, name_th, sort_order)
SELECT m.id, v.code, v.name_th, v.sort_order FROM (
  SELECT 'CENTER' AS mode, 'CENTER_BOARDING' AS code, 'ประจำ' AS name_th, 1 AS sort_order
  UNION ALL SELECT 'CENTER', 'CENTER_DAY', 'ไป-กลับ', 2
  UNION ALL SELECT 'OUTREACH', 'SERVICE_UNIT', 'ที่หน่วยบริการ', 1
  UNION ALL SELECT 'OUTREACH', 'HOME', 'ที่บ้าน', 2
  UNION ALL SELECT 'OUTREACH', 'HOSPITAL', 'ศูนย์การเรียนสำหรับโรงพยาบาล', 3
  UNION ALL SELECT 'OUTREACH', 'LEARNING_CENTER', 'ศูนย์การเรียนเฉพาะความพิการ', 4
) v JOIN service_modes m ON m.code = v.mode;

-- department_id: หน่วยเดียวกับสังกัดย่อยของบุคลากร (จับคู่ด้วยชื่อหน่วยระดับ unit ที่ยังไม่ถูกผูก)
INSERT IGNORE INTO service_locations (service_type_id, code, name_th, sort_order, department_id)
SELECT t.id, v.code, v.name_th, v.sort_order,
       (SELECT d.id FROM departments d WHERE d.type = 'unit' AND d.name_th = v.name_th ORDER BY d.id LIMIT 1)
FROM (
  SELECT 'CENTER_DAY' AS type, 'INTAKE' AS code, 'บริการแรกรับ' AS name_th, 1 AS sort_order
  UNION ALL SELECT 'CENTER_DAY', 'EI_1', 'บริการช่วยเหลือระยะแรกเริ่ม (EI) 1', 2
  UNION ALL SELECT 'CENTER_DAY', 'EI_2', 'บริการช่วยเหลือระยะแรกเริ่ม (EI) 2', 3
  UNION ALL SELECT 'CENTER_DAY', 'EI_3', 'บริการช่วยเหลือระยะแรกเริ่ม (EI) 3', 4
  UNION ALL SELECT 'CENTER_DAY', 'EI_4', 'บริการช่วยเหลือระยะแรกเริ่ม (EI) 4', 5
  UNION ALL SELECT 'CENTER_DAY', 'EI_5', 'บริการช่วยเหลือระยะแรกเริ่ม (EI) 5', 6
  UNION ALL SELECT 'CENTER_DAY', 'EI_6', 'บริการช่วยเหลือระยะแรกเริ่ม (EI) 6', 7
  UNION ALL SELECT 'CENTER_DAY', 'READINESS', 'เตรียมความพร้อม', 8
  UNION ALL SELECT 'SERVICE_UNIT', 'SU_DOKKHAMTAI', 'หน่วยบริการดอกคำใต้', 1
  UNION ALL SELECT 'SERVICE_UNIT', 'SU_PONG', 'หน่วยบริการปง', 2
  UNION ALL SELECT 'SERVICE_UNIT', 'SU_PHUSANG', 'หน่วยบริการภูซาง', 3
  UNION ALL SELECT 'SERVICE_UNIT', 'SU_MAECHAI', 'หน่วยบริการแม่ใจ', 4
  UNION ALL SELECT 'SERVICE_UNIT', 'SU_PHUKAMYAO', 'หน่วยบริการภูกามยาว', 5
  UNION ALL SELECT 'SERVICE_UNIT', 'SU_CHUN', 'หน่วยบริการจุน', 6
  UNION ALL SELECT 'SERVICE_UNIT', 'SU_CHIANGKHAM', 'หน่วยบริการเชียงคำ', 7
  UNION ALL SELECT 'SERVICE_UNIT', 'SU_CHIANGMUAN', 'หน่วยบริการเชียงม่วน', 8
  UNION ALL SELECT 'HOME', 'HOME_1', 'เครือข่ายให้บริการที่บ้าน 1', 1
  UNION ALL SELECT 'HOME', 'HOME_2', 'เครือข่ายให้บริการที่บ้าน 2', 2
  UNION ALL SELECT 'HOSPITAL', 'HOSP_PHAYAO', 'โรงพยาบาลพะเยา', 1
) v JOIN service_types t ON t.code = v.type;

-- ---------------------------------------------------------------- ห้องบริการรายปี → ระดับ 2/3
ALTER TABLE service_rooms
  ADD COLUMN IF NOT EXISTS service_type_id INT UNSIGNED NULL COMMENT 'ลักษณะการรับบริการ (ระดับ 2)' AFTER name_th,
  ADD COLUMN IF NOT EXISTS service_location_id INT UNSIGNED NULL COMMENT 'ห้องเรียน/หน่วยบริการ/สถานที่ (ระดับ 3) ว่างได้เมื่อลักษณะนั้นไม่มีรายการย่อย' AFTER service_type_id,
  ADD KEY IF NOT EXISTS idx_service_rooms_structure (academic_year_id, service_type_id, service_location_id);

SET @fk := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE()
  AND TABLE_NAME = 'service_rooms' AND CONSTRAINT_NAME = 'fk_service_rooms_type');
SET @sql := IF(@fk = 0, 'ALTER TABLE service_rooms
  ADD CONSTRAINT fk_service_rooms_type FOREIGN KEY (service_type_id) REFERENCES service_types (id) ON DELETE RESTRICT,
  ADD CONSTRAINT fk_service_rooms_location FOREIGN KEY (service_location_id) REFERENCES service_locations (id) ON DELETE RESTRICT', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- จับคู่ห้องเดิมด้วยชื่อห้อง (เฉพาะห้องที่ยังไม่ได้ระบุ) ห้องที่จับคู่ไม่ได้ปล่อยว่างให้ผู้ดูแลเลือกเอง
UPDATE service_rooms sr JOIN service_locations sl ON sl.code = 'INTAKE'
SET sr.service_location_id = sl.id
WHERE sr.service_location_id IS NULL AND sr.name_th IN ('ห้องแรกรับ', 'บริการแรกรับ', 'ห้องบริการแรกรับ');

-- ห้องเตรียมส่งต่อ = เตรียมความพร้อม (ยืนยันโดยผู้ใช้ 2026-12-15)
UPDATE service_rooms sr JOIN service_locations sl ON sl.code = 'READINESS'
SET sr.service_location_id = sl.id
WHERE sr.service_location_id IS NULL AND sr.name_th IN ('ห้องเตรียมส่งต่อ', 'เตรียมความพร้อม', 'ห้องเตรียมความพร้อม');

UPDATE service_rooms sr JOIN service_locations sl ON sl.code = CONCAT('EI_', RIGHT(sr.name_th, 1))
SET sr.service_location_id = sl.id
WHERE sr.service_location_id IS NULL AND sr.name_th REGEXP '\\(EI\\)[ -]?[1-6]$';

UPDATE service_rooms sr
JOIN service_locations sl ON sr.name_th LIKE CONCAT('%', sl.name_th)
JOIN service_types st ON st.id = sl.service_type_id AND st.code IN ('SERVICE_UNIT', 'HOME')
SET sr.service_location_id = sl.id
WHERE sr.service_location_id IS NULL;

UPDATE service_rooms sr
JOIN service_locations sl ON sr.name_th LIKE CONCAT('%', sl.name_th, '%')
JOIN service_types st ON st.id = sl.service_type_id AND st.code = 'HOSPITAL'
SET sr.service_location_id = sl.id
WHERE sr.service_location_id IS NULL;

UPDATE service_rooms sr JOIN service_locations sl ON sl.id = sr.service_location_id
SET sr.service_type_id = sl.service_type_id
WHERE sr.service_type_id IS NULL;

-- ---------------------------------------------------------------- การรับบริการรายปีของนักเรียน → id ของระดับ 2/3
ALTER TABLE academic_student_enrollments
  ADD COLUMN IF NOT EXISTS service_type_id INT UNSIGNED NULL COMMENT 'ลักษณะการรับบริการของปีนั้น (ระดับ 2)' AFTER academic_year_id,
  ADD COLUMN IF NOT EXISTS service_location_id INT UNSIGNED NULL COMMENT 'ห้องเรียน/หน่วยบริการ/สถานที่ของปีนั้น (ระดับ 3)' AFTER service_type_id,
  ADD KEY IF NOT EXISTS idx_academic_enrollments_structure (academic_year_id, service_type_id, service_location_id);

SET @fk := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE()
  AND TABLE_NAME = 'academic_student_enrollments' AND CONSTRAINT_NAME = 'fk_academic_enrollments_type');
SET @sql := IF(@fk = 0, 'ALTER TABLE academic_student_enrollments
  ADD CONSTRAINT fk_academic_enrollments_type FOREIGN KEY (service_type_id) REFERENCES service_types (id) ON DELETE RESTRICT,
  ADD CONSTRAINT fk_academic_enrollments_location FOREIGN KEY (service_location_id) REFERENCES service_locations (id) ON DELETE RESTRICT', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ย้ายค่าจาก enum เดิม (ทำเฉพาะเมื่อยังมีคอลัมน์ service_type)
SET @has_old := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'academic_student_enrollments' AND COLUMN_NAME = 'service_type');
SET @sql := IF(@has_old > 0,
  'UPDATE academic_student_enrollments en JOIN service_types st ON st.code = UPPER(en.service_type)
   SET en.service_type_id = st.id WHERE en.service_type_id IS NULL', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ระดับ 3: จากห้องบริการของปีนั้น (ถ้าห้องอยู่ในลักษณะเดียวกัน) แล้วจากหน่วยบริการเดิม (department_id)
UPDATE academic_student_enrollments en
JOIN service_rooms sr ON sr.id = en.service_room_id
SET en.service_location_id = sr.service_location_id
WHERE en.service_location_id IS NULL AND sr.service_location_id IS NOT NULL AND sr.service_type_id = en.service_type_id;

UPDATE academic_student_enrollments en
JOIN service_locations sl ON sl.department_id = en.department_id AND sl.service_type_id = en.service_type_id
SET en.service_location_id = sl.id
WHERE en.service_location_id IS NULL;

-- หน่วยสิทธิ์ของการรับบริการ = หน่วยของสถานที่ให้บริการ (ผู้มีสิทธิ์รายหน่วยเห็นนักเรียนของหน่วยตนตามปีการศึกษา)
UPDATE academic_student_enrollments en
JOIN service_locations sl ON sl.id = en.service_location_id
SET en.department_id = sl.department_id
WHERE sl.department_id IS NOT NULL AND en.department_id <=> NULL;

SET @missing := (SELECT COUNT(*) FROM academic_student_enrollments WHERE service_type_id IS NULL);
SET @sql := IF(@missing = 0,
  'ALTER TABLE academic_student_enrollments MODIFY service_type_id INT UNSIGNED NOT NULL COMMENT ''ลักษณะการรับบริการของปีนั้น (ระดับ 2)''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@has_old > 0 AND @missing = 0, 'ALTER TABLE academic_student_enrollments DROP COLUMN service_type', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ประวัติการเปลี่ยนห้อง/หน่วย/ครูระหว่างปีการศึกษา (การรับบริการรายปี 1 รายการ มีได้หลายการเปลี่ยนแปลง)
CREATE TABLE IF NOT EXISTS academic_student_enrollment_changes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  enrollment_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  academic_year_id INT UNSIGNED NOT NULL,
  effective_date DATE NOT NULL COMMENT 'วันที่มีผล',
  from_service_type_id INT UNSIGNED NULL,
  from_service_location_id INT UNSIGNED NULL,
  from_service_room_id INT UNSIGNED NULL,
  from_responsible_employee_id INT UNSIGNED NULL,
  to_service_type_id INT UNSIGNED NULL,
  to_service_location_id INT UNSIGNED NULL,
  to_service_room_id INT UNSIGNED NULL,
  to_responsible_employee_id INT UNSIGNED NULL,
  note VARCHAR(255) NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_enrollment_changes_enrollment (enrollment_id, effective_date),
  KEY idx_enrollment_changes_student (student_id, academic_year_id),
  CONSTRAINT fk_enrollment_changes_enrollment FOREIGN KEY (enrollment_id) REFERENCES academic_student_enrollments (id) ON DELETE CASCADE,
  CONSTRAINT fk_enrollment_changes_from_type FOREIGN KEY (from_service_type_id) REFERENCES service_types (id) ON DELETE RESTRICT,
  CONSTRAINT fk_enrollment_changes_from_location FOREIGN KEY (from_service_location_id) REFERENCES service_locations (id) ON DELETE RESTRICT,
  CONSTRAINT fk_enrollment_changes_from_room FOREIGN KEY (from_service_room_id) REFERENCES service_rooms (id) ON DELETE SET NULL,
  CONSTRAINT fk_enrollment_changes_from_teacher FOREIGN KEY (from_responsible_employee_id) REFERENCES employees (id) ON DELETE SET NULL,
  CONSTRAINT fk_enrollment_changes_to_type FOREIGN KEY (to_service_type_id) REFERENCES service_types (id) ON DELETE RESTRICT,
  CONSTRAINT fk_enrollment_changes_to_location FOREIGN KEY (to_service_location_id) REFERENCES service_locations (id) ON DELETE RESTRICT,
  CONSTRAINT fk_enrollment_changes_to_room FOREIGN KEY (to_service_room_id) REFERENCES service_rooms (id) ON DELETE SET NULL,
  CONSTRAINT fk_enrollment_changes_to_teacher FOREIGN KEY (to_responsible_employee_id) REFERENCES employees (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

UPDATE permissions SET description = 'ดูข้อมูลห้องบริการ (ห้องรายปี และข้อมูลหลัก 3 ระดับ)' WHERE code = 'core.service_rooms.read_all';
UPDATE permissions SET description = 'จัดการข้อมูลห้องบริการ และข้อมูลหลัก 3 ระดับ (ประเภท/ลักษณะ/สถานที่ให้บริการ)' WHERE code = 'core.service_rooms.manage_all';
