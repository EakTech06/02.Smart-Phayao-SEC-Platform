<?php

declare(strict_types=1);

namespace Modules\Budget\Controllers;

use Core\Audit;
use Core\Controller;
use Core\Exceptions\HttpException;
use Core\Response;
use Core\Setting;
use Core\XlsxWriter;
use Modules\Budget\Services\ServiceReportLookup;
use Modules\Budget\Services\ServiceReportStatsService as Stats;

/** Dashboard ผู้ตรวจ/ผู้บริหาร และรายงานสถิติ 3 รูปแบบ พร้อมส่งออก Excel / พิมพ์ PDF (Phase 6.7) */
final class ServiceReportDashboardController extends Controller
{
    public function dashboard(): Response
    {
        if (!Stats::canViewStats()) {
            throw new HttpException(403);
        }
        $filters = Stats::filters($this->request->all());
        $rows = Stats::rows($filters);
        $options = Stats::options();

        return $this->view('budget::service_reports/dashboard', [
            'title' => 'Dashboard รายงาน ปว.',
            'filters' => $filters,
            'options' => $options,
            'summary' => Stats::summary($rows),
            'months' => Stats::byMonth($rows),
            'rooms' => Stats::byRoom($rows),
            'statuses' => Stats::byStatus($rows),
            'missing' => array_slice(Stats::notSubmitted($rows), 0, 200),
            'canExport' => Stats::canExport(),
        ]);
    }

    public function report(): Response
    {
        if (!Stats::canViewStats()) {
            throw new HttpException(403);
        }
        $filters = Stats::filters($this->request->all());
        $type = in_array($this->request->query('type', ''), ['overview', 'room', 'person'], true) ? (string) $this->request->query('type') : 'overview';
        $rows = Stats::rows($filters);
        $options = Stats::options();

        return $this->view('budget::service_reports/reports', [
            'title' => 'รายงานสถิติ ปว.',
            'type' => $type,
            'filters' => $filters,
            'options' => $options,
            'filterText' => Stats::filterText($filters, $options),
            'summary' => Stats::summary($rows),
            'rooms' => Stats::byRoom($rows),
            'persons' => $type === 'person' ? Stats::persons($rows) : [],
            'missing' => $type === 'overview' ? Stats::notSubmitted($rows) : [],
            'orgName' => (string) Setting::get('org.name', config('app.org')),
            'canExport' => Stats::canExport(),
        ]);
    }

    /** ส่งออก Excel ทุกรูปแบบในไฟล์เดียว (สิทธิ์ export_all ตรวจที่ route และที่นี่) */
    public function export(): Response
    {
        if (!Stats::canExport() || !Stats::canViewStats()) {
            throw new HttpException(403);
        }
        $filters = Stats::filters($this->request->all());
        $rows = Stats::rows($filters);
        $text = Stats::filterText($filters, Stats::options());
        $xlsx = new XlsxWriter();
        foreach (Stats::toSheets($rows, (string) Setting::get('org.name', config('app.org')), $text) as $name => $sheet) {
            $xlsx->addSheet($name, $sheet);
        }
        $content = $xlsx->build();
        Audit::log('budget.report_export', ServiceReportLookup::MODULE, 'report', null, null, ['filters' => $text, 'format' => 'xlsx', 'rows' => count($rows)]);
        $name = 'รายงาน_ปว_' . date('Y-m-d') . '.xlsx';

        return new Response($content, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Length' => (string) strlen($content),
            'Content-Disposition' => 'attachment; filename="service-report-' . date('Ymd') . ".xlsx\"; filename*=UTF-8''" . rawurlencode($name),
        ]);
    }
}
