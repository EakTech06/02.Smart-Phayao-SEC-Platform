-- ยกเลิกการตั้งค่าวันที่เริ่มต้น/สิ้นสุดปีการศึกษา (วันที่ใน academic_years คงเดิม)
DELETE FROM settings WHERE setting_key IN ('academic_year.start_date', 'academic_year.end_date');
