<?php
/** @var string $content */
/** @var array|null $meta SEO: description, canonical, robots, og_type, image, image_alt, keywords, jsonld */
$title = $title ?? '';
$meta = isset($meta) && is_array($meta) ? $meta : [];
$siteName = app_name();
$pageTitle = ($title !== '' ? $title . ' | ' : '') . $siteName;
$metaDesc = mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) ($meta['description'] ?? ''))), 0, 300);
?>
<!doctype html>
<html lang="th" data-bs-theme="light" data-palette="cyber" data-sidebar="full">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?></title>
<?php if ($metaDesc !== ''): ?>
  <meta name="description" content="<?= e($metaDesc) ?>">
<?php endif; ?>
<?php if (!empty($meta['keywords'])): ?>
  <meta name="keywords" content="<?= e($meta['keywords']) ?>">
<?php endif; ?>
<?php if (!empty($meta['robots'])): ?>
  <meta name="robots" content="<?= e($meta['robots']) ?>">
<?php endif; ?>
<?php if (!empty($meta['canonical'])): ?>
  <link rel="canonical" href="<?= e($meta['canonical']) ?>">
  <meta property="og:url" content="<?= e($meta['canonical']) ?>">
<?php endif; ?>
<?php if ($meta !== []): ?>
  <meta property="og:site_name" content="<?= e($siteName) ?>">
  <meta property="og:locale" content="th_TH">
  <meta property="og:type" content="<?= e($meta['og_type'] ?? 'website') ?>">
  <meta property="og:title" content="<?= e($title !== '' ? $title : $siteName) ?>">
  <?php if ($metaDesc !== ''): ?><meta property="og:description" content="<?= e($metaDesc) ?>"><?php endif; ?>
  <?php if (!empty($meta['image'])): ?>
  <meta property="og:image" content="<?= e($meta['image']) ?>">
  <meta property="og:image:alt" content="<?= e($meta['image_alt'] ?? $title) ?>">
  <meta name="twitter:card" content="summary_large_image">
  <?php else: ?>
  <meta name="twitter:card" content="summary">
  <?php endif; ?>
<?php endif; ?>
<?php if (!empty($meta['jsonld'])): ?>
  <script type="application/ld+json"><?= json_encode($meta['jsonld'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php endif; ?>
  <script src="<?= e(asset('js/theme-init.js')) ?>"></script>
  <?php require __DIR__ . '/head_assets.php'; ?>
  <link rel="stylesheet" href="<?= e(asset('css/research-public.css')) ?>">
</head>
<body>
<a href="#main-content" class="visually-hidden-focusable skip-link">ข้ามไปยังเนื้อหาหลัก</a>
<div class="app-bg" aria-hidden="true"></div>
<!-- หน้าสาธารณะ (ผู้ใช้งานทั่วไป ไม่ต้องเข้าสู่ระบบ): ไม่มีเมนูด้านข้าง/การแจ้งเตือน -->
<header class="app-topbar public-topbar">
  <a href="<?= e(url('/')) ?>" class="d-flex align-items-center gap-2 text-decoration-none me-auto min-w-0">
    <?= brand_mark() ?>
    <span class="brand-text d-none d-sm-block"><strong class="text-body-emphasis"><?= e(app_name('brand_main')) ?></strong><small><?= e(app_name('brand_sub')) ?></small></span>
  </a>
  <nav class="d-flex align-items-center gap-2" aria-label="เมนูสาธารณะ">
    <a href="<?= e(url('/research')) ?>" class="btn btn-outline-primary px-2 px-sm-3<?= str_starts_with(current_path(), '/research') ? ' active' : '' ?>"<?= str_starts_with(current_path(), '/research') ? ' aria-current="page"' : '' ?>>
      <i class="bi bi-journal-richtext" aria-hidden="true"></i><span class="d-none d-md-inline ms-1">คลังงานวิจัย</span><span class="visually-hidden d-md-none">คลังงานวิจัยและนวัตกรรม</span></a>
    <div class="btn-group font-scale" role="group" aria-label="ขนาดตัวอักษร">
      <button type="button" class="topbar-btn" data-font-scale="down" aria-label="ลดขนาดตัวอักษร" title="ลดขนาดตัวอักษร">ก<sup>−</sup></button>
      <button type="button" class="topbar-btn" data-font-scale="reset" aria-label="ขนาดตัวอักษรปกติ" title="ขนาดตัวอักษรปกติ">ก</button>
      <button type="button" class="topbar-btn" data-font-scale="up" aria-label="เพิ่มขนาดตัวอักษร" title="เพิ่มขนาดตัวอักษร">ก<sup>+</sup></button>
    </div>
    <div class="dropdown">
      <button class="topbar-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="เลือกชุดสี" title="ชุดสี (Color Palette)">
        <i class="bi bi-palette2 text-gradient"></i>
      </button>
      <div class="dropdown-menu dropdown-menu-end palette-menu" role="menu" aria-label="ชุดสี">
        <div class="small text-body-secondary px-2 pb-1">ชุดสี (Color Palette)</div>
        <?php foreach (['cyber' => 'Cyber Blue', 'neon' => 'Neon Purple', 'emerald' => 'Emerald', 'sunset' => 'Sunset', 'phayao' => 'Phayao Lake'] as $key => $label): ?>
          <button type="button" class="palette-option" role="menuitemradio" aria-checked="false" data-palette-option="<?= e($key) ?>">
            <span class="palette-swatch swatch-<?= e($key) ?>"></span><span><?= e($label) ?></span><i class="bi bi-check-lg check"></i>
          </button>
        <?php endforeach; ?>
      </div>
    </div>
    <button class="topbar-btn theme-toggle" type="button" data-theme-toggle aria-label="สลับโหมดมืด/สว่าง" title="สลับโหมดมืด/สว่าง">
      <i class="bi bi-moon-stars theme-icon-light"></i><i class="bi bi-sun theme-icon-dark"></i>
    </button>
    <a href="<?= e(url('/login')) ?>" class="btn btn-primary px-2 px-sm-3"><i class="bi bi-box-arrow-in-right"></i><span class="d-none d-sm-inline ms-1">เข้าสู่ระบบ</span><span class="visually-hidden d-sm-none">เข้าสู่ระบบ</span></a>
  </nav>
</header>
<main class="main-content public-content" id="main-content" tabindex="-1">
  <?php require __DIR__ . '/alerts.php'; ?>
  <?= $content ?>
</main>
<footer class="text-center text-body-secondary small main-footer">
  &copy; <?= e(date('Y') + 543) ?> <?= e(Core\Setting::get('org.name', config('app.org'))) ?>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php require __DIR__ . '/notify_assets.php'; ?>
<script src="<?= e(asset('js/ui.js')) ?>"></script>
<script src="<?= e(asset('js/research-public.js')) ?>"></script>
</body>
</html>
