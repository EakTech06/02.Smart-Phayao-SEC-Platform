-- ยกเลิก 2026_12_15_qrcode_phase1.sql: ลบสิทธิ์ QR Code (role_permissions / user_permissions ลบตามด้วย FK หรือคำสั่งด้านล่าง)
-- ไฟล์โลโก้ชั่วคราวอยู่ที่ storage/qrcode/logos/ ลบได้เองหลังยกเลิก

START TRANSACTION;

DELETE rp FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE p.code = 'core.qrcode.create_own';
DELETE FROM permissions WHERE code = 'core.qrcode.create_own';

COMMIT;
