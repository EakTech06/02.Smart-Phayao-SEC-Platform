<?php

use Modules\Academic\Services\SigningLookup;
use Modules\Budget\Services\ServiceReportLookup;

/** รายการกรอบ 4 ลำดับ + ปุ่มบันทึกตำแหน่ง
 * @var string|null $boxesUrl null = ไม่มีปุ่มบันทึกตำแหน่งแยก
 * @var string $saveLabel
 * @var string $saveClass
 * @var list<int> $editable ลำดับที่ย้ายกรอบได้ (ไม่ระบุ = ทั้ง 4)
 * @var array<int, array> $signed ลายเซ็นที่ลงแล้ว (ลำดับ => แถว)
 */
$editable ??= array_keys(ServiceReportLookup::SIGN_ORDERS);
$signed ??= [];
?>
<div class="card shadow-sm mb-3">
  <div class="card-header fw-semibold"><i class="bi bi-bounding-box me-1"></i>กรอบลายเซ็น 4 ลำดับ</div>
  <ul class="list-group list-group-flush small">
    <?php foreach (ServiceReportLookup::SIGN_ORDERS as $o => $label): ?>
      <li class="list-group-item d-flex align-items-center gap-2" data-sign-order="<?= (int) $o ?>">
        <span class="sign-chip" style="--sign-color: <?= e(SigningLookup::COLORS[$o]) ?>"><?= (int) $o ?></span>
        <div class="flex-grow-1 min-w-0">
          <div class="fw-semibold"><?= e($label) ?></div>
          <div class="text-body-secondary">หน้า <span data-sign-order-page>-</span><?= isset($signed[$o]) ? ' · ลงนามแล้วโดย ' . e($signed[$o]['signer_name']) : '' ?></div>
        </div>
        <?php if (in_array($o, $editable, true)): ?><button type="button" class="btn btn-sm btn-outline-secondary text-nowrap" data-sign-here="<?= (int) $o ?>" title="ย้ายกรอบมาหน้าที่แสดงอยู่"><i class="bi bi-box-arrow-in-down" aria-hidden="true"></i><span class="visually-hidden">ย้ายกรอบลำดับที่ <?= (int) $o ?> มาหน้านี้</span></button><?php endif; ?>
        <button type="button" class="btn btn-sm btn-link text-nowrap px-1" data-sign-goto="<?= (int) $o ?>">ไปที่กรอบ</button>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php if ($boxesUrl !== null): ?>
  <form method="post" action="<?= e($boxesUrl) ?>" class="card-body border-top" data-sign-boxes-form>
    <?= csrf_field() ?>
    <input type="hidden" name="boxes" value="">
    <button type="submit" class="btn <?= e($saveClass) ?> w-100"><i class="bi bi-save me-1"></i><?= e($saveLabel) ?></button>
  </form>
  <?php endif; ?>
</div>
