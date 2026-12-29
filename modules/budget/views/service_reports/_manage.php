<?php

use Modules\Budget\Services\ServiceReportLookup;
use Modules\Budget\Services\ServiceReportManageService as Manage;

/**
 * ผู้ดูแลระบบจัดการรายงานที่ครูส่ง (เรียกจาก report.php เมื่อมีสิทธิ์ manage_reports_all)
 * @var array|null $report
 * @var array $versions
 * @var array $deletedReports ฉบับที่ลบของงานนี้
 * @var array $errs
 * @var bool $openManage
 * @var int $maxMb
 */
$mb = ServiceReportLookup::BASE_URL . '/reports/';
$hidden = $report !== null ? csrf_field() . '<input type="hidden" name="state" value="' . e(Manage::stateToken($report)) . '">' : '';
$err = static fn (string $f): string => isset($errs[$f]) ? '<div class="invalid-feedback">' . e((string) $errs[$f][0]) . '</div>' : '';
$bad = static fn (string $f): string => isset($errs[$f]) ? ' is-invalid' : '';
$preparedOn = null;
foreach ($versions as $v) {
    if ($report !== null && (int) $v['id'] === (int) $report['current_file_id']) {
        $preparedOn = $v['prepared_on'];
    }
}
$recall = $report !== null && Manage::canReturn($report);
$attach = $report !== null && Manage::canAttach($report);
$open = $openManage || array_intersect(array_keys($errs), ['prepared_on', 'edit_reason', 'return_reason', 'delete_reason', 'state', 'restore']) !== [];
?>
<div class="card shadow-sm mb-3" id="manage">
  <div class="card-header d-flex justify-content-between align-items-center gap-2">
    <span class="fw-semibold"><i class="bi bi-shield-lock me-1"></i>จัดการรายงาน <span class="fw-normal text-muted small">(ผู้ดูแลระบบ)</span></span>
    <?php if ($report !== null): ?>
      <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#manage-body" aria-expanded="<?= $open ? 'true' : 'false' ?>" aria-controls="manage-body"><i class="bi bi-sliders me-1"></i>แก้ไข / ลบ</button>
    <?php endif; ?>
  </div>

  <?php if ($report !== null): ?>
    <div class="collapse<?= $open ? ' show' : '' ?>" id="manage-body">
      <div class="list-group list-group-flush">
        <?php if ($preparedOn !== null): ?>
          <form method="post" action="<?= e(url($mb . (int) $report['id'])) ?>" class="list-group-item">
            <?= $hidden ?><input type="hidden" name="_method" value="PUT">
            <div class="fw-semibold mb-2">แก้ไขวันที่จัดทำรายงาน</div>
            <div class="row g-2 align-items-end">
              <div class="col-12 col-md-4">
                <label class="form-label small" for="mg-date">วันที่จัดทำ</label>
                <input type="date" id="mg-date" name="prepared_on" required max="<?= e(date('Y-m-d')) ?>" value="<?= e(old('prepared_on', $preparedOn)) ?>" class="form-control<?= $bad('prepared_on') ?>"><?= $err('prepared_on') ?>
              </div>
              <div class="col-12 col-md">
                <label class="form-label small" for="mg-edit-reason">เหตุผล</label>
                <input type="text" id="mg-edit-reason" name="edit_reason" required maxlength="500" value="<?= e(old('edit_reason', '')) ?>" class="form-control<?= $bad('edit_reason') ?>"><?= $err('edit_reason') ?>
              </div>
              <div class="col-12 col-md-auto"><button type="submit" class="btn btn-outline-primary w-100"><i class="bi bi-check2 me-1"></i>บันทึก</button></div>
            </div>
            <div class="form-text">ไฟล์ PDF และลายเซ็นไม่เปลี่ยน</div>
          </form>
        <?php endif; ?>

        <?php if ($recall || $attach): ?>
          <form method="post" action="<?= e(url($mb . (int) $report['id'] . '/return')) ?>" enctype="multipart/form-data" class="list-group-item"
                data-confirm-variant="warning" data-confirm="<?= $recall ? 'ดึงรายงานกลับให้ครูแก้ไข?' : 'เปลี่ยนไฟล์รายงานแทนครู?' ?>"
                data-confirm-text="<?= $recall ? 'ลายเซ็นทั้งหมดของฉบับนี้จะถูกยกเลิก ครูต้องลงนามและส่งใหม่' : 'ครูต้องตรวจไฟล์ ลงนาม และส่งเอง' ?>" data-confirm-ok="<?= $recall ? 'ดึงกลับ' : 'เปลี่ยนไฟล์' ?>">
            <?= $hidden ?>
            <div class="fw-semibold mb-2"><?= $recall ? 'ดึงกลับให้ครูแก้ไข' : 'เปลี่ยนไฟล์รายงาน' ?></div>
            <label class="form-label small" for="mg-file">ไฟล์ PDF ที่ใช้แทน<?= $recall ? ' (ไม่บังคับ)' : '' ?> ยังไม่ลงลายมือชื่อ ไม่เกิน <?= (int) $maxMb ?> MB</label>
            <input type="file" id="mg-file" name="file" accept=".pdf,application/pdf"<?= $recall ? '' : ' required' ?> class="form-control mb-2">
            <label class="form-label small" for="mg-return-reason">เหตุผล (ครูเห็นข้อความนี้)</label>
            <textarea id="mg-return-reason" name="return_reason" rows="2" required maxlength="500" class="form-control<?= $bad('return_reason') ?>"><?= e(old('return_reason', '')) ?></textarea><?= $err('return_reason') ?>
            <div class="text-end mt-2"><button type="submit" class="btn btn-outline-warning"><i class="bi bi-arrow-return-left me-1"></i><?= $recall ? 'ดึงกลับให้แก้ไข' : 'เปลี่ยนไฟล์' ?></button></div>
          </form>
        <?php else: ?>
          <div class="list-group-item small text-muted">รายงานอนุมัติแล้ว จึงดึงกลับหรือเปลี่ยนไฟล์ไม่ได้ แต่ลบได้ด้านล่าง แล้วให้ครูส่งใหม่ (จะได้เลขที่เอกสารใหม่)</div>
        <?php endif; ?>

        <form method="post" action="<?= e(url($mb . (int) $report['id'])) ?>" class="list-group-item"
              data-confirm-variant="delete" data-confirm="ลบรายงานฉบับนี้?" data-confirm-ok="ลบรายงาน"
              data-confirm-text="รายงานจะหายจากรายการ<?= $report['doc_no'] !== null ? ' และ QR ของเอกสารจะแจ้งว่าไม่พบเอกสาร' : '' ?> กู้คืนได้ภายหลัง">
          <?= $hidden ?><input type="hidden" name="_method" value="DELETE">
          <div class="fw-semibold text-danger mb-2">ลบรายงาน</div>
          <label class="form-label small" for="mg-delete-reason">เหตุผล (ครูเห็นข้อความนี้)</label>
          <textarea id="mg-delete-reason" name="delete_reason" rows="2" required maxlength="500" class="form-control<?= $bad('delete_reason') ?>"><?= e(old('delete_reason', '')) ?></textarea><?= $err('delete_reason') ?>
          <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2">
            <span class="form-text mt-0">ไฟล์ ลายเซ็น และประวัติการอนุมัติยังเก็บไว้ครบ</span>
            <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash me-1"></i>ลบรายงาน</button>
          </div>
        </form>
      </div>
    </div>
  <?php endif; ?>

  <?php if ($deletedReports !== []): ?>
    <ul class="list-group list-group-flush small<?= $report !== null ? ' border-top' : '' ?>">
      <?php foreach ($deletedReports as $d): ?>
        <li class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div>
            <div class="fw-medium"><i class="bi bi-trash me-1"></i>ฉบับที่ลบ<?= $d['doc_no'] !== null ? ' ' . e($d['doc_no']) : '' ?></div>
            <div class="text-muted"><?= e(thai_date((string) $d['deleted_at'])) ?> · <?= e((string) ($d['deleted_by_name'] ?? '-')) ?> · <?= e((string) $d['delete_reason']) ?></div>
          </div>
          <?php if ((int) $d['has_new'] === 0): ?>
            <form method="post" action="<?= e(url($mb . (int) $d['id'] . '/restore')) ?>" data-confirm="กู้คืนรายงานฉบับนี้?"><?= csrf_field() ?>
              <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-counterclockwise me-1"></i>กู้คืน</button></form>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</div>
