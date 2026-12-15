<?php
/** แท็บเมนูของบริการ QR Code · @var string $qrActive dashboard|create|history|analytics */
use Core\Rbac;

$qrTabs = [
    'dashboard' => ['/qrcode', 'speedometer2', 'ภาพรวม', true],
    'create' => ['/qrcode/create', 'plus-circle', 'สร้าง QR Code', Rbac::can('core.qrcode.create_own')],
    'history' => ['/qrcode/history', 'clock-history', 'ประวัติ QR Code', true],
    'analytics' => ['/qrcode/analytics', 'graph-up', 'สถิติการสแกน', true],
];
?>
<ul class="nav nav-pills gap-1 mb-3 flex-nowrap overflow-auto" aria-label="เมนู QR Code">
  <?php foreach ($qrTabs as $key => [$href, $icon, $label, $show]): ?>
    <?php if ($show): ?>
      <li class="nav-item">
        <a class="nav-link text-nowrap<?= $qrActive === $key ? ' active' : '' ?>" href="<?= e(url($href)) ?>"<?= $qrActive === $key ? ' aria-current="page"' : '' ?>>
          <i class="bi bi-<?= e($icon) ?> me-1"></i><?= e($label) ?>
        </a>
      </li>
    <?php endif; ?>
  <?php endforeach; ?>
</ul>
