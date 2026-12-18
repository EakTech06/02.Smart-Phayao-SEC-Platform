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
 * การเผยแพร่งานวิจัย/สื่อนวัตกรรมสู่สาธารณะ (ฝั่งภายใน)
 * - ผู้จัดทำกรอกข้อมูลเผยแพร่ แนบภาพปก/ภาพประกอบ/ไฟล์ฉบับเผยแพร่ ยืนยัน PDPA แล้วขออนุมัติ
 * - ผู้มีสิทธิ์ academic.research.publish อนุมัติ/ไม่อนุมัติ/ถอนการเผยแพร่ และกำหนดผลงานเด่น/รางวัล
 * - เผยแพร่ได้เฉพาะงานที่ผ่านการตรวจขั้นสุดท้าย (งานวิจัย approved / สื่อนวัตกรรม completed) และยังไม่ถูกลบ
 * ไฟล์ของการเผยแพร่เก็บที่ storage/research/pub/{publication_id}/ (นอก public)
 */
final class PublicationService
{
    public const OWNER_NAME_SQL = "COALESCE(NULLIF(TRIM(CONCAT(COALESCE(oe.title_name, ''), COALESCE(oe.first_name, ''), ' ', COALESCE(oe.last_name, ''))), ''), ou.username)";

    /** งานต้นทางทั้งสองชนิดในรูปแบบเดียวกัน (ใช้ร่วมกับหน้าสาธารณะ) */
    public const SOURCE_SQL = "(SELECT 'research' AS doc_type, w.id AS doc_id, w.title, w.status AS src_status, w.deleted_at AS src_deleted_at,
                w.owner_user_id, w.academic_year_id, w.semester, w.type_id, w.disability_type, w.keywords AS src_keywords, w.status_changed_at AS src_final_at
            FROM research_works w
        UNION ALL
        SELECT 'innovation', m.id, m.title, m.status, m.deleted_at, m.owner_user_id, m.academic_year_id, m.semester, m.type_id, NULL, NULL, m.completed_at
            FROM innovation_media m)";

    /** เงื่อนไขงานที่ยังเผยแพร่ได้ (ใช้ alias s = SOURCE_SQL) */
    public const SOURCE_FINAL_SQL = "s.src_deleted_at IS NULL AND ((s.doc_type = 'research' AND s.src_status = 'approved') OR (s.doc_type = 'innovation' AND s.src_status = 'completed'))";

    /** ช่องข้อมูลเนื้อหา (แก้ไขแล้ว งานที่เผยแพร่อยู่ต้องรออนุมัติใหม่) */
    private const CONTENT_FIELDS = ['title_en', 'abstract_th', 'abstract_en', 'keywords', 'objectives', 'summary_plain', 'licence', 'video_url', 'cover_alt'];

    // ---------------------------------------------------------------- สิทธิ์

    public static function canPublish(?int $userId = null): bool
    {
        return Rbac::can(PublicationLookup::PERM_PUBLISH, $userId);
    }

    public static function isOwner(array $ctx, ?int $userId = null): bool
    {
        return (int) $ctx['source']['owner_user_id'] === (int) ($userId ?? Auth::id());
    }

    // ---------------------------------------------------------------- อ่านข้อมูล

    /** งานต้นทาง (ไม่ตรวจสิทธิ์) */
    public static function source(string $docType, int $docId): ?array
    {
        if (!isset(PublicationLookup::DOC_TYPES[$docType])) {
            return null;
        }

        return Database::instance()->fetch(
            'SELECT s.*, t.name AS type_name, t.public_category, y.name AS year_name, y.year_be,
                    ' . self::OWNER_NAME_SQL . ' AS owner_name, oe.position AS owner_position,
                    COALESCE(su.name_th, dp.name_th) AS unit_name
             FROM ' . self::SOURCE_SQL . ' s
             JOIN research_types t ON t.id = s.type_id
             JOIN academic_years y ON y.id = s.academic_year_id
             JOIN users ou ON ou.id = s.owner_user_id
             LEFT JOIN employees oe ON oe.id = ou.employee_id
             LEFT JOIN departments su ON su.id = oe.service_unit_id
             LEFT JOIN departments dp ON dp.id = oe.department_id
             WHERE s.doc_type = ? AND s.doc_id = ? AND s.src_deleted_at IS NULL',
            [$docType, $docId]
        );
    }

    public static function isFinal(array $source): bool
    {
        return $source['src_deleted_at'] === null && $source['src_status'] === (PublicationLookup::FINAL_STATUS[$source['doc_type']] ?? '');
    }

    public static function find(string $docType, int $docId): ?array
    {
        return Database::instance()->fetch('SELECT * FROM research_publications WHERE doc_type = ? AND doc_id = ?', [$docType, $docId]);
    }

    public static function findById(int $id): ?array
    {
        return Database::instance()->fetch('SELECT * FROM research_publications WHERE id = ?', [$id]);
    }

    /** ค่าเริ่มต้นของข้อมูลเผยแพร่ที่ยังไม่บันทึก */
    public static function blank(array $source): array
    {
        return [
            'id' => null, 'doc_type' => $source['doc_type'], 'doc_id' => (int) $source['doc_id'], 'status' => 'draft',
            'title_en' => null, 'abstract_th' => null, 'abstract_en' => null, 'keywords' => $source['src_keywords'] ?? null,
            'objectives' => null, 'summary_plain' => null, 'licence' => PublicationLookup::DEFAULT_LICENCE,
            'public_pdf_path' => null, 'public_pdf_name' => null, 'public_pdf_size' => null, 'public_pdf_checksum' => null,
            'cover_path' => null, 'cover_alt' => null, 'video_url' => null, 'is_featured' => 0, 'award_text' => null,
            'pdpa_confirmed_at' => null, 'requested_at' => null, 'decided_at' => null, 'decided_by' => null, 'decision_note' => null,
            'published_at' => null, 'view_count' => 0, 'download_count' => 0,
        ];
    }

    /**
     * งาน + ข้อมูลเผยแพร่ สำหรับหน้าจัดการ (ผู้จัดทำ หรือผู้อนุมัติเผยแพร่เท่านั้น)
     * @return array{source: array, pub: array, media: list<array>, final: bool, owner: bool, approver: bool}
     */
    public static function context(string $docType, int $docId): array
    {
        $source = self::source($docType, $docId) ?? throw new HttpException(404);
        $owner = (int) $source['owner_user_id'] === (int) Auth::id();
        $approver = self::canPublish();
        if (!$owner && !$approver) {
            throw new HttpException(404);
        }
        $pub = self::find($docType, $docId);

        return [
            'source' => $source,
            'pub' => $pub ?? self::blank($source),
            'media' => $pub !== null ? self::media((int) $pub['id']) : [],
            'final' => self::isFinal($source),
            'owner' => $owner,
            'approver' => $approver,
        ];
    }

    public static function media(int $pubId): array
    {
        return Database::instance()->fetchAll(
            'SELECT * FROM research_publication_media WHERE publication_id = ? ORDER BY sort_order, id',
            [$pubId]
        );
    }

    /** สถานะการเผยแพร่ของงาน (แสดงบนหน้ารายละเอียดงานภายใน) */
    public static function summary(string $docType, int $docId): ?array
    {
        return Database::instance()->fetch(
            'SELECT id, status, published_at, decision_note, is_featured, view_count, download_count FROM research_publications WHERE doc_type = ? AND doc_id = ?',
            [$docType, $docId]
        );
    }

    /** รายการสำหรับผู้อนุมัติ (ทุกงาน) / ผู้จัดทำ (งานของตนเอง) */
    public static function list(string $status, bool $mineOnly, int $limit = 500): array
    {
        $where = ['s.src_deleted_at IS NULL'];
        $params = [];
        if ($mineOnly) {
            $where[] = 's.owner_user_id = ?';
            $params[] = Auth::id();
        }
        if (isset(PublicationLookup::STATUSES[$status])) {
            $where[] = 'p.status = ?';
            $params[] = $status;
        }

        return Database::instance()->fetchAll(
            'SELECT p.id, p.doc_type, p.doc_id, p.status, p.requested_at, p.decided_at, p.published_at, p.is_featured, p.award_text,
                    p.view_count, p.download_count, s.title, s.src_status, t.name AS type_name, t.public_category, y.name AS year_name,
                    ' . self::OWNER_NAME_SQL . ' AS owner_name, (' . self::SOURCE_FINAL_SQL . ') AS is_final
             FROM research_publications p
             JOIN ' . self::SOURCE_SQL . ' s ON s.doc_type = p.doc_type AND s.doc_id = p.doc_id
             JOIN research_types t ON t.id = s.type_id
             JOIN academic_years y ON y.id = s.academic_year_id
             JOIN users ou ON ou.id = s.owner_user_id
             LEFT JOIN employees oe ON oe.id = ou.employee_id
             WHERE ' . implode(' AND ', $where) . "
             ORDER BY FIELD(p.status, 'requested', 'published', 'draft', 'rejected', 'withdrawn'), COALESCE(p.requested_at, p.updated_at, p.created_at) DESC
             LIMIT " . max(1, min(2000, $limit)),
            $params
        );
    }

    /** @return array<string, int> จำนวนตามสถานะ */
    public static function counts(bool $mineOnly): array
    {
        $out = array_fill_keys(array_keys(PublicationLookup::STATUSES), 0);
        foreach (self::list('', $mineOnly, 2000) as $r) {
            $out[$r['status']] = ($out[$r['status']] ?? 0) + 1;
        }

        return $out;
    }

    public static function link(string $docType, int $docId): string
    {
        return '/academic/research/publish/' . $docType . '/' . $docId;
    }

    public static function sourceLink(string $docType, int $docId): string
    {
        return $docType === 'research' ? ResearchService::link($docId) : InnovationService::link($docId);
    }

    // ---------------------------------------------------------------- ไฟล์ PDF ที่เผยแพร่

    /**
     * ไฟล์ฉบับสมบูรณ์ของงาน: งานวิจัย = ไฟล์ล่าสุดของรอบที่ 2 ที่เป็น PDF
     * สื่อนวัตกรรม = คู่มือ ($kind = manual) หรือรายงานการใช้สื่อ (report) ฉบับล่าสุดที่ลงนามครบ 4 ลำดับ
     * @return array{storage_path: string, checksum_sha256: string, size_bytes: int, name: string}|null
     */
    public static function finalPdf(array $source, string $kind = 'report'): ?array
    {
        $db = Database::instance();
        if ($source['doc_type'] === 'research') {
            $v = $db->fetch(
                "SELECT v.* FROM research_versions v JOIN research_works w ON w.id = v.work_id
                 WHERE v.work_id = ? AND v.version_no = w.current_version AND v.phase = 2 AND v.mime_type = 'application/pdf'",
                [(int) $source['doc_id']]
            );

            return $v === null ? null : ['storage_path' => $v['storage_path'], 'checksum_sha256' => $v['checksum_sha256'], 'size_bytes' => (int) $v['size_bytes'], 'name' => (string) $v['original_name']];
        }
        $s = $db->fetch(
            "SELECT s.* FROM research_signatures s JOIN innovation_media m ON m.id = s.doc_id
             JOIN innovation_versions v ON v.id = s.version_id AND v.version_no = IF(s.doc_type = 'manual', m.manual_version, m.report_version)
             WHERE s.doc_type = ? AND s.doc_id = ? AND s.sign_order = 4 AND s.revoked_at IS NULL ORDER BY s.id DESC LIMIT 1",
            [$kind === 'manual' ? 'manual' : 'report', (int) $source['doc_id']]
        );
        $label = PublicationLookup::INNOVATION_PDFS[$kind === 'manual' ? 'manual' : 'report'];

        return $s === null ? null : ['storage_path' => $s['storage_path'], 'checksum_sha256' => $s['checksum_sha256'], 'size_bytes' => (int) $s['size_bytes'], 'name' => $label . '.pdf'];
    }

    /**
     * ไฟล์ทั้งหมดที่หน้าสาธารณะใช้ (key => file + label)
     * งานวิจัย: main = ฉบับเผยแพร่ (ถ้ามี) หรือฉบับสมบูรณ์ / สื่อนวัตกรรม: manual + report ที่ลงนามครบ (ไม่มีฉบับเผยแพร่แยก)
     * @return array<string, array{storage_path: string, checksum_sha256: string, size_bytes: int, name: string, label: string, public_edition: bool}>
     */
    public static function publicPdfs(array $pub, array $source): array
    {
        if ($source['doc_type'] === 'innovation') {
            $out = [];
            foreach (PublicationLookup::INNOVATION_PDFS as $kind => $label) {
                $f = self::finalPdf($source, $kind);
                if ($f !== null) {
                    $out[$kind] = $f + ['label' => $label, 'public_edition' => false];
                }
            }

            return $out;
        }
        if (!empty($pub['public_pdf_path'])) {
            return ['main' => ['storage_path' => $pub['public_pdf_path'], 'checksum_sha256' => $pub['public_pdf_checksum'], 'size_bytes' => (int) $pub['public_pdf_size'], 'name' => (string) $pub['public_pdf_name'], 'label' => 'ฉบับเผยแพร่', 'public_edition' => true]];
        }
        $final = self::finalPdf($source);

        return $final === null ? [] : ['main' => $final + ['label' => 'ฉบับสมบูรณ์', 'public_edition' => false]];
    }

    /** ไฟล์เดียวตาม key (null = ไฟล์แรก) */
    public static function publicPdf(array $pub, array $source, ?string $key = null): ?array
    {
        $all = self::publicPdfs($pub, $source);

        return $key === null ? ($all[array_key_first($all) ?? ''] ?? null) : ($all[$key] ?? null);
    }

    /** เผยแพร่ได้เมื่อมีไฟล์ครบ: งานวิจัย 1 ไฟล์ / สื่อนวัตกรรม ทั้งคู่มือและรายงาน */
    public static function hasPublicPdfs(array $pub, array $source): bool
    {
        $n = count(self::publicPdfs($pub, $source));

        return $source['doc_type'] === 'innovation' ? $n === count(PublicationLookup::INNOVATION_PDFS) : $n > 0;
    }

    /** อ่านไฟล์ PDF (ตรวจ path และ checksum) */
    public static function readPdf(array $file): string
    {
        $path = (string) $file['storage_path'];
        if (str_starts_with($path, 'pub/')) {
            return self::readStored($path, (string) $file['checksum_sha256']);
        }

        return ResearchStorage::read($file);
    }

    // ---------------------------------------------------------------- บันทึก (ผู้จัดทำ)

    /**
     * บันทึกข้อมูลเผยแพร่ (ผู้จัดทำ) · $request = true ขออนุมัติเผยแพร่ด้วย
     * แก้ไขเนื้อหาของงานที่เผยแพร่อยู่ → กลับเป็น "รออนุมัติเผยแพร่" (ซ่อนจากหน้าสาธารณะจนกว่าจะอนุมัติใหม่)
     * @param array{cover?: ?array, public_pdf?: ?array} $files
     */
    public static function save(array $ctx, array $data, array $files, bool $request, bool $pdpa): string
    {
        if (!$ctx['owner']) {
            throw new HttpException(403);
        }
        $source = $ctx['source'];
        $innovation = $source['doc_type'] === 'innovation';
        if ($innovation) {
            // สื่อนวัตกรรมเผยแพร่คู่มือ + รายงานที่ลงนามครบเท่านั้น และไม่มีคำสำคัญ/วัตถุประสงค์/สรุปผล
            $files['public_pdf'] = null;
            unset($data['remove_public_pdf']);
            $data['keywords'] = $data['objectives'] = $data['summary_plain'] = '';
        }
        $labels = PublicationLookup::labels((string) $source['doc_type']);
        $old = $ctx['pub'];
        $status = (string) $old['status'];
        $row = self::clean($data);
        $errors = self::validate($row, $labels);
        $contentChanged = $old['id'] === null || array_diff_assoc(
            array_map('strval', array_intersect_key($row, array_flip(self::CONTENT_FIELDS))),
            array_map('strval', array_intersect_key($old, array_flip(self::CONTENT_FIELDS)))
        ) !== [] || !empty($files['cover']) || !empty($files['public_pdf']) || !empty($data['remove_cover']) || !empty($data['remove_public_pdf']);

        $to = $status;
        if ($request && in_array($status, ['draft', 'rejected', 'withdrawn'], true)) {
            $to = 'requested';
        } elseif ($status === 'published' && $contentChanged) {
            $to = 'requested';
        }
        if ($to === 'requested') {
            if (!self::isFinal($source)) {
                $errors['status'][] = 'เผยแพร่ได้เฉพาะงานที่ผ่านการตรวจขั้นสุดท้ายแล้ว (' . ($source['doc_type'] === 'research' ? 'งานวิจัยผ่านการตรวจฉบับสมบูรณ์' : 'สื่อนวัตกรรมเสร็จสมบูรณ์') . ')';
            }
            $required = $innovation
                ? ['abstract_th' => $labels['abstract_th']]
                : ['abstract_th' => $labels['abstract_th'], 'objectives' => 'วัตถุประสงค์', 'summary_plain' => 'สรุปผลการวิจัยแบบเข้าใจง่าย'];
            foreach ($required as $k => $label) {
                if (($row[$k] ?? null) === null) {
                    $errors[$k][] = "กรุณากรอก{$label} ก่อนขออนุมัติเผยแพร่";
                }
            }
            if (!$innovation && ($row['keywords'] ?? null) === null) {
                $errors['keywords'][] = 'กรุณากรอกคำสำคัญอย่างน้อย 1 คำ ก่อนขออนุมัติเผยแพร่';
            }
            if (!$pdpa) {
                $errors['pdpa'][] = 'กรุณายืนยันว่าข้อมูลและไฟล์ที่เผยแพร่ไม่มีข้อมูลส่วนบุคคลของผู้เรียน';
            }
            if ($innovation) {
                if (!self::hasPublicPdfs($old, $source)) {
                    $errors['public_pdf'][] = 'ต้องมีคู่มือการใช้สื่อนวัตกรรมและรายงานการใช้สื่อนวัตกรรมฉบับสมบูรณ์ที่ลงนามครบทั้ง 2 ไฟล์';
                }
            } elseif (!(!empty($files['public_pdf']) || (!empty($old['public_pdf_path']) && empty($data['remove_public_pdf'])) || self::finalPdf($source) !== null)) {
                $errors['public_pdf'][] = 'ไฟล์ฉบับสมบูรณ์ไม่ใช่ PDF กรุณาแนบไฟล์ฉบับเผยแพร่ (PDF)';
            }
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $db = Database::instance();
        $userId = (int) Auth::id();
        $now = Database::now();
        $newFiles = [];
        try {
            $result = $db->transaction(static function (Database $db) use ($source, $old, $row, $files, $data, $to, $status, $userId, $now, &$newFiles): array {
            $pubId = $old['id'] !== null ? (int) $old['id'] : $db->insert('research_publications', [
                'doc_type' => $source['doc_type'], 'doc_id' => (int) $source['doc_id'], 'status' => 'draft', 'created_by' => $userId,
            ]);
            $set = $row;
            if (!empty($files['cover'])) {
                $img = self::storeImage($files['cover'], $pubId, 'cover', 'cover');
                $newFiles[] = $img['storage_path'];
                $set['cover_path'] = $img['storage_path'];
            } elseif (!empty($data['remove_cover'])) {
                $set['cover_path'] = null;
            }
            $cover = array_key_exists('cover_path', $set) ? $set['cover_path'] : $old['cover_path'];
            if ($cover !== null && $set['cover_alt'] === null) {
                $set['cover_alt'] = mb_substr((string) $source['title'], 0, 300);
            }
            if (!empty($files['public_pdf'])) {
                $pdf = self::storePdf($files['public_pdf'], $pubId);
                $newFiles[] = $pdf['public_pdf_path'];
                $set += $pdf;
            } elseif (!empty($data['remove_public_pdf'])) {
                $set += ['public_pdf_path' => null, 'public_pdf_name' => null, 'public_pdf_size' => null, 'public_pdf_checksum' => null];
            }
            $set['status'] = $to;
            if ($to === 'requested') {
                $set['pdpa_confirmed_at'] = $now;
                $set['pdpa_confirmed_by'] = $userId;
                if ($status !== 'requested') {
                    $set['requested_at'] = $now;
                    $set['requested_by'] = $userId;
                }
            }
            $db->update('research_publications', $set, ['id' => $pubId]);

            return ['id' => $pubId];
            });
        } catch (\Throwable $e) {
            array_map(self::deleteStored(...), $newFiles);
            throw $e;
        }
        // ไฟล์เดิมที่ถูกแทนที่/นำออก ลบทิ้งทันที (อาจมีข้อมูลส่วนบุคคลที่ผู้จัดทำต้องการเอาออก)
        if ($old['cover_path'] !== null && (!empty($files['cover']) || !empty($data['remove_cover']))) {
            self::deleteStored((string) $old['cover_path']);
        }
        if ($old['public_pdf_path'] !== null && (!empty($files['public_pdf']) || !empty($data['remove_public_pdf']))) {
            self::deleteStored((string) $old['public_pdf_path']);
        }
        Audit::log('research.publication_saved', 'academic', 'research_publications', $result['id'],
            ['status' => $status], ['status' => $to, 'doc' => $source['doc_type'] . ':' . (int) $source['doc_id'], 'pdpa' => $pdpa]);
        if ($to === 'requested' && $status !== 'requested') {
            self::notifyApprovers($source, $status === 'published' ? 'แก้ไขข้อมูลเผยแพร่ รออนุมัติใหม่' : 'ขออนุมัติเผยแพร่');
        }

        return $to;
    }

    /** ผู้จัดทำยกเลิกคำขอเผยแพร่ */
    public static function cancelRequest(array $ctx): void
    {
        if (!$ctx['owner'] || $ctx['pub']['status'] !== 'requested') {
            throw new ValidationException(['status' => ['ยกเลิกได้เฉพาะคำขอที่รออนุมัติ']]);
        }
        $was = $ctx['pub']['published_at'] !== null && $ctx['pub']['decided_at'] !== null;
        self::setStatus($ctx, 'draft', null);
        Audit::log('research.publication_request_cancelled', 'academic', 'research_publications', (int) $ctx['pub']['id'], ['status' => 'requested'], ['status' => 'draft', 'was_published' => $was]);
    }

    // ---------------------------------------------------------------- อนุมัติ (ผู้มีสิทธิ์เผยแพร่)

    /** publish = อนุมัติเผยแพร่ · reject = ไม่อนุมัติ · withdraw = ถอนการเผยแพร่ (ผู้อนุมัติ หรือผู้จัดทำถอนงานของตนเอง) */
    public static function decide(array $ctx, string $action, ?string $note): string
    {
        $status = (string) $ctx['pub']['status'];
        $byOwner = !$ctx['approver'] && $ctx['owner'];
        if (!$ctx['approver'] && !($byOwner && $action === 'withdraw')) {
            throw new HttpException(403);
        }
        $allowed = ['publish' => ['requested'], 'reject' => ['requested'], 'withdraw' => ['published', 'requested']];
        if (!isset($allowed[$action]) || $ctx['pub']['id'] === null || !in_array($status, $allowed[$action], true)) {
            throw new ValidationException(['status' => ['ดำเนินการในสถานะนี้ไม่ได้']]);
        }
        if (in_array($action, ['reject', 'withdraw'], true) && !$byOwner && ($note === null || $note === '')) {
            throw new ValidationException(['note' => ['กรุณาระบุเหตุผล']]);
        }
        if ($action === 'publish') {
            if (!self::isFinal($ctx['source'])) {
                throw new ValidationException(['status' => ['งานนี้ไม่อยู่ในสถานะผ่านการตรวจขั้นสุดท้ายแล้ว เผยแพร่ไม่ได้']]);
            }
            if ($ctx['pub']['pdpa_confirmed_at'] === null) {
                throw new ValidationException(['status' => ['ผู้จัดทำยังไม่ยืนยันการคุ้มครองข้อมูลส่วนบุคคล']]);
            }
            if (!self::hasPublicPdfs($ctx['pub'], $ctx['source'])) {
                throw new ValidationException(['status' => [$ctx['source']['doc_type'] === 'innovation' ? 'ต้องมีคู่มือและรายงานการใช้สื่อนวัตกรรมที่ลงนามครบทั้ง 2 ไฟล์' : 'ไม่มีไฟล์ PDF สำหรับเผยแพร่']]);
            }
        }
        $to = ['publish' => 'published', 'reject' => 'rejected', 'withdraw' => 'withdrawn'][$action];
        self::setStatus($ctx, $to, $note, true);
        Audit::log('research.publication_' . $action, 'academic', 'research_publications', (int) $ctx['pub']['id'], ['status' => $status], ['status' => $to, 'note' => $note]);

        $title = mb_substr((string) $ctx['source']['title'], 0, 120);
        if (!$byOwner) {
            $message = match ($to) {
                'published' => 'ผลงานของคุณเผยแพร่บนหน้าสาธารณะแล้ว',
                'rejected' => 'ไม่อนุมัติเผยแพร่: ' . $note,
                default => 'ถอนการเผยแพร่: ' . $note,
            };
            NotificationService::notify([(int) $ctx['source']['owner_user_id']], PublicationLookup::NOTIFY_TYPE,
                PublicationLookup::DOC_TYPES[$ctx['source']['doc_type']] . ' "' . $title . '": ' . PublicationLookup::statusLabel($to),
                $message, self::link($ctx['source']['doc_type'], (int) $ctx['source']['doc_id']), true);
        }

        return $to;
    }

    /** ผลงานเด่น / รางวัล (ผู้อนุมัติ) */
    public static function setFeatured(array $ctx, bool $featured, ?string $award): void
    {
        if (!$ctx['approver']) {
            throw new HttpException(403);
        }
        if ($ctx['pub']['id'] === null) {
            throw new ValidationException(['is_featured' => ['ผู้จัดทำยังไม่ได้บันทึกข้อมูลเผยแพร่']]);
        }
        $award = $award !== null ? mb_substr(trim((string) preg_replace('/\s+/u', ' ', $award)), 0, 300) : null;
        $row = ['is_featured' => $featured ? 1 : 0, 'award_text' => $award !== '' ? $award : null];
        Database::instance()->update('research_publications', $row, ['id' => (int) $ctx['pub']['id']]);
        Audit::log('research.publication_featured', 'academic', 'research_publications', (int) $ctx['pub']['id'],
            ['is_featured' => (int) $ctx['pub']['is_featured'], 'award_text' => $ctx['pub']['award_text']], $row);
    }

    // ---------------------------------------------------------------- ภาพประกอบ

    public static function addMedia(array $ctx, array $file, string $kind, string $alt): void
    {
        if (!$ctx['owner']) {
            throw new HttpException(403);
        }
        $alt = trim((string) preg_replace('/\s+/u', ' ', $alt));
        $errors = [];
        if (!in_array($kind, ['image', 'infographic'], true)) {
            $errors['kind'][] = 'ชนิดภาพไม่ถูกต้อง';
        }
        if ($alt === '' || mb_strlen($alt) > 300) {
            $errors['alt_text'][] = 'กรุณาบรรยายภาพ (ข้อความแทนภาพ) ไม่เกิน 300 ตัวอักษร เพื่อผู้ใช้โปรแกรมอ่านหน้าจอ';
        }
        if (count($ctx['media']) >= PublicationLookup::MAX_MEDIA) {
            $errors['media'][] = 'แนบภาพได้ไม่เกิน ' . PublicationLookup::MAX_MEDIA . ' ภาพ';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $db = Database::instance();
        $pubId = $ctx['pub']['id'] !== null ? (int) $ctx['pub']['id'] : $db->insert('research_publications', [
            'doc_type' => $ctx['source']['doc_type'], 'doc_id' => (int) $ctx['source']['doc_id'], 'status' => 'draft',
            'keywords' => $ctx['source']['src_keywords'] ?? null, 'created_by' => Auth::id(),
        ]);
        $img = self::storeImage($file, $pubId, 'm', 'media');
        $mediaId = $db->insert('research_publication_media', $img + [
            'publication_id' => $pubId, 'kind' => $kind, 'alt_text' => $alt,
            'sort_order' => count($ctx['media']) + 1, 'uploaded_by' => Auth::id(),
        ]);
        self::requeueIfPublished($ctx);
        Audit::log('research.publication_media_added', 'academic', 'research_publication_media', $mediaId, null, ['publication_id' => $pubId, 'kind' => $kind]);
    }

    public static function removeMedia(array $ctx, int $mediaId): void
    {
        if (!$ctx['owner'] || $ctx['pub']['id'] === null) {
            throw new HttpException(403);
        }
        $db = Database::instance();
        $m = $db->fetch('SELECT * FROM research_publication_media WHERE id = ? AND publication_id = ?', [$mediaId, (int) $ctx['pub']['id']])
            ?? throw new HttpException(404);
        $db->delete('research_publication_media', ['id' => $mediaId]);
        self::deleteStored((string) $m['storage_path']);
        self::requeueIfPublished($ctx);
        Audit::log('research.publication_media_removed', 'academic', 'research_publication_media', $mediaId, ['publication_id' => (int) $ctx['pub']['id'], 'kind' => $m['kind']], null);
    }

    public static function findMedia(int $pubId, int $mediaId): array
    {
        return Database::instance()->fetch('SELECT * FROM research_publication_media WHERE id = ? AND publication_id = ?', [$mediaId, $pubId])
            ?? throw new HttpException(404);
    }

    // ---------------------------------------------------------------- ที่เก็บไฟล์

    public static function storageDir(): string
    {
        return ResearchStorage::baseDir() . '/pub';
    }

    /** อ่านไฟล์ในที่เก็บของการเผยแพร่ (ตรวจ path และ checksum ถ้ามี) */
    public static function readStored(string $relative, ?string $checksum = null): string
    {
        if (preg_match('#^pub/\d+/[a-z]+_[a-f0-9]{16}\.(pdf|jpg|png)$#', $relative) !== 1) {
            throw new HttpException(404);
        }
        $path = ResearchStorage::baseDir() . '/' . $relative;
        if (!is_file($path)) {
            throw new HttpException(404, 'ไม่พบไฟล์ในที่เก็บ');
        }
        $content = (string) file_get_contents($path);
        if ($checksum !== null && !hash_equals($checksum, hash('sha256', $content))) {
            throw new HttpException(500, 'ไฟล์ไม่ตรงกับที่บันทึกไว้ (checksum) โปรดแจ้งผู้ดูแลระบบ');
        }

        return $content;
    }

    /**
     * ตรวจและเข้ารหัสภาพใหม่ด้วย GD (ตัด EXIF/GPS/ข้อมูลแฝง) ย่อด้านยาวไม่เกิน IMAGE_MAX_SIDE
     * @return array{storage_path: string, mime_type: string, width: int, height: int}
     */
    public static function storeImage(array $file, int $pubId, string $stem, string $field): array
    {
        $fail = static fn (string $m): ValidationException => new ValidationException([$field => [$m]]);
        $maxMb = (int) (PublicationLookup::MAX_IMAGE_BYTES / 1024 / 1024);
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw $fail("ภาพต้องมีขนาดไม่เกิน {$maxMb} MB");
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($error !== UPLOAD_ERR_OK || !self::isUpload($tmp)) {
            throw $fail('กรุณาเลือกไฟล์ภาพ');
        }
        $size = (int) filesize($tmp);
        if ($size === 0 || $size > PublicationLookup::MAX_IMAGE_BYTES) {
            throw $fail("ภาพต้องมีขนาดไม่เกิน {$maxMb} MB");
        }
        $info = @getimagesize($tmp);
        $type = is_array($info) ? (int) $info[2] : 0;
        if (!in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw $fail('รองรับเฉพาะภาพ JPG, PNG หรือ WEBP');
        }
        [$w, $h] = [(int) $info[0], (int) $info[1]];
        if ($w < 16 || $h < 16 || $w * $h > 40_000_000) {
            throw $fail('ขนาดภาพไม่ถูกต้อง');
        }
        $src = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($tmp),
            IMAGETYPE_PNG => @imagecreatefrompng($tmp),
            default => @imagecreatefromwebp($tmp),
        };
        if ($src === false) {
            throw $fail('อ่านไฟล์ภาพไม่ได้');
        }
        $scale = min(1, PublicationLookup::IMAGE_MAX_SIDE / max($w, $h));
        [$nw, $nh] = [max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))];
        $alpha = $type !== IMAGETYPE_JPEG;
        $dst = imagecreatetruecolor($nw, $nh);
        if ($alpha) {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
        }
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($src);
        ob_start();
        $alpha ? imagepng($dst, null, 7) : imagejpeg($dst, null, 85);
        $bytes = (string) ob_get_clean();
        imagedestroy($dst);
        $relative = self::write($pubId, $stem, $alpha ? 'png' : 'jpg', $bytes);

        return ['storage_path' => $relative, 'mime_type' => $alpha ? 'image/png' : 'image/jpeg', 'width' => $nw, 'height' => $nh];
    }

    /** @return array{public_pdf_path: string, public_pdf_name: string, public_pdf_size: int, public_pdf_checksum: string} */
    public static function storePdf(array $file, int $pubId): array
    {
        $fail = static fn (string $m): ValidationException => new ValidationException(['public_pdf' => [$m]]);
        $maxMb = (int) (ResearchLookup::MAX_BYTES / 1024 / 1024);
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw $fail("ไฟล์ต้องมีขนาดไม่เกิน {$maxMb} MB");
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($error !== UPLOAD_ERR_OK || !self::isUpload($tmp)) {
            throw $fail('กรุณาเลือกไฟล์ PDF');
        }
        $size = (int) filesize($tmp);
        if ($size === 0 || $size > ResearchLookup::MAX_BYTES) {
            throw $fail("ไฟล์ต้องมีขนาดไม่เกิน {$maxMb} MB");
        }
        $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        $content = (string) file_get_contents($tmp);
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if ($ext !== 'pdf' || $mime !== 'application/pdf' || !str_starts_with(ltrim(substr($content, 0, 1024)), '%PDF-')) {
            throw $fail('รองรับเฉพาะไฟล์ PDF');
        }

        return [
            'public_pdf_path' => self::write($pubId, 'public', 'pdf', $content),
            'public_pdf_name' => ResearchStorage::cleanName((string) $file['name'], 'pdf'),
            'public_pdf_size' => $size,
            'public_pdf_checksum' => hash('sha256', $content),
        ];
    }

    /** ลบไฟล์ของการเผยแพร่ (เฉพาะใต้ pub/) */
    public static function deleteStored(string $relative): void
    {
        if (preg_match('#^pub/\d+/[a-z]+_[a-f0-9]{16}\.(pdf|jpg|png)$#', $relative) === 1) {
            $path = ResearchStorage::baseDir() . '/' . $relative;
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    private static function write(int $pubId, string $stem, string $ext, string $bytes): string
    {
        $dir = self::storageDir() . '/' . $pubId;
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('สร้างโฟลเดอร์เก็บไฟล์ไม่สำเร็จ');
        }
        $relative = 'pub/' . $pubId . '/' . $stem . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
        if (file_put_contents(ResearchStorage::baseDir() . '/' . $relative, $bytes, LOCK_EX) !== strlen($bytes)) {
            throw new \RuntimeException('บันทึกไฟล์ไม่สำเร็จ');
        }

        return $relative;
    }

    /** ไฟล์อัปโหลดจริง (สคริปต์ทดสอบกำหนด RESEARCH_PUB_TEST_UPLOADS เพื่อใช้ไฟล์ชั่วคราวในเครื่อง) */
    private static function isUpload(string $tmp): bool
    {
        return $tmp !== '' && (is_uploaded_file($tmp) || (PHP_SAPI === 'cli' && defined('RESEARCH_PUB_TEST_UPLOADS') && is_file($tmp)));
    }

    // ---------------------------------------------------------------- ภายใน

    /** @return array<string, ?string> */
    private static function clean(array $data): array
    {
        $line = static fn (string $k, int $max): ?string => ($v = mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) ($data[$k] ?? ''))), 0, $max)) !== '' ? $v : null;
        $text = static function (string $k) use ($data): ?string {
            $v = str_replace("\r\n", "\n", (string) ($data[$k] ?? ''));
            $v = trim((string) preg_replace("/\n{3,}/", "\n\n", (string) preg_replace('/[^\S\n]+/u', ' ', $v)));

            return $v !== '' ? $v : null;
        };
        $keywords = PublicationLookup::keywords((string) ($data['keywords'] ?? ''));
        $licence = (string) ($data['licence'] ?? '');

        return [
            'title_en' => $line('title_en', 300),
            'abstract_th' => $text('abstract_th'),
            'abstract_en' => $text('abstract_en'),
            'keywords' => $keywords !== [] ? implode(', ', $keywords) : null,
            'objectives' => $text('objectives'),
            'summary_plain' => $text('summary_plain'),
            'licence' => isset(PublicationLookup::LICENCES[$licence]) ? $licence : '',
            'video_url' => $line('video_url', 300),
            'cover_alt' => $line('cover_alt', 300),
        ];
    }

    private static function validate(array $row, array $labels): array
    {
        $errors = [];
        foreach (['abstract_th' => $labels['abstract_th'], 'abstract_en' => $labels['abstract_en'], 'objectives' => 'วัตถุประสงค์', 'summary_plain' => 'สรุปผลการวิจัย'] as $k => $label) {
            if ($row[$k] !== null && mb_strlen($row[$k]) > PublicationLookup::MAX_TEXT) {
                $errors[$k][] = "{$label}ต้องไม่เกิน " . number_format(PublicationLookup::MAX_TEXT) . ' ตัวอักษร';
            }
        }
        if ($row['keywords'] !== null && count(explode(', ', $row['keywords'])) > ResearchLookup::MAX_KEYWORDS) {
            $errors['keywords'][] = 'คำสำคัญไม่เกิน ' . ResearchLookup::MAX_KEYWORDS . ' คำ';
        }
        if ($row['licence'] === '') {
            $errors['licence'][] = 'กรุณาเลือกสัญญาอนุญาต';
        }
        if ($row['video_url'] !== null && PublicationLookup::youtubeId($row['video_url']) === null) {
            $errors['video_url'][] = 'รองรับเฉพาะลิงก์วิดีโอ YouTube (https://www.youtube.com/watch?v=... หรือ https://youtu.be/...)';
        }

        return $errors;
    }

    private static function setStatus(array $ctx, string $to, ?string $note, bool $decided = false): void
    {
        $set = ['status' => $to];
        if ($decided) {
            $set += ['decided_at' => Database::now(), 'decided_by' => Auth::id(), 'decision_note' => $note !== null && $note !== '' ? mb_substr($note, 0, 1000) : null];
            if ($to === 'published') {
                $set['published_at'] = Database::now();
            }
        }
        Database::instance()->update('research_publications', $set, ['id' => (int) $ctx['pub']['id']]);
    }

    /** เปลี่ยนภาพประกอบของงานที่เผยแพร่อยู่ → รออนุมัติใหม่ */
    private static function requeueIfPublished(array $ctx): void
    {
        if ($ctx['pub']['status'] !== 'published') {
            return;
        }
        Database::instance()->update('research_publications', ['status' => 'requested', 'requested_at' => Database::now(), 'requested_by' => Auth::id()], ['id' => (int) $ctx['pub']['id']]);
        self::notifyApprovers($ctx['source'], 'แก้ไขภาพประกอบ รออนุมัติเผยแพร่ใหม่');
    }

    private static function notifyApprovers(array $source, string $what): void
    {
        $ids = array_values(array_diff(NotificationService::usersWithPermission(PublicationLookup::PERM_PUBLISH), [(int) Auth::id()]));
        NotificationService::notify($ids, PublicationLookup::NOTIFY_TYPE,
            $what . ': ' . mb_substr((string) $source['title'], 0, 120),
            PublicationLookup::DOC_TYPES[$source['doc_type']] . ' · ผู้จัดทำ ' . $source['owner_name'],
            self::link($source['doc_type'], (int) $source['doc_id']), true);
    }
}
