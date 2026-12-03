<?php

declare(strict_types=1);

namespace Modules\CoreAdmin\Controllers;

use Core\Controller;
use Core\Exceptions\HttpException;
use Core\Response;
use Core\Session;
use Modules\CoreAdmin\Services\AffiliationService;

/** ข้อมูลพื้นฐาน > ข้อมูลฝ่าย: สังกัดหลัก / สังกัดรอง / สังกัดย่อย ของบุคลากร (หน้ารายการอยู่ที่ DepartmentController::index) */
final class AffiliationController extends Controller
{
    public function create(): Response
    {
        $level = (string) $this->request->query('level', 'main');
        if (!isset(AffiliationService::LEVELS[$level])) {
            throw new HttpException(404);
        }
        $parentId = $level === 'sub' && ctype_digit((string) $this->request->query('parent_id', '')) ? (int) $this->request->query('parent_id') : null;

        return $this->renderForm($level, null, $parentId);
    }

    public function store(): Response
    {
        $level = (string) $this->request->input('level', '');
        if (!isset(AffiliationService::LEVELS[$level])) {
            throw new HttpException(400);
        }
        $data = $this->validate(AffiliationService::rules(), AffiliationService::LABELS);
        AffiliationService::create($level, $data);
        Session::flash('success', 'เพิ่ม' . AffiliationService::LEVELS[$level] . ' ' . trim((string) $data['name_th']) . ' เรียบร้อยแล้ว');

        return $this->redirect('/departments?tab=' . $level);
    }

    public function edit(string $id): Response
    {
        $row = $this->find($id);

        return $this->renderForm((string) $row['level'], $row, null);
    }

    public function update(string $id): Response
    {
        $row = $this->find($id);
        $data = $this->validate(AffiliationService::rules(), AffiliationService::LABELS);
        AffiliationService::update($row, $data);
        Session::flash('success', 'บันทึก' . AffiliationService::LEVELS[$row['level']] . ' ' . trim((string) $data['name_th']) . ' เรียบร้อยแล้ว');

        return $this->redirect('/departments?tab=' . $row['level']);
    }

    public function toggle(string $id): Response
    {
        $row = $this->find($id);
        $active = $this->request->input('is_active') === '1';
        AffiliationService::setActive($row, $active);
        Session::flash('success', ($active ? 'เปิด' : 'ปิด') . 'การใช้งาน ' . $row['name_th'] . ' แล้ว');

        return $this->redirect('/departments?tab=' . $row['level']);
    }

    public function move(string $id): Response
    {
        $row = $this->find($id);
        $direction = $this->request->input('direction') === 'up' ? 'up' : 'down';
        AffiliationService::move($row, $direction);

        return $this->redirect('/departments?tab=' . $row['level'] . '#aff-' . (int) $row['id']);
    }

    private function find(string $id): array
    {
        return AffiliationService::find((int) $id) ?? throw new HttpException(404);
    }

    private function renderForm(string $level, ?array $row, ?int $parentId): Response
    {
        $title = ($row === null ? 'เพิ่ม' : 'แก้ไข') . AffiliationService::LEVELS[$level];
        $grouped = $level === 'sub' ? AffiliationService::grouped() : [];

        return $this->view('core_admin::departments/affiliation_form', [
            'title' => $title,
            'level' => $level,
            'row' => $row,
            'parentId' => $parentId,
            'secondaries' => $grouped['secondary'] ?? [],
            'nextSort' => AffiliationService::nextSortOrder($level, $parentId),
        ]);
    }
}
