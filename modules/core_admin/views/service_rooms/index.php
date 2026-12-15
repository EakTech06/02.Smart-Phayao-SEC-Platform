<?php

use Modules\CoreAdmin\Services\ServiceRoomService;
use Modules\CoreAdmin\Services\ServiceStructureService;

/** @var array $rooms */
/** @var array $years */
/** @var array{year: int, q: string, type: int} $filters */
/** @var bool $canManage */
/** @var string $tab rooms|modes|types|locations */
/** @var array{modes: list<array>, types: list<array>, locations: list<array>} $structure */
/** @var list<array> $departments */

$tabs = ['rooms' => 'ห้องบริการรายปี'] + ServiceStructureService::LEVELS;
$tabIcons = ['rooms' => 'door-open', 'modes' => 'diagram-2', 'types' => 'list-nested', 'locations' => 'geo-alt'];
$tabCounts = ['rooms' => null, 'modes' => count($structure['modes']), 'types' => count($structure['types']), 'locations' => count($structure['locations'])];
// ระดับ 1 › 2 › 3 ของห้อง (ห้องเดิมที่ยังไม่ได้จับคู่ แสดงคำเตือน)
$structureCell = static function (array $room): string {
    if ($room['service_type_id'] === null) {
        return '<span class="badge text-bg-warning" title="แก้ไขห้องเพื่อเลือกลักษณะการรับบริการ">ยังไม่ระบุลักษณะการรับบริการ</span>';
    }

    return '<div class="small text-muted">' . e((string) $room['service_mode_name']) . ' › ' . e((string) $room['service_type_name']) . '</div>'
        . ($room['service_location_name'] !== null ? '<div>' . e((string) $room['service_location_name']) . '</div>' : '<div class="small text-muted">- ไม่มีรายการย่อย -</div>');
};

$teacherCell = static function (array $room): string {
    if ($room['teachers'] === []) {
        return '<span class="text-muted">- ยังไม่กำหนด -</span>';
    }
    $parts = [];
    foreach ($room['teachers'] as $t) {
        $html = e(ServiceRoomService::teacherName($t));
        if (ServiceRoomService::teacherInactive($t)) {
            $html .= ' <span class="badge text-bg-warning" title="ควรเปลี่ยนครูประจำชั้น">พ้นสภาพ/ไม่ปฏิบัติงาน</span>';
        }
        $parts[] = '<div>' . $html . '</div>';
    }

    return implode('', $parts);
};
$gradeCell = static fn (array $room): string => $room['grade_level'] !== null && $room['grade_level'] !== ''
    ? e($room['grade_level']) : '<span class="text-muted">-</span>';
$deleteForm = static function (array $room): string {
    if ((int) $room['students'] > 0) {
        // มีประวัติการรับบริการของนักเรียนอ้างถึง: ลบไม่ได้
        return '<button type="button" class="btn btn-sm btn-outline-secondary" disabled title="มีนักเรียนรับบริการในห้องนี้ ลบไม่ได้"'
            . ' aria-label="ลบไม่ได้: มีนักเรียนรับบริการ"><i class="bi bi-trash"></i></button>';
    }

    return '<form method="post" action="' . e(url('/service-rooms/' . (int) $room['id'])) . '" class="d-inline"'
        . ' data-confirm-variant="delete" data-confirm="ลบห้องบริการ ' . e($room['room_code'] . ' ' . $room['name_th']) . ' (ปีการศึกษา ' . (int) $room['year_be'] . ')?">'
        . csrf_field() . '<input type="hidden" name="_method" value="DELETE">'
        . '<button type="submit" class="btn btn-sm btn-outline-danger" title="ลบ"><i class="bi bi-trash"></i></button></form>';
};
?>
<div class="mb-3">
  <h1 class="h4 mb-0">ข้อมูลห้องบริการ</h1>
  <div class="small text-muted">มาตรฐานกลาง 3 ระดับ: ประเภทการรับบริการ → ลักษณะการรับบริการ → ห้องเรียน/หน่วยบริการ/สถานที่ให้บริการ · ห้องบริการรายปีและทะเบียนนักเรียนอ้างถึงข้อมูลนี้</div>
</div>

<ul class="nav nav-tabs mb-3 flex-nowrap overflow-x-auto overflow-y-hidden text-nowrap">
  <?php foreach ($tabs as $key => $label): ?>
    <li class="nav-item">
      <a class="nav-link<?= $tab === $key ? ' active' : '' ?>" href="<?= e(url('/service-rooms' . ($key === 'rooms' ? '' : '?tab=' . $key))) ?>"<?= $tab === $key ? ' aria-current="page"' : '' ?>>
        <i class="bi bi-<?= e($tabIcons[$key]) ?> me-1"></i><?= e($label) ?>
        <?php if ($tabCounts[$key] !== null): ?><span class="badge rounded-pill text-bg-light border"><?= (int) $tabCounts[$key] ?></span><?php endif; ?>
      </a>
    </li>
  <?php endforeach; ?>
</ul>

<?php if ($tab !== 'rooms'): ?>
  <?= \Core\View::render('core_admin::service_rooms/_structure_tab', ['level' => $tab, 'structure' => $structure, 'departments' => $departments, 'canManage' => $canManage], null) ?>
<?php return; endif; ?>

<?php if ($canManage): ?>
  <div class="d-flex justify-content-end mb-3">
    <a href="<?= e(url('/service-rooms/create')) ?>" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>เพิ่มห้องบริการ</a>
  </div>
<?php endif; ?>

<div class="card shadow-sm mb-3">
  <div class="card-body">
    <form method="get" action="<?= e(url('/service-rooms')) ?>" class="row g-2 align-items-end">
      <div class="col-6 col-md-3 col-xl-2">
        <label class="form-label small mb-1" for="year">ปีการศึกษา</label>
        <select id="year" name="year" class="form-select">
          <option value="all" <?= $filters['year'] === 0 ? 'selected' : '' ?>>ทุกปี</option>
          <?php foreach ($years as $y): ?>
            <option value="<?= (int) $y['id'] ?>" <?= $filters['year'] === (int) $y['id'] ? 'selected' : '' ?>>
              <?= (int) $y['year_be'] ?><?= (int) $y['is_current'] === 1 ? ' (ปัจจุบัน)' : '' ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-4 col-xl-3">
        <label class="form-label small mb-1" for="type">ลักษณะการรับบริการ</label>
        <select id="type" name="type" class="form-select">
          <option value="">ทั้งหมด</option>
          <?php foreach ($structure['types'] as $t): ?>
            <option value="<?= (int) $t['id'] ?>" <?= $filters['type'] === (int) $t['id'] ? 'selected' : '' ?>><?= e($t['parent_name'] . ' › ' . $t['name_th']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-12 col-md-5 col-xl-4">
        <label class="form-label small mb-1" for="q">ค้นหา</label>
        <input type="search" id="q" name="q" class="form-control" value="<?= e($filters['q']) ?>" placeholder="รหัส, ชื่อห้อง, สถานที่, ระดับชั้น, ชื่อครู">
      </div>
      <div class="col-12 col-md-3 col-xl-2">
        <button type="submit" class="btn btn-outline-primary w-100"><i class="bi bi-funnel me-1"></i>กรอง</button>
      </div>
    </form>
  </div>
</div>

<?php if ($rooms === []): ?>
  <div class="card shadow-sm"><div class="card-body text-center text-muted py-5">
    <i class="bi bi-door-closed fs-1 d-block mb-2"></i>ไม่พบข้อมูลห้องบริการ
  </div></div>
<?php else: ?>
  <!-- Desktop: ตาราง -->
  <div class="card shadow-sm d-none d-md-block">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th style="width: 8rem;">รหัสห้องบริการ</th>
            <th style="width: 7rem;">ปีการศึกษา</th>
            <th style="min-width: 12rem;">ชื่อห้องบริการ</th>
            <th style="min-width: 12rem;">ประเภท › ลักษณะ › สถานที่</th>
            <th style="width: 9rem;">ระดับชั้น</th>
            <th class="text-end" style="width: 6rem;">นักเรียน</th>
            <th style="min-width: 13rem;">ครูประจำชั้น</th>
            <?php if ($canManage): ?><th class="text-end" style="width: 7rem;">จัดการ</th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rooms as $room): ?>
            <tr>
              <td class="font-monospace fw-semibold"><?= e($room['room_code']) ?></td>
              <td><?= (int) $room['year_be'] ?></td>
              <td><?= e($room['name_th']) ?></td>
              <td><?= $structureCell($room) ?></td>
              <td><?= $gradeCell($room) ?></td>
              <td class="text-end"><?= (int) $room['students'] ?></td>
              <td><?= $teacherCell($room) ?></td>
              <?php if ($canManage): ?>
                <td class="text-end text-nowrap">
                  <a href="<?= e(url('/service-rooms/' . (int) $room['id'] . '/edit')) ?>" class="btn btn-sm btn-outline-primary" title="แก้ไข"><i class="bi bi-pencil"></i></a>
                  <?= $deleteForm($room) ?>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="card-footer bg-white small text-muted">ทั้งหมด <?= count($rooms) ?> ห้อง</div>
  </div>

  <!-- Mobile: Card List -->
  <div class="d-md-none d-grid gap-2">
    <?php foreach ($rooms as $room): ?>
      <div class="card shadow-sm">
        <div class="card-body py-2">
          <div class="d-flex justify-content-between align-items-start gap-2">
            <div class="min-w-0">
              <div><span class="badge text-bg-primary font-monospace"><?= e($room['room_code']) ?></span>
                <span class="small text-muted ms-1">ปีการศึกษา <?= (int) $room['year_be'] ?></span></div>
              <div class="fw-semibold mt-1"><?= e($room['name_th']) ?></div>
              <div class="mt-1"><?= $structureCell($room) ?></div>
              <div class="small text-muted"><i class="bi bi-people me-1"></i>นักเรียน <?= (int) $room['students'] ?> คน</div>
              <div class="small text-muted"><i class="bi bi-mortarboard me-1"></i>ระดับชั้น <?= $gradeCell($room) ?></div>
              <div class="small mt-1 d-flex"><i class="bi bi-person-badge me-1 text-muted"></i><div><?= $teacherCell($room) ?></div></div>
            </div>
            <?php if ($canManage): ?>
              <div class="d-flex flex-column gap-1">
                <a href="<?= e(url('/service-rooms/' . (int) $room['id'] . '/edit')) ?>" class="btn btn-sm btn-outline-primary" title="แก้ไข"><i class="bi bi-pencil"></i></a>
                <?= $deleteForm($room) ?>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
    <div class="small text-muted text-center">ทั้งหมด <?= count($rooms) ?> ห้อง</div>
  </div>
<?php endif; ?>
