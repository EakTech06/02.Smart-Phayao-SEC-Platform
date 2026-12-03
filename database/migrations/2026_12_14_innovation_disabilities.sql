-- สื่อนวัตกรรม: คู่มือการใช้สื่อเก็บเฉพาะ "ประเภทความพิการที่ใช้กับสื่อ" (เลือกได้หลายประเภท) ไม่เก็บจำนวนตามแผน
--   is_subtype = 0  ประเภทความพิการที่เลือก (9 ประเภท)
--   is_subtype = 1  ประเภทย่อยของ "บุคคลพิการซ้อน" (อย่างน้อย 2 ประเภท จาก 8 ประเภท)
-- จำนวนใช้จริง (รายงานการใช้สื่อ) ยังเก็บใน innovation_targets phase = 'actual' ตามเดิม
-- แถว phase = 'planned' เดิมคงไว้เป็นประวัติ (ระบบไม่อ่านแล้ว)

CREATE TABLE IF NOT EXISTS innovation_disabilities (
  media_id INT UNSIGNED NOT NULL,
  disability_type VARCHAR(30) NOT NULL,
  is_subtype TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (media_id, is_subtype, disability_type),
  KEY idx_innovation_disabilities_type (disability_type),
  CONSTRAINT fk_innovation_disabilities_media FOREIGN KEY (media_id) REFERENCES innovation_media (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ประเภทที่เคยวางแผนจำนวนไว้ → ประเภทที่เลือก
INSERT IGNORE INTO innovation_disabilities (media_id, disability_type, is_subtype)
SELECT media_id, disability_type, 0 FROM innovation_targets WHERE phase = 'planned' AND target_count > 0;
