<?php

declare(strict_types=1);

namespace Modules\Budget\Controllers;

use Core\Audit;
use Core\Controller;
use Core\Flash;
use Core\Response;
use Modules\Budget\Services\ServiceReportAssignmentService;
use Modules\Budget\Services\ServiceReportLookup;
use Modules\Budget\Services\ServiceReportManageService;
use Modules\Budget\Services\ServiceReportNotifier;
use Modules\Budget\Services\ServiceReportReviewService;
use Modules\Budget\Services\ServiceReportService;
use Modules\Budget\Services\ServiceReportSigningService;
use Modules\CoreAdmin\Services\FileService;

/** หน้ารายงานของงานที่มอบหมาย: อัปโหลด PDF (ร่าง) สถานะ ประวัติ และดาวน์โหลดทุกเวอร์ชัน · การลงนามและส่งอยู่ที่ ServiceReportSigningController */
final class ServiceReportSubmitController extends Controller
{
    public function show(string $id): Response
    {
        ['assignment' => $a, 'report' => $report] = ServiceReportService::context((int) $id);
        // ผู้ตรวจลำดับปัจจุบันเปิดหน้า = บันทึกการเปิดตรวจ (ลำดับ 1: submitted → under_review)
        if ($report !== null && ServiceReportReviewService::canAct($report)) {
            ServiceReportReviewService::open((int) $report['id']);
            ['report' => $report] = ServiceReportService::context((int) $id);
        }
        $versions = $report !== null ? ServiceReportService::versions((int) $report['id']) : [];
        $draft = null;
        foreach ($versions as $v) {
            if ($v['state'] === 'draft') {
                $draft = $v;
                break;
            }
        }

        return $this->view('budget::service_reports/report', [
            'title' => 'รายงาน ปว. ' . ServiceReportLookup::monthLabel((string) $a['report_month']) . ' · ' . $a['room_name'],
            'a' => $a,
            'report' => $report,
            'versions' => $versions,
            'draft' => $draft,
            'status' => ServiceReportAssignmentService::displayStatus($report['status'] ?? null, (string) $a['due_date']),
            'blockReason' => ServiceReportService::blockReason($a, $report),
            'isOwner' => ServiceReportService::isOwner($a),
            'pastDue' => ServiceReportLookup::isPastDue((string) $a['due_date']),
            'signatures' => $report !== null ? ServiceReportSigningService::active((int) $report['id']) : [],
            'maxMb' => ServiceReportLookup::maxMb(),
            'canSeePeriod' => in_array(ServiceReportLookup::readScope(), ['all', 'service_unit', 'department'], true)
                || ServiceReportLookup::canManageAssignments(),
            'canReview' => $canReview = $report !== null && ServiceReportReviewService::canAct($report),
            'signProblem' => $canReview ? ServiceReportSigningService::chainProblem(ServiceReportSigningService::reviewContext((int) $report['id'])) : null,
            'revokedSigns' => $report !== null ? ServiceReportSigningService::revoked((int) $report['id']) : [],
            'ownNotice' => $report !== null ? ServiceReportReviewService::ownReportNotice($report) : null,
            'history' => $report !== null ? ServiceReportReviewService::history((int) $report['id']) : [],
            'lastReturn' => $report !== null && $report['status'] === 'revision_required' ? ServiceReportReviewService::lastReturn((int) $report['id']) : null,
            'holders' => $report !== null && isset(ServiceReportReviewService::STEPS[(int) $report['current_step']]) ? ServiceReportReviewService::holders()[(int) $report['current_step']] : [],
            'reminders' => ServiceReportLookup::canManageAssignments() ? ServiceReportNotifier::historyFor((int) $a['id']) : [],
            'canManageReports' => ServiceReportLookup::canManageReports(),
            'openManage' => $this->request->query('manage', '') === '1',
            'deletedReports' => ServiceReportLookup::canManageReports() ? ServiceReportManageService::deleted((int) $a['id']) : [],
        ]);
    }

    public function upload(string $id): Response
    {
        $file = $_FILES['file'] ?? ['error' => UPLOAD_ERR_NO_FILE];
        ServiceReportService::uploadDraft((int) $id, is_array($file) ? $file : ['error' => UPLOAD_ERR_NO_FILE]);
        Flash::success('อัปโหลดไฟล์แล้ว ตรวจตำแหน่งลายเซ็น แล้วลงนามเพื่อส่งรายงาน');

        // ฟอร์มอัปโหลดส่งผ่าน XHR (แถบ %) ตอบ JSON ให้สคริปต์เปลี่ยนหน้าเอง
        $path = ServiceReportLookup::BASE_URL . '/assignments/' . (int) $id . '/sign';

        return $this->request->expectsJson() ? $this->success(['redirect' => url($path)]) : $this->redirect($path);
    }

    /** ดาวน์โหลด/แสดงตัวอย่างผ่าน PHP proxy (ตรวจสิทธิ์ทุกครั้ง) */
    public function download(string $id): Response
    {
        ['version' => $v, 'file' => $file, 'report' => $report] = ServiceReportService::fileForDownload((int) $id);
        $data = FileService::content($file);
        Audit::log('budget.report.downloaded', ServiceReportLookup::MODULE, 'budget_service_reports', (int) $report['id'], null,
            ['version_no' => (int) $v['version_no']]);

        return self::pdf($data['content'], (string) $file['original_name'], $this->request->query('inline', '') === '1');
    }

    /** คำตอบ PDF ของรายงาน ปว. (ฝังในหน้าเว็บของระบบได้ ไม่แคชในเบราว์เซอร์) */
    public static function pdf(string $content, string $name, bool $inline): Response
    {
        $ascii = preg_replace('/[^A-Za-z0-9._-]/', '_', $name);

        return new Response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Length' => (string) strlen($content),
            'Content-Disposition' => ($inline ? 'inline' : 'attachment') . "; filename=\"{$ascii}\"; filename*=UTF-8''" . rawurlencode($name),
            'Content-Security-Policy' => "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; frame-ancestors 'self'",
            'X-Frame-Options' => 'SAMEORIGIN',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
