<?php

declare(strict_types=1);

namespace Modules\Academic\Services;

use Core\Audit;
use Core\Auth;
use Core\Crypto;
use Core\Database;
use Core\Exceptions\HttpException;
use Core\Exceptions\ValidationException;
use Modules\CoreAdmin\Services\NotificationService;

/**
 * ติดต่อผู้วิจัย / ข้อเสนอแนะจากบุคคลทั่วไป (หน้าสาธารณะ)
 * - ไม่เปิดเผยอีเมลผู้วิจัย: ข้อความส่งถึงกล่องข้อความในระบบ + แจ้งเตือนผู้วิจัย ผู้วิจัยเลือกตอบกลับเองทางอีเมลของผู้ส่ง
 * - กันสแปม: ช่องล่อบอต (honeypot), โทเคนเวลาที่ลงลายมือชื่อ (ส่งเร็วเกิน/เก่าเกินไม่รับ), คำถามบวกเลข,
 *   จำกัดจำนวนต่อผู้ส่งต่อวัน (visitor_hash ไม่เก็บ IP) และต่อผลงานต่อวัน, จำกัดจำนวนลิงก์ในข้อความ
 * - อีเมลผู้ส่งเข้ารหัสด้วย Core\Crypto
 */
final class PublicContactService
{
    public const MIN_SECONDS = 4;
    public const MAX_SECONDS = 7200;
    public const PER_VISITOR_DAY = 3;
    public const PER_PUBLICATION_DAY = 20;
    public const MAX_LINKS = 2;

    /** @return array{question: string, token: string} */
    public static function challenge(int $pubId, ?int $now = null): array
    {
        $a = random_int(1, 9);
        $b = random_int(1, 9);
        $payload = $pubId . '.' . ($now ?? time()) . '.' . $a . '.' . $b;
        // เข้ารหัสแบบ AES-GCM: บอตอ่านคำตอบจากโทเคนไม่ได้ และแก้ไขโทเคนไม่ได้
        $token = Crypto::encrypt($payload);

        return ['question' => "{$a} บวก {$b} เท่ากับเท่าไร", 'token' => $token];
    }

    /**
     * รับข้อความ: คืน true เมื่อบันทึก / false เมื่อเป็นบอต (ทำเหมือนสำเร็จ ไม่บอกเหตุผล)
     * @param array{name?: string, email?: string, org?: string, message?: string, answer?: string, token?: string, website?: string} $data
     */
    public static function submit(array $pub, array $data, string $ip, string $ua, ?int $now = null): bool
    {
        $now ??= time();
        $pubId = (int) $pub['id'];
        if (trim((string) ($data['website'] ?? '')) !== '') {
            Audit::log('research.contact_spam', 'academic', 'research_publications', $pubId, null, ['reason' => 'honeypot']);

            return false;
        }
        $errors = [];
        $challenge = self::verifyToken((string) ($data['token'] ?? ''), $pubId);
        if ($challenge === null) {
            throw new ValidationException(['answer' => ['แบบฟอร์มหมดอายุ กรุณาลองส่งใหม่อีกครั้ง']]);
        }
        $age = $now - $challenge['ts'];
        if ($age < self::MIN_SECONDS) {
            throw new ValidationException(['answer' => ['ส่งเร็วเกินไป กรุณาตรวจข้อความแล้วส่งใหม่อีกครั้ง']]);
        }
        if ($age > self::MAX_SECONDS) {
            throw new ValidationException(['answer' => ['แบบฟอร์มหมดอายุ กรุณาลองส่งใหม่อีกครั้ง']]);
        }
        if (trim((string) ($data['answer'] ?? '')) !== (string) ($challenge['a'] + $challenge['b'])) {
            $errors['answer'][] = 'คำตอบไม่ถูกต้อง';
        }
        $name = trim((string) preg_replace('/\s+/u', ' ', (string) ($data['name'] ?? '')));
        $email = trim((string) ($data['email'] ?? ''));
        $org = trim((string) preg_replace('/\s+/u', ' ', (string) ($data['org'] ?? '')));
        $message = trim(str_replace("\r\n", "\n", (string) ($data['message'] ?? '')));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 150) {
            $errors['name'][] = 'กรุณากรอกชื่อ 2-150 ตัวอักษร';
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 191) {
            $errors['email'][] = 'กรุณากรอกอีเมลที่ถูกต้อง (ใช้สำหรับให้ผู้วิจัยตอบกลับ)';
        }
        if (mb_strlen($org) > 200) {
            $errors['org'][] = 'หน่วยงานไม่เกิน 200 ตัวอักษร';
        }
        if (mb_strlen($message) < 10 || mb_strlen($message) > 2000) {
            $errors['message'][] = 'กรุณาพิมพ์ข้อความ 10-2,000 ตัวอักษร';
        } elseif (preg_match_all('~https?://|www\.~i', $message) > self::MAX_LINKS) {
            $errors['message'][] = 'ข้อความมีลิงก์มากเกินไป (ไม่เกิน ' . self::MAX_LINKS . ' ลิงก์)';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $db = Database::instance();
        $visitor = PublicResearchService::visitorHash($ip, $ua);
        $since = date('Y-m-d H:i:s', $now - 86400);
        if ((int) $db->fetchColumn('SELECT COUNT(*) FROM research_publication_messages WHERE visitor_hash = ? AND created_at >= ?', [$visitor, $since]) >= self::PER_VISITOR_DAY
            || (int) $db->fetchColumn('SELECT COUNT(*) FROM research_publication_messages WHERE publication_id = ? AND created_at >= ?', [$pubId, $since]) >= self::PER_PUBLICATION_DAY) {
            throw new ValidationException(['message' => ['ส่งข้อความครบจำนวนที่กำหนดต่อวันแล้ว กรุณาลองใหม่ในวันถัดไป']]);
        }
        $id = $db->insert('research_publication_messages', [
            'publication_id' => $pubId,
            'sender_name' => mb_substr($name, 0, 150),
            'sender_email_enc' => Crypto::encrypt($email),
            'sender_org' => $org !== '' ? mb_substr($org, 0, 200) : null,
            'message' => $message,
            'visitor_hash' => $visitor,
        ]);
        Audit::log('research.contact_received', 'academic', 'research_publication_messages', $id, null, ['publication_id' => $pubId]);
        $owner = (int) $db->fetchColumn(
            'SELECT s.owner_user_id FROM research_publications p JOIN ' . PublicationService::SOURCE_SQL . ' s ON s.doc_type = p.doc_type AND s.doc_id = p.doc_id WHERE p.id = ?',
            [$pubId]
        );
        NotificationService::notify([$owner], PublicationLookup::NOTIFY_TYPE,
            'มีผู้สนใจติดต่อเรื่อง "' . mb_substr((string) $pub['title'], 0, 100) . '"',
            'จาก ' . $name . ($org !== '' ? ' (' . $org . ')' : '') . ' · ' . mb_substr($message, 0, 200),
            '/academic/research/messages#m' . $id, true);

        return true;
    }

    // ---------------------------------------------------------------- กล่องข้อความของผู้วิจัย

    /** ข้อความถึงผลงานของผู้ใช้ (ถอดรหัสอีเมลผู้ส่งให้เจ้าของงานเท่านั้น) */
    public static function inbox(?int $userId = null): array
    {
        $userId ??= (int) Auth::id();
        $rows = Database::instance()->fetchAll(
            'SELECT m.*, p.doc_type, p.doc_id, s.title FROM research_publication_messages m
             JOIN research_publications p ON p.id = m.publication_id
             JOIN ' . PublicationService::SOURCE_SQL . ' s ON s.doc_type = p.doc_type AND s.doc_id = p.doc_id
             WHERE s.owner_user_id = ? ORDER BY m.id DESC LIMIT 300',
            [$userId]
        );
        foreach ($rows as &$r) {
            try {
                $r['sender_email'] = Crypto::decrypt((string) $r['sender_email_enc']);
            } catch (\Throwable) {
                $r['sender_email'] = '';
            }
            unset($r['sender_email_enc'], $r['visitor_hash']);
        }

        return $rows;
    }

    public static function unreadCount(?int $userId = null): int
    {
        return (int) Database::instance()->fetchColumn(
            'SELECT COUNT(*) FROM research_publication_messages m JOIN research_publications p ON p.id = m.publication_id
             JOIN ' . PublicationService::SOURCE_SQL . ' s ON s.doc_type = p.doc_type AND s.doc_id = p.doc_id
             WHERE s.owner_user_id = ? AND m.read_at IS NULL',
            [$userId ?? (int) Auth::id()]
        );
    }

    /** ทำเครื่องหมายอ่านแล้ว (เฉพาะข้อความถึงงานของตนเอง) */
    public static function markRead(array $ids, ?int $userId = null): void
    {
        $ids = array_values(array_filter(array_map('intval', $ids), static fn (int $i): bool => $i > 0));
        if ($ids === []) {
            return;
        }
        Database::instance()->query(
            'UPDATE research_publication_messages m JOIN research_publications p ON p.id = m.publication_id
             JOIN ' . PublicationService::SOURCE_SQL . ' s ON s.doc_type = p.doc_type AND s.doc_id = p.doc_id
             SET m.read_at = ? WHERE s.owner_user_id = ? AND m.read_at IS NULL AND m.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
            array_merge([Database::now(), $userId ?? (int) Auth::id()], $ids)
        );
    }

    /** ลบข้อความ (เจ้าของงาน) */
    public static function delete(int $id, ?int $userId = null): void
    {
        $db = Database::instance();
        $ok = $db->fetchColumn(
            'SELECT m.id FROM research_publication_messages m JOIN research_publications p ON p.id = m.publication_id
             JOIN ' . PublicationService::SOURCE_SQL . ' s ON s.doc_type = p.doc_type AND s.doc_id = p.doc_id
             WHERE m.id = ? AND s.owner_user_id = ?',
            [$id, $userId ?? (int) Auth::id()]
        );
        if ($ok === null) {
            throw new HttpException(404);
        }
        $db->delete('research_publication_messages', ['id' => $id]);
        Audit::log('research.contact_deleted', 'academic', 'research_publication_messages', $id);
    }

    // ---------------------------------------------------------------- ภายใน

    /** @return array{ts: int, a: int, b: int}|null */
    private static function verifyToken(string $token, int $pubId): ?array
    {
        if ($token === '' || strlen($token) > 200) {
            return null;
        }
        try {
            $payload = Crypto::decrypt($token);
        } catch (\Throwable) {
            return null;
        }
        if (preg_match('/^(\d+)\.(\d+)\.([1-9])\.([1-9])$/', $payload, $m) !== 1 || (int) $m[1] !== $pubId) {
            return null;
        }

        return ['ts' => (int) $m[2], 'a' => (int) $m[3], 'b' => (int) $m[4]];
    }
}
