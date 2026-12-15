<?php

use Modules\Academic\Services\StudentLookup;
use Modules\Academic\Services\StudentService;

/**
 * ช่องกรอกการรับบริการรายปี (ใช้ทั้งฟอร์มเพิ่มนักเรียนและฟอร์มการรับบริการ)
 * - ข้อมูลห้องบริการ 3 ระดับแบบต่อเนื่อง: ประเภท → ลักษณะ → ห้องเรียน/หน่วยบริการ/สถานที่ (บันทึกเป็น id)
 * - ห้องบริการรายปีกรองตามปีการศึกษา + ลักษณะ + สถานที่ที่เลือก
 * - เลือกห้องบริการ → ครูผู้รับผิดชอบเหลือเฉพาะครูประจำชั้นของห้อง (ห้องที่ไม่มีครู = ว่าง) และดึงระดับชั้นของห้อง
 * @var callable $field
 * @var callable $val
 * @var array $options years/tree/rooms/teachers
 * @var bool $enrollRequired
 */
$enrollRequired ??= false;
$years = [];
foreach ($options['years'] as $y) {
    $years[(string) $y['id']] = $y['name'] . ((int) $y['is_current'] === 1 ? ' (ปัจจุบัน)' : '');
}
$teachers = [];
foreach ($options['teachers'] as $t) {
    $teachers[(string) $t['id']] = trim(($t['title_name'] ?? '') . $t['first_name'] . ' ' . $t['last_name']) . ($t['status'] !== 'active' ? ' (ไม่ได้ปฏิบัติงาน)' : '');
}
$selectedRoom = $val('enroll_service_room_id');
$roomError = error_for('enroll_service_room_id');
$req = $enrollRequired ? ' <span class="text-danger">*</span>' : '';
?>
<div class="row g-3" data-enrollment>
  <?= $field('enroll_academic_year_id', ['type' => 'select', 'options' => $years, 'required' => $enrollRequired, 'placeholder_option' => '-- เลือกปีการศึกษา --', 'attrs' => ' data-enroll-year']) ?>

  <div class="col-12">
    <?= \Core\View::render('core_admin::service_rooms/_structure_select', [
        'tree' => $options['tree'], 'prefix' => 'enroll_', 'required' => $enrollRequired, 'col' => 'col-12 col-md-6 col-lg-4',
        'typeValue' => $val('enroll_service_type_id'), 'locationValue' => $val('enroll_service_location_id'),
    ], null) ?>
  </div>

  <div class="col-12 col-md-6 col-lg-4">
    <label class="form-label" for="f-enroll_service_room_id"><?= e(StudentService::LABELS['service_room_id']) ?></label>
    <select id="f-enroll_service_room_id" name="enroll_service_room_id" class="form-select<?= $roomError ? ' is-invalid' : '' ?>" data-room-select>
      <option value="">-- ไม่ระบุ --</option>
      <?php foreach ($options['rooms'] as $r): ?>
        <option value="<?= (int) $r['id'] ?>" data-year="<?= (int) $r['academic_year_id'] ?>" data-grade="<?= e((string) ($r['grade_level'] ?? '')) ?>"
                data-type="<?= (int) ($r['service_type_id'] ?? 0) ?>" data-location="<?= (int) ($r['service_location_id'] ?? 0) ?>"
                data-teachers="<?= e((string) ($r['teacher_ids'] ?? '')) ?>"<?= (string) $r['id'] === $selectedRoom ? ' selected' : '' ?>><?= e($r['room_code'] . ' ' . $r['name_th']) ?></option>
      <?php endforeach; ?>
    </select>
    <?php if ($roomError): ?><div class="invalid-feedback"><?= e($roomError) ?></div><?php endif; ?>
    <div class="form-text">แสดงเฉพาะห้องของปีการศึกษา ลักษณะ และสถานที่ที่เลือก · เลือกแล้วดึงครูและระดับชั้นของห้องให้</div>
  </div>
  <?= $field('enroll_responsible_employee_id', ['type' => 'select', 'options' => $teachers, 'attrs' => ' data-room-teacher',
      'help' => 'เมื่อเลือกห้องบริการ แสดงเฉพาะครูประจำชั้นของห้องนั้น (ห้องที่ยังไม่มีครูประจำชั้น เว้นว่าง)']) ?>
  <?= $field('enroll_grade_level', ['max' => 50, 'list' => 'grade-options', 'attrs' => ' data-room-grade', 'help' => 'ดึงจากระดับชั้นของห้องบริการ (แก้ไขได้)']) ?>
  <?= $field('enroll_note', ['label' => 'หมายเหตุ', 'max' => 255, 'col' => 'col-12']) ?>
</div>
<datalist id="grade-options"><?php foreach (StudentLookup::GRADE_LEVELS as $g): ?><option value="<?= e($g) ?>"><?php endforeach; ?></datalist>
