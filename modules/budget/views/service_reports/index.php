<?php

use Modules\Budget\Services\ServiceReportLookup;

/** @var array $periods */
/** @var bool $canSeePeriods */
/** @var array $mine */
/** @var string|null $scope */
/** @var bool $canManagePeriods */
/** @var string $nextMonth */
/** @var int|null $reviewCount null = ไม่ใช่ผู้ตรวจ */
/** @var array|null $mySummary สถิติรายงานของฉัน (Dashboard ครู) */
/** @var bool $canViewStats */

$base = ServiceReportLookup::BASE_URL;
$scopeLabels = ['all' => 'ทั้งหมด', 'service_unit' => 'หน่วยบริการที่สังกัด', 'department' => 'ฝ่าย/หน่วยที่สังกัด', 'own' => 'รายงานของฉัน'];
$errs = errors();
$firstError = $errs !== [] ? (string) (array_values($errs)[0][0] ?? '') : '';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div>
    <h1 class="h4 mb-0">ข้อมูลการเข้ารับบริการ (ปว.)</h1>
    <span class="small text-muted">ฝ่ายบริหารงบประมาณ · ส่งรายงานรายเดือน ภายในวันที่ <?= (int) ServiceReportLookup::dueDay() ?> ของเดือนถัดไป</span>
    <?php if ($scope !== null): ?><span class="badge text-bg-secondary ms-1">ขอบเขตข้อมูล: <?= e($scopeLabels[$scope] ?? '-') ?></span><?php endif; ?>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <?php if ($canViewStats): ?>
      <a href="<?= e(url($base . '/dashboard')) ?>" class="btn btn-outline-primary"><i class="bi bi-speedometer2 me-1"></i>Dashboard / รายงานสถิติ</a>
    <?php endif; ?>
    <?php if ($reviewCount !== null): ?>
      <a href="<?= e(url($base . '/reviews')) ?>" class="btn btn-outline-primary"><i class="bi bi-clipboard-check me-1"></i>ตรวจสอบ/อนุมัติรายงาน<?php if ($reviewCount > 0): ?> <span class="badge text-bg-danger"><?= (int) $reviewCount ?></span><?php endif; ?></a>
    <?php endif; ?>
    <?php if (ServiceReportLookup::canManageReports()): ?>
      <a href="<?= e(url($base . '/reports/deleted')) ?>" class="btn btn-outline-secondary"><i class="bi bi-trash me-1"></i>รายงานที่ลบ</a>
    <?php endif; ?>
    <?php if ($canManagePeriods): ?>
      <button type="button" class="btn btn-primary" data-bs-toggle="collapse" data-bs-target="#period-create" aria-expanded="<?= $firstError !== '' ? 'true' : 'false' ?>" aria-controls="period-create">
        <i class="bi bi-calendar-plus me-1"></i>สร้างรอบรายงาน
      </button>
      <a href="<?= e(url($base . '/settings')) ?>" class="btn btn-outline-secondary"><i class="bi bi-gear me-1"></i>ตั้งค่า</a>
    <?php endif; ?>
  </div>
</div>

<?php if ($firstError !== ''): ?><div class="alert alert-danger"><?= e($firstError) ?></div><?php endif; ?>

<?php if ($canManagePeriods): ?>
  <form method="post" action="<?= e(url($base . '/periods')) ?>" class="collapse card card-body shadow-sm mb-3<?= $firstError !== '' ? ' show' : '' ?>" id="period-create">
    <?= csrf_field() ?>
    <div class="row g-2 align-items-end">
      <div class="col-12 col-sm-6 col-lg-3">
        <label class="form-label small fw-semibold" for="p-month">เดือนที่รายงาน <span class="text-danger">*</span></label>
        <input type="month" id="p-month" name="report_month" required class="form-control" value="<?= e(old('report_month', $nextMonth)) ?>">
        <div class="form-text">ตั้งรอบย้อนหลังได้ (1 เดือน = 1 รอบ)</div>
      </div>
      <div class="col-6 col-lg-2">
        <label class="form-label small fw-semibold" for="p-opens">เปิดรับตั้งแต่</label>
        <input type="date" id="p-opens" name="opens_on" class="form-control" value="<?= e(old('opens_on')) ?>">
      </div>
      <div class="col-6 col-lg-2">
        <label class="form-label small fw-semibold" for="p-due">กำหนดส่ง</label>
        <input type="date" id="p-due" name="due_date" class="form-control" value="<?= e(old('due_date')) ?>">
      </div>
      <div class="col-12 col-lg">
        <label class="form-label small fw-semibold" for="p-note">หมายเหตุ</label>
        <input type="text" id="p-note" name="note" maxlength="255" class="form-control" value="<?= e(old('note')) ?>">
      </div>
      <div class="col-12 col-lg-auto"><button type="submit" class="btn btn-primary w-100"><i class="bi bi-check2 me-1"></i>สร้างรอบ</button></div>
    </div>
    <div class="form-text">เว้นว่าง = เปิดรับวันที่ 1 ของเดือนนั้น และกำหนดส่งวันที่ <?= (int) ServiceReportLookup::dueDay() ?> ของเดือนถัดไป · ระบบสร้างรายชื่อผู้รับผิดชอบจากครูประจำตัวนักเรียนให้ทันที</div>
  </form>
<?php endif; ?>

<?php if ($mySummary !== null): ?>
  <div class="row g-2 mb-3" aria-label="สรุปรายงานของฉัน">
    <?php foreach ([['required', 'ต้องส่ง', 'secondary'], ['submitted', 'ส่งแล้ว', 'primary'], ['not_submitted', 'ยังไม่ส่ง', 'secondary'], ['overdue', 'เลยกำหนด', 'danger'],
        ['pending', 'รอตรวจสอบ', 'info'], ['revision', 'ส่งกลับแก้ไข', 'warning'], ['approved', 'อนุมัติแล้ว', 'success']] as [$k, $label, $color]): ?>
      <div class="col-6 col-md-3 col-xl"><div class="card shadow-sm h-100 border-start border-4 border-<?= e($color) ?>"><div class="card-body py-2">
        <div class="small text-muted"><?= e($label) ?></div><div class="fs-5 fw-semibold"><?= (int) $mySummary[$k] ?></div>
      </div></div></div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php if ($mine !== []): ?>
  <div class="card shadow-sm mb-3">
    <div class="card-header fw-semibold"><i class="bi bi-person-check me-1"></i>รายงานที่ฉันต้องส่ง</div>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light"><tr><th>เดือนที่รายงาน</th><th>ห้องบริการ</th><th class="text-end">นักเรียน</th><th>กำหนดส่ง</th><th>สถานะ</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($mine as $m): ?>
            <tr>
              <td class="fw-semibold"><?= e(ServiceReportLookup::monthLabel((string) $m['report_month'])) ?></td>
              <td><?= e($m['room_name']) ?></td>
              <td class="text-end"><?= (int) $m['student_count'] ?></td>
              <td><?= e(thai_date((string) $m['due_date'], false)) ?></td>
              <td><?= ServiceReportLookup::statusBadge((string) $m['display_status']) ?>
                <?php if ((int) ($m['is_late'] ?? 0) === 1): ?><span class="badge text-bg-danger-subtle text-danger-emphasis">ส่งล่าช้า</span><?php endif; ?>
              </td>
              <td class="text-end text-nowrap">
                <?php $action = in_array($m['display_status'], ['not_submitted', 'draft', 'overdue', 'revision_required'], true) && $m['period_status'] === 'open'; ?>
                <a href="<?= e(url($base . '/assignments/' . (int) $m['id'])) ?>" class="btn btn-sm <?= $action ? 'btn-primary' : 'btn-outline-secondary' ?>">
                  <?= $action ? ($m['display_status'] === 'revision_required' ? 'ส่งฉบับแก้ไข' : 'ส่งรายงาน') : 'ดูรายงาน' ?>
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="card-footer small text-muted">ส่งรายงาน PDF ที่ลงลายมือชื่อแล้ว 1 ฉบับต่อห้องบริการต่อเดือน · ส่งหลังกำหนดได้ แต่ระบบบันทึกว่าส่งล่าช้า</div>
  </div>
<?php endif; ?>

<?php if ($canSeePeriods): ?>
  <div class="card shadow-sm">
    <div class="card-header fw-semibold"><i class="bi bi-calendar3 me-1"></i>รอบรายงาน</div>
    <?php if ($periods === []): ?>
      <div class="card-body text-muted">ยังไม่มีรอบรายงาน</div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light"><tr>
            <th>เดือนที่รายงาน</th><th>ปีการศึกษา / ปีงบประมาณ</th><th>กำหนดส่ง</th><th>สถานะรอบ</th>
            <th class="text-end">ครู</th><th class="text-end">งาน</th><th class="text-end">ส่งแล้ว</th><th class="text-end">อนุมัติ</th><th></th>
          </tr></thead>
          <tbody>
            <?php foreach ($periods as $p): ?>
              <?php
              [$stLabel, $stColor] = ServiceReportLookup::PERIOD_STATUSES[$p['status']] ?? [$p['status'], 'secondary'];
              $deleted = $p['deleted_at'] !== null;
              $total = (int) $p['assignment_count'];
              $pct = $total > 0 ? round((int) $p['sent_count'] * 100 / $total) : 0;
              ?>
              <tr class="<?= $deleted ? 'table-secondary text-muted' : '' ?>">
                <td class="fw-semibold"><?= e(ServiceReportLookup::monthLabel((string) $p['report_month'])) ?></td>
                <td class="small"><?= e($p['academic_year_name'] ?? '-') ?><br><span class="text-muted"><?= e($p['fiscal_year_name'] ?? '-') ?></span></td>
                <td><?= e(thai_date((string) $p['due_date'], false)) ?>
                  <?php if (!$deleted && ServiceReportLookup::isPastDue((string) $p['due_date'])): ?><br><span class="small text-danger">เลยกำหนดแล้ว</span><?php endif; ?>
                </td>
                <td><?= $deleted ? '<span class="badge text-bg-dark">ถูกลบ</span>' : '<span class="badge text-bg-' . e($stColor) . '">' . e($stLabel) . '</span>' ?></td>
                <td class="text-end"><?= (int) $p['teacher_count'] ?></td>
                <td class="text-end"><?= $total ?></td>
                <td class="text-end"><?= (int) $p['sent_count'] ?> <span class="small text-muted">(<?= e((string) $pct) ?>%)</span></td>
                <td class="text-end"><?= (int) $p['approved_count'] ?></td>
                <td class="text-end text-nowrap">
                  <?php if ($deleted): ?>
                    <form method="post" action="<?= e(url($base . '/periods/' . (int) $p['id'] . '/restore')) ?>" class="d-inline" data-confirm="กู้คืนรอบรายงานนี้?">
                      <?= csrf_field() ?><button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-counterclockwise me-1"></i>กู้คืน</button>
                    </form>
                  <?php else: ?>
                    <a href="<?= e(url($base . '/periods/' . (int) $p['id'])) ?>" class="btn btn-sm btn-outline-primary">รายละเอียด</a>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
<?php elseif ($mine === []): ?>
  <div class="alert alert-info">ยังไม่มีรายงานที่คุณได้รับมอบหมาย ระบบมอบหมายตามครูประจำตัวนักเรียนในงานทะเบียนนักเรียน</div>
<?php endif; ?>
