<?php

declare(strict_types=1);

namespace Modules\Budget\Controllers;

use Core\Controller;
use Core\Exceptions\HttpException;
use Core\Flash;
use Core\Response;
use Modules\Budget\Services\ServiceReportAssignmentService;
use Modules\Budget\Services\ServiceReportLookup;
use Modules\Budget\Services\ServiceReportPeriodService;
use Modules\Budget\Services\ServiceReportSettingsService;

/** ผู้ดูแล ปว.: รอบรายงาน ผู้รับผิดชอบรายงาน และตั้งค่า (Phase 6.3) */
final class ServiceReportAdminController extends Controller
{
    private const BASE = ServiceReportLookup::BASE_URL;

    /** รายละเอียดรอบ: งานที่มอบหมายตามขอบเขตสิทธิ์ + ข้อมูลทะเบียนที่ยังไม่ครบ (ผู้ดูแลผู้รับผิดชอบ) */
    public function period(string $id): Response
    {
        $period = ServiceReportPeriodService::findOrFail((int) $id);
        $manage = ServiceReportLookup::canManageAssignments();
        $resolved = $manage ? ServiceReportAssignmentService::resolve($period) : null;

        return $this->view('budget::service_reports/period', [
            'title' => 'รอบรายงาน ' . ServiceReportLookup::monthLabel((string) $period['report_month']),
            'period' => $period,
            'assignments' => ServiceReportAssignmentService::forPeriod($period, $manage && $this->request->query('cancelled') === '1'),
            'showCancelled' => $manage && $this->request->query('cancelled') === '1',
            'incomplete' => $resolved['incomplete'] ?? [],
            'asOf' => $resolved['as_of'] ?? null,
            'canManageAssignments' => $manage,
            'canManagePeriods' => ServiceReportLookup::canManagePeriods(),
            'canManageReports' => ServiceReportLookup::canManageReports(),
            'employees' => $manage ? ServiceReportAssignmentService::employeeOptions() : [],
            'rooms' => $manage ? ServiceReportAssignmentService::roomOptions($period) : [],
        ]);
    }

    public function periodStore(): Response
    {
        $id = ServiceReportPeriodService::create($this->request->all());
        $period = ServiceReportPeriodService::findOrFail($id);
        $label = ServiceReportLookup::monthLabel((string) $period['report_month']);
        if (ServiceReportLookup::canManageAssignments()) {
            $s = ServiceReportAssignmentService::generate($id);
            Flash::success("สร้างรอบรายงาน{$label}แล้ว · ผู้รับผิดชอบ {$s['added']} งาน นักเรียน {$s['students']} คน"
                . ($s['incomplete'] > 0 ? " · ข้อมูลทะเบียนไม่ครบ {$s['incomplete']} คน" : ''));
        } else {
            Flash::success("สร้างรอบรายงาน{$label}แล้ว");
        }

        return $this->redirect(self::BASE . '/periods/' . $id);
    }

    public function periodUpdate(string $id): Response
    {
        ServiceReportPeriodService::update((int) $id, $this->request->all());
        Flash::success('บันทึกรอบรายงานแล้ว');

        return $this->redirect(self::BASE . '/periods/' . (int) $id);
    }

    public function periodDestroy(string $id): Response
    {
        ServiceReportPeriodService::delete((int) $id);
        Flash::success('ลบรอบรายงานแล้ว (กู้คืนได้จากรายการรอบ)');

        return $this->redirect(self::BASE);
    }

    public function periodRestore(string $id): Response
    {
        ServiceReportPeriodService::restore((int) $id);
        Flash::success('กู้คืนรอบรายงานแล้ว');

        return $this->redirect(self::BASE . '/periods/' . (int) $id);
    }

    public function generate(string $id): Response
    {
        $s = ServiceReportAssignmentService::generate((int) $id);
        if ($s['no_year']) {
            Flash::warning('เดือนของรอบนี้ไม่อยู่ในช่วงปีการศึกษาใด ตรวจวันที่เริ่มต้น/สิ้นสุดปีการศึกษาที่ตั้งค่าระบบก่อน');
        } else {
            Flash::success(sprintf('ปรับปรุงรายชื่อผู้รับผิดชอบแล้ว · เพิ่ม %d · ปรับ %d · ยกเลิก %d · คงไว้ %d งาน · นักเรียน %d คน%s',
                $s['added'], $s['updated'], $s['removed'], $s['kept'], $s['students'],
                $s['incomplete'] > 0 ? " · ข้อมูลทะเบียนไม่ครบ {$s['incomplete']} คน" : ''));
        }

        return $this->redirect(self::BASE . '/periods/' . (int) $id);
    }

    public function assignmentStore(string $id): Response
    {
        ServiceReportAssignmentService::addManual((int) $id, (int) $this->request->input('employee_id', 0),
            (int) $this->request->input('service_room_id', 0), (string) $this->request->input('reason', ''));
        Flash::success('เพิ่มผู้รับผิดชอบรายงานแล้ว');

        return $this->redirect(self::BASE . '/periods/' . (int) $id . '#assignments');
    }

    public function assignmentChangeTeacher(string $id): Response
    {
        $a = ServiceReportAssignmentService::find((int) $id) ?? throw new HttpException(404);
        ServiceReportAssignmentService::changeTeacher((int) $id, (int) $this->request->input('employee_id', 0),
            (string) $this->request->input('reason', ''));
        Flash::success('เปลี่ยนครูผู้รับผิดชอบแล้ว');

        return $this->redirect(self::BASE . '/periods/' . (int) $a['period_id'] . '#assignments');
    }

    public function assignmentCancel(string $id): Response
    {
        $a = ServiceReportAssignmentService::find((int) $id) ?? throw new HttpException(404);
        ServiceReportAssignmentService::cancel((int) $id, (string) $this->request->input('reason', ''));
        Flash::success('ยกเลิกงานที่มอบหมายแล้ว');

        return $this->redirect(self::BASE . '/periods/' . (int) $a['period_id'] . '#assignments');
    }

    public function settings(): Response
    {
        return $this->view('budget::service_reports/settings', [
            'title' => 'ตั้งค่าข้อมูลการเข้ารับบริการ (ปว.)',
            'settings' => ServiceReportSettingsService::current(),
        ]);
    }

    public function settingsUpdate(): Response
    {
        ServiceReportSettingsService::save($this->request->all());
        Flash::success('บันทึกการตั้งค่าแล้ว');

        return $this->redirect(self::BASE . '/settings');
    }
}
