<?php

use Modules\Academic\Services\PublicationLookup;

/** สถิติผลงานที่เผยแพร่ (สาธารณะ: ตัวเลขรวมเท่านั้น) */
/** @var array{total: int, views: int, downloads: int, by_year: list<array>, by_category: array<string, int>} $stats */

$cats = PublicationLookup::CATEGORIES;
$maxCat = max(1, ...array_values($stats['by_category']));
$maxYear = max(1, ...array_map(static fn (array $y): int => $y['total'], $stats['by_year'] ?: [['total' => 0]]));
?>
<nav aria-label="breadcrumb">
  <ol class="breadcrumb small mb-2">
    <li class="breadcrumb-item"><a href="<?= e(url('/')) ?>">หน้าแรก</a></li>
    <li class="breadcrumb-item"><a href="<?= e(url('/research')) ?>">คลังงานวิจัยและนวัตกรรม</a></li>
    <li class="breadcrumb-item active" aria-current="page">สถิติ</li>
  </ol>
</nav>
<h1 class="h3 mb-3">สถิติผลงานวิจัยและนวัตกรรม</h1>

<div class="row g-3">
  <section class="col-12 col-lg-5" aria-labelledby="h-by-cat">
    <div class="card shadow-sm h-100">
      <div class="card-header" id="h-by-cat"><i class="bi bi-tags me-1" aria-hidden="true"></i>แยกตามประเภท</div>
      <div class="card-body">
        <ul class="list-unstyled mb-0">
          <?php foreach ($cats as $k => $label): $n = (int) ($stats['by_category'][$k] ?? 0); ?>
            <li class="mb-3">
              <div class="d-flex justify-content-between small mb-1"><a href="<?= e(url('/research?category=' . $k)) ?>"><?= e($label) ?></a><strong><?= number_format($n) ?> ผลงาน</strong></div>
              <div class="stat-bar" aria-hidden="true"><span style="width: <?= round($n / $maxCat * 100, 1) ?>%"></span></div>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>
  </section>
  <section class="col-12 col-lg-7" aria-labelledby="h-by-year">
    <div class="card shadow-sm h-100">
      <div class="card-header" id="h-by-year"><i class="bi bi-calendar3 me-1" aria-hidden="true"></i>แยกตามปีการศึกษา</div>
      <?php if ($stats['by_year'] === []): ?>
        <div class="card-body text-body-secondary">ยังไม่มีผลงานที่เผยแพร่</div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <caption class="visually-hidden">จำนวนผลงานที่เผยแพร่ แยกตามปีการศึกษาและประเภท</caption>
            <thead><tr><th scope="col">ปีการศึกษา</th><?php foreach ($cats as $label): ?><th scope="col" class="text-end"><?= e($label) ?></th><?php endforeach; ?><th scope="col" class="text-end">รวม</th><th scope="col" style="min-width: 6rem"><span class="visually-hidden">สัดส่วน</span></th></tr></thead>
            <tbody>
              <?php foreach (array_reverse($stats['by_year']) as $y): ?>
                <tr>
                  <th scope="row"><a href="<?= e(url('/research?year=' . (int) $y['id'])) ?>"><?= e($y['name']) ?></a></th>
                  <?php foreach (array_keys($cats) as $k): ?><td class="text-end"><?= number_format((int) $y['categories'][$k]) ?></td><?php endforeach; ?>
                  <td class="text-end fw-semibold"><?= number_format((int) $y['total']) ?></td>
                  <td><div class="stat-bar" aria-hidden="true"><span style="width: <?= round($y['total'] / $maxYear * 100, 1) ?>%"></span></div></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </section>
</div>
