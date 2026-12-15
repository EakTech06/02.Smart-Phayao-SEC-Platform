-- บริการกลาง: QR Code ระยะที่ 1 (Static QR + ปรับแต่ง + ดาวน์โหลด PNG/SVG/PDF)
-- ระยะนี้ยังไม่บันทึก QR Code ลงฐานข้อมูล (ตาราง qr_codes / qr_scan_logs จะเพิ่มในระยะถัดไป)
-- ยกเลิก: database/migrations/rollback/2026_12_15_qrcode_phase1_down.sql

START TRANSACTION;

INSERT INTO permissions (code, module, resource, action, scope, description) VALUES
('core.qrcode.create_own', 'core', 'qrcode', 'create', 'own', 'สร้าง ปรับแต่ง และดาวน์โหลด QR Code (บริการกลาง)')
ON DUPLICATE KEY UPDATE description = VALUES(description);

-- บุคลากรทุกบทบาทหลักใช้บริการกลางได้ (ปรับรายบทบาท/รายบุคคลได้ที่ "จัดการสิทธิ์บทบาท")
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code = 'core.qrcode.create_own'
WHERE r.code IN ('super_admin', 'admin', 'director', 'deputy_director', 'department_head', 'service_unit_head', 'teacher', 'staff');

COMMIT;
