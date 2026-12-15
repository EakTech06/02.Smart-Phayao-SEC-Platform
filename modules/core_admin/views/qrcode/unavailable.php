<?php
/** @var string $reason notfound | inactive */
$inactive = $reason === 'inactive';
?>
<div class="row justify-content-center">
  <div class="col-12 col-md-9 col-lg-6">
    <div class="card shadow-sm <?= $inactive ? 'border-warning' : 'border-danger' ?>">
      <div class="card-body text-center py-5">
        <i class="bi bi-<?= $inactive ? 'pause-circle text-warning' : 'qr-code-scan text-danger' ?> display-4" aria-hidden="true"></i>
        <h1 class="h5 mt-3"><?= $inactive ? 'QR Code นี้ถูกปิดใช้งานชั่วคราว' : 'ไม่พบ QR Code นี้ในระบบ' ?></h1>
        <p class="text-body-secondary mb-0">
          <?= $inactive
              ? 'ผู้ดูแล QR Code ปิดการใช้งานไว้ กรุณาติดต่อหน่วยงานที่ติด QR Code นี้'
              : 'QR Code อาจถูกลบไปแล้ว หรือรหัสไม่ถูกต้อง กรุณาตรวจสอบกับหน่วยงานที่ติด QR Code นี้' ?>
        </p>
        <div class="small text-body-secondary mt-3"><?= e(app_name()) ?></div>
      </div>
    </div>
  </div>
</div>
