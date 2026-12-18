-- เผยแพร่งานวิจัยและพัฒนานวัตกรรมสู่สาธารณะ (หน้าสาธารณะ ไม่ต้องเข้าสู่ระบบ)
--   * เผยแพร่ได้เฉพาะงานวิจัยสถานะ approved / สื่อนวัตกรรมสถานะ completed ที่ยังไม่ถูกลบ
--   * ผู้จัดทำกรอกข้อมูลเผยแพร่ + ยืนยัน PDPA แล้วขออนุมัติ → ผู้มีสิทธิ์ academic.research.publish อนุมัติ/ไม่อนุมัติ/ถอน
--   * หน้าสาธารณะตรวจทุกเงื่อนไขขณะแสดงผล (งานถูกยกเลิกอนุมัติ/ลบ จะหายจากหน้าสาธารณะทันที)

-- หมวดหมู่สาธารณะของประเภทงาน (ตัวกรอง "ประเภท" บนหน้าสาธารณะ)
ALTER TABLE research_types
  ADD COLUMN IF NOT EXISTS public_category ENUM('research', 'classroom', 'innovation', 'best_practice') NOT NULL DEFAULT 'research' AFTER kind;
UPDATE research_types SET public_category = 'innovation' WHERE kind = 'innovation';
UPDATE research_types SET public_category = 'classroom' WHERE kind = 'research' AND name LIKE '%ชั้นเรียน%';
INSERT INTO research_types (kind, public_category, name, sort_order, is_active)
VALUES ('research', 'best_practice', 'Best Practice (แนวปฏิบัติที่เป็นเลิศ)', 3, 1)
ON DUPLICATE KEY UPDATE public_category = 'best_practice';

CREATE TABLE IF NOT EXISTS research_publications (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  doc_type ENUM('research', 'innovation') NOT NULL,
  doc_id INT UNSIGNED NOT NULL,
  status ENUM('draft', 'requested', 'published', 'rejected', 'withdrawn') NOT NULL DEFAULT 'draft',
  title_en VARCHAR(300) DEFAULT NULL,
  abstract_th TEXT DEFAULT NULL,
  abstract_en TEXT DEFAULT NULL,
  keywords VARCHAR(500) DEFAULT NULL,
  objectives TEXT DEFAULT NULL,
  summary_plain TEXT DEFAULT NULL COMMENT 'สรุปผลการวิจัยภาษาเข้าใจง่าย',
  licence VARCHAR(20) NOT NULL DEFAULT 'cc-by-nc-nd',
  public_pdf_path VARCHAR(300) DEFAULT NULL COMMENT 'ไฟล์ฉบับเผยแพร่ (ตัดข้อมูลส่วนบุคคลแล้ว) ถ้าไม่มี ใช้ไฟล์ฉบับสมบูรณ์',
  public_pdf_name VARCHAR(255) DEFAULT NULL,
  public_pdf_size INT UNSIGNED DEFAULT NULL,
  public_pdf_checksum CHAR(64) DEFAULT NULL,
  cover_path VARCHAR(300) DEFAULT NULL,
  cover_alt VARCHAR(300) DEFAULT NULL,
  video_url VARCHAR(300) DEFAULT NULL COMMENT 'YouTube เท่านั้น',
  is_featured TINYINT(1) NOT NULL DEFAULT 0,
  award_text VARCHAR(300) DEFAULT NULL,
  pdpa_confirmed_at DATETIME DEFAULT NULL,
  pdpa_confirmed_by INT UNSIGNED DEFAULT NULL,
  requested_at DATETIME DEFAULT NULL,
  requested_by INT UNSIGNED DEFAULT NULL,
  decided_at DATETIME DEFAULT NULL,
  decided_by INT UNSIGNED DEFAULT NULL,
  decision_note VARCHAR(1000) DEFAULT NULL,
  published_at DATETIME DEFAULT NULL COMMENT 'อนุมัติเผยแพร่ครั้งล่าสุด',
  view_count INT UNSIGNED NOT NULL DEFAULT 0,
  download_count INT UNSIGNED NOT NULL DEFAULT 0,
  created_by INT UNSIGNED DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_research_publications_doc (doc_type, doc_id),
  KEY idx_research_publications_status (status, published_at),
  KEY idx_research_publications_featured (is_featured, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ภาพประกอบ / อินโฟกราฟิก (เข้ารหัสภาพใหม่ด้วย GD ตัด EXIF/GPS ออก)
CREATE TABLE IF NOT EXISTS research_publication_media (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  publication_id INT UNSIGNED NOT NULL,
  kind ENUM('image', 'infographic') NOT NULL DEFAULT 'image',
  storage_path VARCHAR(300) NOT NULL,
  mime_type VARCHAR(50) NOT NULL,
  width SMALLINT UNSIGNED NOT NULL,
  height SMALLINT UNSIGNED NOT NULL,
  alt_text VARCHAR(300) NOT NULL,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  uploaded_by INT UNSIGNED DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_research_publication_media_pub (publication_id, sort_order),
  CONSTRAINT fk_research_publication_media_pub FOREIGN KEY (publication_id) REFERENCES research_publications (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- นับผู้เข้าชม/ดาวน์โหลดไม่ซ้ำรายวัน (ไม่เก็บ IP: visitor_hash = HMAC รายวัน) ลบแถวเก่ากว่า 2 วันอัตโนมัติ
CREATE TABLE IF NOT EXISTS research_publication_hits (
  publication_id INT UNSIGNED NOT NULL,
  kind ENUM('view', 'download') NOT NULL,
  hit_date DATE NOT NULL,
  visitor_hash CHAR(64) NOT NULL,
  PRIMARY KEY (publication_id, kind, hit_date, visitor_hash),
  KEY idx_research_publication_hits_date (hit_date),
  CONSTRAINT fk_research_publication_hits_pub FOREIGN KEY (publication_id) REFERENCES research_publications (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ติดต่อผู้วิจัย / ข้อเสนอแนะจากสาธารณะ (อีเมลผู้ส่งเข้ารหัส · ไม่เปิดเผยอีเมลผู้วิจัย)
CREATE TABLE IF NOT EXISTS research_publication_messages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  publication_id INT UNSIGNED NOT NULL,
  sender_name VARCHAR(150) NOT NULL,
  sender_email_enc TEXT NOT NULL,
  sender_org VARCHAR(200) DEFAULT NULL,
  message TEXT NOT NULL,
  visitor_hash CHAR(64) NOT NULL,
  read_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_research_publication_messages_pub (publication_id, created_at),
  KEY idx_research_publication_messages_visitor (visitor_hash, created_at),
  CONSTRAINT fk_research_publication_messages_pub FOREIGN KEY (publication_id) REFERENCES research_publications (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permissions (code, module, resource, action, scope, description) VALUES
('academic.research.publish', 'academic', 'research', 'publish', 'all', 'อนุมัติ/ไม่อนุมัติ/ถอนการเผยแพร่งานวิจัยและสื่อนวัตกรรมสู่สาธารณะ และกำหนดผลงานเด่น')
ON DUPLICATE KEY UPDATE description = VALUES(description);
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code = 'academic.research.publish'
WHERE r.code IN ('super_admin', 'admin');
