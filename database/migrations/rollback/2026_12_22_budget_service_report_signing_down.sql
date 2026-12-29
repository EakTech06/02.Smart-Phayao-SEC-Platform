-- ยกเลิก ปว. Phase 6.9.2 ลงนามอิเล็กทรอนิกส์ · ลบประวัติการลงนาม ตำแหน่งกรอบ และเลขที่เอกสารทั้งหมด
-- ไฟล์ที่ลงนามแล้วในตาราง files (module = 'budget') และบน Google Shared Drive ไม่ถูกลบ ให้ผู้ดูแลจัดการเองถ้าต้องการ
-- รายงานที่อนุมัติแล้วยังคงสถานะอนุมัติ (ไม่มีเลขที่เอกสาร)
SET NAMES utf8mb4;

SET @fk := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
            WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_service_reports' AND CONSTRAINT_NAME = 'fk_bsr_reports_signed_file');
SET @sql := IF(@fk > 0, 'ALTER TABLE budget_service_reports DROP FOREIGN KEY fk_bsr_reports_signed_file', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

ALTER TABLE budget_service_reports
  DROP INDEX IF EXISTS uq_bsr_reports_doc_no,
  DROP INDEX IF EXISTS uq_bsr_reports_verify,
  DROP COLUMN IF EXISTS signed_file_id,
  DROP COLUMN IF EXISTS verify_token,
  DROP COLUMN IF EXISTS doc_no;

DROP TABLE IF EXISTS budget_service_report_signatures;
DROP TABLE IF EXISTS budget_service_report_sign_boxes;

START TRANSACTION;
DELETE FROM settings WHERE setting_key IN (
  'budget.service_reports.sign_boxes', 'budget.service_reports.sign_template_file_id', 'budget.service_reports.doc_prefix');

UPDATE settings
SET setting_value = 'ข้าพเจ้าขอยืนยันว่ารายงานการเข้ารับบริการของนักเรียนฉบับนี้ได้รับการตรวจสอบความถูกต้อง ลงลายมือชื่อ และจัดทำครบถ้วนแล้ว'
WHERE setting_key = 'budget.service_reports.confirm_text'
  AND setting_value = 'ข้าพเจ้าขอยืนยันว่ารายงานการเข้ารับบริการของนักเรียนฉบับนี้ได้รับการตรวจสอบความถูกต้อง จัดทำครบถ้วน และลงนามอิเล็กทรอนิกส์ด้วยตนเอง';

UPDATE permissions SET description = 'ปว.: ตรวจสอบลำดับที่ 1 (หัวหน้างานศูนย์ข้อมูลและระบบสารสนเทศ) ผ่าน/ส่งกลับแก้ไข'
WHERE code = 'budget.service_reports.review1_all';
UPDATE permissions SET description = 'ปว.: ตรวจสอบลำดับที่ 2 (หัวหน้าฝ่ายบริหารงบประมาณ) ผ่าน/ส่งกลับแก้ไข'
WHERE code = 'budget.service_reports.review2_all';
UPDATE permissions SET description = 'ปว.: อนุมัติขั้นสุดท้าย ลำดับที่ 3 (รองผู้อำนวยการสถานศึกษา) อนุมัติ/ส่งกลับแก้ไข'
WHERE code = 'budget.service_reports.approve_all';
COMMIT;
