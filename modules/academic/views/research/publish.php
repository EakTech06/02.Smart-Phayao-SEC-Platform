<?php

use Core\Session;
use Modules\Academic\Services\PublicationLookup;
use Modules\Academic\Services\PublicationService;

/** @var array $ctx */
/** @var array|null $finalPdf */

$source = $ctx['source'];
$pub = $ctx['pub'];
$media = $ctx['media'];
$owner = $ctx['owner'];
$approver = $ctx['approver'];
$docType = (string) $source['doc_type'];
$docId = (int) $source['doc_id'];
$status = (string) $pub['status'];
$base = PublicationService::link($docType, $docId);
$sourceLink = PublicationService::sourceLink($docType, $docId);
$oldInput = Session::getFlash('old', []);
$oldInput = is_array($oldInput) ? $oldInput : [];
$val = static function (string $key) use ($oldInput, $pub): string {
    if (array_key_exists($key, $oldInput) && is_scalar($oldInput[$key])) {
        return (string) $oldInput[$key];
    }

    return (string) ($pub[$key] ?? '');
};
$field = static function (string $name): array {
    $err = error_for($name);

    return [$err !== null ? ' is-invalid' : '', $err !== null ? '<div class="invalid-feedback d-block">' . e($err) . '</div>' : ''];
};
$readonly = !$owner;
$dis = $readonly ? ' disabled' : '';
$maxText = PublicationLookup::MAX_TEXT;
$imgMb = (int) (PublicationLookup::MAX_IMAGE_BYTES / 1024 / 1024);
$size = static fn (int $b): string => $b >= 1048576 ? number_format($b / 1048576, 1) . ' MB' : number_format(max(1, (int) round($b / 1024))) . ' KB';
$publicFile = PublicationService::publicPdf($pub, $source);
$publicFiles = PublicationService::publicPdfs($pub, $source);
$innovation = $docType === 'innovation';
$labels = PublicationLookup::labels($docType);
$category = PublicationLookup::CATEGORIES[$source['public_category']] ?? '-';
?>
<nav aria-label="breadcrumb">
  <ol class="breadcrumb small mb-2">
    <li class="breadcrumb-item"><a href="<?= e(url('/academic/research')) ?>">งานวิจัยและพัฒนานวัตกรรม</a></li>
    <li class="breadcrumb-item"><a href="<?= e(url('/academic/research/publications' . ($approver ? '' : '?view=mine'))) ?>">การเผยแพร่สู่สาธารณะ</a></li>
    <li class="breadcrumb-item active" aria-current="page">ข้อมูลเผยแพร่</li>
  </ol>
</nav>
<div class="d-flex flex-wrap align-items-start gap-2 mb-3">
  <div class="flex-grow-1 min-w-0">
    <h1 class="h4 mb-1">ข้อมูลเผยแพร่สู่สาธารณะ</h1>
    <div class="text-body-secondary small">
      <?= e(PublicationLookup::DOC_TYPES[$docType]) ?> · <a href="<?= e(url($sourceLink)) ?>"><?= e($source['title']) ?></a>
      · <?= e($source['owner_name']) ?> · <?= e($source['year_name']) ?> · หมวด <?= e($category) ?>
    </div>
  </div>
  <div><?= PublicationLookup::statusBadge($status) ?></div>
</div>

<?php if (!$ctx['final']): ?>
  <div class="alert alert-warning"><i class="bi bi-exclamation-triangle me-1"></i>
    งานนี้ยังไม่ผ่านการตรวจขั้นสุดท้าย (<?= $docType === 'research' ? 'งานวิจัยต้องผ่านการตรวจฉบับสมบูรณ์' : 'สื่อนวัตกรรมต้องเสร็จสมบูรณ์ ลงนามรายงานครบ 4 ลำดับ' ?>)
    กรอกข้อมูลเตรียมไว้ได้ แต่ขออนุมัติเผยแพร่ได้เมื่อผ่านการตรวจแล้ว<?= $status === 'published' ? ' · ขณะนี้ไม่แสดงบนหน้าสาธารณะ' : '' ?>
  </div>
<?php endif; ?>
<?php if ($pub['decision_note'] && in_array($status, ['rejected', 'withdrawn'], true)): ?>
  <div class="alert alert-<?= $status === 'rejected' ? 'danger' : 'secondary' ?>"><strong><?= e(PublicationLookup::statusLabel($status)) ?>:</strong> <?= e($pub['decision_note']) ?>
    <span class="small text-body-secondary">(<?= e(thai_date((string) $pub['decided_at'])) ?>)</span></div>
<?php endif; ?>
<?php if ($status === 'published' && $ctx['final']): ?>
  <div class="alert alert-success d-flex flex-wrap align-items-center gap-2">
    <span><i class="bi bi-globe2 me-1"></i>เผยแพร่บนหน้าสาธารณะแล้ว · เข้าชม <?= number_format((int) $pub['view_count']) ?> ครั้ง · ดาวน์โหลด <?= number_format((int) $pub['download_count']) ?> ครั้ง</span>
    <?php if ($pub['id'] !== null): ?><a class="btn btn-sm btn-success ms-auto" href="<?= e(url('/research/' . (int) $pub['id'])) ?>" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right me-1"></i>ดูหน้าสาธารณะ</a><?php endif; ?>
  </div>
  <?php if ($owner): ?><p class="small text-body-secondary">หากแก้ไขเนื้อหา ภาพ หรือไฟล์ ผลงานจะถูกซ่อนจากหน้าสาธารณะชั่วคราวจนกว่าผู้อนุมัติจะตรวจข้อมูลที่แก้ไข</p><?php endif; ?>
<?php endif; ?>
<?php if ($e = error_for('status')): ?><div class="alert alert-danger"><?= e($e) ?></div><?php endif; ?>

<div class="row g-3">
  <div class="col-12 col-xl-8">
    <form method="post" action="<?= e(url($base)) ?>" enctype="multipart/form-data" class="card shadow-sm mb-3" id="pub-form" data-upload-progress data-max-bytes="<?= \Modules\Academic\Services\ResearchLookup::MAX_BYTES + PublicationLookup::MAX_IMAGE_BYTES ?>">
      <?= csrf_field() ?>
      <div class="card-header"><i class="bi bi-card-text me-1"></i>ข้อมูลที่แสดงบนหน้าสาธารณะ</div>
      <div class="card-body row g-3">
        <div class="col-12">
          <label class="form-label fw-semibold"><?= e($labels['title']) ?></label>
          <div class="form-control-plaintext border rounded px-2 bg-body-tertiary"><?= e($source['title']) ?></div>
          <div class="form-text">แก้ไข<?= $innovation ? 'ชื่อสื่อนวัตกรรม' : 'ชื่อเรื่อง' ?>ได้ที่หน้า<?= e(PublicationLookup::DOC_TYPES[$docType]) ?> (ตามที่ผ่านการตรวจ)</div>
        </div>
        <div class="col-12">
          <?php [$cls, $msg] = $field('title_en'); ?>
          <label class="form-label fw-semibold" for="p-title-en"><?= e($labels['title_en']) ?></label>
          <input type="text" id="p-title-en" name="title_en" maxlength="300" lang="en" class="form-control<?= $cls ?>" value="<?= e($val('title_en')) ?>"<?= $dis ?>>
          <?= $msg ?>
        </div>
        <div class="col-12">
          <?php [$cls, $msg] = $field('abstract_th'); ?>
          <label class="form-label fw-semibold" for="p-abstract-th"><?= e($labels['abstract_th']) ?> <span class="text-danger">*</span></label>
          <textarea id="p-abstract-th" name="abstract_th" rows="7" maxlength="<?= $maxText ?>" class="form-control<?= $cls ?>"<?= $dis ?>><?= e($val('abstract_th')) ?></textarea>
          <?= $msg ?>
        </div>
        <div class="col-12">
          <?php [$cls, $msg] = $field('abstract_en'); ?>
          <label class="form-label fw-semibold" for="p-abstract-en"><?= e($innovation ? $labels['abstract_en'] : $labels['abstract_en'] . ' · Abstract') ?></label>
          <textarea id="p-abstract-en" name="abstract_en" rows="6" maxlength="<?= $maxText ?>"<?= $innovation ? '' : ' lang="en"' ?> class="form-control<?= $cls ?>"<?= $dis ?>><?= e($val('abstract_en')) ?></textarea>
          <?= $msg ?>
        </div>
        <?php if (!$innovation): ?>
        <div class="col-12">
          <?php [$cls, $msg] = $field('keywords'); ?>
          <label class="form-label fw-semibold" for="p-keywords">คำสำคัญ <span class="text-danger">*</span></label>
          <input type="text" id="p-keywords" name="keywords" maxlength="500" class="form-control<?= $cls ?>" value="<?= e($val('keywords')) ?>" aria-describedby="p-keywords-help"<?= $dis ?>>
          <div class="form-text" id="p-keywords-help">คั่นด้วยเครื่องหมายจุลภาค (,) ไม่เกิน 10 คำ</div>
          <?= $msg ?>
        </div>
        <div class="col-12">
          <?php [$cls, $msg] = $field('objectives'); ?>
          <label class="form-label fw-semibold" for="p-objectives">วัตถุประสงค์ <span class="text-danger">*</span></label>
          <textarea id="p-objectives" name="objectives" rows="4" maxlength="<?= $maxText ?>" class="form-control<?= $cls ?>" aria-describedby="p-objectives-help"<?= $dis ?>><?= e($val('objectives')) ?></textarea>
          <div class="form-text" id="p-objectives-help">ขึ้นบรรทัดใหม่ต่อ 1 ข้อ</div>
          <?= $msg ?>
        </div>
        <div class="col-12">
          <?php [$cls, $msg] = $field('summary_plain'); ?>
          <label class="form-label fw-semibold" for="p-summary">สรุปผลการวิจัยแบบเข้าใจง่าย <span class="text-danger">*</span></label>
          <textarea id="p-summary" name="summary_plain" rows="5" maxlength="<?= $maxText ?>" class="form-control<?= $cls ?>" aria-describedby="p-summary-help"<?= $dis ?>><?= e($val('summary_plain')) ?></textarea>
          <div class="form-text" id="p-summary-help">เล่าผลที่ได้ด้วยภาษาที่ผู้ปกครองและบุคคลทั่วไปเข้าใจ ไม่ระบุชื่อ ภาพ หรือข้อมูลที่ทำให้รู้ตัวผู้เรียน</div>
          <?= $msg ?>
        </div>
        <?php endif; ?>
        <div class="col-12 col-md-6">
          <?php [$cls, $msg] = $field('licence'); ?>
          <label class="form-label fw-semibold" for="p-licence">สัญญาอนุญาต <span class="text-danger">*</span></label>
          <select id="p-licence" name="licence" class="form-select<?= $cls ?>"<?= $dis ?>>
            <?php foreach (PublicationLookup::LICENCES as $code => [$short, , , $desc]): ?>
              <option value="<?= e($code) ?>"<?= ($val('licence') ?: PublicationLookup::DEFAULT_LICENCE) === $code ? ' selected' : '' ?>><?= e($short . ' · ' . $desc) ?></option>
            <?php endforeach; ?>
          </select>
          <?= $msg ?>
        </div>
        <div class="col-12 col-md-6">
          <?php [$cls, $msg] = $field('video_url'); ?>
          <label class="form-label fw-semibold" for="p-video">วิดีโอประกอบ (YouTube)</label>
          <input type="url" id="p-video" name="video_url" maxlength="300" inputmode="url" placeholder="https://www.youtube.com/watch?v=..." class="form-control<?= $cls ?>" value="<?= e($val('video_url')) ?>"<?= $dis ?>>
          <?= $msg ?>
        </div>

        <div class="col-12"><hr class="my-1"></div>
        <div class="col-12 col-md-6">
          <?php [$cls, $msg] = $field('cover'); ?>
          <label class="form-label fw-semibold" for="p-cover">ภาพปก</label>
          <?php if ($pub['cover_path']): ?>
            <div class="mb-2"><img src="<?= e(url($base . '/file/cover')) ?>" alt="<?= e((string) $pub['cover_alt']) ?>" class="img-fluid rounded border" style="max-height: 160px"></div>
          <?php endif; ?>
          <?php if ($owner): ?>
            <input type="file" id="p-cover" name="cover" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" class="form-control<?= $cls ?>" data-max-bytes="<?= PublicationLookup::MAX_IMAGE_BYTES ?>">
            <div class="form-text">JPG/PNG/WEBP ไม่เกิน <?= $imgMb ?> MB · ระบบลบข้อมูลแฝงในภาพ (EXIF/ตำแหน่ง GPS) ให้อัตโนมัติ</div>
            <?php if ($pub['cover_path']): ?>
              <div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="remove_cover" value="1" id="p-remove-cover"><label class="form-check-label" for="p-remove-cover">นำภาพปกออก</label></div>
            <?php endif; ?>
          <?php elseif (!$pub['cover_path']): ?><div class="text-body-secondary small">ไม่มีภาพปก</div><?php endif; ?>
          <?= $msg ?>
        </div>
        <div class="col-12 col-md-6">
          <?php [$cls, $msg] = $field('cover_alt'); ?>
          <label class="form-label fw-semibold" for="p-cover-alt">คำบรรยายภาพปก (ข้อความแทนภาพ)</label>
          <input type="text" id="p-cover-alt" name="cover_alt" maxlength="300" class="form-control<?= $cls ?>" value="<?= e($val('cover_alt')) ?>" aria-describedby="p-cover-alt-help"<?= $dis ?>>
          <div class="form-text" id="p-cover-alt-help">สำหรับผู้ใช้โปรแกรมอ่านหน้าจอ เว้นว่าง = ใช้ชื่อเรื่อง</div>
          <?= $msg ?>
        </div>

        <div class="col-12"><hr class="my-1"></div>
        <div class="col-12">
          <?php [$cls, $msg] = $field('public_pdf'); ?>
          <?php if ($innovation): ?>
          <div class="form-label fw-semibold">ไฟล์ PDF ที่เผยแพร่</div>
          <ul class="list-unstyled small mb-0">
            <?php foreach (PublicationLookup::INNOVATION_PDFS as $k => $lbl): $f = $publicFiles[$k] ?? null; ?>
              <li class="mb-1">
                <?php if ($f !== null): ?>
                  <i class="bi bi-file-earmark-pdf text-danger me-1"></i><?= e($lbl) ?> (ไฟล์ฉบับสมบูรณ์ที่ลงนามครบ):
                  <a href="<?= e(url($base . '/file/' . $k)) ?>" target="_blank" rel="noopener"><?= e($f['name']) ?></a> (<?= e($size((int) $f['size_bytes'])) ?>)
                <?php else: ?>
                  <span class="text-danger"><i class="bi bi-exclamation-circle me-1"></i><?= e($lbl) ?>: ยังไม่มีไฟล์ฉบับสมบูรณ์ที่ลงนามครบ</span>
                <?php endif; ?>
              </li>
            <?php endforeach; ?>
          </ul>
          <div class="form-text">ระบบเผยแพร่ไฟล์ที่ลงนามครบทั้ง 2 ไฟล์ ตรวจให้แน่ใจว่าไม่มีชื่อ ภาพ หรือข้อมูลส่วนบุคคลของผู้เรียน</div>
          <?php else: ?>
          <label class="form-label fw-semibold" for="p-pdf">ไฟล์ PDF ที่เผยแพร่</label>
          <div class="small mb-2">
            <?php if ($publicFile !== null): ?>
              <i class="bi bi-file-earmark-pdf text-danger me-1"></i><?= $publicFile['public_edition'] ? 'ฉบับเผยแพร่ (อัปโหลดแยก)' : 'ไฟล์ฉบับสมบูรณ์' . ($docType === 'innovation' ? ' (รายงานการใช้สื่อที่ลงนามครบ)' : '') ?>:
              <a href="<?= e(url($base . '/file/pdf')) ?>" target="_blank" rel="noopener"><?= e($publicFile['name']) ?></a> (<?= e($size((int) $publicFile['size_bytes'])) ?>)
            <?php else: ?>
              <span class="text-danger"><i class="bi bi-exclamation-circle me-1"></i>ยังไม่มีไฟล์ PDF ที่เผยแพร่ได้<?= $finalPdf === null ? ' (ไฟล์ฉบับสมบูรณ์ไม่ใช่ PDF หรือยังไม่ลงนามครบ)' : '' ?></span>
            <?php endif; ?>
          </div>
          <?php if ($owner): ?>
            <input type="file" id="p-pdf" name="public_pdf" accept=".pdf,application/pdf" class="form-control<?= $cls ?>" aria-describedby="p-pdf-help">
            <div class="form-text" id="p-pdf-help">ถ้าไฟล์ฉบับสมบูรณ์มีชื่อ ภาพ หรือข้อมูลส่วนบุคคลของผู้เรียน ให้อัปโหลด "ฉบับเผยแพร่" ที่ตัดข้อมูลเหล่านั้นออกแล้ว (PDF ไม่เกิน <?= (int) (\Modules\Academic\Services\ResearchLookup::MAX_BYTES / 1048576) ?> MB)</div>
            <?php if ($pub['public_pdf_path']): ?>
              <div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="remove_public_pdf" value="1" id="p-remove-pdf"><label class="form-check-label" for="p-remove-pdf">นำฉบับเผยแพร่ออก (กลับไปใช้ไฟล์ฉบับสมบูรณ์)</label></div>
            <?php endif; ?>
          <?php endif; ?>
          <?php endif; ?>
          <?= $msg ?>
        </div>

        <?php if ($owner): ?>
          <div class="col-12">
            <?php [$cls, $msg] = $field('pdpa'); ?>
            <div class="border rounded p-3 bg-body-tertiary<?= $cls !== '' ? ' border-danger' : '' ?>">
              <div class="form-check">
                <input class="form-check-input" type="checkbox" name="pdpa" value="1" id="p-pdpa"<?= $pub['pdpa_confirmed_at'] && $status !== 'draft' ? ' checked' : '' ?>>
                <label class="form-check-label" for="p-pdpa"><strong>ยืนยันการคุ้มครองข้อมูลส่วนบุคคล (PDPA)</strong>:
                  ข้อความ ภาพ และไฟล์ที่เผยแพร่ ไม่มีชื่อ-นามสกุล ภาพใบหน้า เลขประจำตัว หรือข้อมูลที่ทำให้ระบุตัวผู้เรียนและครอบครัวได้
                  และข้าพเจ้ายินยอมให้เผยแพร่ภายใต้สัญญาอนุญาตที่เลือก</label>
              </div>
              <?= $msg ?>
            </div>
          </div>
        <?php endif; ?>
      </div>
      <?php if ($owner): ?>
        <div class="card-footer d-flex flex-wrap gap-2">
          <button type="submit" name="action" value="save" class="btn btn-outline-primary"><i class="bi bi-save me-1"></i>บันทึก</button>
          <?php if (in_array($status, ['draft', 'rejected', 'withdrawn'], true)): ?>
            <button type="submit" name="action" value="request" class="btn btn-primary"<?= $ctx['final'] ? '' : ' disabled' ?>><i class="bi bi-send me-1"></i>บันทึกและขออนุมัติเผยแพร่</button>
          <?php endif; ?>
          <div class="w-100" data-upload-progress-anchor></div>
        </div>
      <?php endif; ?>
    </form>

    <div class="card shadow-sm mb-3" id="media">
      <div class="card-header"><i class="bi bi-images me-1"></i>ภาพประกอบ / อินโฟกราฟิก (<?= count($media) ?>/<?= PublicationLookup::MAX_MEDIA ?>)</div>
      <div class="card-body">
        <?php if ($e = error_for('media') ?? error_for('alt_text') ?? error_for('kind')): ?><div class="alert alert-danger py-2"><?= e($e) ?></div><?php endif; ?>
        <?php if ($media === []): ?><p class="small text-body-secondary">ยังไม่มีภาพประกอบ</p><?php endif; ?>
        <div class="row g-2 mb-3">
          <?php foreach ($media as $m): ?>
            <div class="col-6 col-md-4 col-lg-3">
              <figure class="border rounded p-1 h-100 mb-0">
                <img src="<?= e(url($base . '/media/' . (int) $m['id'])) ?>" alt="<?= e($m['alt_text']) ?>" class="img-fluid rounded" loading="lazy">
                <figcaption class="small mt-1"><span class="badge text-bg-light border"><?= $m['kind'] === 'infographic' ? 'อินโฟกราฟิก' : 'ภาพ' ?></span> <?= e($m['alt_text']) ?></figcaption>
                <?php if ($owner): ?>
                  <form method="post" action="<?= e(url($base . '/media/' . (int) $m['id'])) ?>" class="mt-1" data-confirm="นำภาพนี้ออก?">
                    <?= csrf_field() ?><input type="hidden" name="_method" value="DELETE">
                    <button type="submit" class="btn btn-sm btn-outline-danger w-100"><i class="bi bi-trash me-1"></i>นำออก</button>
                  </form>
                <?php endif; ?>
              </figure>
            </div>
          <?php endforeach; ?>
        </div>
        <?php if ($owner && count($media) < PublicationLookup::MAX_MEDIA): ?>
          <form method="post" action="<?= e(url($base . '/media')) ?>" enctype="multipart/form-data" class="row g-2 align-items-end" data-upload-progress data-max-bytes="<?= PublicationLookup::MAX_IMAGE_BYTES ?>">
            <?= csrf_field() ?>
            <div class="col-12 col-md-4"><label class="form-label small" for="m-image">ไฟล์ภาพ</label>
              <input type="file" id="m-image" name="image" required accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" class="form-control form-control-sm" data-max-bytes="<?= PublicationLookup::MAX_IMAGE_BYTES ?>"></div>
            <div class="col-6 col-md-2"><label class="form-label small" for="m-kind">ชนิด</label>
              <select id="m-kind" name="kind" class="form-select form-select-sm"><option value="image">ภาพ</option><option value="infographic">อินโฟกราฟิก</option></select></div>
            <div class="col-12 col-md-4"><label class="form-label small" for="m-alt">คำบรรยายภาพ <span class="text-danger">*</span></label>
              <input type="text" id="m-alt" name="alt_text" required maxlength="300" class="form-control form-control-sm"></div>
            <div class="col-6 col-md-2"><button type="submit" class="btn btn-sm btn-primary w-100"><i class="bi bi-upload me-1"></i>เพิ่ม</button></div>
            <div class="col-12 form-text">ห้ามใช้ภาพที่เห็นใบหน้าหรือชื่อของผู้เรียน · ระบบลบข้อมูลแฝงในภาพให้อัตโนมัติ</div>
            <div class="col-12" data-upload-progress-anchor></div>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="col-12 col-xl-4">
    <?php if ($owner && $status === 'requested'): ?>
      <div class="card shadow-sm mb-3">
        <div class="card-body">
          <p class="small mb-2"><i class="bi bi-hourglass-split me-1"></i>ส่งคำขอเมื่อ <?= e(thai_date((string) $pub['requested_at'])) ?> รอผู้อนุมัติเผยแพร่</p>
          <form method="post" action="<?= e(url($base . '/cancel')) ?>" data-confirm="ยกเลิกคำขอเผยแพร่?">
            <?= csrf_field() ?><button type="submit" class="btn btn-sm btn-outline-secondary">ยกเลิกคำขอ</button>
          </form>
        </div>
      </div>
    <?php endif; ?>

    <?php if ($approver && in_array($status, ['requested', 'published'], true)): ?>
      <form method="post" action="<?= e(url($base . '/decide')) ?>" class="card shadow-sm mb-3 border-primary">
        <?= csrf_field() ?>
        <div class="card-header fw-semibold"><i class="bi bi-clipboard-check me-1"></i>พิจารณาการเผยแพร่</div>
        <div class="card-body">
          <?php if ($status === 'requested'): ?>
            <ul class="small ps-3 mb-2">
              <li>ตรวจข้อความ ภาพ และไฟล์ PDF ว่าไม่มีข้อมูลส่วนบุคคลของผู้เรียน</li>
              <li>ผู้จัดทำยืนยัน PDPA เมื่อ <?= $pub['pdpa_confirmed_at'] ? e(thai_date((string) $pub['pdpa_confirmed_at'])) : '<span class="text-danger">ยังไม่ยืนยัน</span>' ?></li>
            </ul>
          <?php endif; ?>
          <label class="form-label small" for="d-note">เหตุผล (จำเป็นเมื่อไม่อนุมัติ/ถอน)</label>
          <textarea id="d-note" name="note" rows="2" maxlength="1000" class="form-control mb-2<?= error_for('note') ? ' is-invalid' : '' ?>"></textarea>
          <?php if ($e = error_for('note')): ?><div class="invalid-feedback d-block mb-2"><?= e($e) ?></div><?php endif; ?>
          <div class="d-flex flex-wrap gap-2">
            <?php if ($status === 'requested'): ?>
              <button type="submit" name="decision" value="publish" class="btn btn-success"<?= $ctx['final'] ? '' : ' disabled' ?>><i class="bi bi-globe2 me-1"></i>อนุมัติเผยแพร่</button>
              <button type="submit" name="decision" value="reject" class="btn btn-outline-danger">ไม่อนุมัติ</button>
            <?php else: ?>
              <button type="submit" name="decision" value="withdraw" class="btn btn-outline-dark"><i class="bi bi-eye-slash me-1"></i>ถอนการเผยแพร่</button>
            <?php endif; ?>
          </div>
        </div>
      </form>
    <?php elseif ($owner && $status === 'published'): ?>
      <form method="post" action="<?= e(url($base . '/decide')) ?>" class="card shadow-sm mb-3" data-confirm="ถอนผลงานนี้ออกจากหน้าสาธารณะ?">
        <?= csrf_field() ?><input type="hidden" name="decision" value="withdraw">
        <div class="card-body"><button type="submit" class="btn btn-sm btn-outline-dark"><i class="bi bi-eye-slash me-1"></i>ถอนการเผยแพร่ผลงานของฉัน</button></div>
      </form>
    <?php endif; ?>

    <?php if ($approver && $pub['id'] !== null): ?>
      <form method="post" action="<?= e(url($base . '/featured')) ?>" class="card shadow-sm mb-3" id="featured">
        <?= csrf_field() ?>
        <div class="card-header fw-semibold"><i class="bi bi-award me-1"></i>ผลงานเด่น / รางวัล</div>
        <div class="card-body">
          <div class="form-check form-switch mb-2">
            <input class="form-check-input" type="checkbox" role="switch" name="is_featured" value="1" id="f-featured"<?= $pub['is_featured'] ? ' checked' : '' ?>>
            <label class="form-check-label" for="f-featured">แสดงเป็นผลงานเด่นบนหน้าแรกสาธารณะ</label>
          </div>
          <label class="form-label small" for="f-award">รางวัลที่ได้รับ (ถ้ามี)</label>
          <input type="text" id="f-award" name="award_text" maxlength="300" class="form-control mb-2" value="<?= e((string) $pub['award_text']) ?>" placeholder="เช่น รางวัลชนะเลิศ ระดับเขตพื้นที่ ปี 2569">
          <button type="submit" class="btn btn-sm btn-outline-primary">บันทึก</button>
        </div>
      </form>
    <?php endif; ?>

    <div class="card shadow-sm mb-3">
      <div class="card-header"><i class="bi bi-shield-check me-1"></i>ข้อมูลที่ไม่เผยแพร่</div>
      <div class="card-body small">
        หน้าสาธารณะไม่แสดง จำนวน/รายชื่อผู้เรียน ไฟล์ฉบับร่าง ข้อเสนอแนะของผู้ตรวจ ลายเซ็น และอีเมลของผู้จัดทำ
        ผู้สนใจติดต่อผู้วิจัยผ่านแบบฟอร์มซึ่งส่งถึงกล่องแจ้งเตือนในระบบ
      </div>
    </div>
  </div>
</div>
<script src="<?= e(asset('js/upload-progress.js')) ?>" defer></script>
