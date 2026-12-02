<?php

declare(strict_types=1);

namespace Modules\Academic\Services;

use Core\Audit;
use Core\Auth;
use Core\Database;
use Core\Exceptions\HttpException;
use Core\Exceptions\ValidationException;
use Core\Pdf\PdfException;
use Core\Pdf\PdfStamper;

/**
 * ข้อเสนอแนะที่ผู้ตรวจเขียนลงไฟล์ PDF (ปากกา ไฮไลต์ ข้อความ)
 * - เบราว์เซอร์วาดเป็นภาพโปร่งใสเฉพาะส่วนที่มีการเขียนของแต่ละหน้า แล้วระบบประทับลงบนไฟล์ต้นฉบับ (incremental update ไฟล์เดิมไม่เปลี่ยน)
 * - 1 ชุดต่อ เวอร์ชัน + ผู้ตรวจ บันทึกซ้ำได้ระหว่างรอตรวจ (สร้างไฟล์ใหม่ทุกครั้ง ไม่เขียนทับ)
 * - data = รายการเส้น/ข้อความ (พิกัดสัดส่วนของหน้า) สำหรับเปิดแก้ไขต่อ
 */
final class ResearchAnnotationService
{
    public const MAX_DATA_BYTES = 2 * 1024 * 1024;
    public const MAX_IMAGES_BYTES = 12 * 1024 * 1024;
    public const MAX_ITEMS = 3000;
    public const MAX_IMAGE_PX = 2600;

    /** เขียนข้อเสนอแนะได้: ผู้ตรวจของงานนี้ ระหว่างรอตรวจ และไฟล์ล่าสุดเป็น PDF */
    public static function canAnnotate(array $work, ?array $version = null): bool
    {
        $version ??= ResearchService::currentVersion($work);

        return $version !== null && $version['mime_type'] === 'application/pdf'
            && in_array($work['status'], ResearchLookup::PENDING_REVIEW, true)
            && ResearchService::canReviewWork($work);
    }

    /** ไฟล์ข้อเสนอแนะทุกชุดของงาน (ล่าสุดก่อน) */
    public static function forWork(int $workId): array
    {
        return Database::instance()->fetchAll(
            "SELECT a.id, a.version_id, a.user_id, a.item_count, a.size_bytes, a.created_at, a.updated_at, v.version_no, v.phase,
                    COALESCE(NULLIF(TRIM(CONCAT(COALESCE(e.title_name, ''), COALESCE(e.first_name, ''), ' ', COALESCE(e.last_name, ''))), ''), u.username) AS user_name
             FROM research_annotations a
             JOIN research_versions v ON v.id = a.version_id
             LEFT JOIN users u ON u.id = a.user_id LEFT JOIN employees e ON e.id = u.employee_id
             WHERE a.work_id = ? ORDER BY v.version_no DESC, COALESCE(a.updated_at, a.created_at) DESC",
            [$workId]
        );
    }

    public static function mine(int $versionId, int $userId): ?array
    {
        return Database::instance()->fetch('SELECT * FROM research_annotations WHERE version_id = ? AND user_id = ?', [$versionId, $userId]);
    }

    public static function find(int $workId, int $id): array
    {
        return Database::instance()->fetch('SELECT * FROM research_annotations WHERE id = ? AND work_id = ?', [$id, $workId])
            ?? throw new HttpException(404);
    }

    /**
     * บันทึกข้อเสนอแนะบน PDF ของเวอร์ชันล่าสุด
     * @param string $data JSON {"pages": {"1": [item, ...]}}
     * @param string $images JSON [{page, x, y, w, h, png: "data:image/png;base64,..."}] ภาพเฉพาะส่วนที่เขียนของแต่ละหน้า
     * @return array|null แถวที่บันทึก (null = ลบชุดข้อเสนอแนะเพราะไม่มีการเขียน)
     */
    public static function save(array $work, string $data, string $images): ?array
    {
        $version = ResearchService::currentVersion($work);
        if (!self::canAnnotate($work, $version)) {
            throw new HttpException(403);
        }
        $userId = (int) Auth::id();
        [$json, $count] = self::parseData($data);
        $db = Database::instance();
        $existing = self::mine((int) $version['id'], $userId);

        if ($count === 0) {
            if ($existing !== null) {
                $db->delete('research_annotations', ['id' => (int) $existing['id']]);
                Audit::log('research.annotation_cleared', 'academic', 'research_annotations', (int) $existing['id'], null, ['work_id' => (int) $work['id']]);
            }

            return null;
        }

        $source = ResearchStorage::read($version);
        try {
            $stamper = new PdfStamper($source);
            $pageCount = $stamper->reader()->pageCount();
            $items = self::parseImages($images, $pageCount);
            if ($items === []) {
                throw new ValidationException(['annotations' => ['ไม่พบข้อมูลภาพของข้อเสนอแนะ กรุณาลองบันทึกอีกครั้ง']]);
            }
            $bytes = $stamper->stamp($items);
        } catch (PdfException $e) {
            throw new ValidationException(['annotations' => ['เขียนข้อเสนอแนะลงไฟล์ PDF นี้ไม่ได้ (' . $e->getMessage() . ')']]);
        } finally {
            foreach ($items ?? [] as $item) {
                imagedestroy($item['image']);
            }
        }
        $stored = ResearchStorage::storeBytes($bytes, (string) (int) $work['id'], 'v' . (int) $version['version_no'] . '_a' . $userId);

        $row = ['data' => $json, 'item_count' => $count] + $stored;
        if ($existing !== null) {
            $db->update('research_annotations', $row, ['id' => (int) $existing['id']]);
            $id = (int) $existing['id'];
        } else {
            $id = $db->insert('research_annotations', $row + [
                'work_id' => (int) $work['id'],
                'version_id' => (int) $version['id'],
                'user_id' => $userId,
            ]);
        }
        Audit::log('research.annotation_saved', 'academic', 'research_annotations', $id, null,
            ['work_id' => (int) $work['id'], 'version' => (int) $version['version_no'], 'items' => $count]);

        return self::find((int) $work['id'], $id);
    }

    /** ตรวจโครงสร้าง data @return array{0: string, 1: int} [JSON ที่จัดรูปแล้ว, จำนวนรายการ] */
    public static function parseData(string $raw): array
    {
        if (strlen($raw) > self::MAX_DATA_BYTES) {
            throw new ValidationException(['annotations' => ['ข้อเสนอแนะมีขนาดใหญ่เกินไป']]);
        }
        $decoded = json_decode($raw, true);
        $pages = is_array($decoded) && is_array($decoded['pages'] ?? null) ? $decoded['pages'] : null;
        if ($pages === null) {
            throw new ValidationException(['annotations' => ['ข้อมูลข้อเสนอแนะไม่ถูกต้อง']]);
        }
        $clean = [];
        $count = 0;
        foreach ($pages as $page => $items) {
            if (!is_array($items) || preg_match('/^\d{1,4}$/', (string) $page) !== 1) {
                continue;
            }
            foreach ($items as $item) {
                $item = self::cleanItem($item);
                if ($item !== null) {
                    $clean[(string) (int) $page][] = $item;
                    $count++;
                }
            }
        }
        if ($count > self::MAX_ITEMS) {
            throw new ValidationException(['annotations' => ['ข้อเสนอแนะมีจำนวนมากเกินไป (ไม่เกิน ' . self::MAX_ITEMS . ' รายการ)']]);
        }

        return [json_encode(['pages' => (object) $clean], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $count];
    }

    /** รายการที่รองรับ: pen/hl (เส้น), text (ข้อความ) */
    private static function cleanItem(mixed $item): ?array
    {
        if (!is_array($item) || !in_array($item['t'] ?? null, ['pen', 'hl', 'text'], true)) {
            return null;
        }
        $num = static fn (mixed $v): float => is_numeric($v) ? max(0.0, min(1.0, round((float) $v, 5))) : 0.0;
        $color = is_string($item['c'] ?? null) && preg_match('/^#[0-9a-fA-F]{6}$/', $item['c']) === 1 ? strtolower($item['c']) : '#dc3545';
        if ($item['t'] === 'text') {
            $text = trim(mb_substr((string) ($item['text'] ?? ''), 0, 1000));
            if ($text === '') {
                return null;
            }

            return ['t' => 'text', 'x' => $num($item['x'] ?? 0), 'y' => $num($item['y'] ?? 0), 's' => max(0.008, $num($item['s'] ?? 0.02)), 'c' => $color, 'text' => $text];
        }
        $points = [];
        foreach (array_slice(is_array($item['pts'] ?? null) ? $item['pts'] : [], 0, 5000) as $p) {
            if (is_array($p) && count($p) >= 2) {
                $points[] = [$num($p[0]), $num($p[1])];
            }
        }
        if ($points === []) {
            return null;
        }

        return ['t' => $item['t'], 'c' => $color, 'w' => max(0.0005, $num($item['w'] ?? 0.003)), 'pts' => $points];
    }

    /** @return list<array{page: int, x: float, y: float, w: float, h: float, image: \GdImage}> */
    private static function parseImages(string $raw, int $pageCount): array
    {
        if (strlen($raw) > self::MAX_IMAGES_BYTES * 1.4) {
            throw new ValidationException(['annotations' => ['ภาพข้อเสนอแนะมีขนาดใหญ่เกินไป']]);
        }
        $list = json_decode($raw, true);
        if (!is_array($list)) {
            throw new ValidationException(['annotations' => ['ข้อมูลภาพข้อเสนอแนะไม่ถูกต้อง']]);
        }
        $items = [];
        $total = 0;
        foreach (array_slice($list, 0, 500) as $img) {
            if (!is_array($img)) {
                continue;
            }
            $page = (int) ($img['page'] ?? 0);
            $png = (string) ($img['png'] ?? '');
            if ($page < 1 || $page > $pageCount || !str_starts_with($png, 'data:image/png;base64,')) {
                throw new ValidationException(['annotations' => ['ข้อมูลภาพข้อเสนอแนะไม่ถูกต้อง']]);
            }
            $bin = base64_decode(substr($png, 22), true);
            $total += $bin === false ? 0 : strlen($bin);
            if ($bin === false || !str_starts_with($bin, "\x89PNG\r\n\x1a\n") || $total > self::MAX_IMAGES_BYTES) {
                throw new ValidationException(['annotations' => ['ภาพข้อเสนอแนะไม่ถูกต้องหรือใหญ่เกินไป']]);
            }
            $size = @getimagesizefromstring($bin);
            if ($size === false || $size[0] < 1 || $size[1] < 1 || $size[0] > self::MAX_IMAGE_PX || $size[1] > self::MAX_IMAGE_PX) {
                throw new ValidationException(['annotations' => ['ภาพข้อเสนอแนะมีขนาดไม่ถูกต้อง']]);
            }
            $gd = @imagecreatefromstring($bin);
            if (!$gd instanceof \GdImage) {
                throw new ValidationException(['annotations' => ['อ่านภาพข้อเสนอแนะไม่ได้']]);
            }
            $f = static fn (string $k): float => is_numeric($img[$k] ?? null) ? max(0.0, min(1.0, (float) $img[$k])) : 0.0;
            $x = $f('x');
            $y = $f('y');
            $items[] = ['page' => $page, 'x' => $x, 'y' => $y, 'w' => max(0.001, min(1 - $x, $f('w'))), 'h' => max(0.001, min(1 - $y, $f('h'))), 'image' => $gd];
        }

        return $items;
    }
}
