<?php

declare(strict_types=1);

namespace Modules\Budget\Controllers;

use Core\Controller;
use Core\Database;
use Core\Exceptions\HttpException;
use Core\Flash;
use Core\Response;
use Modules\Budget\Services\ServiceReportLookup;
use Modules\Budget\Services\ServiceReportManageService;

/** ผู้ดูแลระบบ: แก้ไข ดึงกลับ/แทนไฟล์ ลบ และกู้คืนรายงาน ปว. ที่ครูส่ง (manage_reports_all) */
final class ServiceReportManageController extends Controller
{
    public function deleted(): Response
    {
        return $this->view('budget::service_reports/deleted', [
            'title' => 'รายงาน ปว. ที่ลบ',
            'rows' => ServiceReportManageService::deleted(),
        ]);
    }

    public function update(string $id): Response
    {
        $back = $this->page((int) $id);
        ServiceReportManageService::updatePreparedOn((int) $id, $this->fields());
        Flash::success('แก้ไขวันที่จัดทำรายงานแล้ว');

        return $this->redirect($back);
    }

    public function returnForRevision(string $id): Response
    {
        $back = $this->page((int) $id);
        set_time_limit(300); // อัปโหลดไฟล์แทนผ่าน Google Drive
        $file = $_FILES['file'] ?? null;
        ServiceReportManageService::returnForRevision((int) $id, $this->fields(), is_array($file) && !is_array($file['name'] ?? null) ? $file : null);
        Flash::success('บันทึกแล้ว ระบบแจ้งครูให้ตรวจสอบ ลงนาม และส่งรายงานอีกครั้ง');

        return $this->redirect($back);
    }

    public function destroy(string $id): Response
    {
        $back = $this->page((int) $id);
        ServiceReportManageService::delete((int) $id, $this->fields());
        Flash::success('ลบรายงานแล้ว กู้คืนได้ที่หน้า "รายงานที่ลบ"');

        return $this->redirect($back);
    }

    public function restore(string $id): Response
    {
        $assignmentId = ServiceReportManageService::restore((int) $id);
        Flash::success('กู้คืนรายงานแล้ว');

        return $this->redirect(ServiceReportLookup::BASE_URL . '/assignments/' . $assignmentId);
    }

    /** @return array<string, mixed> */
    private function fields(): array
    {
        return array_filter($this->request->all(), 'is_scalar');
    }

    private function page(int $reportId): string
    {
        $assignmentId = Database::instance()->fetchColumn('SELECT assignment_id FROM budget_service_reports WHERE id = ? AND deleted_at IS NULL', [$reportId])
            ?? throw new HttpException(404, 'ไม่พบรายงาน');

        return ServiceReportLookup::BASE_URL . '/assignments/' . (int) $assignmentId;
    }
}
