<?php
/** @var array{total:int,active:int,inactive:int,dynamic:int,static:int,scans:int,by_type:array<string,int>,latest:list<array>,scope_all:bool} $stats */
/** @var array<string, array{0:string,1:string}> $types */
/** @var bool $canCreate */
$qrActive = 'dashboard';
require __DIR__ . '/_nav.php';
$max = max(1, ...array_values($stats['by_type']));
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
  <div>
    <h1 class="h4 mb-1"><i class="bi bi-qr-code me-2"></i>QR Code</h1>
    <p class="text-body-secondary small mb-0">
      <?= $stats['scope_all'] ? 'ภาพรวม QR Code ที่บันทึกไว้ทั้งหมดในระบบ' : 'ภาพรวม QR Code ที่คุณบันทึกไว้' ?>
    </p>
  </div>
  <?php if ($canCreate): ?>
    <a href="<?= e(url('/qrcode/create')) ?>" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>สร้าง QR Code</a>
  <?php endif; ?>
</div>

<div class="row g-3 mb-3">
  <?php foreach ([
      ['QR Code ทั้งหมด', $stats['total'], 'qr-code', 'primary', '/qrcode/history', ''],
      ['ใช้งาน', $stats['active'], 'check-circle', 'success', '/qrcode/history?status=active', 'ไม่ใช้งาน ' . number_format($stats['inactive'])],
      ['Static / Dynamic', $stats['static'], 'arrow-left-right', 'info', '/qrcode/history?mode=dynamic', 'Dynamic ' . number_format($stats['dynamic'])],
      ['การสแกน Dynamic QR', $stats['scans'], 'graph-up', 'warning', '/qrcode/analytics', 'รวมทุกช่วงเวลา'],
  ] as [$label, $value, $icon, $color, $href, $sub]): ?>
    <div class="col-6 col-xl-3">
      <a href="<?= e(url($href)) ?>" class="card shadow-sm h-100 text-decoration-none">
        <div class="card-body d-flex align-items-center gap-3">
          <span class="rounded-3 d-inline-flex align-items-center justify-content-center bg-<?= e($color) ?>-subtle text-<?= e($color) ?>-emphasis" style="width:48px;height:48px">
            <i class="bi bi-<?= e($icon) ?> fs-4"></i></span>
          <div>
            <div class="text-body-secondary small"><?= e($label) ?></div>
            <div class="fs-3 fw-semibold text-body"><?= number_format($value) ?></div>
            <?php if ($sub !== ''): ?><div class="small text-body-secondary"><?= e($sub) ?></div><?php endif; ?>
          </div>
        </div>
      </a>
    </div>
  <?php endforeach; ?>
</div>

<div class="row g-3">
  <div class="col-12 col-xl-5">
    <div class="card shadow-sm h-100">
      <div class="card-header bg-transparent fw-semibold"><i class="bi bi-bar-chart me-2"></i>จำนวนแยกตามประเภท</div>
      <div class="card-body">
        <?php foreach ($types as $key => [$label, $icon]): ?>
          <?php $n = $stats['by_type'][$key] ?? 0; ?>
          <a href="<?= e(url('/qrcode/history?type=' . $key)) ?>" class="d-block text-decoration-none text-body mb-2">
            <div class="d-flex justify-content-between small mb-1">
              <span><i class="bi bi-<?= e($icon) ?> me-1 text-body-secondary"></i><?= e($label) ?></span>
              <span class="fw-semibold"><?= number_format($n) ?></span>
            </div>
            <div class="progress" style="height:6px" role="progressbar" aria-label="<?= e($label) ?>" aria-valuenow="<?= $n ?>" aria-valuemin="0" aria-valuemax="<?= $max ?>">
              <div class="progress-bar" style="width:<?= $n > 0 ? max(2, round($n / $max * 100)) : 0 ?>%"></div>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="col-12 col-xl-7">
    <div class="card shadow-sm h-100">
      <div class="card-header bg-transparent fw-semibold d-flex align-items-center">
        <i class="bi bi-clock-history me-2"></i>รายการล่าสุด
        <a href="<?= e(url('/qrcode/history')) ?>" class="ms-auto small">ดูทั้งหมด</a>
      </div>
      <?php if ($stats['latest'] === []): ?>
        <div class="card-body text-center text-body-secondary py-5">
          <i class="bi bi-inbox fs-1 d-block mb-2"></i>ยังไม่มี QR Code ที่บันทึกไว้
          <?php if ($canCreate): ?><div class="mt-2"><a href="<?= e(url('/qrcode/create')) ?>">สร้าง QR Code แรก</a></div><?php endif; ?>
        </div>
      <?php else: ?>
        <div class="list-group list-group-flush">
          <?php foreach ($stats['latest'] as $row): ?>
            <a href="<?= e(url('/qrcode/' . (int) $row['id'])) ?>" class="list-group-item list-group-item-action d-flex align-items-center gap-3">
              <i class="bi bi-<?= e($types[$row['qr_type']][1] ?? 'qr-code') ?> fs-4 text-primary"></i>
              <div class="flex-grow-1 min-w-0">
                <div class="fw-semibold text-truncate"><?= e($row['name']) ?></div>
                <div class="small text-body-secondary text-truncate">
                  <?= e($types[$row['qr_type']][0] ?? $row['qr_type']) ?> · <?= e(thai_date((string) $row['created_at'])) ?>
                  <?php if ($stats['scope_all']): ?> · <?= e($row['creator_name'] !== '' ? $row['creator_name'] : (string) $row['creator_username']) ?><?php endif; ?>
                </div>
              </div>
              <?php if ($row['mode'] === 'dynamic'): ?><span class="badge text-bg-info" title="สแกน <?= number_format((int) $row['scan_count']) ?> ครั้ง"><i class="bi bi-broadcast me-1"></i><?= number_format((int) $row['scan_count']) ?></span><?php endif; ?>
              <span class="badge <?= $row['status'] === 'active' ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= $row['status'] === 'active' ? 'ใช้งาน' : 'ไม่ใช้งาน' ?></span>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>
