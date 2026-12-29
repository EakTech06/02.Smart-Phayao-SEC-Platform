-- ฝ่ายบริหารงบประมาณ: รายงานผลการเข้ารับบริการ (ปว.) — Phase 6.2 Database Schema
-- หน่วยของรายงาน = รอบรายงาน (เดือน) × ครูประจำตัวนักเรียน × ห้องบริการ · 1 งานที่มอบหมาย = รายงานหลัก 1 ฉบับ
-- ไฟล์ PDF เก็บบน Google Shared Drive ผ่าน Core FileService (ตาราง files) · ตั้งค่าใช้ตาราง settings ของ Core (กลุ่ม budget)
-- มอบหมายผู้ตรวจแทนใช้ user_permissions ของ Core (มี expires_at / reason) · ไม่สร้าง users/employees/ไฟล์/แจ้งเตือนซ้ำ
-- รันซ้ำได้ · ยกเลิกด้วย rollback/2026_12_21_budget_service_reports_down.sql
SET NAMES utf8mb4;

-- ---------------------------------------------------------------- 1. รอบรายงานรายเดือน
-- 1 เดือน = 1 รอบ (UNIQUE report_month) · กำหนดส่ง = วันที่ 5 ของเดือนถัดไป (คำนวณในระบบ ผู้ดูแลแก้ได้)
-- รอบที่ลบแบบ soft delete แล้วสร้างเดือนเดิมซ้ำไม่ได้ ให้กู้คืนรอบเดิมแทน (ข้อมูลเดิมไม่สูญหาย)
CREATE TABLE IF NOT EXISTS budget_service_report_periods (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  report_month DATE NOT NULL COMMENT 'วันที่ 1 ของเดือนที่รายงาน (ค.ศ.) แสดงผลเป็น พ.ศ.',
  academic_year_id INT UNSIGNED NULL COMMENT 'ปีการศึกษาที่เดือนนี้อยู่ในช่วง start_date–end_date',
  fiscal_year_id INT UNSIGNED NULL COMMENT 'ปีงบประมาณ (ต.ค.–ก.ย.)',
  opens_on DATE NOT NULL COMMENT 'วันที่เริ่มส่งรายงานได้',
  due_date DATE NOT NULL COMMENT 'กำหนดส่ง (ค่าเริ่มต้นวันที่ 5 ของเดือนถัดไป)',
  status ENUM('open','closed') NOT NULL DEFAULT 'open' COMMENT 'closed = ปิดรับรายงาน (ผู้ดูแลเปิดใหม่ได้)',
  assignments_generated_at DATETIME NULL COMMENT 'สร้างรายชื่อผู้รับผิดชอบจากทะเบียนนักเรียนครั้งล่าสุด',
  note VARCHAR(255) NULL,
  created_by INT UNSIGNED NULL,
  updated_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  UNIQUE KEY uq_bsr_periods_month (report_month),
  KEY idx_bsr_periods_academic (academic_year_id),
  KEY idx_bsr_periods_fiscal (fiscal_year_id),
  KEY idx_bsr_periods_due (status, due_date, deleted_at),
  CONSTRAINT chk_bsr_periods_month CHECK (DAYOFMONTH(report_month) = 1),
  CONSTRAINT chk_bsr_periods_due CHECK (due_date > report_month AND opens_on <= due_date),
  CONSTRAINT fk_bsr_periods_academic FOREIGN KEY (academic_year_id) REFERENCES academic_years (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bsr_periods_fiscal FOREIGN KEY (fiscal_year_id) REFERENCES fiscal_years (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bsr_periods_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_bsr_periods_updater FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='ปว.: รอบรายงานรายเดือน';

-- ---------------------------------------------------------------- 2. ผู้รับผิดชอบรายงาน ณ รอบนั้น
-- สร้างจาก academic_student_enrollments.responsible_employee_id + service_room_id (ย้อนหลังใช้ enrollment_changes)
-- เก็บสำเนาชื่อ/ตำแหน่ง/ห้อง ณ เวลาที่สร้าง: เปลี่ยนครูหรือแก้ทะเบียนภายหลังไม่กระทบประวัติรอบเก่า
CREATE TABLE IF NOT EXISTS budget_service_report_assignments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  period_id INT UNSIGNED NOT NULL,
  employee_id INT UNSIGNED NOT NULL COMMENT 'ครูประจำตัวนักเรียน',
  user_id INT UNSIGNED NULL COMMENT 'บัญชีผู้ใช้ของครู ณ เวลาที่สร้าง (NULL = ยังไม่มีบัญชี ส่งรายงานไม่ได้)',
  service_room_id INT UNSIGNED NOT NULL,
  service_type_id INT UNSIGNED NULL COMMENT 'ลักษณะการรับบริการ (ระดับ 2) ณ รอบนั้น',
  service_location_id INT UNSIGNED NULL COMMENT 'ห้องเรียน/หน่วยบริการ/สถานที่ (ระดับ 3) ณ รอบนั้น',
  department_id INT UNSIGNED NULL COMMENT 'หน่วยสิทธิ์ (departments) ใช้กำหนดขอบเขต department/service_unit',
  teacher_name VARCHAR(255) NOT NULL COMMENT 'สำเนาชื่อ-สกุลครู ณ รอบนั้น',
  teacher_position VARCHAR(150) NULL COMMENT 'สำเนาตำแหน่ง ณ รอบนั้น',
  room_code VARCHAR(10) NOT NULL COMMENT 'สำเนารหัสห้อง ณ รอบนั้น',
  room_name VARCHAR(255) NOT NULL COMMENT 'สำเนาชื่อห้อง ณ รอบนั้น',
  student_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  source ENUM('auto','manual') NOT NULL DEFAULT 'auto' COMMENT 'auto = สร้างจากทะเบียนนักเรียน, manual = ผู้ดูแลกำหนด',
  assigned_by INT UNSIGNED NULL,
  reason VARCHAR(255) NULL COMMENT 'เหตุผลเมื่อผู้ดูแลเพิ่ม/เปลี่ยน/ยกเลิก',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL COMMENT 'ยกเลิกการมอบหมาย (ไม่ลบจริง)',
  UNIQUE KEY uq_bsr_assignments_unit (period_id, employee_id, service_room_id),
  KEY idx_bsr_assignments_user (user_id, period_id),
  KEY idx_bsr_assignments_employee (employee_id, period_id),
  KEY idx_bsr_assignments_scope (period_id, department_id, deleted_at),
  KEY idx_bsr_assignments_room (service_room_id),
  CONSTRAINT fk_bsr_assignments_period FOREIGN KEY (period_id) REFERENCES budget_service_report_periods (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bsr_assignments_employee FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bsr_assignments_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_bsr_assignments_room FOREIGN KEY (service_room_id) REFERENCES service_rooms (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bsr_assignments_type FOREIGN KEY (service_type_id) REFERENCES service_types (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bsr_assignments_location FOREIGN KEY (service_location_id) REFERENCES service_locations (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bsr_assignments_department FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE SET NULL,
  CONSTRAINT fk_bsr_assignments_assigner FOREIGN KEY (assigned_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='ปว.: ผู้รับผิดชอบรายงานต่อรอบ (ครู × ห้องบริการ)';

-- ---------------------------------------------------------------- 2b. นักเรียนในความรับผิดชอบ ณ รอบนั้น (เก็บเฉพาะรหัสอ้างอิง ตามหลัก PDPA)
-- UNIQUE (period_id, student_id): นักเรียน 1 คนอยู่ในงานที่มอบหมายได้ 1 งานต่อรอบ (ไม่นับซ้ำ)
CREATE TABLE IF NOT EXISTS budget_service_report_assignment_students (
  assignment_id INT UNSIGNED NOT NULL,
  period_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  enrollment_id INT UNSIGNED NULL COMMENT 'การรับบริการรายปีที่ใช้อ้างอิง',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (assignment_id, student_id),
  UNIQUE KEY uq_bsr_assignment_students_period (period_id, student_id),
  KEY idx_bsr_assignment_students_student (student_id),
  CONSTRAINT fk_bsr_assignment_students_assignment FOREIGN KEY (assignment_id) REFERENCES budget_service_report_assignments (id) ON DELETE CASCADE,
  CONSTRAINT fk_bsr_assignment_students_period FOREIGN KEY (period_id) REFERENCES budget_service_report_periods (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bsr_assignment_students_student FOREIGN KEY (student_id) REFERENCES academic_students (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bsr_assignment_students_enrollment FOREIGN KEY (enrollment_id) REFERENCES academic_student_enrollments (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='ปว.: นักเรียนของงานที่มอบหมาย ณ รอบนั้น';

-- ---------------------------------------------------------------- 3. รายงานหลัก (1 งานที่มอบหมาย = 1 ฉบับ)
-- not_submitted = มีงานที่มอบหมายแต่ยังไม่มีแถวนี้ · overdue = คำนวณจาก due_date (ไม่เก็บเป็นสถานะ)
-- current_step: 0 = ยังไม่ส่ง/ส่งกลับแก้ไข, 1-3 = ลำดับที่รอตรวจ, 4 = อนุมัติแล้ว
-- cycle_no เพิ่มทุกครั้งที่ส่ง (ส่งแก้ไขแล้วเริ่มตรวจลำดับ 1 ใหม่) · is_late คิดจากการส่งครั้งแรกเท่านั้น
CREATE TABLE IF NOT EXISTS budget_service_reports (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  assignment_id INT UNSIGNED NOT NULL,
  period_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL COMMENT 'ผู้ส่งรายงาน (เจ้าของ)',
  employee_id INT UNSIGNED NOT NULL,
  service_room_id INT UNSIGNED NOT NULL,
  department_id INT UNSIGNED NULL COMMENT 'หน่วยสิทธิ์ (สำเนาจากงานที่มอบหมาย)',
  status ENUM('draft','submitted','under_review','revision_required','reviewed','pending_final_approval','approved')
    NOT NULL DEFAULT 'draft',
  current_step TINYINT UNSIGNED NOT NULL DEFAULT 0,
  cycle_no SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  current_version SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  current_file_id INT UNSIGNED NULL COMMENT 'เวอร์ชันล่าสุด (budget_service_report_files.id)',
  first_submitted_at DATETIME NULL,
  last_submitted_at DATETIME NULL,
  is_late TINYINT(1) NOT NULL DEFAULT 0,
  late_days SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  revision_count SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'จำนวนครั้งที่ถูกส่งกลับแก้ไข',
  status_changed_at DATETIME NULL,
  approved_at DATETIME NULL,
  approved_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  UNIQUE KEY uq_bsr_reports_assignment (assignment_id),
  KEY idx_bsr_reports_period_status (period_id, status, deleted_at),
  KEY idx_bsr_reports_owner (user_id, period_id),
  KEY idx_bsr_reports_scope (department_id, period_id),
  KEY idx_bsr_reports_room (service_room_id, period_id),
  KEY idx_bsr_reports_queue (status, current_step),
  CONSTRAINT chk_bsr_reports_step CHECK (current_step BETWEEN 0 AND 4),
  CONSTRAINT fk_bsr_reports_assignment FOREIGN KEY (assignment_id) REFERENCES budget_service_report_assignments (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bsr_reports_period FOREIGN KEY (period_id) REFERENCES budget_service_report_periods (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bsr_reports_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bsr_reports_employee FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bsr_reports_room FOREIGN KEY (service_room_id) REFERENCES service_rooms (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bsr_reports_department FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE SET NULL,
  CONSTRAINT fk_bsr_reports_approver FOREIGN KEY (approved_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='ปว.: รายงานหลัก';

-- ---------------------------------------------------------------- 4. ไฟล์ PDF ทุกเวอร์ชัน (ไม่ลบ)
-- file_id → Core files (drive_file_id, ชื่อเดิม, MIME, ขนาด, checksum) · ไฟล์ที่ส่งแล้วแก้/ลบไม่ได้
-- draft = อัปโหลดเพื่อดูตัวอย่างก่อนยืนยันส่ง · discarded = ร่างที่ถูกแทนด้วยร่างใหม่ (ไม่เคยส่ง)
-- returned = ฉบับที่ถูกส่งกลับแก้ไข · superseded = ฉบับก่อนหน้าที่มีฉบับใหม่ส่งแทน
CREATE TABLE IF NOT EXISTS budget_service_report_files (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  report_id INT UNSIGNED NOT NULL,
  version_no SMALLINT UNSIGNED NOT NULL COMMENT 'ลำดับการอัปโหลดของรายงานนี้',
  cycle_no SMALLINT UNSIGNED NULL COMMENT 'รอบการตรวจที่ใช้ฉบับนี้ (NULL = ยังไม่ส่ง)',
  file_id BIGINT UNSIGNED NOT NULL,
  state ENUM('draft','discarded','submitted','returned','superseded','approved') NOT NULL DEFAULT 'draft',
  prepared_on DATE NULL COMMENT 'วันที่จัดทำรายงาน (ครูระบุ)',
  signer_name VARCHAR(255) NULL COMMENT 'ชื่อ-สกุลผู้จัดทำที่ลงนามในรายงาน',
  signer_position VARCHAR(150) NULL COMMENT 'ตำแหน่งผู้จัดทำ เช่น ครู',
  confirmed_at DATETIME NULL COMMENT 'เวลาที่ยืนยันข้อความรับรองก่อนส่ง',
  uploaded_by INT UNSIGNED NULL,
  uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  submitted_at DATETIME NULL,
  UNIQUE KEY uq_bsr_files_version (report_id, version_no),
  UNIQUE KEY uq_bsr_files_file (file_id),
  KEY idx_bsr_files_state (report_id, state),
  CONSTRAINT fk_bsr_files_report FOREIGN KEY (report_id) REFERENCES budget_service_reports (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bsr_files_file FOREIGN KEY (file_id) REFERENCES files (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bsr_files_uploader FOREIGN KEY (uploaded_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='ปว.: ไฟล์ PDF ทุกเวอร์ชัน';

-- เวอร์ชันล่าสุดของรายงาน (อ้างอิงวนกัน จึงเพิ่มหลังสร้างตารางไฟล์)
SET @fk_exists = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_service_reports' AND CONSTRAINT_NAME = 'fk_bsr_reports_current_file');
SET @sql = IF(@fk_exists = 0,
  'ALTER TABLE budget_service_reports ADD CONSTRAINT fk_bsr_reports_current_file FOREIGN KEY (current_file_id) REFERENCES budget_service_report_files (id) ON DELETE RESTRICT',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------- 5. ประวัติการตรวจสอบ/อนุมัติ (เพิ่มได้อย่างเดียว ห้ามลบ)
-- step 1 = หัวหน้างานศูนย์ข้อมูลและระบบสารสนเทศ, 2 = หัวหน้าฝ่ายบริหารงบประมาณ, 3 = รองผู้อำนวยการสถานศึกษา (อนุมัติ)
-- decision_slot: ตัดสิน (passed/returned) ได้ครั้งเดียวต่อ รายงาน × รอบการตรวจ × ลำดับ → กันอนุมัติซ้ำที่ระดับฐานข้อมูล
-- ส่งกลับแก้ไขต้องมีเหตุผลเสมอ (CHECK)
CREATE TABLE IF NOT EXISTS budget_service_report_reviews (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  report_id INT UNSIGNED NOT NULL,
  report_file_id INT UNSIGNED NOT NULL COMMENT 'เวอร์ชันที่ตรวจ',
  cycle_no SMALLINT UNSIGNED NOT NULL,
  step TINYINT UNSIGNED NOT NULL,
  action ENUM('opened','passed','returned') NOT NULL COMMENT 'opened = ผู้ตรวจลำดับนั้นเปิดตรวจ',
  decision_slot TINYINT UNSIGNED AS (IF(action = 'opened', NULL, 1)) PERSISTENT,
  comment TEXT NULL COMMENT 'ความคิดเห็น / เหตุผลการส่งกลับ',
  from_status VARCHAR(30) NULL,
  to_status VARCHAR(30) NULL,
  reviewer_user_id INT UNSIGNED NOT NULL,
  via_delegation TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = ตรวจด้วยสิทธิ์ที่ได้รับมอบหมายแทน (user_permissions)',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_bsr_reviews_decision (report_id, cycle_no, step, decision_slot),
  KEY idx_bsr_reviews_report (report_id, id),
  KEY idx_bsr_reviews_reviewer (reviewer_user_id, created_at),
  CONSTRAINT chk_bsr_reviews_step CHECK (step BETWEEN 1 AND 3),
  CONSTRAINT chk_bsr_reviews_reason CHECK (action <> 'returned' OR CHAR_LENGTH(TRIM(COALESCE(comment, ''))) > 0),
  CONSTRAINT fk_bsr_reviews_report FOREIGN KEY (report_id) REFERENCES budget_service_reports (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bsr_reviews_file FOREIGN KEY (report_file_id) REFERENCES budget_service_report_files (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bsr_reviews_reviewer FOREIGN KEY (reviewer_user_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='ปว.: ประวัติการตรวจสอบและอนุมัติ';

-- ---------------------------------------------------------------- 6. ประวัติการแจ้งเตือน (กันแจ้งซ้ำในรอบเวลาเดียวกัน)
-- alert_key: d3, d1, d0, overdue, returned, approved, new, resubmitted, pending, stale
-- dedupe_key = SHA-256 ของ alert_key + เป้าหมาย + ผู้รับ (+ รอบเวลา) ที่ระบบกำหนด
CREATE TABLE IF NOT EXISTS budget_service_report_reminders (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  dedupe_key CHAR(64) NOT NULL,
  alert_key VARCHAR(30) NOT NULL,
  period_id INT UNSIGNED NULL,
  assignment_id INT UNSIGNED NULL,
  report_id INT UNSIGNED NULL,
  recipient_user_id INT UNSIGNED NOT NULL,
  notification_id BIGINT UNSIGNED NULL COMMENT 'Core notifications (ผู้ใช้ลบได้ จึง SET NULL)',
  channels VARCHAR(30) NOT NULL DEFAULT 'app' COMMENT 'app, app+email',
  sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_bsr_reminders_dedupe (dedupe_key),
  KEY idx_bsr_reminders_period (period_id, alert_key),
  KEY idx_bsr_reminders_report (report_id),
  KEY idx_bsr_reminders_recipient (recipient_user_id, sent_at),
  CONSTRAINT fk_bsr_reminders_period FOREIGN KEY (period_id) REFERENCES budget_service_report_periods (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bsr_reminders_assignment FOREIGN KEY (assignment_id) REFERENCES budget_service_report_assignments (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bsr_reminders_report FOREIGN KEY (report_id) REFERENCES budget_service_reports (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bsr_reminders_recipient FOREIGN KEY (recipient_user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_bsr_reminders_notification FOREIGN KEY (notification_id) REFERENCES notifications (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='ปว.: ประวัติการแจ้งเตือน';

START TRANSACTION;

-- ---------------------------------------------------------------- 7. ตั้งค่า (ตาราง settings ของ Core กลุ่ม budget)
INSERT INTO settings (setting_group, setting_key, setting_value, value_type, description, is_public) VALUES
('budget', 'budget.service_reports.due_day', '5', 'int', 'ปว.: กำหนดส่งรายงาน วันที่ของเดือนถัดไป (1-28)', 0),
('budget', 'budget.service_reports.remind_days', '3,1,0', 'string', 'ปว.: แจ้งเตือนครูก่อนครบกำหนด (วัน คั่นด้วยจุลภาค 0 = วันครบกำหนด)', 0),
('budget', 'budget.service_reports.review_stale_days', '3', 'int', 'ปว.: แจ้งผู้ตรวจเมื่อรายงานค้างตรวจในลำดับเดียวกันเกินกี่วัน', 0),
('budget', 'budget.service_reports.auto_generate', '1', 'bool', 'ปว.: สร้างรอบรายงานของเดือนปัจจุบันอัตโนมัติ', 0),
('budget', 'budget.service_reports.max_mb', '20', 'int', 'ปว.: ขนาดไฟล์ PDF สูงสุด (MB ไม่เกิน 20)', 0),
('budget', 'budget.service_reports.confirm_text',
  'ข้าพเจ้าขอยืนยันว่ารายงานการเข้ารับบริการของนักเรียนฉบับนี้ได้รับการตรวจสอบความถูกต้อง ลงลายมือชื่อ และจัดทำครบถ้วนแล้ว',
  'string', 'ปว.: ข้อความยืนยันก่อนส่งรายงาน', 0)
ON DUPLICATE KEY UPDATE description = VALUES(description);

-- ---------------------------------------------------------------- สิทธิ์ (module.resource.action_scope)
INSERT INTO permissions (code, module, resource, action, scope, description) VALUES
('budget.service_reports.read_own',               'budget', 'service_reports', 'read',               'own',          'ปว.: ดู/ดาวน์โหลดรายงานของตนเอง'),
('budget.service_reports.read_department',        'budget', 'service_reports', 'read',               'department',   'ปว.: ดู/ดาวน์โหลดรายงานของฝ่าย/หน่วยที่สังกัด'),
('budget.service_reports.read_service_unit',      'budget', 'service_reports', 'read',               'service_unit', 'ปว.: ดู/ดาวน์โหลดรายงานของหน่วยบริการที่สังกัดและหน่วยย่อย'),
('budget.service_reports.read_all',               'budget', 'service_reports', 'read',               'all',          'ปว.: ดู/ดาวน์โหลดรายงานทั้งหมด Dashboard ผู้บริหารและรายงานสถิติ'),
('budget.service_reports.submit_own',             'budget', 'service_reports', 'submit',             'own',          'ปว.: อัปโหลดและส่งรายงานของตนเองตามงานที่ได้รับมอบหมาย'),
('budget.service_reports.review1_all',            'budget', 'service_reports', 'review1',            'all',          'ปว.: ตรวจสอบลำดับที่ 1 (หัวหน้างานศูนย์ข้อมูลและระบบสารสนเทศ) ผ่าน/ส่งกลับแก้ไข'),
('budget.service_reports.review2_all',            'budget', 'service_reports', 'review2',            'all',          'ปว.: ตรวจสอบลำดับที่ 2 (หัวหน้าฝ่ายบริหารงบประมาณ) ผ่าน/ส่งกลับแก้ไข'),
('budget.service_reports.approve_all',            'budget', 'service_reports', 'approve',            'all',          'ปว.: อนุมัติขั้นสุดท้าย ลำดับที่ 3 (รองผู้อำนวยการสถานศึกษา) อนุมัติ/ส่งกลับแก้ไข'),
('budget.service_reports.export_all',             'budget', 'service_reports', 'export',             'all',          'ปว.: ส่งออกรายงานสถิติ PDF/Excel (เฉพาะข้อมูลที่มีสิทธิ์ดู)'),
('budget.service_reports.manage_periods_all',     'budget', 'service_reports', 'manage_periods',     'all',          'ปว.: จัดการรอบรายงาน กำหนดส่ง และตั้งค่า'),
('budget.service_reports.manage_assignments_all', 'budget', 'service_reports', 'manage_assignments', 'all',          'ปว.: กำหนด/เปลี่ยนผู้รับผิดชอบรายงาน')
ON DUPLICATE KEY UPDATE description = VALUES(description);

-- ผู้ดูแลระบบสูงสุด: ครบทุกสิทธิ์
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code LIKE 'budget.service_reports.%'
WHERE r.code = 'super_admin';

-- ผู้ดูแลระบบ: ดู จัดการรอบ/ผู้รับผิดชอบ และส่งออก (ไม่ตรวจ/อนุมัติ)
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN (
  'budget.service_reports.read_all', 'budget.service_reports.export_all',
  'budget.service_reports.manage_periods_all', 'budget.service_reports.manage_assignments_all')
WHERE r.code = 'admin';

-- ผู้อำนวยการ / รองผู้อำนวยการสถานศึกษา: ดูภาพรวมและส่งออก
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN ('budget.service_reports.read_all', 'budget.service_reports.export_all')
WHERE r.code IN ('director', 'deputy_director');

-- หัวหน้าหน่วยบริการ: ดูรายงานในหน่วยบริการของตน
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code = 'budget.service_reports.read_service_unit'
WHERE r.code = 'service_unit_head';

-- ครู: ส่งและดูรายงานของตนเอง
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN ('budget.service_reports.submit_own', 'budget.service_reports.read_own')
WHERE r.code = 'teacher';

-- ผู้ตรวจลำดับ 1-3 กำหนดรายบุคคลที่ "จัดการสิทธิ์รายบุคคล" (ไม่ผูกกับบทบาท)

COMMIT;
