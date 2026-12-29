<?php

use Modules\Budget\Services\ServiceReportLookup;

/** @var array $settings */

$base = ServiceReportLookup::BASE_URL;
$errs = errors();
$field = static fn (string $k): string => isset($errs[$k]) ? ' is-invalid' : '';
$msg = static fn (string $k): string => isset($errs[$k]) ? '<div class="invalid-feedback">' . e((string) $errs[$k][0]) . '</div>' : '';
?>
<nav aria-label="breadcrumb"><ol class="breadcrumb small mb-2">
  <li class="breadcrumb-item"><a href="<?= e(url($base)) ?>">รายงานผลการเข้ารับบริการ (ปว.)</a></li>
  <li class="breadcrumb-item active" aria-current="page">ตั้งค่า</li>
</ol></nav>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h1 class="h4 mb-0">ตั้งค่ารายงานผลการเข้ารับบริการ (ปว.)</h1>
  <a href="<?= e(url($base . '/settings/signing')) ?>" class="btn btn-outline-primary"><i class="bi bi-bounding-box me-1"></i>ตำแหน่งลายเซ็น</a>
</div>

<form method="post" action="<?= e(url($base . '/settings')) ?>" class="card shadow-sm">
  <?= csrf_field() ?><input type="hidden" name="_method" value="PUT">
  <div class="card-body row g-3">
    <div class="col-12 col-md-4">
      <label class="form-label fw-semibold" for="s-due">กำหนดส่ง: วันที่ของเดือนถัดไป</label>
      <input type="number" id="s-due" name="due_day" min="1" max="28" required class="form-control<?= $field('due_day') ?>" value="<?= e(old('due_day', (string) $settings['due_day'])) ?>">
      <?= $msg('due_day') ?>
      <div class="form-text">ใช้กับรอบที่สร้างหลังจากนี้ · รอบเดิมแก้กำหนดส่งได้ที่หน้ารอบ</div>
    </div>
    <div class="col-12 col-md-4">
      <label class="form-label fw-semibold" for="s-remind">แจ้งเตือนครูก่อนครบกำหนด (วัน)</label>
      <input type="text" id="s-remind" name="remind_days" required class="form-control<?= $field('remind_days') ?>" value="<?= e(old('remind_days', (string) $settings['remind_days'])) ?>">
      <?= $msg('remind_days') ?>
      <div class="form-text">คั่นด้วยจุลภาค เช่น 3, 1, 0 (0 = วันครบกำหนด)</div>
    </div>
    <div class="col-12 col-md-4">
      <label class="form-label fw-semibold" for="s-stale">แจ้งผู้ตรวจเมื่อค้างตรวจเกิน (วัน)</label>
      <input type="number" id="s-stale" name="review_stale_days" min="1" max="60" required class="form-control<?= $field('review_stale_days') ?>" value="<?= e(old('review_stale_days', (string) $settings['review_stale_days'])) ?>">
      <?= $msg('review_stale_days') ?>
    </div>
    <div class="col-12 col-md-4">
      <label class="form-label fw-semibold" for="s-mb">ขนาดไฟล์ PDF สูงสุด (MB)</label>
      <input type="number" id="s-mb" name="max_mb" min="1" max="20" required class="form-control<?= $field('max_mb') ?>" value="<?= e(old('max_mb', (string) $settings['max_mb'])) ?>">
      <?= $msg('max_mb') ?>
    </div>
    <div class="col-12 col-md-8 d-flex align-items-center">
      <div class="form-check form-switch">
        <input type="hidden" name="auto_generate" value="0">
        <input class="form-check-input" type="checkbox" role="switch" id="s-auto" name="auto_generate" value="1"<?= $settings['auto_generate'] ? ' checked' : '' ?>>
        <label class="form-check-label" for="s-auto">สร้างรอบรายงานของเดือนปัจจุบันอัตโนมัติ (พร้อมรายชื่อผู้รับผิดชอบ)</label>
      </div>
    </div>
    <div class="col-12">
      <label class="form-label fw-semibold" for="s-confirm">ข้อความยืนยันก่อนส่งรายงาน</label>
      <textarea id="s-confirm" name="confirm_text" rows="3" maxlength="500" required class="form-control<?= $field('confirm_text') ?>"><?= e(old('confirm_text', (string) $settings['confirm_text'])) ?></textarea>
      <?= $msg('confirm_text') ?>
    </div>
  </div>
  <div class="card-footer text-end"><button type="submit" class="btn btn-primary"><i class="bi bi-check2 me-1"></i>บันทึก</button></div>
</form>
