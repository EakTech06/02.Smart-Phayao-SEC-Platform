-- งานวิจัยและพัฒนานวัตกรรม ระยะที่ 4: แจ้งเตือนผ่าน Telegram
-- ผู้ใช้เชื่อมบัญชี Telegram กับ Bot ของระบบจากหน้าโปรไฟล์ แล้วได้รับการแจ้งเตือนเดียวกับกระดิ่งในระบบ

-- บัญชี Telegram ที่เชื่อมแล้ว (1 ผู้ใช้ : 1 แชต)
CREATE TABLE IF NOT EXISTS user_telegram (
  user_id INT UNSIGNED NOT NULL,
  chat_id BIGINT NOT NULL,
  tg_username VARCHAR(64) NULL,
  tg_name VARCHAR(128) NULL,
  is_enabled TINYINT(1) NOT NULL DEFAULT 1,
  linked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_user_telegram_chat (chat_id),
  CONSTRAINT fk_user_telegram_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- รหัสเชื่อมบัญชีแบบใช้ครั้งเดียว (เก็บเฉพาะ hash, หมดอายุ 15 นาที)
CREATE TABLE IF NOT EXISTS telegram_link_codes (
  user_id INT UNSIGNED NOT NULL,
  code_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_telegram_link_code (code_hash),
  CONSTRAINT fk_telegram_link_codes_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- คิวข้อความ: บันทึกพร้อมการแจ้งเตือน แล้วส่งหลังตอบหน้าเว็บ / tools/telegram_worker.php ส่งซ้ำที่ค้าง
CREATE TABLE IF NOT EXISTS telegram_outbox (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  chat_id BIGINT NOT NULL,
  body TEXT NOT NULL,
  status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  last_error VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sent_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_telegram_outbox_status (status, id),
  CONSTRAINT fk_telegram_outbox_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
