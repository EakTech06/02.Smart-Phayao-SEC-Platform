<?php

declare(strict_types=1);

namespace Modules\CoreAdmin\Services;

use Core\Audit;
use Core\Config;
use Core\Crypto;
use Core\Database;
use Core\ErrorHandler;

/**
 * แจ้งเตือนผ่าน Telegram Bot
 * - เชื่อมบัญชี: ผู้ใช้ขอรหัสใช้ครั้งเดียวจากหน้าโปรไฟล์ → เปิดลิงก์ t.me/<bot>?start=<รหัส> → Bot รับ /start <รหัส>
 * - ส่งข้อความ: NotificationService เข้าคิว telegram_outbox แล้วส่งหลังตอบหน้าเว็บ (ที่ค้าง/ล้มเหลวส่งซ้ำโดย tools/telegram_worker.php)
 */
final class TelegramService
{
    public const CODE_TTL = 900;
    public const MAX_ATTEMPTS = 5;
    private const API = 'https://api.telegram.org/bot';

    private static bool $flushRegistered = false;

    // ---------------------------------------------------------------- ค่าตั้ง

    public static function isConfigured(): bool
    {
        return self::botUsername() !== '' && (self::isLogDriver() || self::token() !== '');
    }

    public static function botUsername(): string
    {
        return ltrim(trim((string) Config::get('telegram.bot_username', '')), '@');
    }

    public static function isLogDriver(): bool
    {
        return Config::get('telegram.driver') === 'log';
    }

    private static function token(): string
    {
        return trim((string) Config::get('telegram.bot_token', ''));
    }

    /** คีย์ลับของ Webhook: ค่าที่ตั้งเอง หรือสร้างจาก app.key (A-Z a-z 0-9 _ - ตามที่ Telegram กำหนด) */
    public static function webhookSecret(): string
    {
        $own = (string) Config::get('telegram.webhook_secret', '');

        return $own !== '' ? $own : substr(hash_hmac('sha256', 'telegram-webhook', Crypto::key()), 0, 48);
    }

    // ---------------------------------------------------------------- การเชื่อมบัญชี

    public static function link(int $userId): ?array
    {
        return Database::instance()->fetch('SELECT * FROM user_telegram WHERE user_id = ?', [$userId]);
    }

    /** สร้างรหัสเชื่อมใหม่ (รหัสเดิมของผู้ใช้ใช้ไม่ได้อีก) @return array{code: string, url: string, expires_at: string} */
    public static function createLinkCode(int $userId): array
    {
        if (!self::isConfigured()) {
            throw new \RuntimeException('ผู้ดูแลระบบยังไม่ได้ตั้งค่า Telegram Bot');
        }
        $code = bin2hex(random_bytes(16));
        $expires = date('Y-m-d H:i:s', time() + self::CODE_TTL);
        $db = Database::instance();
        $db->query('DELETE FROM telegram_link_codes WHERE user_id = ? OR expires_at < NOW()', [$userId]);
        $db->insert('telegram_link_codes', ['user_id' => $userId, 'code_hash' => hash('sha256', $code), 'expires_at' => $expires]);

        return ['code' => $code, 'url' => 'https://t.me/' . rawurlencode(self::botUsername()) . '?start=' . $code, 'expires_at' => $expires];
    }

    public static function unlink(int $userId): bool
    {
        $db = Database::instance();
        $db->query('DELETE FROM telegram_link_codes WHERE user_id = ?', [$userId]);
        $link = self::link($userId);
        if ($link === null) {
            return false;
        }
        $db->query('DELETE FROM user_telegram WHERE user_id = ?', [$userId]);
        $db->query("DELETE FROM telegram_outbox WHERE user_id = ? AND status = 'pending'", [$userId]);
        Audit::log('profile.telegram_unlinked', 'core', 'user', $userId, ['chat_id' => (string) $link['chat_id']], null, $userId);

        return true;
    }

    public static function setEnabled(int $userId, bool $enabled): void
    {
        Database::instance()->query('UPDATE user_telegram SET is_enabled = ? WHERE user_id = ?', [$enabled ? 1 : 0, $userId]);
    }

    /**
     * ประมวลผลข้อความที่ Bot ได้รับ (จาก Webhook หรือ getUpdates)
     * รับเฉพาะแชตส่วนตัว: /start <รหัส> เชื่อมบัญชี, /stop ยกเลิกการเชื่อม, อื่น ๆ ตอบวิธีใช้
     */
    public static function handleUpdate(array $update): void
    {
        $msg = $update['message'] ?? null;
        if (!is_array($msg) || ($msg['chat']['type'] ?? '') !== 'private' || !isset($msg['chat']['id'])) {
            return;
        }
        $chatId = (int) $msg['chat']['id'];
        $text = trim((string) ($msg['text'] ?? ''));
        $db = Database::instance();
        $app = app_name();

        if (preg_match('/^\/start(?:@\w+)?(?:\s+([a-f0-9]{32}))?$/', $text, $m) === 1) {
            $code = $m[1] ?? '';
            $row = $code === '' ? null : $db->fetch(
                "SELECT c.user_id, COALESCE(NULLIF(TRIM(CONCAT(COALESCE(e.first_name, ''), ' ', COALESCE(e.last_name, ''))), ''), u.username) AS full_name
                 FROM telegram_link_codes c JOIN users u ON u.id = c.user_id LEFT JOIN employees e ON e.id = u.employee_id
                 WHERE c.code_hash = ? AND c.expires_at >= NOW() AND u.status = 'active' AND u.deleted_at IS NULL",
                [hash('sha256', $code)]
            );
            if ($row === null) {
                self::reply($chatId, "สวัสดีครับ นี่คือ Bot แจ้งเตือนของ <b>" . self::h($app) . "</b>\n"
                    . 'กรุณาเชื่อมบัญชีจากหน้า "โปรไฟล์ของฉัน → Telegram" ในระบบ (ลิงก์เชื่อมใช้ได้ครั้งเดียวภายใน 15 นาที)');

                return;
            }
            $userId = (int) $row['user_id'];
            $from = is_array($msg['from'] ?? null) ? $msg['from'] : [];
            $name = trim((string) ($from['first_name'] ?? '') . ' ' . (string) ($from['last_name'] ?? ''));
            $db->transaction(static function (Database $db) use ($userId, $chatId, $from, $name): void {
                $db->query('DELETE FROM telegram_link_codes WHERE user_id = ?', [$userId]);
                // 1 แชต ผูกได้ 1 บัญชี: ย้ายจากบัญชีเดิม (ถ้ามี)
                $db->query('DELETE FROM user_telegram WHERE chat_id = ? OR user_id = ?', [$chatId, $userId]);
                $db->insert('user_telegram', [
                    'user_id' => $userId,
                    'chat_id' => $chatId,
                    'tg_username' => isset($from['username']) ? mb_substr((string) $from['username'], 0, 64) : null,
                    'tg_name' => $name !== '' ? mb_substr($name, 0, 128) : null,
                    'is_enabled' => 1,
                    'linked_at' => Database::now(),
                ]);
            });
            Audit::log('profile.telegram_linked', 'core', 'user', $userId, null, ['chat_id' => (string) $chatId], $userId);
            self::reply($chatId, '✅ เชื่อมบัญชี <b>' . self::h((string) $row['full_name']) . '</b> กับ ' . self::h($app) . " เรียบร้อยแล้ว\n"
                . "คุณจะได้รับการแจ้งเตือนจากระบบทางแชตนี้\nพิมพ์ /stop เพื่อยกเลิกการเชื่อม");

            return;
        }

        if (preg_match('/^\/stop(?:@\w+)?$/', $text) === 1) {
            $userId = $db->fetchColumn('SELECT user_id FROM user_telegram WHERE chat_id = ?', [$chatId]);
            if ($userId !== false && $userId !== null) {
                self::unlink((int) $userId);
                self::reply($chatId, 'ยกเลิกการเชื่อมบัญชีแล้ว จะไม่ได้รับการแจ้งเตือนทางแชตนี้อีก');
            } else {
                self::reply($chatId, 'แชตนี้ยังไม่ได้เชื่อมกับบัญชีใดในระบบ');
            }

            return;
        }

        $linked = $db->fetchColumn('SELECT 1 FROM user_telegram WHERE chat_id = ?', [$chatId]);
        self::reply($chatId, $linked
            ? "Bot นี้ใช้ส่งการแจ้งเตือนจาก " . self::h($app) . " เท่านั้น (ตอบกลับทางแชตไม่ได้)\nพิมพ์ /stop เพื่อยกเลิกการเชื่อม"
            : 'กรุณาเชื่อมบัญชีจากหน้า "โปรไฟล์ของฉัน → Telegram" ในระบบ');
    }

    /**
     * ดึงข้อความที่ค้างจาก Bot (ใช้เมื่อไม่ได้ตั้ง Webhook) แล้วยืนยันทันทีเพื่อไม่ประมวลผลซ้ำ
     * @return int จำนวนข้อความที่ประมวลผล
     */
    public static function poll(): int
    {
        if (!self::isConfigured() || self::isLogDriver()) {
            return 0;
        }
        $lock = fopen(BASE_PATH . '/storage/logs/telegram.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            return 0; // มีคำขออื่นกำลังดึงอยู่
        }
        try {
            $updates = self::api('getUpdates', ['timeout' => 0, 'limit' => 50, 'allowed_updates' => ['message']]);
            if (!is_array($updates) || $updates === []) {
                return 0;
            }
            $last = max(array_map(static fn (array $u): int => (int) ($u['update_id'] ?? 0), $updates));
            self::api('getUpdates', ['offset' => $last + 1, 'limit' => 1, 'timeout' => 0]); // ยืนยันว่ารับแล้ว
            foreach ($updates as $u) {
                try {
                    self::handleUpdate($u);
                } catch (\Throwable $e) {
                    ErrorHandler::log($e);
                }
            }

            return count($updates);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    // ---------------------------------------------------------------- ส่งข้อความ

    /**
     * เข้าคิวการแจ้งเตือนให้ผู้รับที่เชื่อม Telegram และเปิดรับไว้ แล้วส่งหลังตอบหน้าเว็บ
     * @param list<int> $userIds
     * @return int จำนวนข้อความที่เข้าคิว
     */
    public static function queue(array $userIds, string $title, ?string $message, ?string $link): int
    {
        if ($userIds === [] || !self::isConfigured()) {
            return 0;
        }
        $db = Database::instance();
        $in = implode(',', array_fill(0, count($userIds), '?'));
        $rows = $db->fetchAll("SELECT user_id, chat_id FROM user_telegram WHERE is_enabled = 1 AND user_id IN ({$in})", array_values($userIds));
        if ($rows === []) {
            return 0;
        }
        $body = self::format($title, $message, $link);
        foreach ($rows as $r) {
            $db->insert('telegram_outbox', ['user_id' => (int) $r['user_id'], 'chat_id' => (int) $r['chat_id'], 'body' => $body]);
        }
        self::flushAfterResponse();

        return count($rows);
    }

    /** ส่งข้อความในคิว (เก่าก่อน) หยุดเมื่อเครือข่ายใช้ไม่ได้ @return int จำนวนที่ส่งสำเร็จ */
    public static function flush(int $max = 20): int
    {
        if (!self::isConfigured()) {
            return 0;
        }
        $db = Database::instance();
        $rows = $db->fetchAll(
            "SELECT id, chat_id, body, attempts FROM telegram_outbox WHERE status = 'pending' AND attempts < ? ORDER BY id LIMIT " . max(1, min(200, $max)),
            [self::MAX_ATTEMPTS]
        );
        $sent = 0;
        foreach ($rows as $r) {
            // จองแถวก่อนส่ง กันสองคำขอส่งข้อความเดียวกันซ้ำ
            $claimed = $db->query(
                "UPDATE telegram_outbox SET attempts = attempts + 1 WHERE id = ? AND status = 'pending' AND attempts = ?",
                [(int) $r['id'], (int) $r['attempts']]
            )->rowCount();
            if ($claimed !== 1) {
                continue;
            }
            try {
                self::sendNow((int) $r['chat_id'], (string) $r['body']);
                $db->query("UPDATE telegram_outbox SET status = 'sent', sent_at = NOW(), last_error = NULL WHERE id = ?", [(int) $r['id']]);
                $sent++;
            } catch (TelegramException $e) {
                $final = $e->permanent || (int) $r['attempts'] + 1 >= self::MAX_ATTEMPTS;
                $db->query('UPDATE telegram_outbox SET status = ?, last_error = ? WHERE id = ?',
                    [$final ? 'failed' : 'pending', mb_substr($e->getMessage(), 0, 255), (int) $r['id']]);
                if ($e->blocked) {
                    // ผู้ใช้บล็อก Bot หรือลบแชต: หยุดส่งจนกว่าจะเชื่อมใหม่
                    $db->query('UPDATE user_telegram SET is_enabled = 0 WHERE chat_id = ?', [(int) $r['chat_id']]);
                }
                if ($e->network) {
                    break;
                }
            }
        }

        return $sent;
    }

    /** ส่งข้อความหลังส่งหน้าเว็บให้ผู้ใช้แล้ว (ไม่ทำให้หน้าเว็บช้า) */
    private static function flushAfterResponse(): void
    {
        if (self::$flushRegistered || PHP_SAPI === 'cli') {
            return; // CLI (cron/ทดสอบ) เรียก flush() เอง
        }
        self::$flushRegistered = true;
        register_shutdown_function(static function (): void {
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            } else {
                while (ob_get_level() > 0) {
                    @ob_end_flush();
                }
                @flush();
            }
            ignore_user_abort(true);
            try {
                self::flush(20);
            } catch (\Throwable $e) {
                ErrorHandler::log($e);
            }
        });
    }

    /** ส่งข้อความทันที (HTML) @throws TelegramException */
    public static function sendNow(int $chatId, string $html): void
    {
        if (self::isLogDriver()) {
            $dir = BASE_PATH . '/storage/logs';
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            file_put_contents($dir . '/telegram.log', sprintf("[%s] chat=%d\n%s\n\n", date('c'), $chatId, $html), FILE_APPEND | LOCK_EX);

            return;
        }
        self::api('sendMessage', ['chat_id' => $chatId, 'text' => $html, 'parse_mode' => 'HTML', 'link_preview_options' => ['is_disabled' => true]]);
    }

    /** ข้อความแจ้งเตือนรูปแบบ HTML ของ Telegram (escape ทุกส่วนที่มาจากข้อมูล) */
    public static function format(string $title, ?string $message, ?string $link): string
    {
        $out = '🔔 <b>' . self::h(mb_substr($title, 0, 255)) . '</b>';
        if ($message !== null && trim($message) !== '') {
            $out .= "\n" . self::h(mb_substr(trim($message), 0, 1500));
        }
        $link = NotificationService::safeLink($link);
        if ($link !== null) {
            // แสดง URL เต็มเป็นข้อความ: Telegram ตัด href ที่ไม่ใช่โดเมนสาธารณะ (เช่น localhost) ทิ้ง อย่างน้อยผู้รับยังเห็น/คัดลอกลิงก์ได้
            $url = self::h(NotificationService::absoluteUrl($link));
            $out .= "\n\n🔗 เปิดในระบบ: " . '<a href="' . $url . '">' . $url . '</a>';
        }

        return $out . "\n<i>— " . self::h(app_name()) . '</i>';
    }

    // ---------------------------------------------------------------- ผู้ดูแลระบบ

    /** @return array{bot: array, webhook: array} */
    public static function status(): array
    {
        return ['bot' => (array) self::api('getMe'), 'webhook' => (array) self::api('getWebhookInfo')];
    }

    public static function setWebhook(string $url): void
    {
        if (!str_starts_with($url, 'https://')) {
            throw new TelegramException('Webhook ต้องเป็น https:// (โฮสต์ต้องมีใบรับรอง SSL) ถ้ายังไม่มีให้ใช้แบบดึงข้อความเอง');
        }
        self::api('setWebhook', ['url' => $url, 'secret_token' => self::webhookSecret(), 'allowed_updates' => ['message'], 'drop_pending_updates' => false]);
    }

    public static function deleteWebhook(): void
    {
        self::api('deleteWebhook', ['drop_pending_updates' => false]);
    }

    /** @throws TelegramException */
    private static function api(string $method, array $params = []): mixed
    {
        if (self::isLogDriver()) {
            throw new TelegramException('โหมด log ไม่เชื่อมต่อ Telegram จริง (telegram.driver = log)', permanent: true);
        }
        $token = self::token();
        if ($token === '') {
            throw new TelegramException('ยังไม่ได้ตั้งค่า telegram.bot_token ใน config/local.php', permanent: true);
        }
        $ch = curl_init(self::API . $token . '/' . $method);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode((object) $params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => (int) Config::get('telegram.timeout', 8),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $raw = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            // ไม่ใส่ URL ในข้อความ (มี token)
            throw new TelegramException('เชื่อมต่อ api.telegram.org ไม่สำเร็จ: ' . str_replace($token, '***', $error), network: true);
        }
        $res = json_decode((string) $raw, true);
        if (!is_array($res)) {
            throw new TelegramException('Telegram ตอบกลับไม่ใช่ JSON', network: true);
        }
        if (($res['ok'] ?? false) !== true) {
            $code = (int) ($res['error_code'] ?? 0);
            $desc = (string) ($res['description'] ?? 'ไม่ทราบสาเหตุ');
            throw new TelegramException("Telegram {$code}: {$desc}",
                permanent: in_array($code, [400, 401, 403, 404], true),
                blocked: $code === 403 || ($code === 400 && str_contains($desc, 'chat not found')),
                network: $code === 401 || $code >= 500);
        }

        return $res['result'] ?? null;
    }

    /** ตอบกลับในแชต: ส่งไม่สำเร็จไม่ทำให้การเชื่อมบัญชีล้ม */
    private static function reply(int $chatId, string $html): void
    {
        try {
            self::sendNow($chatId, $html);
        } catch (TelegramException $e) {
            error_log('[telegram reply] ' . $e->getMessage());
        }
    }

    private static function h(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
