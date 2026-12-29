<?php

declare(strict_types=1);

namespace Modules\Budget\Controllers;

use Core\Controller;
use Core\Database;
use Core\Exceptions\HttpException;
use Core\Flash;
use Core\Response;
use Modules\Budget\Services\ServiceReportLookup;
use Modules\Budget\Services\ServiceReportReviewService;
use Modules\Budget\Services\ServiceReportService;

/** คิวตรวจรายงาน และบันทึกผลการตรวจ 3 ลำดับ (Phase 6.5) · "ผ่าน" = ลงนามลำดับ 2-4 ในขั้นเดียว (Phase 6.9.4) */
final class ServiceReportReviewController extends Controller
{
    public function queue(): Response
    {
        $steps = ServiceReportReviewService::stepsFor();
        if ($steps === []) {
            throw new HttpException(403);
        }

        return $this->view('budget::service_reports/reviews', [
            'title' => 'ตรวจสอบ/อนุมัติรายงาน ปว.',
            'steps' => $steps,
            'queue' => ServiceReportReviewService::queue(),
            'recent' => ServiceReportReviewService::recentDecisions(),
            'holders' => ServiceReportReviewService::holders(),
        ]);
    }

    public function decide(string $id): Response
    {
        $report = Database::instance()->fetch('SELECT assignment_id FROM budget_service_reports WHERE id = ? AND deleted_at IS NULL', [(int) $id])
            ?? throw new HttpException(404);
        ServiceReportService::context((int) $report['assignment_id']); // ตรวจสิทธิ์ดู (404 กัน IDOR)
        set_time_limit(300); // ดึงไฟล์และอัปโหลดฉบับลงนามผ่าน Google Drive
        $to = ServiceReportReviewService::decide((int) $id, array_filter($this->request->all(), 'is_scalar'), ServiceReportSigningController::parseBoxes($this->request->input('boxes', '')));
        Flash::success(match ($to) {
            'revision_required' => 'ส่งกลับให้ครูแก้ไขแล้ว',
            'approved' => 'อนุมัติและลงนามแล้ว เลขที่เอกสาร ' . Database::instance()->fetchColumn('SELECT doc_no FROM budget_service_reports WHERE id = ?', [(int) $id]),
            default => 'ลงนามและบันทึกผลการตรวจแล้ว รายงานส่งต่อไปยัง' . ServiceReportReviewService::STEPS[$to === 'reviewed' ? 2 : 3]['label'],
        });

        return $this->redirect($this->request->input('next') === 'queue'
            ? ServiceReportLookup::BASE_URL . '/reviews'
            : ServiceReportLookup::BASE_URL . '/assignments/' . (int) $report['assignment_id']);
    }
}
