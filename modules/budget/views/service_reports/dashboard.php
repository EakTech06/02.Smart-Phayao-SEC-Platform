<?php

use Core\SvgChart;
use Core\View;
use Modules\Budget\Services\ServiceReportLookup;
use Modules\Budget\Services\ServiceReportStatsService as Stats;

/**
 * Dashboard ผู้ตรวจ / ผู้บริหาร (ข้อ 10.2, 10.3): การ์ดสถิติ กราฟ SVG และครูที่ยังไม่ส่ง ตามขอบเขตสิทธิ์และตัวกรอง
 * @var array $filters
 * @var array $options
 * @var array $summary
 * @var array $months
 * @var array $rooms
 * @var array $statuses
 * @var array $missing
 * @var bool $canExport
 */
$base = ServiceReportLookup::BASE_URL;
$query = Stats::query($filters);
$statusColors = ['not_submitted' => '#7f8c8d', 'draft' => '#adb5bd', 'submitted' => '#2f6fdb', 'under_review' => '#1aa3b8', 'revision_required' => '#d4a72c',
    'reviewed' => '#8e5cc4', 'pending_final_approval' => '#4b6584', 'approved' => '#2fa36b', 'overdue' => '#c0392b'];
$cards = [
    ['required', 'file-earmark-text', 'secondary'], ['submitted', 'send-check', 'primary'], ['not_submitted', 'hourglass-split', 'secondary'],
    ['overdue', 'exclamation-triangle', 'danger'], ['pending', 'clipboard-check', 'info'], ['reviewed', 'check2-square', 'primary'],
    ['revision', 'arrow-return-left', 'warning'], ['approved', 'patch-check', 'success'],
];
$monthLabels = array_map(static fn (array $m): string => THAI_MONTHS_SHORT[(int) substr($m['month'], 5, 2)] . ' ' . substr((string) ((int) substr($m['month'], 0, 4) + 543), 2), $months);
?>
<nav aria-label="breadcrumb"><ol class="breadcrumb small mb-2">
  <li class="breadcrumb-item"><a href="<?= e(url($base)) ?>">รายงานผลการเข้ารับบริการ (ปว.)</a></li>
  <li class="breadcrumb-item active" aria-current="page">Dashboard</li>
</ol></nav>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div>
    <h1 class="h4 mb-0"><i class="bi bi-speedometer2 me-1"></i>Dashboard รายงาน ปว.</h1>
    <span class="small text-muted">ข้อมูล ณ <?= e(thai_date(date('Y-m-d H:i:s'))) ?> · ตามขอบเขตสิทธิ์ของคุณ</span>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a href="<?= e(url($base . '/reports' . ($query !== '' ? '?' . $query : ''))) ?>" class="btn btn-outline-primary"><i class="bi bi-file-earmark-bar-graph me-1"></i>รายงานสถิติ</a>
    <?php if ($canExport): ?><a href="<?= e(url($base . '/reports/export' . ($query !== '' ? '?' . $query : ''))) ?>" class="btn btn-success"><i class="bi bi-file-earmark-excel me-1"></i>ส่งออก Excel</a><?php endif; ?>
  </div>
</div>

<?= View::render('budget::service_reports/_filters', ['filters' => $filters, 'options' => $options, 'action' => $base . '/dashboard'], null) ?>

<div class="row g-2 row-cols-2 row-cols-md-4 mb-3">
  <?php foreach ($cards as [$key, $icon, $color]): ?>
    <div class="col">
      <div class="card shadow-sm h-100 border-start border-4 border-<?= e($color) ?>">
        <div class="card-body py-2">
          <div class="small text-muted"><i class="bi bi-<?= e($icon) ?> me-1"></i><?= e(Stats::SUMMARY_LABELS[$key]) ?></div>
          <div class="fs-4 fw-semibold"><?= number_format((int) $summary[$key]) ?></div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>
<div class="row g-2 mb-3">
  <div class="col-12 col-md-6">
    <div class="card shadow-sm h-100"><div class="card-body py-2">
      <div class="d-flex justify-content-between small"><span>ร้อยละการส่งรายงาน (ครู <?= (int) $summary['teachers'] ?> คน)</span><span class="fw-semibold"><?= e(number_format($summary['submit_pct'], 1)) ?>%</span></div>
      <div class="progress mt-1" role="progressbar" aria-label="ร้อยละการส่งรายงาน" aria-valuenow="<?= e((string) $summary['submit_pct']) ?>" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar" style="width: <?= e((string) $summary['submit_pct']) ?>%"></div></div>
    </div></div>
  </div>
  <div class="col-12 col-md-6">
    <div class="card shadow-sm h-100"><div class="card-body py-2">
      <div class="d-flex justify-content-between small"><span>ร้อยละความสำเร็จ (อนุมัติแล้ว) · ส่งล่าช้า <?= (int) $summary['late'] ?> ฉบับ</span><span class="fw-semibold"><?= e(number_format($summary['success_pct'], 1)) ?>%</span></div>
      <div class="progress mt-1" role="progressbar" aria-label="ร้อยละความสำเร็จ" aria-valuenow="<?= e((string) $summary['success_pct']) ?>" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar bg-success" style="width: <?= e((string) $summary['success_pct']) ?>%"></div></div>
    </div></div>
  </div>
</div>

<?php if ($summary['required'] === 0): ?>
  <div class="alert alert-secondary">ไม่มีรายงานตามตัวกรองนี้</div>
<?php else: ?>
  <div class="row g-3 mb-3">
    <div class="col-12 col-xl-7">
      <div class="card shadow-sm h-100">
        <div class="card-header fw-semibold"><i class="bi bi-bar-chart me-1"></i>จำนวนรายงานรายเดือน</div>
        <div class="card-body chart-box"><?= SvgChart::bars($monthLabels, [
            ['name' => 'ต้องส่ง', 'values' => array_column($months, 'required'), 'color' => '#adb5bd'],
            ['name' => 'ส่งแล้ว', 'values' => array_column($months, 'submitted'), 'color' => SvgChart::color(0)],
            ['name' => 'อนุมัติแล้ว', 'values' => array_column($months, 'approved'), 'color' => SvgChart::color(2)],
        ], 'กราฟจำนวนรายงานรายเดือน') ?></div>
      </div>
    </div>
    <div class="col-12 col-xl-5">
      <div class="card shadow-sm h-100">
        <div class="card-header fw-semibold"><i class="bi bi-pie-chart me-1"></i>สถานะรายงาน</div>
        <div class="card-body d-flex flex-wrap align-items-center gap-3">
          <?= SvgChart::donut(array_map(static fn (string $k, int $n): array => ['label' => ServiceReportLookup::STATUSES[$k][0], 'value' => $n, 'color' => $statusColors[$k] ?? '#7f8c8d'], array_keys($statuses), $statuses), 'กราฟสถานะรายงาน', 170, 'ฉบับ') ?>
          <ul class="list-unstyled small mb-0">
            <?php foreach ($statuses as $k => $n): ?><li><span class="legend-swatch" style="background:<?= e($statusColors[$k] ?? '#7f8c8d') ?>"></span><?= e(ServiceReportLookup::STATUSES[$k][0]) ?> <span class="fw-semibold"><?= (int) $n ?></span></li><?php endforeach; ?>
          </ul>
        </div>
      </div>
    </div>
    <div class="col-12 col-xl-6">
      <div class="card shadow-sm h-100">
        <div class="card-header fw-semibold"><i class="bi bi-percent me-1"></i>ร้อยละการส่งรายงานรายเดือน</div>
        <div class="card-body chart-box"><?= SvgChart::columns($monthLabels, array_column($months, 'submit_pct'), 'กราฟร้อยละการส่งรายงาน', 640, 200, 1,
            array_map(static fn (string $l, array $m): string => $l . ': ' . $m['submit_pct'] . '% (' . $m['submitted'] . '/' . $m['required'] . ')', $monthLabels, $months)) ?></div>
      </div>
    </div>
    <div class="col-12 col-xl-6">
      <div class="card shadow-sm h-100">
        <div class="card-header fw-semibold"><i class="bi bi-door-open me-1"></i>เปรียบเทียบการส่งรายงานรายห้องบริการ</div>
        <div class="card-body chart-box"><?= SvgChart::bars(array_map(static fn (array $r): string => $r['room_code'] . ' ' . $r['room_name'], $rooms), [
            ['name' => 'ส่งแล้ว', 'values' => array_column($rooms, 'submitted'), 'color' => SvgChart::color(0)],
            ['name' => 'ยังไม่ส่ง', 'values' => array_column($rooms, 'not_submitted'), 'color' => SvgChart::color(3)],
        ], 'กราฟเปรียบเทียบการส่งรายงานรายห้องบริการ') ?></div>
      </div>
    </div>
  </div>

  <div class="card shadow-sm mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
      <span class="fw-semibold"><i class="bi bi-person-exclamation me-1"></i>ครูที่ยังไม่ส่งรายงาน</span>
      <span class="badge text-bg-<?= $missing === [] ? 'success' : 'danger' ?>"><?= count($missing) ?> ฉบับ</span>
    </div>
    <?php if ($missing === []): ?>
      <div class="card-body small text-success">ส่งครบทุกฉบับตามตัวกรองนี้</div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0 js-datatable">
          <thead class="table-light"><tr><th>ครู</th><th>ห้องบริการ</th><th>เดือน</th><th>กำหนดส่ง</th><th>สถานะ</th></tr></thead>
          <tbody>
            <?php foreach ($missing as $m): ?>
              <tr>
                <td><?= e($m['teacher_name']) ?><?= $m['user_id'] === null ? ' <span class="badge text-bg-light text-dark border">ยังไม่มีบัญชีผู้ใช้</span>' : '' ?></td>
                <td><a href="<?= e(url($base . '/assignments/' . (int) $m['assignment_id'])) ?>"><?= e($m['room_code']) ?></a> <?= e($m['room_name']) ?></td>
                <td data-order="<?= e($m['report_month']) ?>"><?= e(ServiceReportLookup::monthLabel((string) $m['report_month'])) ?></td>
                <td data-order="<?= e($m['due_date']) ?>"><?= e(thai_date((string) $m['due_date'], false)) ?></td>
                <td><?= ServiceReportLookup::statusBadge((string) $m['display_status']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>
