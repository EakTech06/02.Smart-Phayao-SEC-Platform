<?php

/** การ์ดผลงานบนหน้าสาธารณะ */
/** @var array $item */
/** @var string $headingTag */

$headingTag ??= 'h2';
$link = url('/research/' . (int) $item['id']);
?>
<article class="card research-card h-100 shadow-sm">
  <?php if ($item['cover_path']): ?>
    <img src="<?= e($link . '/cover') ?>" alt="<?= e($item['cover_alt'] ?: $item['title']) ?>" class="research-cover" loading="lazy" decoding="async">
  <?php else: ?>
    <div class="research-cover-placeholder" aria-hidden="true"><i class="bi bi-<?= $item['public_category'] === 'innovation' ? 'lightbulb' : ($item['public_category'] === 'best_practice' ? 'award' : 'journal-text') ?>"></i></div>
  <?php endif; ?>
  <div class="card-body d-flex flex-column">
    <div class="d-flex flex-wrap gap-1 mb-2">
      <span class="badge rounded-pill text-bg-primary"><?= e($item['category_label']) ?></span>
      <?php if ($item['award_text']): ?><span class="badge rounded-pill text-bg-warning"><i class="bi bi-trophy-fill me-1" aria-hidden="true"></i>ได้รับรางวัล</span><?php endif; ?>
    </div>
    <<?= $headingTag ?> class="h6 research-card-title mb-2"><a href="<?= e($link) ?>" class="stretched-link text-body-emphasis text-decoration-none"><?= e($item['title']) ?></a></<?= $headingTag ?>>
    <p class="small text-body-secondary mb-2"><i class="bi bi-person me-1" aria-hidden="true"></i><span class="visually-hidden">ผู้วิจัย: </span><?= e($item['owner_name']) ?>
      · <span class="visually-hidden">ปีการศึกษา </span><?= e($item['year_name']) ?></p>
    <?php if ($item['excerpt'] !== ''): ?><p class="small research-excerpt mb-3"><?= e($item['excerpt']) ?></p><?php endif; ?>
    <div class="mt-auto small text-body-secondary d-flex gap-3">
      <span><i class="bi bi-eye me-1" aria-hidden="true"></i><?= number_format((int) $item['view_count']) ?><span class="visually-hidden"> ครั้งที่เข้าชม</span></span>
      <span><i class="bi bi-download me-1" aria-hidden="true"></i><?= number_format((int) $item['download_count']) ?><span class="visually-hidden"> ครั้งที่ดาวน์โหลด</span></span>
    </div>
  </div>
</article>
