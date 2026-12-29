<?php

use Modules\Budget\Services\ServiceReportLookup;
use Modules\Budget\Services\ServiceReportReviewService as Review;

/** ผู้ตรวจลงนามลำดับ 2-4 พร้อมบันทึกผล "ผ่าน"
 * @var array $a
 * @var array $report
 * @var array $version
 * @var int $order
 * @var array<int, array> $signed ลายเซ็นของลำดับก่อนหน้า
 * @var array<int, array> $boxes
 * @var array $extras รูปแบบที่ประทับเพิ่มเติม (extrasForm)
 * @var string|null $problem
 * @var string|null $unsetHost ที่อยู่ที่จะติดไปกับ QR เมื่อยังไม่ได้ตั้ง app.url
 * @var string $signerName
 * @var string $signerPosition
 */
$base = ServiceReportLookup::BASE_URL;
$page = $base . '/assignments/' . (int) $a['id'];
$action = $base . '/reports/' . (int) $report['id'];
$step = $order - 1;
$st = Review::STEPS[$step];
$final = $order === 4;
$errs = errors();
$firstError = $errs !== [] ? (string) (array_values($errs)[0][0] ?? '') : '';
$disabled = $problem === null ? '' : ' disabled';
?>
<nav aria-label="breadcrumb"><ol class="breadcrumb small mb-2">
  <li class="breadcrumb-item"><a href="<?= e(url($base)) ?>">ข้อมูลการเข้ารับบริการ (ปว.)</a></li>
  <li class="breadcrumb-item"><a href="<?= e(url($page)) ?>"><?= e(ServiceReportLookup::monthLabel((string) $a['report_month']) . ' · ' . $a['room_name']) ?></a></li>
  <li class="breadcrumb-item active" aria-current="page">ตรวจและลงนาม</li>
</ol></nav>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div class="min-w-0">
    <h1 class="h4 mb-1"><?= $final ? 'อนุมัติและลงนาม' : 'ตรวจและลงนาม' ?>รายงาน เดือน<?= e(ServiceReportLookup::monthLabel((string) $a['report_month'])) ?></h1>
    <div class="small text-body-secondary text-break"><?= e($a['room_name'] . ' · ' . $a['teacher_name']) ?> · เวอร์ชัน <?= (int) $version['version_no'] ?></div>
  </div>
  <a href="<?= e(url($page)) ?>#review" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>กลับ / ส่งกลับแก้ไข</a>
</div>

<?php if ($firstError !== ''): ?><div class="alert alert-danger"><?= e($firstError) ?></div><?php endif; ?>
<?php if ($problem !== null): ?>
  <div class="alert alert-warning"><i class="bi bi-exclamation-triangle me-1"></i><?= e($problem) ?> <a href="<?= e(url('/profile#signature')) ?>" class="alert-link">ไปบันทึกลายเซ็น</a></div>
<?php endif; ?>
<?php if ($unsetHost !== null): ?>
  <div class="alert alert-warning"><i class="bi bi-qr-code me-1"></i>ยังไม่ได้ตั้งที่อยู่เว็บไซต์ของระบบ QR ในเอกสารจะชี้ไปที่ <strong><?= e($unsetHost) ?></strong> ถาวร และอาจสแกนจากเครื่องอื่นไม่ได้ กรุณาให้ผู้ดูแลตั้งค่า app.url ก่อนอนุมัติ</div>
<?php endif; ?>

<div class="row g-3 align-items-start">
  <div class="col-12 col-xl-8">
    <?= \Core\View::render('budget::service_reports/_sign_viewer', [
        'viewerFile' => url($base . '/signed/' . (int) $signed[$order - 1]['id'] . '?inline=1'), 'boxes' => $boxes,
        'editable' => [$order], 'signed' => array_keys($signed), 'previewOrder' => $order, 'extras' => $extras,
    ], null) ?>
  </div>
  <div class="col-12 col-xl-4">
    <div class="alert alert-info small">อ่านรายงานให้ครบทุกหน้าก่อนลงนาม คุณลงนามในกรอบที่ <?= $order ?> และย้ายได้เฉพาะกรอบนี้<?= $final ? ' เลขที่เอกสารและ QR จะอยู่มุมขวาล่างของหน้าสุดท้าย' : '' ?></div>
    <?= \Core\View::render('budget::service_reports/_sign_orders', ['editable' => [$order], 'signed' => $signed, 'boxesUrl' => null], null) ?>

    <form method="post" action="<?= e(url($action . '/review')) ?>" class="card shadow-sm border-primary mb-3" data-sign-form data-sign-busy="กำลังลงนามและบันทึกไฟล์…"
          data-confirm="<?= $final ? 'อนุมัติและลงนามรายงานฉบับนี้?' : 'ผ่านการตรวจและลงนามรายงานฉบับนี้?' ?>"
          data-confirm-text="<?= $final ? 'ระบบจะออกเลขที่เอกสารและ QR ตรวจสอบ หลังอนุมัติแล้วส่งกลับแก้ไขไม่ได้' : e('ขั้นถัดไป: ' . Review::STEPS[$step + 1]['label']) ?>"
          data-confirm-ok="<?= $final ? 'อนุมัติและลงนาม' : 'ผ่านและลงนาม' ?>" data-confirm-cancel="ตรวจสอบอีกครั้ง">
      <?= csrf_field() ?>
      <input type="hidden" name="boxes" value="">
      <input type="hidden" name="decision" value="passed">
      <input type="hidden" name="step" value="<?= $step ?>">
      <input type="hidden" name="cycle" value="<?= (int) $report['cycle_no'] ?>">
      <div class="card-header fw-semibold text-primary"><i class="bi bi-pen me-1"></i>ลงนามลำดับที่ <?= $order ?> · <?= e($st['label']) ?></div>
      <div class="card-body">
        <button type="button" class="btn btn-outline-primary w-100 mb-3" data-sign-preview data-url="<?= e(url($action . '/sign/preview')) ?>"<?= $disabled ?>><i class="bi bi-eye me-1"></i>ดูตัวอย่างหลังลงนาม</button>
        <div class="small text-body-secondary">ผู้ลงนาม</div>
        <div class="fw-semibold"><?= e($signerName) ?></div>
        <div class="small mb-3"><?= e($signerPosition) ?></div>
        <?= \Core\View::render('core_admin::profile/_signature_style_select', [], null) ?>
        <?= \Core\View::render('budget::service_reports/_sign_extras', ['extras' => $extras], null) ?>

        <div class="mb-3">
          <label class="form-label small fw-semibold" for="s-comment">ความคิดเห็น <span class="text-body-secondary fw-normal">(ไม่บังคับ)</span></label>
          <textarea id="s-comment" name="comment" rows="2" maxlength="2000" class="form-control<?= isset($errs['comment']) ? ' is-invalid' : '' ?>"><?= e(old('comment', '')) ?></textarea>
        </div>

        <label class="form-label small fw-semibold" for="s-password">รหัสผ่านเข้าระบบ <span class="text-danger">*</span></label>
        <input type="password" id="s-password" name="password" required autocomplete="current-password" class="form-control<?= isset($errs['password']) ? ' is-invalid' : '' ?>"<?= $disabled ?>>
        <div class="form-text">ใช้รหัส OTP 6 หลักแทนได้ หากเปิดใช้การยืนยันตัวตนสองขั้นตอน</div>
      </div>
      <div class="card-footer"><button type="submit" class="btn btn-<?= $final ? 'success' : 'primary' ?> w-100"<?= $disabled ?>><i class="bi bi-<?= $final ? 'patch-check' : 'check2-circle' ?> me-1"></i><?= e($st['pass_label']) ?></button></div>
    </form>
  </div>
</div>
