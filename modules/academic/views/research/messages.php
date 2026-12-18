<?php

use Modules\Academic\Services\PublicationService;

/** @var array $items */
/** @var list<int> $unread */
?>
<nav aria-label="breadcrumb">
  <ol class="breadcrumb small mb-2">
    <li class="breadcrumb-item"><a href="<?= e(url('/academic/research')) ?>">งานวิจัยและพัฒนานวัตกรรม</a></li>
    <li class="breadcrumb-item"><a href="<?= e(url('/academic/research/publications?view=mine')) ?>">การเผยแพร่สู่สาธารณะ</a></li>
    <li class="breadcrumb-item active" aria-current="page">ข้อความจากผู้สนใจ</li>
  </ol>
</nav>
<h1 class="h4 mb-1">ข้อความจากผู้สนใจผลงาน</h1>
<p class="small text-body-secondary mb-3">ข้อความที่บุคคลทั่วไปส่งจากหน้าสาธารณะถึงผลงานของคุณ · อีเมลของคุณไม่ถูกเปิดเผย ตอบกลับเมื่อพร้อมทางอีเมลของผู้ส่ง</p>

<?php if ($items === []): ?>
  <div class="card shadow-sm"><div class="card-body text-body-secondary">ยังไม่มีข้อความ</div></div>
<?php endif; ?>
<?php foreach ($items as $m): ?>
  <div class="card shadow-sm mb-2<?= in_array((int) $m['id'], $unread, true) ? ' border-primary' : '' ?>" id="m<?= (int) $m['id'] ?>">
    <div class="card-body">
      <div class="d-flex flex-wrap align-items-start gap-2 mb-2">
        <div class="flex-grow-1 min-w-0">
          <div class="fw-semibold"><?= e($m['sender_name']) ?><?= $m['sender_org'] ? ' · ' . e($m['sender_org']) : '' ?>
            <?php if (in_array((int) $m['id'], $unread, true)): ?><span class="badge text-bg-primary ms-1">ใหม่</span><?php endif; ?></div>
          <div class="small text-body-secondary">เรื่อง <a href="<?= e(url(PublicationService::link((string) $m['doc_type'], (int) $m['doc_id']))) ?>"><?= e($m['title']) ?></a> · <?= e(thai_date((string) $m['created_at'])) ?></div>
        </div>
        <?php if ($m['sender_email'] !== ''): ?>
          <a class="btn btn-sm btn-outline-primary" href="mailto:<?= e(rawurlencode($m['sender_email'])) ?>?subject=<?= rawurlencode('ตอบกลับ: ' . $m['title']) ?>"><i class="bi bi-reply me-1"></i>ตอบกลับ <?= e($m['sender_email']) ?></a>
        <?php endif; ?>
        <form method="post" action="<?= e(url('/academic/research/messages/' . (int) $m['id'])) ?>" data-confirm="ลบข้อความนี้?" data-confirm-variant="delete">
          <?= csrf_field() ?><input type="hidden" name="_method" value="DELETE">
          <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="ลบข้อความ"><i class="bi bi-trash"></i></button>
        </form>
      </div>
      <div style="white-space: pre-line"><?= e($m['message']) ?></div>
    </div>
  </div>
<?php endforeach; ?>
