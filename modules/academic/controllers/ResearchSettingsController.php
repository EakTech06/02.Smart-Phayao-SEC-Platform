<?php

declare(strict_types=1);

namespace Modules\Academic\Controllers;

use Core\Audit;
use Core\Auth;
use Core\Controller;
use Core\Database;
use Core\Exceptions\ValidationException;
use Core\Flash;
use Core\Response;
use Modules\Academic\Services\InnovationLookup;
use Modules\Academic\Services\ResearchLookup;
use Modules\Academic\Services\ResearchService;
use Modules\Academic\Services\ResearchSettingsService;

/** ผู้ดูแล: ประเภทงานวิจัย ประเภทสื่อนวัตกรรม รอบและกำหนดการส่ง */
final class ResearchSettingsController extends Controller
{
    private const BACK = '/academic/research/settings';

    public function index(): Response
    {
        return $this->view('academic::research/settings', [
            'title' => 'ตั้งค่างานวิจัยและนวัตกรรม',
            'types' => [
                'research' => ResearchService::types('research', false),
                'innovation' => ResearchService::types('innovation', false),
            ],
            'rounds' => ResearchSettingsService::rounds(),
            'years' => ResearchService::years(),
            'currentYearId' => ResearchService::currentYearId(),
            'reportDueDays' => InnovationLookup::reportDueDays(),
        ]);
    }

    public function typeStore(string $kind): Response
    {
        ResearchSettingsService::saveType($kind, $this->typeData(), null);
        Flash::success('เพิ่ม' . (ResearchLookup::KINDS[$kind] ?? 'ประเภท') . 'แล้ว');

        return $this->redirect(self::BACK . '#types-' . $kind);
    }

    public function typeUpdate(string $kind, string $id): Response
    {
        ResearchSettingsService::saveType($kind, $this->typeData(), (int) $id);
        Flash::success('บันทึก' . (ResearchLookup::KINDS[$kind] ?? 'ประเภท') . 'แล้ว');

        return $this->redirect(self::BACK . '#types-' . $kind);
    }

    public function roundStore(): Response
    {
        ResearchSettingsService::saveRound($this->roundData(), null);
        Flash::success('เพิ่มรอบการส่งแล้ว');

        return $this->redirect(self::BACK . '#rounds');
    }

    public function roundUpdate(string $id): Response
    {
        ResearchSettingsService::saveRound($this->roundData(), (int) $id);
        Flash::success('บันทึกรอบการส่งแล้ว');

        return $this->redirect(self::BACK . '#rounds');
    }

    public function roundDestroy(string $id): Response
    {
        ResearchSettingsService::deleteRound((int) $id);
        Flash::success('ลบรอบการส่งแล้ว');

        return $this->redirect(self::BACK . '#rounds');
    }

    /** กำหนดส่งรายงานการใช้สื่อ: ภายในกี่วันหลังวันสิ้นสุดการใช้สื่อตามแผน (มีผลกับสื่อที่คู่มืออนุมัติหลังจากนี้) */
    public function innovationUpdate(): Response
    {
        $raw = trim((string) $this->request->input('report_due_days', ''));
        if (preg_match('/^\d{1,3}$/', $raw) !== 1 || (int) $raw < 1 || (int) $raw > 365) {
            throw new ValidationException(['report_due_days' => ['จำนวนวันต้องเป็นจำนวนเต็ม 1 - 365']]);
        }
        $old = InnovationLookup::reportDueDays();
        Database::instance()->query(
            "INSERT INTO settings (setting_group, setting_key, setting_value, value_type, description, updated_by)
             VALUES ('research', ?, ?, 'integer', 'ส่งรายงานการใช้สื่อนวัตกรรมภายใน (วัน) หลังวันสิ้นสุดการใช้สื่อตามแผน', ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by), updated_at = NOW()",
            [InnovationLookup::REPORT_DUE_SETTING, (string) (int) $raw, Auth::id()]
        );
        Audit::log('settings.updated', 'academic', 'settings', InnovationLookup::REPORT_DUE_SETTING, ['value' => $old], ['value' => (int) $raw]);
        Flash::success('บันทึกกำหนดส่งรายงานการใช้สื่อแล้ว');

        return $this->redirect(self::BACK . '#innovation-settings');
    }

    /** วันที่แจ้งเตือนล่วงหน้าก่อนครบกำหนดส่ง (งานวิจัย คู่มือสื่อ และรายงานการใช้สื่อ) */
    public function remindersUpdate(): Response
    {
        $days = ResearchLookup::parseRemindDays((string) $this->request->input('remind_days', ''));
        if ($days === null) {
            throw new ValidationException(['remind_days' => [sprintf('ใส่จำนวนวันเป็นตัวเลข 1 - %d คั่นด้วยจุลภาค ไม่เกิน %d ค่า เช่น 7, 3, 1',
                ResearchLookup::REMIND_MAX_DAY, ResearchLookup::REMIND_MAX_COUNT)]]);
        }
        $old = ResearchLookup::remindDays();
        Database::instance()->query(
            "INSERT INTO settings (setting_group, setting_key, setting_value, value_type, description, updated_by)
             VALUES ('research', ?, ?, 'string', 'แจ้งเตือนล่วงหน้ากี่วันก่อนครบกำหนดส่ง (คั่นด้วยจุลภาค)', ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by), updated_at = NOW()",
            [ResearchLookup::REMIND_SETTING, implode(',', $days), Auth::id()]
        );
        Audit::log('settings.updated', 'academic', 'settings', ResearchLookup::REMIND_SETTING, ['value' => $old], ['value' => $days]);
        Flash::success('บันทึกการแจ้งเตือนล่วงหน้า ' . implode(' / ', $days) . ' วันก่อนครบกำหนดแล้ว');

        return $this->redirect(self::BACK . '#reminder-settings');
    }

    private function typeData(): array
    {
        $v = $this->validate(['name' => 'required|max:150', 'sort_order' => 'nullable|integer'], ['name' => 'ชื่อประเภท', 'sort_order' => 'ลำดับ']);
        $v['is_active'] = $this->request->input('is_active') === '1';
        $v['public_category'] = (string) $this->request->input('public_category', '');

        return $v;
    }

    private function roundData(): array
    {
        $v = $this->validate([
            'kind' => 'required|in:' . implode(',', array_keys(ResearchLookup::KINDS)),
            'academic_year_id' => 'required|integer',
            'semester' => 'required|in:1,2',
            'title' => 'required|max:200',
            'opens_on' => 'nullable|date',
            'outline_due_on' => 'nullable|date',
            'due_on' => 'required|date',
        ], [
            'kind' => 'ประเภทงาน', 'academic_year_id' => 'ปีการศึกษา', 'semester' => 'ภาคเรียน',
            'title' => 'ชื่อรอบ', 'opens_on' => 'วันเปิดรับ', 'outline_due_on' => 'กำหนดส่งโครงร่าง', 'due_on' => 'วันครบกำหนดส่ง',
        ]);
        foreach (['opens_on', 'outline_due_on'] as $k) {
            $v[$k] = ($v[$k] ?? '') !== '' ? $v[$k] : null;
        }
        $v['is_active'] = $this->request->input('is_active') === '1';
        if (!in_array((int) $v['academic_year_id'], array_map('intval', array_column(ResearchService::years(), 'id')), true)) {
            throw new ValidationException(['academic_year_id' => ['ปีการศึกษาไม่ถูกต้อง']]);
        }

        return $v;
    }
}
