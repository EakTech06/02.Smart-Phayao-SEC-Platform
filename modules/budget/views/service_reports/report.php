<?php

use Modules\Budget\Services\ServiceReportLookup;
use Modules\Budget\Services\ServiceReportReviewService as Review;
use Modules\Budget\Services\ServiceReportSigningService as Signing;
use Modules\CoreAdmin\Services\FileService;

/** @var array $a */
/** @var array|null $report */
/** @var array $versions */
/** @var array|null $draft */
/** @var string $status */
/** @var string|null $blockReason */
/** @var bool $isOwner */
/** @var bool $pastDue */
/** @var array<int, array<int, array>> $signatures ลายเซ็นที่มีผล: report_file_id => ลำดับ => แถว */
/** @var int $maxMb */
/** @var bool $canSeePeriod */
/** @var bool $canReview */
/** @var string|null $signProblem เหตุที่ผู้ตรวจลงนามต่อไม่ได้ ต้องส่งกลับ */
/** @var array $revokedSigns ลายเซ็นที่ถูกยกเลิก */
/** @var string|null $ownNotice */
/** @var array $history */
/** @var array|null $lastReturn */
/** @var array $holders */
/** @var bool $canManageReports */
/** @var bool $openManage เปิดการ์ดจัดการทันที (มาจากปุ่มในรายการของรอบ) */
/** @var array $deletedReports ฉบับที่ลบของงานนี้ (เฉพาะผู้ดูแล) */
/** @var array $reminders ประวัติการแจ้งเตือน (เฉพาะผู้ดูแล) */

$base = ServiceReportLookup::BASE_URL;
$aid = (int) $a['id'];
$monthLabel = ServiceReportLookup::monthLabel((string) $a['report_month']);
$errs = errors();
$firstError = $errs !== [] ? (string) (array_values($errs)[0][0] ?? '') : '';
$canEdit = $blockReason === null;
$stateLabels = [
    'draft' => ['ร่าง (ยังไม่ส่ง)', 'light'], 'discarded' => ['ร่างที่ถูกแทนที่', 'secondary'], 'submitted' => ['ฉบับที่ส่งตรวจ', 'primary'],
    'returned' => ['ถูกส่งกลับแก้ไข', 'warning'], 'superseded' => ['ฉบับก่อนหน้า', 'secondary'], 'approved' => ['ฉบับที่อนุมัติ', 'success'],
];
$currentSigns = $report !== null ? ($signatures[(int) $report['current_file_id']] ?? []) : []; // ลายเซ็นของฉบับที่ส่งตรวจ
$latestSign = $currentSigns !== [] ? end($currentSigns) : null;
$signedUrl = static fn (int $id, bool $inline = false): string => url($base . '/signed/' . $id . ($inline ? '?inline=1' : ''));
$fileUrl = static fn (int $id, bool $inline = false): string => url($base . '/files/' . $id . ($inline ? '?inline=1' : ''));
?>
<nav aria-label="breadcrumb"><ol class="breadcrumb small mb-2">
  <li class="breadcrumb-item"><a href="<?= e(url($base)) ?>">ข้อมูลการเข้ารับบริการ (ปว.)</a></li>
  <?php if ($canSeePeriod): ?><li class="breadcrumb-item"><a href="<?= e(url($base . '/periods/' . (int) $a['period_id'])) ?>"><?= e($monthLabel) ?></a></li><?php endif; ?>
  <li class="breadcrumb-item active" aria-current="page"><?= e($a['room_name']) ?></li>
</ol></nav>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div>
    <h1 class="h4 mb-1">รายงานผลการเข้ารับบริการ เดือน<?= e($monthLabel) ?></h1>
    <div><?= ServiceReportLookup::statusBadge($status) ?>
      <?php if ((int) ($report['is_late'] ?? 0) === 1): ?><span class="badge text-bg-danger">ส่งล่าช้า <?= (int) $report['late_days'] ?> วัน</span><?php endif; ?>
      <?php if ($report !== null && (int) $report['cycle_no'] > 1): ?><span class="badge text-bg-secondary">ส่งครั้งที่ <?= (int) $report['cycle_no'] ?></span><?php endif; ?>
    </div>
  </div>
</div>

<?php if ($firstError !== ''): ?><div class="alert alert-danger"><?= e($firstError) ?></div><?php endif; ?>

<div class="row g-3 mb-3 align-items-start">
  <div class="col-12 col-lg-4">
    <div class="card shadow-sm sr-info-card">
      <div class="card-header fw-semibold"><i class="bi bi-info-circle me-1"></i>ข้อมูลงานที่มอบหมาย</div>
      <?php
      $info = [
          ['person', 'ครูผู้รับผิดชอบ', e($a['teacher_name']) . ($a['teacher_position'] ? '<div class="text-muted">' . e($a['teacher_position']) . '</div>' : '')],
          ['door-open', 'ห้องบริการ', e($a['room_name'])],
          ['geo-alt', 'ลักษณะการรับบริการ', e($a['type_name'] ?? '-')],
          ['people', 'นักเรียน', (int) $a['student_count'] . ' คน'],
          ['calendar-event', 'กำหนดส่ง', e(thai_date((string) $a['due_date'], false, true)) . ($pastDue ? ' <span class="badge bg-danger-subtle text-danger-emphasis">เลยกำหนดแล้ว</span>' : '')],
      ];
      if ($report !== null && $report['first_submitted_at'] !== null) {
          $info[] = ['send', 'ส่งครั้งแรก', e(thai_date((string) $report['first_submitted_at']))];
          $info[] = ['send-check', 'ส่งล่าสุด', e(thai_date((string) $report['last_submitted_at']))];
      }
      ?>
      <ul class="list-group list-group-flush small">
        <?php foreach ($info as [$icon, $label, $html]): ?>
          <li class="list-group-item d-flex gap-2">
            <i class="bi bi-<?= e($icon) ?> text-primary mt-1" aria-hidden="true"></i>
            <div class="flex-grow-1 d-sm-flex d-lg-block gap-2">
              <div class="text-muted sr-info-label"><?= e($label) ?></div>
              <div class="fw-medium"><?= $html ?></div>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>

  <div class="col-12 col-lg-8" id="submit">
    <?php if ($isOwner && $blockReason !== null && !in_array($report['status'] ?? '', ServiceReportLookup::SENT_STATUSES, true)): ?>
      <div class="alert alert-secondary"><?= e($blockReason) ?></div>
    <?php elseif ($report !== null && in_array($report['status'], ServiceReportLookup::SENT_STATUSES, true)): ?>
      <div class="alert alert-<?= $report['status'] === 'approved' ? 'success' : 'info' ?>">
        <?php if ($report['status'] === 'approved'): ?>
          <i class="bi bi-patch-check me-1"></i>รายงานได้รับอนุมัติแล้ว เมื่อ <?= e(thai_date((string) $report['approved_at'])) ?>
          <?php if ($report['doc_no'] !== null): ?>
            <div class="mt-1">เลขที่เอกสาร <strong><?= e($report['doc_no']) ?></strong></div>
            <div class="d-flex flex-wrap gap-2 mt-2">
              <?php if ($latestSign !== null): ?><a href="<?= e($signedUrl((int) $latestSign['id'])) ?>" class="btn btn-sm btn-success"><i class="bi bi-download me-1"></i>ดาวน์โหลดฉบับลงนามครบ</a><?php endif; ?>
              <a href="<?= e(url(Signing::VERIFY_PATH . $report['verify_token'])) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success"><i class="bi bi-qr-code me-1"></i>หน้าตรวจสอบเอกสาร</a>
            </div>
          <?php endif; ?>
        <?php else: ?>
          <?php $cur = Review::STEPS[(int) $report['current_step']] ?? null; ?>
          ส่งรายงานแล้ว อยู่ระหว่าง<strong><?= e($cur['label'] ?? 'การตรวจสอบ') ?></strong> · ไฟล์ที่ส่งแล้วแก้ไขไม่ได้
          <?php if ($holders !== []): ?><div class="small mt-1">ผู้ตรวจลำดับนี้: <?= e(implode(', ', array_column($holders, 'name'))) ?></div><?php endif; ?>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if ($ownNotice !== null): ?><div class="alert alert-secondary small"><?= e($ownNotice) ?></div><?php endif; ?>

    <?php if ($canReview): ?>
      <?php $step = (int) $report['current_step']; $st = Review::STEPS[$step]; ?>
      <form method="post" action="<?= e(url($base . '/reports/' . (int) $report['id'] . '/review')) ?>" class="card shadow-sm border-primary mb-3" id="review" data-confirm="ส่งรายงานกลับให้ครูแก้ไข?" data-confirm-text="ลายเซ็นทั้งหมดของฉบับนี้จะถูกยกเลิก ครูต้องลงนามและส่งใหม่" data-confirm-ok="ส่งกลับแก้ไข">
        <?= csrf_field() ?>
        <input type="hidden" name="step" value="<?= $step ?>">
        <input type="hidden" name="cycle" value="<?= (int) $report['cycle_no'] ?>">
        <div class="card-header fw-semibold text-primary"><i class="bi bi-clipboard-check me-1"></i><?= e($st['label']) ?> <span class="fw-normal text-muted small">(<?= e($st['holder']) ?>)</span></div>
        <div class="card-body">
          <p class="small mb-2">ตรวจไฟล์ฉบับที่ส่ง (เวอร์ชัน <?= (int) $report['current_version'] ?>) แล้วลงนาม หรือส่งกลับแก้ไข
            <a href="<?= e($latestSign !== null ? $signedUrl((int) $latestSign['id'], true) : $fileUrl((int) $report['current_file_id'], true)) ?>" target="_blank" rel="noopener"><?= $latestSign !== null ? 'เปิดฉบับที่ลงนามแล้ว' : 'เปิดไฟล์' ?></a></p>
          <?php if ($signProblem !== null): ?>
            <div class="alert alert-warning small"><i class="bi bi-exclamation-triangle me-1"></i><?= e($signProblem) ?></div>
          <?php else: ?>
            <a href="<?= e(url($base . '/reports/' . (int) $report['id'] . '/sign')) ?>" class="btn btn-<?= $step === 3 ? 'success' : 'primary' ?> w-100 mb-3"><i class="bi bi-pen me-1"></i><?= $step === 3 ? 'ตรวจเอกสารและลงนามอนุมัติ' : 'ตรวจเอกสารและลงนาม' ?></a>
          <?php endif; ?>
          <label class="form-label small fw-semibold" for="rv-comment">หากต้องแก้ไข ระบุเหตุผล/สิ่งที่ต้องแก้ไข</label>
          <textarea id="rv-comment" name="comment" rows="3" maxlength="2000" required class="form-control<?= isset($errs['comment']) ? ' is-invalid' : '' ?>"><?= e(old('comment', '')) ?></textarea>
          <?php if (isset($errs['comment'])): ?><div class="invalid-feedback"><?= e((string) $errs['comment'][0]) ?></div><?php endif; ?>
        </div>
        <div class="card-footer d-flex flex-wrap justify-content-end gap-2">
          <button type="submit" name="decision" value="returned" class="btn btn-outline-warning"><i class="bi bi-arrow-return-left me-1"></i>ส่งกลับแก้ไข</button>
        </div>
      </form>
    <?php endif; ?>

    <?php if ($lastReturn !== null && ($isOwner || !$canEdit)): ?>
      <div class="alert alert-warning">
        <div class="fw-semibold"><i class="bi bi-arrow-return-left me-1"></i>ส่งกลับแก้ไขโดย <?= e($lastReturn['reviewer_name']) ?> (<?= e(Review::STEPS[(int) $lastReturn['step']]['label']) ?>) · <?= e(thai_date((string) $lastReturn['created_at'])) ?></div>
        <div class="mt-1" style="white-space: pre-line"><?= e((string) $lastReturn['comment']) ?></div>
      </div>
    <?php endif; ?>

    <?php if ($canEdit): ?>
      <?php if (($report['status'] ?? '') === 'revision_required'): ?>
        <div class="alert alert-light border small">อัปโหลดไฟล์ฉบับแก้ไขใหม่ ลงนาม แล้วส่งอีกครั้ง ระบบจะเริ่มตรวจและลงนามใหม่ตั้งแต่ต้น และเก็บไฟล์เดิมไว้</div>
      <?php elseif ($pastDue): ?>
        <div class="alert alert-warning py-2">เลยกำหนดส่งแล้ว ยังส่งได้ แต่ระบบจะบันทึกว่าส่งล่าช้า</div>
      <?php endif; ?>

      <form method="post" action="<?= e(url($base . '/assignments/' . $aid . '/upload')) ?>" enctype="multipart/form-data" class="card shadow-sm mb-3"
            data-upload-progress data-max-bytes="<?= $maxMb * 1024 * 1024 ?>">
        <?= csrf_field() ?>
        <div class="card-header fw-semibold"><i class="bi bi-cloud-arrow-up me-1"></i>ขั้นที่ 1 อัปโหลดรายงาน PDF<?= $draft !== null ? ' (แทนร่างเดิม)' : '' ?></div>
        <div class="card-body">
          <label class="form-label small" for="r-file">ไฟล์ PDF จากระบบ SET ที่ยังไม่ได้ลงลายมือชื่อ ขนาดไม่เกิน <?= (int) $maxMb ?> MB</label>
          <input type="file" id="r-file" name="file" accept=".pdf,application/pdf" required class="form-control<?= isset($errs['file']) ? ' is-invalid' : '' ?>">
          <?php if (isset($errs['file'])): ?><div class="invalid-feedback"><?= e((string) $errs['file'][0]) ?></div><?php endif; ?>
          <ul class="small text-muted mt-2 mb-0">
            <li>ไม่ต้องพิมพ์มาเซ็นหรือสแกน ระบบจะประทับลายเซ็นจากโปรไฟล์ของคุณในขั้นถัดไป</li>
            <li>ต้องเป็นรายงานฉบับสมบูรณ์ของเดือนนี้</li>
          </ul>
          <div class="w-100" data-upload-progress-anchor></div>
        </div>
        <div class="card-footer text-end"><button type="submit" class="btn btn-outline-primary"><i class="bi bi-upload me-1"></i>อัปโหลดและไปลงนาม</button></div>
      </form>

      <?php if ($draft !== null): ?>
        <div class="card shadow-sm border-primary mb-3">
          <div class="card-header fw-semibold text-primary"><i class="bi bi-pen me-1"></i>ขั้นที่ 2 ลงนามและส่งรายงาน</div>
          <div class="card-body">
            <div class="fw-medium text-break"><i class="bi bi-file-earmark-pdf text-danger me-1"></i><?= e($draft['original_name']) ?></div>
            <div class="small text-muted">เวอร์ชัน <?= (int) $draft['version_no'] ?> · <?= e(FileService::humanSize((int) $draft['size_bytes'])) ?> · อัปโหลด <?= e(thai_date((string) $draft['uploaded_at'])) ?></div>
          </div>
          <div class="card-footer text-end"><a href="<?= e(url($base . '/assignments/' . $aid . '/sign')) ?>" class="btn btn-primary"><i class="bi bi-pen me-1"></i>ตรวจตำแหน่งลายเซ็นและส่ง</a></div>
        </div>
      <?php endif; ?>
    <?php endif; ?>

    <?php if ($report !== null && in_array($report['status'], ServiceReportLookup::SENT_STATUSES, true)): ?>
      <div class="card shadow-sm mb-3">
        <div class="card-header fw-semibold"><i class="bi bi-pen me-1"></i>การลงนามอิเล็กทรอนิกส์</div>
        <?php if ($currentSigns === []): ?>
          <div class="card-body small text-muted">รายงานฉบับนี้ส่งก่อนเปิดใช้การลงนามอิเล็กทรอนิกส์</div>
        <?php else: ?>
          <ul class="list-group list-group-flush small">
            <?php foreach (ServiceReportLookup::SIGN_ORDERS as $o => $label): ?>
              <?php $sg = $currentSigns[$o] ?? null; ?>
              <li class="list-group-item d-flex flex-wrap align-items-center gap-2">
                <i class="bi bi-<?= $sg !== null ? 'check-circle-fill text-success' : 'circle text-secondary' ?>" aria-hidden="true"></i>
                <div class="flex-grow-1">
                  <div class="fw-medium"><?= (int) $o ?>. <?= e($label) ?></div>
                  <div class="text-muted"><?= $sg !== null ? e($sg['signer_name']) . ' · ' . e(thai_date((string) $sg['signed_at'])) : 'ยังไม่ลงนาม' ?></div>
                </div>
                <?php if ($sg !== null): ?>
                  <div class="text-nowrap">
                    <a href="<?= e($signedUrl((int) $sg['id'], true)) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary"><i class="bi bi-eye me-1"></i>เปิดฉบับลงนาม</a>
                    <a href="<?= e($signedUrl((int) $sg['id'])) ?>" class="btn btn-sm btn-outline-primary" title="ดาวน์โหลด" aria-label="ดาวน์โหลดฉบับลงนาม"><i class="bi bi-download"></i></a>
                  </div>
                <?php endif; ?>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php if ($canManageReports && ($report !== null || $deletedReports !== [])): ?>
  <?php require __DIR__ . '/_manage.php'; ?>
<?php endif; ?>

<?php if ($history !== []): ?>
  <div class="card shadow-sm mb-3">
    <div class="card-header fw-semibold"><i class="bi bi-list-check me-1"></i>ประวัติการตรวจสอบ</div>
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead class="table-light"><tr><th>เวลา</th><th>ส่งครั้งที่</th><th>ลำดับ</th><th>ผู้ตรวจ</th><th>ผล</th><th>ความคิดเห็น</th></tr></thead>
        <tbody>
          <?php foreach ($history as $h): ?>
            <?php [$al, $ac, $ai] = Review::ACTIONS[$h['action']]; ?>
            <tr class="<?= $h['action'] === 'opened' ? 'text-muted' : '' ?>">
              <td class="small text-nowrap"><?= e(thai_date((string) $h['created_at'])) ?></td>
              <td class="small"><?= (int) $h['cycle_no'] ?> <span class="text-muted">(v<?= (int) $h['version_no'] ?>)</span></td>
              <td class="small"><?= e(Review::STEPS[(int) $h['step']]['label']) ?></td>
              <td class="small"><?= e($h['reviewer_name']) ?><?= (int) $h['via_delegation'] === 1 ? ' <span class="badge text-bg-light text-dark border">ปฏิบัติแทน</span>' : '' ?></td>
              <td><span class="badge text-bg-<?= e($ac) ?><?= $ac === 'warning' ? ' text-dark' : '' ?>"><i class="bi bi-<?= e($ai) ?> me-1"></i><?= e((int) $h['step'] === 3 && $h['action'] === 'passed' ? 'อนุมัติ' : $al) ?></span></td>
              <td class="small" style="white-space: pre-line"><?= e((string) ($h['comment'] ?? '')) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<div class="card shadow-sm mb-3">
  <div class="card-header fw-semibold"><i class="bi bi-files me-1"></i>ประวัติไฟล์ต้นฉบับทุกเวอร์ชัน</div>
  <?php if ($versions === []): ?>
    <div class="card-body text-muted small">ยังไม่มีไฟล์</div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead class="table-light"><tr><th>เวอร์ชัน</th><th>สถานะ</th><th>ไฟล์</th><th>อัปโหลด</th><th>ส่ง</th><th>ผู้จัดทำ / วันที่จัดทำ</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($versions as $v): ?>
            <?php
            [$sl, $sc] = $stateLabels[$v['state']] ?? [$v['state'], 'secondary'];
            $hidden = in_array($v['state'], ['draft', 'discarded'], true) && !$isOwner && !ServiceReportLookup::canManageAssignments() && !$canManageReports;
            ?>
            <tr>
              <td>v<?= (int) $v['version_no'] ?><?= $v['cycle_no'] !== null ? '<br><span class="small text-muted">ส่งครั้งที่ ' . (int) $v['cycle_no'] . '</span>' : '' ?></td>
              <td><span class="badge text-bg-<?= e($sc) ?><?= in_array($sc, ['light', 'warning'], true) ? ' text-dark' : '' ?>"><?= e($sl) ?></span></td>
              <td class="small"><?= e($v['original_name']) ?><br><span class="text-muted"><?= e(FileService::humanSize((int) $v['size_bytes'])) ?></span></td>
              <td class="small"><?= e(thai_date((string) $v['uploaded_at'])) ?></td>
              <td class="small"><?= $v['submitted_at'] ? e(thai_date((string) $v['submitted_at'])) : '-' ?></td>
              <td class="small"><?= $v['signer_name'] ? e($v['signer_name']) . '<br><span class="text-muted">' . e((string) $v['signer_position']) . ' · ' . e(thai_date((string) $v['prepared_on'], false)) . '</span>' : '-' ?></td>
              <td class="text-end text-nowrap">
                <?php if (!$hidden): ?>
                  <a href="<?= e($fileUrl((int) $v['id'], true)) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary" title="เปิดดู"><i class="bi bi-eye"></i></a>
                  <a href="<?= e($fileUrl((int) $v['id'])) ?>" class="btn btn-sm btn-outline-primary" title="ดาวน์โหลด"><i class="bi bi-download"></i></a>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php if ($revokedSigns !== []): ?>
  <div class="card shadow-sm mb-3">
    <div class="card-header fw-semibold"><i class="bi bi-slash-circle me-1"></i>ลายเซ็นที่ถูกยกเลิก</div>
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead class="table-light"><tr><th>ลำดับ</th><th>ผู้ลงนาม</th><th>ลงนามเมื่อ</th><th>ยกเลิกเมื่อ</th><th>เหตุผล</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($revokedSigns as $s): ?>
            <tr>
              <td class="small"><?= (int) $s['sign_order'] ?> <span class="text-muted">(v<?= (int) $s['version_no'] ?>)</span></td>
              <td class="small"><?= e($s['signer_name']) ?><br><span class="text-muted"><?= e($s['signer_position']) ?></span></td>
              <td class="small text-nowrap"><?= e(thai_date((string) $s['signed_at'])) ?></td>
              <td class="small text-nowrap"><?= e(thai_date((string) $s['revoked_at'])) ?></td>
              <td class="small" style="white-space: pre-line"><?= e((string) $s['revoke_reason']) ?></td>
              <td class="text-end"><a href="<?= e($signedUrl((int) $s['id'], true)) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary" title="เปิดดู" aria-label="เปิดฉบับที่ถูกยกเลิก"><i class="bi bi-eye"></i></a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<?php if ($reminders !== []): ?>
  <div class="card shadow-sm mb-3">
    <div class="card-header fw-semibold"><i class="bi bi-bell me-1"></i>ประวัติการแจ้งเตือน <span class="fw-normal text-muted small">(ผู้ดูแลเห็นเท่านั้น)</span></div>
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead class="table-light"><tr><th>เวลา</th><th>เรื่อง</th><th>ผู้รับ</th><th>ช่องทาง</th></tr></thead>
        <tbody>
          <?php foreach ($reminders as $m): ?>
            <tr>
              <td class="small text-nowrap"><?= e(thai_date((string) $m['sent_at'])) ?></td>
              <td class="small"><?= e(\Modules\Budget\Services\ServiceReportNotifier::alertLabel((string) $m['alert_key'])) ?></td>
              <td class="small"><?= e($m['recipient_name']) ?></td>
              <td class="small"><?= $m['channels'] === 'app+email' ? 'กระดิ่ง + อีเมล' : 'กระดิ่ง' ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<script src="<?= e(asset('js/upload-progress.js')) ?>" defer></script>
