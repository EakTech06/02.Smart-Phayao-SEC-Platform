<?php

declare(strict_types=1);

namespace Modules\CoreAdmin\Controllers;

use Core\Controller;
use Core\Exceptions\HttpException;
use Core\Flash;
use Core\Response;
use Modules\CoreAdmin\Services\ServiceStructureService;

/**
 * ข้อมูลห้องบริการ > ข้อมูลหลัก 3 ระดับ (ประเภท / ลักษณะ / ห้องเรียน-สถานที่ให้บริการ)
 * หน้ารายการอยู่ที่ ServiceRoomController::index (แท็บ modes|types|locations) เพิ่ม/แก้ไขผ่าน Modal
 */
final class ServiceStructureController extends Controller
{
    public function store(string $level): Response
    {
        $level = ServiceStructureService::level($level);
        $data = $this->validate(ServiceStructureService::rules(), ServiceStructureService::LABELS);
        ServiceStructureService::create($level, $data);
        Flash::success('เพิ่ม' . ServiceStructureService::LEVELS[$level] . ' ' . trim((string) $data['name_th']) . ' เรียบร้อยแล้ว');

        return $this->redirect('/service-rooms?tab=' . $level);
    }

    public function update(string $level, string $id): Response
    {
        $level = ServiceStructureService::level($level);
        $row = $this->find($level, $id);
        $data = $this->validate(ServiceStructureService::rules(), ServiceStructureService::LABELS);
        ServiceStructureService::update($level, $row, $data);
        Flash::success('บันทึก' . ServiceStructureService::LEVELS[$level] . ' ' . trim((string) $data['name_th']) . ' เรียบร้อยแล้ว');

        return $this->redirect('/service-rooms?tab=' . $level . '#ss-' . $level . '-' . (int) $row['id']);
    }

    public function toggle(string $level, string $id): Response
    {
        $level = ServiceStructureService::level($level);
        $row = $this->find($level, $id);
        $active = $this->request->input('is_active') === '1';
        ServiceStructureService::setActive($level, $row, $active);
        Flash::success(($active ? 'เปิด' : 'ปิด') . 'การใช้งาน ' . $row['name_th'] . ' แล้ว');

        return $this->redirect('/service-rooms?tab=' . $level . '#ss-' . $level . '-' . (int) $row['id']);
    }

    public function move(string $level, string $id): Response
    {
        $level = ServiceStructureService::level($level);
        $row = $this->find($level, $id);
        ServiceStructureService::move($level, $row, $this->request->input('direction') === 'up' ? 'up' : 'down');

        return $this->redirect('/service-rooms?tab=' . $level . '#ss-' . $level . '-' . (int) $row['id']);
    }

    private function find(string $level, string $id): array
    {
        return ServiceStructureService::find($level, (int) $id) ?? throw new HttpException(404);
    }
}
