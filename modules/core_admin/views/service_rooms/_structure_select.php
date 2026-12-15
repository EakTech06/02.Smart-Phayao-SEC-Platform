<?php

/**
 * ช่องเลือกข้อมูลห้องบริการ 3 ระดับแบบต่อเนื่อง: ประเภทการรับบริการ → ลักษณะการรับบริการ → ห้องเรียน/สถานที่ให้บริการ
 * ใช้ร่วมกันทั้งฟอร์มห้องบริการรายปี และฟอร์มการรับบริการรายปีของนักเรียน (JS: service-structure-select.js)
 * - เปลี่ยนระดับบน = ล้างค่าระดับล่าง · ลักษณะที่ไม่มีรายการย่อยจะซ่อน/ไม่บังคับระดับ 3
 * - บันทึกเฉพาะ id (service_type_id, service_location_id) ประเภทใช้กรองตัวเลือกเท่านั้น
 * @var array{modes: list<array>, types: list<array>, locations: list<array>} $tree
 * @var string $prefix คำนำหน้าชื่อฟิลด์ เช่น 'enroll_'
 * @var string $typeValue
 * @var string $locationValue
 * @var bool $required
 * @var string $col class ของแต่ละช่อง
 */
$prefix ??= '';
$required ??= false;
$col ??= 'col-12 col-md-4';
$modeField = $prefix . 'service_mode_id';
$typeField = $prefix . 'service_type_id';
$locationField = $prefix . 'service_location_id';

$typeById = [];
foreach ($tree['types'] as $t) {
    $typeById[(int) $t['id']] = $t;
}
$modeValue = isset($typeById[(int) $typeValue]) ? (string) $typeById[(int) $typeValue]['service_mode_id'] : old($modeField);
$data = [
    'modes' => array_map(static fn (array $m): array => ['id' => (int) $m['id'], 'name' => $m['name_th'], 'active' => (int) $m['is_active'] === 1], $tree['modes']),
    'types' => array_map(static fn (array $t): array => ['id' => (int) $t['id'], 'parent' => (int) $t['service_mode_id'], 'name' => $t['name_th'], 'active' => (int) $t['is_active'] === 1], $tree['types']),
    'locations' => array_map(static fn (array $l): array => ['id' => (int) $l['id'], 'parent' => (int) $l['service_type_id'], 'name' => $l['name_th'], 'active' => (int) $l['is_active'] === 1], $tree['locations']),
];
$req = $required ? ' <span class="text-danger">*</span>' : '';
$invalid = static fn (string $f): string => error_for($f) ? ' is-invalid' : '';
$feedback = static fn (string $f): string => error_for($f) ? '<div class="invalid-feedback">' . e(error_for($f)) . '</div>' : '';
$option = static fn (array $row, string $selected): string => '<option value="' . (int) $row['id'] . '"' . ((string) $row['id'] === $selected ? ' selected' : '') . '>'
    . e($row['name_th']) . ((int) $row['is_active'] === 1 ? '' : ' (ปิดใช้งาน)') . '</option>';
?>
<div class="row g-3" data-structure-select>
  <div class="<?= e($col) ?>">
    <label class="form-label" for="f-<?= e($modeField) ?>">ประเภทการรับบริการ<?= $req ?></label>
    <select id="f-<?= e($modeField) ?>" name="<?= e($modeField) ?>" class="form-select<?= $invalid($typeField) ?>" data-ss-mode>
      <option value="">-- เลือกประเภท --</option>
      <?php foreach ($tree['modes'] as $m): ?><?= $option($m, $modeValue) ?><?php endforeach; ?>
    </select>
  </div>
  <div class="<?= e($col) ?>">
    <label class="form-label" for="f-<?= e($typeField) ?>">ลักษณะการรับบริการ<?= $req ?></label>
    <select id="f-<?= e($typeField) ?>" name="<?= e($typeField) ?>" class="form-select<?= $invalid($typeField) ?>" data-ss-type>
      <option value="">-- เลือกประเภทก่อน --</option>
      <?php foreach ($tree['types'] as $t): ?><?php if ((string) $t['service_mode_id'] === $modeValue): ?><?= $option($t, $typeValue) ?><?php endif; ?><?php endforeach; ?>
    </select>
    <?= $feedback($typeField) ?>
  </div>
  <div class="<?= e($col) ?>" data-ss-location-col>
    <label class="form-label" for="f-<?= e($locationField) ?>">ห้องเรียน/หน่วยบริการ/สถานที่<span data-ss-location-req><?= $req ?></span></label>
    <select id="f-<?= e($locationField) ?>" name="<?= e($locationField) ?>" class="form-select<?= $invalid($locationField) ?>" data-ss-location>
      <option value="">-- เลือกลักษณะก่อน --</option>
      <?php foreach ($tree['locations'] as $l): ?><?php if ((string) $l['service_type_id'] === $typeValue): ?><?= $option($l, $locationValue) ?><?php endif; ?><?php endforeach; ?>
    </select>
    <?= $feedback($locationField) ?>
    <div class="form-text" data-ss-location-help></div>
  </div>
  <script type="application/json" data-ss-data><?= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
</div>
