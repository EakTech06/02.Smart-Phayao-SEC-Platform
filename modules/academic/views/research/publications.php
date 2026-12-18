<?php

use Modules\Academic\Services\PublicationLookup;
use Modules\Academic\Services\PublicationService;

/** @var array $items */
/** @var array<string, int> $counts */
/** @var string $status */
/** @var bool $mine */
/** @var bool $approver */

$q = static fn (string $s): string => url('/academic/research/publications?' . http_build_query(array_filter(['view' => $mine && $approver ? 'mine' : '', 'status' => $s])));
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div>
    <nav aria-label="breadcrumb"><ol class="breadcrumb small mb-1">
      <li class="breadcrumb-item"><a href="<?= e(url('/academic/research')) ?>">งานวิจัยและพัฒนานวัตกรรม</a></li>
      <li class="breadcrumb-item active" aria-current="page">การเผยแพร่สู่สาธารณะ</li>
    </ol></nav>
    <h1 class="h4 mb-0"><?= $mine ? 'การเผยแพร่ผลงานของฉัน' : 'อนุมัติเผยแพร่ผลงานสู่สาธารณะ' ?></h1>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <?php if ($approver): ?>
      <div class="btn-group" role="group" aria-label="มุมมอง">
        <a href="<?= e(url('/academic/research/publications')) ?>" class="btn btn-outline-primary<?= !$mine ? ' active' : '' ?>">ทั้งหมด</a>
        <a href="<?= e(url('/academic/research/publications?view=mine')) ?>" class="btn btn-outline-primary<?= $mine ? ' active' : '' ?>">เฉพาะของฉัน</a>
      </div>
    <?php endif; ?>
    <?php $unreadMsg = Modules\Academic\Services\PublicContactService::unreadCount(); ?>
    <a href="<?= e(url('/academic/research/messages')) ?>" class="btn btn-outline-primary"><i class="bi bi-envelope me-1"></i>ข้อความจากผู้สนใจ<?php if ($unreadMsg > 0): ?> <span class="badge text-bg-danger"><?= $unreadMsg ?></span><?php endif; ?></a>
    <a href="<?= e(url('/research')) ?>" target="_blank" rel="noopener" class="btn btn-outline-secondary"><i class="bi bi-globe2 me-1"></i>หน้าสาธารณะ</a>
  </div>
</div>

<p class="small text-body-secondary">ผลงานที่เผยแพร่ได้: งานวิจัยที่ผ่านการตรวจฉบับสมบูรณ์ และสื่อนวัตกรรมที่เสร็จสมบูรณ์
  · เริ่มจากหน้ารายละเอียดของงาน &gt; "ข้อมูลเผยแพร่สู่สาธารณะ"</p>

<ul class="nav nav-pills flex-wrap gap-1 mb-3">
  <li class="nav-item"><a class="nav-link<?= $status === '' ? ' active' : '' ?>" href="<?= e($q('')) ?>">ทั้งหมด <span class="badge text-bg-light"><?= array_sum($counts) ?></span></a></li>
  <?php foreach (PublicationLookup::STATUSES as $key => [$label]): ?>
    <li class="nav-item"><a class="nav-link<?= $status === $key ? ' active' : '' ?>" href="<?= e($q($key)) ?>"<?= $status === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?> <span class="badge text-bg-light"><?= (int) ($counts[$key] ?? 0) ?></span></a></li>
  <?php endforeach; ?>
</ul>

<div class="card shadow-sm">
  <?php if ($items === []): ?>
    <div class="card-body text-body-secondary">ไม่มีรายการ</div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead><tr><th>ผลงาน</th><th>หมวด</th><th>ผู้จัดทำ</th><th>สถานะ</th><th class="text-end">เข้าชม/ดาวน์โหลด</th></tr></thead>
        <tbody>
          <?php foreach ($items as $r): ?>
            <tr>
              <td style="min-width: 16rem">
                <a href="<?= e(url(PublicationService::link((string) $r['doc_type'], (int) $r['doc_id']))) ?>" class="fw-semibold"><?= e($r['title']) ?></a>
                <div class="small text-body-secondary"><?= e(PublicationLookup::DOC_TYPES[$r['doc_type']]) ?> · <?= e($r['type_name']) ?> · <?= e($r['year_name']) ?>
                  <?php if ($r['is_featured']): ?> · <span class="text-warning-emphasis"><i class="bi bi-star-fill"></i> ผลงานเด่น</span><?php endif; ?>
                  <?php if (!$r['is_final']): ?> · <span class="text-danger">งานต้นทางไม่อยู่ในสถานะผ่านการตรวจ</span><?php endif; ?></div>
              </td>
              <td><?= e(PublicationLookup::CATEGORIES[$r['public_category']] ?? '-') ?></td>
              <td><?= e($r['owner_name']) ?></td>
              <td><?= PublicationLookup::statusBadge((string) $r['status']) ?>
                <?php if ($r['requested_at'] && $r['status'] === 'requested'): ?><div class="small text-body-secondary"><?= e(thai_date((string) $r['requested_at'])) ?></div><?php endif; ?></td>
              <td class="text-end text-nowrap"><?= number_format((int) $r['view_count']) ?> / <?= number_format((int) $r['download_count']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
