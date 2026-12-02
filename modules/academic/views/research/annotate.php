<?php

use Modules\Academic\Services\ResearchLookup;

/** @var array $work */
/** @var array $version */
/** @var array|null $existing */

$base = '/academic/research/works/' . (int) $work['id'];
$json = static fn (mixed $v): string => (string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$colors = ['#dc3545' => 'แดง', '#0d6efd' => 'น้ำเงิน', '#198754' => 'เขียว', '#212529' => 'ดำ'];
?>
<nav aria-label="breadcrumb">
  <ol class="breadcrumb small mb-2">
    <li class="breadcrumb-item"><a href="<?= e(url('/academic/research')) ?>">งานวิจัยและพัฒนานวัตกรรม</a></li>
    <li class="breadcrumb-item"><a href="<?= e(url($base)) ?>"><?= e(mb_strimwidth((string) $work['title'], 0, 60, '…')) ?></a></li>
    <li class="breadcrumb-item active" aria-current="page">เขียนข้อเสนอแนะบน PDF</li>
  </ol>
</nav>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
  <div class="min-w-0">
    <h1 class="h5 mb-1">เขียนข้อเสนอแนะบน PDF</h1>
    <div class="small text-body-secondary">
      <?= ResearchLookup::phaseBadge((int) $version['phase']) ?>
      เวอร์ชันที่ <?= (int) $version['version_no'] ?> · <?= e($version['original_name']) ?> · ผู้จัดทำ <?= e($work['owner_name']) ?>
    </div>
  </div>
  <form method="post" action="<?= e(url($base . '/annotations')) ?>" class="d-flex gap-2" data-annot-form>
    <?= csrf_field() ?>
    <input type="hidden" name="data" value="">
    <input type="hidden" name="images" value="">
    <a href="<?= e(url($base)) ?>" class="btn btn-outline-secondary">กลับ</a>
    <button type="submit" class="btn btn-primary" data-annot-save disabled><i class="bi bi-save me-1"></i>บันทึกลงไฟล์ PDF</button>
  </form>
</div>
<?php if ($e = error_for('annotations')): ?><div class="alert alert-danger"><?= e($e) ?></div><?php endif; ?>

<div class="annot-toolbar card shadow-sm mb-2" role="toolbar" aria-label="เครื่องมือเขียนข้อเสนอแนะ">
  <div class="card-body py-2 d-flex flex-wrap align-items-center gap-2">
    <div class="btn-group btn-group-sm" role="group" aria-label="เครื่องมือ">
      <button type="button" class="btn btn-outline-primary active" data-annot-tool="pen" aria-pressed="true" title="ปากกา"><i class="bi bi-pen"></i><span class="d-none d-md-inline ms-1">ปากกา</span></button>
      <button type="button" class="btn btn-outline-primary" data-annot-tool="hl" aria-pressed="false" title="ไฮไลต์"><i class="bi bi-highlighter"></i><span class="d-none d-md-inline ms-1">ไฮไลต์</span></button>
      <button type="button" class="btn btn-outline-primary" data-annot-tool="text" aria-pressed="false" title="ข้อความ"><i class="bi bi-fonts"></i><span class="d-none d-md-inline ms-1">ข้อความ</span></button>
      <button type="button" class="btn btn-outline-primary" data-annot-tool="eraser" aria-pressed="false" title="ลบรายการ (แตะที่เส้นหรือข้อความ)"><i class="bi bi-eraser"></i><span class="d-none d-md-inline ms-1">ลบ</span></button>
      <button type="button" class="btn btn-outline-primary" data-annot-tool="hand" aria-pressed="false" title="เลื่อนดู (ไม่เขียน)"><i class="bi bi-hand-index"></i><span class="d-none d-md-inline ms-1">เลื่อนดู</span></button>
    </div>
    <div class="d-flex align-items-center gap-1" role="group" aria-label="สี">
      <?php foreach ($colors as $hex => $name): ?>
        <button type="button" class="annot-swatch<?= $hex === '#dc3545' ? ' active' : '' ?>" style="--swatch: <?= e($hex) ?>" data-annot-color="<?= e($hex) ?>" aria-label="สี<?= e($name) ?>" aria-pressed="<?= $hex === '#dc3545' ? 'true' : 'false' ?>"></button>
      <?php endforeach; ?>
    </div>
    <label class="visually-hidden" for="annot-size">ขนาด</label>
    <select id="annot-size" class="form-select form-select-sm w-auto" data-annot-size>
      <option value="1">เล็ก</option>
      <option value="2" selected>กลาง</option>
      <option value="3">ใหญ่</option>
    </select>
    <div class="btn-group btn-group-sm" role="group" aria-label="แก้ไข">
      <button type="button" class="btn btn-outline-secondary" data-annot-undo title="ย้อนกลับ" aria-label="ย้อนกลับ"><i class="bi bi-arrow-counterclockwise"></i></button>
      <button type="button" class="btn btn-outline-secondary" data-annot-clear title="ล้างหน้านี้" aria-label="ล้างหน้านี้"><i class="bi bi-trash3"></i></button>
    </div>
    <div class="d-flex align-items-center gap-1 ms-md-auto">
      <button type="button" class="btn btn-sm btn-outline-secondary" data-annot-prev aria-label="หน้าก่อนหน้า"><i class="bi bi-chevron-left"></i></button>
      <label class="visually-hidden" for="annot-page">หน้า</label>
      <input type="number" id="annot-page" class="form-control form-control-sm text-center" style="width: 4.5rem" min="1" value="1" data-annot-page>
      <span class="small text-nowrap">/ <span data-annot-count>-</span></span>
      <button type="button" class="btn btn-sm btn-outline-secondary" data-annot-next aria-label="หน้าถัดไป"><i class="bi bi-chevron-right"></i></button>
    </div>
  </div>
  <div class="card-footer py-1 small text-body-secondary" data-annot-status>กำลังโหลดไฟล์ PDF…</div>
</div>

<div class="annot-wrap" data-annot-wrap>
  <div class="annot-stage" data-annot-stage>
    <canvas data-annot-pdf aria-hidden="true"></canvas>
    <canvas class="annot-ink" data-annot-ink role="img" aria-label="พื้นที่เขียนข้อเสนอแนะบนหน้าเอกสาร"></canvas>
  </div>
</div>

<script type="application/json" id="annot-data"><?= $json([
    'pdf' => url($base . '/versions/' . (int) $version['id'] . '?inline=1'),
    'existing' => $existing !== null ? json_decode((string) $existing['data'], true) : null,
]) ?></script>
<script src="https://cdn.jsdelivr.net/npm/pdfjs-dist@3.11.174/build/pdf.min.js" defer></script>
<script src="<?= e(asset('js/research-annotate.js')) ?>" defer></script>
