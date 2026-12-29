-- ย้อนกลับ 2026_12_29_budget_sign_order2_title.sql: ผู้ลงนามลำดับที่ 2 กลับเป็น หัวหน้างานวิจัยและพัฒนานวัตกรรม
-- เฉพาะรายงาน ปว. (งานวิจัยและพัฒนานวัตกรรมยังใช้ตำแหน่งเดิม) · รันซ้ำได้ · ไม่แก้ชื่อตำแหน่งในประวัติการลงนามที่มีอยู่แล้ว
SET NAMES utf8mb4;

ALTER TABLE budget_service_report_sign_boxes
  MODIFY sign_order TINYINT UNSIGNED NOT NULL COMMENT '1 ครู · 2 หัวหน้างานวิจัยฯ · 3 หัวหน้าฝ่ายงบประมาณ · 4 รองผู้อำนวยการ';

UPDATE permissions SET description = 'ปว.: ตรวจสอบลำดับที่ 1 และลงนามลำดับที่ 2 (หัวหน้างานวิจัยและพัฒนานวัตกรรม)'
WHERE code = 'budget.service_reports.review1_all';
