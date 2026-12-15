-- ยกเลิก 2026_12_16_qrcode_phase2.sql
-- คำเตือน: ลบ QR Code ที่ผู้ใช้บันทึกไว้ทั้งหมด (สำรองตาราง qr_codes ก่อน) · ไฟล์โลโก้อยู่ที่ storage/qrcode/saved/ ลบได้เอง

START TRANSACTION;
DELETE rp FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id
WHERE p.code IN ('core.qrcode.read_all', 'core.qrcode.manage_all');
DELETE FROM permissions WHERE code IN ('core.qrcode.read_all', 'core.qrcode.manage_all');
UPDATE permissions SET description = 'สร้าง ปรับแต่ง และดาวน์โหลด QR Code (บริการกลาง)' WHERE code = 'core.qrcode.create_own';
COMMIT;

DROP TABLE IF EXISTS qr_codes;
