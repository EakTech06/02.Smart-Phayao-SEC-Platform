<?php

use Modules\CoreAdmin\Services\AffiliationService;

/** @var string $level main|secondary|sub */
/** @var array<string, list<array>> $affiliations */
/** @var bool $canManage */

$levelName = AffiliationService::LEVELS[$level];
$rows = $affiliations[$level];
$subCount = [];
foreach ($affiliations['sub'] as $s) {
    $subCount[(int) $s['parent_id']] = ($subCount[(int) $s['parent_id']] ?? 0) + 1;
}

// สวิตช์เปิด/ปิดการใช้งาน (departments.js ถามยืนยันก่อนปิด)
$switch = static function (array $a) use ($canManage, $levelName): string {
    $on = (int) $a['is_active'] === 1;
    if (!$canManage) {
        return $on ? '<span class="badge text-bg-success">เปิด</span>' : '<span class="badge text-bg-secondary">ปิด</span>';
    }
    $id = (int) $a['id'];

    return '<form method="post" action="' . e(url('/affiliations/' . $id . '/active')) . '" class="d-inline" data-department-toggle'
        . ' data-kind="' . e($levelName) . '" data-name="' . e($a['name_th']) . '" data-employees="' . (int) $a['employee_count'] . '">'
        . csrf_field() . '<input type="hidden" name="is_active" value="' . ($on ? '0' : '1') . '">'
        . '<div class="form-check form-switch m-0 d-inline-flex align-items-center gap-2">'
        . '<input class="form-check-input" type="checkbox" role="switch" id="aff-active-' . $id . '"' . ($on ? ' checked' : '')
        . ' aria-label="สถานะการใช้งาน ' . e($a['name_th']) . '">'
        . '<label class="form-check-label small" for="aff-active-' . $id . '">' . ($on ? 'เปิด' : 'ปิด') . '</label></div></form>';
};
// ปุ่มเลื่อนลำดับขึ้น/ลง ภายในกลุ่มเดียวกัน
$mover = static function (array $a, bool $first, bool $last): string {
    $btn = static function (string $dir, bool $disabled) use ($a): string {
        $icon = $dir === 'up' ? 'arrow-up' : 'arrow-down';
        $label = ($dir === 'up' ? 'เลื่อนขึ้น ' : 'เลื่อนลง ') . $a['name_th'];
        if ($disabled) {
            return '<button type="button" class="btn btn-sm btn-outline-secondary" disabled aria-label="' . e($label) . '"><i class="bi bi-' . $icon . '"></i></button>';
        }

        return '<form method="post" action="' . e(url('/affiliations/' . (int) $a['id'] . '/move')) . '" class="d-inline">' . csrf_field()
            . '<input type="hidden" name="direction" value="' . $dir . '">'
            . '<button type="submit" class="btn btn-sm btn-outline-secondary" title="' . e($label) . '" aria-label="' . e($label) . '"><i class="bi bi-' . $icon . '"></i></button></form>';
    };

    return '<div class="btn-group" role="group" aria-label="จัดลำดับ">' . $btn('up', $first) . $btn('down', $last) . '</div>';
};
$editBtn = static fn (array $a): string => '<a href="' . e(url('/affiliations/' . (int) $a['id'] . '/edit')) . '" class="btn btn-sm btn-outline-primary" title="แก้ไข" aria-label="แก้ไข ' . e($a['name_th']) . '"><i class="bi bi-pencil"></i></a>';

/** ตารางรายการ 1 กลุ่ม */
$table = static function (array $list) use ($level, $canManage, $switch, $mover, $editBtn, $subCount): string {
    ob_start(); ?>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead class="table-light">
        <tr>
          <th class="text-center text-nowrap" style="width: 5rem;">ลำดับที่</th>
          <th style="min-width: 14rem;">ชื่อ</th>
          <?php if ($level === 'secondary'): ?><th class="text-end text-nowrap">สังกัดย่อย</th><?php endif; ?>
          <th class="text-end">บุคลากร</th>
          <th class="text-nowrap">สถานะการใช้งาน</th>
          <?php if ($canManage): ?><th class="text-end text-nowrap" style="width: 9rem;">จัดลำดับ / แก้ไข</th><?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php $n = count($list); foreach ($list as $i => $a): ?>
          <tr id="aff-<?= (int) $a['id'] ?>" class="<?= (int) $a['is_active'] === 1 ? '' : 'text-muted' ?>">
            <td class="text-center"><?= (int) $a['sort_order'] ?></td>
            <td><?= e($a['name_th']) ?><?= (int) $a['is_active'] === 1 ? '' : ' <span class="badge text-bg-secondary">ปิดใช้งาน</span>' ?></td>
            <?php if ($level === 'secondary'): ?><td class="text-end"><?= (int) ($subCount[(int) $a['id']] ?? 0) ?></td><?php endif; ?>
            <td class="text-end"><?= (int) $a['employee_count'] ?></td>
            <td><?= $switch($a) ?></td>
            <?php if ($canManage): ?>
              <td class="text-end text-nowrap"><?= $mover($a, $i === 0, $i === $n - 1) ?> <?= $editBtn($a) ?></td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
        <?php if ($list === []): ?>
          <tr><td colspan="6" class="text-center text-muted py-3">ยังไม่มีรายการ</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
    <?php return (string) ob_get_clean();
};
$hint = [
    'main' => 'สังกัดหลักของบุคลากร (ต้องเลือก) · เป็นฝ่ายสำหรับสิทธิ์ผู้ใช้งาน: ผู้มีสิทธิ์รายฝ่ายเห็นบุคลากรที่สังกัดหลักเดียวกัน',
    'secondary' => 'สังกัดรองของบุคลากร (ต้องเลือก) · ผู้ที่สังกัดสังกัดรองนี้และมีสิทธิ์ระดับหน่วย เห็นข้อมูลของสังกัดย่อยทั้งหมดภายใต้ · ถ้ามีสังกัดย่อยที่เปิดใช้งาน บุคลากรต้องเลือกสังกัดย่อยด้วย',
    'sub' => 'สังกัดย่อยอยู่ภายใต้สังกัดรอง 1 รายการ · เป็นหน่วยสำหรับสิทธิ์ผู้ใช้งาน และหน่วยรับบริการของนักเรียน',
][$level];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="small text-muted"><?= e($hint) ?></div>
  <?php if ($canManage && $level !== 'sub'): ?>
    <a href="<?= e(url('/affiliations/create?level=' . $level)) ?>" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>เพิ่ม<?= e($levelName) ?></a>
  <?php endif; ?>
</div>

<?php if ($level !== 'sub'): ?>
  <div class="card shadow-sm">
    <?= $table($rows) ?>
    <div class="card-footer bg-white small text-muted">ทั้งหมด <?= count($rows) ?> รายการ · เปิดใช้งาน <?= count(array_filter($rows, static fn (array $a): bool => (int) $a['is_active'] === 1)) ?> รายการ</div>
  </div>
<?php else: ?>
  <?php foreach ($affiliations['secondary'] as $sec): ?>
    <?php $list = array_values(array_filter($rows, static fn (array $a): bool => (int) $a['parent_id'] === (int) $sec['id'])); ?>
    <div class="card shadow-sm mb-3">
      <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="fw-semibold">
          <i class="bi bi-diagram-3 me-1"></i><?= e($sec['name_th']) ?>
          <?= (int) $sec['is_active'] === 1 ? '' : '<span class="badge text-bg-secondary ms-1">สังกัดรองปิดใช้งาน</span>' ?>
        </div>
        <?php if ($canManage): ?>
          <a href="<?= e(url('/affiliations/create?level=sub&parent_id=' . (int) $sec['id'])) ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-plus-lg me-1"></i>เพิ่มสังกัดย่อย</a>
        <?php endif; ?>
      </div>
      <?= $table($list) ?>
    </div>
  <?php endforeach; ?>
<?php endif; ?>
