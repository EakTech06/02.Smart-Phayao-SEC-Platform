<?php

declare(strict_types=1);

namespace Modules\Budget\Controllers;

use Core\Controller;
use Core\Response;
use Modules\Budget\Services\ServiceReportAssignmentService;
use Modules\Budget\Services\ServiceReportLookup;
use Modules\Budget\Services\ServiceReportPeriodService;
use Modules\Budget\Services\ServiceReportReminderService;
use Modules\Budget\Services\ServiceReportStatsService;
use Modules\Budget\Services\ServiceReportReviewService;

/** หน้าหลัก ปว.: รอบรายงาน (ผู้ดูแล/ผู้มีสิทธิ์ดูตามขอบเขต) และงานที่ได้รับมอบหมายของฉัน (ครู) */
final class ServiceReportController extends Controller
{
    public function index(): Response
    {
        ServiceReportPeriodService::ensureCurrentMonth();
        ServiceReportReminderService::runDaily(); // แจ้งเตือนกำหนดส่ง/ค้างตรวจ วันละครั้ง
        $scope = ServiceReportLookup::readScope();
        $canSeePeriods = ServiceReportLookup::canManagePeriods() || ServiceReportLookup::canManageAssignments()
            || in_array($scope, ['all', 'service_unit', 'department'], true);

        $mine = ServiceReportAssignmentService::mine();

        return $this->view('budget::service_reports/index', [
            'title' => 'รายงานผลการเข้ารับบริการ (ปว.)',
            'periods' => $canSeePeriods ? ServiceReportPeriodService::listWithCounts(ServiceReportLookup::canManagePeriods()) : [],
            'canSeePeriods' => $canSeePeriods,
            'mine' => $mine,
            'mySummary' => $mine !== [] ? ServiceReportStatsService::summary($mine) : null,
            'canViewStats' => ServiceReportStatsService::canViewStats(),
            'scope' => $scope,
            'canManagePeriods' => ServiceReportLookup::canManagePeriods(),
            'nextMonth' => self::suggestMonth(),
            'reviewCount' => ServiceReportReviewService::isReviewer() ? count(ServiceReportReviewService::queue()) : null,
        ]);
    }

    /** เดือนที่เสนอในฟอร์มสร้างรอบ: เดือนก่อนหน้าที่ยังไม่มีรอบ (สำหรับตั้งรอบย้อนหลัง) */
    private static function suggestMonth(): string
    {
        return date('Y-m', strtotime('first day of last month'));
    }
}
