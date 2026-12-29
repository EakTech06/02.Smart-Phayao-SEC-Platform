-- ฝ่ายบริหารงบประมาณ: รายงานผลการเข้ารับบริการ (ปว.) — Phase 6.9.2 ลงนามอิเล็กทรอนิกส์ใน PDF 4 ลำดับ
-- 1 ครูผู้จัดทำ (ตอนส่ง) · 2 หัวหน้างานวิจัยและพัฒนานวัตกรรม (ตรวจลำดับ 1) · 3 หัวหน้าฝ่ายบริหารงบประมาณ (ตรวจลำดับ 2)
-- 4 รองผู้อำนวยการสถานศึกษาฝ่ายบริหารงบประมาณ (อนุมัติ) — ลงนามพร้อมการกด "ผ่าน" ของแต่ละลำดับ ใช้สิทธิ์เดิม ไม่เพิ่ม permission
-- ไฟล์ที่ลงนามแล้วทุกลำดับเก็บบน Google Shared Drive ผ่าน Core FileService (ตาราง files) · ไฟล์ต้นฉบับที่ครูอัปโหลดเก็บไว้เสมอ
-- ภาพลายเซ็นใช้ Core SignatureService (โปรไฟล์ผู้ใช้) · ประทับด้วย Core PdfStamper · ตั้งค่าใช้ตาราง settings ของ Core
-- รันซ้ำได้ · ยกเลิกด้วย rollback/2026_12_22_budget_service_report_signing_down.sql
SET NAMES utf8mb4;

-- ---------------------------------------------------------------- 1. ตำแหน่งกรอบลายเซ็นของไฟล์แต่ละเวอร์ชัน
-- ค่าเริ่มต้นมาจาก setting budget.service_reports.sign_boxes (ผู้ดูแลกำหนด) · ครูปรับได้ก่อนลงนามลำดับ 1 · ผู้ตรวจปรับเฉพาะกรอบของตนก่อนลงนาม
-- ตำแหน่งเป็นสัดส่วนของหน้าที่แสดง (0-1 จากมุมซ้ายบน หลังหมุนตาม /Rotate) เหมือนงานวิจัย
CREATE TABLE IF NOT EXISTS budget_service_report_sign_boxes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  report_file_id INT UNSIGNED NOT NULL COMMENT 'ไฟล์ต้นฉบับที่ครูอัปโหลด (budget_service_report_files.id)',
  sign_order TINYINT UNSIGNED NOT NULL COMMENT '1 ครู · 2 หัวหน้างานวิจัยฯ · 3 หัวหน้าฝ่ายงบประมาณ · 4 รองผู้อำนวยการ',
  page SMALLINT UNSIGNED NOT NULL COMMENT 'เลขหน้า เริ่มที่ 1',
  x DECIMAL(6,5) NOT NULL,
  y DECIMAL(6,5) NOT NULL,
  w DECIMAL(6,5) NOT NULL,
  h DECIMAL(6,5) NOT NULL,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_bsr_sign_boxes (report_file_id, sign_order),
  CONSTRAINT chk_bsr_sign_boxes_order CHECK (sign_order BETWEEN 1 AND 4),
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

-- ---------------------------------------------------------------- 3. เอกสารฉบับสมบูรณ์ (ลงนามครบ 4 ลำดับ)
-- doc_no เช่น BS-2569-0001 (ลำดับต่อปี พ.ศ. ที่อนุมัติ) · verify_token ใช้ใน QR Code หน้าตรวจสอบฉบับจริง
-- รายงานที่อนุมัติก่อนใช้การลงนามอิเล็กทรอนิกส์: doc_no = NULL
ALTER TABLE budget_service_reports
  ADD COLUMN IF NOT EXISTS doc_no VARCHAR(40) NULL COMMENT 'เลขที่เอกสาร (ลงนามครบ 4 ลำดับ)' AFTER approved_by,
  ADD COLUMN IF NOT EXISTS verify_token CHAR(32) NULL COMMENT 'โทเคนตรวจสอบฉบับจริง (QR Code)' AFTER doc_no,
  ADD COLUMN IF NOT EXISTS signed_file_id BIGINT UNSIGNED NULL COMMENT 'ไฟล์ฉบับสมบูรณ์ (files.id)' AFTER verify_token,
  ADD UNIQUE KEY IF NOT EXISTS uq_bsr_reports_doc_no (doc_no),
  ADD UNIQUE KEY IF NOT EXISTS uq_bsr_reports_verify (verify_token);

-- FK ไม่มี IF NOT EXISTS ที่ใช้ได้ทุกรุ่น: เพิ่มเมื่อยังไม่มีเท่านั้น
SET @fk := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
            WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_service_reports' AND CONSTRAINT_NAME = 'fk_bsr_reports_signed_file');
SET @sql := IF(@fk = 0,
  'ALTER TABLE budget_service_reports ADD CONSTRAINT fk_bsr_reports_signed_file FOREIGN KEY (signed_file_id) REFERENCES files (id) ON DELETE RESTRICT',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

START TRANSACTION;

-- ---------------------------------------------------------------- 4. ตั้งค่า
-- sign_boxes: ตำแหน่งเริ่มต้น {"ลำดับ": {"page": n, "x", "y", "w", "h"}} · page 0 = หน้าสุดท้ายของไฟล์
-- sign_template_file_id: PDF ตัวอย่างจากระบบ SET ที่ผู้ดูแลใช้วางกรอบ (files.id · 0 = ยังไม่มี)
INSERT INTO settings (setting_group, setting_key, setting_value, value_type, description, is_public) VALUES
('budget', 'budget.service_reports.sign_boxes',
  '{"1":{"page":0,"x":0.08,"y":0.70,"w":0.36,"h":0.085},"2":{"page":0,"x":0.56,"y":0.70,"w":0.36,"h":0.085},"3":{"page":0,"x":0.08,"y":0.81,"w":0.36,"h":0.085},"4":{"page":0,"x":0.56,"y":0.81,"w":0.36,"h":0.085}}',
  'json', 'ปว.: ตำแหน่งเริ่มต้นของกรอบลายเซ็น 4 ลำดับ (สัดส่วนของหน้า · page 0 = หน้าสุดท้าย)', 0),
('budget', 'budget.service_reports.sign_template_file_id', '0', 'int', 'ปว.: ไฟล์ PDF ตัวอย่างจากระบบ SET สำหรับวางกรอบลายเซ็น (files.id)', 0),
('budget', 'budget.service_reports.doc_prefix', 'BS', 'string', 'ปว.: อักษรนำเลขที่เอกสารที่ลงนามครบ 4 ลำดับ (เช่น BS-2569-0001)', 0)
ON DUPLICATE KEY UPDATE description = VALUES(description);

-- ข้อความยืนยันก่อนส่ง: เปลี่ยนเฉพาะเมื่อยังเป็นข้อความเดิมของระบบ (ผู้ดูแลแก้เองแล้วไม่ทับ)
UPDATE settings
SET setting_value = 'ข้าพเจ้าขอยืนยันว่ารายงานการเข้ารับบริการของนักเรียนฉบับนี้ได้รับการตรวจสอบความถูกต้อง จัดทำครบถ้วน และลงนามอิเล็กทรอนิกส์ด้วยตนเอง'
WHERE setting_key = 'budget.service_reports.confirm_text'
  AND setting_value = 'ข้าพเจ้าขอยืนยันว่ารายงานการเข้ารับบริการของนักเรียนฉบับนี้ได้รับการตรวจสอบความถูกต้อง ลงลายมือชื่อ และจัดทำครบถ้วนแล้ว';

-- ชื่อสิทธิ์ตรวจลำดับ 1 / อนุมัติ ให้ตรงกับผู้ลงนาม (รหัสสิทธิ์เดิม ผู้ที่ได้รับมอบหมายแล้วใช้ต่อได้)
UPDATE permissions SET description = 'ปว.: ตรวจสอบลำดับที่ 1 และลงนามลำดับที่ 2 (หัวหน้างานวิจัยและพัฒนานวัตกรรม)'
WHERE code = 'budget.service_reports.review1_all';
UPDATE permissions SET description = 'ปว.: ตรวจสอบลำดับที่ 2 และลงนามลำดับที่ 3 (หัวหน้าฝ่ายบริหารงบประมาณ)'
WHERE code = 'budget.service_reports.review2_all';
UPDATE permissions SET description = 'ปว.: อนุมัติขั้นสุดท้ายและลงนามลำดับที่ 4 (รองผู้อำนวยการสถานศึกษาฝ่ายบริหารงบประมาณ)'
WHERE code = 'budget.service_reports.approve_all';

COMMIT;
