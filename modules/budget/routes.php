<?php

declare(strict_types=1);

use Core\Router;
use Modules\Budget\Controllers\ServiceReportAdminController;
use Modules\Budget\Controllers\ServiceReportController;
use Modules\Budget\Controllers\ServiceReportDashboardController;
use Modules\Budget\Controllers\ServiceReportManageController;
use Modules\Budget\Controllers\ServiceReportReviewController;
use Modules\Budget\Controllers\ServiceReportSigningController;
use Modules\Budget\Controllers\ServiceReportSubmitController;
use Modules\Budget\Controllers\ServiceReportVerifyController;
use Modules\Budget\Services\ServiceReportLookup;
use Modules\Budget\Services\ServiceReportService;
use Modules\Budget\Services\ServiceReportSigningService;
use Modules\CoreAdmin\Services\FileService;

/** @var Router $router */

// ไฟล์ PDF ของรายงาน ปว. ที่เปิดผ่านบริการไฟล์กลาง (/files/{uuid}) ใช้สิทธิ์เดียวกับหน้ารายงาน
FileService::registerAttachmentPolicy(ServiceReportService::REF_TYPE,
    static fn (int $reportId, int $userId, array $file): bool => ServiceReportService::canViewAttachment($reportId, $userId, $file));
// PDF ตัวอย่างสำหรับวางกรอบลายเซ็น: เฉพาะผู้จัดการรอบรายงาน
FileService::registerAttachmentPolicy(ServiceReportSigningService::TEMPLATE_REF,
    static fn (int $refId, int $userId, array $file): bool => \Core\Rbac::can(ServiceReportLookup::RESOURCE . '.manage_periods_all', $userId));

// ฝ่ายบริหารงบประมาณ: รายงานผลการเข้ารับบริการ (ปว.)
// สิทธิ์ตรวจที่ middleware (perm:) และตรวจซ้ำรายรายการใน service (ขอบเขตข้อมูล / IDOR)
$read = 'perm:budget.service_reports.read_all,budget.service_reports.read_service_unit,budget.service_reports.read_department,'
    . 'budget.service_reports.read_own,budget.service_reports.manage_periods_all,budget.service_reports.manage_assignments_all,budget.service_reports.manage_reports_all,'
    . 'budget.service_reports.review1_all,budget.service_reports.review2_all,budget.service_reports.approve_all';
$review = 'perm:budget.service_reports.review1_all,budget.service_reports.review2_all,budget.service_reports.approve_all';
$periods = 'perm:budget.service_reports.manage_periods_all';
$assign = 'perm:budget.service_reports.manage_assignments_all';
$periodView = 'perm:budget.service_reports.read_all,budget.service_reports.read_service_unit,budget.service_reports.read_department,'
    . 'budget.service_reports.manage_periods_all,budget.service_reports.manage_assignments_all';

// Phase 6.9.4: ตรวจสอบเอกสารจาก QR Code (สาธารณะ ไม่ต้องเข้าสู่ระบบ)
$router->get(ServiceReportSigningService::VERIFY_PATH . '{token:[a-f0-9]+}', [ServiceReportVerifyController::class, 'show']);

$router->group(['middleware' => ['auth', 'password.fresh']], static function (Router $r) use ($read, $periods, $assign, $periodView, $review): void {
    $base = '/budget/service-reports';
    $r->get($base, [ServiceReportController::class, 'index'], [$read]);

    // Phase 6.3: รอบรายงาน
    $r->get($base . '/periods/{id:\d+}', [ServiceReportAdminController::class, 'period'], [$periodView]);
    $r->post($base . '/periods', [ServiceReportAdminController::class, 'periodStore'], ['csrf', $periods]);
    $r->put($base . '/periods/{id:\d+}', [ServiceReportAdminController::class, 'periodUpdate'], ['csrf', $periods]);
    $r->delete($base . '/periods/{id:\d+}', [ServiceReportAdminController::class, 'periodDestroy'], ['csrf', $periods]);
    $r->post($base . '/periods/{id:\d+}/restore', [ServiceReportAdminController::class, 'periodRestore'], ['csrf', $periods]);

    // Phase 6.3: ผู้รับผิดชอบรายงาน
    $r->post($base . '/periods/{id:\d+}/generate', [ServiceReportAdminController::class, 'generate'], ['csrf', $assign]);
    $r->post($base . '/periods/{id:\d+}/assignments', [ServiceReportAdminController::class, 'assignmentStore'], ['csrf', $assign]);
    $r->put($base . '/assignments/{id:\d+}/teacher', [ServiceReportAdminController::class, 'assignmentChangeTeacher'], ['csrf', $assign]);
    $r->delete($base . '/assignments/{id:\d+}', [ServiceReportAdminController::class, 'assignmentCancel'], ['csrf', $assign]);

    // Phase 6.4: อัปโหลดและส่งรายงาน PDF (ตรวจเจ้าของงาน/ขอบเขตรายรายการใน ServiceReportService)
    $reportView = $read . ',budget.service_reports.submit_own';
    $submit = 'perm:budget.service_reports.submit_own';
    $r->get($base . '/assignments/{id:\d+}', [ServiceReportSubmitController::class, 'show'], [$reportView]);
    $r->post($base . '/assignments/{id:\d+}/upload', [ServiceReportSubmitController::class, 'upload'], ['csrf', $submit]);
    $r->get($base . '/files/{id:\d+}', [ServiceReportSubmitController::class, 'download'], [$reportView]);

    // Phase 6.9.3: ครูวางกรอบ ดูตัวอย่าง ลงนามลำดับ 1 และส่ง (เจ้าของงาน/สถานะตรวจใน service)
    $r->get($base . '/assignments/{id:\d+}/sign', [ServiceReportSigningController::class, 'page'], [$submit]);
    $r->post($base . '/assignments/{id:\d+}/sign/boxes', [ServiceReportSigningController::class, 'boxes'], ['csrf', $submit]);
    $r->post($base . '/assignments/{id:\d+}/sign/preview', [ServiceReportSigningController::class, 'preview'], ['csrf', $submit]);
    $r->post($base . '/assignments/{id:\d+}/submit', [ServiceReportSigningController::class, 'submit'], ['csrf', $submit]);
    $r->get($base . '/signed/{id:\d+}', [ServiceReportSigningController::class, 'signed'], [$reportView]);

    // Phase 6.5: ตรวจสอบ 3 ลำดับ / ส่งกลับแก้ไข / อนุมัติ (ตรวจลำดับ สิทธิ์ และผู้ส่งเองใน ServiceReportReviewService)
    $r->get($base . '/reviews', [ServiceReportReviewController::class, 'queue'], [$review]);
    $r->post($base . '/reports/{id:\d+}/review', [ServiceReportReviewController::class, 'decide'], ['csrf', $review]);
    // Phase 6.9.4: ผู้ตรวจวางกรอบ ดูตัวอย่าง และลงนามลำดับ 2-4 (ส่งผลผ่าน POST …/review)
    $r->get($base . '/reports/{id:\d+}/sign', [ServiceReportSigningController::class, 'reviewPage'], [$review]);
    $r->post($base . '/reports/{id:\d+}/sign/preview', [ServiceReportSigningController::class, 'reviewPreview'], ['csrf', $review]);

    // Phase 6.7: Dashboard และรายงานสถิติ (ขอบเขตข้อมูลตรวจใน ServiceReportStatsService) · ส่งออกต้องมี export_all
    $r->get($base . '/dashboard', [ServiceReportDashboardController::class, 'dashboard'], [$read]);
    $r->get($base . '/reports', [ServiceReportDashboardController::class, 'report'], [$read]);
    // ผู้ดูแลระบบจัดการรายงานที่ครูส่ง (ลบ = ซ่อนและกู้คืนได้)
    $manage = 'perm:budget.service_reports.manage_reports_all';
    $r->get($base . '/reports/deleted', [ServiceReportManageController::class, 'deleted'], [$manage]);
    $r->put($base . '/reports/{id:\d+}', [ServiceReportManageController::class, 'update'], ['csrf', $manage]);
    $r->post($base . '/reports/{id:\d+}/return', [ServiceReportManageController::class, 'returnForRevision'], ['csrf', $manage]);
    $r->delete($base . '/reports/{id:\d+}', [ServiceReportManageController::class, 'destroy'], ['csrf', $manage]);
    $r->post($base . '/reports/{id:\d+}/restore', [ServiceReportManageController::class, 'restore'], ['csrf', $manage]);

    $r->get($base . '/reports/export', [ServiceReportDashboardController::class, 'export'], ['perm:budget.service_reports.export_all']);

    // ตั้งค่า
    $r->get($base . '/settings', [ServiceReportAdminController::class, 'settings'], [$periods]);
    $r->put($base . '/settings', [ServiceReportAdminController::class, 'settingsUpdate'], ['csrf', $periods]);
    // Phase 6.9.3: ตำแหน่งลายเซ็นเริ่มต้น
    $r->get($base . '/settings/signing', [ServiceReportSigningController::class, 'template'], [$periods]);
    $r->get($base . '/settings/signing/file', [ServiceReportSigningController::class, 'templateFile'], [$periods]);
    $r->post($base . '/settings/signing/upload', [ServiceReportSigningController::class, 'templateUpload'], ['csrf', $periods]);
    $r->post($base . '/settings/signing/boxes', [ServiceReportSigningController::class, 'templateSave'], ['csrf', $periods]);
});
