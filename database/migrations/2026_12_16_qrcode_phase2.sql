-- บริการกลาง: QR Code ระยะที่ 2 (บันทึกประวัติ + จัดการ + สิทธิ์)
-- qr_content / form_data เข้ารหัส AES-256-GCM (Core\Crypto) เพราะอาจมีรหัสผ่าน Wi-Fi หรือข้อมูลส่วนบุคคล (vCard)
-- destination = สรุปปลายทางแบบไม่มีข้อมูลลับ ใช้แสดงผลและค้นหา
-- mode เตรียมรองรับ Dynamic QR ในระยะถัดไป (ระยะนี้มีเฉพาะ static)
-- ยกเลิก: database/migrations/rollback/2026_12_16_qrcode_phase2_down.sql

CREATE TABLE IF NOT EXISTS qr_codes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(150) NOT NULL,
  description VARCHAR(1000) NULL,
  mode ENUM('static','dynamic') NOT NULL DEFAULT 'static',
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
  created_by INT UNSIGNED NULL,
  updated_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_qr_codes_owner (created_by, status, id),
  KEY idx_qr_codes_type (qr_type, status),
  KEY idx_qr_codes_created (created_at),
  CONSTRAINT fk_qr_codes_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_qr_codes_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

START TRANSACTION;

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

COMMIT;
