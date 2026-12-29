-- ยกเลิกการเลือกรูปแบบลายเซ็น (กลับไปประทับเฉพาะลายเซ็น)
ALTER TABLE users
  DROP COLUMN IF EXISTS signature_style;
