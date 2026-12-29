<?php

use Modules\Budget\Services\ServiceReportLookup;
use Modules\CoreAdmin\Services\FileService;

/** @var array|null $template PDF ตัวอย่าง (แถว files) */
/** @var array<int, array>|null $boxes */
/** @var string|null $problem */
/** @var int $maxMb */

$base = ServiceReportLookup::BASE_URL;
$errs = errors();
$firstError = $errs !== [] ? (string) (array_values($errs)[0][0] ?? '') : '';
?>
<nav aria-label="breadcrumb"><ol class="breadcrumb small mb-2">
  <li class="breadcrumb-item"><a href="<?= e(url($base)) ?>">รายงานผลการเข้ารับบริการ (ปว.)</a></li>
  <li class="breadcrumb-item"><a href="<?= e(url($base . '/settings')) ?>">ตั้งค่า</a></li>
  <li class="breadcrumb-item active" aria-current="page">ตำแหน่งลายเซ็น</li>
</ol></nav>
<h1 class="h4 mb-1">ตำแหน่งลายเซ็นเริ่มต้น</h1>
<p class="text-body-secondary small mb-3">ตั้งครั้งเดียว ใช้กับไฟล์ที่ครูอัปโหลดหลังจากนี้ ครูปรับตำแหน่งได้ก่อนลงนาม</p>

<?php if ($firstError !== ''): ?><div class="alert alert-danger"><?= e($firstError) ?></div><?php endif; ?>
<?php if ($problem !== null): ?><div class="alert alert-warning">เปิดไฟล์ตัวอย่างไม่ได้: <?= e($problem) ?></div><?php endif; ?>

<div class="row g-3 align-items-start">
  <?php if ($boxes !== null): ?>
    <div class="col-12 col-xl-8">
      <?= \Core\View::render('budget::service_reports/_sign_viewer', ['viewerFile' => url($base . '/settings/signing/file'), 'boxes' => $boxes], null) ?>
    </div>
  <?php endif; ?>
  <div class="col-12 <?= $boxes !== null ? 'col-xl-4' : 'col-lg-8' ?>">
    <?php if ($boxes !== null): ?>
      <div class="alert alert-info small">ลากกรอบไปวางบนช่องลงชื่อ ปรับขนาดที่มุมขวาล่าง กรอบที่อยู่<strong>หน้าสุดท้าย</strong>ของตัวอย่างจะไปอยู่หน้าสุดท้ายของรายงานเสมอ แม้จำนวนหน้าต่างกัน</div>
      <?= \Core\View::render('budget::service_reports/_sign_orders', ['boxesUrl' => url($base . '/settings/signing/boxes'), 'saveLabel' => 'บันทึกตำแหน่งเริ่มต้น', 'saveClass' => 'btn-primary'], null) ?>
    <?php endif; ?>
    <form method="post" action="<?= e(url($base . '/settings/signing/upload')) ?>" enctype="multipart/form-data" class="card shadow-sm"
          data-upload-progress data-max-bytes="<?= $maxMb * 1024 * 1024 ?>">
      <?= csrf_field() ?>
      <div class="card-header fw-semibold"><i class="bi bi-file-earmark-pdf me-1"></i><?= $template !== null ? 'เปลี่ยน PDF ตัวอย่าง' : 'อัปโหลด PDF ตัวอย่าง' ?></div>
      <div class="card-body">
        <?php if ($template !== null): ?>
          <div class="small mb-2">ใช้อยู่: <span class="fw-medium text-break"><?= e($template['original_name']) ?></span> <span class="text-body-secondary">(<?= e(FileService::humanSize((int) $template['size_bytes'])) ?>)</span></div>
        <?php endif; ?>
        <label class="form-label small" for="t-file">รายงาน ปว. ที่ดาวน์โหลดจากระบบ SET ขนาดไม่เกิน <?= (int) $maxMb ?> MB</label>
        <input type="file" id="t-file" name="file" accept=".pdf,application/pdf" required class="form-control">
        <div class="form-text">ควรใช้ไฟล์ที่ไม่มีข้อมูลนักเรียนจริง<?= $template !== null ? ' · ตัวอย่างเดิมจะถูกย้ายไปถังขยะของ Google Drive ตำแหน่งกรอบที่บันทึกไว้คงเดิม' : '' ?></div>
        <div class="w-100" data-upload-progress-anchor></div>
      </div>
      <div class="card-footer text-end"><button type="submit" class="btn btn-<?= $template === null ? 'primary' : 'outline-primary' ?>"><i class="bi bi-upload me-1"></i>อัปโหลด</button></div>
    </form>
  </div>
</div>
<script src="<?= e(asset('js/upload-progress.js')) ?>" defer></script>
