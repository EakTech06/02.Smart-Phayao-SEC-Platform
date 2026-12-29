<?php

use Modules\Budget\Services\ServiceReportLookup;
use Modules\Budget\Services\ServiceReportReviewService as Review;

/** @var list<int> $steps */
/** @var array $queue */
/** @var array $recent */
/** @var array $holders */

$base = ServiceReportLookup::BASE_URL;
$stale = ServiceReportLookup::staleDays();
$errs = errors();
$firstError = $errs !== [] ? (string) (array_values($errs)[0][0] ?? '') : '';
$byStep = [];
foreach ($queue as $q) {
    $byStep[(int) $q['current_step']][] = $q;
}
?>
<nav aria-label="breadcrumb"><ol class="breadcrumb small mb-2">
  <li class="breadcrumb-item"><a href="<?= e(url($base)) ?>">รายงานผลการเข้ารับบริการ (ปว.)</a></li>
  <li class="breadcrumb-item active" aria-current="page">ตรวจสอบ/อนุมัติ</li>
</ol></nav>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div>
    <h1 class="h4 mb-0">ตรวจสอบ/อนุมัติรายงาน ปว.</h1>
    <span class="small text-muted">สิทธิ์ของคุณ: <?= e(implode(' · ', array_map(static fn (int $s): string => Review::STEPS[$s]['label'], $steps))) ?></span>
  </div>
</div>

<?php if ($firstError !== ''): ?><div class="alert alert-danger"><?= e($firstError) ?></div><?php endif; ?>

<?php foreach ($steps as $step): ?>
  <?php $rows = $byStep[$step] ?? []; ?>
  <div class="card shadow-sm mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
      <span class="fw-semibold"><i class="bi bi-<?= $step === 3 ? 'patch-check' : 'clipboard-check' ?> me-1"></i><?= e(Review::STEPS[$step]['label']) ?> <span class="text-muted fw-normal small">(<?= e(Review::STEPS[$step]['holder']) ?>)</span></span>
      <span class="badge text-bg-<?= $rows === [] ? 'secondary' : 'primary' ?>">รอ <?= count($rows) ?> ฉบับ</span>
    </div>
    <?php if ($rows === []): ?>
      <div class="card-body text-muted small">ไม่มีรายงานรอในลำดับนี้</div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0 js-datatable">
          <thead class="table-light"><tr><th>เดือน</th><th>ครู</th><th>ห้องบริการ</th><th class="text-end">นักเรียน</th><th>ส่งเมื่อ</th><th>รอมาแล้ว</th><th>สถานะ</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($rows as $q): ?>
              <?php $wait = Review::waitingDays($q); ?>
              <tr>
                <td data-order="<?= e($q['report_month']) ?>"><?= e(ServiceReportLookup::monthLabel((string) $q['report_month'])) ?></td>
                <td><?= e($q['teacher_name']) ?></td>
                <td><span class="fw-semibold"><?= e($q['room_code']) ?></span> <?= e($q['room_name']) ?></td>
                <td class="text-end"><?= (int) $q['student_count'] ?></td>
                <td class="small" data-order="<?= e((string) $q['last_submitted_at']) ?>"><?= e(thai_date((string) $q['last_submitted_at'])) ?>
                  <?php if ((int) $q['cycle_no'] > 1): ?><br><span class="badge text-bg-secondary">ส่งครั้งที่ <?= (int) $q['cycle_no'] ?></span><?php endif; ?>
                  <?php if ((int) $q['is_late'] === 1): ?><br><span class="badge text-bg-danger-subtle text-danger-emphasis">ส่งล่าช้า <?= (int) $q['late_days'] ?> วัน</span><?php endif; ?>
                </td>
                <td data-order="<?= $wait ?>"><span class="<?= $wait >= $stale ? 'text-danger fw-semibold' : '' ?>"><?= $wait ?> วัน</span></td>
                <td><?= ServiceReportLookup::statusBadge((string) $q['status']) ?></td>
                <td class="text-end"><a href="<?= e(url($base . '/assignments/' . (int) $q['assignment_id'])) ?>#review" class="btn btn-sm btn-primary"><?= $step === 3 ? 'พิจารณาอนุมัติ' : 'ตรวจรายงาน' ?></a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
<?php endforeach; ?>

<div class="row g-3">
  <div class="col-12 col-lg-7">
    <div class="card shadow-sm h-100">
      <div class="card-header fw-semibold"><i class="bi bi-clock-history me-1"></i>ผลการตรวจล่าสุดของฉัน</div>
      <?php if ($recent === []): ?>
        <div class="card-body text-muted small">ยังไม่มี</div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead class="table-light"><tr><th>เวลา</th><th>รายงาน</th><th>ลำดับ</th><th>ผล</th><th>สถานะปัจจุบัน</th></tr></thead>
            <tbody>
              <?php foreach ($recent as $h): ?>
                <?php [$al, $ac] = Review::ACTIONS[$h['action']]; ?>
                <tr>
                  <td class="small"><?= e(thai_date((string) $h['created_at'])) ?></td>
                  <td class="small"><a href="<?= e(url($base . '/assignments/' . (int) $h['assignment_id'])) ?>"><?= e($h['room_code']) ?></a> · <?= e($h['teacher_name']) ?><br><span class="text-muted"><?= e(ServiceReportLookup::monthLabel((string) $h['report_month'])) ?></span></td>
                  <td class="small"><?= (int) $h['step'] ?></td>
                  <td><span class="badge text-bg-<?= e($ac) ?><?= $ac === 'warning' ? ' text-dark' : '' ?>"><?= e((int) $h['step'] === 3 && $h['action'] === 'passed' ? 'อนุมัติ' : $al) ?></span><?= (int) $h['via_delegation'] === 1 ? ' <span class="badge text-bg-light text-dark">ปฏิบัติแทน</span>' : '' ?></td>
                  <td><?= ServiceReportLookup::statusBadge((string) $h['report_status']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
  <div class="col-12 col-lg-5">
    <div class="card shadow-sm h-100">
      <div class="card-header fw-semibold"><i class="bi bi-people me-1"></i>ผู้มีสิทธิ์ตรวจแต่ละลำดับ</div>
      <ul class="list-group list-group-flush small">
        <?php foreach (Review::STEPS as $step => $s): ?>
          <li class="list-group-item">
            <div class="fw-semibold"><?= e($s['label']) ?> <span class="text-muted fw-normal">(<?= e($s['holder']) ?>)</span></div>
            <?php if (($holders[$step] ?? []) === []): ?>
              <span class="text-danger">ยังไม่ได้กำหนดผู้ตรวจ</span>
            <?php else: ?>
              <?php foreach ($holders[$step] as $h): ?>
                <span class="badge text-bg-light text-dark border me-1"><?= e($h['name']) ?><?= $h['expires_at'] !== null && (int) $h['via_role'] === 0 ? ' · แทนถึง ' . e(thai_date((string) $h['expires_at'], false)) : '' ?></span>
              <?php endforeach; ?>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
      <div class="card-footer small text-muted">กำหนดผู้ตรวจหรือมอบหมายแทนชั่วคราวได้ที่ ผู้ใช้งาน › สิทธิ์รายบุคคล (ตั้งวันหมดอายุ = ปฏิบัติแทน)</div>
    </div>
  </div>
</div>
