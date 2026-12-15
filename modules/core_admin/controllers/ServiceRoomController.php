<?php

declare(strict_types=1);

namespace Modules\CoreAdmin\Controllers;

use Core\Controller;
use Core\Exceptions\HttpException;
use Core\Exceptions\ValidationException;
use Core\Flash;
use Core\Response;
use Modules\CoreAdmin\Models\ServiceRoomModel;
use Modules\CoreAdmin\Services\ServiceRoomService;
use Modules\CoreAdmin\Services\ServiceStructureService;

/** ข้อมูลห้องบริการ: แท็บห้องบริการรายปี + ข้อมูลหลัก 3 ระดับ (ServiceStructureController) */
final class ServiceRoomController extends Controller
{
    public function index(): Response
    {
        $yearParam = $this->request->query('year', '');
        $years = ServiceRoomModel::academicYears();
        // ค่าเริ่มต้น = ปีการศึกษาปัจจุบัน, year=all = ทุกปี
        $yearId = $yearParam === 'all' ? 0 : (is_string($yearParam) && ctype_digit($yearParam)
            ? (int) $yearParam : (int) ServiceRoomModel::currentAcademicYearId());
        $q = $this->request->query('q', '');
        $q = is_string($q) ? mb_substr(trim($q), 0, 100) : '';
        $tab = (string) $this->request->query('tab', 'rooms');
        $tab = isset(ServiceStructureService::LEVELS[$tab]) ? $tab : 'rooms';
        $typeId = (int) $this->request->query('type', 0);
        $canManage = can('core.service_rooms.manage_all');

        return $this->view('core_admin::service_rooms/index', [
            'title' => 'ข้อมูลห้องบริการ',
            'tab' => $tab,
            'rooms' => $tab === 'rooms' ? ServiceRoomModel::list(['academic_year_id' => $yearId, 'q' => $q, 'service_type_id' => $typeId]) : [],
            'years' => $years,
            'filters' => ['year' => $yearId, 'q' => $q, 'type' => $typeId],
            'structure' => ServiceStructureService::all(),
            'departments' => $canManage ? ServiceStructureService::departmentOptions() : [],
            'canManage' => $canManage,
        ]);
    }

    public function create(): Response
    {
        $this->authorize('core.service_rooms.manage_all');

        return $this->renderForm(null);
    }

    public function store(): Response
    {
        $this->authorize('core.service_rooms.manage_all');
        $data = $this->validate(ServiceRoomService::rules(), ServiceRoomService::LABELS);
        ServiceRoomService::create($data, ServiceRoomService::teacherIdsInput($this->request->input('teacher_ids', [])));
        Flash::success('เพิ่มห้องบริการเรียบร้อยแล้ว');

        return $this->redirect('/service-rooms?year=' . (int) $data['academic_year_id']);
    }

    public function edit(string $id): Response
    {
        $this->authorize('core.service_rooms.manage_all');

        return $this->renderForm($this->find($id));
    }

    public function update(string $id): Response
    {
        $this->authorize('core.service_rooms.manage_all');
        $room = $this->find($id);
        $data = $this->validate(ServiceRoomService::rules(), ServiceRoomService::LABELS);
        ServiceRoomService::update($room, $data, ServiceRoomService::teacherIdsInput($this->request->input('teacher_ids', [])));
        Flash::success('บันทึกข้อมูลห้องบริการเรียบร้อยแล้ว');

        return $this->redirect('/service-rooms?year=' . (int) $data['academic_year_id']);
    }

    public function destroy(string $id): Response
    {
        $this->authorize('core.service_rooms.manage_all');
        $room = $this->find($id);
        try {
            ServiceRoomService::delete($room);
        } catch (ValidationException $e) {
            Flash::error((string) ($e->errors()['room'][0] ?? 'ลบห้องบริการไม่ได้'));

            return $this->redirect('/service-rooms?year=' . (int) $room['academic_year_id']);
        }
        Flash::success('ลบห้องบริการ ' . $room['room_code'] . ' เรียบร้อยแล้ว');

        return $this->redirect('/service-rooms?year=' . (int) $room['academic_year_id']);
    }

    private function find(string $id): array
    {
        return ServiceRoomModel::findDetail((int) $id) ?? throw new HttpException(404);
    }

    private function renderForm(?array $room): Response
    {
        return $this->view('core_admin::service_rooms/form', [
            'title' => $room === null ? 'เพิ่มห้องบริการ' : 'แก้ไขห้องบริการ',
            'room' => $room,
            'years' => ServiceRoomModel::academicYears(),
            'currentYearId' => ServiceRoomModel::currentAcademicYearId(),
            'nextCodes' => ServiceRoomService::nextCodes(),
            'teachers' => ServiceRoomModel::teacherOptions(array_map(static fn (array $t): int => (int) $t['id'], $room['teachers'] ?? [])),
            'gradeLevels' => ServiceRoomService::GRADE_LEVELS,
            'assignments' => ServiceRoomModel::roomAssignments($room !== null ? (int) $room['id'] : null),
            // ค่าที่บันทึกไว้แล้วยังเลือกได้แม้ปิดใช้งาน
            'tree' => ServiceStructureService::tree([
                'modes' => [(int) ($room['service_mode_id'] ?? 0)],
                'types' => [(int) ($room['service_type_id'] ?? 0)],
                'locations' => [(int) ($room['service_location_id'] ?? 0)],
            ]),
        ]);
    }
}
