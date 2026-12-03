<?php

declare(strict_types=1);

namespace Modules\CoreAdmin\Controllers;

use Core\Controller;
use Core\Response;
use Modules\CoreAdmin\Services\AffiliationService;

/**
 * ข้อมูลพื้นฐาน > ข้อมูลฝ่าย: แท็บ สังกัดหลัก / สังกัดรอง / สังกัดย่อย (เพิ่ม/แก้ไข/เปิด-ปิด/จัดลำดับ ที่ AffiliationController)
 * ฝ่าย/งานสำหรับสิทธิ์ผู้ใช้งาน (ตาราง departments) ไม่มีหน้าจัดการแยกแล้ว: ระบบสร้าง/ปรับตามรายการสังกัดอัตโนมัติ
 */
final class DepartmentController extends Controller
{
    public function index(): Response
    {
        $tab = (string) $this->request->query('tab', 'main');
        if (!isset(AffiliationService::LEVELS[$tab])) {
            $tab = 'main';
        }

        return $this->view('core_admin::departments/index', [
            'title' => 'ข้อมูลฝ่าย',
            'tab' => $tab,
            'affiliations' => AffiliationService::grouped(),
            'canManage' => can('core.departments.update_all'),
        ]);
    }
}
