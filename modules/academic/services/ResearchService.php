<?php

declare(strict_types=1);

namespace Modules\Academic\Services;

use Core\Audit;
use Core\Auth;
use Core\Database;
use Core\Exceptions\HttpException;
use Core\Exceptions\ValidationException;
use Core\Rbac;
use Modules\CoreAdmin\Services\NotificationService;

/**
 * งานวิจัย: ภาคเรียนละ 1 เรื่อง ส่ง 2 รอบ (รอบที่ 1 โครงร่าง → รอบที่ 2 ฉบับสมบูรณ์) ไม่มีการลงนาม
 * - ครู (submit_own) เห็นรายละเอียด/ไฟล์ได้เฉพาะงานของตนเอง
 * - หัวหน้างานวิจัยฯ (review_all) เห็นทุกงาน มอบหมาย/เปลี่ยนผู้ตรวจ และตรวจเองได้
 * - ผู้ตรวจ (review_assigned) เห็นและตรวจเฉพาะงานที่ได้รับมอบหมาย
 * - read_all เห็นทุกงาน (ยกเว้นร่างของผู้อื่น)
 */
final class ResearchService
{
    public const OWNER_NAME_SQL = "COALESCE(NULLIF(TRIM(CONCAT(COALESCE(oe.title_name, ''), COALESCE(oe.first_name, ''), ' ', COALESCE(oe.last_name, ''))), ''), ou.username)";
    private const REVIEWER_NAME_SQL = "COALESCE(NULLIF(TRIM(CONCAT(COALESCE(re.title_name, ''), COALESCE(re.first_name, ''), ' ', COALESCE(re.last_name, ''))), ''), ru.username)";

    // ---------------------------------------------------------------- สิทธิ์

    public static function canSubmit(?int $userId = null): bool
    {
        return Rbac::can(ResearchLookup::PERM_SUBMIT, $userId);
    }

    public static function canReadAll(?int $userId = null): bool
    {
        return Rbac::can(ResearchLookup::PERM_READ_ALL, $userId);
    }

    /** หัวหน้างานวิจัยฯ: ตรวจทุกงาน และมอบหมายผู้ตรวจ (สื่อนวัตกรรมใช้สิทธิ์นี้ตรวจด้วย) */
    public static function canReview(?int $userId = null): bool
    {
        return Rbac::can(ResearchLookup::PERM_REVIEW, $userId);
    }

    /** ผู้ตรวจที่ตรวจเฉพาะงานที่ได้รับมอบหมาย */
    public static function canReviewAssigned(?int $userId = null): bool
    {
        return Rbac::can(ResearchLookup::PERM_REVIEW_ASSIGNED, $userId);
    }

    /** ลบงานได้: ผู้จัดทำ (ทุกสถานะ) หรือผู้ดูแลระบบ (manage_all) */
    public static function canDelete(array $work, ?int $userId = null): bool
    {
        return self::isOwner($work, $userId) || Rbac::can(ResearchLookup::PERM_MANAGE, $userId);
    }

    public static function canAccessModule(?int $userId = null): bool
    {
        return Rbac::canAny([ResearchLookup::PERM_SUBMIT, ResearchLookup::PERM_READ_ALL, ResearchLookup::PERM_REVIEW,
            ResearchLookup::PERM_REVIEW_ASSIGNED, ResearchLookup::PERM_MANAGE, ...array_values(SigningLookup::PERMS)], $userId);
    }

    public static function isOwner(array $work, ?int $userId = null): bool
    {
        return (int) $work['owner_user_id'] === (int) ($userId ?? Auth::id());
    }

    public static function isAssignedTo(array $work, ?int $userId = null): bool
    {
        return $work['reviewer_user_id'] !== null && (int) $work['reviewer_user_id'] === (int) ($userId ?? Auth::id());
    }

    /** ดูรายละเอียดและไฟล์: เจ้าของ / read_all / หัวหน้างานวิจัยฯ / ผู้ตรวจที่ได้รับมอบหมาย (ร่างเห็นได้เฉพาะเจ้าของ) */
    public static function canView(array $work, ?int $userId = null): bool
    {
        if (self::isOwner($work, $userId)) {
            return true;
        }
        if ($work['status'] === 'draft') {
            return false;
        }

        return Rbac::canAny([ResearchLookup::PERM_READ_ALL, ResearchLookup::PERM_REVIEW], $userId)
            || (self::isAssignedTo($work, $userId) && self::canReviewAssigned($userId));
    }

    /** ตรวจงานนี้ได้: หัวหน้างานวิจัยฯ ทุกงาน / ผู้ตรวจเฉพาะงานที่ได้รับมอบหมาย (ไม่ตรวจงานของตนเอง) */
    public static function canReviewWork(array $work, ?int $userId = null): bool
    {
        if (self::isOwner($work, $userId) || $work['status'] === 'draft') {
            return false;
        }

        return self::canReview($userId) || (self::isAssignedTo($work, $userId) && self::canReviewAssigned($userId));
    }

    /** ป้องกัน IDOR: ไม่มีสิทธิ์ = 404 เหมือนไม่พบ */
    public static function findVisible(int $id): array
    {
        $work = self::find($id);
        if ($work === null || !self::canView($work)) {
            throw new HttpException(404);
        }

        return $work;
    }

    public static function findOwned(int $id): array
    {
        $work = self::findVisible($id);
        if (!self::isOwner($work)) {
            throw new HttpException(403);
        }

        return $work;
    }

    // ---------------------------------------------------------------- อ่านข้อมูล

    public static function find(int $id): ?array
    {
        $work = Database::instance()->fetch(
            'SELECT w.*, t.name AS type_name, y.name AS year_name, y.year_be, ' . self::OWNER_NAME_SQL . ' AS owner_name,
                    oe.position AS owner_position, ' . self::REVIEWER_NAME_SQL . ' AS reviewer_name
             FROM research_works w
             JOIN research_types t ON t.id = w.type_id
             JOIN academic_years y ON y.id = w.academic_year_id
             JOIN users ou ON ou.id = w.owner_user_id
             LEFT JOIN employees oe ON oe.id = ou.employee_id
             LEFT JOIN users ru ON ru.id = w.reviewer_user_id
             LEFT JOIN employees re ON re.id = ru.employee_id
             WHERE w.id = ? AND w.deleted_at IS NULL',
            [$id]
        );
        if ($work !== null) {
            $work['disabilities'] = self::disabilitiesOf((int) $work['id']);
        }

        return $work;
    }

    /** @return list<string> ประเภทย่อยของพิการซ้อน */
    public static function disabilitiesOf(int $workId): array
    {
        return array_column(Database::instance()->fetchAll(
            'SELECT disability_type FROM research_work_disabilities WHERE work_id = ? ORDER BY disability_type',
            [$workId]
        ), 'disability_type');
    }

    /**
     * รายการงาน ค้นหาจาก ชื่อเรื่อง ชื่อผู้จัดทำ คำสำคัญ และตัวกรอง
     * @param array{q?: string, year_id?: int, semester?: int, type_id?: int, disability?: string, status?: string, phase?: int, reviewer?: string|int} $filters
     */
    public static function list(array $filters, bool $mineOnly, int $limit = 500): array
    {
        [$where, $params] = self::filterSql($filters, $mineOnly);
        if (($filters['q'] ?? '') !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $filters['q']) . '%';
            $where[] = '(w.title LIKE ? OR w.keywords LIKE ? OR ' . self::OWNER_NAME_SQL . ' LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        if (($filters['status'] ?? '') !== '') {
            $where[] = 'w.status = ?';
            $params[] = $filters['status'];
        }
        $rows = Database::instance()->fetchAll(
            'SELECT w.id, w.title, w.status, w.semester, w.phase, w.current_version, w.target_count, w.keywords, w.submitted_at,
                    w.status_changed_at, w.created_at, w.updated_at, w.owner_user_id, w.disability_type, w.reviewer_user_id,
                    t.name AS type_name, y.name AS year_name, y.year_be, ' . self::OWNER_NAME_SQL . ' AS owner_name,
                    ' . self::REVIEWER_NAME_SQL . ' AS reviewer_name
             FROM research_works w
             JOIN research_types t ON t.id = w.type_id
             JOIN academic_years y ON y.id = w.academic_year_id
             JOIN users ou ON ou.id = w.owner_user_id
             LEFT JOIN employees oe ON oe.id = ou.employee_id
             LEFT JOIN users ru ON ru.id = w.reviewer_user_id
             LEFT JOIN employees re ON re.id = ru.employee_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY COALESCE(w.status_changed_at, w.created_at) DESC, w.id DESC
             LIMIT ' . max(1, min(2000, $limit)),
            $params
        );
        $disabilities = self::disabilitiesFor(array_map('intval', array_column($rows, 'id')));
        foreach ($rows as &$row) {
            $row['disabilities'] = $disabilities[(int) $row['id']] ?? [];
        }

        return $rows;
    }

    /**
     * เงื่อนไขร่วมของรายการและแดชบอร์ด
     * mineOnly = งานของตนเอง (รวมร่าง) / ทั้งหมด = ไม่รวมร่างของผู้อื่น
     * reviewer: '' = ทุกงาน, 'none' = ยังไม่มอบหมาย, เลขผู้ใช้ = งานที่มอบหมายให้ผู้ตรวจนั้น
     * @return array{0: list<string>, 1: list<mixed>}
     */
    public static function filterSql(array $filters, bool $mineOnly): array
    {
        $where = ['w.deleted_at IS NULL'];
        $params = [];
        if ($mineOnly) {
            $where[] = 'w.owner_user_id = ?';
            $params[] = Auth::id();
        } else {
            $where[] = "(w.status <> 'draft' OR w.owner_user_id = ?)";
            $params[] = Auth::id();
        }
        foreach (['year_id' => 'w.academic_year_id', 'semester' => 'w.semester', 'type_id' => 'w.type_id', 'phase' => 'w.phase'] as $key => $column) {
            if ((int) ($filters[$key] ?? 0) > 0) {
                $where[] = "{$column} = ?";
                $params[] = (int) $filters[$key];
            }
        }
        if (($filters['disability'] ?? '') !== '') {
            $where[] = '(w.disability_type = ? OR EXISTS (SELECT 1 FROM research_work_disabilities d WHERE d.work_id = w.id AND d.disability_type = ?))';
            array_push($params, $filters['disability'], $filters['disability']);
        }
        $reviewer = (string) ($filters['reviewer'] ?? '');
        if ($reviewer === 'none') {
            $where[] = 'w.reviewer_user_id IS NULL';
        } elseif ((int) $reviewer > 0) {
            $where[] = 'w.reviewer_user_id = ?';
            $params[] = (int) $reviewer;
        }

        return [$where, $params];
    }

    /** @return array<int, list<string>> */
    private static function disabilitiesFor(array $workIds): array
    {
        if ($workIds === []) {
            return [];
        }
        $rows = Database::instance()->fetchAll(
            'SELECT work_id, disability_type FROM research_work_disabilities WHERE work_id IN (' . implode(',', array_fill(0, count($workIds), '?')) . ')',
            $workIds
        );
        $map = [];
        foreach ($rows as $r) {
            $map[(int) $r['work_id']][] = $r['disability_type'];
        }

        return $map;
    }

    public static function versions(int $workId): array
    {
        return Database::instance()->fetchAll(
            "SELECT v.*, COALESCE(NULLIF(TRIM(CONCAT(COALESCE(e.title_name, ''), COALESCE(e.first_name, ''), ' ', COALESCE(e.last_name, ''))), ''), u.username) AS uploader_name
             FROM research_versions v LEFT JOIN users u ON u.id = v.uploaded_by LEFT JOIN employees e ON e.id = u.employee_id
             WHERE v.work_id = ? ORDER BY v.version_no DESC",
            [$workId]
        );
    }

    public static function version(int $workId, int $versionId): array
    {
        return Database::instance()->fetch('SELECT * FROM research_versions WHERE id = ? AND work_id = ?', [$versionId, $workId])
            ?? throw new HttpException(404);
    }

    public static function currentVersion(array $work): ?array
    {
        return (int) $work['current_version'] > 0
            ? Database::instance()->fetch('SELECT * FROM research_versions WHERE work_id = ? AND version_no = ?', [(int) $work['id'], (int) $work['current_version']])
            : null;
    }

    public static function statusLogs(int $workId): array
    {
        return Database::instance()->fetchAll(
            "SELECT l.*, COALESCE(NULLIF(TRIM(CONCAT(COALESCE(e.title_name, ''), COALESCE(e.first_name, ''), ' ', COALESCE(e.last_name, ''))), ''), u.username) AS user_name
             FROM research_status_logs l LEFT JOIN users u ON u.id = l.user_id LEFT JOIN employees e ON e.id = u.employee_id
             WHERE l.work_id = ? ORDER BY l.id DESC",
            [$workId]
        );
    }

    /** @return list<array> เรื่องข้อเสนอแนะ พร้อม replies */
    public static function comments(int $workId): array
    {
        $rows = Database::instance()->fetchAll(
            "SELECT c.*, COALESCE(NULLIF(TRIM(CONCAT(COALESCE(e.title_name, ''), COALESCE(e.first_name, ''), ' ', COALESCE(e.last_name, ''))), ''), u.username) AS user_name
             FROM research_comments c LEFT JOIN users u ON u.id = c.user_id LEFT JOIN employees e ON e.id = u.employee_id
             WHERE c.work_id = ? ORDER BY c.id",
            [$workId]
        );
        $threads = [];
        foreach ($rows as $r) {
            if ($r['parent_id'] === null) {
                $threads[(int) $r['id']] = $r + ['replies' => []];
            }
        }
        foreach ($rows as $r) {
            if ($r['parent_id'] !== null && isset($threads[(int) $r['parent_id']])) {
                $threads[(int) $r['parent_id']]['replies'][] = $r;
            }
        }

        return array_reverse(array_values($threads)); // เรื่องล่าสุดอยู่บน
    }

    public static function types(string $kind, bool $activeOnly = true): array
    {
        return Database::instance()->fetchAll(
            'SELECT * FROM research_types WHERE kind = ?' . ($activeOnly ? ' AND is_active = 1' : '') . ' ORDER BY sort_order, name',
            [$kind]
        );
    }

    public static function years(): array
    {
        return Database::instance()->fetchAll('SELECT id, name, year_be, is_current FROM academic_years ORDER BY year_be DESC');
    }

    public static function currentYearId(): ?int
    {
        return StudentService::currentYearId();
    }

    public static function round(string $kind, int $yearId, int $semester): ?array
    {
        return Database::instance()->fetch(
            'SELECT * FROM research_rounds WHERE kind = ? AND academic_year_id = ? AND semester = ? AND is_active = 1',
            [$kind, $yearId, $semester]
        );
    }

    /** ผู้ตรวจที่มอบหมายได้ (ผู้ตรวจงานวิจัย + หัวหน้างานวิจัยฯ) @return list<array{id: int, name: string, is_head: bool}> */
    public static function assignableReviewers(): array
    {
        $assigned = NotificationService::usersWithPermission(ResearchLookup::PERM_REVIEW_ASSIGNED);
        $heads = NotificationService::usersWithPermission(ResearchLookup::PERM_REVIEW);
        $ids = array_values(array_unique([...$assigned, ...$heads]));
        if ($ids === []) {
            return [];
        }
        $rows = Database::instance()->fetchAll(
            "SELECT ou.id, " . self::OWNER_NAME_SQL . " AS name FROM users ou LEFT JOIN employees oe ON oe.id = ou.employee_id
             WHERE ou.id IN (" . implode(',', array_fill(0, count($ids), '?')) . ") ORDER BY oe.first_name, ou.username",
            $ids
        );

        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'name' => (string) $r['name'],
            'is_head' => in_array((int) $r['id'], $heads, true),
        ], $rows);
    }

    // ---------------------------------------------------------------- บันทึก

    /**
     * สร้างงานใหม่พร้อมไฟล์โครงร่าง (เวอร์ชันแรก)
     * @param array{title: string, type_id: int, academic_year_id: int, semester: int, target_count: int, keywords: ?string, disability_type: string, disabilities: list<string>} $data
     */
    public static function create(array $data, array $file): int
    {
        self::assertOnePerTerm((int) Auth::id(), $data['academic_year_id'], $data['semester'], null);
        $db = Database::instance();
        $id = $db->transaction(static function (Database $db) use ($data, $file): int {
            $id = $db->insert('research_works', [
                'owner_user_id' => Auth::id(),
                'title' => $data['title'],
                'type_id' => $data['type_id'],
                'academic_year_id' => $data['academic_year_id'],
                'semester' => $data['semester'],
                'phase' => 1,
                'target_count' => $data['target_count'],
                'disability_type' => $data['disability_type'],
                'keywords' => $data['keywords'],
                'status' => 'draft',
                'status_changed_at' => Database::now(),
            ]);
            self::saveDisabilities($db, $id, $data['disability_type'], $data['disabilities']);
            self::log($db, $id, null, 'draft', null, null);
            self::storeVersion($db, $id, 1, 1, $file, 'โครงร่าง ฉบับแรก');

            return $id;
        });
        Audit::log('research.created', 'academic', 'research_works', $id, null, ['title' => $data['title']]);

        return $id;
    }

    public static function updateMeta(array $work, array $data): void
    {
        self::assertOwnerEditable($work);
        if ($work['submitted_at'] !== null || $work['status'] !== 'draft') {
            // ส่งแล้ว: ปีการศึกษา/ภาคเรียนเปลี่ยนไม่ได้ (นับเป็นงานของภาคเรียนเดิม)
            $data['academic_year_id'] = (int) $work['academic_year_id'];
            $data['semester'] = (int) $work['semester'];
        }
        self::assertOnePerTerm((int) $work['owner_user_id'], $data['academic_year_id'], $data['semester'], (int) $work['id']);
        $db = Database::instance();
        $db->transaction(static function (Database $db) use ($work, $data): void {
            $db->update('research_works', [
                'title' => $data['title'],
                'type_id' => $data['type_id'],
                'academic_year_id' => $data['academic_year_id'],
                'semester' => $data['semester'],
                'target_count' => $data['target_count'],
                'disability_type' => $data['disability_type'],
                'keywords' => $data['keywords'],
            ], ['id' => (int) $work['id']]);
            $db->delete('research_work_disabilities', ['work_id' => (int) $work['id']]);
            self::saveDisabilities($db, (int) $work['id'], $data['disability_type'], $data['disabilities']);
        });
        Audit::log('research.updated', 'academic', 'research_works', (int) $work['id'],
            array_intersect_key($work, array_flip(['title', 'type_id', 'academic_year_id', 'semester', 'target_count', 'disability_type', 'keywords', 'disabilities'])),
            $data);
    }

    /** ภาคเรียนละ 1 เรื่อง (ไม่นับงานที่ยกเลิก/ไม่ผ่าน) */
    public static function assertOnePerTerm(int $ownerId, int $yearId, int $semester, ?int $exceptId): void
    {
        $other = Database::instance()->fetch(
            "SELECT id, title FROM research_works WHERE owner_user_id = ? AND academic_year_id = ? AND semester = ?
               AND deleted_at IS NULL AND status NOT IN ('cancelled', 'failed') AND id <> ? LIMIT 1",
            [$ownerId, $yearId, $semester, $exceptId ?? 0]
        );
        if ($other !== null) {
            throw new ValidationException(['semester' => ['ส่งงานวิจัยได้ภาคเรียนละ 1 เรื่อง ภาคเรียนนี้มีงาน "' . mb_strimwidth((string) $other['title'], 0, 80, '…') . '" แล้ว']]);
        }
    }

    /** อัปโหลดไฟล์ฉบับใหม่ (ไฟล์เดิมทุกเวอร์ชันเก็บไว้) โครงร่างผ่านแล้ว = ไฟล์ฉบับสมบูรณ์ */
    public static function addVersion(array $work, array $file, ?string $note): int
    {
        self::assertOwnerEditable($work);
        $phase = $work['status'] === 'outline_passed' ? 2 : (int) $work['phase'];
        $no = Database::instance()->transaction(static function (Database $db) use ($work, $file, $note, $phase): int {
            // ล็อกแถวกันอัปโหลดพร้อมกันได้เลขเวอร์ชันซ้ำ
            $current = (int) $db->fetchColumn('SELECT current_version FROM research_works WHERE id = ? FOR UPDATE', [(int) $work['id']]);
            self::storeVersion($db, (int) $work['id'], $current + 1, $phase, $file, $note);

            return $current + 1;
        });
        Audit::log('research.version_uploaded', 'academic', 'research_works', (int) $work['id'], null, ['version' => $no, 'phase' => $phase]);

        return $no;
    }

    /**
     * ครูส่งงาน (ไม่มีการลงนาม):
     * ร่าง → ส่งโครงร่าง / ส่งกลับแก้ไข → ส่งฉบับแก้ไข (ต้องอัปโหลดไฟล์ใหม่) / โครงร่างผ่าน → ส่งฉบับสมบูรณ์ (ต้องอัปโหลดไฟล์ฉบับสมบูรณ์)
     */
    public static function submit(array $work): string
    {
        if (!self::isOwner($work)) {
            throw new HttpException(403);
        }
        $from = (string) $work['status'];
        $version = self::currentVersion($work);
        if ($version === null) {
            throw new ValidationException(['file' => ['กรุณาแนบไฟล์งานวิจัย (PDF) ก่อนส่ง']]);
        }
        if ($version['mime_type'] !== 'application/pdf') {
            throw new ValidationException(['file' => ['ไฟล์ที่ส่งต้องเป็น PDF กรุณาอัปโหลดไฟล์ PDF ฉบับใหม่']]);
        }
        $extra = ['submitted_at' => $work['submitted_at'] ?? Database::now()];
        $phase = (int) $work['phase'];
        if ($from === 'draft') {
            $to = 'submitted';
        } elseif ($from === 'revision') {
            $requestedAt = (int) Database::instance()->fetchColumn(
                "SELECT version_no FROM research_status_logs WHERE work_id = ? AND to_status = 'revision'
                   AND (from_status IS NULL OR from_status <> 'revision') ORDER BY id DESC LIMIT 1",
                [(int) $work['id']]
            );
            if ((int) $work['current_version'] <= $requestedAt) {
                throw new ValidationException(['file' => ['กรุณาอัปโหลดไฟล์ฉบับแก้ไขก่อนส่ง']]);
            }
            $to = 'resubmitted';
        } elseif ($from === 'outline_passed') {
            if ((int) $version['phase'] !== 2) {
                throw new ValidationException(['file' => ['กรุณาอัปโหลดไฟล์งานวิจัยฉบับสมบูรณ์ (PDF) ก่อนส่ง']]);
            }
            $to = 'submitted';
            $phase = 2;
            $extra['phase'] = 2;
        } else {
            throw new ValidationException(['status' => ['งานนี้ส่งแล้ว']]);
        }
        self::transition($work, $to, null, $extra);

        $what = ResearchLookup::PHASE_SHORT[$phase];
        $title = ($to === 'resubmitted' ? "ส่ง{$what}ฉบับแก้ไขแล้ว: " : "มีงานวิจัยส่ง{$what}: ") . $work['title'];
        NotificationService::notify(self::reviewersToNotify($work), ResearchLookup::NOTIFY_TYPE, $title,
            'ผู้ส่ง: ' . ($work['owner_name'] ?? Auth::displayName()) . ' · ' . ResearchLookup::phaseLabel($phase) . ' · เวอร์ชันที่ ' . (int) $work['current_version']
                . ($work['reviewer_user_id'] === null ? ' · ยังไม่ได้มอบหมายผู้ตรวจ' : ''),
            self::link((int) $work['id']), true);

        return $to;
    }

    /** ผู้ตรวจที่ได้รับมอบหมาย หรือหัวหน้างานวิจัยฯ (ยังไม่มอบหมาย) @return list<int> */
    private static function reviewersToNotify(array $work): array
    {
        $ids = $work['reviewer_user_id'] !== null
            ? [(int) $work['reviewer_user_id']]
            : NotificationService::usersWithPermission(ResearchLookup::PERM_REVIEW);

        return array_values(array_diff($ids, [(int) Auth::id(), (int) $work['owner_user_id']]));
    }

    /** หัวหน้างานวิจัยฯ มอบหมาย/เปลี่ยน/ยกเลิกผู้ตรวจ (null = ยกเลิกการมอบหมาย กลับเข้าคิวหัวหน้า) */
    public static function assign(array $work, ?int $reviewerId): void
    {
        if (!self::canReview() || self::isOwner($work)) {
            throw new HttpException(403);
        }
        if (in_array($work['status'], ['draft', 'cancelled', 'failed', 'approved'], true)) {
            throw new ValidationException(['reviewer_user_id' => ['มอบหมายผู้ตรวจได้เฉพาะงานที่ส่งแล้วและยังตรวจไม่เสร็จ']]);
        }
        $current = $work['reviewer_user_id'] !== null ? (int) $work['reviewer_user_id'] : null;
        if ($reviewerId === $current) {
            return;
        }
        $reviewer = null;
        if ($reviewerId !== null) {
            foreach (self::assignableReviewers() as $r) {
                if ($r['id'] === $reviewerId) {
                    $reviewer = $r;
                }
            }
            if ($reviewer === null) {
                throw new ValidationException(['reviewer_user_id' => ['ผู้ใช้นี้ไม่ใช่ผู้ตรวจงานวิจัย']]);
            }
            if ($reviewerId === (int) $work['owner_user_id']) {
                throw new ValidationException(['reviewer_user_id' => ['มอบหมายให้เจ้าของงานตรวจงานของตนเองไม่ได้']]);
            }
        }
        $note = $reviewer !== null
            ? ($current === null ? 'มอบหมายผู้ตรวจ: ' : 'เปลี่ยนผู้ตรวจเป็น: ') . $reviewer['name']
            : 'ยกเลิกการมอบหมายผู้ตรวจ (' . ($work['reviewer_name'] ?? '-') . ')';
        $db = Database::instance();
        $db->transaction(static function (Database $db) use ($work, $reviewerId, $note): void {
            $db->update('research_works', [
                'reviewer_user_id' => $reviewerId,
                'assigned_by' => $reviewerId !== null ? Auth::id() : null,
                'assigned_at' => $reviewerId !== null ? Database::now() : null,
            ], ['id' => (int) $work['id']]);
            self::log($db, (int) $work['id'], (string) $work['status'], (string) $work['status'], (int) $work['current_version'] ?: null, $note);
        });
        Audit::log('research.reviewer_assigned', 'academic', 'research_works', (int) $work['id'], ['reviewer_user_id' => $current], ['reviewer_user_id' => $reviewerId]);

        $short = mb_substr((string) $work['title'], 0, 120);
        if ($reviewerId !== null && $reviewerId !== (int) Auth::id()) {
            NotificationService::notify([$reviewerId], ResearchLookup::NOTIFY_TYPE, 'คุณได้รับมอบหมายให้ตรวจงานวิจัย: ' . $short,
                'ผู้จัดทำ: ' . $work['owner_name'] . ' · ' . ResearchLookup::phaseLabel((int) $work['phase']) . ' · มอบหมายโดย ' . Auth::displayName(),
                self::link((int) $work['id']), true);
        }
        if ($current !== null && $current !== (int) Auth::id()) {
            NotificationService::notify([$current], ResearchLookup::NOTIFY_TYPE, 'ยกเลิกการมอบหมายตรวจงานวิจัย: ' . $short, $note, self::link((int) $work['id']));
        }
    }

    /** ผู้ตรวจบันทึกผลการตรวจ (pass = โครงร่างผ่าน / ผ่านฉบับสมบูรณ์ ตามรอบ) */
    public static function review(array $work, string $result, ?string $note): string
    {
        if (!self::canReviewWork($work)) {
            throw new HttpException(403);
        }
        $from = (string) $work['status'];
        if (!in_array($from, ResearchLookup::REVIEW_TRANSITIONS[$result] ?? [], true)) {
            throw new ValidationException(['to_status' => ['เปลี่ยนจากสถานะ "' . ResearchLookup::statusLabel($from) . '" เป็นผลนี้ไม่ได้']]);
        }
        if (in_array($result, ResearchLookup::NOTE_REQUIRED, true) && ($note === null || $note === '')) {
            throw new ValidationException(['note' => ['กรุณาระบุเหตุผล/ข้อเสนอแนะ']]);
        }
        $phase = (int) $work['phase'];
        $to = $result === 'pass' ? ($phase === 1 ? 'outline_passed' : 'approved') : $result;
        // หัวหน้าตรวจงานที่ยังไม่มอบหมายเอง = ผู้ตรวจของงานนี้
        $extra = $work['reviewer_user_id'] === null ? ['reviewer_user_id' => Auth::id(), 'assigned_by' => Auth::id(), 'assigned_at' => Database::now()] : [];
        self::transition($work, $to, $note, $extra);

        $annotated = (int) Database::instance()->fetchColumn(
            'SELECT COUNT(*) FROM research_annotations a JOIN research_versions v ON v.id = a.version_id WHERE a.work_id = ? AND v.version_no = ?',
            [(int) $work['id'], (int) $work['current_version']]
        );
        $body = trim(($note ?? '') . ($annotated > 0 ? "\nมีไฟล์ PDF ข้อเสนอแนะจากผู้ตรวจ เปิดดูได้ที่หน้างานวิจัย" : ''));
        $next = $to === 'outline_passed' ? ' · ส่งงานวิจัยฉบับสมบูรณ์ต่อได้' : '';
        NotificationService::notify([(int) $work['owner_user_id']], ResearchLookup::NOTIFY_TYPE,
            'งานวิจัย "' . mb_substr((string) $work['title'], 0, 120) . '": ' . ResearchLookup::statusLabel($to) . $next,
            $body !== '' ? $body : null, self::link((int) $work['id']), true);

        return $to;
    }

    /** ครูยกเลิกงานของตนเอง */
    public static function cancelByOwner(array $work, ?string $note): void
    {
        if (!self::isOwner($work)) {
            throw new HttpException(403);
        }
        if (!in_array($work['status'], ResearchLookup::OWNER_CANCELLABLE, true)) {
            throw new ValidationException(['status' => ['ยกเลิกงานในสถานะนี้ไม่ได้']]);
        }
        self::transition($work, 'cancelled', $note);
        if ($work['status'] !== 'draft') {
            NotificationService::notify(self::reviewersToNotify($work),
                ResearchLookup::NOTIFY_TYPE, 'ครูยกเลิกงานวิจัย: ' . $work['title'], $note, self::link((int) $work['id']));
        }
    }

    /**
     * ลบงาน (ลบแบบกู้คืนได้: ตั้ง deleted_at ไฟล์และประวัติยังอยู่ครบ)
     * ผู้จัดทำลบงานของตนได้ทุกสถานะ ผู้ดูแลระบบลบงานใดก็ได้ งานที่เคยส่งแล้วต้องระบุเหตุผล
     */
    public static function delete(array $work, ?string $reason): void
    {
        if (!self::canDelete($work)) {
            throw new HttpException(403);
        }
        $submitted = $work['submitted_at'] !== null;
        if ($submitted && ($reason === null || trim($reason) === '')) {
            throw new ValidationException(['reason' => ['กรุณาระบุเหตุผลที่ลบงานที่ส่งแล้ว']]);
        }
        $db = Database::instance();
        if ($db->query('UPDATE research_works SET deleted_at = ? WHERE id = ? AND deleted_at IS NULL', [Database::now(), (int) $work['id']])->rowCount() !== 1) {
            throw new HttpException(404);
        }
        Audit::log('research.deleted', 'academic', 'research_works', (int) $work['id'],
            ['title' => $work['title'], 'status' => $work['status'], 'owner_user_id' => (int) $work['owner_user_id']],
            ['reason' => $reason]);
        if (!$submitted) {
            return;
        }
        $title = 'ลบงานวิจัย: ' . mb_substr((string) $work['title'], 0, 150);
        $body = 'ลบโดย ' . Auth::displayName() . ' · เหตุผล: ' . $reason;
        $notify = $work['status'] === 'cancelled' ? [] : self::reviewersToNotify($work);
        if (!self::isOwner($work)) {
            $notify[] = (int) $work['owner_user_id'];
        }
        NotificationService::notify(array_values(array_unique($notify)), ResearchLookup::NOTIFY_TYPE, $title, $body, '/academic/research/works');
    }

    /** ข้อเสนอแนะ: ผู้ตรวจของงานเปิดเรื่องใหม่ / เจ้าของและผู้ตรวจตอบกลับในเรื่องเดิม */
    public static function addComment(array $work, string $body, ?int $parentId): void
    {
        $isOwner = self::isOwner($work);
        $isReviewer = self::canReviewWork($work);
        $db = Database::instance();
        $parent = null;
        if ($parentId !== null) {
            $parent = $db->fetch('SELECT * FROM research_comments WHERE id = ? AND work_id = ? AND parent_id IS NULL', [$parentId, (int) $work['id']])
                ?? throw new HttpException(404);
            if (!$isOwner && !$isReviewer) {
                throw new HttpException(403);
            }
        } elseif (!$isReviewer) {
            throw new HttpException(403); // ครูตอบกลับในเรื่องที่ผู้ตรวจเปิดไว้
        }
        if ($work['status'] === 'draft') {
            throw new ValidationException(['body' => ['งานยังไม่ได้ส่ง']]);
        }
        $id = $db->insert('research_comments', [
            'work_id' => (int) $work['id'],
            'parent_id' => $parentId,
            'version_no' => (int) $work['current_version'] ?: null,
            'user_id' => Auth::id(),
            'body' => $body,
        ]);
        Audit::log('research.commented', 'academic', 'research_comments', $id, null, ['work_id' => (int) $work['id'], 'parent_id' => $parentId]);

        $link = self::link((int) $work['id']) . '#feedback';
        $short = mb_substr((string) $work['title'], 0, 120);
        if (!$isOwner) {
            NotificationService::notify([(int) $work['owner_user_id']], ResearchLookup::NOTIFY_TYPE,
                ($parent === null ? 'มีข้อเสนอแนะใหม่: ' : 'ผู้ตรวจตอบกลับข้อเสนอแนะ: ') . $short, mb_substr($body, 0, 300), $link, $parent === null);
        }
        if ($parent !== null) {
            // แจ้งผู้ที่อยู่ในเรื่องนี้ (ผู้เปิดเรื่องและผู้ตอบ) ยกเว้นเจ้าของงานที่แจ้งไปแล้ว และตัวผู้ตอบเอง
            $participants = array_map('intval', array_column($db->fetchAll(
                'SELECT DISTINCT user_id FROM research_comments WHERE (id = ? OR parent_id = ?) AND user_id IS NOT NULL',
                [$parentId, $parentId]
            ), 'user_id'));
            $others = array_diff($participants, [(int) Auth::id(), (int) $work['owner_user_id']]);
            NotificationService::notify($others, ResearchLookup::NOTIFY_TYPE,
                ($isOwner ? 'ครูตอบกลับข้อเสนอแนะ: ' : 'มีการตอบกลับข้อเสนอแนะ: ') . $short, mb_substr($body, 0, 300), $link);
        }
    }

    // ---------------------------------------------------------------- แดชบอร์ด

    /**
     * ตัวเลขสรุปและข้อมูลกราฟ (จำนวนเท่านั้น ไม่มีรายละเอียดรายงาน)
     * @return array{cards: array<string, int>, status: array, types: array, disabilities: array}
     */
    public static function dashboard(array $filters, bool $mineOnly): array
    {
        [$where, $params] = self::filterSql($filters, $mineOnly);
        $sqlWhere = implode(' AND ', $where);
        $db = Database::instance();

        $byStatus = array_fill_keys(array_keys(ResearchLookup::STATUSES), 0);
        foreach ($db->fetchAll("SELECT w.status, COUNT(*) AS n FROM research_works w WHERE {$sqlWhere} GROUP BY w.status", $params) as $r) {
            if (isset($byStatus[$r['status']])) {
                $byStatus[$r['status']] = (int) $r['n'];
            }
        }
        $drafts = $byStatus['draft'];
        if (!$mineOnly) {
            unset($byStatus['draft']); // ภาพรวมนับเฉพาะงานที่ส่งแล้ว (ร่างของตนเองดูในมุมมอง "เฉพาะของฉัน")
        }

        $types = [];
        foreach (self::types('research', false) as $t) {
            $types[(int) $t['id']] = ['label' => $t['name'], 'count' => 0, 'active' => (bool) $t['is_active']];
        }
        foreach ($db->fetchAll("SELECT w.type_id, COUNT(*) AS n FROM research_works w WHERE {$sqlWhere} AND w.status <> 'draft' GROUP BY w.type_id", $params) as $r) {
            if (isset($types[(int) $r['type_id']])) {
                $types[(int) $r['type_id']]['count'] = (int) $r['n'];
            }
        }
        $types = array_values(array_filter($types, static fn (array $t): bool => $t['active'] || $t['count'] > 0));

        // นับตามประเภทความพิการหลัก (1 งาน = 1 ประเภท)
        $disabilities = array_fill_keys(array_keys(StudentLookup::DISABILITY_TYPES), 0);
        foreach ($db->fetchAll(
            "SELECT w.disability_type, COUNT(*) AS n FROM research_works w
             WHERE {$sqlWhere} AND w.status <> 'draft' AND w.disability_type IS NOT NULL GROUP BY w.disability_type",
            $params
        ) as $r) {
            if (isset($disabilities[$r['disability_type']])) {
                $disabilities[$r['disability_type']] = (int) $r['n'];
            }
        }

        $submitted = array_sum($byStatus) - ($byStatus['draft'] ?? 0);
        $sum = static fn (array $keys): int => array_sum(array_intersect_key($byStatus, array_flip($keys)));

        return [
            'cards' => [
                'research_total' => $submitted,
                'pending_review' => $sum(ResearchLookup::PENDING_REVIEW),
                'revision' => $byStatus['revision'],
                'approved' => $sum(ResearchLookup::APPROVED),
                'draft' => $mineOnly ? $drafts : 0,
            ],
            'status' => array_map(
                static fn (string $k, int $n): array => ['key' => $k, 'label' => ResearchLookup::statusLabel($k), 'count' => $n],
                array_keys($byStatus), array_values($byStatus)
            ),
            'types' => $types,
            'disabilities' => array_map(
                static fn (string $k, int $n): array => ['key' => $k, 'label' => StudentLookup::DISABILITY_TYPES[$k], 'count' => $n],
                array_keys($disabilities), array_values($disabilities)
            ),
        ];
    }

    /** งานที่รอผู้ใช้นี้ตรวจ / งานที่ยังไม่มอบหมายผู้ตรวจ (หัวหน้า) */
    public static function reviewQueue(int $userId): array
    {
        $db = Database::instance();
        $pending = "'" . implode("','", ResearchLookup::PENDING_REVIEW) . "'";
        $mine = self::canReviewAssigned($userId) || self::canReview($userId)
            ? (int) $db->fetchColumn("SELECT COUNT(*) FROM research_works WHERE deleted_at IS NULL AND reviewer_user_id = ? AND status IN ({$pending})", [$userId])
            : 0;
        $unassigned = self::canReview($userId)
            ? (int) $db->fetchColumn("SELECT COUNT(*) FROM research_works WHERE deleted_at IS NULL AND reviewer_user_id IS NULL AND status IN ({$pending}) AND owner_user_id <> ?", [$userId])
            : 0;

        return ['mine' => $mine, 'unassigned' => $unassigned];
    }

    // ---------------------------------------------------------------- ภายใน

    public static function link(int $workId): string
    {
        return '/academic/research/works/' . $workId;
    }

    private static function assertOwnerEditable(array $work): void
    {
        if (!self::isOwner($work)) {
            throw new HttpException(403);
        }
        if (!in_array($work['status'], ResearchLookup::OWNER_EDITABLE, true)) {
            throw new ValidationException(['status' => ['แก้ไขได้เฉพาะงานที่เป็นร่าง ถูกส่งกลับแก้ไข หรือโครงร่างผ่านแล้ว']]);
        }
    }

    /** พิการซ้อน: บันทึกประเภทย่อย (ประเภทอื่นไม่มีประเภทย่อย) */
    private static function saveDisabilities(Database $db, int $workId, string $type, array $subtypes): void
    {
        if ($type !== ResearchLookup::MULTIPLE) {
            return;
        }
        foreach (array_unique($subtypes) as $sub) {
            if (isset(ResearchLookup::multipleSubtypes()[$sub])) {
                $db->insert('research_work_disabilities', ['work_id' => $workId, 'disability_type' => $sub]);
            }
        }
    }

    private static function storeVersion(Database $db, int $workId, int $versionNo, int $phase, array $file, ?string $note): void
    {
        $stored = ResearchStorage::store($file, (string) $workId, 'v' . $versionNo, ['pdf']);
        $db->insert('research_versions', $stored + [
            'work_id' => $workId,
            'version_no' => $versionNo,
            'phase' => $phase,
            'note' => $note !== null && $note !== '' ? mb_substr($note, 0, 500) : null,
            'uploaded_by' => Auth::id(),
        ]);
        $db->update('research_works', ['current_version' => $versionNo], ['id' => $workId]);
    }

    /** เปลี่ยนสถานะแบบอะตอมมิก (สถานะต้นทางต้องยังเป็นค่าเดิม กันกดซ้ำ/แก้พร้อมกัน) */
    private static function transition(array $work, string $to, ?string $note, array $extra = []): void
    {
        $from = (string) $work['status'];
        $db = Database::instance();
        $db->transaction(static function (Database $db) use ($work, $from, $to, $note, $extra): void {
            $sets = ['status = ?', 'status_changed_at = ?'];
            $params = [$to, Database::now()];
            foreach ($extra as $column => $value) {
                $sets[] = Database::quote($column) . ' = ?';
                $params[] = $value;
            }
            $params[] = (int) $work['id'];
            $params[] = $from;
            $changed = $db->query(
                'UPDATE research_works SET ' . implode(', ', $sets) . ' WHERE id = ? AND status = ? AND deleted_at IS NULL',
                $params
            )->rowCount();
            if ($changed !== 1) {
                throw new ValidationException(['status' => ['สถานะของงานเปลี่ยนไปแล้ว กรุณาโหลดหน้าใหม่']]);
            }
            $version = (int) $db->fetchColumn('SELECT current_version FROM research_works WHERE id = ?', [(int) $work['id']]);
            self::log($db, (int) $work['id'], $from, $to, $version ?: null, $note);
        });
        Audit::log('research.status_changed', 'academic', 'research_works', (int) $work['id'], ['status' => $from], ['status' => $to, 'note' => $note] + $extra);
    }

    private static function log(Database $db, int $workId, ?string $from, string $to, ?int $version, ?string $note): void
    {
        $db->insert('research_status_logs', [
            'work_id' => $workId,
            'from_status' => $from,
            'to_status' => $to,
            'version_no' => $version,
            'user_id' => Auth::id(),
            'note' => $note !== null && $note !== '' ? mb_substr($note, 0, 1000) : null,
        ]);
    }
}
