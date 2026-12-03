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
