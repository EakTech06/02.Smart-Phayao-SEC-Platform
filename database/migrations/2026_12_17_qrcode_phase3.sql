-- บริการกลาง: QR Code ระยะที่ 3 (Dynamic QR + บันทึกการสแกน + สถิติ)
-- Dynamic QR: ภาพ QR บรรจุ URL กลางของระบบ {app.qr_url|app.url}/q/{short_code}
--   ระบบ Redirect ไปยังปลายทางที่เก็บใน qr_content (เข้ารหัส) จึงเปลี่ยนปลายทาง/ปิดใช้งานได้โดยไม่ต้องพิมพ์ QR ใหม่
-- qr_scan_logs: ไม่เก็บ IP จริง เก็บเพียง visitor_hash (HMAC ของ IP+User-Agent ที่เปลี่ยนเกลือทุกวัน) ใช้นับผู้สแกนไม่ซ้ำรายวัน
-- ลบ QR แล้วลบประวัติการสแกนตาม (ON DELETE CASCADE) เพราะเป็นข้อมูลของ QR นั้นโดยตรง
-- ยกเลิก: database/migrations/rollback/2026_12_17_qrcode_phase3_down.sql

ALTER TABLE qr_codes
  ADD COLUMN IF NOT EXISTS short_code VARCHAR(16) NULL COMMENT 'รหัสใน URL กลาง (เฉพาะ dynamic)' AFTER mode,
  ADD COLUMN IF NOT EXISTS scan_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER status,
  ADD COLUMN IF NOT EXISTS last_scanned_at DATETIME NULL AFTER scan_count,
  ADD UNIQUE KEY IF NOT EXISTS uq_qr_codes_short_code (short_code),
  ADD KEY IF NOT EXISTS idx_qr_codes_mode (mode, status);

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
