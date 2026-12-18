<?php

declare(strict_types=1);

namespace Modules\Academic\Services;

use Core\Config;
use Core\Crypto;
use Core\Database;
use Core\Setting;
use Modules\CoreAdmin\Services\QrDynamicService;

/**
 * หน้าสาธารณะของงานวิจัยและพัฒนานวัตกรรม (ไม่ต้องเข้าสู่ระบบ)
 * แสดงเฉพาะ research_publications.status = published และงานต้นทางยังผ่านการตรวจขั้นสุดท้าย/ไม่ถูกลบ (ตรวจทุกครั้งที่อ่าน)
 * PDPA: ไม่ดึงข้อมูลผู้เรียน (จำนวน/รายชื่อ/ไฟล์ร่าง/ความเห็นผู้ตรวจ/ลายเซ็น/อีเมลผู้จัดทำ) มาแสดงเลย
 */
final class PublicResearchService
{
    public const PER_PAGE = 12;
    public const SORTS = ['latest' => 'ล่าสุด', 'popular' => 'ยอดนิยม'];

    /** คอลัมน์ที่หน้าสาธารณะใช้ได้ (ไม่มีข้อมูลผู้เรียน) */
    private const COLUMNS = 'p.id, p.doc_type, p.doc_id, p.title_en, p.abstract_th, p.abstract_en, p.keywords, p.objectives, p.summary_plain,
        p.licence, p.cover_path, p.cover_alt, p.video_url, p.is_featured, p.award_text, p.published_at, p.updated_at, p.view_count, p.download_count,
        p.public_pdf_path, p.public_pdf_name, p.public_pdf_size, p.public_pdf_checksum,
        s.title, s.academic_year_id, s.semester, s.type_id, s.disability_type, s.owner_user_id,
        t.name AS type_name, t.public_category, y.name AS year_name, y.year_be,
        oe.title_name AS owner_title, oe.first_name AS owner_first, oe.last_name AS owner_last, oe.position AS owner_position, ou.username AS owner_username,
        COALESCE(su.name_th, dp.name_th) AS unit_name';

    private static function from(): string
    {
        return 'FROM research_publications p
            JOIN ' . PublicationService::SOURCE_SQL . ' s ON s.doc_type = p.doc_type AND s.doc_id = p.doc_id
            JOIN research_types t ON t.id = s.type_id
            JOIN academic_years y ON y.id = s.academic_year_id
            JOIN users ou ON ou.id = s.owner_user_id
            LEFT JOIN employees oe ON oe.id = ou.employee_id
            LEFT JOIN departments su ON su.id = oe.service_unit_id
            LEFT JOIN departments dp ON dp.id = oe.department_id';
    }

    private static function visibleSql(): string
    {
        return "p.status = 'published' AND " . PublicationService::SOURCE_FINAL_SQL;
    }

    /**
     * ค้นหา (ชื่อเรื่อง ไทย/อังกฤษ คำสำคัญ ชื่อผู้วิจัย) + ตัวกรอง ปีการศึกษา หมวด ประเภทความพิการ
     * @param array{q?: string, year_id?: int, category?: string, disability?: string, sort?: string} $f
     * @return array{items: list<array>, total: int, page: int, pages: int}
     */
    public static function search(array $f, int $page = 1, int $perPage = self::PER_PAGE): array
    {
        $where = [self::visibleSql()];
        $params = [];
        $q = trim((string) ($f['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $where[] = "(s.title LIKE ? OR p.title_en LIKE ? OR p.keywords LIKE ? OR CONCAT(COALESCE(oe.first_name, ''), ' ', COALESCE(oe.last_name, '')) LIKE ?)";
            array_push($params, $like, $like, $like, $like);
        }
        if ((int) ($f['year_id'] ?? 0) > 0) {
            $where[] = 's.academic_year_id = ?';
            $params[] = (int) $f['year_id'];
        }
        if (isset(PublicationLookup::CATEGORIES[$f['category'] ?? ''])) {
            $where[] = 't.public_category = ?';
            $params[] = $f['category'];
        }
        if (isset(StudentLookup::DISABILITY_TYPES[$f['disability'] ?? ''])) {
            $d = $f['disability'];
            $where[] = "((s.doc_type = 'research' AND (s.disability_type = ? OR EXISTS (SELECT 1 FROM research_work_disabilities rd WHERE rd.work_id = s.doc_id AND rd.disability_type = ?)))
                OR (s.doc_type = 'innovation' AND EXISTS (SELECT 1 FROM innovation_disabilities idis WHERE idis.media_id = s.doc_id AND idis.disability_type = ?)))";
            array_push($params, $d, $d, $d);
        }
        $db = Database::instance();
        $sqlWhere = ' WHERE ' . implode(' AND ', $where);
        $total = (int) $db->fetchColumn('SELECT COUNT(*) ' . self::from() . $sqlWhere, $params);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $pages));
        $order = ($f['sort'] ?? 'latest') === 'popular'
            ? 'ORDER BY (p.view_count + 3 * p.download_count) DESC, p.published_at DESC, p.id DESC'
            : 'ORDER BY p.published_at DESC, p.id DESC';
        $items = $db->fetchAll('SELECT ' . self::COLUMNS . ' ' . self::from() . $sqlWhere . ' ' . $order
            . ' LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage), $params);

        return ['items' => array_map(self::decorate(...), $items), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /** ผลงานที่เผยแพร่อยู่ (ไม่พบ/ไม่ได้เผยแพร่ = null) */
    public static function find(int $id): ?array
    {
        $row = Database::instance()->fetch('SELECT ' . self::COLUMNS . ' ' . self::from() . ' WHERE p.id = ? AND ' . self::visibleSql(), [$id]);
        if ($row === null) {
            return null;
        }
        $row = self::decorate($row);
        $row['disabilities'] = self::disabilityLabels($row);
        $row['media'] = PublicationService::media((int) $row['id']);

        return $row;
    }

    /** ผลงานที่เกี่ยวข้อง: คำสำคัญร่วม > ประเภทความพิการเดียวกัน > หมวดเดียวกัน */
    public static function related(array $pub, int $limit = 4): array
    {
        $keywords = array_slice(array_filter(explode(', ', (string) $pub['keywords'])), 0, 5);
        $score = ['(t.public_category = ?)'];
        $params = [$pub['public_category']];
        foreach ($keywords as $k) {
            $score[] = '(p.keywords LIKE ?) * 3';
            $params[] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $k) . '%';
        }
        $score[] = '(s.type_id = ?)';
        $params[] = (int) $pub['type_id'];
        $sql = 'SELECT ' . self::COLUMNS . ', (' . implode(' + ', $score) . ') AS score ' . self::from()
            . ' WHERE ' . self::visibleSql() . ' AND p.id <> ? ORDER BY score DESC, p.published_at DESC LIMIT ' . max(1, $limit);
        $params[] = (int) $pub['id'];

        return array_map(self::decorate(...), Database::instance()->fetchAll($sql, $params));
    }

    /** ผลงานเด่น/ได้รับรางวัล (หน้าแรกสาธารณะ) */
    public static function featured(int $limit = 6): array
    {
        return array_map(self::decorate(...), Database::instance()->fetchAll(
            'SELECT ' . self::COLUMNS . ' ' . self::from() . ' WHERE ' . self::visibleSql() . ' AND (p.is_featured = 1 OR p.award_text IS NOT NULL)
             ORDER BY p.is_featured DESC, p.published_at DESC LIMIT ' . max(1, $limit)
        ));
    }

    /** ปีการศึกษาที่มีผลงานเผยแพร่ */
    public static function years(): array
    {
        return Database::instance()->fetchAll(
            'SELECT DISTINCT y.id, y.name, y.year_be ' . self::from() . ' WHERE ' . self::visibleSql() . ' ORDER BY y.year_be DESC'
        );
    }

    /** @return array{total: int, views: int, downloads: int, by_year: list<array>, by_category: array<string, int>} */
    /** @return array{total: int, views: int, downloads: int} ยอดรวมผลงานที่เผยแพร่ / เข้าชม / ดาวน์โหลด */
    public static function totals(): array
    {
        $sum = Database::instance()->fetch('SELECT COUNT(*) AS total, COALESCE(SUM(p.view_count), 0) AS views, COALESCE(SUM(p.download_count), 0) AS downloads ' . self::from() . ' WHERE ' . self::visibleSql());

        return ['total' => (int) $sum['total'], 'views' => (int) $sum['views'], 'downloads' => (int) $sum['downloads']];
    }

    public static function stats(): array
    {
        $db = Database::instance();
        $sum = self::totals();
        $byCategory = array_fill_keys(array_keys(PublicationLookup::CATEGORIES), 0);
        $byYear = [];
        foreach ($db->fetchAll('SELECT y.id, y.name, y.year_be, t.public_category, COUNT(*) AS n ' . self::from() . ' WHERE ' . self::visibleSql()
            . ' GROUP BY y.id, y.name, y.year_be, t.public_category ORDER BY y.year_be') as $r) {
            $byCategory[$r['public_category']] = ($byCategory[$r['public_category']] ?? 0) + (int) $r['n'];
            $byYear[(int) $r['id']] ??= ['id' => (int) $r['id'], 'name' => $r['name'], 'year_be' => (int) $r['year_be'], 'total' => 0, 'categories' => array_fill_keys(array_keys(PublicationLookup::CATEGORIES), 0)];
            $byYear[(int) $r['id']]['categories'][$r['public_category']] += (int) $r['n'];
            $byYear[(int) $r['id']]['total'] += (int) $r['n'];
        }

        return ['total' => (int) $sum['total'], 'views' => (int) $sum['views'], 'downloads' => (int) $sum['downloads'], 'by_year' => array_values($byYear), 'by_category' => $byCategory];
    }

    /** ทุกผลงานที่เผยแพร่ (sitemap) */
    public static function sitemapRows(): array
    {
        return Database::instance()->fetchAll('SELECT p.id, COALESCE(p.updated_at, p.published_at) AS lastmod ' . self::from() . ' WHERE ' . self::visibleSql() . ' ORDER BY p.id');
    }

    // ---------------------------------------------------------------- สถิติการเข้าชม/ดาวน์โหลด

    /**
     * นับไม่ซ้ำรายวันต่อผู้เข้าชม (ไม่เก็บ IP: visitor_hash = HMAC(วันที่|IP|User-Agent) เปลี่ยนทุกวัน) ไม่นับบอต
     * @return bool นับเพิ่มหรือไม่
     */
    public static function hit(int $pubId, string $kind, string $ip, string $ua): bool
    {
        if (!in_array($kind, ['view', 'download'], true) || QrDynamicService::isBot($ua)) {
            return false;
        }
        $db = Database::instance();
        $today = date('Y-m-d');
        $hash = hash_hmac('sha256', $today . '|' . $ip . '|' . $ua, self::secret());
        $n = $db->query('INSERT IGNORE INTO research_publication_hits (publication_id, kind, hit_date, visitor_hash) VALUES (?, ?, ?, ?)', [$pubId, $kind, $today, $hash])->rowCount();
        if ($n === 0) {
            return false;
        }
        $db->query('UPDATE research_publications SET ' . ($kind === 'view' ? 'view_count = view_count + 1' : 'download_count = download_count + 1') . ' WHERE id = ?', [$pubId]);
        if (random_int(1, 50) === 1) {
            $db->query('DELETE FROM research_publication_hits WHERE hit_date < ?', [date('Y-m-d', strtotime('-2 days'))]);
        }

        return true;
    }

    public static function visitorHash(string $ip, string $ua): string
    {
        return hash_hmac('sha256', date('Y-m-d') . '|' . $ip . '|' . $ua, self::secret());
    }

    private static function secret(): string
    {
        return hash_hmac('sha256', 'research-public-visitor', Crypto::key(), true);
    }

    // ---------------------------------------------------------------- การแสดงผล

    /** URL เต็ม: app.url (กัน Host header injection) ถ้าไม่ได้ตั้งจึงใช้โฮสต์ของคำขอ */
    public static function absoluteUrl(string $path): string
    {
        $base = rtrim((string) Config::get('app.url', ''), '/');
        if ($base === '') {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $base = $scheme . '://' . preg_replace('/[^A-Za-z0-9.\-:]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost')) . (PHP_SAPI === 'cli' ? '' : base_url());
        }

        return $base . $path;
    }

    public static function link(int $id): string
    {
        return '/research/' . $id;
    }

    /**
     * อ้างอิงแบบ APA 7 (ภาษาไทยใช้ชื่อเต็ม ไม่ใส่คำนำหน้า และปี พ.ศ.)
     * @return array{text: string, html: string}
     */
    public static function apa(array $pub): array
    {
        $author = $pub['author_name'];
        $year = (string) $pub['year_be'];
        $kind = match ($pub['public_category']) {
            'innovation' => 'รายงานการใช้สื่อนวัตกรรม',
            'best_practice' => 'รายงานแนวปฏิบัติที่เป็นเลิศ',
            default => 'รายงานการวิจัย',
        };
        $org = (string) Setting::get('org.name', config('app.org'));
        $url = self::absoluteUrl(self::link((int) $pub['id']));
        $title = rtrim((string) $pub['title'], '. ');
        $text = "{$author}. ({$year}). {$title} [{$kind}]. {$org}. {$url}";
        $html = e($author) . '. (' . e($year) . '). <i>' . e($title) . '</i> [' . e($kind) . ']. ' . e($org) . '. ' . e($url);

        return ['text' => $text, 'html' => $html];
    }

    /** @return list<string> ประเภทความพิการของกลุ่มเป้าหมาย (ระดับประเภท ไม่ใช่ข้อมูลรายบุคคล) */
    public static function disabilityLabels(array $pub): array
    {
        $db = Database::instance();
        $codes = [];
        if ($pub['doc_type'] === 'research') {
            if ($pub['disability_type'] !== null) {
                $codes[] = (string) $pub['disability_type'];
            }
            $subs = array_column($db->fetchAll('SELECT disability_type FROM research_work_disabilities WHERE work_id = ? ORDER BY disability_type', [(int) $pub['doc_id']]), 'disability_type');
        } else {
            $codes = array_column($db->fetchAll('SELECT disability_type FROM innovation_disabilities WHERE media_id = ? AND is_subtype = 0 ORDER BY disability_type', [(int) $pub['doc_id']]), 'disability_type');
            $subs = array_column($db->fetchAll('SELECT disability_type FROM innovation_disabilities WHERE media_id = ? AND is_subtype = 1 ORDER BY disability_type', [(int) $pub['doc_id']]), 'disability_type');
        }
        $label = static fn (string $c): string => StudentLookup::DISABILITY_TYPES[$c] ?? $c;
        $out = [];
        foreach ($codes as $c) {
            $out[] = $label($c) . ($c === ResearchLookup::MULTIPLE && $subs !== [] ? ' (' . implode(', ', array_map($label, $subs)) . ')' : '');
        }

        return $out;
    }

    /** ชื่อผู้วิจัย (แสดงคำนำหน้า) / ชื่อในการอ้างอิง (ไม่มีคำนำหน้า) และข้อความย่อ */
    private static function decorate(array $r): array
    {
        $first = trim((string) $r['owner_first']);
        $last = trim((string) $r['owner_last']);
        $plain = trim($first . ' ' . $last);
        $r['author_name'] = $plain !== '' ? $plain : (string) $r['owner_username'];
        $r['owner_name'] = trim((string) $r['owner_title'] . $first . ' ' . $last) ?: (string) $r['owner_username'];
        $abstract = trim((string) preg_replace('/\s+/u', ' ', (string) $r['abstract_th']));
        $r['excerpt'] = mb_strlen($abstract) > 180 ? mb_substr($abstract, 0, 177) . '…' : $abstract;
        $sem = (int) ($r['semester'] ?? 0);
        $r['term_label'] = ($sem > 0 ? 'ภาคเรียนที่ ' . $sem . ' ' : '') . $r['year_name'];
        $r['category_label'] = PublicationLookup::CATEGORIES[$r['public_category']] ?? '';
        unset($r['owner_user_id'], $r['owner_username']);

        return $r;
    }
}
