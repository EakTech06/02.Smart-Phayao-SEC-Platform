<?php

use Modules\Budget\Services\ServiceReportLookup;
use Modules\Academic\Services\SigningLookup;

/**
 * ส่วนแสดง PDF + กรอบลายเซ็นที่ลากได้ (ใช้กับ sign-placement.js) ร่วมกันระหว่างหน้าผู้ดูแลและหน้าครู
 * @var string $viewerFile URL ของ PDF
 * @var array<int, array> $boxes
 * @var list<int> $editable ลำดับที่ลากได้ (ไม่ระบุ = ทั้ง 4) · $signed ลำดับที่ลงนามแล้ว · $previewOrder ลำดับที่เลื่อนไปหาเมื่อดูตัวอย่าง
 * @var array|null $extras กรอบเพิ่มเติมของผู้ลงนาม (null = หน้านี้ไม่มี)
 */
$extras ??= null;
$editable ??= array_keys(ServiceReportLookup::SIGN_ORDERS);
$signed ??= [];
$previewOrder ??= 1;
$json = static fn (mixed $v): string => (string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<div class="card shadow-sm">
  <div class="card-header d-flex flex-wrap align-items-center gap-2">
    <div class="btn-group btn-group-sm" role="group" aria-label="เลื่อนหน้า">
      <button type="button" class="btn btn-outline-secondary" data-sign-prev aria-label="หน้าก่อนหน้า"><i class="bi bi-chevron-left"></i></button>
      <button type="button" class="btn btn-outline-secondary" data-sign-next aria-label="หน้าถัดไป"><i class="bi bi-chevron-right"></i></button>
    </div>
    <label class="small d-flex align-items-center gap-1 mb-0">หน้า
      <input type="number" min="1" value="1" class="form-control form-control-sm" style="width: 5rem" data-sign-page-input aria-label="เลขหน้า">
      <span class="text-body-secondary">/ <span data-sign-page-count>-</span></span>
    </label>
    <span class="badge text-bg-warning d-none ms-auto" data-sign-preview-badge><i class="bi bi-eye me-1"></i>ตัวอย่างหลังลงนาม (ยังไม่บันทึก)</span>
    <button type="button" class="btn btn-sm btn-outline-secondary d-none" data-sign-preview-exit><i class="bi bi-x-lg me-1"></i>ปิดตัวอย่าง</button>
  </div>
  <div class="card-body bg-body-tertiary p-2 p-md-3">
    <div class="sign-stage mx-auto" data-sign-stage>
      <canvas data-sign-canvas></canvas>
      <div class="sign-layer" data-sign-layer></div>
      <div class="sign-loading text-center text-body-secondary py-5" data-sign-loading><span class="spinner-border spinner-border-sm me-2"></span>กำลังโหลดเอกสาร</div>
    </div>
  </div>
</div>
<script type="application/json" id="sign-data"><?= $json([
    'file' => $viewerFile,
    'boxes' => $boxes,
    'editable' => $editable,
    'signed' => $signed,
    'previewOrder' => $previewOrder,
    'colors' => SigningLookup::COLORS,
    'labels' => ServiceReportLookup::SIGN_ORDERS,
    'minW' => SigningLookup::MIN_W,
    'minH' => SigningLookup::MIN_H,
    'extras' => $extras === null ? null : $extras + ['minW' => ServiceReportLookup::EXTRA_MIN_W, 'minH' => ServiceReportLookup::EXTRA_MIN_H],
    'csrf' => csrf_token(),
]) ?></script>
<script src="https://cdn.jsdelivr.net/npm/pdfjs-dist@3.11.174/build/pdf.min.js" defer></script>
<script src="https://cdn.jsdelivr.net/npm/pdfjs-dist@3.11.174/build/pdf.worker.min.js" defer></script>
<script src="<?= e(asset('js/sign-placement.js')) ?>" defer></script>
