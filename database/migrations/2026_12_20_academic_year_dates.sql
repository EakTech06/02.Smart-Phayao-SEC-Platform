-- ตั้งค่าระบบ กลุ่ม GENERAL: วันที่เริ่มต้น/สิ้นสุดปีการศึกษา (ปีการศึกษาปัจจุบัน)
-- ค่าเริ่มต้นดึงจาก academic_years ที่ is_current = 1 · บันทึกในหน้าตั้งค่าแล้วจะอัปเดตปีการศึกษาปัจจุบันด้วย
-- นำเข้าผ่าน phpMyAdmin ได้ (รันซ้ำได้ ไม่เขียนทับค่าที่ตั้งไว้แล้ว)
SET NAMES utf8mb4;

INSERT INTO settings (setting_group, setting_key, setting_value, value_type, description, is_public)
SELECT 'general', 'academic_year.start_date',
       COALESCE((SELECT DATE_FORMAT(start_date, '%Y-%m-%d') FROM academic_years WHERE is_current = 1 LIMIT 1), '2026-05-16'),
       'string', 'วันที่เริ่มต้นปีการศึกษา', 0
ON DUPLICATE KEY UPDATE description = VALUES(description);

INSERT INTO settings (setting_group, setting_key, setting_value, value_type, description, is_public)
SELECT 'general', 'academic_year.end_date',
       COALESCE((SELECT DATE_FORMAT(end_date, '%Y-%m-%d') FROM academic_years WHERE is_current = 1 LIMIT 1), '2027-05-15'),
       'string', 'วันที่สิ้นสุดปีการศึกษา', 0
ON DUPLICATE KEY UPDATE description = VALUES(description);
