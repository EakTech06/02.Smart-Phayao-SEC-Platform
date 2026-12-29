<?php

use Modules\Budget\Services\ServiceReportLookup;

/** @var array $a */
/** @var array $report */
/** @var array $draft */
/** @var array<int, array> $boxes */
/** @var array $extras รูปแบบที่ประทับเพิ่มเติม (extrasForm) */
/** @var string|null $problem */
/** @var string $signerName */
/** @var string $signerPosition */
/** @var string $confirmText */
/** @var bool $pastDue */

$base = ServiceReportLookup::BASE_URL;
$page = $base . '/assignments/' . (int) $a['id'];
$errs = errors();
$firstError = $errs !== [] ? (string) (array_values($errs)[0][0] ?? '') : '';
$disabled = $problem === null ? '' : ' disabled';
?>
<nav aria-label="breadcrumb"><ol class="breadcrumb small mb-2">
  <li class="breadcrumb-item"><a href="<?= e(url($base)) ?>">ข้อมูลการเข้ารับบริการ (ปว.)</a></li>
  <li class="breadcrumb-item"><a href="<?= e(url($page)) ?>"><?= e(ServiceReportLookup::monthLabel((string) $a['report_month']) . ' · ' . $a['room_name']) ?></a></li>
  <li class="breadcrumb-item active" aria-current="page">ลงนามและส่ง</li>
</ol></nav>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div class="min-w-0">
    <h1 class="h4 mb-1">ลงนามและส่งรายงาน เดือน<?= e(ServiceReportLookup::monthLabel((string) $a['report_month'])) ?></h1>
    <div class="small text-body-secondary text-break"><?= e($a['room_name']) ?> · <?= e($draft['original_name']) ?> (เวอร์ชัน <?= (int) $draft['version_no'] ?>)</div>
  </div>
  <a href="<?= e(url($page)) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>กลับ / เปลี่ยนไฟล์</a>
</div>

<?php if ($firstError !== ''): ?><div class="alert alert-danger"><?= e($firstError) ?></div><?php endif; ?>
<?php if ($problem !== null): ?>
  <div class="alert alert-warning"><i class="bi bi-exclamation-triangle me-1"></i><?= e($problem) ?> <a href="<?= e(url('/profile#signature')) ?>" class="alert-link">ไปบันทึกลายเซ็น</a></div>
<?php endif; ?>
<?php if ($pastDue && $report['first_submitted_at'] === null): ?><div class="alert alert-warning py-2">เลยกำหนดส่งแล้ว ยังส่งได้ แต่ระบบจะบันทึกว่าส่งล่าช้า</div><?php endif; ?>

<div class="row g-3 align-items-start">
  <div class="col-12 col-xl-8">
    <?= \Core\View::render('budget::service_reports/_sign_viewer', ['viewerFile' => url($base . '/files/' . (int) $draft['id'] . '?inline=1'), 'boxes' => $boxes, 'extras' => $extras], null) ?>
  </div>
  <div class="col-12 col-xl-4">
    <div class="alert alert-info small">ตรวจว่ากรอบทั้ง 4 ตรงกับช่องลงชื่อ ลากเพื่อย้ายได้ คุณลงนามในกรอบที่ 1 ส่วนกรอบที่ 2–4 เป็นของผู้ตรวจ</div>
    <?= \Core\View::render('budget::service_reports/_sign_orders', ['boxesUrl' => url($page . '/sign/boxes'), 'saveLabel' => 'บันทึกตำแหน่งไว้ก่อน', 'saveClass' => 'btn-outline-secondary'], null) ?>

    <form method="post" action="<?= e(url($page . '/submit')) ?>" class="card shadow-sm border-primary mb-3" data-sign-form data-sign-busy="กำลังลงนามและบันทึกไฟล์…"
          data-confirm="ลงนามและส่งรายงานฉบับนี้?" data-confirm-text="ส่งแล้วแก้ไขไฟล์ไม่ได้ จนกว่าผู้ตรวจจะส่งกลับแก้ไข" data-confirm-ok="ลงนามและส่ง" data-confirm-cancel="ตรวจสอบอีกครั้ง">
      <?= csrf_field() ?>
      <input type="hidden" name="boxes" value="">
      <div class="card-header fw-semibold text-primary"><i class="bi bi-pen me-1"></i>ลงนามลำดับที่ 1 และส่งรายงาน</div>
      <div class="card-body">
        <button type="button" class="btn btn-outline-primary w-100 mb-3" data-sign-preview data-url="<?= e(url($page . '/sign/preview')) ?>"<?= $disabled ?>><i class="bi bi-eye me-1"></i>ดูตัวอย่างหลังลงนาม</button>
        <div class="small text-body-secondary">ผู้ลงนาม</div>
        <div class="fw-semibold"><?= e($signerName) ?></div>
        <div class="small mb-3"><?= e($signerPosition) ?></div>
        <?= \Core\View::render('core_admin::profile/_signature_style_select', [], null) ?>
        <?= \Core\View::render('budget::service_reports/_sign_extras', ['extras' => $extras], null) ?>

        <div class="mb-3">
        <label class="form-label small fw-semibold" for="s-date">วันที่จัดทำรายงาน <span class="text-danger">*</span></label>
        <input type="date" id="s-date" name="prepared_on" required max="<?= e(date('Y-m-d')) ?>" class="form-control<?= isset($errs['prepared_on']) ? ' is-invalid' : '' ?>" value="<?= e(old('prepared_on', date('Y-m-d'))) ?>">
        </div>

        <div class="form-check mb-3">
          <input class="form-check-input<?= isset($errs['confirm']) ? ' is-invalid' : '' ?>" type="checkbox" name="confirm" value="1" id="s-confirm" required<?= old('confirm', '') === '1' ? ' checked' : '' ?>>
          <label class="form-check-label small" for="s-confirm"><?= e($confirmText) ?></label>
        </div>

        <label class="form-label small fw-semibold" for="s-password">รหัสผ่านเข้าระบบ <span class="text-danger">*</span></label>
        <input type="password" id="s-password" name="password" required autocomplete="current-password" class="form-control<?= isset($errs['password']) ? ' is-invalid' : '' ?>"<?= $disabled ?>>
        <div class="form-text">ใช้รหัส OTP 6 หลักแทนได้ หากเปิดใช้การยืนยันตัวตนสองขั้นตอน</div>
      </div>
      <div class="card-footer"><button type="submit" class="btn btn-primary w-100"<?= $disabled ?>><i class="bi bi-send me-1"></i>ลงนามและส่งรายงาน</button></div>
    </form>
  </div>
</div>
