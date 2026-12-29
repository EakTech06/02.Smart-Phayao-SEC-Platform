-- ยกเลิก ปว. (รายงานผลการเข้ารับบริการ) Phase 6.2 · ลบข้อมูลรายงานทั้งหมดของโมดูลนี้
-- ไฟล์ PDF ในตาราง files (module = 'budget') และบน Google Shared Drive ไม่ถูกลบ ให้ผู้ดูแลจัดการเองถ้าต้องการ
SET NAMES utf8mb4;

DELETE rp FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE p.code LIKE 'budget.service_reports.%';
DELETE FROM user_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE code LIKE 'budget.service_reports.%');
DELETE FROM permissions WHERE code LIKE 'budget.service_reports.%';
DELETE FROM settings WHERE setting_key LIKE 'budget.service_reports.%';

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS budget_service_report_reminders;
DROP TABLE IF EXISTS budget_service_report_reviews;
DROP TABLE IF EXISTS budget_service_report_files;
DROP TABLE IF EXISTS budget_service_reports;
DROP TABLE IF EXISTS budget_service_report_assignment_students;
DROP TABLE IF EXISTS budget_service_report_assignments;
DROP TABLE IF EXISTS budget_service_report_periods;
SET FOREIGN_KEY_CHECKS = 1;
