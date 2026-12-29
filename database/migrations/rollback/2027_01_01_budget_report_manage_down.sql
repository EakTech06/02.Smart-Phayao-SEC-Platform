-- ยกเลิกการจัดการรายงาน ปว. โดยผู้ดูแลระบบ
-- ถ้ามีงานที่มีรายงานมากกว่า 1 ฉบับ (ลบแล้วส่งใหม่) คำสั่งแรกจะหยุดด้วย Duplicate entry โดยยังไม่เปลี่ยนอะไร เพื่อไม่ให้ประวัติหาย
ALTER TABLE budget_service_reports
  ADD UNIQUE KEY IF NOT EXISTS uq_bsr_reports_assignment (assignment_id);
ALTER TABLE budget_service_reports
  DROP KEY IF EXISTS uq_bsr_reports_active;
ALTER TABLE budget_service_reports
  DROP COLUMN IF EXISTS active_slot,
  DROP COLUMN IF EXISTS delete_reason,
  DROP COLUMN IF EXISTS deleted_by;

DELETE rp FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE p.code = 'budget.service_reports.manage_reports_all';
DELETE up FROM user_permissions up JOIN permissions p ON p.id = up.permission_id WHERE p.code = 'budget.service_reports.manage_reports_all';
DELETE FROM permissions WHERE code = 'budget.service_reports.manage_reports_all';
