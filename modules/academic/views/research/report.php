<?php

use Core\SvgChart;
use Modules\Academic\Services\ResearchLookup;
use Modules\Academic\Services\ResearchReportService;
use Modules\Academic\Services\StudentLookup;

/**
 * รายงานสรุปงานวิจัยและพัฒนานวัตกรรม (ข้อ 7): ตาราง + กราฟ SVG พิมพ์ A4 พร้อมหัวกระดาษหน่วยงาน / ส่งออก Excel
 */
/** @var array $report */
/** @var array $filters */
/** @var string $orgName */
/** @var array $types */
/** @var array $mediaTypes */
/** @var array $years */

$r = $report['research'];
$m = $report['media'];
$query = http_build_query(array_filter($filters, static fn ($v): bool => $v !== '' && $v !== null && $v !== 0) + ['year_id' => $filters['year_id']]);
$pct = static fn (int $n, int $t): string => $t > 0 ? number_format($n * 100 / $t, 1) : '-';
$logo = app_logo_url();
$rGroupKeys = array_keys(ResearchReportService::RESEARCH_GROUPS);
$mGroupKeys = array_keys(ResearchReportService::MEDIA_GROUPS);
$groupColors = ['pending' => SvgChart::color(0), 'revision' => SvgChart::color(1), 'outline' => SvgChart::color(5), 'approved' => SvgChart::color(2), 'closed' => SvgChart::color(7),
    'manual' => SvgChart::color(0), 'in_use' => SvgChart::color(1), 'completed' => SvgChart::color(2)];
$swatch = static fn (string $color): string => '<span class="legend-swatch" style="background:' . e($color) . '"></span>';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 d-print-none">
  <div>
    <a href="<?= e(url('/academic/research')) ?>" class="btn btn-link px-0"><i class="bi bi-arrow-left"></i> แดชบอร์ด</a>
    <h1 class="h4 mb-0"><i class="bi bi-file-earmark-bar-graph me-1"></i>รายงานงานวิจัยและพัฒนานวัตกรรม</h1>
  </div>
  <div class="d-flex gap-2">
    <button type="button" class="btn btn-outline-secondary" data-action="print"><i class="bi bi-printer me-1"></i>พิมพ์ / PDF</button>
    <a href="<?= e(url('/academic/research/report/export?' . $query)) ?>" class="btn btn-success"><i class="bi bi-file-earmark-excel me-1"></i>ส่งออก Excel</a>
  </div>
</div>

<form method="get" action="<?= e(url('/academic/research/report')) ?>" class="card shadow-sm mb-3 d-print-none">
  <div class="card-body row g-2 align-items-end">
    <div class="col-6 col-md-3 col-xl-2">
      <label class="form-label" for="f-year">ปีการศึกษา</label>
      <select id="f-year" name="year_id" class="form-select">
        <option value="0"<?= $filters['year_id'] === 0 ? ' selected' : '' ?>>ทุกปีการศึกษา</option>
        <?php foreach ($years as $y): ?>
          <option value="<?= (int) $y['id'] ?>"<?= (int) $y['id'] === $filters['year_id'] ? ' selected' : '' ?>><?= e($y['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-3 col-xl-2">
      <label class="form-label" for="f-semester">ภาคเรียน</label>
      <select id="f-semester" name="semester" class="form-select">
        <option value="">ทุกภาคเรียน</option>
        <?php foreach (ResearchLookup::SEMESTERS as $k => $label): ?>
          <option value="<?= $k ?>"<?= $filters['semester'] === $k ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-12 col-md-6 col-xl-2">
      <label class="form-label" for="f-type">ประเภทงานวิจัย</label>
      <select id="f-type" name="type_id" class="form-select">
        <option value="">ทุกประเภท</option>
        <?php foreach ($types as $t): ?>
          <option value="<?= (int) $t['id'] ?>"<?= (int) $t['id'] === $filters['type_id'] ? ' selected' : '' ?>><?= e($t['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-12 col-md-6 col-xl-2">
      <label class="form-label" for="f-mtype">ประเภทสื่อนวัตกรรม</label>
      <select id="f-mtype" name="media_type_id" class="form-select">
        <option value="">ทุกประเภท</option>
        <?php foreach ($mediaTypes as $t): ?>
          <option value="<?= (int) $t['id'] ?>"<?= (int) $t['id'] === $filters['media_type_id'] ? ' selected' : '' ?>><?= e($t['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-12 col-md-6 col-xl-2">
      <label class="form-label" for="f-disability">ประเภทความพิการ</label>
      <select id="f-disability" name="disability" class="form-select">
        <option value="">ทุกประเภท</option>
        <?php foreach (StudentLookup::DISABILITY_TYPES as $k => $label): ?>
          <option value="<?= e($k) ?>"<?= $filters['disability'] === $k ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-12 col-md-6 col-xl-2 d-flex gap-2 ms-xl-auto">
      <button type="submit" class="btn btn-primary flex-grow-1"><i class="bi bi-funnel me-1"></i>แสดงรายงาน</button>
      <a href="<?= e(url('/academic/research/report')) ?>" class="btn btn-outline-secondary" title="ล้างตัวกรอง" aria-label="ล้างตัวกรอง"><i class="bi bi-x-lg"></i></a>
    </div>
  </div>
</form>
<div class="alert alert-info small d-print-none"><i class="bi bi-info-circle me-1"></i>กด "พิมพ์ / PDF" แล้วเลือกเครื่องพิมพ์ หรือเลือก "บันทึกเป็น PDF" (Save as PDF) ขนาดกระดาษ A4 เพื่อได้ไฟล์ PDF</div>

<article class="report-paper research-report card shadow-sm mx-auto">
  <div class="card-body">
    <!-- หัวกระดาษหน่วยงาน -->
    <header class="report-letterhead d-flex align-items-center gap-3 border-bottom border-2 pb-2 mb-3">
      <?php if ($logo !== null): ?><img src="<?= e($logo) ?>" alt="ตราหน่วยงาน" class="report-logo"><?php endif; ?>
      <div class="flex-grow-1">
        <div class="fw-bold fs-6"><?= e($orgName) ?></div>
        <div class="small text-muted">ฝ่ายบริหารวิชาการ · งานวิจัยและพัฒนานวัตกรรม</div>
      </div>
      <div class="text-end small text-muted">ออกรายงานเมื่อ<br><?= e(thai_date($report['generated_at'])) ?></div>
    </header>
    <div class="text-center mb-3">
      <h2 class="h5 fw-bold mb-1">รายงานสรุปงานวิจัยและพัฒนานวัตกรรม</h2>
      <div class="small"><?= e($report['filters']['text']) ?></div>
      <div class="small text-muted">นับเฉพาะงานที่ส่งแล้ว (ไม่รวมฉบับร่าง)</div>
    </div>

    <!-- 1. สรุป -->
    <section class="report-section mb-4">
      <h3 class="h6 fw-semibold border-bottom pb-1">1. สรุปภาพรวม</h3>
      <div class="row g-2 row-cols-2 row-cols-md-4">
        <?php
        $summary = [
            ['งานวิจัยที่ส่งแล้ว', $r['total'], 'ชิ้น'],
            ['งานวิจัยผ่านฉบับสมบูรณ์', $r['groups']['approved'], 'ชิ้น'],
            ['สื่อนวัตกรรมที่ส่งแล้ว', $m['total'], 'ชิ้น'],
            ['สื่อเสร็จสมบูรณ์', $m['groups']['completed'], 'ชิ้น'],
            ['รอตรวจ (วิจัย)', $r['groups']['pending'], 'ชิ้น'],
            ['ส่งกลับแก้ไข (วิจัย)', $r['groups']['revision'], 'ชิ้น'],
            ['สื่ออยู่ระหว่างใช้/รายงานผล', $m['groups']['in_use'], 'ชิ้น'],
            ['รายงานการใช้สื่อเลยกำหนด', $m['overdue'], 'ชิ้น'],
        ];
        ?>
        <?php foreach ($summary as [$label, $value, $unit]): ?>
          <div class="col">
            <div class="border rounded p-2 h-100">
              <div class="small text-muted"><?= e($label) ?></div>
              <div class="fs-4 fw-semibold"><?= e(number_format((int) $value)) ?> <span class="fs-6 fw-normal text-muted"><?= e($unit) ?></span></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </section>

    <!-- 2. งานวิจัยตามสถานะ -->
    <section class="report-section mb-4">
      <h3 class="h6 fw-semibold border-bottom pb-1">2. งานวิจัยแยกตามสถานะ</h3>
      <div class="row g-3 align-items-center">
        <div class="col-12 col-md-4 text-center">
          <?= SvgChart::donut(array_map(static fn (string $k): array => ['label' => ResearchReportService::RESEARCH_GROUPS[$k][0], 'value' => $r['groups'][$k], 'color' => $groupColors[$k]], $rGroupKeys),
              'กราฟวงกลมสัดส่วนงานวิจัยตามกลุ่มสถานะ (ตัวเลขอยู่ในตาราง)', 170, 'ชิ้น') ?>
        </div>
        <div class="col-12 col-md-8">
          <table class="table table-sm table-bordered align-middle report-table mb-0">
            <thead class="table-light"><tr><th>สถานะ</th><th class="text-end">จำนวน</th><th class="text-end">ร้อยละ</th></tr></thead>
            <tbody>
              <?php foreach (ResearchReportService::RESEARCH_GROUPS as $k => [$label, $statuses]): ?>
                <tr class="fw-semibold"><td><?= $swatch($groupColors[$k]) ?><?= e($label) ?></td><td class="text-end"><?= $r['groups'][$k] ?></td><td class="text-end"><?= $pct($r['groups'][$k], $r['total']) ?></td></tr>
                <?php if (count($statuses) > 1): ?>
                  <?php foreach ($r['status'] as $s): ?>
                    <?php if (in_array($s['key'], $statuses, true) && $s['count'] > 0): ?>
                      <tr class="small"><td class="ps-4 text-muted"><?= e($s['label']) ?></td><td class="text-end text-muted"><?= $s['count'] ?></td><td></td></tr>
                    <?php endif; ?>
                  <?php endforeach; ?>
                <?php endif; ?>
              <?php endforeach; ?>
            </tbody>
            <tfoot><tr class="fw-bold"><td>รวม</td><td class="text-end"><?= $r['total'] ?></td><td class="text-end"><?= $r['total'] > 0 ? '100.0' : '-' ?></td></tr></tfoot>
          </table>
        </div>
      </div>
    </section>

    <!-- 3. งานวิจัยตามประเภท -->
    <section class="report-section mb-4">
      <h3 class="h6 fw-semibold border-bottom pb-1">3. งานวิจัยแยกตามประเภท</h3>
      <div class="mb-2"><?= SvgChart::bars(array_column($r['types'], 'label'), [['name' => 'งานวิจัย', 'values' => array_column($r['types'], 'total'), 'color' => SvgChart::color(0)]],
          'กราฟแท่งจำนวนงานวิจัยแยกตามประเภท', 680) ?></div>
      <div class="table-responsive">
        <table class="table table-sm table-bordered align-middle report-table mb-0">
          <thead class="table-light"><tr><th>ประเภท</th><?php foreach (ResearchReportService::RESEARCH_GROUPS as [$label]): ?><th class="text-end"><?= e($label) ?></th><?php endforeach; ?><th class="text-end">รวม</th></tr></thead>
          <tbody>
            <?php foreach ($r['types'] as $t): ?>
              <tr><td><?= e($t['label']) ?></td><?php foreach ($rGroupKeys as $k): ?><td class="text-end"><?= $t['groups'][$k] ?></td><?php endforeach; ?><td class="text-end fw-semibold"><?= $t['total'] ?></td></tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot><tr class="fw-bold"><td>รวม</td><?php foreach ($rGroupKeys as $k): ?><td class="text-end"><?= $r['groups'][$k] ?></td><?php endforeach; ?><td class="text-end"><?= $r['total'] ?></td></tr></tfoot>
        </table>
      </div>
    </section>

    <!-- 4. สื่อนวัตกรรมตามสถานะ -->
    <section class="report-section mb-4">
      <h3 class="h6 fw-semibold border-bottom pb-1">4. สื่อนวัตกรรมแยกตามสถานะ</h3>
      <div class="row g-3 align-items-center">
        <div class="col-12 col-md-4 text-center">
          <?= SvgChart::donut(array_map(static fn (string $k): array => ['label' => ResearchReportService::MEDIA_GROUPS[$k][0], 'value' => $m['groups'][$k], 'color' => $groupColors[$k]], $mGroupKeys),
              'กราฟวงกลมสัดส่วนสื่อนวัตกรรมตามกลุ่มสถานะ (ตัวเลขอยู่ในตาราง)', 170, 'ชิ้น') ?>
        </div>
        <div class="col-12 col-md-8">
          <table class="table table-sm table-bordered align-middle report-table mb-0">
            <thead class="table-light"><tr><th>สถานะ</th><th class="text-end">จำนวน</th><th class="text-end">ร้อยละ</th></tr></thead>
            <tbody>
              <?php foreach (ResearchReportService::MEDIA_GROUPS as $k => [$label, $statuses]): ?>
                <tr class="fw-semibold"><td><?= $swatch($groupColors[$k]) ?><?= e($label) ?></td><td class="text-end"><?= $m['groups'][$k] ?></td><td class="text-end"><?= $pct($m['groups'][$k], $m['total']) ?></td></tr>
                <?php if (count($statuses) > 1): ?>
                  <?php foreach ($m['status'] as $s): ?>
                    <?php if (in_array($s['key'], $statuses, true) && $s['count'] > 0): ?>
                      <tr class="small"><td class="ps-4 text-muted"><?= e($s['label']) ?></td><td class="text-end text-muted"><?= $s['count'] ?></td><td></td></tr>
                    <?php endif; ?>
                  <?php endforeach; ?>
                <?php endif; ?>
              <?php endforeach; ?>
            </tbody>
            <tfoot><tr class="fw-bold"><td>รวม</td><td class="text-end"><?= $m['total'] ?></td><td class="text-end"><?= $m['total'] > 0 ? '100.0' : '-' ?></td></tr></tfoot>
          </table>
          <?php if ($m['overdue'] > 0): ?><div class="small text-danger mt-1"><i class="bi bi-alarm me-1"></i>รายงานการใช้สื่อที่เลยกำหนดส่ง <?= $m['overdue'] ?> ชิ้น</div><?php endif; ?>
        </div>
      </div>
    </section>

    <!-- 5. สื่อตามประเภท -->
    <section class="report-section mb-4">
      <h3 class="h6 fw-semibold border-bottom pb-1">5. สื่อนวัตกรรมแยกตามประเภท</h3>
      <div class="mb-2"><?= SvgChart::bars(array_column($m['types'], 'label'), [['name' => 'สื่อนวัตกรรม', 'values' => array_column($m['types'], 'total'), 'color' => SvgChart::color(1)]],
          'กราฟแท่งจำนวนสื่อนวัตกรรมแยกตามประเภท', 680) ?></div>
      <div class="table-responsive">
        <table class="table table-sm table-bordered align-middle report-table mb-0">
          <thead class="table-light"><tr><th>ประเภท</th><?php foreach (ResearchReportService::MEDIA_GROUPS as [$label]): ?><th class="text-end"><?= e($label) ?></th><?php endforeach; ?><th class="text-end">รวม</th></tr></thead>
          <tbody>
            <?php foreach ($m['types'] as $t): ?>
              <tr><td><?= e($t['label']) ?></td><?php foreach ($mGroupKeys as $k): ?><td class="text-end"><?= $t['groups'][$k] ?></td><?php endforeach; ?><td class="text-end fw-semibold"><?= $t['total'] ?></td></tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot><tr class="fw-bold"><td>รวม</td><?php foreach ($mGroupKeys as $k): ?><td class="text-end"><?= $m['groups'][$k] ?></td><?php endforeach; ?><td class="text-end"><?= $m['total'] ?></td></tr></tfoot>
        </table>
      </div>
    </section>

    <!-- 6. ประเภทความพิการ -->
    <section class="report-section mb-4">
      <h3 class="h6 fw-semibold border-bottom pb-1">6. จำนวนงานแยกตามประเภทความพิการ</h3>
      <div class="mb-2"><?= SvgChart::bars(array_column($report['disabilities'], 'label'), [
          ['name' => 'งานวิจัย', 'values' => array_column($report['disabilities'], 'research'), 'color' => SvgChart::color(0)],
          ['name' => 'สื่อนวัตกรรม', 'values' => array_column($report['disabilities'], 'media'), 'color' => SvgChart::color(1)],
      ], 'กราฟแท่งจำนวนงานวิจัยและสื่อนวัตกรรมแยกตาม 9 ประเภทความพิการ', 680) ?></div>
      <table class="table table-sm table-bordered align-middle report-table mb-1">
        <thead class="table-light"><tr><th>ประเภทความพิการ</th><th class="text-end">งานวิจัย</th><th class="text-end">สื่อนวัตกรรม</th><th class="text-end">รวม</th></tr></thead>
        <tbody>
          <?php foreach ($report['disabilities'] as $d): ?>
            <tr><td><?= e($d['label']) ?></td><td class="text-end"><?= $d['research'] ?></td><td class="text-end"><?= $d['media'] ?></td><td class="text-end fw-semibold"><?= $d['research'] + $d['media'] ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <div class="small text-muted">งาน 1 ชิ้นระบุได้หลายประเภทความพิการ ผลรวมจึงอาจมากกว่าจำนวนชิ้นงาน · สื่อนวัตกรรมนับตามกลุ่มเป้าหมายที่วางแผนไว้</div>
    </section>

    <!-- 7. กลุ่มเป้าหมายของสื่อ -->
    <section class="report-section mb-4">
      <h3 class="h6 fw-semibold border-bottom pb-1">7. กลุ่มเป้าหมายของสื่อนวัตกรรม: ตามแผน เทียบกับ ใช้จริง (คน)</h3>
      <div class="mb-2"><?= SvgChart::bars(array_column($m['targets'], 'label'), [
          ['name' => 'ตามแผน', 'values' => array_column($m['targets'], 'planned'), 'color' => SvgChart::color(9)],
          ['name' => 'ใช้จริง', 'values' => array_column($m['targets'], 'actual'), 'color' => SvgChart::color(2)],
      ], 'กราฟแท่งคู่จำนวนกลุ่มเป้าหมายตามแผนเทียบกับใช้จริง', 680) ?></div>
      <?php $tp = array_sum(array_column($m['targets'], 'planned')); $ta = array_sum(array_column($m['targets'], 'actual')); ?>
      <table class="table table-sm table-bordered align-middle report-table mb-0">
        <thead class="table-light"><tr><th>ประเภทความพิการ</th><th class="text-end">ตามแผน</th><th class="text-end">ใช้จริง</th><th class="text-end">ร้อยละของแผน</th></tr></thead>
        <tbody>
          <?php foreach ($m['targets'] as $t): ?>
            <tr><td><?= e($t['label']) ?></td><td class="text-end"><?= $t['planned'] ?></td><td class="text-end"><?= $t['actual'] ?></td><td class="text-end"><?= $pct($t['actual'], $t['planned']) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot><tr class="fw-bold"><td>รวม</td><td class="text-end"><?= $tp ?></td><td class="text-end"><?= $ta ?></td><td class="text-end"><?= $pct($ta, $tp) ?></td></tr></tfoot>
      </table>
    </section>

    <!-- 8. ปีการศึกษา -->
    <section class="report-section mb-2">
      <h3 class="h6 fw-semibold border-bottom pb-1">8. จำนวนงานแยกตามปีการศึกษา</h3>
      <?php if (count($report['years']) > 1): ?>
        <div class="mb-2"><?= SvgChart::bars(array_map(static fn (array $y): string => 'ปีการศึกษา ' . $y['label'], $report['years']), [
            ['name' => 'งานวิจัย', 'values' => array_column($report['years'], 'research'), 'color' => SvgChart::color(0)],
            ['name' => 'สื่อนวัตกรรม', 'values' => array_column($report['years'], 'media'), 'color' => SvgChart::color(1)],
        ], 'กราฟแท่งจำนวนงานวิจัยและสื่อนวัตกรรมแยกตามปีการศึกษา', 680) ?></div>
      <?php endif; ?>
      <table class="table table-sm table-bordered align-middle report-table mb-1">
        <thead class="table-light"><tr><th>ปีการศึกษา</th><th class="text-end">งานวิจัยที่ส่ง</th><th class="text-end">งานวิจัยที่ผ่านฉบับสมบูรณ์</th><th class="text-end">สื่อนวัตกรรมที่ส่ง</th><th class="text-end">สื่อเสร็จสมบูรณ์</th></tr></thead>
        <tbody>
          <?php foreach ($report['years'] as $y): ?>
            <tr><td><?= e($y['label']) ?></td><td class="text-end"><?= $y['research'] ?></td><td class="text-end"><?= $y['research_approved'] ?></td><td class="text-end"><?= $y['media'] ?></td><td class="text-end"><?= $y['media_completed'] ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <div class="small text-muted">ส่วนนี้แสดงทุกปีการศึกษาที่มีงาน (ใช้ตัวกรองอื่นยกเว้นปีการศึกษา)</div>
    </section>
  </div>
</article>
<?= Core\View::template('print_footer') ?>
<script src="<?= e(asset('js/reports.js')) ?>" defer></script>
