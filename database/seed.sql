-- Smart Phayao SEC Platform : Seed (Phase 1)  รันซ้ำได้ (idempotent)
SET NAMES utf8mb4;
START TRANSACTION;

-- ---------- โครงสร้างองค์กร ----------
INSERT INTO departments (id, parent_id, code, name_th, name_en, type, sort_order) VALUES
(1, NULL, 'DIRECTOR',     'สำนักงานผู้อำนวยการ', 'Director Office',   'administration', 1),
(2, 1,    'ACADEMIC',     'ฝ่ายบริหารวิชาการ',    'Academic Affairs',  'division',       2),
(3, 1,    'BUDGET',       'ฝ่ายบริหารงบประมาณ',   'Budget Affairs',    'division',       3),
(4, 1,    'PERSONNEL',    'ฝ่ายบริหารงานบุคคล',   'Personnel Affairs', 'division',       4),
(5, 1,    'GENERAL',      'ฝ่ายบริหารทั่วไป',      'General Affairs',   'division',       5),
(6, 1,    'SERVICE_UNIT', 'งานหน่วยบริการ',        'Service Units',     'service_unit',   6)
ON DUPLICATE KEY UPDATE name_th = VALUES(name_th), type = VALUES(type);

-- ---------- Roles ----------
INSERT INTO roles (id, code, name_th, description, level, is_system) VALUES
(1, 'super_admin',       'ผู้ดูแลระบบสูงสุด',   'สิทธิ์ทั้งหมด (บังคับ 2FA)',      1, 1),
(2, 'admin',             'ผู้ดูแลระบบ',         'จัดการผู้ใช้และตั้งค่าระบบ',       2, 1),
(3, 'director',          'ผู้อำนวยการ',          'ดูภาพรวมทั้งองค์กร',              3, 1),
(4, 'deputy_director',   'รองผู้อำนวยการ',       'กำกับดูแลฝ่ายที่รับผิดชอบ',        4, 1),
(5, 'department_head',   'หัวหน้าฝ่าย/งาน',      'ดูแลบุคลากรภายในฝ่าย',            5, 1),
(6, 'service_unit_head', 'หัวหน้าหน่วยบริการ',   'ดูแลบุคลากรในหน่วยบริการ',         6, 1),
(7, 'teacher',           'ครู',                  'ผู้ใช้งานทั่วไป (ครู)',             7, 1),
(8, 'staff',             'บุคลากร/เจ้าหน้าที่',  'ผู้ใช้งานทั่วไป',                  8, 1),
(9, 'student_registrar', 'เจ้าหน้าที่งานทะเบียนนักเรียน', 'ครูที่ได้รับมอบหมายงานทะเบียนนักเรียน: เพิ่ม ลบ แก้ไขข้อมูลนักเรียนได้ทั้งหมด', 7, 1)
ON DUPLICATE KEY UPDATE name_th = VALUES(name_th), description = VALUES(description);

-- ---------- Permissions (module.resource.action_scope) ----------
INSERT INTO permissions (code, module, resource, action, scope, description) VALUES
('core.dashboard.view',            'core', 'dashboard',     'view',   'none',         'ดูแดชบอร์ด'),
('core.users.read_own',            'core', 'users',         'read',   'own',          'ดูบัญชีของตนเอง'),
('core.users.read_department',     'core', 'users',         'read',   'department',   'ดูบัญชีผู้ใช้ในฝ่าย'),
('core.users.read_service_unit',   'core', 'users',         'read',   'service_unit', 'ดูบัญชีผู้ใช้ในหน่วยบริการ'),
('core.users.read_all',            'core', 'users',         'read',   'all',          'ดูบัญชีผู้ใช้ทั้งหมด'),
('core.users.create_all',          'core', 'users',         'create', 'all',          'สร้างบัญชีผู้ใช้'),
('core.users.update_own',          'core', 'users',         'update', 'own',          'แก้ไขบัญชีตนเอง'),
('core.users.update_department',   'core', 'users',         'update', 'department',   'แก้ไขบัญชีผู้ใช้ในฝ่าย'),
('core.users.update_all',          'core', 'users',         'update', 'all',          'แก้ไขบัญชีผู้ใช้ทั้งหมด'),
('core.users.delete_all',          'core', 'users',         'delete', 'all',          'ระงับ/ลบบัญชีผู้ใช้'),
('core.employees.read_own',        'core', 'employees',     'read',   'own',          'ดูข้อมูลบุคลากรของตนเอง'),
('core.employees.read_department', 'core', 'employees',     'read',   'department',   'ดูข้อมูลบุคลากรในฝ่าย'),
('core.employees.read_service_unit','core','employees',     'read',   'service_unit', 'ดูข้อมูลบุคลากรในหน่วยบริการ'),
('core.employees.read_all',        'core', 'employees',     'read',   'all',          'ดูข้อมูลบุคลากรทั้งหมด'),
('core.employees.update_all',      'core', 'employees',     'update', 'all',          'แก้ไขข้อมูลบุคลากร'),
('core.employees.update_own',      'core', 'employees',     'update', 'own',          'แก้ไขข้อมูลส่วนบุคคลของตนเอง'),
('core.employees.create_all',      'core', 'employees',     'create', 'all',          'เพิ่มข้อมูลบุคลากร'),
('core.employees.update_department','core','employees',     'update', 'department',   'แก้ไขข้อมูลบุคลากรในฝ่าย'),
('core.employees.delete_all',      'core', 'employees',     'delete', 'all',          'ลบข้อมูลบุคลากร'),
('core.employees.import_all',      'core', 'employees',     'import', 'all',          'นำเข้าข้อมูลบุคลากรจากไฟล์ CSV'),
('core.employees.read_sensitive_all','core','employees',    'read_sensitive', 'all',  'ดูเลขประจำตัวประชาชนเต็ม (บันทึก Audit)'),
('core.roles.read_all',            'core', 'roles',         'read',   'all',          'ดูบทบาท'),
('core.roles.update_all',          'core', 'roles',         'update', 'all',          'จัดการบทบาท'),
('core.permissions.assign_all',    'core', 'permissions',   'assign', 'all',          'กำหนดสิทธิ์รายบุคคล'),
('core.departments.read_all',      'core', 'departments',   'read',   'all',          'ดูโครงสร้างองค์กร'),
('core.departments.update_all',    'core', 'departments',   'update', 'all',          'จัดการโครงสร้างองค์กร'),
('core.audit.read_all',            'core', 'audit',         'read',   'all',          'ดูประวัติการใช้งานระบบทั้งหมด'),
('core.settings.manage',           'core', 'settings',      'manage', 'none',         'จัดการตั้งค่าระบบ'),
('core.sessions.read_all',         'core', 'sessions',      'read',   'all',          'ดูเซสชันการใช้งานทั้งหมด'),
('core.sessions.manage_all',       'core', 'sessions',      'manage', 'all',          'จัดการและยุติเซสชันผู้อื่น'),
('core.files.read_own',            'core', 'files',         'read',   'own',          'ดูไฟล์ของตนเอง'),
('core.files.read_department',     'core', 'files',         'read',   'department',   'ดูไฟล์ในฝ่าย'),
('core.files.read_all',            'core', 'files',         'read',   'all',          'ดูไฟล์ทั้งหมด'),
('core.files.upload_own',          'core', 'files',         'upload', 'own',          'อัปโหลดไฟล์'),
('core.notifications.read_own',    'core', 'notifications', 'read',   'own',          'ดูการแจ้งเตือนของตนเอง'),
('core.calendar.read_all',         'core', 'calendar',      'read',   'all',          'ดูปฏิทินกลาง'),
('core.calendar.create_department','core', 'calendar',      'create', 'department',   'สร้างกิจกรรมระดับฝ่าย'),
('core.calendar.create_all',       'core', 'calendar',      'create', 'all',          'สร้างกิจกรรมระดับองค์กร'),
('core.service_rooms.read_all',    'core', 'service_rooms', 'read',   'all',          'ดูข้อมูลห้องบริการ'),
('core.service_rooms.manage_all',  'core', 'service_rooms', 'manage', 'all',          'เพิ่ม/แก้ไข/ลบข้อมูลห้องบริการ'),
('core.files.delete_all',          'core', 'files',         'delete', 'all',          'ลบไฟล์ของผู้อื่น'),
('core.pdpa.request_own',          'core', 'pdpa',          'request','own',          'ยื่นคำขอใช้สิทธิ์ PDPA ของตนเอง'),
('core.pdpa.manage_all',           'core', 'pdpa',          'manage', 'all',          'จัดการคำขอใช้สิทธิ์ PDPA (DPO)'),
('core.reports.view_all',          'core', 'reports',       'view',   'all',          'ดู/ส่งออกรายงานภาพรวมทั้งหน่วยงาน'),
('core.reports.view_department',   'core', 'reports',       'view',   'department',   'ดู/ส่งออกรายงานภาพรวมเฉพาะฝ่ายที่สังกัด')
ON DUPLICATE KEY UPDATE description = VALUES(description);

-- ---------- Role → Permission ----------
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p WHERE r.code = 'super_admin';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code = 'admin' AND p.code NOT IN ('core.roles.update_all', 'core.permissions.assign_all');

-- สิทธิ์พื้นฐานของทุกคน
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN (
  'core.dashboard.view','core.users.read_own','core.users.update_own','core.employees.read_own','core.employees.update_own',
  'core.files.read_own','core.files.upload_own','core.notifications.read_own','core.calendar.read_all',
  'core.service_rooms.read_all','core.pdpa.request_own')
WHERE r.code IN ('director','deputy_director','department_head','service_unit_head','teacher','staff','student_registrar');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN (
  'core.users.read_all','core.employees.read_all','core.departments.read_all',
  'core.files.read_all','core.calendar.create_all','core.reports.view_all')
WHERE r.code IN ('director','deputy_director');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code = 'core.audit.read_all'
WHERE r.code = 'director';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN (
  'core.users.read_department','core.employees.read_department','core.departments.read_all',
  'core.files.read_department','core.calendar.create_department','core.reports.view_department')
WHERE r.code = 'department_head';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN (
  'core.users.read_service_unit','core.employees.read_service_unit','core.calendar.create_department','core.reports.view_department')
WHERE r.code = 'service_unit_head';

-- ---------- Super Admin ----------
INSERT INTO employees (id, employee_code, title_name, first_name, last_name, position, employment_type, department_id)
VALUES (1, 'SYS-0001', '', 'ผู้ดูแลระบบ', 'สูงสุด', 'ผู้ดูแลระบบ', 'other', 1)
ON DUPLICATE KEY UPDATE first_name = VALUES(first_name);

-- password_hash เป็น placeholder ซึ่ง login ไม่ได้จนกว่าจะรัน:
--   php tools/set_password.php superadmin "SuperAdmin@123"
-- (tool จะพิมพ์ Hash ออกมา สามารถนำมาแทนค่า placeholder ด้านล่างเพื่อฝังใน seed ได้)
INSERT INTO users (id, employee_id, username, email, password_hash, status, must_change_password)
VALUES (1, 1, 'superadmin', 'superadmin@smartsec.local', '!SET_WITH_TOOLS_SET_PASSWORD!', 'active', 1)
ON DUPLICATE KEY UPDATE username = VALUES(username);

INSERT IGNORE INTO user_roles (user_id, role_id) VALUES (1, 1);
INSERT IGNORE INTO user_departments (user_id, department_id, is_primary) VALUES (1, 1, 1);

-- ---------- DEMO users สำหรับทดสอบ RBAC/IDOR (ลบก่อนขึ้น Production) ----------
INSERT INTO employees (id, employee_code, title_name, first_name, last_name, position, employment_type, department_id) VALUES
(2, 'T-0001', 'นาย', 'หัวหน้า', 'วิชาการ', 'ครู ชำนาญการพิเศษ', 'civil_servant', 2),
(3, 'T-0002', 'นางสาว', 'ครูทดสอบ', 'ใจดี', 'ครู', 'civil_servant', 2)
ON DUPLICATE KEY UPDATE first_name = VALUES(first_name);

INSERT INTO users (id, employee_id, username, email, password_hash, status, must_change_password) VALUES
(2, 2, 'head01',    NULL, '!SET_WITH_TOOLS_SET_PASSWORD!', 'active', 1),
(3, 3, 'teacher01', NULL, '!SET_WITH_TOOLS_SET_PASSWORD!', 'active', 1)
ON DUPLICATE KEY UPDATE username = VALUES(username);

INSERT IGNORE INTO user_roles (user_id, role_id) VALUES (2, 5), (3, 7);
INSERT IGNORE INTO user_departments (user_id, department_id, is_primary, is_head) VALUES (2, 2, 1, 1), (3, 2, 1, 0);

-- ---------- Settings ----------
INSERT INTO settings (setting_group, setting_key, setting_value, value_type, description, is_public) VALUES
('general',  'org.name',         'ศูนย์การศึกษาพิเศษ ประจำจังหวัดพะเยา', 'string', 'ชื่อหน่วยงาน', 1),
('general',  'org.short_name',   'Smart Phayao SEC',                     'string', 'ชื่อย่อ', 1),
('general',  'maintenance_mode', '0',                                    'bool',   'โหมดปิดปรับปรุง', 0),
('general',  'academic_year.start_date', '2026-05-16',                  'string', 'วันที่เริ่มต้นปีการศึกษา', 0),
('general',  'academic_year.end_date',   '2027-05-15',                  'string', 'วันที่สิ้นสุดปีการศึกษา', 0),
('security', 'force_2fa_roles',  '["super_admin"]',                      'json',   'Role ที่บังคับ 2FA', 0),
('personnel', 'personnel.code_prefix', 'T-', 'string', 'คำนำหน้ารหัสบุคลากรอัตโนมัติ (A-Z 0-9 _ . -)', 0),
('personnel', 'personnel.code_digits', '4', 'int', 'จำนวนหลักของเลขลำดับรหัสบุคลากร (3-8)', 0)
ON DUPLICATE KEY UPDATE description = VALUES(description);

-- ---------- ปีการศึกษา / ปีงบประมาณ / รอบประเมิน ----------
INSERT INTO academic_years (id, year_be, name, start_date, end_date, is_current) VALUES
(1, 2568, 'ปีการศึกษา 2568', '2025-05-16', '2026-05-15', 0),
(2, 2569, 'ปีการศึกษา 2569', '2026-05-16', '2027-05-15', 1)
ON DUPLICATE KEY UPDATE is_current = VALUES(is_current);

INSERT INTO fiscal_years (id, year_be, name, start_date, end_date, is_current) VALUES
(1, 2569, 'ปีงบประมาณ 2569', '2025-10-01', '2026-09-30', 0),
(2, 2570, 'ปีงบประมาณ 2570', '2026-10-01', '2027-09-30', 1)
ON DUPLICATE KEY UPDATE is_current = VALUES(is_current);

INSERT INTO evaluation_periods (academic_year_id, fiscal_year_id, code, name, round, start_date, end_date, is_current) VALUES
(2, 2, 'FY2570-R1', 'รอบที่ 1 (1 ต.ค. 2569 - 31 มี.ค. 2570)', 1, '2026-10-01', '2027-03-31', 1),
(2, 2, 'FY2570-R2', 'รอบที่ 2 (1 เม.ย. 2570 - 30 ก.ย. 2570)', 2, '2027-04-01', '2027-09-30', 0)
ON DUPLICATE KEY UPDATE is_current = VALUES(is_current);

COMMIT;

-- ================================================================ Phase 5A: Academic Module (ทะเบียนนักเรียน)
-- ---------------------------------------------------------------- หน่วยบริการ (ฝ่ายย่อยภายใต้งานหน่วยบริการ)
INSERT IGNORE INTO departments (parent_id, code, name_th, type, sort_order)
SELECT p.id, v.code, v.name_th, 'unit', v.sort_order
FROM departments p
JOIN (
  SELECT 'SU_CHUN' AS code, 'หน่วยบริการจุน' AS name_th, 61 AS sort_order UNION ALL
  SELECT 'SU_DOKKHAMTAI', 'หน่วยบริการดอกคำใต้', 62 UNION ALL
  SELECT 'SU_PONG', 'หน่วยบริการปง', 63 UNION ALL
  SELECT 'SU_PHUKAMYAO', 'หน่วยบริการภูกามยาว', 64 UNION ALL
  SELECT 'SU_PHUSANG', 'หน่วยบริการภูซาง', 65 UNION ALL
  SELECT 'SU_CHIANGKHAM', 'หน่วยบริการเชียงคำ', 66 UNION ALL
  SELECT 'SU_CHIANGMUAN', 'หน่วยบริการเชียงม่วน', 67 UNION ALL
  SELECT 'SU_MAECHAI', 'หน่วยบริการแม่ใจ', 68
) v
WHERE p.code = 'SERVICE_UNIT';

-- ---------------------------------------------------------------- ชื่อระบบ (ตั้งค่าระบบ > ชื่อระบบ)
INSERT INTO settings (setting_group, setting_key, setting_value, value_type, description, is_public) VALUES
('branding', 'app.name',       'Smart Phayao SEC Platform',          'string', 'ชื่อระบบ (เต็ม): แท็บเบราว์เซอร์ หน้าเข้าสู่ระบบ อีเมล แอปยืนยันตัวตน ท้ายกระดาษรายงาน', 1),
('branding', 'app.brand_main', 'Smart Phayao SEC',                   'string', 'ชื่อระบบบรรทัดหลัก: โลโก้เมนูด้านข้าง แถบบน หน้าแรก', 1),
('branding', 'app.brand_sub',  'Platform',                           'string', 'ชื่อระบบบรรทัดรอง (ใต้ชื่อหลัก)', 1),
('branding', 'app.short_name', 'Smart SEC',                          'string', 'ชื่อย่อ: แถบบนบนมือถือ', 1),
('branding', 'app.tagline',    'ระบบสารสนเทศเพื่อการบริหารจัดการ', 'string', 'คำอธิบายระบบ: หน้าแรกสาธารณะ', 1),
('branding', 'app.logo',       '',                                   'string', 'โลโก้ระบบ (ชื่อไฟล์ใน public/uploads/branding ว่าง = ไอคอนเริ่มต้น)', 1)
ON DUPLICATE KEY UPDATE setting_group = VALUES(setting_group), description = VALUES(description);

-- ---------------------------------------------------------------- ตั้งค่าเลขประจำตัวนักเรียน
INSERT INTO settings (setting_group, setting_key, setting_value, value_type, description, is_public) VALUES
('academic', 'academic.student_code_digits', '5', 'int', 'จำนวนหลักของเลขประจำตัวนักเรียนที่ระบบเสนอให้อัตโนมัติ (3-10)', 0)
ON DUPLICATE KEY UPDATE description = VALUES(description);

-- ---------------------------------------------------------------- สิทธิ์
INSERT INTO permissions (code, module, resource, action, scope, description) VALUES
('academic.students.read_all',                'academic', 'students', 'read',           'all',          'ดูทะเบียนนักเรียนทั้งหมด'),
('academic.students.read_service_unit',       'academic', 'students', 'read',           'service_unit', 'ดูนักเรียนในหน่วยบริการที่สังกัด'),
('academic.students.read_department',         'academic', 'students', 'read',           'department',   'ดูนักเรียนที่รับบริการในฝ่าย/งานที่สังกัด'),
('academic.students.read_own',                'academic', 'students', 'read',           'own',          'ดูนักเรียนที่ตนเป็นครูผู้รับผิดชอบ/ครูประจำชั้น'),
('academic.students.create_all',              'academic', 'students', 'create',         'all',          'เพิ่มนักเรียน'),
('academic.students.update_all',              'academic', 'students', 'update',         'all',          'แก้ไขข้อมูลนักเรียนและการรับบริการ'),
('academic.students.delete_all',              'academic', 'students', 'delete',         'all',          'ลบข้อมูลนักเรียน'),
('academic.students.export_all',              'academic', 'students', 'export',         'all',          'ส่งออกทะเบียนนักเรียน (Excel)'),
('academic.students.read_sensitive_all',      'academic', 'students', 'read_sensitive', 'all',          'ดูข้อมูลความพิการ/สุขภาพ/เลขบัตรของนักเรียนทั้งหมด'),
('academic.students.read_sensitive_service_unit', 'academic', 'students', 'read_sensitive', 'service_unit', 'ดูข้อมูลความพิการ/สุขภาพของนักเรียนในหน่วยบริการ'),
('academic.students.read_sensitive_own',      'academic', 'students', 'read_sensitive', 'own',          'ดูข้อมูลความพิการ/สุขภาพของนักเรียนที่ตนรับผิดชอบ'),
('academic.students.update_sensitive_all',    'academic', 'students', 'update_sensitive','all',         'แก้ไขข้อมูลความพิการ/สุขภาพของนักเรียน'),
('academic.students.change_status_all',      'academic', 'students', 'change_status', 'all',         'เปลี่ยนสถานะนักเรียน (พักการเรียน จบ ย้าย จำหน่าย)'),
('academic.students.update_own',           'academic', 'students', 'update',           'own', 'แก้ไขข้อมูลนักเรียนที่ตนเป็นครูผู้รับผิดชอบ/ครูประจำห้อง'),
('academic.students.update_sensitive_own', 'academic', 'students', 'update_sensitive', 'own', 'แก้ไขข้อมูลความพิการ/สุขภาพของนักเรียนที่ตนรับผิดชอบ')
ON DUPLICATE KEY UPDATE description = VALUES(description);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code LIKE 'academic.students.%'
WHERE r.code = 'super_admin';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN (
  'academic.students.read_all','academic.students.create_all','academic.students.update_all','academic.students.delete_all',
  'academic.students.export_all','academic.students.read_sensitive_all','academic.students.update_sensitive_all',
  'academic.students.change_status_all')
WHERE r.code IN ('admin', 'student_registrar');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN (
  'academic.students.read_all','academic.students.export_all','academic.students.read_sensitive_all')
WHERE r.code IN ('director','deputy_director');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN (
  'academic.students.read_service_unit','academic.students.read_sensitive_service_unit','academic.students.read_own','academic.students.read_sensitive_own')
WHERE r.code = 'service_unit_head';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN (
  'academic.students.read_department','academic.students.read_own','academic.students.read_sensitive_own')
WHERE r.code = 'department_head';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN ('academic.students.read_own','academic.students.read_sensitive_own',
  'academic.students.update_own','academic.students.update_sensitive_own')
WHERE r.code = 'teacher';

-- งานวิจัยและพัฒนานวัตกรรม: สิทธิ์ บทบาท และประเภทเริ่มต้น
INSERT INTO permissions (code, module, resource, action, scope, description) VALUES
('academic.research.submit_own', 'academic', 'research', 'submit', 'own', 'ส่งงานวิจัย/สื่อนวัตกรรมของตนเอง ดูได้เฉพาะงานของตน'),
('academic.research.read_all',   'academic', 'research', 'read',   'all', 'ดูรายละเอียดและไฟล์งานวิจัย/สื่อนวัตกรรมทั้งหมด และรายงาน'),
('academic.research.review_all', 'academic', 'research', 'review', 'all', 'หัวหน้างานวิจัยฯ: มอบหมายผู้ตรวจ ตรวจงานวิจัย/สื่อนวัตกรรมทั้งหมด ให้ข้อเสนอแนะ และเปลี่ยนสถานะ'),
('academic.research.review_assigned', 'academic', 'research', 'review', 'assigned', 'ตรวจงานวิจัยที่หัวหน้างานวิจัยฯ มอบหมาย: เขียนข้อเสนอแนะบน PDF และเปลี่ยนสถานะ'),
('academic.research.manage_all', 'academic', 'research', 'manage', 'all', 'จัดการประเภทงานวิจัย ประเภทสื่อนวัตกรรม และรอบการส่ง'),
('academic.research.sign_2', 'academic', 'research', 'sign_2', 'all', 'ลงนามลำดับที่ 2 (หัวหน้างานวิจัยและพัฒนานวัตกรรม) ในงานวิจัย/สื่อนวัตกรรม'),
('academic.research.sign_3', 'academic', 'research', 'sign_3', 'all', 'ลงนามลำดับที่ 3 (หัวหน้าฝ่ายบริหารวิชาการ) ในงานวิจัย/สื่อนวัตกรรม'),
('academic.research.sign_4', 'academic', 'research', 'sign_4', 'all', 'ลงนามลำดับที่ 4 (รองผู้อำนวยการฝ่ายบริหารวิชาการ อนุมัติขั้นสุดท้าย)')
ON DUPLICATE KEY UPDATE description = VALUES(description);

INSERT INTO roles (code, name_th, description, level, is_system) VALUES
('research_head',   'หัวหน้างานวิจัยและพัฒนานวัตกรรม', 'ผู้ตรวจงานวิจัย/สื่อนวัตกรรม: ตรวจ ให้ข้อเสนอแนะ เปลี่ยนสถานะ (ลงนามลำดับที่ 2)', 6, 1),
('academic_head',   'หัวหน้าฝ่ายบริหารวิชาการ', 'ดูภาพรวมและรายงานงานวิจัย/สื่อนวัตกรรม (ลงนามลำดับที่ 3)', 5, 1),
('academic_deputy', 'รองผู้อำนวยการฝ่ายบริหารวิชาการ', 'ดูภาพรวมและรายงานงานวิจัย/สื่อนวัตกรรม (ลงนามลำดับที่ 4 อนุมัติขั้นสุดท้าย)', 4, 1),
('research_reviewer', 'ผู้ตรวจงานวิจัย', 'ตรวจงานวิจัยที่หัวหน้างานวิจัยและพัฒนานวัตกรรมมอบหมาย', 7, 1)
ON DUPLICATE KEY UPDATE name_th = VALUES(name_th), description = VALUES(description);

-- สิทธิ์พื้นฐานเหมือนผู้ใช้ทั่วไป (ใช้บทบาทใหม่บทบาทเดียวก็เข้าใช้งานได้)
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN (
  'core.dashboard.view','core.users.read_own','core.users.update_own','core.employees.read_own','core.employees.update_own',
  'core.files.read_own','core.files.upload_own','core.notifications.read_own','core.calendar.read_all',
  'core.service_rooms.read_all','core.pdpa.request_own')
WHERE r.code IN ('research_head', 'academic_head', 'academic_deputy');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code LIKE 'academic.research.%'
WHERE r.code = 'super_admin';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN ('academic.research.read_all', 'academic.research.manage_all')
WHERE r.code = 'admin';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code = 'academic.research.submit_own'
WHERE r.code IN ('teacher', 'research_head', 'academic_head');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code = 'academic.research.review_all'
WHERE r.code = 'research_head';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code = 'academic.research.read_all'
WHERE r.code IN ('research_head', 'academic_head', 'academic_deputy', 'director');

-- ผู้ตรวจงานวิจัย: ตรวจเฉพาะงานที่หัวหน้างานวิจัยฯ มอบหมาย
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN (
  'core.dashboard.view','core.users.read_own','core.users.update_own','core.employees.read_own','core.employees.update_own',
  'core.files.read_own','core.files.upload_own','core.notifications.read_own','core.calendar.read_all',
  'core.service_rooms.read_all','core.pdpa.request_own',
  'academic.research.submit_own','academic.research.review_assigned')
WHERE r.code = 'research_reviewer';

-- ลงนาม 4 ลำดับ: ลำดับ 1 = ครูเจ้าของงาน, 2-4 ตามบทบาท
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code = 'academic.research.sign_2' WHERE r.code = 'research_head';
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code = 'academic.research.sign_3' WHERE r.code = 'academic_head';
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code = 'academic.research.sign_4' WHERE r.code = 'academic_deputy';

INSERT INTO research_types (kind, public_category, name, sort_order) VALUES
('research', 'classroom', 'การวิจัยเชิงปฏิบัติการในชั้นเรียน (Classroom Action Research)', 1),
('research', 'research', 'วิจัยและพัฒนา (R&D)', 2),
('research', 'best_practice', 'Best Practice (แนวปฏิบัติที่เป็นเลิศ)', 3),
('innovation', 'innovation', 'สิ่งประดิษฐ์', 1),
('innovation', 'innovation', 'ICT', 2),
('innovation', 'innovation', 'ภูมิปัญญาท้องถิ่น', 3)
ON DUPLICATE KEY UPDATE sort_order = sort_order;

-- สื่อนวัตกรรม: กำหนดส่งรายงานการใช้สื่อ (วันหลังวันสิ้นสุดการใช้สื่อตามแผน) ผู้ดูแลแก้ไขได้ในหน้าตั้งค่างานวิจัย/นวัตกรรม
INSERT INTO settings (setting_group, setting_key, setting_value, value_type, description) VALUES
('research', 'research.innovation_report_due_days', '30', 'integer', 'ส่งรายงานการใช้สื่อนวัตกรรมภายใน (วัน) หลังวันสิ้นสุดการใช้สื่อตามแผน'),
('research', 'research.remind_days', '7,3,1', 'string', 'แจ้งเตือนล่วงหน้ากี่วันก่อนครบกำหนดส่ง (คั่นด้วยจุลภาค)')
ON DUPLICATE KEY UPDATE description = VALUES(description);

-- ================================================================ สังกัดบุคลากร 3 ระดับ (ข้อมูลพื้นฐาน > ข้อมูลฝ่าย)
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

-- หน่วยสิทธิ์ (departments) ของรายการสังกัด: สังกัดหลัก = ฝ่าย, สังกัดรอง = กลุ่มหน่วย, สังกัดย่อย = หน่วย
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

-- Role Matrix: ใช้บทบาทหลัก 8 บทบาท · สิทธิ์เฉพาะงาน (งานวิจัยฯ งานทะเบียนนักเรียน ฯลฯ) กำหนดผ่าน "จัดการสิทธิ์รายบุคคล"
-- บทบาทเฉพาะงาน 5 บทบาทถูกปิดใช้งาน (is_active = 0): ไม่ให้สิทธิ์อีก แต่คงแถวและสิทธิ์เดิมไว้เป็นประวัติ

UPDATE roles SET name_th = 'ผู้อำนวยการสถานศึกษา' WHERE code = 'director';
UPDATE roles SET name_th = 'รองผู้อำนวยการสถานศึกษา' WHERE code = 'deputy_director';
UPDATE roles SET name_th = 'หัวหน้าฝ่าย' WHERE code = 'department_head';

UPDATE roles SET is_active = 0
WHERE code IN ('academic_deputy', 'academic_head', 'research_head', 'student_registrar', 'research_reviewer');

-- รองผู้อำนวยการสถานศึกษา: ดูงานวิจัย/สื่อนวัตกรรมทั้งหมด (เหมือนผู้อำนวยการสถานศึกษา)
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code = 'academic.research.read_all'
WHERE r.code = 'deputy_director';

-- หัวหน้าฝ่าย / หัวหน้าหน่วยบริการ: ส่งออกทะเบียนนักเรียน (เฉพาะนักเรียนที่ตนมีสิทธิ์ดู)
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code = 'academic.students.export_all'
WHERE r.code IN ('department_head', 'service_unit_head');

-- ผู้ดูแลระบบสูงสุด: ครบทุกสิทธิ์
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code = 'super_admin';

-- บริการกลาง: QR Code ระยะที่ 1 (ดู migrations/2026_12_15_qrcode_phase1.sql)
INSERT INTO permissions (code, module, resource, action, scope, description) VALUES
('core.qrcode.create_own', 'core', 'qrcode', 'create', 'own', 'สร้าง ปรับแต่ง และดาวน์โหลด QR Code (บริการกลาง)')
ON DUPLICATE KEY UPDATE description = VALUES(description);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code = 'core.qrcode.create_own'
WHERE r.code IN ('super_admin', 'admin', 'director', 'deputy_director', 'department_head', 'service_unit_head', 'teacher', 'staff');

-- บริการกลาง: QR Code ระยะที่ 2 (ดู migrations/2026_12_16_qrcode_phase2.sql)
INSERT INTO permissions (code, module, resource, action, scope, description) VALUES
('core.qrcode.read_all',   'core', 'qrcode', 'read',   'all', 'ดูและดาวน์โหลด QR Code ที่บันทึกไว้ของทุกคน'),
('core.qrcode.manage_all', 'core', 'qrcode', 'manage', 'all', 'แก้ไข เปลี่ยนสถานะ และลบ QR Code ของทุกคน')
ON DUPLICATE KEY UPDATE description = VALUES(description);
UPDATE permissions SET description = 'สร้าง บันทึก และจัดการ QR Code ของตนเอง (บริการกลาง)' WHERE code = 'core.qrcode.create_own';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN ('core.qrcode.read_all', 'core.qrcode.manage_all')
WHERE r.code IN ('super_admin', 'admin');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code = 'core.qrcode.read_all'
WHERE r.code IN ('director', 'deputy_director');

-- ข้อมูลห้องบริการ 3 ระดับ: ข้อมูลเริ่มต้นตามเอกสาร (migration 2026_12_18_service_structure)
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

-- เผยแพร่งานวิจัยสู่สาธารณะ: ผู้อนุมัติเผยแพร่
INSERT INTO permissions (code, module, resource, action, scope, description) VALUES
('academic.research.publish', 'academic', 'research', 'publish', 'all', 'อนุมัติ/ไม่อนุมัติ/ถอนการเผยแพร่งานวิจัยและสื่อนวัตกรรมสู่สาธารณะ และกำหนดผลงานเด่น')
ON DUPLICATE KEY UPDATE description = VALUES(description);
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code = 'academic.research.publish'
WHERE r.code IN ('super_admin', 'admin');

-- ================================================================ Phase 6: ปว. รายงานผลการเข้ารับบริการ (ดู migrations/2026_12_21_budget_service_reports.sql)
-- ---------------------------------------------------------------- 7. ตั้งค่า (ตาราง settings ของ Core กลุ่ม budget)
INSERT INTO settings (setting_group, setting_key, setting_value, value_type, description, is_public) VALUES
('budget', 'budget.service_reports.due_day', '5', 'int', 'ปว.: กำหนดส่งรายงาน วันที่ของเดือนถัดไป (1-28)', 0),
('budget', 'budget.service_reports.remind_days', '3,1,0', 'string', 'ปว.: แจ้งเตือนครูก่อนครบกำหนด (วัน คั่นด้วยจุลภาค 0 = วันครบกำหนด)', 0),
('budget', 'budget.service_reports.review_stale_days', '3', 'int', 'ปว.: แจ้งผู้ตรวจเมื่อรายงานค้างตรวจในลำดับเดียวกันเกินกี่วัน', 0),
('budget', 'budget.service_reports.auto_generate', '1', 'bool', 'ปว.: สร้างรอบรายงานของเดือนปัจจุบันอัตโนมัติ', 0),
('budget', 'budget.service_reports.max_mb', '20', 'int', 'ปว.: ขนาดไฟล์ PDF สูงสุด (MB ไม่เกิน 20)', 0),
('budget', 'budget.service_reports.confirm_text',
  'ข้าพเจ้าขอยืนยันว่ารายงานการเข้ารับบริการของนักเรียนฉบับนี้ได้รับการตรวจสอบความถูกต้อง จัดทำครบถ้วน และลงนามอิเล็กทรอนิกส์ด้วยตนเอง',
  'string', 'ปว.: ข้อความยืนยันก่อนส่งรายงาน', 0),
-- Phase 6.9 ลงนามอิเล็กทรอนิกส์ (ดู migrations/2026_12_22_budget_service_report_signing.sql) · page 0 = หน้าสุดท้าย
('budget', 'budget.service_reports.sign_boxes',
  '{"1":{"page":0,"x":0.08,"y":0.70,"w":0.36,"h":0.085},"2":{"page":0,"x":0.56,"y":0.70,"w":0.36,"h":0.085},"3":{"page":0,"x":0.08,"y":0.81,"w":0.36,"h":0.085},"4":{"page":0,"x":0.56,"y":0.81,"w":0.36,"h":0.085}}',
  'json', 'ปว.: ตำแหน่งเริ่มต้นของกรอบลายเซ็น 4 ลำดับ (สัดส่วนของหน้า · page 0 = หน้าสุดท้าย)', 0),
('budget', 'budget.service_reports.sign_template_file_id', '0', 'int', 'ปว.: ไฟล์ PDF ตัวอย่างจากระบบ SET สำหรับวางกรอบลายเซ็น (files.id)', 0),
('budget', 'budget.service_reports.doc_prefix', 'BS', 'string', 'ปว.: อักษรนำเลขที่เอกสารที่ลงนามครบ 4 ลำดับ (เช่น BS-2569-0001)', 0)
ON DUPLICATE KEY UPDATE description = VALUES(description);

-- ---------------------------------------------------------------- สิทธิ์ (module.resource.action_scope)
INSERT INTO permissions (code, module, resource, action, scope, description) VALUES
('budget.service_reports.read_own',               'budget', 'service_reports', 'read',               'own',          'ปว.: ดู/ดาวน์โหลดรายงานของตนเอง'),
('budget.service_reports.read_department',        'budget', 'service_reports', 'read',               'department',   'ปว.: ดู/ดาวน์โหลดรายงานของฝ่าย/หน่วยที่สังกัด'),
('budget.service_reports.read_service_unit',      'budget', 'service_reports', 'read',               'service_unit', 'ปว.: ดู/ดาวน์โหลดรายงานของหน่วยบริการที่สังกัดและหน่วยย่อย'),
('budget.service_reports.read_all',               'budget', 'service_reports', 'read',               'all',          'ปว.: ดู/ดาวน์โหลดรายงานทั้งหมด Dashboard ผู้บริหารและรายงานสถิติ'),
('budget.service_reports.submit_own',             'budget', 'service_reports', 'submit',             'own',          'ปว.: อัปโหลดและส่งรายงานของตนเองตามงานที่ได้รับมอบหมาย'),
('budget.service_reports.review1_all',            'budget', 'service_reports', 'review1',            'all',          'ปว.: ตรวจสอบลำดับที่ 1 และลงนามลำดับที่ 2 (หัวหน้างานศูนย์ข้อมูลและระบบสารสนเทศ)'),
('budget.service_reports.review2_all',            'budget', 'service_reports', 'review2',            'all',          'ปว.: ตรวจสอบลำดับที่ 2 และลงนามลำดับที่ 3 (หัวหน้าฝ่ายบริหารงบประมาณ)'),
('budget.service_reports.approve_all',            'budget', 'service_reports', 'approve',            'all',          'ปว.: อนุมัติขั้นสุดท้ายและลงนามลำดับที่ 4 (รองผู้อำนวยการสถานศึกษาฝ่ายบริหารงบประมาณ)'),
('budget.service_reports.export_all',             'budget', 'service_reports', 'export',             'all',          'ปว.: ส่งออกรายงานสถิติ PDF/Excel (เฉพาะข้อมูลที่มีสิทธิ์ดู)'),
('budget.service_reports.manage_periods_all',     'budget', 'service_reports', 'manage_periods',     'all',          'ปว.: จัดการรอบรายงาน กำหนดส่ง และตั้งค่า'),
('budget.service_reports.manage_assignments_all', 'budget', 'service_reports', 'manage_assignments', 'all',          'ปว.: กำหนด/เปลี่ยนผู้รับผิดชอบรายงาน'),
('budget.service_reports.manage_reports_all',     'budget', 'service_reports', 'manage_reports',     'all',          'ปว.: แก้ไข ดึงกลับ ลบ และกู้คืนรายงานที่ครูส่ง')
ON DUPLICATE KEY UPDATE description = VALUES(description);

-- ผู้ดูแลระบบสูงสุด: ครบทุกสิทธิ์
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code LIKE 'budget.service_reports.%'
WHERE r.code = 'super_admin';

-- ผู้ดูแลระบบ: ดู จัดการรอบ/ผู้รับผิดชอบ และส่งออก (ไม่ตรวจ/อนุมัติ)
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN (
  'budget.service_reports.read_all', 'budget.service_reports.export_all',
  'budget.service_reports.manage_periods_all', 'budget.service_reports.manage_assignments_all',
  'budget.service_reports.manage_reports_all')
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
