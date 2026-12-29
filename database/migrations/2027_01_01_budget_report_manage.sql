-- ผู้ดูแลระบบจัดการรายงาน ปว. ที่ครูส่ง: แก้ไขข้อมูล ดึงกลับ/แทนที่ไฟล์ ลบ (ซ่อน) และกู้คืน
-- ลบ = ตั้ง deleted_at เท่านั้น ไฟล์ ลายเซ็น และประวัติการตรวจ/อนุมัติยังอยู่ครบ
ALTER TABLE budget_service_reports
  ADD COLUMN IF NOT EXISTS deleted_by INT UNSIGNED NULL COMMENT 'ผู้ดูแลที่ลบ' AFTER deleted_at,
  ADD COLUMN IF NOT EXISTS delete_reason VARCHAR(500) NULL AFTER deleted_by,
  ADD COLUMN IF NOT EXISTS active_slot TINYINT UNSIGNED AS (IF(deleted_at IS NULL, 1, NULL)) PERSISTENT AFTER delete_reason;

-- 1 งาน = รายงานที่ใช้งานอยู่ 1 ฉบับ (หลังลบ ครูส่งฉบับใหม่ได้ ฉบับที่ลบยังเก็บไว้)
ALTER TABLE budget_service_reports
  ADD UNIQUE KEY IF NOT EXISTS uq_bsr_reports_active (assignment_id, active_slot);
ALTER TABLE budget_service_reports
  DROP KEY IF EXISTS uq_bsr_reports_assignment;

INSERT INTO permissions (code, module, resource, action, scope, description) VALUES
('budget.service_reports.manage_reports_all', 'budget', 'service_reports', 'manage_reports', 'all', 'ปว.: แก้ไข ดึงกลับ ลบ และกู้คืนรายงานที่ครูส่ง')
ON DUPLICATE KEY UPDATE description = VALUES(description);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code = 'budget.service_reports.manage_reports_all'
WHERE r.code IN ('super_admin', 'admin');
