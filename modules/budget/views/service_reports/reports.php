<?php

use Core\View;
use Modules\Budget\Services\ServiceReportLookup;
use Modules\Budget\Services\ServiceReportReviewService as Review;
use Modules\Budget\Services\ServiceReportStatsService as Stats;

/**
 * รายงานสถิติ ปว. (ข้อ 11): ภาพรวมทั้งหมด / แยกตามห้องบริการ / เฉพาะบุคคล
 * พิมพ์ A4 หรือบันทึก PDF จากเบราว์เซอร์ (หัวกระดาษหน่วยงาน + ท้ายกระดาษเลขหน้า) · ส่งออก Excel (สิทธิ์ export)
 * @var string $type
 * @var array $filters
 * @var array $options
 * @var string $filterText
 * @var array $summary
 * @var array $rooms
 * @var array $persons
 * @var array $missing
 * @var string $orgName
 * @var bool $canExport
 */
$base = ServiceReportLookup::BASE_URL;
$query = Stats::query($filters);
$types = ['overview' => ['ภาพรวมทั้งหมด', 'clipboard-data'], 'room' => ['แยกตามห้องบริการ', 'door-open'], 'person' => ['เฉพาะบุคคล', 'person-lines-fill']];
$logo = app_logo_url();
$pct = static fn (float $v): string => number_format($v, 1) . '%';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 d-print-none">
  <div>
    <a href="<?= e(url($base . '/dashboard' . ($query !== '' ? '?' . $query : ''))) ?>" class="btn btn-link px-0"><i class="bi bi-arrow-left"></i> Dashboard</a>
    <h1 class="h4 mb-0"><i class="bi bi-file-earmark-bar-graph me-1"></i>รายงานสถิติ ปว.</h1>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <button type="button" class="btn btn-outline-secondary" data-action="print"><i class="bi bi-printer me-1"></i>พิมพ์ / PDF</button>
    <?php if ($canExport): ?><a href="<?= e(url($base . '/reports/export' . ($query !== '' ? '?' . $query : ''))) ?>" class="btn btn-success"><i class="bi bi-file-earmark-excel me-1"></i>ส่งออก Excel</a><?php endif; ?>
  </div>
</div>

<ul class="nav nav-tabs mb-3 d-print-none">
  <?php foreach ($types as $k => [$label, $icon]): ?>
    <li class="nav-item"><a class="nav-link<?= $type === $k ? ' active' : '' ?>"<?= $type === $k ? ' aria-current="page"' : '' ?> href="<?= e(url($base . '/reports?' . Stats::query($filters, ['type' => $k]))) ?>"><i class="bi bi-<?= e($icon) ?> me-1"></i><?= e($label) ?></a></li>
  <?php endforeach; ?>
</ul>

<?= View::render('budget::service_reports/_filters', ['filters' => $filters, 'options' => $options, 'action' => $base . '/reports', 'hidden' => ['type' => $type]], null) ?>
<div class="alert alert-info small d-print-none"><i class="bi bi-info-circle me-1"></i>กด "พิมพ์ / PDF" แล้วเลือก "บันทึกเป็น PDF" (Save as PDF) ขนาดกระดาษ A4 เพื่อได้ไฟล์ PDF<?= $canExport ? ' · ไฟล์ Excel มีทั้ง 3 รูปแบบและรายชื่อครูที่ยังไม่ส่ง' : '' ?></div>

<article class="report-paper card shadow-sm mx-auto">
  <div class="card-body">
    <header class="report-letterhead d-flex align-items-center gap-3 border-bottom border-2 pb-2 mb-3">
      <?php if ($logo !== null): ?><img src="<?= e($logo) ?>" alt="ตราหน่วยงาน" class="report-logo"><?php endif; ?>
      <div class="flex-grow-1">
        <div class="fw-bold fs-6"><?= e($orgName) ?></div>
        <div class="small text-muted">ฝ่ายบริหารงบประมาณ · รายงานผลการเข้ารับบริการ (ปว.)</div>
      </div>
      <div class="text-end small text-muted">ออกรายงานเมื่อ<br><?= e(thai_date(date('Y-m-d H:i:s'))) ?></div>
    </header>
    <div class="text-center mb-3">
      <h2 class="h5 fw-bold mb-1">รายงาน<?= e($types[$type][0]) ?></h2>
      <div class="small"><?= e($filterText) ?></div>
    </div>

    <?php if ($type === 'overview'): ?>
      <div class="table-responsive mb-3">
        <table class="table table-sm table-bordered align-middle mb-0">
          <thead class="table-light"><tr><th>รายการ</th><th class="text-end" style="width: 30%">จำนวน</th></tr></thead>
          <tbody>
            <?php foreach (['teachers' => 'คน', 'required' => 'ฉบับ', 'submitted' => 'ฉบับ', 'not_submitted' => 'ฉบับ', 'late' => 'ฉบับ', 'overdue' => 'ฉบับ', 'pending' => 'ฉบับ', 'revision' => 'ฉบับ', 'approved' => 'ฉบับ'] as $k => $unit): ?>
              <tr><td><?= e($k === 'teachers' ? 'จำนวนผู้ที่ต้องส่งรายงาน' : Stats::SUMMARY_LABELS[$k]) ?></td><td class="text-end"><?= number_format((int) $summary[$k]) ?> <?= e($unit) ?></td></tr>
            <?php endforeach; ?>
            <tr class="fw-semibold"><td>ร้อยละการส่งรายงาน</td><td class="text-end"><?= e($pct($summary['submit_pct'])) ?></td></tr>
            <tr class="fw-semibold"><td>เปอร์เซ็นต์ความสำเร็จ (อนุมัติแล้ว / ต้องส่ง)</td><td class="text-end"><?= e($pct($summary['success_pct'])) ?></td></tr>
          </tbody>
        </table>
      </div>
      <h3 class="h6 fw-semibold border-bottom pb-1">ครูที่ยังไม่ส่งรายงาน (<?= count($missing) ?> ฉบับ)</h3>
      <?php if ($missing === []): ?>
        <p class="small text-success">ส่งครบทุกฉบับ</p>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-sm table-bordered align-middle mb-0">
            <thead class="table-light"><tr><th style="width: 3rem">#</th><th>ครู</th><th>ห้องบริการ</th><th>เดือน</th><th>กำหนดส่ง</th><th>สถานะ</th></tr></thead>
            <tbody>
              <?php foreach ($missing as $i => $m): ?>
                <tr><td><?= $i + 1 ?></td><td><?= e($m['teacher_name']) ?></td><td><?= e($m['room_code'] . ' ' . $m['room_name']) ?></td>
                  <td><?= e(ServiceReportLookup::monthLabel((string) $m['report_month'])) ?></td><td><?= e(thai_date((string) $m['due_date'], false)) ?></td>
                  <td><?= e(ServiceReportLookup::STATUSES[$m['display_status']][0]) ?></td></tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>

    <?php elseif ($type === 'room'): ?>
      <div class="table-responsive">
        <table class="table table-sm table-bordered align-middle mb-0">
          <thead class="table-light"><tr><th>ห้องบริการ</th><th>หน่วยบริการ</th><th class="text-end">ครู</th><th class="text-end">ต้องส่ง</th><th class="text-end">ส่งแล้ว</th><th class="text-end">ยังไม่ส่ง</th><th class="text-end">ส่งล่าช้า</th><th class="text-end">อนุมัติแล้ว</th><th class="text-end">ร้อยละการส่ง</th></tr></thead>
          <tbody>
            <?php foreach ($rooms as $o): ?>
              <tr><td><span class="fw-semibold"><?= e($o['room_code']) ?></span> <?= e($o['room_name']) ?></td><td class="small"><?= e((string) $o['location_name']) ?></td>
                <td class="text-end"><?= (int) $o['teachers'] ?></td><td class="text-end"><?= (int) $o['required'] ?></td><td class="text-end"><?= (int) $o['submitted'] ?></td>
                <td class="text-end<?= $o['not_submitted'] > 0 ? ' text-danger' : '' ?>"><?= (int) $o['not_submitted'] ?></td><td class="text-end"><?= (int) $o['late'] ?></td>
                <td class="text-end"><?= (int) $o['approved'] ?></td><td class="text-end fw-semibold"><?= e($pct($o['submit_pct'])) ?></td></tr>
            <?php endforeach; ?>
            <?php if ($rooms === []): ?><tr><td colspan="9" class="text-center text-muted">ไม่มีข้อมูล</td></tr><?php endif; ?>
          </tbody>
          <?php if ($rooms !== []): ?>
            <tfoot class="table-light fw-semibold"><tr><td colspan="2">รวม</td><td class="text-end"><?= (int) $summary['teachers'] ?></td><td class="text-end"><?= (int) $summary['required'] ?></td>
              <td class="text-end"><?= (int) $summary['submitted'] ?></td><td class="text-end"><?= (int) $summary['not_submitted'] ?></td><td class="text-end"><?= (int) $summary['late'] ?></td>
              <td class="text-end"><?= (int) $summary['approved'] ?></td><td class="text-end"><?= e($pct($summary['submit_pct'])) ?></td></tr></tfoot>
          <?php endif; ?>
        </table>
      </div>
      <p class="small text-muted mt-2 mb-0">จำนวนครูนับไม่ซ้ำ · ครูที่รับผิดชอบหลายห้องนับในทุกห้องที่รับผิดชอบ แต่นับครั้งเดียวในแถวรวม</p>

    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-sm table-bordered align-middle mb-0 small">
          <thead class="table-light"><tr><th>ครู / ตำแหน่ง</th><th>ห้องบริการ</th><th>เดือน</th><th>วันที่ส่ง</th><th>สถานะ</th><th>ผู้ตรวจ / วันที่ตรวจ</th><th>วันที่อนุมัติ</th><th>ประวัติการแก้ไข</th></tr></thead>
          <tbody>
            <?php foreach ($persons as $r): ?>
              <tr>
                <td><?= e($r['teacher_name']) ?><br><span class="text-muted"><?= e((string) $r['teacher_position']) ?></span></td>
                <td><?= e($r['room_code']) ?></td>
                <td class="text-nowrap"><?= e(ServiceReportLookup::monthLabel((string) $r['report_month'])) ?></td>
                <td><?= $r['last_submitted_at'] ? e(thai_date((string) $r['last_submitted_at'])) : '-' ?><?= (int) $r['is_late'] === 1 ? '<br><span class="text-danger">ล่าช้า ' . (int) $r['late_days'] . ' วัน</span>' : '' ?></td>
                <td><?= e(ServiceReportLookup::STATUSES[$r['display_status']][0]) ?></td>
                <td>
                  <?php foreach (Review::STEPS as $n => $s): ?><?php if (isset($r['steps'][$n])): ?>
                    <div><?= $n ?>. <?= e($r['steps'][$n]['reviewer_name']) ?> · <?= e(thai_date((string) $r['steps'][$n]['created_at'])) ?><?= $r['steps'][$n]['action'] === 'returned' ? ' (ส่งกลับ)' : '' ?></div>
                  <?php endif; ?><?php endforeach; ?>
                  <?= $r['steps'] === [] ? '-' : '' ?>
                </td>
                <td><?= $r['approved_at'] ? e(thai_date((string) $r['approved_at'])) : '-' ?></td>
                <td><?php if ($r['returns'] === []): ?>-<?php else: ?>ส่งกลับ <?= count($r['returns']) ?> ครั้ง<?php foreach ($r['returns'] as $rv): ?><br><span class="text-muted"><?= e(thai_date((string) $rv['created_at'], false)) ?> · <?= e($rv['reviewer_name']) ?></span><?php endforeach; ?><?php endif; ?></td>
              </tr>
            <?php endforeach; ?>
            <?php if ($persons === []): ?><tr><td colspan="8" class="text-center text-muted">ไม่มีข้อมูล</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</article>
<?= View::template('print_footer') ?>
