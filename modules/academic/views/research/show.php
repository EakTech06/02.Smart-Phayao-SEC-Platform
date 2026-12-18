<?php

use Modules\Academic\Services\ResearchLookup;

/** @var array $work */
/** @var bool $isOwner */
/** @var bool $canReview ตรวจงานนี้ได้ (หัวหน้างานวิจัยฯ หรือผู้ตรวจที่ได้รับมอบหมาย) */
/** @var bool $canAssign */
/** @var bool $canDelete ผู้จัดทำ หรือผู้ดูแลระบบ */
/** @var list<array{id: int, name: string, is_head: bool}> $reviewers */
/** @var bool $canAnnotate */
/** @var array $annotations */
/** @var array $versions */
/** @var array $logs */
/** @var array $threads */
/** @var array|null $round */

$id = (int) $work['id'];
$base = '/academic/research/works/' . $id;
$status = (string) $work['status'];
$phase = (int) $work['phase'];
$editable = $isOwner && in_array($status, ResearchLookup::OWNER_EDITABLE, true);
$reviewOptions = [];
if ($canReview) {
    foreach (ResearchLookup::REVIEW_TRANSITIONS as $to => $from) {
        if (in_array($status, $from, true)) {
            $reviewOptions[$to] = ResearchLookup::reviewLabel($to, $phase);
        }
    }
}
$maxMb = (int) (ResearchLookup::MAX_BYTES / 1024 / 1024);
$canComment = $status !== 'draft' && ($canReview || ($isOwner && $threads !== []));
$size = static fn (int $b): string => $b >= 1048576 ? number_format($b / 1048576, 1) . ' MB' : number_format(max(1, (int) round($b / 1024))) . ' KB';
$latest = $versions[0] ?? null;

// ส่งได้หรือยัง (logs เรียงล่าสุดก่อน): ร่าง / ส่งกลับแก้ไขและมีไฟล์ใหม่กว่า / โครงร่างผ่านและมีไฟล์ฉบับสมบูรณ์
$revisionAt = 0;
foreach ($logs as $l) {
    if ($l['to_status'] === 'revision' && $l['from_status'] !== 'revision') {
        $revisionAt = (int) $l['version_no'];
        break;
    }
}
$latestPdf = $latest !== null && $latest['mime_type'] === 'application/pdf';
$submitLabel = null;
if ($isOwner && $latestPdf) {
    $submitLabel = match (true) {
        $status === 'draft' => 'ส่งโครงร่าง (รอบที่ 1)',
        $status === 'revision' && (int) $work['current_version'] > $revisionAt => 'ส่งฉบับแก้ไข',
        $status === 'outline_passed' && (int) $latest['phase'] === 2 => 'ส่งฉบับสมบูรณ์ (รอบที่ 2)',
        default => null,
    };
}
$uploadLabel = match ($status) {
    'outline_passed' => 'อัปโหลดไฟล์งานวิจัยฉบับสมบูรณ์ (รอบที่ 2)',
    'revision' => 'อัปโหลดไฟล์ฉบับแก้ไข (' . ResearchLookup::PHASE_SHORT[$phase] . ')',
    default => 'อัปโหลดไฟล์ฉบับใหม่',
};
$uploadSubmit = match ($status) {
    'outline_passed' => 'อัปโหลดแล้วส่งฉบับสมบูรณ์',
    'revision' => 'อัปโหลดแล้วส่งฉบับแก้ไข',
    default => 'อัปโหลดแล้วส่งโครงร่าง',
};
?>
<nav aria-label="breadcrumb">
  <ol class="breadcrumb small mb-2">
    <li class="breadcrumb-item"><a href="<?= e(url('/academic/research')) ?>">งานวิจัยและพัฒนานวัตกรรม</a></li>
    <li class="breadcrumb-item"><a href="<?= e(url('/academic/research/works' . ($isOwner ? '?view=mine' : ''))) ?>">รายการงานวิจัย</a></li>
    <li class="breadcrumb-item active" aria-current="page">รายละเอียด</li>
  </ol>
</nav>

<?php foreach (['status', 'file', 'to_status', 'note', 'body', 'reviewer_user_id', 'annotations', 'semester', 'reason'] as $k): ?>
  <?php if ($e = error_for($k)): ?><div class="alert alert-danger"><?= e($e) ?></div><?php break; endif; ?>
<?php endforeach; ?>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div class="min-w-0">
    <h1 class="h4 mb-1"><?= e($work['title']) ?></h1>
    <div class="d-flex flex-wrap align-items-center gap-2 small text-body-secondary">
      <?= ResearchLookup::phaseBadge($phase) ?>
      <?= ResearchLookup::statusBadge($status) ?>
      <span><i class="bi bi-person me-1"></i><?= e($work['owner_name']) ?></span>
      <span><i class="bi bi-file-earmark-pdf me-1"></i>เวอร์ชันล่าสุด <?= (int) $work['current_version'] ?></span>
      <?php if ($status !== 'draft'): ?>
        <span><i class="bi bi-person-check me-1"></i>ผู้ตรวจ: <?= $work['reviewer_name'] !== null ? e($work['reviewer_name']) : '<span class="text-warning-emphasis">ยังไม่มอบหมาย</span>' ?></span>
      <?php endif; ?>
    </div>
  </div>
  <?php if ($isOwner || $canDelete): ?>
    <div class="d-flex flex-wrap gap-2">
      <?php if ($editable): ?>
        <a href="<?= e(url($base . '/edit')) ?>" class="btn btn-outline-primary"><i class="bi bi-pencil me-1"></i>แก้ไขข้อมูล</a>
      <?php endif; ?>
      <?php if ($submitLabel !== null): ?>
        <form method="post" action="<?= e(url($base . '/submit')) ?>" data-confirm="<?= e($submitLabel) ?> ให้ผู้ตรวจ? ใช้ไฟล์เวอร์ชันที่ <?= (int) $work['current_version'] ?>">
          <?= csrf_field() ?>
          <button type="submit" class="btn btn-primary"><i class="bi bi-send me-1"></i><?= e($submitLabel) ?></button>
        </form>
      <?php endif; ?>
      <?php if ($isOwner && in_array($status, ResearchLookup::OWNER_CANCELLABLE, true) && !($status === 'draft' && $work['submitted_at'] === null)): ?>
        <button type="button" class="btn btn-outline-danger" data-bs-toggle="collapse" data-bs-target="#cancel-box" aria-expanded="false" aria-controls="cancel-box"><i class="bi bi-slash-circle me-1"></i>ยกเลิกงาน</button>
      <?php endif; ?>
      <?php if ($canDelete && $work['submitted_at'] === null): ?>
        <form method="post" action="<?= e(url($base)) ?>" data-confirm-variant="delete" data-confirm="ลบร่างงานวิจัยนี้?">
          <?= csrf_field() ?><input type="hidden" name="_method" value="DELETE">
          <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash me-1"></i>ลบร่าง</button>
        </form>
      <?php elseif ($canDelete): ?>
        <button type="button" class="btn btn-danger" data-bs-toggle="collapse" data-bs-target="#delete-box" aria-expanded="false" aria-controls="delete-box"><i class="bi bi-trash me-1"></i>ลบงาน</button>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>

<?php if ($canDelete && $work['submitted_at'] !== null): ?>
  <form method="post" action="<?= e(url($base)) ?>" class="collapse card card-body border-danger shadow-sm mb-3" id="delete-box" data-confirm-variant="delete" data-confirm="ยืนยันลบงานวิจัยนี้? งานจะหายจากรายการ แดชบอร์ด และรายงานทั้งหมด">
    <?= csrf_field() ?><input type="hidden" name="_method" value="DELETE">
    <p class="small text-body-secondary mb-2"><i class="bi bi-info-circle me-1"></i>งานนี้ส่งแล้ว เมื่อลบจะหายจากรายการ แดชบอร์ด และรายงาน<?= $isOwner ? '' : ' และแจ้งผู้จัดทำ' ?> (ไฟล์และประวัติยังเก็บไว้ในระบบ)</p>
    <label class="form-label fw-semibold" for="delete-reason">เหตุผลที่ลบ <span class="text-danger">*</span></label>
    <textarea id="delete-reason" name="reason" rows="2" maxlength="1000" class="form-control mb-2" required></textarea>
    <div><button type="submit" class="btn btn-danger"><i class="bi bi-trash me-1"></i>ยืนยันลบงาน</button></div>
  </form>
<?php endif; ?>

<?php if ($isOwner && in_array($status, ResearchLookup::OWNER_CANCELLABLE, true) && !($status === 'draft' && $work['submitted_at'] === null)): ?>
  <form method="post" action="<?= e(url($base . '/cancel')) ?>" class="collapse card card-body shadow-sm mb-3" id="cancel-box" data-confirm-variant="warning" data-confirm="ยืนยันยกเลิกงานวิจัยนี้? (ยกเลิกแล้วส่งต่อไม่ได้)">
    <?= csrf_field() ?>
    <label class="form-label fw-semibold" for="cancel-note">เหตุผลที่ยกเลิก</label>
    <textarea id="cancel-note" name="note" rows="2" maxlength="1000" class="form-control mb-2"></textarea>
    <div><button type="submit" class="btn btn-danger">ยืนยันยกเลิกงาน</button></div>
  </form>
<?php endif; ?>

<?php if ($isOwner && $status === 'revision'): ?>
  <div class="alert alert-warning"><i class="bi bi-arrow-return-left me-1"></i>ถูกส่งกลับให้แก้ไข (<?= e(ResearchLookup::phaseLabel($phase)) ?>) ดูข้อเสนอแนะและไฟล์ PDF ที่ผู้ตรวจเขียนไว้ แล้วอัปโหลดไฟล์ฉบับแก้ไขเพื่อส่งอีกครั้ง</div>
<?php elseif ($isOwner && $status === 'outline_passed'): ?>
  <div class="alert alert-success"><i class="bi bi-check-circle me-1"></i>โครงร่างผ่านการตรวจแล้ว อัปโหลดไฟล์งานวิจัย<strong>ฉบับสมบูรณ์</strong> (PDF) แล้วส่งเป็นรอบที่ 2</div>
<?php elseif ($isOwner && $status === 'draft'): ?>
  <div class="alert alert-info"><i class="bi bi-info-circle me-1"></i>ยังไม่ได้ส่ง ตรวจข้อมูลและไฟล์โครงร่าง แล้วกด "ส่งโครงร่าง (รอบที่ 1)"</div>
<?php endif; ?>
<?php if ($canAnnotate): ?>
  <div class="alert alert-primary d-flex flex-wrap align-items-center gap-2">
    <span class="me-auto"><i class="bi bi-clipboard-check me-1"></i>งานนี้รอคุณตรวจ: เขียนข้อเสนอแนะลงไฟล์ PDF และบันทึกผลการตรวจ</span>
    <a href="<?= e(url($base . '/annotate')) ?>" class="btn btn-primary"><i class="bi bi-pencil-square me-1"></i>เขียนข้อเสนอแนะบน PDF</a>
  </div>
<?php endif; ?>

<div class="row g-3">
  <div class="col-12 col-xl-7">
    <div class="card shadow-sm mb-3">
      <div class="card-header"><i class="bi bi-info-circle me-1"></i>ข้อมูลงานวิจัย</div>
      <div class="card-body">
        <dl class="row mb-0 small">
          <dt class="col-sm-4">ประเภทงานวิจัย</dt><dd class="col-sm-8"><?= e($work['type_name']) ?></dd>
          <dt class="col-sm-4">ปีการศึกษา / ภาคเรียน</dt><dd class="col-sm-8"><?= e($work['year_name']) ?> · <?= e(ResearchLookup::semesterLabel((int) $work['semester'])) ?></dd>
          <dt class="col-sm-4">รอบการส่ง</dt><dd class="col-sm-8"><?= e(ResearchLookup::phaseLabel($phase)) ?></dd>
          <dt class="col-sm-4">ประเภทความพิการของกลุ่มเป้าหมาย</dt>
          <dd class="col-sm-8"><?= e(ResearchLookup::disabilityText($work['disability_type'], $work['disabilities'])) ?></dd>
          <dt class="col-sm-4">จำนวนกลุ่มเป้าหมาย</dt><dd class="col-sm-8"><?= number_format((int) $work['target_count']) ?> คน</dd>
          <dt class="col-sm-4">คำสำคัญ</dt>
          <dd class="col-sm-8"><?php if ($work['keywords']): foreach (explode(', ', (string) $work['keywords']) as $k): ?><span class="badge rounded-pill text-bg-secondary me-1 mb-1"><?= e($k) ?></span><?php endforeach; else: ?>-<?php endif; ?></dd>
          <dt class="col-sm-4">ผู้จัดทำ</dt><dd class="col-sm-8"><?= e($work['owner_name']) ?><?= $work['owner_position'] ? ' · ' . e($work['owner_position']) : '' ?></dd>
          <dt class="col-sm-4">ผู้ตรวจ</dt><dd class="col-sm-8"><?= $work['reviewer_name'] !== null ? e($work['reviewer_name']) . ($work['assigned_at'] ? ' <span class="text-body-secondary">(มอบหมาย ' . e(thai_date((string) $work['assigned_at'])) . ')</span>' : '') : 'ยังไม่มอบหมาย' ?></dd>
          <dt class="col-sm-4">ส่งครั้งแรก</dt><dd class="col-sm-8"><?= $work['submitted_at'] ? e(thai_date((string) $work['submitted_at'])) : 'ยังไม่ส่ง' ?></dd>
          <?php if ($round !== null): ?>
            <dt class="col-sm-4">กำหนดส่งของรอบ</dt>
            <dd class="col-sm-8"><?= e($round['title']) ?><br>
              <?php if ($round['outline_due_on']): ?>โครงร่าง: <?= e(thai_date((string) $round['outline_due_on'], false, true)) ?> · <?php endif; ?>
              ฉบับสมบูรณ์: <?= e(thai_date((string) $round['due_on'], false, true)) ?></dd>
          <?php endif; ?>
        </dl>
      </div>
    </div>

    <div class="card shadow-sm mb-3" id="versions">
      <div class="card-header"><i class="bi bi-files me-1"></i>ไฟล์งานวิจัย (ทุกเวอร์ชัน)</div>
      <div class="list-group list-group-flush">
        <?php foreach ($versions as $v): ?>
          <?php $file = $base . '/versions/' . (int) $v['id']; $isPdf = $v['mime_type'] === 'application/pdf'; ?>
          <div class="list-group-item d-flex flex-wrap align-items-center gap-2">
            <i class="bi bi-<?= $isPdf ? 'file-earmark-pdf text-danger' : 'file-earmark-word text-primary' ?> fs-4" aria-hidden="true"></i>
            <div class="flex-grow-1 min-w-0">
              <div class="fw-semibold text-truncate">เวอร์ชันที่ <?= (int) $v['version_no'] ?> · <?= e(ResearchLookup::PHASE_SHORT[(int) $v['phase']] ?? '') ?><?= (int) $v['version_no'] === (int) $work['current_version'] ? ' <span class="badge text-bg-primary">ล่าสุด</span>' : '' ?> · <?= e($v['original_name']) ?></div>
              <div class="small text-body-secondary"><?= e(thai_date((string) $v['created_at'])) ?> · <?= e($size((int) $v['size_bytes'])) ?> · <?= e($v['uploader_name'] ?? '-') ?><?= $v['note'] ? ' · ' . e($v['note']) : '' ?></div>
            </div>
            <div class="d-flex gap-1 ms-auto">
              <?php if ($isPdf): ?>
                <a href="<?= e(url($file . '?inline=1')) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary text-nowrap"><i class="bi bi-eye me-1"></i>เปิดดู</a>
              <?php endif; ?>
              <a href="<?= e(url($file)) ?>" class="btn btn-sm btn-outline-primary text-nowrap"><i class="bi bi-download me-1"></i>ดาวน์โหลด</a>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <?php if ($editable): ?>
        <form method="post" action="<?= e(url($base . '/versions')) ?>" enctype="multipart/form-data" class="card-body border-top">
          <?= csrf_field() ?>
          <div class="fw-semibold mb-2"><i class="bi bi-cloud-upload me-1"></i><?= e($uploadLabel) ?></div>
          <div class="small text-warning-emphasis mb-2"><i class="bi bi-shield-exclamation me-1"></i>ปิดชื่อหรือภาพที่ระบุตัวผู้เรียนในไฟล์ก่อนส่ง</div>
          <div class="row g-2">
            <div class="col-12 col-md-6">
              <label class="visually-hidden" for="v-file">ไฟล์ PDF</label>
              <input type="file" id="v-file" name="file" required accept=".pdf,application/pdf" class="form-control" data-max-bytes="<?= ResearchLookup::MAX_BYTES ?>">
              <div class="form-text">เฉพาะ PDF ไม่เกิน <?= $maxMb ?> MB · ไฟล์เดิมทุกเวอร์ชันยังเก็บไว้</div>
            </div>
            <div class="col-12 col-md-6">
              <label class="visually-hidden" for="v-note">สิ่งที่แก้ไข</label>
              <input type="text" id="v-note" name="note" maxlength="500" class="form-control" placeholder="<?= $status === 'outline_passed' ? 'หมายเหตุ (ไม่บังคับ)' : 'สรุปสิ่งที่แก้ไข (ไม่บังคับ)' ?>">
            </div>
          </div>
          <div class="d-flex flex-wrap gap-2 mt-2">
            <button type="submit" name="submit" value="1" class="btn btn-primary"><i class="bi bi-send me-1"></i><?= e($uploadSubmit) ?></button>
            <button type="submit" class="btn btn-outline-primary"><i class="bi bi-upload me-1"></i>อัปโหลดอย่างเดียว</button>
          </div>
        </form>
        <script src="<?= e(asset('js/research-form.js')) ?>" defer></script>
      <?php endif; ?>
    </div>

    <div class="card shadow-sm mb-3" id="annotations">
      <div class="card-header d-flex flex-wrap align-items-center gap-2">
        <span class="me-auto"><i class="bi bi-file-earmark-richtext me-1"></i>ไฟล์ PDF ข้อเสนอแนะจากผู้ตรวจ</span>
        <?php if ($canAnnotate): ?>
          <a href="<?= e(url($base . '/annotate')) ?>" class="btn btn-sm btn-primary"><i class="bi bi-pencil-square me-1"></i>เขียนข้อเสนอแนะบน PDF</a>
        <?php endif; ?>
      </div>
      <?php if ($annotations === []): ?>
        <div class="card-body small text-body-secondary">ยังไม่มีไฟล์ข้อเสนอแนะ</div>
      <?php else: ?>
        <div class="list-group list-group-flush">
          <?php foreach ($annotations as $a): ?>
            <?php $af = $base . '/annotations/' . (int) $a['id']; ?>
            <div class="list-group-item d-flex flex-wrap align-items-center gap-2">
              <i class="bi bi-file-earmark-pdf text-danger fs-4" aria-hidden="true"></i>
              <div class="flex-grow-1 min-w-0">
                <div class="fw-semibold">ข้อเสนอแนะบนเวอร์ชันที่ <?= (int) $a['version_no'] ?> · <?= e(ResearchLookup::PHASE_SHORT[(int) $a['phase']] ?? '') ?></div>
                <div class="small text-body-secondary"><?= e($a['user_name'] ?? '-') ?> · <?= (int) $a['item_count'] ?> รายการ · <?= e(thai_date((string) ($a['updated_at'] ?? $a['created_at']))) ?> · <?= e($size((int) $a['size_bytes'])) ?></div>
              </div>
              <div class="d-flex gap-1 ms-auto">
                <a href="<?= e(url($af . '?inline=1')) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary text-nowrap"><i class="bi bi-eye me-1"></i>เปิดดู</a>
                <a href="<?= e(url($af)) ?>" class="btn btn-sm btn-outline-primary text-nowrap"><i class="bi bi-download me-1"></i>ดาวน์โหลด</a>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="card shadow-sm mb-3" id="feedback">
      <div class="card-header"><i class="bi bi-chat-left-text me-1"></i>ข้อความข้อเสนอแนะ</div>
      <div class="card-body">
        <?php if ($threads === []): ?>
          <p class="text-body-secondary small mb-0">ยังไม่มีข้อเสนอแนะ</p>
        <?php endif; ?>
        <?php foreach ($threads as $t): ?>
          <div class="border rounded-3 p-3 mb-3">
            <div class="d-flex justify-content-between gap-2 small text-body-secondary mb-1">
              <span><i class="bi bi-person-check me-1"></i><strong><?= e($t['user_name'] ?? '-') ?></strong><?= $t['version_no'] ? ' · เวอร์ชันที่ ' . (int) $t['version_no'] : '' ?></span>
              <span><?= e(thai_date((string) $t['created_at'])) ?></span>
            </div>
            <div class="text-break" style="white-space: pre-line"><?= e($t['body']) ?></div>
            <?php foreach ($t['replies'] as $r): ?>
              <div class="border-start border-3 ps-3 mt-3 ms-2">
                <div class="d-flex justify-content-between gap-2 small text-body-secondary mb-1">
                  <span><i class="bi bi-reply me-1"></i><strong><?= e($r['user_name'] ?? '-') ?></strong></span>
                  <span><?= e(thai_date((string) $r['created_at'])) ?></span>
                </div>
                <div class="text-break" style="white-space: pre-line"><?= e($r['body']) ?></div>
              </div>
            <?php endforeach; ?>
            <?php if ($canComment): ?>
              <form method="post" action="<?= e(url($base . '/comments')) ?>" class="mt-3 d-flex gap-2">
                <?= csrf_field() ?><input type="hidden" name="parent_id" value="<?= (int) $t['id'] ?>">
                <label class="visually-hidden" for="reply-<?= (int) $t['id'] ?>">ตอบกลับ</label>
                <textarea id="reply-<?= (int) $t['id'] ?>" name="body" rows="1" maxlength="3000" required class="form-control form-control-sm" placeholder="ตอบกลับในเรื่องนี้"></textarea>
                <button type="submit" class="btn btn-sm btn-outline-primary text-nowrap"><i class="bi bi-reply me-1"></i>ตอบกลับ</button>
              </form>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
        <?php if ($canReview): ?>
          <form method="post" action="<?= e(url($base . '/comments')) ?>">
            <?= csrf_field() ?>
            <label class="form-label fw-semibold" for="new-comment">เขียนข้อเสนอแนะใหม่ (ส่งถึงครูเจ้าของงาน)</label>
            <textarea id="new-comment" name="body" rows="3" maxlength="3000" required class="form-control mb-2"></textarea>
            <button type="submit" class="btn btn-outline-primary"><i class="bi bi-chat-left-text me-1"></i>บันทึกข้อเสนอแนะ</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="col-12 col-xl-5">
    <?= Core\View::render('academic::research/_publication_card', ['pubDoc' => 'research', 'pubDocId' => $id, 'pubOwner' => $isOwner, 'pubFinal' => $status === 'approved'], null) ?>
    <?php if ($canAssign && !in_array($status, ['draft', 'cancelled', 'failed', 'approved'], true)): ?>
      <form method="post" action="<?= e(url($base . '/assign')) ?>" class="card shadow-sm mb-3<?= $work['reviewer_user_id'] === null ? ' border-warning' : '' ?>">
        <?= csrf_field() ?>
        <div class="card-header fw-semibold"><i class="bi bi-person-plus me-1"></i>มอบหมายผู้ตรวจ</div>
        <div class="card-body">
          <label class="form-label" for="assign-reviewer">ผู้ตรวจ</label>
          <select id="assign-reviewer" name="reviewer_user_id" class="form-select mb-2">
            <option value="0">-- ยังไม่มอบหมาย (หัวหน้างานวิจัยฯ ตรวจ) --</option>
            <?php foreach ($reviewers as $r): ?>
              <?php if ($r['id'] === (int) $work['owner_user_id']) { continue; } ?>
              <option value="<?= $r['id'] ?>"<?= $r['id'] === (int) ($work['reviewer_user_id'] ?? 0) ? ' selected' : '' ?>><?= e($r['name']) ?><?= $r['is_head'] ? ' (หัวหน้างานวิจัยฯ)' : '' ?></option>
            <?php endforeach; ?>
          </select>
          <button type="submit" class="btn btn-outline-primary w-100"><i class="bi bi-person-check me-1"></i>บันทึกการมอบหมาย</button>
          <div class="form-text">ผู้ตรวจเห็นและตรวจได้เฉพาะงานที่ได้รับมอบหมาย · ระบบแจ้งผู้ตรวจทันที<?= $reviewers === [] ? ' · ยังไม่มีผู้ใช้บทบาท "ผู้ตรวจงานวิจัย" (ผู้ดูแลกำหนดบทบาทได้ที่จัดการผู้ใช้)' : '' ?></div>
        </div>
      </form>
    <?php endif; ?>

    <?php if ($reviewOptions !== []): ?>
      <form method="post" action="<?= e(url($base . '/review')) ?>" class="card shadow-sm mb-3 border-primary">
        <?= csrf_field() ?>
        <div class="card-header fw-semibold"><i class="bi bi-clipboard-check me-1"></i>ผลการตรวจ · <?= e(ResearchLookup::phaseLabel($phase)) ?></div>
        <div class="card-body">
          <?php if ($canAnnotate): ?>
            <a href="<?= e(url($base . '/annotate')) ?>" class="btn btn-outline-primary w-100 mb-3"><i class="bi bi-pencil-square me-1"></i>เขียนข้อเสนอแนะบนไฟล์ PDF</a>
          <?php endif; ?>
          <label class="form-label" for="to-status">ผลการตรวจ</label>
          <select id="to-status" name="to_status" required class="form-select mb-2">
            <option value="">-- เลือก --</option>
            <?php foreach ($reviewOptions as $k => $label): ?>
              <option value="<?= e($k) ?>"><?= e($label) ?><?= in_array($k, ResearchLookup::NOTE_REQUIRED, true) ? ' (ต้องระบุเหตุผล)' : '' ?></option>
            <?php endforeach; ?>
          </select>
          <label class="form-label" for="review-note">หมายเหตุ / ข้อเสนอแนะ</label>
          <textarea id="review-note" name="note" rows="3" maxlength="1000" class="form-control mb-2" placeholder="จำเป็นเมื่อส่งกลับแก้ไข ไม่ผ่าน หรือยกเลิก"></textarea>
          <button type="submit" class="btn btn-primary w-100"><i class="bi bi-check2-square me-1"></i>บันทึกผลการตรวจ</button>
          <div class="form-text">ระบบแจ้งครูเจ้าของงานทันที พร้อมไฟล์ PDF ข้อเสนอแนะ (ถ้ามี)</div>
        </div>
      </form>
    <?php endif; ?>

    <div class="card shadow-sm mb-3">
      <div class="card-header"><i class="bi bi-clock-history me-1"></i>ประวัติสถานะ</div>
      <ul class="list-group list-group-flush small">
        <?php foreach ($logs as $l): ?>
          <li class="list-group-item">
            <div class="d-flex justify-content-between gap-2">
              <?php if ($l['from_status'] !== null && $l['from_status'] === $l['to_status']): ?>
                <span><i class="bi bi-person-check me-1"></i><strong>ผู้ตรวจ</strong></span>
              <?php else: ?>
                <span><?= $l['from_status'] ? e(ResearchLookup::statusLabel((string) $l['from_status'])) . ' <i class="bi bi-arrow-right"></i> ' : '' ?><strong><?= e(ResearchLookup::statusLabel((string) $l['to_status'])) ?></strong></span>
              <?php endif; ?>
              <span class="text-body-secondary text-nowrap"><?= e(thai_date((string) $l['created_at'])) ?></span>
            </div>
            <div class="text-body-secondary"><?= e($l['user_name'] ?? 'ระบบ') ?><?= $l['version_no'] ? ' · เวอร์ชันที่ ' . (int) $l['version_no'] : '' ?></div>
            <?php if ($l['note']): ?><div class="mt-1 text-break" style="white-space: pre-line"><?= e($l['note']) ?></div><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
</div>
