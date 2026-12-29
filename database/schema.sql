-- Smart Phayao SEC Platform : Core Schema (Phase 1)
-- MySQL 8 / MariaDB 10.4+  |  utf8mb4_unicode_ci
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS departments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  parent_id INT UNSIGNED NULL,
  code VARCHAR(50) NOT NULL,
  name_th VARCHAR(191) NOT NULL,
  name_en VARCHAR(191) NULL,
  type ENUM('administration','division','service_unit','unit') NOT NULL DEFAULT 'division',
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_departments_code (code),
  KEY idx_departments_parent (parent_id),
  CONSTRAINT fk_departments_parent FOREIGN KEY (parent_id) REFERENCES departments (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- สังกัดบุคลากร 3 ระดับ (ข้อมูลพื้นฐาน > ข้อมูลฝ่าย): สังกัดหลัก → สังกัดรอง → สังกัดย่อย
-- ทุกรายการมีหน่วยสิทธิ์ใน departments 1 รายการที่ระบบดูแลให้ (ดู migrations/2026_12_11_*, 2026_12_12_*)
CREATE TABLE IF NOT EXISTS personnel_affiliations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  level ENUM('main','secondary','sub') NOT NULL COMMENT 'main = สังกัดหลัก, secondary = สังกัดรอง, sub = สังกัดย่อย',
  parent_id INT UNSIGNED NULL COMMENT 'สังกัดย่อย: สังกัดรองที่อยู่ภายใต้',
  name_th VARCHAR(191) NOT NULL,
  department_id INT UNSIGNED NULL COMMENT 'หน่วยสิทธิ์ (departments.id) ที่ระบบสร้าง/ปรับตามรายการนี้อัตโนมัติ',
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_paff_level (level, parent_id, sort_order),
  UNIQUE KEY uq_paff_department (department_id),
  CONSTRAINT fk_paff_parent FOREIGN KEY (parent_id) REFERENCES personnel_affiliations (id),
  CONSTRAINT fk_paff_department FOREIGN KEY (department_id) REFERENCES departments (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS employees (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  employee_code VARCHAR(30) NOT NULL,
  title_name VARCHAR(50) NULL,
  first_name VARCHAR(100) NOT NULL,
  last_name VARCHAR(100) NOT NULL,
  nickname VARCHAR(50) NULL,
  gender ENUM('male','female','unspecified') NULL,
  birth_date DATE NULL,
  position VARCHAR(150) NULL,
  position_number VARCHAR(30) NULL,
  academic_rank VARCHAR(100) NULL,
  employment_type ENUM('civil_servant','government_employee','permanent_employee','temporary_employee',
    'contract_9000','contract_15000','other') NOT NULL DEFAULT 'civil_servant' COMMENT 'other = ข้อมูลเดิม (ไม่เป็นตัวเลือกแล้ว)',
  education_level VARCHAR(100) NULL COMMENT 'วุฒิสูงสุดจาก employee_educations',
  education_major VARCHAR(150) NULL COMMENT 'สาขาของวุฒิสูงสุด',
  screener_reg_no VARCHAR(50) NULL COMMENT 'เลขทะเบียนผู้คัดกรองคนพิการ',
  license_no VARCHAR(50) NULL COMMENT 'เลขที่ใบประกอบวิชาชีพครู',
  license_expiry_date DATE NULL COMMENT 'วันหมดอายุใบประกอบวิชาชีพครู',
  license_alert_key VARCHAR(30) NULL COMMENT 'แจ้งเตือนใบประกอบล่าสุด: วันหมดอายุ|ระดับ (กันแจ้งซ้ำ)',
  first_position VARCHAR(150) NULL COMMENT 'ตำแหน่ง (เริ่มต้นที่แห่งนี้)',
  appointment_date DATE NULL COMMENT 'วันที่บรรจุเข้ารับราชการ',
  department_id INT UNSIGNED NULL COMMENT 'ฝ่าย (ขอบเขตสิทธิ์) = หน่วยของสังกัดหลัก',
  service_unit_id INT UNSIGNED NULL COMMENT 'หน่วย (ขอบเขตสิทธิ์) ของสังกัดย่อย หรือสังกัดรองถ้าไม่มีสังกัดย่อย (departments.id)',
  affiliation_main_id INT UNSIGNED NULL COMMENT 'สังกัดหลัก (personnel_affiliations.id)',
  affiliation_secondary_id INT UNSIGNED NULL COMMENT 'สังกัดรอง (personnel_affiliations.id)',
  affiliation_sub_id INT UNSIGNED NULL COMMENT 'สังกัดย่อย (personnel_affiliations.id)',
  phone VARCHAR(30) NULL,
  email VARCHAR(191) NULL,
  address VARCHAR(500) NULL,
  avatar VARCHAR(255) NULL COMMENT 'ชื่อไฟล์ใน public/uploads/avatars',
  national_id_hash CHAR(64) NULL COMMENT 'Blind Index: HMAC-SHA256 ใช้ค้นหา/ตรวจซ้ำ',
  national_id_encrypted TEXT NULL COMMENT 'AES-256-GCM (Core\\Crypto)',
  national_id_last4 CHAR(4) NULL,
  start_date DATE NULL,
  end_date DATE NULL,
  status ENUM('active','inactive','retired','resigned') NOT NULL DEFAULT 'active',
  note VARCHAR(500) NULL,
  created_by INT UNSIGNED NULL,
  updated_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  UNIQUE KEY uq_employees_code (employee_code),
  UNIQUE KEY uq_employees_nid (national_id_hash),
  KEY idx_employees_department (department_id),
  KEY idx_employees_service_unit (service_unit_id),
  KEY idx_employees_status (status),
  CONSTRAINT fk_employees_department FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE SET NULL,
  KEY idx_employees_aff_main (affiliation_main_id),
  KEY idx_employees_aff_secondary (affiliation_secondary_id),
  KEY idx_employees_aff_sub (affiliation_sub_id),
  CONSTRAINT fk_employees_service_unit FOREIGN KEY (service_unit_id) REFERENCES departments (id) ON DELETE SET NULL,
  CONSTRAINT fk_employees_aff_main FOREIGN KEY (affiliation_main_id) REFERENCES personnel_affiliations (id),
  CONSTRAINT fk_employees_aff_secondary FOREIGN KEY (affiliation_secondary_id) REFERENCES personnel_affiliations (id),
  CONSTRAINT fk_employees_aff_sub FOREIGN KEY (affiliation_sub_id) REFERENCES personnel_affiliations (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS employee_educations (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  employee_id INT UNSIGNED NOT NULL,
  level VARCHAR(30) NOT NULL COMMENT 'primary, lower_secondary, upper_secondary, graduate_diploma, bachelor, master, other',
  institution VARCHAR(191) NULL,
  degree VARCHAR(150) NULL COMMENT 'วุฒิการศึกษา เช่น ค.บ., ศษ.ม.',
  major VARCHAR(150) NULL COMMENT 'สาขาวิชา (ต่ำกว่าปริญญาตรีไม่มี)',
  graduated_year SMALLINT UNSIGNED NULL COMMENT 'ปีที่สำเร็จการศึกษา (พ.ศ.)',
  sort_order TINYINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_employee_educations_employee (employee_id),
  CONSTRAINT fk_employee_educations_employee FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  employee_id INT UNSIGNED NULL,
  username VARCHAR(100) NOT NULL,
  email VARCHAR(191) NULL,
  password_hash VARCHAR(255) NOT NULL,
  status ENUM('active','inactive','locked') NOT NULL DEFAULT 'active',
  must_change_password TINYINT(1) NOT NULL DEFAULT 1,
  password_changed_at DATETIME NULL,
  last_login_at DATETIME NULL,
  last_login_ip VARCHAR(45) NULL,
  signature_style ENUM('signature','name','position','signature_name','signature_name_position') NOT NULL DEFAULT 'signature' COMMENT 'รูปแบบที่ประทับเมื่อลงนามเอกสาร',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  UNIQUE KEY uq_users_username (username),
  UNIQUE KEY uq_users_email (email),
  UNIQUE KEY uq_users_employee (employee_id),
  KEY idx_users_status (status),
  CONSTRAINT fk_users_employee FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS roles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(50) NOT NULL,
  name_th VARCHAR(150) NOT NULL,
  description VARCHAR(255) NULL,
  level TINYINT UNSIGNED NOT NULL DEFAULT 100,
  is_system TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_roles_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS permissions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(150) NOT NULL COMMENT 'module.resource.action_scope',
  module VARCHAR(50) NOT NULL,
  resource VARCHAR(50) NOT NULL,
  action VARCHAR(50) NOT NULL,
  scope ENUM('none','own','department','service_unit','all') NOT NULL DEFAULT 'none',
  description VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_permissions_code (code),
  KEY idx_permissions_module (module, resource)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS role_permissions (
  role_id INT UNSIGNED NOT NULL,
  permission_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (role_id, permission_id),
  KEY idx_rp_permission (permission_id),
  CONSTRAINT fk_rp_role FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE CASCADE,
  CONSTRAINT fk_rp_permission FOREIGN KEY (permission_id) REFERENCES permissions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_roles (
  user_id INT UNSIGNED NOT NULL,
  role_id INT UNSIGNED NOT NULL,
  assigned_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, role_id),
  KEY idx_ur_role (role_id),
  CONSTRAINT fk_ur_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_ur_role FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_permissions (
  user_id INT UNSIGNED NOT NULL,
  permission_id INT UNSIGNED NOT NULL,
  effect ENUM('allow','deny') NOT NULL DEFAULT 'allow',
  reason VARCHAR(255) NULL,
  expires_at DATETIME NULL,
  granted_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, permission_id),
  KEY idx_up_permission (permission_id),
  CONSTRAINT fk_up_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_up_permission FOREIGN KEY (permission_id) REFERENCES permissions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_departments (
  user_id INT UNSIGNED NOT NULL,
  department_id INT UNSIGNED NOT NULL,
  is_primary TINYINT(1) NOT NULL DEFAULT 0,
  is_head TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, department_id),
  KEY idx_ud_department (department_id),
  CONSTRAINT fk_ud_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_ud_department FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS files (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  owner_user_id INT UNSIGNED NULL,
  department_id INT UNSIGNED NULL,
  module VARCHAR(50) NOT NULL,
  ref_type VARCHAR(50) NULL,
  ref_id BIGINT UNSIGNED NULL,
  original_name VARCHAR(255) NOT NULL,
  title VARCHAR(255) NULL,
  mime_type VARCHAR(150) NOT NULL,
  size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
  storage ENUM('google_drive','local') NOT NULL DEFAULT 'google_drive',
  drive_file_id VARCHAR(191) NULL,
  storage_path VARCHAR(500) NULL,
  checksum_sha256 CHAR(64) NULL,
  visibility ENUM('private','department','public') NOT NULL DEFAULT 'private',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  UNIQUE KEY uq_files_uuid (uuid),
  KEY idx_files_ref (ref_type, ref_id),
  KEY idx_files_owner (owner_user_id),
  KEY idx_files_module (module, deleted_at),
  CONSTRAINT fk_files_owner FOREIGN KEY (owner_user_id) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_files_department FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  type VARCHAR(50) NOT NULL,
  title VARCHAR(255) NOT NULL,
  message TEXT NULL,
  link VARCHAR(500) NULL,
  data JSON NULL,
  read_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_notifications_user (user_id, read_at),
  KEY idx_notifications_created (user_id, created_at),
  CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  action VARCHAR(100) NOT NULL,
  module VARCHAR(50) NULL,
  entity_type VARCHAR(100) NULL,
  entity_id VARCHAR(64) NULL,
  old_values JSON NULL,
  new_values JSON NULL,
  ip_address VARCHAR(45) NULL,
  user_agent VARCHAR(255) NULL,
  request_method VARCHAR(10) NULL,
  request_path VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_audit_user (user_id),
  KEY idx_audit_entity (entity_type, entity_id),
  KEY idx_audit_action (action),
  KEY idx_audit_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  setting_group VARCHAR(50) NOT NULL DEFAULT 'general',
  setting_key VARCHAR(100) NOT NULL,
  setting_value TEXT NULL,
  value_type ENUM('string','int','bool','json') NOT NULL DEFAULT 'string',
  description VARCHAR(255) NULL,
  is_public TINYINT(1) NOT NULL DEFAULT 0,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_settings_key (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS calendar_events (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(255) NOT NULL,
  description TEXT NULL,
  location VARCHAR(255) NULL,
  start_at DATETIME NOT NULL,
  end_at DATETIME NULL,
  is_all_day TINYINT(1) NOT NULL DEFAULT 0,
  visibility ENUM('public','department','private') NOT NULL DEFAULT 'public',
  department_id INT UNSIGNED NULL,
  color VARCHAR(20) NULL,
  google_event_id VARCHAR(255) NULL,
  google_synced_at DATETIME NULL,
  created_by INT UNSIGNED NULL,
  updated_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  KEY idx_calendar_start (start_at),
  KEY idx_calendar_range (start_at, end_at),
  CONSTRAINT fk_calendar_department FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE SET NULL,
  CONSTRAINT fk_calendar_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sessions (
  id VARCHAR(128) NOT NULL PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  ip_address VARCHAR(45) NULL,
  user_agent VARCHAR(255) NULL,
  payload MEDIUMBLOB NOT NULL,
  last_activity INT UNSIGNED NOT NULL,
  created_at INT UNSIGNED NOT NULL,
  KEY idx_sessions_user (user_id),
  KEY idx_sessions_activity (last_activity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(191) NULL,
  ip_address VARCHAR(45) NOT NULL,
  success TINYINT(1) NOT NULL DEFAULT 0,
  reason VARCHAR(50) NOT NULL,
  user_agent VARCHAR(255) NULL,
  attempted_at DATETIME NOT NULL,
  KEY idx_la_username (username, attempted_at),
  KEY idx_la_ip (ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS password_resets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  ip_address VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pr_token (token_hash),
  KEY idx_pr_user (user_id),
  CONSTRAINT fk_pr_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS password_history (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_ph_user (user_id),
  CONSTRAINT fk_ph_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_2fa (
  user_id INT UNSIGNED NOT NULL PRIMARY KEY,
  secret_encrypted TEXT NOT NULL,
  is_enabled TINYINT(1) NOT NULL DEFAULT 0,
  confirmed_at DATETIME NULL,
  last_used_step BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_2fa_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS recovery_codes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  code_hash CHAR(64) NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_rc_user (user_id, code_hash),
  CONSTRAINT fk_rc_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS academic_years (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  year_be SMALLINT UNSIGNED NOT NULL,
  name VARCHAR(50) NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  is_current TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_academic_years (year_be)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fiscal_years (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  year_be SMALLINT UNSIGNED NOT NULL,
  name VARCHAR(50) NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  is_current TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_fiscal_years (year_be)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS evaluation_periods (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  academic_year_id INT UNSIGNED NULL,
  fiscal_year_id INT UNSIGNED NULL,
  code VARCHAR(50) NOT NULL,
  name VARCHAR(150) NOT NULL,
  round TINYINT UNSIGNED NOT NULL DEFAULT 1,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  is_current TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_eval_code (code),
  CONSTRAINT fk_eval_academic FOREIGN KEY (academic_year_id) REFERENCES academic_years (id) ON DELETE SET NULL,
  CONSTRAINT fk_eval_fiscal FOREIGN KEY (fiscal_year_id) REFERENCES fiscal_years (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ข้อมูลห้องบริการ 3 ระดับ (มาตรฐานกลาง): ประเภทการรับบริการ → ลักษณะการรับบริการ → ห้องเรียน/หน่วยบริการ/สถานที่ให้บริการ
-- สถานที่ที่เป็นหน่วยเดียวกับสังกัดย่อยของบุคลากร ผูก department_id กับหน่วยสิทธิ์ชุดเดียวกัน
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

-- ห้องบริการรายปี (รหัสห้องไม่ซ้ำภายในปีการศึกษาเดียวกัน) อยู่ภายใต้ลักษณะ/สถานที่ของข้อมูลหลัก 3 ระดับ
CREATE TABLE IF NOT EXISTS service_rooms (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  room_code VARCHAR(10) NOT NULL COMMENT 'รูปแบบ R + ตัวเลข 3 หลัก เช่น R001',
  academic_year_id INT UNSIGNED NOT NULL,
  name_th VARCHAR(255) NOT NULL,
  service_type_id INT UNSIGNED NULL COMMENT 'ลักษณะการรับบริการ (ระดับ 2)',
  service_location_id INT UNSIGNED NULL COMMENT 'ห้องเรียน/หน่วยบริการ/สถานที่ (ระดับ 3) ว่างได้เมื่อลักษณะนั้นไม่มีรายการย่อย',
  grade_level VARCHAR(50) NULL COMMENT 'ระดับชั้นของห้อง เช่น เตรียมความพร้อม',
  created_by INT UNSIGNED NULL,
  updated_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_service_rooms_year_code (academic_year_id, room_code),
  KEY idx_service_rooms_structure (academic_year_id, service_type_id, service_location_id),
  CONSTRAINT fk_service_rooms_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE RESTRICT,
  CONSTRAINT fk_service_rooms_type FOREIGN KEY (service_type_id) REFERENCES service_types (id) ON DELETE RESTRICT,
  CONSTRAINT fk_service_rooms_location FOREIGN KEY (service_location_id) REFERENCES service_locations (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ครูประจำชั้นของห้องบริการ (มีได้มากกว่า 1 คน, sort_order 1 = ครูหลัก)
CREATE TABLE IF NOT EXISTS service_room_teachers (
  service_room_id INT UNSIGNED NOT NULL,
  employee_id INT UNSIGNED NOT NULL,
  sort_order TINYINT UNSIGNED NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (service_room_id, employee_id),
  KEY idx_service_room_teachers_employee (employee_id),
  CONSTRAINT fk_service_room_teachers_room FOREIGN KEY (service_room_id) REFERENCES service_rooms (id) ON DELETE CASCADE,
  CONSTRAINT fk_service_room_teachers_employee FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- คำขอใช้สิทธิ์ของเจ้าของข้อมูล (PDPA มาตรา 30-36) ต้องดำเนินการภายใน 30 วัน
CREATE TABLE IF NOT EXISTS pdpa_requests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  request_no VARCHAR(30) NOT NULL,
  user_id INT UNSIGNED NOT NULL COMMENT 'เจ้าของข้อมูลที่ยื่นคำขอ',
  request_type ENUM('access','portability','rectification','erasure','restriction','objection','withdraw_consent') NOT NULL,
  details TEXT NOT NULL,
  status ENUM('pending','in_progress','completed','rejected','cancelled') NOT NULL DEFAULT 'pending',
  due_date DATE NOT NULL COMMENT 'ภายใน 30 วันนับแต่วันที่ได้รับคำขอ',
  response TEXT NULL,
  handled_by INT UNSIGNED NULL,
  handled_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pdpa_requests_no (request_no),
  KEY idx_pdpa_requests_user (user_id),
  KEY idx_pdpa_requests_status (status, due_date),
  CONSTRAINT fk_pdpa_requests_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT,
  CONSTRAINT fk_pdpa_requests_handler FOREIGN KEY (handled_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ================================================================ Phase 5A: Academic Module (ทะเบียนนักเรียน)
CREATE TABLE IF NOT EXISTS academic_students (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_code VARCHAR(20) NOT NULL COMMENT 'เลขประจำตัวนักเรียน (ตัวเลข)',
  id_type ENUM('citizen','g_code','passport','none') NOT NULL DEFAULT 'citizen' COMMENT 'ประเภทเอกสารแสดงตน',
  national_id_hash CHAR(64) NULL COMMENT 'Blind Index ของเลขบัตร/พาสปอร์ต ใช้ตรวจซ้ำ',
  national_id_encrypted TEXT NULL COMMENT 'AES-256-GCM (Core\\Crypto)',
  national_id_last4 CHAR(4) NULL,
  g_code VARCHAR(20) NULL COMMENT 'เลข G (นักเรียนที่ไม่มีเลขประจำตัวประชาชน)',
  title_name VARCHAR(30) NULL,
  first_name VARCHAR(100) NOT NULL,
  last_name VARCHAR(100) NOT NULL,
  nickname VARCHAR(50) NULL,
  first_name_en VARCHAR(100) NULL,
  last_name_en VARCHAR(100) NULL,
  gender ENUM('male','female') NULL,
  birth_date DATE NULL,
  nationality VARCHAR(50) NULL,
  ethnicity VARCHAR(50) NULL,
  religion VARCHAR(50) NULL,
  tribe VARCHAR(50) NULL,
  address_registered TEXT NULL COMMENT 'JSON: ที่อยู่ตามทะเบียนบ้าน',
  address_current TEXT NULL COMMENT 'JSON: ที่อยู่ปัจจุบัน (NULL = ตามทะเบียนบ้าน)',
  travel_km_unpaved DECIMAL(5,1) UNSIGNED NULL COMMENT 'ระยะทางถนนลูกรัง (กม.)',
  travel_km_paved DECIMAL(5,1) UNSIGNED NULL COMMENT 'ระยะทางถนนลาดยาง (กม.)',
  travel_km_waterway DECIMAL(5,1) UNSIGNED NULL COMMENT 'ระยะทางทางน้ำ (กม.)',
  phone VARCHAR(30) NULL,
  parents_status ENUM('together','separated','divorced','father_remarried','mother_remarried','father_deceased','mother_deceased','other') NULL,
  lives_with ENUM('parents','father','mother','guardian') NULL,
  older_brothers TINYINT UNSIGNED NULL COMMENT 'จำนวนพี่ชาย',
  younger_brothers TINYINT UNSIGNED NULL COMMENT 'จำนวนน้องชาย',
  older_sisters TINYINT UNSIGNED NULL COMMENT 'จำนวนพี่สาว',
  younger_sisters TINYINT UNSIGNED NULL COMMENT 'จำนวนน้องสาว',
  child_order TINYINT UNSIGNED NULL COMMENT 'เป็นบุตรคนที่',
  siblings_studying TINYINT UNSIGNED NULL COMMENT 'จำนวนพี่น้องที่กำลังศึกษา',
  scout_level CHAR(2) NULL COMMENT 'ประเภทลูกเสือ (รหัส SET Stu_Scout)',
  scout_group CHAR(1) NULL COMMENT 'เหล่าลูกเสือ (รหัส SET Stu_Groupscout)',
  redcross_status CHAR(1) NULL COMMENT 'ยุวกาชาด (รหัส SET Stu_Redcrossyouth)',
  applied_at DATE NULL COMMENT 'วันที่มาสมัคร',
  admitted_at DATE NULL COMMENT 'วันที่เริ่มรับบริการ',
  status ENUM('applicant','active','suspended','graduated','transferred','discharged','deceased') NOT NULL DEFAULT 'active',
  left_at DATE NULL COMMENT 'วันที่จำหน่าย/จบ/ย้าย',
  left_reason VARCHAR(255) NULL,
  note VARCHAR(500) NULL,
  created_by INT UNSIGNED NULL,
  updated_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  UNIQUE KEY uq_academic_students_code (student_code),
  UNIQUE KEY uq_academic_students_nid (national_id_hash),
  UNIQUE KEY uq_academic_students_gcode (g_code),
  KEY idx_academic_students_status (status, deleted_at),
  KEY idx_academic_students_name (first_name, last_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS academic_student_guardians (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_id INT UNSIGNED NOT NULL,
  relation ENUM('father','mother','guardian') NOT NULL,
  relation_note VARCHAR(50) NULL COMMENT 'ความสัมพันธ์กับนักเรียน (กรณีผู้ปกครอง)',
  title_name VARCHAR(30) NULL,
  first_name VARCHAR(100) NOT NULL,
  last_name VARCHAR(100) NULL,
  birth_date DATE NULL,
  national_id_encrypted TEXT NULL COMMENT 'AES-256-GCM',
  national_id_last4 CHAR(4) NULL,
  occupation VARCHAR(100) NULL,
  income_per_year INT UNSIGNED NULL,
  phone VARCHAR(30) NULL,
  line_id VARCHAR(100) NULL,
  life_status ENUM('alive','deceased') NOT NULL DEFAULT 'alive',
  is_primary_contact TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_academic_guardians_relation (student_id, relation),
  CONSTRAINT fk_academic_guardians_student FOREIGN KEY (student_id) REFERENCES academic_students (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS academic_student_enrollments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_id INT UNSIGNED NOT NULL,
  academic_year_id INT UNSIGNED NOT NULL,
  service_type_id INT UNSIGNED NOT NULL COMMENT 'ลักษณะการรับบริการของปีนั้น (ระดับ 2)',
  service_location_id INT UNSIGNED NULL COMMENT 'ห้องเรียน/หน่วยบริการ/สถานที่ของปีนั้น (ระดับ 3)',
  department_id INT UNSIGNED NULL COMMENT 'หน่วยสิทธิ์ = หน่วยของสถานที่ให้บริการ (ใช้กำหนดขอบเขตการเห็นข้อมูล)',
  service_room_id INT UNSIGNED NULL COMMENT 'ห้องบริการของปีการศึกษานั้น',
  grade_level VARCHAR(50) NULL COMMENT 'ระดับชั้น เช่น เตรียมความพร้อม',
  responsible_employee_id INT UNSIGNED NULL COMMENT 'ครูผู้รับผิดชอบนักเรียน',
  note VARCHAR(255) NULL,
  created_by INT UNSIGNED NULL,
  updated_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_academic_enrollments_year (student_id, academic_year_id),
  KEY idx_academic_enrollments_scope (academic_year_id, department_id),
  KEY idx_academic_enrollments_teacher (academic_year_id, responsible_employee_id),
  KEY idx_academic_enrollments_room (service_room_id),
  KEY idx_academic_enrollments_structure (academic_year_id, service_type_id, service_location_id),
  CONSTRAINT fk_academic_enrollments_type FOREIGN KEY (service_type_id) REFERENCES service_types (id) ON DELETE RESTRICT,
  CONSTRAINT fk_academic_enrollments_location FOREIGN KEY (service_location_id) REFERENCES service_locations (id) ON DELETE RESTRICT,
  CONSTRAINT fk_academic_enrollments_student FOREIGN KEY (student_id) REFERENCES academic_students (id) ON DELETE CASCADE,
  CONSTRAINT fk_academic_enrollments_year FOREIGN KEY (academic_year_id) REFERENCES academic_years (id) ON DELETE RESTRICT,
  CONSTRAINT fk_academic_enrollments_department FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE SET NULL,
  CONSTRAINT fk_academic_enrollments_room FOREIGN KEY (service_room_id) REFERENCES service_rooms (id) ON DELETE SET NULL,
  CONSTRAINT fk_academic_enrollments_teacher FOREIGN KEY (responsible_employee_id) REFERENCES employees (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

CREATE TABLE IF NOT EXISTS academic_student_sensitive (
  student_id INT UNSIGNED NOT NULL PRIMARY KEY,
  data_encrypted MEDIUMTEXT NOT NULL COMMENT 'JSON เข้ารหัส AES-256-GCM: ประเภท/ระดับความพิการ, การคัดกรอง, บัตรคนพิการ, สุขภาพ',
  card_alert_key CHAR(64) NULL COMMENT 'แฮชของระดับแจ้งเตือนบัตรคนพิการที่แจ้งแล้ว',
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_academic_sensitive_student FOREIGN KEY (student_id) REFERENCES academic_students (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Phase 5B: ประวัติสถานะ และประวัติเลขประจำตัว
CREATE TABLE IF NOT EXISTS academic_student_status_logs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_id INT UNSIGNED NOT NULL,
  from_status VARCHAR(20) NULL COMMENT 'NULL = สถานะแรกเมื่อเพิ่มนักเรียน',
  to_status VARCHAR(20) NOT NULL,
  effective_on DATE NOT NULL COMMENT 'วันที่มีผล',
  reason VARCHAR(255) NULL,
  reference_no VARCHAR(100) NULL COMMENT 'เลขที่หนังสือ/คำสั่งอ้างอิง',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_academic_status_logs_student (student_id, effective_on),
  CONSTRAINT fk_academic_status_logs_student FOREIGN KEY (student_id) REFERENCES academic_students (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS academic_student_identity_history (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_id INT UNSIGNED NOT NULL,
  id_type VARCHAR(20) NOT NULL COMMENT 'ประเภทเอกสารเดิม',
  national_id_encrypted TEXT NULL COMMENT 'เลขบัตร/พาสปอร์ตเดิม AES-256-GCM',
  national_id_last4 CHAR(4) NULL,
  g_code VARCHAR(20) NULL COMMENT 'เลข G เดิม',
  reason VARCHAR(255) NULL,
  changed_by INT UNSIGNED NULL,
  changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_academic_identity_history_student (student_id, changed_at),
  CONSTRAINT fk_academic_identity_history_student FOREIGN KEY (student_id) REFERENCES academic_students (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- งานวิจัยและพัฒนานวัตกรรม (ฝ่ายบริหารวิชาการ)
-- ประเภทงานวิจัย (kind = research) และประเภทสื่อนวัตกรรม (kind = innovation) ผู้ดูแลเพิ่ม/แก้ไขได้
CREATE TABLE IF NOT EXISTS research_types (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kind ENUM('research','innovation') NOT NULL,
  public_category ENUM('research','classroom','innovation','best_practice') NOT NULL DEFAULT 'research',
  name VARCHAR(150) NOT NULL,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_research_types_name (kind, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- รอบการส่งงาน: 1 รอบต่อ ประเภท + ปีการศึกษา + ภาคเรียน
CREATE TABLE IF NOT EXISTS research_rounds (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kind ENUM('research','innovation') NOT NULL,
  academic_year_id INT UNSIGNED NOT NULL,
  semester TINYINT UNSIGNED NOT NULL,
  title VARCHAR(200) NOT NULL,
  opens_on DATE NULL,
  outline_due_on DATE NULL COMMENT 'งานวิจัย: กำหนดส่งโครงร่าง (due_on = กำหนดส่งฉบับสมบูรณ์)',
  due_on DATE NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_research_rounds_term (kind, academic_year_id, semester),
  CONSTRAINT fk_research_rounds_year FOREIGN KEY (academic_year_id) REFERENCES academic_years (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- งานวิจัย (ข้อมูลผู้เรียนเก็บเป็นจำนวนเท่านั้น ตามหลัก PDPA)
CREATE TABLE IF NOT EXISTS research_works (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  owner_user_id INT UNSIGNED NOT NULL,
  title VARCHAR(300) NOT NULL,
  type_id INT UNSIGNED NOT NULL,
  academic_year_id INT UNSIGNED NOT NULL,
  semester TINYINT UNSIGNED NOT NULL,
  phase TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '1 = โครงร่าง, 2 = ฉบับสมบูรณ์',
  target_count SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'จำนวนกลุ่มเป้าหมาย (คน)',
  disability_type VARCHAR(30) NULL COMMENT 'ประเภทความพิการหลัก 1 ประเภท (multiple = พิการซ้อน ประเภทย่อยอยู่ใน research_work_disabilities)',
  keywords VARCHAR(500) NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'draft',
  reviewer_user_id INT UNSIGNED NULL COMMENT 'ผู้ตรวจที่ได้รับมอบหมาย',
  assigned_by INT UNSIGNED NULL,
  assigned_at DATETIME NULL,
  current_version SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  submitted_at DATETIME NULL COMMENT 'ส่งครั้งแรก',
  status_changed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  KEY idx_research_works_owner (owner_user_id, deleted_at),
  KEY idx_research_works_term (academic_year_id, semester),
  KEY idx_research_works_status (status),
  KEY idx_research_works_reviewer (reviewer_user_id),
  CONSTRAINT fk_research_works_owner FOREIGN KEY (owner_user_id) REFERENCES users (id),
  CONSTRAINT fk_research_works_type FOREIGN KEY (type_id) REFERENCES research_types (id),
  CONSTRAINT fk_research_works_year FOREIGN KEY (academic_year_id) REFERENCES academic_years (id),
  CONSTRAINT fk_research_works_reviewer FOREIGN KEY (reviewer_user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ประเภทย่อยของกลุ่มเป้าหมายที่พิการซ้อน (2 ประเภทขึ้นไป) ค่าตาม StudentLookup::DISABILITY_TYPES
CREATE TABLE IF NOT EXISTS research_work_disabilities (
  work_id INT UNSIGNED NOT NULL,
  disability_type VARCHAR(30) NOT NULL,
  PRIMARY KEY (work_id, disability_type),
  CONSTRAINT fk_research_work_disabilities_work FOREIGN KEY (work_id) REFERENCES research_works (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ไฟล์ทุกเวอร์ชัน (เก็บใน storage/research นอก public ไม่ลบจริง)
CREATE TABLE IF NOT EXISTS research_versions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  work_id INT UNSIGNED NOT NULL,
  version_no SMALLINT UNSIGNED NOT NULL,
  phase TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '1 = โครงร่าง, 2 = ฉบับสมบูรณ์',
  original_name VARCHAR(255) NOT NULL,
  mime_type VARCHAR(150) NOT NULL,
  size_bytes INT UNSIGNED NOT NULL,
  storage_path VARCHAR(300) NOT NULL,
  checksum_sha256 CHAR(64) NOT NULL,
  note VARCHAR(500) NULL,
  uploaded_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_research_versions_no (work_id, version_no),
  CONSTRAINT fk_research_versions_work FOREIGN KEY (work_id) REFERENCES research_works (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ไฟล์ PDF ที่ผู้ตรวจเขียนข้อเสนอแนะ: 1 ชุดต่อ เวอร์ชัน + ผู้ตรวจ (data = เส้น/ข้อความ สำหรับแก้ไขต่อ)
CREATE TABLE IF NOT EXISTS research_annotations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  work_id INT UNSIGNED NOT NULL,
  version_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  data MEDIUMTEXT NOT NULL,
  item_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  storage_path VARCHAR(300) NOT NULL,
  checksum_sha256 CHAR(64) NOT NULL,
  size_bytes INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_research_annotations (version_id, user_id),
  KEY idx_research_annotations_work (work_id),
  CONSTRAINT fk_research_annotations_work FOREIGN KEY (work_id) REFERENCES research_works (id),
  CONSTRAINT fk_research_annotations_version FOREIGN KEY (version_id) REFERENCES research_versions (id),
  CONSTRAINT fk_research_annotations_user FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ข้อเสนอแนะ (ผู้ตรวจเปิดเรื่อง) และการตอบกลับในเรื่องเดียวกัน (parent_id)
CREATE TABLE IF NOT EXISTS research_comments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  work_id INT UNSIGNED NOT NULL,
  parent_id INT UNSIGNED NULL,
  version_no SMALLINT UNSIGNED NULL COMMENT 'เวอร์ชันที่แสดงความเห็น',
  user_id INT UNSIGNED NULL,
  body TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_research_comments_work (work_id, parent_id),
  CONSTRAINT fk_research_comments_work FOREIGN KEY (work_id) REFERENCES research_works (id),
  CONSTRAINT fk_research_comments_parent FOREIGN KEY (parent_id) REFERENCES research_comments (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ประวัติการเปลี่ยนสถานะ: ผู้ดำเนินการ วันเวลา หมายเหตุ
CREATE TABLE IF NOT EXISTS research_status_logs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  work_id INT UNSIGNED NOT NULL,
  from_status VARCHAR(30) NULL,
  to_status VARCHAR(30) NOT NULL,
  version_no SMALLINT UNSIGNED NULL,
  user_id INT UNSIGNED NULL,
  note VARCHAR(1000) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_research_status_logs_work (work_id, id),
  CONSTRAINT fk_research_status_logs_work FOREIGN KEY (work_id) REFERENCES research_works (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- กันแจ้งเตือนกำหนดส่งซ้ำ (alert_key: d7, d3, d1, overdue)
CREATE TABLE IF NOT EXISTS research_round_alerts (
  round_id INT UNSIGNED NOT NULL,
  alert_key VARCHAR(20) NOT NULL,
  sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  recipients INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (round_id, alert_key),
  CONSTRAINT fk_research_round_alerts_round FOREIGN KEY (round_id) REFERENCES research_rounds (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- สื่อนวัตกรรม: 1 ชิ้นส่งเอกสาร 2 ระยะ (คู่มือการใช้สื่อ → ใช้สื่อ → รายงานการใช้สื่อ)
CREATE TABLE IF NOT EXISTS innovation_media (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  owner_user_id INT UNSIGNED NOT NULL,
  title VARCHAR(300) NOT NULL,
  type_id INT UNSIGNED NOT NULL COMMENT 'research_types kind = innovation',
  academic_year_id INT UNSIGNED NOT NULL,
  semester TINYINT UNSIGNED NOT NULL,
  plan_start DATE NOT NULL COMMENT 'ช่วงเวลาที่วางแผนใช้สื่อ',
  plan_end DATE NOT NULL,
  actual_start DATE NULL COMMENT 'วันที่ใช้สื่อจริง (จากรายงาน)',
  actual_end DATE NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'draft',
  manual_version SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  report_version SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  report_due_on DATE NULL COMMENT 'กำหนดส่งรายงาน = วันสิ้นสุดตามแผน + จำนวนวันที่ตั้งค่า (กำหนดเมื่อคู่มืออนุมัติ)',
  submitted_at DATETIME NULL COMMENT 'ส่งคู่มือครั้งแรก',
  manual_approved_at DATETIME NULL,
  report_submitted_at DATETIME NULL,
  completed_at DATETIME NULL,
  status_changed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  KEY idx_innovation_media_owner (owner_user_id, deleted_at),
  KEY idx_innovation_media_term (academic_year_id, semester),
  KEY idx_innovation_media_status (status),
  CONSTRAINT fk_innovation_media_owner FOREIGN KEY (owner_user_id) REFERENCES users (id),
  CONSTRAINT fk_innovation_media_type FOREIGN KEY (type_id) REFERENCES research_types (id),
  CONSTRAINT fk_innovation_media_year FOREIGN KEY (academic_year_id) REFERENCES academic_years (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ประเภทความพิการที่ใช้กับสื่อ (คู่มือ): is_subtype 0 = ประเภทที่เลือก (9 ประเภท, หลายประเภทได้), 1 = ประเภทย่อยของบุคคลพิการซ้อน (≥ 2)
CREATE TABLE IF NOT EXISTS innovation_disabilities (
  media_id INT UNSIGNED NOT NULL,
  disability_type VARCHAR(30) NOT NULL,
  is_subtype TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (media_id, is_subtype, disability_type),
  KEY idx_innovation_disabilities_type (disability_type),
  CONSTRAINT fk_innovation_disabilities_media FOREIGN KEY (media_id) REFERENCES innovation_media (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- จำนวนกลุ่มเป้าหมายใช้จริงแยกตาม 9 ประเภทความพิการ (รายงานการใช้สื่อ, phase = actual) เก็บเป็นจำนวนเท่านั้น
-- phase = planned เป็นข้อมูลเดิมก่อนเปลี่ยนเป็นการเลือกประเภท (ไม่ใช้แล้ว)
CREATE TABLE IF NOT EXISTS innovation_targets (
  media_id INT UNSIGNED NOT NULL,
  phase ENUM('planned','actual') NOT NULL,
  disability_type VARCHAR(30) NOT NULL,
  target_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (media_id, phase, disability_type),
  CONSTRAINT fk_innovation_targets_media FOREIGN KEY (media_id) REFERENCES innovation_media (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ไฟล์ทุกเวอร์ชันแยกตามฉบับ (doc: manual = คู่มือ, report = รายงาน) ไม่ลบจริง
CREATE TABLE IF NOT EXISTS innovation_versions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  media_id INT UNSIGNED NOT NULL,
  doc ENUM('manual','report') NOT NULL,
  version_no SMALLINT UNSIGNED NOT NULL,
  original_name VARCHAR(255) NOT NULL,
  mime_type VARCHAR(150) NOT NULL,
  size_bytes INT UNSIGNED NOT NULL,
  storage_path VARCHAR(300) NOT NULL,
  checksum_sha256 CHAR(64) NOT NULL,
  note VARCHAR(500) NULL,
  uploaded_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_innovation_versions_no (media_id, doc, version_no),
  CONSTRAINT fk_innovation_versions_media FOREIGN KEY (media_id) REFERENCES innovation_media (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS innovation_comments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  media_id INT UNSIGNED NOT NULL,
  parent_id INT UNSIGNED NULL,
  doc ENUM('manual','report') NOT NULL,
  version_no SMALLINT UNSIGNED NULL,
  user_id INT UNSIGNED NULL,
  body TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_innovation_comments_media (media_id, parent_id),
  CONSTRAINT fk_innovation_comments_media FOREIGN KEY (media_id) REFERENCES innovation_media (id),
  CONSTRAINT fk_innovation_comments_parent FOREIGN KEY (parent_id) REFERENCES innovation_comments (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS innovation_status_logs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  media_id INT UNSIGNED NOT NULL,
  doc ENUM('manual','report') NOT NULL,
  from_status VARCHAR(30) NULL,
  to_status VARCHAR(30) NOT NULL,
  version_no SMALLINT UNSIGNED NULL,
  user_id INT UNSIGNED NULL,
  note VARCHAR(1000) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_innovation_status_logs_media (media_id, id),
  CONSTRAINT fk_innovation_status_logs_media FOREIGN KEY (media_id) REFERENCES innovation_media (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ลงนาม 4 ลำดับใน PDF (งานวิจัย คู่มือ รายงานการใช้สื่อ): ตำแหน่งลายเซ็น ประวัติการลงนาม เลขที่เอกสารและ QR Code
-- ภาพลายเซ็นของผู้ใช้ (ไฟล์อยู่ใน storage/signatures นอก public ระบบอ่านเฉพาะตอนประทับ)
CREATE TABLE IF NOT EXISTS user_signatures (
  user_id INT UNSIGNED NOT NULL,
  storage_path VARCHAR(200) NOT NULL,
  checksum_sha256 CHAR(64) NOT NULL,
  width SMALLINT UNSIGNED NOT NULL,
  height SMALLINT UNSIGNED NOT NULL,
  source ENUM('draw','upload') NOT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  CONSTRAINT fk_user_signatures_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ตำแหน่งกรอบลายเซ็นของแต่ละลำดับ ต่อไฟล์ต้นฉบับ (สัดส่วนของหน้าจากมุมซ้ายบน)
CREATE TABLE IF NOT EXISTS research_sign_boxes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  doc_type ENUM('research','manual','report') NOT NULL,
  doc_id INT UNSIGNED NOT NULL,
  version_id INT UNSIGNED NOT NULL,
  sign_order TINYINT UNSIGNED NOT NULL,
  page SMALLINT UNSIGNED NOT NULL,
  x DECIMAL(6,5) NOT NULL,
  y DECIMAL(6,5) NOT NULL,
  w DECIMAL(6,5) NOT NULL,
  h DECIMAL(6,5) NOT NULL,
  updated_by INT UNSIGNED DEFAULT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_research_sign_boxes (doc_type, doc_id, version_id, sign_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ประวัติการลงนาม: ไฟล์ที่ลงนามแล้วของแต่ละลำดับเป็นเวอร์ชันใหม่ (ไฟล์ต้นฉบับเก็บไว้เสมอ)
CREATE TABLE IF NOT EXISTS research_signatures (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  doc_type ENUM('research','manual','report') NOT NULL,
  doc_id INT UNSIGNED NOT NULL,
  version_id INT UNSIGNED NOT NULL,
  version_no SMALLINT UNSIGNED NOT NULL,
  sign_order TINYINT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  signer_name VARCHAR(200) NOT NULL,
  signer_position VARCHAR(200) NOT NULL,
  signed_at DATETIME NOT NULL,
  storage_path VARCHAR(300) NOT NULL,
  checksum_sha256 CHAR(64) NOT NULL,
  size_bytes INT UNSIGNED NOT NULL,
  ip_address VARCHAR(45) DEFAULT NULL,
  revoked_at DATETIME DEFAULT NULL,
  revoked_by INT UNSIGNED DEFAULT NULL,
  revoke_reason VARCHAR(500) DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_research_signatures_doc (doc_type, doc_id, revoked_at),
  KEY idx_research_signatures_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- เอกสารที่ลงนามครบ 4 ลำดับ: เลขที่เอกสาร + โทเคนตรวจสอบ (QR Code)
CREATE TABLE IF NOT EXISTS research_documents (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  doc_type ENUM('research','manual','report') NOT NULL,
  doc_id INT UNSIGNED NOT NULL,
  version_id INT UNSIGNED NOT NULL,
  signature_id INT UNSIGNED NOT NULL,
  doc_no VARCHAR(40) NOT NULL,
  verify_token CHAR(32) NOT NULL,
  title VARCHAR(300) NOT NULL,
  owner_name VARCHAR(200) NOT NULL,
  checksum_sha256 CHAR(64) NOT NULL,
  approved_at DATETIME NOT NULL,
  revoked_at DATETIME DEFAULT NULL,
  revoked_by INT UNSIGNED DEFAULT NULL,
  revoke_reason VARCHAR(500) DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_research_documents_no (doc_no),
  UNIQUE KEY uq_research_documents_token (verify_token),
  KEY idx_research_documents_doc (doc_type, doc_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- กันแจ้งเตือนซ้ำต่อสื่อ (plan_end, d7, d3, d1, overdue)
CREATE TABLE IF NOT EXISTS innovation_alerts (
  media_id INT UNSIGNED NOT NULL,
  alert_key VARCHAR(20) NOT NULL,
  sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (media_id, alert_key),
  CONSTRAINT fk_innovation_alerts_media FOREIGN KEY (media_id) REFERENCES innovation_media (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== แจ้งเตือนผ่าน Telegram (เชื่อมบัญชีจากหน้าโปรไฟล์) =====
-- บัญชี Telegram ที่เชื่อมแล้ว (1 ผู้ใช้ : 1 แชต)
CREATE TABLE IF NOT EXISTS user_telegram (
  user_id INT UNSIGNED NOT NULL,
  chat_id BIGINT NOT NULL,
  tg_username VARCHAR(64) NULL,
  tg_name VARCHAR(128) NULL,
  is_enabled TINYINT(1) NOT NULL DEFAULT 1,
  linked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_user_telegram_chat (chat_id),
  CONSTRAINT fk_user_telegram_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- รหัสเชื่อมบัญชีแบบใช้ครั้งเดียว (เก็บเฉพาะ hash, หมดอายุ 15 นาที)
CREATE TABLE IF NOT EXISTS telegram_link_codes (
  user_id INT UNSIGNED NOT NULL,
  code_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_telegram_link_code (code_hash),
  CONSTRAINT fk_telegram_link_codes_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- คิวข้อความ: บันทึกพร้อมการแจ้งเตือน แล้วส่งหลังตอบหน้าเว็บ / tools/telegram_worker.php ส่งซ้ำที่ค้าง
CREATE TABLE IF NOT EXISTS telegram_outbox (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  chat_id BIGINT NOT NULL,
  body TEXT NOT NULL,
  status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  last_error VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sent_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_telegram_outbox_status (status, id),
  CONSTRAINT fk_telegram_outbox_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



-- บริการกลาง: QR Code (ดู migrations/2026_12_16_qrcode_phase2.sql)
CREATE TABLE IF NOT EXISTS qr_codes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(150) NOT NULL,
  description VARCHAR(1000) NULL,
  mode ENUM('static','dynamic') NOT NULL DEFAULT 'static',
  short_code VARCHAR(16) NULL COMMENT 'รหัสใน URL กลาง (เฉพาะ dynamic)',
  qr_type VARCHAR(20) NOT NULL,
  qr_content TEXT NOT NULL COMMENT 'ข้อมูลใน QR (เข้ารหัส)',
  form_data TEXT NOT NULL COMMENT 'ค่าที่กรอกในฟอร์ม JSON (เข้ารหัส) ใช้แก้ไข',
  destination VARCHAR(255) NOT NULL DEFAULT '' COMMENT 'สรุปปลายทาง ไม่มีข้อมูลลับ',
  qr_format ENUM('png','svg','pdf') NOT NULL DEFAULT 'png' COMMENT 'รูปแบบไฟล์ที่ใช้ล่าสุด',
  qr_color CHAR(7) NOT NULL DEFAULT '#000000',
  background_color CHAR(7) NULL COMMENT 'NULL = โปร่งใส',
  style JSON NOT NULL COMMENT 'รูปแบบจุด/มุม/ขอบ/ขนาดโลโก้',
  logo_path VARCHAR(255) NULL COMMENT 'พาธใน storage/qrcode/saved/',
  error_correction ENUM('L','M','Q','H') NOT NULL DEFAULT 'M',
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  scan_count INT UNSIGNED NOT NULL DEFAULT 0,
  last_scanned_at DATETIME NULL,
  created_by INT UNSIGNED NULL,
  updated_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_qr_codes_short_code (short_code),
  KEY idx_qr_codes_mode (mode, status),
  KEY idx_qr_codes_owner (created_by, status, id),
  KEY idx_qr_codes_type (qr_type, status),
  KEY idx_qr_codes_created (created_at),
  CONSTRAINT fk_qr_codes_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_qr_codes_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- QR Code ระยะที่ 3: ประวัติการสแกน Dynamic QR (ไม่เก็บ IP จริง)
CREATE TABLE IF NOT EXISTS qr_scan_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  qr_code_id INT UNSIGNED NOT NULL,
  scanned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  device ENUM('mobile','tablet','desktop','other') NOT NULL DEFAULT 'other',
  os VARCHAR(20) NOT NULL DEFAULT '',
  browser VARCHAR(20) NOT NULL DEFAULT '',
  user_agent VARCHAR(255) NULL,
  visitor_hash CHAR(16) NOT NULL COMMENT 'HMAC(IP+UA+วันที่) ไม่ใช่ IP',
  PRIMARY KEY (id),
  KEY idx_qr_scan_logs_qr (qr_code_id, scanned_at),
  KEY idx_qr_scan_logs_time (scanned_at),
  CONSTRAINT fk_qr_scan_logs_qr FOREIGN KEY (qr_code_id) REFERENCES qr_codes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- เผยแพร่งานวิจัยและพัฒนานวัตกรรมสู่สาธารณะ
CREATE TABLE IF NOT EXISTS research_publications (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  doc_type ENUM('research', 'innovation') NOT NULL,
  doc_id INT UNSIGNED NOT NULL,
  status ENUM('draft', 'requested', 'published', 'rejected', 'withdrawn') NOT NULL DEFAULT 'draft',
  title_en VARCHAR(300) DEFAULT NULL,
  abstract_th TEXT DEFAULT NULL,
  abstract_en TEXT DEFAULT NULL,
  keywords VARCHAR(500) DEFAULT NULL,
  objectives TEXT DEFAULT NULL,
  summary_plain TEXT DEFAULT NULL COMMENT 'สรุปผลการวิจัยภาษาเข้าใจง่าย',
  licence VARCHAR(20) NOT NULL DEFAULT 'cc-by-nc-nd',
  public_pdf_path VARCHAR(300) DEFAULT NULL COMMENT 'ไฟล์ฉบับเผยแพร่ (ตัดข้อมูลส่วนบุคคลแล้ว) ถ้าไม่มี ใช้ไฟล์ฉบับสมบูรณ์',
  public_pdf_name VARCHAR(255) DEFAULT NULL,
  public_pdf_size INT UNSIGNED DEFAULT NULL,
  public_pdf_checksum CHAR(64) DEFAULT NULL,
  cover_path VARCHAR(300) DEFAULT NULL,
  cover_alt VARCHAR(300) DEFAULT NULL,
  video_url VARCHAR(300) DEFAULT NULL COMMENT 'YouTube เท่านั้น',
  is_featured TINYINT(1) NOT NULL DEFAULT 0,
  award_text VARCHAR(300) DEFAULT NULL,
  pdpa_confirmed_at DATETIME DEFAULT NULL,
  pdpa_confirmed_by INT UNSIGNED DEFAULT NULL,
  requested_at DATETIME DEFAULT NULL,
  requested_by INT UNSIGNED DEFAULT NULL,
  decided_at DATETIME DEFAULT NULL,
  decided_by INT UNSIGNED DEFAULT NULL,
  decision_note VARCHAR(1000) DEFAULT NULL,
  published_at DATETIME DEFAULT NULL COMMENT 'อนุมัติเผยแพร่ครั้งล่าสุด',
  view_count INT UNSIGNED NOT NULL DEFAULT 0,
  download_count INT UNSIGNED NOT NULL DEFAULT 0,
  created_by INT UNSIGNED DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_research_publications_doc (doc_type, doc_id),
  KEY idx_research_publications_status (status, published_at),
  KEY idx_research_publications_featured (is_featured, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ภาพประกอบ / อินโฟกราฟิก (เข้ารหัสภาพใหม่ด้วย GD ตัด EXIF/GPS ออก)
CREATE TABLE IF NOT EXISTS research_publication_media (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  publication_id INT UNSIGNED NOT NULL,
  kind ENUM('image', 'infographic') NOT NULL DEFAULT 'image',
  storage_path VARCHAR(300) NOT NULL,
  mime_type VARCHAR(50) NOT NULL,
  width SMALLINT UNSIGNED NOT NULL,
  height SMALLINT UNSIGNED NOT NULL,
  alt_text VARCHAR(300) NOT NULL,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  uploaded_by INT UNSIGNED DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_research_publication_media_pub (publication_id, sort_order),
  CONSTRAINT fk_research_publication_media_pub FOREIGN KEY (publication_id) REFERENCES research_publications (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- นับผู้เข้าชม/ดาวน์โหลดไม่ซ้ำรายวัน (ไม่เก็บ IP: visitor_hash = HMAC รายวัน) ลบแถวเก่ากว่า 2 วันอัตโนมัติ
CREATE TABLE IF NOT EXISTS research_publication_hits (
  publication_id INT UNSIGNED NOT NULL,
  kind ENUM('view', 'download') NOT NULL,
  hit_date DATE NOT NULL,
  visitor_hash CHAR(64) NOT NULL,
  PRIMARY KEY (publication_id, kind, hit_date, visitor_hash),
  KEY idx_research_publication_hits_date (hit_date),
  CONSTRAINT fk_research_publication_hits_pub FOREIGN KEY (publication_id) REFERENCES research_publications (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ติดต่อผู้วิจัย / ข้อเสนอแนะจากสาธารณะ (อีเมลผู้ส่งเข้ารหัส · ไม่เปิดเผยอีเมลผู้วิจัย)
CREATE TABLE IF NOT EXISTS research_publication_messages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  publication_id INT UNSIGNED NOT NULL,
  sender_name VARCHAR(150) NOT NULL,
  sender_email_enc TEXT NOT NULL,
  sender_org VARCHAR(200) DEFAULT NULL,
  message TEXT NOT NULL,
  visitor_hash CHAR(64) NOT NULL,
  read_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_research_publication_messages_pub (publication_id, created_at),
  KEY idx_research_publication_messages_visitor (visitor_hash, created_at),
  CONSTRAINT fk_research_publication_messages_pub FOREIGN KEY (publication_id) REFERENCES research_publications (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


SET FOREIGN_KEY_CHECKS = 1;
-- ================================================================ Phase 6: ฝ่ายบริหารงบประมาณ — รายงานผลการเข้ารับบริการ (ปว.)
-- (ดู migrations/2026_12_21_budget_service_reports.sql)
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
  doc_no VARCHAR(40) NULL COMMENT 'เลขที่เอกสาร (ลงนามครบ 4 ลำดับ)',
  verify_token CHAR(32) NULL COMMENT 'โทเคนตรวจสอบฉบับจริง (QR Code)',
  signed_file_id BIGINT UNSIGNED NULL COMMENT 'ไฟล์ฉบับสมบูรณ์ (files.id)',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  deleted_by INT UNSIGNED NULL COMMENT 'ผู้ดูแลที่ลบ',
  delete_reason VARCHAR(500) NULL,
  active_slot TINYINT UNSIGNED AS (IF(deleted_at IS NULL, 1, NULL)) PERSISTENT,
  UNIQUE KEY uq_bsr_reports_active (assignment_id, active_slot),
  UNIQUE KEY uq_bsr_reports_doc_no (doc_no),
  UNIQUE KEY uq_bsr_reports_verify (verify_token),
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
  CONSTRAINT fk_bsr_reports_approver FOREIGN KEY (approved_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_bsr_reports_signed_file FOREIGN KEY (signed_file_id) REFERENCES files (id) ON DELETE RESTRICT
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
ALTER TABLE budget_service_reports
  ADD CONSTRAINT fk_bsr_reports_current_file FOREIGN KEY (current_file_id) REFERENCES budget_service_report_files (id) ON DELETE RESTRICT;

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


-- ================================================================ Phase 6.9: ปว. ลงนามอิเล็กทรอนิกส์ใน PDF 4 ลำดับ (ดู migrations/2026_12_22_budget_service_report_signing.sql)
-- ---------------------------------------------------------------- 1. ตำแหน่งกรอบลายเซ็นของไฟล์แต่ละเวอร์ชัน
-- ค่าเริ่มต้นมาจาก setting budget.service_reports.sign_boxes (ผู้ดูแลกำหนด) · ครูปรับได้ก่อนลงนามลำดับ 1 · ผู้ตรวจปรับเฉพาะกรอบของตนก่อนลงนาม
-- ตำแหน่งเป็นสัดส่วนของหน้าที่แสดง (0-1 จากมุมซ้ายบน หลังหมุนตาม /Rotate) เหมือนงานวิจัย
CREATE TABLE IF NOT EXISTS budget_service_report_sign_boxes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  report_file_id INT UNSIGNED NOT NULL COMMENT 'ไฟล์ต้นฉบับที่ครูอัปโหลด (budget_service_report_files.id)',
  sign_order TINYINT UNSIGNED NOT NULL COMMENT '1 ครู · 2 หัวหน้างานศูนย์ข้อมูลฯ · 3 หัวหน้าฝ่ายงบประมาณ · 4 รองผู้อำนวยการ',
  page SMALLINT UNSIGNED NOT NULL COMMENT 'เลขหน้า เริ่มที่ 1',
  x DECIMAL(6,5) NOT NULL,
  y DECIMAL(6,5) NOT NULL,
  w DECIMAL(6,5) NOT NULL,
  h DECIMAL(6,5) NOT NULL,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_bsr_sign_boxes (report_file_id, sign_order),
  CONSTRAINT chk_bsr_sign_boxes_order CHECK (sign_order BETWEEN 1 AND 4),
  extras JSON NULL COMMENT 'กรอบข้อความเพิ่มเติม name/position/date (NULL = ยังไม่เคยเลือก)',
  CONSTRAINT chk_bsr_sign_boxes_page CHECK (page >= 1),
  CONSTRAINT chk_bsr_sign_boxes_area CHECK (x >= 0 AND y >= 0 AND w > 0 AND h > 0 AND x + w <= 1.00001 AND y + h <= 1.00001),
  CONSTRAINT fk_bsr_sign_boxes_file FOREIGN KEY (report_file_id) REFERENCES budget_service_report_files (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bsr_sign_boxes_user FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='ปว.: ตำแหน่งกรอบลายเซ็น 4 ลำดับ';

-- ---------------------------------------------------------------- 2. ประวัติการลงนาม (ห้ามลบ · ส่งกลับแก้ไข = ยกเลิกด้วย revoked_at)
-- แต่ละลำดับประทับต่อจากไฟล์ของลำดับก่อนหน้า ได้ไฟล์ใหม่ (signed_file_id) · ลำดับ 4 = ฉบับสมบูรณ์ (เลขที่เอกสาร + QR)
-- active_slot: ลายเซ็นที่ยังใช้งานได้มีได้ 1 แถวต่อไฟล์ต้นฉบับต่อลำดับ (กันลงนามซ้ำ)
CREATE TABLE IF NOT EXISTS budget_service_report_signatures (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  report_id INT UNSIGNED NOT NULL,
  report_file_id INT UNSIGNED NOT NULL COMMENT 'ไฟล์ต้นฉบับที่ลงนาม',
  cycle_no SMALLINT UNSIGNED NOT NULL COMMENT 'รอบการส่ง/ตรวจ (budget_service_reports.cycle_no)',
  sign_order TINYINT UNSIGNED NOT NULL,
  review_id INT UNSIGNED NULL COMMENT 'ผลการตรวจ "ผ่าน" ที่ลงนามพร้อมกัน (ลำดับ 2-4) · ลำดับ 1 = NULL',
  user_id INT UNSIGNED NOT NULL,
  signer_name VARCHAR(255) NOT NULL COMMENT 'ชื่อ-สกุล ณ วันที่ลงนาม',
  signer_position VARCHAR(255) NOT NULL COMMENT 'ตำแหน่ง/ฐานะผู้ลงนาม ณ วันที่ลงนาม',
  via_delegation TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = ลงนามด้วยสิทธิ์ที่ได้รับมอบหมายแทน',
  signed_file_id BIGINT UNSIGNED NOT NULL COMMENT 'ไฟล์ที่ลงนามแล้ว (files.id บน Google Shared Drive)',
  checksum_sha256 CHAR(64) NOT NULL,
  size_bytes INT UNSIGNED NOT NULL,
  ip_address VARCHAR(45) NULL,
  signed_at DATETIME NOT NULL,
  revoked_at DATETIME NULL,
  revoked_by INT UNSIGNED NULL,
  revoke_reason VARCHAR(500) NULL,
  active_slot TINYINT UNSIGNED AS (IF(revoked_at IS NULL, 1, NULL)) PERSISTENT,
  UNIQUE KEY uq_bsr_signatures_active (report_file_id, sign_order, active_slot),
  UNIQUE KEY uq_bsr_signatures_file (signed_file_id),
  KEY idx_bsr_signatures_report (report_id, revoked_at, sign_order),
  KEY idx_bsr_signatures_user (user_id, signed_at),
  CONSTRAINT chk_bsr_signatures_order CHECK (sign_order BETWEEN 1 AND 4),
  CONSTRAINT chk_bsr_signatures_review CHECK (sign_order = 1 OR review_id IS NOT NULL),
  CONSTRAINT chk_bsr_signatures_revoke CHECK (revoked_at IS NULL OR CHAR_LENGTH(TRIM(COALESCE(revoke_reason, ''))) > 0),
  CONSTRAINT fk_bsr_signatures_report FOREIGN KEY (report_id) REFERENCES budget_service_reports (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bsr_signatures_source FOREIGN KEY (report_file_id) REFERENCES budget_service_report_files (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bsr_signatures_review FOREIGN KEY (review_id) REFERENCES budget_service_report_reviews (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bsr_signatures_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bsr_signatures_signed FOREIGN KEY (signed_file_id) REFERENCES files (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bsr_signatures_revoker FOREIGN KEY (revoked_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='ปว.: ประวัติการลงนามอิเล็กทรอนิกส์';
