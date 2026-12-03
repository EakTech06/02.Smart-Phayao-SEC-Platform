<?php

use Core\Session;
use Modules\CoreAdmin\Services\AffiliationService;

/** @var string $level main|secondary|sub */
/** @var array|null $row */
/** @var int|null $parentId สังกัดรองที่เลือกไว้ล่วงหน้า (เพิ่มสังกัดย่อยจากหัวกลุ่ม) */
/** @var array $secondaries ตัวเลือกสังกัดรอง (สังกัดย่อย) */
/** @var int $nextSort */

$isEdit = $row !== null;
$levelName = AffiliationService::LEVELS[$level];
$oldInput = Session::getFlash('old', []);
$hasOld = is_array($oldInput) && $oldInput !== [];
$defaults = ['sort_order' => (string) $nextSort, 'is_active' => '1', 'parent_id' => $parentId !== null ? (string) $parentId : ''];
$val = static function (string $key) use ($row, $hasOld, $defaults): string {
    if ($hasOld) {
        return old($key);
    }
    $v = $row[$key] ?? ($defaults[$key] ?? '');

    return is_scalar($v) ? (string) $v : '';
};
$invalid = static fn (string $f): string => error_for($f) ? ' is-invalid' : '';
$feedback = static fn (string $f): string => error_for($f) ? '<div class="invalid-feedback">' . e(error_for($f)) . '</div>' : '';
$action = url($isEdit ? '/affiliations/' . (int) $row['id'] : '/affiliations');
$active = $hasOld ? old('is_active') === '1' : $val('is_active') === '1';
$back = url('/departments?tab=' . $level);
$placeholder = ['main' => 'เช่น ฝ่ายบริหารวิชาการ', 'secondary' => 'เช่น ที่หน่วยบริการ', 'sub' => 'เช่น หน่วยบริการแม่ใจ'][$level];
?>
<a href="<?= e($back) ?>" class="btn btn-link px-0 mb-2"><i class="bi bi-arrow-left"></i> กลับ</a>
<h1 class="h4 mb-3"><?= e(($isEdit ? 'แก้ไข' : 'เพิ่ม') . $levelName) ?></h1>

<form method="post" action="<?= e($action) ?>" novalidate>
  <?= csrf_field() ?>
  <?php if ($isEdit): ?>
    <input type="hidden" name="_method" value="PUT">
  <?php else: ?>
    <input type="hidden" name="level" value="<?= e($level) ?>">
  <?php endif; ?>

  <div class="card shadow-sm mb-3">
    <div class="card-body">
      <div class="row g-3">
        <?php if ($level === 'sub'): ?>
          <div class="col-12 col-md-6">
            <label class="form-label" for="f-parent_id">สังกัดรอง <span class="text-danger">*</span></label>
            <select id="f-parent_id" name="parent_id" class="form-select<?= $invalid('parent_id') ?>" required>
              <option value="">-- เลือก --</option>
              <?php foreach ($secondaries as $s): ?>
                <option value="<?= (int) $s['id'] ?>"<?= $val('parent_id') === (string) $s['id'] ? ' selected' : '' ?>><?= e($s['name_th']) ?><?= (int) $s['is_active'] === 1 ? '' : ' (ปิดใช้งาน)' ?></option>
              <?php endforeach; ?>
            </select>
            <?= $feedback('parent_id') ?>
            <?php if ($isEdit): ?><div class="form-text">ย้ายไปสังกัดรองอื่นแล้ว ลำดับที่จะนับต่อในกลุ่มใหม่ตามค่าที่กรอก</div><?php endif; ?>
          </div>
        <?php endif; ?>
        <div class="col-6 col-md-2">
          <label class="form-label" for="f-sort_order">ลำดับที่ <span class="text-danger">*</span></label>
          <input id="f-sort_order" name="sort_order" type="number" min="0" max="65535" step="1" inputmode="numeric" required
                 class="form-control<?= $invalid('sort_order') ?>" value="<?= e($val('sort_order')) ?>">
          <?= $feedback('sort_order') ?>
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label" for="f-name_th">ชื่อ<?= e($levelName) ?> <span class="text-danger">*</span></label>
          <input id="f-name_th" name="name_th" type="text" maxlength="191" required autocomplete="off"
                 class="form-control<?= $invalid('name_th') ?>" value="<?= e($val('name_th')) ?>" placeholder="<?= e($placeholder) ?>">
          <?= $feedback('name_th') ?>
        </div>
        <div class="col-12 col-md-4">
          <div class="form-label">สถานะการใช้งาน</div>
          <div class="form-check form-switch mt-2">
            <input class="form-check-input" type="checkbox" role="switch" name="is_active" value="1" id="f-is_active"<?= $active ? ' checked' : '' ?>>
            <label class="form-check-label" for="f-is_active">เปิดใช้งาน</label>
          </div>
          <div class="form-text">ปิดแล้วจะไม่แสดงในตัวเลือก บุคลากรที่บันทึกไว้แล้วยังคงสังกัดเดิม</div>
        </div>
      </div>
    </div>
  </div>

  <div class="d-flex gap-2 justify-content-end">
    <a href="<?= e($back) ?>" class="btn btn-outline-secondary">ยกเลิก</a>
    <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>บันทึก</button>
  </div>
</form>
