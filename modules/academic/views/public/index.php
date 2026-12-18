<?php

use Core\View;
use Modules\Academic\Services\PublicationLookup;
use Modules\Academic\Services\PublicResearchService;
use Modules\Academic\Services\StudentLookup;

/** คลังงานวิจัยและนวัตกรรม (สาธารณะ) */
/** @var array $filters */
/** @var array{items: list<array>, total: int, page: int, pages: int} $result */
/** @var array $years */
/** @var array{total: int, views: int, downloads: int} $totals */

$query = static fn (array $over = []): string => '/research?' . http_build_query(array_filter(
    array_merge(['q' => $filters['q'], 'year' => $filters['year_id'] ?: '', 'category' => $filters['category'], 'disability' => $filters['disability'], 'sort' => $filters['sort'] === 'latest' ? '' : $filters['sort']], $over),
    static fn ($v): bool => $v !== '' && $v !== null && $v !== 0
));
$filtered = $filters['q'] !== '' || $filters['year_id'] > 0 || $filters['category'] !== '' || $filters['disability'] !== '';
$page = $result['page'];
$pages = $result['pages'];
$tiles = [
    ['journal-richtext', 'tone-1', $totals['total'], 'ผลงานที่เผยแพร่'],
    ['eye', 'tone-2', $totals['views'], 'ครั้งที่เข้าชม'],
    ['download', 'tone-3', $totals['downloads'], 'ครั้งที่ดาวน์โหลด'],
];
?>
<section class="card hero-card public-hero mb-3">
  <div class="card-body p-4 d-flex flex-wrap align-items-center gap-3">
    <div class="flex-grow-1 min-w-0">
      <h1 class="h3 mb-1"><span class="text-gradient">คลังงานวิจัย</span>และนวัตกรรม</h1>
      <p class="text-body-secondary mb-0">งานวิจัย วิจัยในชั้นเรียน สื่อนวัตกรรม และ Best Practice ด้านการศึกษาพิเศษ ที่ผ่านการตรวจและอนุมัติเผยแพร่ อ่านออนไลน์และดาวน์โหลดได้ฟรี</p>
    </div>
    <a href="<?= e(url('/research/stats')) ?>" class="btn btn-outline-primary"><i class="bi bi-bar-chart me-1" aria-hidden="true"></i>สถิติผลงาน</a>
  </div>
</section>

<section class="row g-2 g-md-3 mb-3" aria-label="สรุปจำนวนผลงาน">
  <?php foreach ($tiles as [$icon, $tone, $value, $label]): ?>
    <div class="col-4">
      <div class="card stat-card research-stat h-100"><div class="card-body d-flex flex-column flex-md-row align-items-center text-center text-md-start gap-2 gap-md-3 p-2 p-md-3">
        <span class="icon-3d <?= e($tone) ?>" aria-hidden="true"><i class="bi bi-<?= e($icon) ?>"></i></span>
        <div class="min-w-0"><div class="stat-value"><?= number_format((int) $value) ?></div><div class="stat-label"><?= e($label) ?></div></div>
      </div></div>
    </div>
  <?php endforeach; ?>
</section>

<form method="get" action="<?= e(url('/research')) ?>" class="card shadow-sm mb-3" role="search" aria-label="ค้นหาผลงาน">
  <div class="card-body row g-2 align-items-end">
    <div class="col-12 col-xl-3">
      <label class="form-label fw-semibold" for="r-q">ค้นหา</label>
      <input type="search" id="r-q" name="q" value="<?= e($filters['q']) ?>" maxlength="100" class="form-control" placeholder="ชื่อเรื่อง คำสำคัญ หรือชื่อผู้วิจัย">
    </div>
    <div class="col-6 col-md-3 col-xl-2">
      <label class="form-label fw-semibold" for="r-year">ปีการศึกษา</label>
      <select id="r-year" name="year" class="form-select">
        <option value="">ทุกปี</option>
        <?php foreach ($years as $y): ?>
          <option value="<?= (int) $y['id'] ?>"<?= (int) $y['id'] === $filters['year_id'] ? ' selected' : '' ?>><?= e($y['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-3 col-xl-2">
      <label class="form-label fw-semibold" for="r-category">ประเภท</label>
      <select id="r-category" name="category" class="form-select">
        <option value="">ทุกประเภท</option>
        <?php foreach (PublicationLookup::CATEGORIES as $k => $label): ?>
          <option value="<?= e($k) ?>"<?= $filters['category'] === $k ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-3 col-xl-2">
      <label class="form-label fw-semibold" for="r-disability">ความพิการ<span class="visually-hidden">ของกลุ่มเป้าหมาย</span></label>
      <select id="r-disability" name="disability" class="form-select">
        <option value="">ทุกประเภท</option>
        <?php foreach (StudentLookup::DISABILITY_TYPES as $k => $label): ?>
          <option value="<?= e($k) ?>"<?= $filters['disability'] === $k ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-3 col-xl-2">
      <label class="form-label fw-semibold" for="r-sort">เรียงตาม</label>
      <select id="r-sort" name="sort" class="form-select">
        <?php foreach (PublicResearchService::SORTS as $k => $label): ?>
          <option value="<?= e($k) ?>"<?= $filters['sort'] === $k ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-12 col-xl-1 d-grid">
      <button type="submit" class="btn btn-primary"><i class="bi bi-search me-1" aria-hidden="true"></i>ค้นหา</button>
    </div>
  </div>
</form>

<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <p class="mb-0" role="status">พบ <strong><?= number_format($result['total']) ?></strong> ผลงาน<?= $pages > 1 ? ' · หน้า ' . $page . '/' . $pages : '' ?></p>
  <?php if ($filtered): ?><a href="<?= e(url('/research')) ?>" class="btn btn-sm btn-link">ล้างตัวกรอง</a><?php endif; ?>
</div>

<?php if ($result['items'] === []): ?>
  <div class="card shadow-sm"><div class="card-body text-center text-body-secondary py-5">
    <i class="bi bi-search fs-1 d-block mb-2" aria-hidden="true"></i><?= $filtered ? 'ไม่พบผลงานตามเงื่อนไขที่ค้นหา' : 'ยังไม่มีผลงานที่เผยแพร่' ?>
  </div></div>
<?php else: ?>
  <div class="row g-3 mb-3">
    <?php foreach ($result['items'] as $item): ?>
      <div class="col-12 col-sm-6 col-lg-4 col-xxl-3"><?= View::render('academic::public/_card', ['item' => $item, 'headingTag' => 'h2'], null) ?></div>
    <?php endforeach; ?>
  </div>
  <?php if ($pages > 1): ?>
    <nav aria-label="เลขหน้า">
      <ul class="pagination flex-wrap justify-content-center">
        <li class="page-item<?= $page <= 1 ? ' disabled' : '' ?>"><a class="page-link" href="<?= e(url($query(['page' => $page - 1]))) ?>" rel="prev"<?= $page <= 1 ? ' tabindex="-1" aria-disabled="true"' : '' ?>>ก่อนหน้า</a></li>
        <?php for ($i = max(1, $page - 2); $i <= min($pages, $page + 2); $i++): ?>
          <li class="page-item<?= $i === $page ? ' active' : '' ?>"><a class="page-link" href="<?= e(url($query(['page' => $i]))) ?>"<?= $i === $page ? ' aria-current="page"' : '' ?>><?= $i ?></a></li>
        <?php endfor; ?>
        <li class="page-item<?= $page >= $pages ? ' disabled' : '' ?>"><a class="page-link" href="<?= e(url($query(['page' => $page + 1]))) ?>" rel="next"<?= $page >= $pages ? ' tabindex="-1" aria-disabled="true"' : '' ?>>ถัดไป</a></li>
      </ul>
    </nav>
  <?php endif; ?>
<?php endif; ?>
