-- งานวิจัย: ส่ง 2 รอบ (โครงร่าง → ฉบับสมบูรณ์) ไม่มีการลงนาม · หัวหน้างานวิจัยฯ มอบหมายผู้ตรวจ
-- ประเภทความพิการหลัก 1 ประเภท (พิการซ้อน = เลือกประเภทย่อย 2 ประเภทขึ้นไป) · ผู้ตรวจเขียนข้อเสนอแนะลงไฟล์ PDF

ALTER TABLE research_works
  ADD COLUMN phase TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '1 = โครงร่าง, 2 = ฉบับสมบูรณ์' AFTER semester,
  ADD COLUMN disability_type VARCHAR(30) NULL COMMENT 'ประเภทความพิการหลัก 1 ประเภท (multiple = พิการซ้อน ประเภทย่อยอยู่ใน research_work_disabilities)' AFTER target_count,
  ADD COLUMN reviewer_user_id INT UNSIGNED NULL COMMENT 'ผู้ตรวจที่ได้รับมอบหมาย' AFTER status,
  ADD COLUMN assigned_by INT UNSIGNED NULL AFTER reviewer_user_id,
  ADD COLUMN assigned_at DATETIME NULL AFTER assigned_by,
  ADD KEY idx_research_works_reviewer (reviewer_user_id),
  ADD CONSTRAINT fk_research_works_reviewer FOREIGN KEY (reviewer_user_id) REFERENCES users (id);

ALTER TABLE research_versions
  ADD COLUMN phase TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '1 = โครงร่าง, 2 = ฉบับสมบูรณ์' AFTER version_no;

ALTER TABLE research_rounds
  ADD COLUMN outline_due_on DATE NULL COMMENT 'งานวิจัย: กำหนดส่งโครงร่าง (due_on = กำหนดส่งฉบับสมบูรณ์)' AFTER opens_on;

-- ไฟล์ PDF ที่ผู้ตรวจเขียนข้อเสนอแนะ: 1 ชุดต่อ เวอร์ชัน + ผู้ตรวจ (data = เส้น/ข้อความ สำหรับแก้ไขต่อ)
CREATE TABLE IF NOT EXISTS research_annotations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  work_id INT UNSIGNED NOT NULL,
  version_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  data MEDIUMTEXT NOT NULL,
  item_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  storage_path VARCHAR(300) NOT NULL,
  checksum_sha256 CHAR(64) NOT NULL,
  size_bytes INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_research_annotations (version_id, user_id),
  KEY idx_research_annotations_work (work_id),
  CONSTRAINT fk_research_annotations_work FOREIGN KEY (work_id) REFERENCES research_works (id),
  CONSTRAINT fk_research_annotations_version FOREIGN KEY (version_id) REFERENCES research_versions (id),
  CONSTRAINT fk_research_annotations_user FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

START TRANSACTION;

-- ประเภทความพิการเดิม (เลือกได้หลายประเภท) → ประเภทหลัก: 1 ประเภท = ประเภทนั้น, หลายประเภท = พิการซ้อน
UPDATE research_works w SET disability_type = (
  SELECT CASE WHEN COUNT(*) = 0 THEN NULL WHEN COUNT(*) = 1 THEN MIN(d.disability_type) ELSE 'multiple' END
  FROM research_work_disabilities d WHERE d.work_id = w.id
) WHERE w.disability_type IS NULL;
DELETE d FROM research_work_disabilities d JOIN research_works w ON w.id = d.work_id
WHERE w.disability_type IS NULL OR w.disability_type <> 'multiple' OR d.disability_type = 'multiple';

-- งานวิจัยไม่มีการลงนามแล้ว: ผ่านการตรวจ/รอลงนาม = ผ่านการตรวจฉบับสมบูรณ์
UPDATE research_works SET status = 'approved', phase = 2 WHERE status IN ('passed', 'sign_3', 'sign_4');

INSERT INTO permissions (code, module, resource, action, scope, description) VALUES
('academic.research.review_assigned', 'academic', 'research', 'review', 'assigned', 'ตรวจงานวิจัยที่หัวหน้างานวิจัยฯ มอบหมาย: เขียนข้อเสนอแนะบน PDF และเปลี่ยนสถานะ')
ON DUPLICATE KEY UPDATE description = VALUES(description);

UPDATE permissions SET description = 'หัวหน้างานวิจัยฯ: มอบหมายผู้ตรวจ ตรวจงานวิจัย/สื่อนวัตกรรมทั้งหมด ให้ข้อเสนอแนะ และเปลี่ยนสถานะ'
WHERE code = 'academic.research.review_all';

INSERT INTO roles (code, name_th, description, level, is_system) VALUES
('research_reviewer', 'ผู้ตรวจงานวิจัย', 'ตรวจงานวิจัยที่หัวหน้างานวิจัยและพัฒนานวัตกรรมมอบหมาย', 7, 1)
ON DUPLICATE KEY UPDATE name_th = VALUES(name_th), description = VALUES(description);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN (
  'core.dashboard.view','core.users.read_own','core.users.update_own','core.employees.read_own','core.employees.update_own',
  'core.files.read_own','core.files.upload_own','core.notifications.read_own','core.calendar.read_all',
  'core.service_rooms.read_all','core.pdpa.request_own',
  'academic.research.submit_own','academic.research.review_assigned')
WHERE r.code = 'research_reviewer';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code = 'academic.research.review_assigned'
WHERE r.code = 'super_admin';

COMMIT;
