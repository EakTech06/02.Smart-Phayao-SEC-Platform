<?php

use Modules\CoreAdmin\Services\ServiceStructureService;

/**
 * แท็บข้อมูลหลัก 1 ระดับ (ประเภท / ลักษณะ / ห้องเรียน-สถานที่ให้บริการ) ในหน้าข้อมูลห้องบริการ
 * เพิ่ม/แก้ไขผ่าน Modal (service-structure-admin.js) · ปิดใช้งานแทนการลบ · จัดลำดับภายในรายการแม่เดียวกัน
 * @var string $level modes|types|locations
 * @var array{modes: list<array>, types: list<array>, locations: list<array>} $structure
 * @var list<array> $departments หน่วยสิทธิ์ที่ผูกกับสถานที่ได้
 * @var bool $canManage
 */
$levelName = ServiceStructureService::LEVELS[$level];
$parentLevel = ServiceStructureService::parentLevel($level);
$parentName = $parentLevel !== null ? ServiceStructureService::LEVELS[$parentLevel] : null;
$rows = $structure[$level];
$parents = $parentLevel !== null ? $structure[$parentLevel] : [['id' => 0, 'name_th' => '', 'is_active' => 1]];
$childName = ['modes' => 'ลักษณะ', 'types' => 'สถานที่', 'locations' => null][$level];
$base = '/service-structure/' . $level;

// ค่าที่กรอกค้างจากการบันทึกไม่ผ่าน → เปิด Modal อีกครั้งพร้อมข้อความผิดพลาด
$reopen = errors() !== [] && old('_ss_level') === $level;
$modalId = 'ss-modal-' . $level;

$switch = static function (array $a) use ($canManage, $levelName, $base): string {
    $on = (int) $a['is_active'] === 1;
    if (!$canManage) {
        return $on ? '<span class="badge text-bg-success">เปิดใช้งาน</span>' : '<span class="badge text-bg-secondary">ปิดใช้งาน</span>';
    }
    $id = (int) $a['id'];

    return '<form method="post" action="' . e(url($base . '/' . $id . '/active')) . '" class="d-inline" data-ss-toggle'
        . ' data-kind="' . e($levelName) . '" data-name="' . e($a['name_th']) . '" data-used="' . ((int) $a['rooms'] + (int) $a['students']) . '">'
        . csrf_field() . '<input type="hidden" name="is_active" value="' . ($on ? '0' : '1') . '">'
        . '<div class="form-check form-switch m-0 d-inline-flex align-items-center gap-2">'
        . '<input class="form-check-input" type="checkbox" role="switch" id="ss-active-' . e($base) . $id . '"' . ($on ? ' checked' : '')
        . ' aria-label="สถานะการใช้งาน ' . e($a['name_th']) . '">'
        . '<label class="form-check-label small" for="ss-active-' . e($base) . $id . '">'
        . ($on ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Inactive</span>') . '</label></div></form>';
};
$mover = static function (array $a, bool $first, bool $last) use ($base): string {
    $btn = static function (string $dir, bool $disabled) use ($a, $base): string {
        $icon = $dir === 'up' ? 'arrow-up' : 'arrow-down';
        $label = ($dir === 'up' ? 'เลื่อนขึ้น ' : 'เลื่อนลง ') . $a['name_th'];
        if ($disabled) {
            return '<button type="button" class="btn btn-sm btn-outline-secondary" disabled aria-label="' . e($label) . '"><i class="bi bi-' . $icon . '"></i></button>';
        }

        return '<form method="post" action="' . e(url($base . '/' . (int) $a['id'] . '/move')) . '" class="d-inline">' . csrf_field()
            . '<input type="hidden" name="direction" value="' . $dir . '">'
            . '<button type="submit" class="btn btn-sm btn-outline-secondary" title="' . e($label) . '" aria-label="' . e($label) . '"><i class="bi bi-' . $icon . '"></i></button></form>';
    };

    return '<div class="btn-group" role="group" aria-label="จัดลำดับ">' . $btn('up', $first) . $btn('down', $last) . '</div>';
};
$editBtn = static function (array $a) use ($modalId, $base): string {
    $payload = [
        'id' => (int) $a['id'], 'action' => url($base . '/' . (int) $a['id']), 'code' => $a['code'], 'name_th' => $a['name_th'],
        'parent_id' => (int) ($a['parent_id'] ?? 0), 'department_id' => (int) ($a['department_id'] ?? 0),
        'department_name' => (string) ($a['department_name'] ?? ''), 'sort_order' => (int) $a['sort_order'], 'is_active' => (int) $a['is_active'],
        'locked_parent' => ((int) $a['rooms'] + (int) $a['students']) > 0,
    ];

    return '<button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#' . e($modalId) . '"'
        . ' data-ss-edit="' . e((string) json_encode($payload, JSON_UNESCAPED_UNICODE)) . '" title="แก้ไข" aria-label="แก้ไข ' . e($a['name_th']) . '"><i class="bi bi-pencil"></i></button>';
};
$usage = static function (array $a) use ($childName): string {
    $parts = [];
    if ($childName !== null) {
        $parts[] = '<span class="badge rounded-pill text-bg-light border" title="จำนวนรายการระดับล่าง">' . e($childName) . ' ' . (int) $a['children'] . '</span>';
    }
    $parts[] = '<span class="badge rounded-pill text-bg-light border" title="ห้องบริการรายปีที่อ้างถึง (ทุกปี)">ห้อง ' . (int) $a['rooms'] . '</span>';
    $parts[] = '<span class="badge rounded-pill text-bg-light border" title="การรับบริการรายปีของนักเรียนที่อ้างถึง (ทุกปี)">นักเรียน ' . (int) $a['students'] . '</span>';

    return '<div class="d-flex flex-wrap gap-1">' . implode('', $parts) . '</div>';
};

$hint = [
    'modes' => 'ระดับ 1: ประเภทการรับบริการ เช่น รับบริการที่ศูนย์ / รับบริการนอกศูนย์',
    'types' => 'ระดับ 2: ลักษณะการรับบริการ อยู่ภายใต้ประเภท 1 รายการ · ลักษณะที่ไม่มีรายการย่อย นักเรียนไม่ต้องเลือกระดับ 3',
    'locations' => 'ระดับ 3: ห้องเรียน/หน่วยบริการ/สถานที่ให้บริการ อยู่ภายใต้ลักษณะ 1 รายการ · ผูก "หน่วยสิทธิ์" กับสังกัดย่อยของบุคลากรชุดเดียวกัน เพื่อให้ผู้มีสิทธิ์รายหน่วยเห็นนักเรียนของหน่วยตน',
][$level];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="small text-muted flex-grow-1" style="min-width: 16rem;"><?= e($hint) ?> · ปิดใช้งานแล้วจะไม่แสดงในการลงทะเบียนใหม่ (ข้อมูลเดิมยังอ้างถึงได้)</div>
  <div class="d-flex flex-wrap gap-2">
    <div class="input-group" style="max-width: 18rem;">
      <span class="input-group-text"><i class="bi bi-search"></i></span>
      <input type="search" class="form-control" placeholder="ค้นหารหัส/ชื่อ" aria-label="ค้นหา<?= e($levelName) ?>" data-ss-search>
    </div>
    <?php if ($canManage): ?>
      <button type="button" class="btn btn-primary text-nowrap" data-bs-toggle="modal" data-bs-target="#<?= e($modalId) ?>" data-ss-create><i class="bi bi-plus-lg me-1"></i>เพิ่ม<?= e($levelName) ?></button>
    <?php endif; ?>
  </div>
</div>

<?php foreach ($parents as $parent): ?>
  <?php $list = $parentLevel === null ? $rows : array_values(array_filter($rows, static fn (array $a): bool => (int) $a['parent_id'] === (int) $parent['id'])); ?>
  <div class="card shadow-sm mb-3" data-ss-group>
    <?php if ($parentLevel !== null): ?>
      <div class="card-header bg-transparent d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="fw-semibold">
          <i class="bi bi-diagram-3 me-1"></i><?= e($level === 'locations' ? ($parent['parent_name'] . ' › ' . $parent['name_th']) : $parent['name_th']) ?>
          <?= (int) $parent['is_active'] === 1 ? '' : '<span class="badge text-bg-secondary ms-1">' . e($parentName) . 'ปิดใช้งาน</span>' ?>
        </div>
        <?php if ($canManage): ?>
          <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#<?= e($modalId) ?>" data-ss-create data-parent="<?= (int) $parent['id'] ?>">
            <i class="bi bi-plus-lg me-1"></i>เพิ่มในกลุ่มนี้
          </button>
        <?php endif; ?>
      </div>
    <?php endif; ?>
    <?php if ($list === []): ?>
      <div class="card-body text-center text-muted py-3 small"><?= $level === 'locations' ? 'ยังไม่มีรายการย่อย (นักเรียนในลักษณะนี้ไม่ต้องเลือกระดับ 3 · เพิ่มภายหลังได้)' : 'ยังไม่มีรายการ' ?></div>
    <?php else: ?>
      <!-- Desktop -->
      <div class="table-responsive d-none d-md-block">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th class="text-center text-nowrap" style="width: 4.5rem;">ลำดับ</th>
              <th class="text-nowrap" style="width: 10rem;">รหัส</th>
              <th style="min-width: 14rem;">ชื่อ</th>
              <?php if ($level === 'locations'): ?><th>หน่วยสิทธิ์</th><?php endif; ?>
              <th>การนำไปใช้</th>
              <th class="text-nowrap">สถานะ</th>
              <?php if ($canManage): ?><th class="text-end text-nowrap" style="width: 9rem;">จัดลำดับ / แก้ไข</th><?php endif; ?>
            </tr>
          </thead>
          <tbody>
            <?php $n = count($list); foreach ($list as $i => $a): ?>
              <tr id="ss-<?= e($level) ?>-<?= (int) $a['id'] ?>" class="<?= (int) $a['is_active'] === 1 ? '' : 'text-muted' ?>" data-ss-row data-search="<?= e(mb_strtolower($a['code'] . ' ' . $a['name_th'])) ?>">
                <td class="text-center"><?= (int) $a['sort_order'] ?></td>
                <td class="font-monospace small"><?= e($a['code']) ?></td>
                <td><?= e($a['name_th']) ?></td>
                <?php if ($level === 'locations'): ?><td class="small"><?= $a['department_name'] !== null ? e($a['department_name']) : '<span class="text-muted">-</span>' ?></td><?php endif; ?>
                <td><?= $usage($a) ?></td>
                <td><?= $switch($a) ?></td>
                <?php if ($canManage): ?><td class="text-end text-nowrap"><?= $mover($a, $i === 0, $i === $n - 1) ?> <?= $editBtn($a) ?></td><?php endif; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <!-- Mobile -->
      <ul class="list-group list-group-flush d-md-none">
        <?php foreach ($list as $i => $a): ?>
          <li class="list-group-item bg-transparent<?= (int) $a['is_active'] === 1 ? '' : ' text-muted' ?>" data-ss-row data-search="<?= e(mb_strtolower($a['code'] . ' ' . $a['name_th'])) ?>">
            <div class="d-flex justify-content-between align-items-start gap-2">
              <div class="min-w-0">
                <div class="small text-muted"><span class="me-1">#<?= (int) $a['sort_order'] ?></span><span class="font-monospace"><?= e($a['code']) ?></span></div>
                <div class="fw-semibold text-break"><?= e($a['name_th']) ?></div>
                <?php if ($level === 'locations' && $a['department_name'] !== null): ?><div class="small text-muted">หน่วยสิทธิ์: <?= e($a['department_name']) ?></div><?php endif; ?>
                <div class="mt-1"><?= $usage($a) ?></div>
              </div>
              <div class="text-end"><?= $switch($a) ?></div>
            </div>
            <?php if ($canManage): ?><div class="d-flex justify-content-end gap-1 mt-2"><?= $mover($a, $i === 0, $i === count($list) - 1) ?> <?= $editBtn($a) ?></div><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
<?php endforeach; ?>
<div class="small text-muted" data-ss-empty hidden>ไม่พบรายการที่ค้นหา</div>

<?php if ($canManage): ?>
  <?php
    $invalid = static fn (string $f): string => $reopen && error_for($f) ? ' is-invalid' : '';
    $feedback = static fn (string $f): string => $reopen && error_for($f) ? '<div class="invalid-feedback">' . e(error_for($f)) . '</div>' : '';
    $oldId = $reopen ? (int) old('_ss_id') : 0;
  ?>
  <div class="modal fade" id="<?= e($modalId) ?>" tabindex="-1" aria-labelledby="<?= e($modalId) ?>-title" aria-hidden="true"
       data-ss-modal data-create-action="<?= e(url($base)) ?>" data-level-name="<?= e($levelName) ?>"<?= $reopen ? ' data-ss-reopen' : '' ?>>
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-fullscreen-sm-down">
      <form method="post" action="<?= e(url($oldId > 0 ? $base . '/' . $oldId : $base)) ?>" class="modal-content" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="_method" value="PUT" data-ss-method<?= $oldId > 0 ? '' : ' disabled' ?>>
        <input type="hidden" name="_ss_level" value="<?= e($level) ?>">
        <input type="hidden" name="_ss_id" value="<?= $oldId ?: '' ?>" data-ss-id>
        <div class="modal-header">
          <h2 class="modal-title h5" id="<?= e($modalId) ?>-title" data-ss-title><?= ($oldId > 0 ? 'แก้ไข' : 'เพิ่ม') . e($levelName) ?></h2>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="ปิด"></button>
        </div>
        <div class="modal-body">
          <?php if ($reopen && errors() !== []): ?>
            <?= alert_box('danger', 'บันทึกไม่สำเร็จ กรุณาตรวจสอบข้อมูล', false) ?>
          <?php endif; ?>
          <div class="row g-3">
            <?php if ($parentLevel !== null): ?>
              <div class="col-12">
                <label class="form-label" for="<?= e($modalId) ?>-parent"><?= e($parentName) ?> <span class="text-danger">*</span></label>
                <select id="<?= e($modalId) ?>-parent" name="parent_id" class="form-select<?= $invalid('parent_id') ?>" required data-ss-field="parent_id">
                  <option value="">-- เลือก<?= e($parentName) ?> --</option>
                  <?php foreach ($parents as $p): ?>
                    <option value="<?= (int) $p['id'] ?>"<?= $reopen && old('parent_id') === (string) $p['id'] ? ' selected' : '' ?>>
                      <?= e($level === 'locations' ? $p['parent_name'] . ' › ' . $p['name_th'] : $p['name_th']) ?><?= (int) $p['is_active'] === 1 ? '' : ' (ปิดใช้งาน)' ?>
                    </option>
                  <?php endforeach; ?>
                </select>
                <?= $feedback('parent_id') ?>
                <div class="form-text" data-ss-parent-help hidden>รายการนี้ถูกใช้แล้ว ย้ายไปอยู่ใต้รายการอื่นไม่ได้</div>
              </div>
            <?php endif; ?>
            <div class="col-12 col-sm-5">
              <label class="form-label" for="<?= e($modalId) ?>-code">รหัส <span class="text-danger">*</span></label>
              <input id="<?= e($modalId) ?>-code" name="code" type="text" class="form-control font-monospace text-uppercase<?= $invalid('code') ?>" maxlength="30"
                     pattern="[A-Za-z0-9_\-]{1,30}" required autocomplete="off" value="<?= $reopen ? e(old('code')) : '' ?>" data-ss-field="code">
              <?= $feedback('code') ?>
              <div class="form-text">A-Z 0-9 _ - เช่น EI_7</div>
            </div>
            <div class="col-12 col-sm-7">
              <label class="form-label" for="<?= e($modalId) ?>-name">ชื่อ <span class="text-danger">*</span></label>
              <input id="<?= e($modalId) ?>-name" name="name_th" type="text" class="form-control<?= $invalid('name_th') ?>" maxlength="191" required
                     value="<?= $reopen ? e(old('name_th')) : '' ?>" data-ss-field="name_th">
              <?= $feedback('name_th') ?>
            </div>
            <?php if ($level === 'locations'): ?>
              <div class="col-12">
                <label class="form-label" for="<?= e($modalId) ?>-dept">หน่วยสิทธิ์ (สังกัดย่อยของบุคลากร)</label>
                <select id="<?= e($modalId) ?>-dept" name="department_id" class="form-select<?= $invalid('department_id') ?>" data-ss-field="department_id">
                  <option value="">-- ไม่ผูก --</option>
                  <?php foreach ($departments as $d): ?>
                    <option value="<?= (int) $d['id'] ?>"<?= $reopen && old('department_id') === (string) $d['id'] ? ' selected' : '' ?>><?= e(($d['parent_name'] !== null ? $d['parent_name'] . ' › ' : '') . $d['name_th']) ?></option>
                  <?php endforeach; ?>
                </select>
                <?= $feedback('department_id') ?>
                <div class="form-text">ใช้หน่วยชุดเดียวกับ ข้อมูลฝ่าย › สังกัดย่อย · ผู้มีสิทธิ์รายหน่วยจะเห็นนักเรียนที่รับบริการในสถานที่นี้</div>
              </div>
            <?php endif; ?>
            <div class="col-6 col-sm-4">
              <label class="form-label" for="<?= e($modalId) ?>-sort">ลำดับที่</label>
              <input id="<?= e($modalId) ?>-sort" name="sort_order" type="number" min="0" max="65535" class="form-control<?= $invalid('sort_order') ?>"
                     value="<?= $reopen ? e(old('sort_order')) : '' ?>" placeholder="ต่อท้าย" data-ss-field="sort_order">
              <?= $feedback('sort_order') ?>
            </div>
            <div class="col-6 col-sm-8 d-flex align-items-end">
              <div class="form-check form-switch mb-2">
                <input class="form-check-input" type="checkbox" role="switch" id="<?= e($modalId) ?>-active" name="is_active" value="1"
                       <?= !$reopen || old('is_active') === '1' ? 'checked' : '' ?> data-ss-field="is_active">
                <label class="form-check-label" for="<?= e($modalId) ?>-active">เปิดใช้งาน</label>
              </div>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">ยกเลิก</button>
          <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>บันทึก</button>
        </div>
      </form>
    </div>
  </div>
<?php endif; ?>
<script src="<?= e(asset('js/service-structure-admin.js')) ?>" defer></script>
