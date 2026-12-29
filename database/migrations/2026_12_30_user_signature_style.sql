-- รูปแบบการประทับลายเซ็นที่ผู้ใช้เลือกในหน้าโปรไฟล์ (ใช้กับสื่อนวัตกรรมและรายงาน ปว.)
-- ค่าเริ่มต้น signature = เฉพาะลายเซ็น (เหมือนเดิม) · เอกสารที่ลงนามแล้วไม่เปลี่ยนแปลง · รันซ้ำได้
SET NAMES utf8mb4;

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS signature_style ENUM('signature','name','position','signature_name','signature_name_position') NOT NULL DEFAULT 'signature'
  COMMENT 'รูปแบบที่ประทับเมื่อลงนามเอกสาร' AFTER last_login_ip;
