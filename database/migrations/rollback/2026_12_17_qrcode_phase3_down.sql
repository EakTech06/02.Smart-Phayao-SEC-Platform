-- ยกเลิก QR Code ระยะที่ 3 · คำเตือน: ลบประวัติการสแกนทั้งหมด และ Dynamic QR ที่พิมพ์แจกไปแล้วจะใช้งานไม่ได้
-- ควรลบหรือแปลง Dynamic QR ออกก่อน (DELETE FROM qr_codes WHERE mode = 'dynamic') ตามความเหมาะสม
DROP TABLE IF EXISTS qr_scan_logs;
ALTER TABLE qr_codes
  DROP INDEX IF EXISTS uq_qr_codes_short_code,
  DROP INDEX IF EXISTS idx_qr_codes_mode,
  DROP COLUMN IF EXISTS last_scanned_at,
  DROP COLUMN IF EXISTS scan_count,
  DROP COLUMN IF EXISTS short_code;
