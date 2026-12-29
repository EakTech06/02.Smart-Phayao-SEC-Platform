<?php

use Modules\Budget\Services\ServiceReportLookup;

/** @var array $period */
/** @var array $assignments */
/** @var bool $showCancelled */
/** @var array $incomplete */
/** @var string|null $asOf */
/** @var bool $canManageAssignments */
/** @var bool $canManagePeriods */
/** @var array $employees */
/** @var array $rooms */

$base = ServiceReportLookup::BASE_URL;
$pid = (int) $period['id'];
$monthLabel = ServiceReportLookup::monthLabel((string) $period['report_month']);
$errs = errors();
$firstError = $errs !== [] ? (string) (array_values($errs)[0][0] ?? '') : '';
[$stLabel, $stColor] = ServiceReportLookup::PERIOD_STATUSES[$period['status']] ?? [$period['status'], 'secondary'];

$active = array_values(array_filter($assignments, static fn (array $a): bool => $a['deleted_at'] === null));
$teachers = count(array_unique(array_map(static fn (array $a): int => (int) $a['employee_id'], $active)));
$students = array_sum(array_map(static fn (array $a): int => (int) $a['student_count'], $active));
$sent = count(array_filter($active, static fn (array $a): bool => in_array($a['report_status'], ServiceReportLookup::SENT_STATUSES, true)));
$noUser = count(array_filter($active, static fn (array $a): bool => $a['user_id'] === null || $a['user_status'] !== 'active'));
$hasReports = count(array_filter($assignments, static fn (array $a): bool => $a['report_id'] !== null)) > 0;
$employeeSelect = static function (string $id, string $name = 'employee_id') use ($employees): string {
    $html = '<select id="' . e($id) . '" name="' . e($name) . '" required class="form-select form-select-sm"><option value="">— เลือกครู —</option>';
    foreach ($employees as $e) {
        $html .= '<option value="' . (int) $e['id'] . '">' . e($e['name']) . ($e['position'] ? ' (' . e($e['position']) . ')' : '')
            . ((int) $e['has_user'] === 0 ? ' · ยังไม่มีบัญชีผู้ใช้' : '') . '</option>';
    }

    return $html . '</select>';
};
?>
<nav aria-label="breadcrumb"><ol class="breadcrumb small mb-2">
  <li class="breadcrumb-item"><a href="<?= e(url($base)) ?>">รายงานผลการเข้ารับบริการ (ปว.)</a></li>
  <li class="breadcrumb-item active" aria-current="page"><?= e($monthLabel) ?></li>
</ol></nav>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div>
    <h1 class="h4 mb-0">รอบรายงานเดือน<?= e($monthLabel) ?></h1>
    <span class="badge text-bg-<?= e($stColor) ?>"><?= e($stLabel) ?></span>
    <span class="small text-muted ms-1">กำหนดส่ง <?= e(thai_date((string) $period['due_date'], false, true)) ?>
      · <?= e($period['academic_year_name'] ?? 'ไม่อยู่ในปีการศึกษาใด') ?> · <?= e($period['fiscal_year_name'] ?? '-') ?></span>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <?php if ($canManageAssignments): ?>
      <form method="post" action="<?= e(url($base . '/periods/' . $pid . '/generate')) ?>" data-confirm="ปรับปรุงรายชื่อผู้รับผิดชอบจากทะเบียนนักเรียน? งานที่มีรายงานแล้วและงานที่ผู้ดูแลกำหนดจะคงไว้ตามเดิม">
        <?= csrf_field() ?><button type="submit" class="btn btn-outline-primary"><i class="bi bi-arrow-repeat me-1"></i>ปรับปรุงรายชื่อ</button>
      </form>
    <?php endif; ?>
    <?php if ($canManagePeriods): ?>
      <button type="button" class="btn btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#period-edit" aria-expanded="false" aria-controls="period-edit"><i class="bi bi-pencil me-1"></i>แก้ไขรอบ</button>
    <?php endif; ?>
  </div>
</div>

<?php if ($firstError !== ''): ?><div class="alert alert-danger"><?= e($firstError) ?></div><?php endif; ?>
<?php if ($period['academic_year_id'] === null): ?>
  <div class="alert alert-warning">เดือนนี้ไม่อยู่ในช่วงปีการศึกษาใด จึงสร้างรายชื่อผู้รับผิดชอบจากทะเบียนนักเรียนไม่ได้ ตรวจวันที่เริ่มต้น/สิ้นสุดปีการศึกษาที่ตั้งค่าระบบ</div>
<?php endif; ?>

<?php if ($canManagePeriods): ?>
  <div class="collapse<?= isset($errs['due_date']) || isset($errs['opens_on']) || isset($errs['status']) ? ' show' : '' ?>" id="period-edit">
    <form method="post" action="<?= e(url($base . '/periods/' . $pid)) ?>" class="card card-body shadow-sm mb-3">
      <?= csrf_field() ?><input type="hidden" name="_method" value="PUT">
      <div class="row g-2 align-items-end">
        <div class="col-6 col-lg-2">
          <label class="form-label small fw-semibold" for="e-opens">เปิดรับตั้งแต่</label>
          <input type="date" id="e-opens" name="opens_on" required class="form-control" value="<?= e(old('opens_on', (string) $period['opens_on'])) ?>">
        </div>
        <div class="col-6 col-lg-2">
          <label class="form-label small fw-semibold" for="e-due">กำหนดส่ง</label>
          <input type="date" id="e-due" name="due_date" required class="form-control" value="<?= e(old('due_date', (string) $period['due_date'])) ?>">
        </div>
        <div class="col-12 col-sm-6 col-lg-2">
          <label class="form-label small fw-semibold" for="e-status">สถานะรอบ</label>
          <select id="e-status" name="status" class="form-select">
            <?php foreach (ServiceReportLookup::PERIOD_STATUSES as $k => [$l]): ?>
              <option value="<?= e($k) ?>"<?= $period['status'] === $k ? ' selected' : '' ?>><?= e($l) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-12 col-lg">
          <label class="form-label small fw-semibold" for="e-note">หมายเหตุ</label>
          <input type="text" id="e-note" name="note" maxlength="255" class="form-control" value="<?= e(old('note', (string) ($period['note'] ?? ''))) ?>">
        </div>
        <div class="col-12 col-lg-auto"><button type="submit" class="btn btn-primary w-100">บันทึก</button></div>
      </div>
      <div class="form-text">การแก้กำหนดส่งบันทึกในประวัติการใช้งาน · รายงานที่ส่งหลังกำหนดส่งยังส่งได้ แต่ระบบบันทึกว่าส่งล่าช้า</div>
    </form>
    <?php if (!$hasReports): ?>
      <form method="post" action="<?= e(url($base . '/periods/' . $pid)) ?>" class="mb-3 text-end" data-confirm-variant="delete" data-confirm="ลบรอบรายงาน<?= e($monthLabel) ?>? (กู้คืนได้ภายหลัง)">
        <?= csrf_field() ?><input type="hidden" name="_method" value="DELETE">
        <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash me-1"></i>ลบรอบนี้</button>
      </form>
    <?php endif; ?>
  </div>
<?php endif; ?>

<div class="row g-2 mb-3">
  <?php foreach ([
      ['ครูผู้รับผิดชอบ', $teachers, 'people', 'primary'],
      ['งานที่ต้องส่ง', count($active), 'file-earmark-text', 'secondary'],
      ['นักเรียน', $students, 'person', 'info'],
      ['ส่งแล้ว', $sent, 'send-check', 'success'],
  ] as [$label, $value, $icon, $color]): ?>
    <div class="col-6 col-lg-3">
      <div class="card shadow-sm h-100"><div class="card-body py-2">
        <div class="small text-muted"><i class="bi bi-<?= e($icon) ?> text-<?= e($color) ?> me-1"></i><?= e($label) ?></div>
        <div class="fs-4 fw-semibold"><?= (int) $value ?></div>
      </div></div>
    </div>
  <?php endforeach; ?>
</div>
<?php if ($noUser > 0): ?>
  <div class="alert alert-warning py-2">มีครู <?= (int) $noUser ?> งานที่ยังไม่มีบัญชีผู้ใช้ที่ใช้งานได้ ครูจะส่งรายงานไม่ได้จนกว่าจะมีบัญชี (สร้างบัญชีแล้วกด "ปรับปรุงรายชื่อ")</div>
<?php endif; ?>

<div class="card shadow-sm mb-3" id="assignments">
  <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span class="fw-semibold"><i class="bi bi-person-lines-fill me-1"></i>ผู้รับผิดชอบรายงาน (ครู × ห้องบริการ)</span>
    <?php if ($canManageAssignments): ?>
      <a class="small" href="<?= e(url($base . '/periods/' . $pid . ($showCancelled ? '' : '?cancelled=1') . '#assignments')) ?>"><?= $showCancelled ? 'ซ่อนงานที่ยกเลิก' : 'แสดงงานที่ยกเลิกด้วย' ?></a>
    <?php endif; ?>
  </div>
  <?php if ($assignments === []): ?>
    <div class="card-body text-muted">ยังไม่มีผู้รับผิดชอบรายงานในรอบนี้<?= $canManageAssignments ? ' · กด "ปรับปรุงรายชื่อ" หรือเพิ่มผู้รับผิดชอบด้านล่าง' : '' ?></div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0 js-datatable">
        <thead class="table-light"><tr>
          <th>ห้องบริการ</th><th>ครูผู้รับผิดชอบ</th><th>ลักษณะ / สถานที่</th><th class="text-end">นักเรียน</th><th>ที่มา</th><th>สถานะรายงาน</th>
          <?php if ($canManageAssignments): ?><th class="text-end">จัดการ</th><?php endif; ?>
        </tr></thead>
        <tbody>
          <?php foreach ($assignments as $a): ?>
            <?php $aid = (int) $a['id']; $cancelled = $a['deleted_at'] !== null; $locked = $a['report_id'] !== null; ?>
            <tr class="<?= $cancelled ? 'table-secondary text-muted' : '' ?>">
              <td><a href="<?= e(url($base . '/assignments/' . $aid)) ?>" class="fw-semibold"><?= e($a['room_code']) ?></a> <?= e($a['room_name']) ?></td>
              <td><?= e($a['teacher_name']) ?><?php if ($a['teacher_position']): ?><br><span class="small text-muted"><?= e($a['teacher_position']) ?></span><?php endif; ?>
                <?php if (!$cancelled && ($a['user_id'] === null || $a['user_status'] !== 'active')): ?><br><span class="badge text-bg-warning text-dark">ไม่มีบัญชีผู้ใช้</span><?php endif; ?>
              </td>
              <td class="small"><?= e($a['type_name'] ?? '-') ?><?php if ($a['location_name']): ?><br><span class="text-muted"><?= e($a['location_name']) ?></span><?php endif; ?></td>
              <td class="text-end"><?= (int) $a['student_count'] ?></td>
              <td class="small"><?= e(ServiceReportLookup::ASSIGNMENT_SOURCES[$a['source']] ?? $a['source']) ?>
                <?php if ($a['reason']): ?><br><span class="text-muted" title="<?= e($a['reason']) ?>"><?= e(mb_strimwidth((string) $a['reason'], 0, 60, '…')) ?></span><?php endif; ?>
              </td>
              <td><?= $cancelled ? '<span class="badge text-bg-dark">ยกเลิกแล้ว</span>' : ServiceReportLookup::statusBadge((string) $a['display_status']) ?></td>
              <?php if ($canManageAssignments): ?>
                <td class="text-end text-nowrap">
                  <?php if (!$cancelled && !$locked): ?>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#manage-<?= $aid ?>" aria-expanded="false" aria-controls="manage-<?= $aid ?>">เปลี่ยน/ยกเลิก</button>
                  <?php elseif ($locked): ?>
                    <span class="small text-muted" title="มีรายงานแล้ว ประวัติรายงานต้องไม่เปลี่ยน"><i class="bi bi-lock"></i></span>
                  <?php endif; ?>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php if ($canManageAssignments): ?>
  <?php foreach ($assignments as $a): ?>
    <?php if ($a['deleted_at'] !== null || $a['report_id'] !== null) { continue; } $aid = (int) $a['id']; ?>
    <div class="collapse mb-3" id="manage-<?= $aid ?>">
      <div class="card card-body shadow-sm border-secondary">
        <div class="fw-semibold mb-2"><?= e($a['room_code'] . ' ' . $a['room_name']) ?> · <?= e($a['teacher_name']) ?></div>
        <div class="row g-3">
          <form method="post" action="<?= e(url($base . '/assignments/' . $aid . '/teacher')) ?>" class="col-12 col-lg-7" data-confirm="เปลี่ยนครูผู้รับผิดชอบงานนี้? นักเรียนทั้งหมดของงานนี้จะย้ายไปยังครูคนใหม่">
            <?= csrf_field() ?><input type="hidden" name="_method" value="PUT">
            <label class="form-label small fw-semibold" for="chg-<?= $aid ?>">เปลี่ยนเป็นครู</label>
            <?= $employeeSelect('chg-' . $aid) ?>
            <input type="text" name="reason" required maxlength="200" class="form-control form-control-sm mt-2" placeholder="เหตุผล (บังคับ)" aria-label="เหตุผลการเปลี่ยนผู้รับผิดชอบ">
            <button type="submit" class="btn btn-sm btn-primary mt-2">เปลี่ยนผู้รับผิดชอบ</button>
          </form>
          <form method="post" action="<?= e(url($base . '/assignments/' . $aid)) ?>" class="col-12 col-lg-5" data-confirm-variant="warning" data-confirm="ยกเลิกงานนี้? ครูจะไม่ต้องส่งรายงานของห้องนี้ในรอบนี้ และการปรับปรุงรายชื่อจะไม่สร้างกลับ">
            <?= csrf_field() ?><input type="hidden" name="_method" value="DELETE">
            <label class="form-label small fw-semibold" for="cxl-<?= $aid ?>">ยกเลิกงานที่มอบหมาย</label>
            <input type="text" id="cxl-<?= $aid ?>" name="reason" required maxlength="200" class="form-control form-control-sm" placeholder="เหตุผล (บังคับ)">
            <button type="submit" class="btn btn-sm btn-outline-danger mt-2">ยกเลิกงานนี้</button>
          </form>
        </div>
      </div>
    </div>
  <?php endforeach; ?>

  <form method="post" action="<?= e(url($base . '/periods/' . $pid . '/assignments')) ?>" class="card shadow-sm mb-3">
    <?= csrf_field() ?>
    <div class="card-header fw-semibold"><i class="bi bi-person-plus me-1"></i>เพิ่มผู้รับผิดชอบเอง</div>
    <div class="card-body row g-2 align-items-end">
      <div class="col-12 col-lg-4"><label class="form-label small fw-semibold" for="add-emp">ครู</label><?= $employeeSelect('add-emp') ?></div>
      <div class="col-12 col-lg-3">
        <label class="form-label small fw-semibold" for="add-room">ห้องบริการ</label>
        <select id="add-room" name="service_room_id" required class="form-select form-select-sm">
          <option value="">— เลือกห้อง —</option>
          <?php foreach ($rooms as $r): ?><option value="<?= (int) $r['id'] ?>"><?= e($r['room_code'] . ' ' . $r['name_th']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="col-12 col-lg"><label class="form-label small fw-semibold" for="add-reason">เหตุผล</label>
        <input type="text" id="add-reason" name="reason" required maxlength="200" class="form-control form-control-sm"></div>
      <div class="col-12 col-lg-auto"><button type="submit" class="btn btn-sm btn-primary w-100"><i class="bi bi-plus-lg me-1"></i>เพิ่ม</button></div>
    </div>
    <div class="card-footer small text-muted">ใช้เมื่อทะเบียนนักเรียนยังไม่ครบ · งานที่เพิ่มเองไม่ผูกรายชื่อนักเรียน และการปรับปรุงรายชื่อจะไม่แก้ไขงานนี้</div>
  </form>

  <div class="card shadow-sm mb-3">
    <div class="card-header fw-semibold"><i class="bi bi-exclamation-triangle text-warning me-1"></i>ข้อมูลทะเบียนไม่ครบ (<?= count($incomplete) ?> คน)</div>
    <?php if ($incomplete === []): ?>
      <div class="card-body text-muted small">นักเรียนที่รับบริการในเดือนนี้มีครูประจำตัวและห้องบริการครบทุกคน<?= $asOf ? ' (ข้อมูล ณ ' . e(thai_date($asOf, false)) . ')' : '' ?></div>
    <?php else: ?>
      <div class="card-body small text-muted pb-0">นักเรียนเหล่านี้ไม่ถูกนับในรายงานรอบนี้ จนกว่างานทะเบียนจะระบุข้อมูลให้ครบแล้วกด "ปรับปรุงรายชื่อ" (ข้อมูล ณ <?= e(thai_date((string) $asOf, false)) ?>)</div>
      <div class="table-responsive">
        <table class="table table-sm align-middle mb-0 js-datatable">
          <thead class="table-light"><tr><th>เลขประจำตัว</th><th>ชื่อ-สกุล</th><th>ยังไม่ระบุ</th></tr></thead>
          <tbody>
            <?php foreach ($incomplete as $s): ?>
              <tr>
                <td><a href="<?= e(url('/academic/students/' . (int) $s['student_id'])) ?>"><?= e($s['student_code']) ?></a></td>
                <td><?= e($s['student_name']) ?></td>
                <td><?= e(implode(', ', $s['missing'])) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>
