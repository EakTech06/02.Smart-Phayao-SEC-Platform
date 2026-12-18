<?php

use Modules\Academic\Services\PublicationLookup;
use Modules\Academic\Services\PublicationService;

/** การ์ดสถานะการเผยแพร่สู่สาธารณะ บนหน้ารายละเอียดงานวิจัย/สื่อนวัตกรรม */
/** @var string $pubDoc research | innovation */
/** @var int $pubDocId */
/** @var bool $pubOwner */
/** @var bool $pubFinal งานผ่านการตรวจขั้นสุดท้ายแล้ว */

$pubSummary = PublicationService::summary($pubDoc, $pubDocId);
$pubApprover = PublicationService::canPublish();
if (!($pubOwner || $pubApprover) || (!$pubFinal && $pubSummary === null)) {
    return;
}
$pubStatus = (string) ($pubSummary['status'] ?? 'draft');
?>
<div class="card shadow-sm mb-3 border-success-subtle" id="publication">
  <div class="card-header fw-semibold d-flex align-items-center gap-2"><i class="bi bi-globe2"></i>เผยแพร่สู่สาธารณะ
    <span class="ms-auto"><?= PublicationLookup::statusBadge($pubStatus) ?></span></div>
  <div class="card-body small">
    <?php if ($pubStatus === 'published' && $pubFinal): ?>
      <p class="mb-2">แสดงบนหน้าสาธารณะแล้ว · เข้าชม <?= number_format((int) $pubSummary['view_count']) ?> · ดาวน์โหลด <?= number_format((int) $pubSummary['download_count']) ?></p>
    <?php elseif (!$pubFinal): ?>
      <p class="mb-2 text-danger">งานไม่อยู่ในสถานะผ่านการตรวจขั้นสุดท้าย จึงไม่แสดงบนหน้าสาธารณะ</p>
    <?php elseif ($pubSummary === null): ?>
      <p class="mb-2">งานผ่านการตรวจแล้ว เผยแพร่ให้บุคคลทั่วไปอ่านได้ โดยกรอกบทคัดย่อ วัตถุประสงค์ สรุปผล และยืนยันการคุ้มครองข้อมูลผู้เรียน (PDPA)</p>
    <?php endif; ?>
    <div class="d-flex flex-wrap gap-2">
      <a href="<?= e(url(PublicationService::link($pubDoc, $pubDocId))) ?>" class="btn btn-sm btn-success"><i class="bi bi-pencil-square me-1"></i><?= $pubOwner ? 'ข้อมูลเผยแพร่สู่สาธารณะ' : 'พิจารณาการเผยแพร่' ?></a>
      <?php if ($pubStatus === 'published' && $pubFinal): ?>
        <a href="<?= e(url('/research/' . (int) $pubSummary['id'])) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success"><i class="bi bi-box-arrow-up-right me-1"></i>ดูหน้าสาธารณะ</a>
      <?php endif; ?>
    </div>
  </div>
</div>
