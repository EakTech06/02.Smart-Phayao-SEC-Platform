<?php

declare(strict_types=1);

namespace Modules\Budget\Controllers;

use Core\Audit;
use Core\Auth;
use Core\Controller;
use Core\Exceptions\HttpException;
use Core\Exceptions\ValidationException;
use Core\Flash;
use Core\Response;
use Modules\Budget\Services\ServiceReportLookup;
use Modules\Budget\Services\ServiceReportReviewService;
use Modules\Budget\Services\ServiceReportService;
use Modules\Budget\Services\ServiceReportSigningService;
use Modules\CoreAdmin\Services\FileService;

/**
 * ลงนามอิเล็กทรอนิกส์ในรายงาน ปว. (Phase 6.9.3-6.9.4)
 * - ผู้ดูแล: อัปโหลด PDF ตัวอย่างและตั้งตำแหน่งกรอบเริ่มต้น (manage_periods_all)
 * - ครู: วางกรอบ ดูตัวอย่าง ลงนามลำดับ 1 และส่ง (submit_own + เจ้าของงาน ตรวจใน service)
 * - ผู้ตรวจ: วางกรอบของตน ดูตัวอย่าง (ผู้ตรวจลำดับปัจจุบัน ตรวจใน service) · บันทึกผลที่ ServiceReportReviewController::decide
 */
final class ServiceReportSigningController extends Controller
{
    // ---------------------------------------------------------------- ผู้ดูแล

    public function template(): Response
    {
        $template = ServiceReportSigningService::template();
        $boxes = null;
        $problem = null;
        if ($template !== null) {
            try {
                $boxes = ServiceReportSigningService::templateBoxes($template);
            } catch (HttpException $e) { // Drive ขัดข้อง: ยังเปิดหน้าเพื่ออัปโหลดตัวอย่างใหม่ได้
                $problem = $this->message($e);
            }
        }

        return $this->view('budget::service_reports/sign_template', [
            'title' => 'ตำแหน่งลายเซ็นเริ่มต้น (ปว.)',
            'template' => $template,
            'boxes' => $boxes,
            'problem' => $problem,
            'maxMb' => ServiceReportLookup::maxMb(),
        ]);
    }

    public function templateUpload(): Response
    {
        $file = $_FILES['file'] ?? null;
        ServiceReportSigningService::uploadTemplate(is_array($file) ? $file : ['error' => UPLOAD_ERR_NO_FILE]);
        Flash::success('อัปโหลด PDF ตัวอย่างแล้ว ลากกรอบลายเซ็นไปวางแล้วกดบันทึก');
        $path = ServiceReportLookup::BASE_URL . '/settings/signing';

        return $this->request->expectsJson() ? $this->success(['redirect' => url($path)]) : $this->redirect($path);
    }

    public function templateFile(): Response
    {
        $file = ServiceReportSigningService::template() ?? throw new HttpException(404, 'ไม่พบไฟล์');

        return ServiceReportSubmitController::pdf(FileService::content($file)['content'], (string) $file['original_name'], true);
    }

    public function templateSave(): Response
    {
        ServiceReportSigningService::saveDefaultBoxes($this->boxInput());
        Flash::success('บันทึกตำแหน่งลายเซ็นเริ่มต้นแล้ว ใช้กับไฟล์ที่ครูอัปโหลดหลังจากนี้');

        return $this->redirect(ServiceReportLookup::BASE_URL . '/settings/signing');
    }

    // ---------------------------------------------------------------- ครู (ลำดับ 1)

    public function page(string $id): Response
    {
        try {
            ['assignment' => $a, 'report' => $report, 'draft' => $draft] = ServiceReportSigningService::draftContext((int) $id);
        } catch (ValidationException $e) { // ส่งไปแล้ว / ยังไม่มีไฟล์ / รอบปิด: กลับหน้ารายงานพร้อมเหตุผล
            Flash::warning($this->message($e));

            return $this->redirect(ServiceReportLookup::BASE_URL . '/assignments/' . (int) $id);
        }
        $userId = (int) Auth::id();
        [$name, $position] = ServiceReportSigningService::teacherSigner($userId);

        return $this->view('budget::service_reports/sign', [
            'title' => 'ลงนามและส่งรายงาน ปว. ' . ServiceReportLookup::monthLabel((string) $a['report_month']) . ' · ' . $a['room_name'],
            'a' => $a,
            'report' => $report,
            'draft' => $draft,
            'boxes' => ServiceReportSigningService::boxes($draft),
            'problem' => ServiceReportSigningService::problem($userId),
            'signerName' => $name,
            'signerPosition' => $position,
            'extras' => ServiceReportSigningService::extrasForm($draft, 1, $userId, [$name, $position]),
            'confirmText' => ServiceReportLookup::confirmText(),
            'pastDue' => ServiceReportLookup::isPastDue((string) $a['due_date']),
        ]);
    }

    public function boxes(string $id): Response
    {
        ServiceReportSigningService::saveDraftBoxes((int) $id, $this->boxInput());
        Flash::success('บันทึกตำแหน่งลายเซ็นแล้ว');

        return $this->redirect(ServiceReportLookup::BASE_URL . '/assignments/' . (int) $id . '/sign');
    }

    /** ตัวอย่างหลังลงนาม (ไม่บันทึก) · ข้อผิดพลาดตอบ JSON {error} ให้หน้าวางกรอบแสดง */
    public function preview(string $id): Response
    {
        return $this->previewResponse(fn (): string => ServiceReportSigningService::previewDraft((int) $id, $this->boxInput()));
    }

    /** @param callable(): string $make */
    private function previewResponse(callable $make): Response
    {
        set_time_limit(300);
        try {
            $bytes = $make();
        } catch (ValidationException $e) {
            return Response::json(['error' => $this->message($e)], 422);
        } catch (HttpException $e) {
            return Response::json(['error' => $e->getMessage()], $e->getStatus());
        }

        return ServiceReportSubmitController::pdf($bytes, 'preview.pdf', true);
    }

    /** ลงนามลำดับ 1 และส่งรายงาน */
    public function submit(string $id): Response
    {
        set_time_limit(300); // ดึงไฟล์และอัปโหลดฉบับลงนามผ่าน Google Drive
        ServiceReportService::submit((int) $id, array_filter($this->request->all(), 'is_scalar'), $this->boxInput());
        Flash::success('ลงนามและส่งรายงานแล้ว รายงานเข้าสู่การตรวจสอบลำดับที่ 1');
        $path = ServiceReportLookup::BASE_URL . '/assignments/' . (int) $id;

        return $this->request->expectsJson() ? $this->success(['redirect' => url($path)]) : $this->redirect($path);
    }

    // ---------------------------------------------------------------- ผู้ตรวจ (ลำดับ 2-4)

    public function reviewPage(string $id): Response
    {
        $ctx = ServiceReportSigningService::reviewContext((int) $id);
        $a = $ctx['assignment'];
        if (($chain = ServiceReportSigningService::chainProblem($ctx)) !== null) {
            Flash::warning($chain);

            return $this->redirect(ServiceReportLookup::BASE_URL . '/assignments/' . (int) $a['id']);
        }
        ServiceReportReviewService::open((int) $id); // บันทึกการเปิดตรวจ
        $userId = (int) Auth::id();
        [$name, $position] = ServiceReportSigningService::reviewerSigner($ctx['order'], $userId);

        return $this->view('budget::service_reports/sign_review', [
            'title' => 'ตรวจและลงนามรายงาน ปว. ' . ServiceReportLookup::monthLabel((string) $a['report_month']) . ' · ' . $a['room_name'],
            'a' => $a,
            'report' => $ctx['report'],
            'version' => $ctx['version'],
            'order' => $ctx['order'],
            'signed' => $ctx['signed'],
            'unsetHost' => $ctx['order'] === 4 ? ServiceReportSigningService::unsetVerifyHost() : null,
            'boxes' => ServiceReportSigningService::boxes($ctx['version']),
            'extras' => ServiceReportSigningService::extrasForm($ctx['version'], $ctx['order'], $userId, [$name, $position]),
            'problem' => ServiceReportSigningService::problem($userId),
            'signerName' => $name,
            'signerPosition' => $position,
        ]);
    }

    public function reviewPreview(string $id): Response
    {
        return $this->previewResponse(fn (): string => ServiceReportSigningService::previewReview((int) $id, $this->boxInput()));
    }

    /** ไฟล์ที่ลงนามแล้ว ผ่าน PHP proxy (สิทธิ์เดียวกับไฟล์ต้นฉบับ) */
    public function signed(string $id): Response
    {
        ['signature' => $s, 'version' => $v, 'report' => $report, 'file' => $file] = ServiceReportSigningService::fileForDownload((int) $id);
        $data = FileService::content($file);
        Audit::log('budget.report.signed_downloaded', ServiceReportLookup::MODULE, 'budget_service_reports', (int) $report['id'], null,
            ['version_no' => (int) $v['version_no'], 'order' => (int) $s['sign_order']]);

        return ServiceReportSubmitController::pdf($data['content'], (string) $file['original_name'], $this->request->query('inline', '') === '1');
    }

    // ---------------------------------------------------------------- ภายใน

    /** @return array<int|string, mixed> */
    private function boxInput(): array
    {
        return self::parseBoxes($this->request->input('boxes', ''));
    }

    /** @return array<int|string, mixed> ตำแหน่งกรอบจากฟอร์ม (JSON) */
    public static function parseBoxes(mixed $raw): array
    {
        $boxes = is_string($raw) && strlen($raw) <= 4000 ? json_decode($raw, true) : null;

        return is_array($boxes) ? $boxes : [];
    }

    private function message(HttpException $e): string
    {
        return $e instanceof ValidationException ? implode(' ', array_merge(...array_values($e->errors()))) : $e->getMessage();
    }
}
