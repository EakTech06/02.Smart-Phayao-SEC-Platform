<?php

declare(strict_types=1);

namespace Modules\Budget\Services;

use Core\Audit;
use Core\Auth;
use Core\Database;
use Core\Exceptions\HttpException;
use Core\Exceptions\ValidationException;
use Core\Pdf\PdfException;
use Core\Pdf\PdfReader;
use Core\Pdf\PdfStamper;
use Core\Setting;
use Modules\Academic\Services\SigningService;
use Modules\Academic\Services\StampRenderer;
use Modules\CoreAdmin\Services\FileService;
use Modules\CoreAdmin\Services\SignatureService;

/**
 * ลงนามอิเล็กทรอนิกส์ใน PDF รายงาน ปว.
 * - 6.9.3: ตำแหน่งเริ่มต้นของผู้ดูแล + ครูลงนามลำดับ 1 ตอนส่ง
 * - 6.9.4: ผู้ตรวจลงนามลำดับ 2-4 พร้อมผลการตรวจ "ผ่าน" · ส่งกลับ = ยกเลิกลายเซ็นของฉบับนั้น · ลำดับ 4 ออกเลขที่เอกสาร + QR
 *
 * - ตำแหน่งกรอบ: ค่าเริ่มต้นจากผู้ดูแล (settings) → คัดลอกให้ไฟล์แต่ละเวอร์ชันตอนอัปโหลด → ครูปรับได้ก่อนส่ง
 * - ไฟล์ต้นฉบับเก็บไว้เสมอ ฉบับที่ลงนามเป็นไฟล์ใหม่บน Google Shared Drive (FileService) ไม่เก็บบนโฮสต์
 * - ใช้ส่วนกลางร่วมกับงานวิจัย: ภาพลายเซ็น (SignatureService) การประทับ (PdfStamper/SigningService::stampImage) การยืนยันรหัสผ่าน
 */
final class ServiceReportSigningService
{
    /** ref_type ของ PDF ตัวอย่างที่ผู้ดูแลใช้วางกรอบ (ดูได้เฉพาะผู้จัดการรอบรายงาน) */
    public const TEMPLATE_REF = 'budget_service_report_templates';

    /** ใช้เมื่อค่าตั้งเสียหาย/ไม่มี: 2 x 2 ท้ายหน้าสุดท้าย (page 0 = หน้าสุดท้าย) */
    private const FALLBACK_BOXES = [
        1 => ['page' => 0, 'x' => 0.08, 'y' => 0.70, 'w' => 0.36, 'h' => 0.085],
        2 => ['page' => 0, 'x' => 0.56, 'y' => 0.70, 'w' => 0.36, 'h' => 0.085],
        3 => ['page' => 0, 'x' => 0.08, 'y' => 0.81, 'w' => 0.36, 'h' => 0.085],
        4 => ['page' => 0, 'x' => 0.56, 'y' => 0.81, 'w' => 0.36, 'h' => 0.085],
    ];

    /** หน้าตรวจสอบเอกสารสาธารณะ (QR Code) */
    public const VERIFY_PATH = '/verify/bs/';

    /** @var array{0: int, 1: string}|null ไฟล์ล่าสุดที่ดึงจาก Drive ในคำขอนี้ [files.id, เนื้อไฟล์] */
    private static ?array $content = null;

    // ---------------------------------------------------------------- ตำแหน่งกรอบ

    /** @return array<int, array{page: int, x: float, y: float, w: float, h: float}> ค่าเริ่มต้นตามที่ตั้งไว้ (page 0 = หน้าสุดท้าย) */
    public static function defaultBoxes(): array
    {
        $raw = Setting::get(ServiceReportLookup::SETTING_SIGN_BOXES);
        $boxes = [];
        foreach (array_keys(ServiceReportLookup::SIGN_ORDERS) as $order) {
            $b = is_array($raw) ? ($raw[$order] ?? null) : null;
            $boxes[$order] = is_array($b) && isset($b['page'], $b['x'], $b['y'], $b['w'], $b['h']) ? self::box($b) : self::FALLBACK_BOXES[$order];
        }

        return $boxes;
    }

    /** กรอบ 4 ลำดับของไฟล์เวอร์ชันหนึ่ง (ปกติบันทึกไว้แล้วตั้งแต่อัปโหลด) */
    public static function boxes(array $version): array
    {
        $boxes = self::savedBoxes((int) $version['id']);
        if (count($boxes) < count(ServiceReportLookup::SIGN_ORDERS)) {
            $boxes += self::initialBoxes((int) $version['report_id'], (int) $version['id'], self::pageCount(self::contentOf((int) $version['file_id'])));
            ksort($boxes);
        }

        return $boxes;
    }

    /** วางกรอบให้ไฟล์ที่เพิ่งอัปโหลด: ใช้ตำแหน่งของเวอร์ชันก่อนหน้า หรือค่าเริ่มต้นของผู้ดูแล */
    public static function seedBoxes(int $reportId, int $reportFileId, int $pageCount): void
    {
        self::storeBoxes($reportFileId, self::initialBoxes($reportId, $reportFileId, $pageCount));
    }

    /** ครูบันทึกตำแหน่งกรอบของร่าง (ปรับได้ทุกลำดับก่อนลงนาม) */
    public static function saveDraftBoxes(int $assignmentId, array $input): void
    {
        ['draft' => $draft] = self::draftContext($assignmentId);
        $clean = self::cleanDraftBoxes($draft, $input);
        if ($clean === []) {
            throw new ValidationException(['boxes' => ['ไม่พบตำแหน่งกรอบลายเซ็นที่ส่งมา']]);
        }
        self::storeBoxes((int) $draft['id'], $clean + self::boxes($draft));
        self::storeExtras($draft, 1, self::cleanExtras(self::contentOf((int) $draft['file_id']), $input));
        Audit::log('budget.report.sign_boxes_saved', ServiceReportLookup::MODULE, 'budget_service_reports', (int) $draft['report_id'], null,
            ['version_no' => (int) $draft['version_no'], 'orders' => array_keys($clean)]);
    }

    // ---------------------------------------------------------------- รูปแบบที่ประทับเพิ่มเติม (ชื่อ-สกุล / ตำแหน่ง / วันที่)

    /**
     * ข้อมูลสำหรับช่องเลือกในหน้าลงนาม
     * ยังไม่เคยเลือกในไฟล์นี้ = เสนอค่าที่ผู้ลงนามใช้ครั้งล่าสุดในลำดับเดียวกัน (ประทับจริงเฉพาะที่หน้าลงนามส่งมาหรือบันทึกไว้แล้ว)
     * @param array{0: string, 1: string} $signer
     * @return array{items: array<string, array{label: string, text: string}>, boxes: array<string, array>, order: int}
     */
    public static function extrasForm(array $version, int $order, int $userId, array $signer): array
    {
        $boxes = self::savedExtras((int) $version['id'], $order);
        if ($boxes === null) {
            $last = Database::instance()->fetchColumn(
                'SELECT extras FROM budget_service_report_sign_boxes WHERE sign_order = ? AND updated_by = ? AND extras IS NOT NULL ORDER BY updated_at DESC, id DESC LIMIT 1',
                [$order, $userId]);
            $boxes = self::decodeExtras($last);
            $boxes = $boxes === [] ? [] : self::resolve($boxes, self::pageCount(self::contentOf((int) $version['file_id'])));
        }
        $items = [];
        foreach (self::extraTexts($signer) as $kind => $text) {
            $items[$kind] = ['label' => ServiceReportLookup::SIGN_EXTRAS[$kind], 'text' => $text];
            if ($text === '') {
                unset($boxes[$kind]);
            }
        }

        return ['items' => $items, 'boxes' => $boxes, 'order' => $order];
    }

    /** @return array<string, string> ข้อความที่ประทับจริง (ชื่อและตำแหน่งค่าเดียวกับประวัติการลงนาม วันที่เป็นวันที่ลงนามเสมอ) */
    private static function extraTexts(array $signer): array
    {
        return ['name' => trim($signer[0]), 'position' => trim($signer[1]), 'date' => thai_date(date('Y-m-d'), false, true)];
    }

    /** @return array<string, array>|null กรอบเพิ่มเติมที่ส่งมา (null = ไม่ได้ส่งช่องนี้มา ใช้ค่าที่บันทึกไว้) */
    private static function cleanExtras(string $pdf, array $input): ?array
    {
        if (!is_array($input['extras'] ?? null)) {
            return null;
        }

        return $input['extras'] === [] ? [] : SigningService::cleanBoxesForPages(self::pageCount($pdf), $input['extras'], array_keys(ServiceReportLookup::SIGN_EXTRAS),
            ServiceReportLookup::EXTRA_MIN_W, ServiceReportLookup::EXTRA_MIN_H, 'กรอบเพิ่มเติม ');
    }

    /** @return array<string, array>|null null = ยังไม่เคยเลือก */
    private static function savedExtras(int $reportFileId, int $order): ?array
    {
        $raw = Database::instance()->fetchColumn('SELECT extras FROM budget_service_report_sign_boxes WHERE report_file_id = ? AND sign_order = ?', [$reportFileId, $order]);

        return is_string($raw) ? self::decodeExtras($raw) : null;
    }

    private static function decodeExtras(mixed $raw): array
    {
        $data = is_string($raw) ? json_decode($raw, true) : null;
        $out = [];
        foreach (array_keys(ServiceReportLookup::SIGN_EXTRAS) as $kind) {
            $b = is_array($data) ? ($data[$kind] ?? null) : null;
            if (is_array($b) && isset($b['page'], $b['x'], $b['y'], $b['w'], $b['h'])) {
                $out[$kind] = self::box($b);
            }
        }

        return $out;
    }

    /** บันทึกกรอบเพิ่มเติมของลำดับหนึ่ง (แถวกรอบลายเซ็นต้องมีอยู่แล้ว) · null = ไม่ได้ส่งมา คงค่าเดิม */
    private static function storeExtras(array $version, int $order, ?array $extras): void
    {
        if ($extras !== null) {
            Database::instance()->query('UPDATE budget_service_report_sign_boxes SET extras = ?, updated_by = ? WHERE report_file_id = ? AND sign_order = ?',
                [json_encode((object) $extras, JSON_THROW_ON_ERROR), Auth::id(), (int) $version['id'], $order]);
        }
    }

    // ---------------------------------------------------------------- ค่าเริ่มต้นของผู้ดูแล

    /** PDF ตัวอย่างที่ใช้วางกรอบ (null = ยังไม่ได้อัปโหลด) */
    public static function template(): ?array
    {
        $id = (int) Database::instance()->fetchColumn('SELECT setting_value FROM settings WHERE setting_key = ?', [ServiceReportLookup::SETTING_SIGN_TEMPLATE]);

        return $id > 0
            ? Database::instance()->fetch('SELECT * FROM files WHERE id = ? AND ref_type = ? AND deleted_at IS NULL', [$id, self::TEMPLATE_REF])
            : null;
    }

    /** อัปโหลด PDF ตัวอย่างจากระบบ SET · ตัวอย่างเดิมย้ายไปถังขยะของ Drive */
    public static function uploadTemplate(array $file): void
    {
        self::assertManage();
        ServiceReportService::validatePdf($file);
        self::pageCount((string) file_get_contents((string) $file['tmp_name'])); // อ่านโครงสร้างไม่ได้ = ประทับไม่ได้ ปฏิเสธก่อนอัปโหลด
        $old = self::template();
        $new = FileService::upload($file, [
            'module' => ServiceReportLookup::MODULE, 'ref_type' => self::TEMPLATE_REF, 'visibility' => 'private', 'title' => 'ตัวอย่างสำหรับวางกรอบลายเซ็น ปว.',
        ]);
        ServiceReportSettingsService::store([ServiceReportLookup::SETTING_SIGN_TEMPLATE => [(string) $new['id'], 'int']]);
        Audit::log('budget.report.sign_template_uploaded', ServiceReportLookup::MODULE, 'settings', ServiceReportLookup::SETTING_SIGN_TEMPLATE,
            ['file_id' => $old['id'] ?? null], ['file_id' => (int) $new['id']]);
        if ($old !== null) {
            FileService::delete($old);
        }
    }

    /** ค่าเริ่มต้นสำหรับแสดงบนตัวอย่าง (page 0 → หน้าสุดท้ายของตัวอย่าง) */
    public static function templateBoxes(array $template): array
    {
        return self::resolve(self::defaultBoxes(), self::pageCount(self::contentOf((int) $template['id'])));
    }

    /** บันทึกตำแหน่งเริ่มต้น · กรอบบนหน้าสุดท้ายของตัวอย่างเก็บเป็น "หน้าสุดท้าย" เพื่อใช้กับรายงานที่จำนวนหน้าต่างกัน */
    public static function saveDefaultBoxes(array $input): void
    {
        self::assertManage();
        $template = self::template() ?? throw new ValidationException(['boxes' => ['อัปโหลด PDF ตัวอย่างก่อนวางกรอบลายเซ็น']]);
        $pages = self::pageCount(self::contentOf((int) $template['id']));
        $orders = array_keys(ServiceReportLookup::SIGN_ORDERS);
        $clean = SigningService::cleanBoxesForPages($pages, $input, $orders);
        if (count($clean) !== count($orders)) {
            throw new ValidationException(['boxes' => ['ต้องวางกรอบลายเซ็นให้ครบทั้ง 4 ลำดับ']]);
        }
        foreach ($clean as $order => $b) {
            if ($b['page'] === $pages) {
                $clean[$order]['page'] = 0;
            }
        }
        $old = self::defaultBoxes();
        ServiceReportSettingsService::store([ServiceReportLookup::SETTING_SIGN_BOXES => [(string) json_encode($clean, JSON_THROW_ON_ERROR), 'json']]);
        Audit::log('settings.updated', ServiceReportLookup::MODULE, 'settings', ServiceReportLookup::SETTING_SIGN_BOXES, $old, $clean);
    }

    // ---------------------------------------------------------------- ครูลงนามลำดับ 1

    /**
     * งานของผู้ใช้ที่มีร่างพร้อมลงนาม (ตรวจเจ้าของงาน สถานะ และรอบเหมือนการส่ง)
     * @return array{assignment: array, report: array, draft: array}
     */
    public static function draftContext(int $assignmentId): array
    {
        ['assignment' => $a, 'report' => $report] = ServiceReportService::context($assignmentId);
        if (($reason = ServiceReportService::blockReason($a, $report)) !== null) {
            throw new ValidationException(['submit' => [$reason]]);
        }
        $draft = $report === null ? null : Database::instance()->fetch(
            "SELECT v.*, f.original_name, f.size_bytes FROM budget_service_report_files v JOIN files f ON f.id = v.file_id
             WHERE v.report_id = ? AND v.state = 'draft' ORDER BY v.version_no DESC LIMIT 1", [(int) $report['id']]);
        if ($draft === null) {
            throw new ValidationException(['file' => [($report['status'] ?? '') === 'revision_required'
                ? 'อัปโหลดไฟล์ฉบับแก้ไขใหม่ก่อนส่ง' : 'อัปโหลดไฟล์รายงาน PDF ก่อนส่ง']]);
        }

        return ['assignment' => $a, 'report' => $report, 'draft' => $draft];
    }

    /** เหตุที่ผู้ใช้ยังลงนามไม่ได้ (null = พร้อม) */
    public static function problem(int $userId): ?string
    {
        return SignatureService::ready($userId) ? null : 'ยังไม่มีภาพลายเซ็นในโปรไฟล์ กรุณาบันทึกลายเซ็นที่หน้าโปรไฟล์ก่อน';
    }

    /** @return array{0: string, 1: string} ชื่อ-สกุล และตำแหน่งของครูจากข้อมูลบุคลากร */
    public static function teacherSigner(int $userId): array
    {
        [$name, $position] = SigningService::signer($userId, 1);

        return [mb_substr($name, 0, 255), mb_substr($position, 0, 150)];
    }

    /** ตัวอย่างหลังลงนามลำดับ 1 (ไม่บันทึกไฟล์ ใช้ตำแหน่งที่ยังไม่บันทึกได้) */
    public static function previewDraft(int $assignmentId, array $boxInput): string
    {
        ['draft' => $draft] = self::draftContext($assignmentId);
        $userId = (int) Auth::id();
        self::assertReady($userId);
        $boxes = self::cleanDraftBoxes($draft, $boxInput) + self::boxes($draft);
        $pdf = self::contentOf((int) $draft['file_id']);

        return self::stamp($pdf, $boxes[1], $userId, self::teacherSigner($userId), null, self::cleanExtras($pdf, $boxInput) ?? self::savedExtras((int) $draft['id'], 1) ?? []);
    }

    /**
     * ลงนามลำดับ 1 ของร่าง: ยืนยันรหัสผ่าน → ประทับ → เก็บไฟล์ใหม่บน Drive (ยังไม่บันทึกแถวลายเซ็น)
     * ผู้เรียกบันทึกลายเซ็นด้วย record() ในธุรกรรมเดียวกับการเปลี่ยนสถานะ และเรียก discard() เมื่อธุรกรรมล้มเหลว
     * @return array{file: array, name: string, position: string, extras: list<string>}
     */
    public static function signDraft(array $assignment, array $draft, array $boxInput, #[\SensitiveParameter] string $password): array
    {
        $userId = (int) Auth::id();
        self::assertReady($userId);
        // บันทึกตำแหน่งก่อนตรวจรหัสผ่าน: ใส่รหัสผิดแล้วตำแหน่งที่จัดไว้ไม่หาย
        $pdf = self::contentOf((int) $draft['file_id']);
        self::storeBoxes((int) $draft['id'], self::cleanDraftBoxes($draft, $boxInput) + self::boxes($draft));
        self::storeExtras($draft, 1, self::cleanExtras($pdf, $boxInput));
        SigningService::confirmPassword($userId, $password, 'budget.report.sign_password_failed', ServiceReportLookup::MODULE);
        [$name, $position] = self::teacherSigner($userId);
        $extras = self::savedExtras((int) $draft['id'], 1) ?? [];
        $bytes = self::stamp($pdf, self::boxes($draft)[1], $userId, [$name, $position], null, $extras);

        return ['file' => self::storeSigned($bytes, $assignment, $draft, 1), 'name' => $name, 'position' => $position, 'extras' => array_keys($extras)];
    }

    // ---------------------------------------------------------------- ผู้ตรวจลงนามลำดับ 2-4

    /**
     * รายงานที่ผู้ใช้เป็นผู้ตรวจลำดับปัจจุบัน (404 เมื่อดูไม่ได้ · 403 เมื่อไม่ใช่ผู้ตรวจลำดับนี้)
     * @return array{assignment: array, report: array, version: array, order: int, signed: array<int, array>}
     */
    public static function reviewContext(int $reportId): array
    {
        $db = Database::instance();
        $assignmentId = $db->fetchColumn('SELECT assignment_id FROM budget_service_reports WHERE id = ? AND deleted_at IS NULL', [$reportId])
            ?? throw new HttpException(404, 'ไม่พบรายงาน');
        ['assignment' => $a, 'report' => $report] = ServiceReportService::context((int) $assignmentId);
        if ($report === null || !ServiceReportReviewService::canAct($report)) {
            throw new HttpException(403, 'คุณไม่มีสิทธิ์ตรวจรายงานนี้ในลำดับปัจจุบัน');
        }
        $version = $db->fetch('SELECT v.*, f.original_name, f.size_bytes FROM budget_service_report_files v JOIN files f ON f.id = v.file_id WHERE v.id = ?',
            [(int) $report['current_file_id']]) ?? throw new HttpException(404, 'ไม่พบไฟล์');

        return ['assignment' => $a, 'report' => $report, 'version' => $version, 'order' => (int) $report['current_step'] + 1,
            'signed' => self::active($reportId)[(int) $version['id']] ?? []];
    }

    /** เหตุที่ฉบับนี้ลงนามต่อไม่ได้ ต้องส่งกลับ (null = ลงนามต่อได้) */
    public static function chainProblem(array $ctx): ?string
    {
        for ($i = 1; $i < $ctx['order']; $i++) {
            if (!isset($ctx['signed'][$i])) {
                return "รายงานฉบับนี้ไม่มีลายเซ็นลำดับที่ {$i} (ส่งหรือตรวจก่อนเปิดใช้การลงนามอิเล็กทรอนิกส์) กรุณาส่งกลับให้ครูลงนามและส่งใหม่";
            }
        }

        return null;
    }

    /** @return array{0: string, 1: string, 2: bool} ชื่อจากข้อมูลบุคลากร ตำแหน่งตามลำดับที่ลงนาม และเป็นการปฏิบัติแทนหรือไม่ */
    public static function reviewerSigner(int $order, int $userId): array
    {
        [$name] = SigningService::signer($userId, 1);
        $delegated = ServiceReportReviewService::viaDelegation(ServiceReportReviewService::STEPS[$order - 1]['permission'], $userId);

        return [mb_substr($name, 0, 255), ($delegated ? 'ปฏิบัติหน้าที่แทน' : '') . ServiceReportLookup::SIGN_ORDERS[$order], $delegated];
    }

    /** ตัวอย่างหลังผู้ตรวจลงนาม (ลำดับ 4 แสดงตำแหน่งเลขที่เอกสารและ QR ด้วย) ไม่บันทึกไฟล์ */
    public static function previewReview(int $reportId, array $boxInput): string
    {
        $ctx = self::reviewContext($reportId);
        $userId = (int) Auth::id();
        self::assertReviewReady($ctx, $userId);
        $box = self::cleanReviewBox($ctx, $boxInput)[$ctx['order']] ?? self::boxes($ctx['version'])[$ctx['order']];

        $pdf = self::reviewSource($ctx);

        return self::stamp($pdf, $box, $userId, self::reviewerSigner($ctx['order'], $userId), $ctx['order'] === 4
            ? ['doc_no' => 'ตัวอย่าง', 'url' => SigningService::verifyUrl(str_repeat('0', 32), self::VERIFY_PATH)] : null,
            self::cleanExtras($pdf, $boxInput) ?? self::savedExtras((int) $ctx['version']['id'], $ctx['order']) ?? []);
    }

    /**
     * ผู้ตรวจลงนามต่อจากไฟล์ของลำดับก่อนหน้า (ผู้เรียกบันทึกด้วย record() ในธุรกรรมผลการตรวจ / discard() เมื่อล้มเหลว)
     * @param array{doc_no: string, verify_token: string}|null $document ลำดับ 4: เลขที่จองไว้ภายใต้ withDocumentNumber()
     * @return array{file: array, name: string, position: string, via_delegation: int, extras: list<string>}
     */
    public static function signReview(array $ctx, ?array $document): array
    {
        $userId = (int) Auth::id();
        $order = $ctx['order'];
        [$name, $position, $delegated] = self::reviewerSigner($order, $userId);
        $extras = self::savedExtras((int) $ctx['version']['id'], $order) ?? [];
        $bytes = self::stamp(self::reviewSource($ctx), self::boxes($ctx['version'])[$order], $userId, [$name, $position], $document === null ? null
            : ['doc_no' => $document['doc_no'], 'url' => SigningService::verifyUrl($document['verify_token'], self::VERIFY_PATH)], $extras);

        return [
            'file' => self::storeSigned($bytes, $ctx['assignment'], $ctx['version'], $order, $document['doc_no'] ?? null),
            'name' => $name,
            'position' => $position,
            'via_delegation' => $delegated ? 1 : 0,
            'extras' => array_keys($extras),
        ];
    }

    /** ที่อยู่ที่จะประทับใน QR เมื่อยังไม่ได้ตั้ง app.url (null = ตั้งแล้ว) · ประทับแล้วแก้ภายหลังไม่ได้ จึงเตือนก่อนอนุมัติ */
    public static function unsetVerifyHost(): ?string
    {
        return trim((string) config('app.url', '')) === '' ? (string) parse_url(SigningService::verifyUrl('', self::VERIFY_PATH), PHP_URL_HOST) : null;
    }

    /** ตรวจความพร้อม บันทึกตำแหน่งกรอบของตน และยืนยันรหัสผ่าน ก่อนลงนาม */
    public static function confirmReview(array $ctx, array $boxInput, #[\SensitiveParameter] string $password): void
    {
        $userId = (int) Auth::id();
        self::assertReviewReady($ctx, $userId);
        $order = $ctx['order'];
        self::storeBoxes((int) $ctx['version']['id'], self::cleanReviewBox($ctx, $boxInput) + [$order => self::boxes($ctx['version'])[$order]]);
        self::storeExtras($ctx['version'], $order, self::cleanExtras(self::reviewSource($ctx), $boxInput));
        SigningService::confirmPassword($userId, $password, 'budget.report.sign_password_failed', ServiceReportLookup::MODULE);
    }

    /**
     * จองเลขที่เอกสารลำดับถัดไปของปี พ.ศ. ที่อนุมัติ แล้วเรียก $fn ขณะถือล็อก (เลขต้องประทับในไฟล์ก่อนบันทึก)
     * อนุมัติพร้อมกันจึงได้เลขไม่ซ้ำ และเลขไม่ขาดช่วงเมื่ออนุมัติไม่สำเร็จ
     * @template T
     * @param callable(array{doc_no: string, verify_token: string}): T $fn
     * @return T
     */
    public static function withDocumentNumber(callable $fn): mixed
    {
        $db = Database::instance();
        $lock = 'bsr_doc_no_' . (string) $db->fetchColumn('SELECT DATABASE()');
        if ((int) $db->fetchColumn('SELECT GET_LOCK(?, 60)', [$lock]) !== 1) {
            throw new ValidationException(['decision' => ['มีการอนุมัติรายงานอื่นอยู่ กรุณาลองใหม่อีกครั้ง']]);
        }
        try {
            $prefix = preg_replace('/[^A-Za-z0-9]/', '', (string) Setting::get(ServiceReportLookup::SETTING_DOC_PREFIX, 'BS')) ?: 'BS';
            $head = substr($prefix, 0, 10) . '-' . ((int) date('Y') + 543) . '-';
            // FOR UPDATE: อ่านค่าล่าสุดที่บันทึกแล้วเสมอ ไม่ใช่ภาพข้อมูลเก่าของธุรกรรมที่ครอบอยู่
            $last = (int) $db->fetchColumn(
                "SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(doc_no, '-', -1) AS UNSIGNED)), 0) FROM budget_service_reports WHERE doc_no LIKE ? FOR UPDATE", [$head . '%']);

            return $fn(['doc_no' => $head . sprintf('%04d', $last + 1), 'verify_token' => bin2hex(random_bytes(16))]);
        } finally {
            $db->fetchColumn('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    /** ส่งกลับแก้ไข: ยกเลิกลายเซ็นทั้งหมดของฉบับนี้ (เก็บแถวและไฟล์ไว้เป็นประวัติ) เรียกภายในธุรกรรมผลการตรวจ */
    public static function revoke(Database $db, array $report, string $reason): int
    {
        $n = $db->query(
            'UPDATE budget_service_report_signatures SET revoked_at = ?, revoked_by = ?, revoke_reason = ? WHERE report_id = ? AND revoked_at IS NULL',
            [Database::now(), Auth::id(), mb_substr($reason, 0, 500), (int) $report['id']]
        )->rowCount();
        if ($n > 0) {
            Audit::log('budget.report.signatures_revoked', ServiceReportLookup::MODULE, 'budget_service_reports', (int) $report['id'], null,
                ['count' => $n, 'cycle_no' => (int) $report['cycle_no'], 'reason' => mb_substr($reason, 0, 500)]);
        }

        return $n;
    }

    /** บันทึกแถวลายเซ็น (เรียกภายในธุรกรรมที่ล็อกแถวรายงานแล้ว) · UNIQUE กันลงนามลำดับเดิมซ้ำในไฟล์เดียวกัน */
    public static function record(Database $db, array $draft, int $cycle, int $order, array $signed, ?int $reviewId = null): int
    {
        $id = $db->insert('budget_service_report_signatures', [
            'report_id' => (int) $draft['report_id'], 'report_file_id' => (int) $draft['id'], 'cycle_no' => $cycle, 'sign_order' => $order,
            'review_id' => $reviewId, 'via_delegation' => $signed['via_delegation'] ?? 0,
            'user_id' => Auth::id(), 'signer_name' => $signed['name'], 'signer_position' => $signed['position'],
            'signed_file_id' => (int) $signed['file']['id'], 'checksum_sha256' => (string) $signed['file']['checksum_sha256'],
            'size_bytes' => (int) $signed['file']['size_bytes'], 'ip_address' => substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45) ?: null,
            'signed_at' => Database::now(),
        ]);
        Audit::log('budget.report.signed', ServiceReportLookup::MODULE, 'budget_service_reports', (int) $draft['report_id'], null,
            ['order' => $order, 'version_no' => (int) $draft['version_no'], 'cycle_no' => $cycle, 'signature_id' => $id, 'checksum' => (string) $signed['file']['checksum_sha256'],
                'extras' => $signed['extras'] ?? []]);

        return $id;
    }

    /** บันทึกลายเซ็นไม่สำเร็จ: ทิ้งไฟล์ที่ประทับแล้วซึ่งไม่ผูกกับลายเซ็นใด (ย้ายไปถังขยะของ Drive) */
    public static function discard(array $signed): void
    {
        try {
            FileService::delete($signed['file']);
        } catch (\Throwable $e) {
            error_log('[budget sign discard] file ' . $signed['file']['id'] . ': ' . $e->getMessage());
        }
    }

    // ---------------------------------------------------------------- ตรวจสอบเอกสารสาธารณะ (QR)

    /**
     * ข้อมูลยืนยันเอกสารจากโทเคนใน QR (รูปแบบเดียวกับหน้าตรวจสอบกลาง) · ไม่มีไฟล์และไม่มีข้อมูลนักเรียน
     * @return array<string, mixed>|null
     */
    public static function findByToken(string $token): ?array
    {
        if (preg_match('/^[a-f0-9]{32}$/', $token) !== 1) {
            return null;
        }
        $r = Database::instance()->fetch(
            "SELECT r.id, r.doc_no, r.approved_at, r.current_file_id, a.room_name, p.report_month, f.checksum_sha256
             FROM budget_service_reports r
             JOIN budget_service_report_assignments a ON a.id = r.assignment_id
             JOIN budget_service_report_periods p ON p.id = r.period_id
             JOIN files f ON f.id = r.signed_file_id
             WHERE r.verify_token = ? AND r.status = 'approved' AND r.deleted_at IS NULL",
            [$token]
        );
        if ($r === null) {
            return null;
        }
        $signatures = array_values(self::active((int) $r['id'])[(int) $r['current_file_id']] ?? []);

        return [
            'doc_no' => $r['doc_no'], 'doc_type' => ServiceReportLookup::DOC_LABEL,
            'title' => 'เดือน' . ServiceReportLookup::monthLabel((string) $r['report_month']) . ' · ' . $r['room_name'],
            'owner_name' => $signatures[0]['signer_name'] ?? '-', 'approved_at' => $r['approved_at'], 'revoked_at' => null,
            'checksum_sha256' => $r['checksum_sha256'], 'signatures' => $signatures,
        ];
    }

    // ---------------------------------------------------------------- ดูลายเซ็น / ไฟล์ที่ลงนาม

    /** ลายเซ็นที่ถูกยกเลิกจากการส่งกลับแก้ไข (ใหม่ → เก่า) */
    public static function revoked(int $reportId): array
    {
        return Database::instance()->fetchAll(
            'SELECT s.*, v.version_no FROM budget_service_report_signatures s JOIN budget_service_report_files v ON v.id = s.report_file_id
             WHERE s.report_id = ? AND s.revoked_at IS NOT NULL ORDER BY s.id DESC', [$reportId]);
    }

    /** @return array<int, array<int, array>> ลายเซ็นที่มีผลของรายงาน: report_file_id => ลำดับ => แถว */
    public static function active(int $reportId): array
    {
        $out = [];
        foreach (Database::instance()->fetchAll(
            'SELECT * FROM budget_service_report_signatures WHERE report_id = ? AND revoked_at IS NULL ORDER BY sign_order', [$reportId]) as $s) {
            $out[(int) $s['report_file_id']][(int) $s['sign_order']] = $s;
        }

        return $out;
    }

    /** ไฟล์ที่ลงนามแล้ว ใช้สิทธิ์เดียวกับไฟล์ต้นฉบับของเวอร์ชันนั้น (404 เมื่อไม่มีสิทธิ์) */
    public static function fileForDownload(int $signatureId): array
    {
        $s = Database::instance()->fetch('SELECT * FROM budget_service_report_signatures WHERE id = ?', [$signatureId])
            ?? throw new HttpException(404, 'ไม่พบไฟล์');
        ['version' => $v, 'report' => $report] = ServiceReportService::fileForDownload((int) $s['report_file_id']);
        $file = Database::instance()->fetch('SELECT * FROM files WHERE id = ? AND deleted_at IS NULL', [(int) $s['signed_file_id']])
            ?? throw new HttpException(404, 'ไม่พบไฟล์');

        return ['signature' => $s, 'version' => $v, 'report' => $report, 'file' => $file];
    }

    // ---------------------------------------------------------------- ภายใน

    /** จำนวนหน้า · PDF ที่เข้ารหัสหรือโครงสร้างเสียประทับลายเซ็นไม่ได้ */
    public static function pageCount(string $bytes): int
    {
        try {
            $n = (new PdfReader($bytes))->pageCount();
        } catch (PdfException $e) {
            throw new ValidationException(['file' => ['อ่านไฟล์ PDF ไม่ได้: ' . $e->getMessage()]]);
        }
        if ($n < 1) {
            throw new ValidationException(['file' => ['ไฟล์ PDF ไม่มีหน้าเอกสาร']]);
        }

        return $n;
    }

    private static function assertManage(): void
    {
        if (!ServiceReportLookup::canManagePeriods()) {
            throw new HttpException(403);
        }
    }

    private static function assertReady(int $userId): void
    {
        if (($problem = self::problem($userId)) !== null) {
            throw new ValidationException(['signature' => [$problem]]);
        }
    }

    private static function assertReviewReady(array $ctx, int $userId): void
    {
        if (($problem = self::chainProblem($ctx)) !== null) {
            throw new ValidationException(['decision' => [$problem]]);
        }
        self::assertReady($userId);
    }

    /** ไฟล์ของลำดับก่อนหน้า (ประทับต่อกันเป็นลำดับ) */
    private static function reviewSource(array $ctx): string
    {
        return self::contentOf((int) $ctx['signed'][$ctx['order'] - 1]['signed_file_id']);
    }

    /** ผู้ตรวจปรับได้เฉพาะกรอบของลำดับตนเอง ค่าของลำดับอื่นที่ส่งมาไม่ถูกใช้ */
    private static function cleanReviewBox(array $ctx, array $input): array
    {
        return $input === [] ? [] : SigningService::cleanBoxesForPages(self::pageCount(self::reviewSource($ctx)), $input, [$ctx['order']]);
    }

    private static function storeSigned(string $bytes, array $assignment, array $version, int $order, ?string $docNo = null): array
    {
        return FileService::storePdf($bytes, $docNo !== null ? $docNo . '.pdf' : pathinfo((string) $version['original_name'], PATHINFO_FILENAME) . "_ลงนาม{$order}.pdf", [
            'module' => ServiceReportLookup::MODULE, 'ref_type' => ServiceReportService::REF_TYPE, 'ref_id' => (int) $version['report_id'], 'visibility' => 'private',
            'department_id' => $assignment['department_id'] !== null ? (int) $assignment['department_id'] : null,
            'title' => 'รายงาน ปว. ' . ServiceReportLookup::monthLabel((string) $assignment['report_month']) . ' ' . $assignment['room_name']
                . ($docNo !== null ? ' ' . $docNo : " (ลงนามลำดับ {$order})"),
        ]);
    }

    /**
     * @param array{0: string, 1: string} $signer ชื่อ-สกุล และตำแหน่งที่ประทับ (ค่าเดียวกับประวัติการลงนาม)
     * @param array{doc_no: string, url: string}|null $footer เลขที่เอกสาร + QR ท้ายหน้าสุดท้าย (ลำดับ 4)
     * @param array<string, array> $extras กรอบข้อความเพิ่มเติม (name/position/date => กรอบ)
     */
    private static function stamp(string $pdf, array $box, int $userId, array $signer, ?array $footer = null, array $extras = []): string
    {
        try {
            $stamper = new PdfStamper($pdf);
            $geo = $stamper->reader()->pageGeometry($box['page'] - 1);

            $items = [$box + ['image' => SigningService::stampImage($userId, $signer[0], $signer[1], $box['w'] * $geo['width'], $box['h'] * $geo['height'])]];
            $texts = self::extraTexts($signer);
            foreach ($extras as $kind => $b) {
                if ($texts[$kind] === '') {
                    throw new ValidationException(['boxes' => ['ไม่มีข้อมูล' . ServiceReportLookup::SIGN_EXTRAS[$kind] . 'ของผู้ลงนามในระบบ กรุณาเอารายการนี้ออกจากรูปแบบที่ประทับเพิ่มเติม']]);
                }
                $g = $stamper->reader()->pageGeometry($b['page'] - 1);
                $items[] = $b + ['image' => StampRenderer::signatureBlock(null, [$texts[$kind]], $b['w'] * $g['width'], $b['h'] * $g['height'], 36.0)];
            }
            if ($footer !== null) {
                array_push($items, ...SigningService::footerItems($stamper->reader(), $footer, ServiceReportLookup::DOC_LABEL));
            }

            return $stamper->stamp($items);
        } catch (PdfException $e) {
            throw new ValidationException(['file' => ['ประทับลายเซ็นลง PDF ไม่สำเร็จ: ' . $e->getMessage()]]);
        }
    }

    private static function contentOf(int $fileId): string
    {
        if (self::$content === null || self::$content[0] !== $fileId) {
            $file = Database::instance()->fetch('SELECT * FROM files WHERE id = ? AND deleted_at IS NULL', [$fileId])
                ?? throw new HttpException(404, 'ไม่พบไฟล์');
            self::$content = [$fileId, FileService::content($file)['content']];
        }

        return self::$content[1];
    }

    private static function cleanDraftBoxes(array $draft, array $input): array
    {
        return $input === [] ? [] : SigningService::cleanBoxesForPages(
            self::pageCount(self::contentOf((int) $draft['file_id'])), $input, array_keys(ServiceReportLookup::SIGN_ORDERS));
    }

    private static function initialBoxes(int $reportId, int $reportFileId, int $pageCount): array
    {
        $previous = Database::instance()->fetchColumn(
            'SELECT b.report_file_id FROM budget_service_report_sign_boxes b JOIN budget_service_report_files v ON v.id = b.report_file_id
             WHERE v.report_id = ? AND v.id <> ? ORDER BY v.version_no DESC LIMIT 1',
            [$reportId, $reportFileId]
        );

        return self::resolve(($previous !== null ? self::savedBoxes((int) $previous) : []) + self::defaultBoxes(), $pageCount);
    }

    private static function savedBoxes(int $reportFileId): array
    {
        $out = [];
        foreach (Database::instance()->fetchAll('SELECT * FROM budget_service_report_sign_boxes WHERE report_file_id = ? ORDER BY sign_order', [$reportFileId]) as $r) {
            $out[(int) $r['sign_order']] = self::box($r);
        }

        return $out;
    }

    private static function storeBoxes(int $reportFileId, array $boxes): void
    {
        foreach ($boxes as $order => $b) {
            Database::instance()->query(
                'INSERT INTO budget_service_report_sign_boxes (report_file_id, sign_order, page, x, y, w, h, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE page = VALUES(page), x = VALUES(x), y = VALUES(y), w = VALUES(w), h = VALUES(h), updated_by = VALUES(updated_by)',
                [$reportFileId, $order, $b['page'], $b['x'], $b['y'], $b['w'], $b['h'], Auth::id()]
            );
        }
    }

    /** page 0 = หน้าสุดท้าย · หน้าที่เกินจำนวนหน้าของไฟล์ใช้หน้าสุดท้าย */
    private static function resolve(array $boxes, int $pageCount): array
    {
        foreach ($boxes as $order => $b) {
            $boxes[$order]['page'] = $b['page'] < 1 ? $pageCount : min($b['page'], $pageCount);
        }
        ksort($boxes);

        return $boxes;
    }

    /** @return array{page: int, x: float, y: float, w: float, h: float} */
    private static function box(array $b): array
    {
        return ['page' => (int) $b['page'], 'x' => (float) $b['x'], 'y' => (float) $b['y'], 'w' => (float) $b['w'], 'h' => (float) $b['h']];
    }
}
