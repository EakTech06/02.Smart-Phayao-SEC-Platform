-- ยกเลิกรูปแบบที่ประทับเพิ่มเติม (ตำแหน่งกรอบเพิ่มเติมที่บันทึกไว้จะหายไป · ไฟล์ที่ลงนามแล้วไม่เปลี่ยนแปลง)
ALTER TABLE budget_service_report_sign_boxes
  DROP COLUMN IF EXISTS extras;
