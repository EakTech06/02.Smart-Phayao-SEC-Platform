<?php
/** @var int $days */
/** @var bool $mine */
/** @var array{total:int,active:int,scans:int} $summary */
/** @var array $stats ผลจาก QrDynamicService::stats() */
/** @var list<array{id:int,name:string,qr_type:string,status:string,n:int}> $top */
/** @var array<string, array{0:string,1:string}> $types */
/** @var array<int, string> $ranges */
/** @var array<string, string> $devices */
/** @var bool $canViewAll */
/** @var bool $canCreate */

use Core\SvgChart;

$qrActive = 'analytics';
require __DIR__ . '/_nav.php';
$link = static fn (array $q): string => url('/qrcode/analytics?' . http_build_query(array_filter($q + ['days' => $days, 'owner' => $mine ? 'mine' : ''], static fn ($v): bool => $v !== '')));
$daily = $stats['daily'];
$every = max(1, (int) ceil(count($daily) / 10));
$deviceItems = [];
$i = 0;
foreach ($devices as $k => $label) {
    $deviceItems[] = ['label' => $label, 'value' => $stats['devices'][$k] ?? 0, 'color' => SvgChart::color($i++)];
}
$topMax = max(1, ...array_map(static fn (array $r): int => (int) $r['n'], $top ?: [['n' => 1]]));
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
  <div>
    <h1 class="h4 mb-1"><i class="bi bi-graph-up me-2"></i>สถิติการสแกน QR Code</h1>
    <p class="text-body-secondary small mb-0">
      เฉพาะ Dynamic QR (ระบบนับได้เพราะการสแกนผ่าน URL กลาง) · Static QR ไม่ผ่านระบบจึงนับการสแกนไม่ได้
      · <?= $canViewAll && !$mine ? 'ทุกรายการในระบบ' : 'เฉพาะที่คุณสร้าง' ?>
    </p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <?php if ($canViewAll): ?>
      <div class="btn-group btn-group-sm" role="group" aria-label="ขอบเขต">
        <a href="<?= e($link(['owner' => ''])) ?>" class="btn btn-outline-secondary<?= !$mine ? ' active' : '' ?>">ทุกคน</a>
        <a href="<?= e($link(['owner' => 'mine'])) ?>" class="btn btn-outline-secondary<?= $mine ? ' active' : '' ?>">ของฉัน</a>
      </div>
    <?php endif; ?>
    <div class="btn-group btn-group-sm" role="group" aria-label="ช่วงเวลา">
      <?php foreach ($ranges as $d => $label): ?>
        <a href="<?= e($link(['days' => $d])) ?>" class="btn btn-outline-primary<?= $days === $d ? ' active' : '' ?>"<?= $days === $d ? ' aria-current="true"' : '' ?>><?= e($label) ?></a>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<div class="row g-3 mb-3">
  <?php foreach ([
      ['Dynamic QR', $summary['total'], 'broadcast', 'primary', 'ใช้งาน ' . number_format($summary['active'])],
      ['การสแกน (' . $ranges[$days] . ')', $stats['total'], 'graph-up', 'success', 'วันนี้ ' . number_format($stats['today'])],
      ['ผู้สแกนไม่ซ้ำ', $stats['unique'], 'people', 'info', 'นับรายวัน (ไม่เก็บ IP)'],
      ['การสแกนทั้งหมด', $summary['scans'], 'collection', 'secondary', 'ตั้งแต่สร้าง'],
  ] as [$label, $value, $icon, $color, $sub]): ?>
    <div class="col-6 col-xl-3">
      <div class="card shadow-sm h-100"><div class="card-body d-flex align-items-center gap-3">
        <span class="rounded-3 d-inline-flex align-items-center justify-content-center bg-<?= e($color) ?>-subtle text-<?= e($color) ?>-emphasis" style="width:48px;height:48px"><i class="bi bi-<?= e($icon) ?> fs-4"></i></span>
        <div>
          <div class="text-body-secondary small"><?= e($label) ?></div>
          <div class="fs-3 fw-semibold"><?= number_format($value) ?></div>
          <div class="small text-body-secondary"><?= e($sub) ?></div>
        </div>
      </div></div>
    </div>
  <?php endforeach; ?>
</div>

<?php if ($summary['total'] === 0): ?>
  <div class="card shadow-sm"><div class="card-body text-center text-body-secondary py-5">
    <i class="bi bi-broadcast fs-1 d-block mb-2"></i>ยังไม่มี Dynamic QR
    <div class="small mt-1">สร้าง QR Code แล้วเลือกรูปแบบ "Dynamic QR" เพื่อเปลี่ยนปลายทางภายหลังและดูสถิติการสแกนได้</div>
    <?php if ($canCreate): ?><a href="<?= e(url('/qrcode/create?mode=dynamic')) ?>" class="btn btn-primary mt-3"><i class="bi bi-plus-lg me-1"></i>สร้าง Dynamic QR</a><?php endif; ?>
  </div></div>
<?php else: ?>
  <div class="row g-3">
    <div class="col-12 col-xl-8">
      <div class="card shadow-sm mb-3">
        <div class="card-header bg-transparent fw-semibold">การสแกนรายวัน · <?= e($ranges[$days]) ?></div>
        <div class="card-body qr-chart">
          <?= SvgChart::columns(
              array_map(static fn (array $d): string => (int) substr($d['date'], 8, 2) . '/' . (int) substr($d['date'], 5, 2), $daily),
              array_column($daily, 'n'), 'จำนวนการสแกนรายวัน', 720, 220, $every,
              array_map(static fn (array $d): string => thai_date($d['date'], false), $daily)
          ) ?>
        </div>
      </div>
      <div class="card shadow-sm">
        <div class="card-header bg-transparent fw-semibold">QR Code ที่ถูกสแกนมากที่สุด · <?= e($ranges[$days]) ?></div>
        <?php if ($top === []): ?>
          <div class="card-body text-center text-body-secondary py-4">ยังไม่มีการสแกนในช่วงเวลานี้</div>
        <?php else: ?>
          <div class="list-group list-group-flush">
            <?php foreach ($top as $rank => $r): ?>
              <a href="<?= e(url('/qrcode/' . (int) $r['id'] . '?days=' . $days . '#scan-stats')) ?>" class="list-group-item list-group-item-action">
                <div class="d-flex align-items-center gap-2 small mb-1">
                  <span class="badge text-bg-light border"><?= $rank + 1 ?></span>
                  <i class="bi bi-<?= e($types[$r['qr_type']][1] ?? 'qr-code') ?> text-body-secondary"></i>
                  <span class="fw-semibold text-truncate"><?= e($r['name']) ?></span>
                  <?php if ($r['status'] !== 'active'): ?><span class="badge text-bg-secondary">ไม่ใช้งาน</span><?php endif; ?>
                  <span class="ms-auto fw-semibold text-nowrap"><?= number_format((int) $r['n']) ?> ครั้ง</span>
                </div>
                <div class="progress" style="height:6px" role="progressbar" aria-label="<?= e($r['name']) ?>" aria-valuenow="<?= (int) $r['n'] ?>" aria-valuemin="0" aria-valuemax="<?= $topMax ?>">
                  <div class="progress-bar bg-success" style="width:<?= max(2, round((int) $r['n'] / $topMax * 100)) ?>%"></div>
                </div>
              </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
    <div class="col-12 col-xl-4">
      <div class="card shadow-sm mb-3">
        <div class="card-header bg-transparent fw-semibold">อุปกรณ์ที่ใช้สแกน</div>
        <div class="card-body">
          <div class="mx-auto qr-chart" style="max-width:180px"><?= SvgChart::donut($deviceItems, 'สัดส่วนอุปกรณ์ที่สแกน', 180, 'ครั้ง') ?></div>
          <ul class="list-unstyled small mt-3 mb-0">
            <?php foreach ($deviceItems as $it): ?>
              <li class="d-flex align-items-center gap-2 mb-1"><span class="d-inline-block rounded" style="width:12px;height:12px;background:<?= e($it['color']) ?>"></span>
                <?= e($it['label']) ?><span class="ms-auto fw-semibold"><?= number_format($it['value']) ?></span></li>
            <?php endforeach; ?>
          </ul>
        </div>
      </div>
      <div class="card shadow-sm mb-3">
        <div class="card-header bg-transparent fw-semibold">ช่วงเวลาที่สแกน (นาฬิกา)</div>
        <div class="card-body qr-chart">
          <?= SvgChart::columns(array_map(static fn (int $h): string => (string) $h, range(0, 23)), $stats['hours'], 'จำนวนการสแกนตามช่วงเวลาของวัน', 420, 180, 4,
              array_map(static fn (int $h): string => sprintf('%02d:00–%02d:59 น.', $h, $h), range(0, 23)), SvgChart::color(5)) ?>
        </div>
      </div>
      <div class="card shadow-sm">
        <div class="card-header bg-transparent fw-semibold">ระบบปฏิบัติการ / เบราว์เซอร์</div>
        <div class="card-body small">
          <?php foreach (['os' => 'ระบบปฏิบัติการ', 'browsers' => 'เบราว์เซอร์ / แอป'] as $key => $title): ?>
            <div class="text-body-secondary mb-1"><?= e($title) ?></div>
            <?php if ($stats[$key] === []): ?><div class="mb-3">-</div><?php else: ?>
              <ul class="list-unstyled mb-3">
                <?php foreach ($stats[$key] as $name => $n): ?>
                  <li class="d-flex"><?= e((string) $name) ?><span class="ms-auto fw-semibold"><?= number_format($n) ?></span></li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
<?php endif; ?>
