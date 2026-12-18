-- ยกเลิกการเผยแพร่งานวิจัยสู่สาธารณะ (ไฟล์ใน storage/research/pub/ ต้องลบเองถ้าต้องการ)
DELETE rp FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE p.code = 'academic.research.publish';
DELETE FROM user_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE code = 'academic.research.publish');
DELETE FROM permissions WHERE code = 'academic.research.publish';
DROP TABLE IF EXISTS research_publication_messages;
DROP TABLE IF EXISTS research_publication_hits;
DROP TABLE IF EXISTS research_publication_media;
DROP TABLE IF EXISTS research_publications;
-- ประเภท Best Practice: ลบได้เฉพาะเมื่อยังไม่มีงานใช้
DELETE t FROM research_types t LEFT JOIN research_works w ON w.type_id = t.id
WHERE t.public_category = 'best_practice' AND w.id IS NULL;
ALTER TABLE research_types DROP COLUMN IF EXISTS public_category;
