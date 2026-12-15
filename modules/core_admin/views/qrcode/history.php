<?php
/** @var array{rows:list<array>,total:int,page:int,pages:int} $result */
/** @var array{q:string,type:string,mode:string,status:string,owner:string,page:int} $filters */
/** @var array<string, string> $modes */
/** @var array<string, array{0:string,1:string}> $types */
/** @var array<string, string> $statuses */
/** @var bool $canViewAll */
/** @var bool $canCreate */

use Modules\CoreAdmin\Services\QrCodeRecordService;

$qrActive = 'history';
require __DIR__ . '/_nav.php';
$query = static function (array $override) use ($filters): string {
    $q = array_filter(array_merge($filters, $override), static fn ($v): bool => $v !== '' && $v !== null && $v !== 1);

    return url('/qrcode/history' . ($q !== [] ? '?' . http_build_query($q) : ''));
};
$hasFilter = $filters['q'] !== '' || $filters['type'] !== '' || $filters['mode'] !== '' || $filters['status'] !== '' || $filters['owner'] !== '';
$thumb = static function (array $row): string {
    try {
        return QrCodeRecordService::renderer($row)->svg(128, 'QR Code: ' . $row['name']);
    } catch (\Throwable) {
        return '<i class="bi bi-exclamation-triangle text-warning fs-3"></i>';
    }
};
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
  <h1 class="h4 mb-0"><i class="bi bi-clock-history me-2"></i>ประวัติ QR Code</h1>
  <?php if ($canCreate): ?>
    <a href="<?= e(url('/qrcode/create')) ?>" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>สร้าง QR Code</a>
  <?php endif; ?>
</div>

<form method="get" action="<?= e(url('/qrcode/history')) ?>" class="card shadow-sm mb-3" role="search">
  <div class="card-body row g-2 align-items-end">
    <div class="col-12 col-md">
      <label class="form-label small" for="f-q">ค้นหา</label>
      <input id="f-q" name="q" type="search" class="form-control" maxlength="100" value="<?= e($filters['q']) ?>" placeholder="ชื่อ รายละเอียด หรือปลายทาง">
    </div>
    <div class="col-6 col-md-3 col-xl-2">
      <label class="form-label small" for="f-type">ประเภท</label>
      <select id="f-type" name="type" class="form-select">
        <option value="">ทุกประเภท</option>
        <?php foreach ($types as $key => [$label]): ?>
          <option value="<?= e($key) ?>"<?= $filters['type'] === $key ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label small" for="f-mode">รูปแบบ</label>
      <select id="f-mode" name="mode" class="form-select">
        <option value="">ทุกรูปแบบ</option>
        <?php foreach ($modes as $key => $label): ?>
          <option value="<?= e($key) ?>"<?= $filters['mode'] === $key ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label small" for="f-status">สถานะ</label>
      <select id="f-status" name="status" class="form-select">
        <option value="">ทุกสถานะ</option>
        <?php foreach ($statuses as $key => $label): ?>
          <option value="<?= e($key) ?>"<?= $filters['status'] === $key ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php if ($canViewAll): ?>
      <div class="col-6 col-md-2">
        <label class="form-label small" for="f-owner">ผู้สร้าง</label>
        <select id="f-owner" name="owner" class="form-select">
          <option value="">ทุกคน</option>
          <option value="mine"<?= $filters['owner'] === 'mine' ? ' selected' : '' ?>>ของฉัน</option>
        </select>
      </div>
    <?php endif; ?>
    <div class="col-6 col-md-auto d-flex gap-2">
      <button type="submit" class="btn btn-primary"><i class="bi bi-search me-1"></i>ค้นหา</button>
      <?php if ($hasFilter): ?><a href="<?= e(url('/qrcode/history')) ?>" class="btn btn-outline-secondary">ล้าง</a><?php endif; ?>
    </div>
  </div>
</form>

<?php if ($result['rows'] === []): ?>
  <div class="card shadow-sm"><div class="card-body text-center text-body-secondary py-5">
    <i class="bi bi-inbox fs-1 d-block mb-2"></i><?= $hasFilter ? 'ไม่พบ QR Code ตามเงื่อนไขที่ค้นหา' : 'ยังไม่มี QR Code ที่บันทึกไว้' ?>
  </div></div>
<?php else: ?>
  <div class="card shadow-sm">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead>
          <tr>
            <th scope="col" style="width:76px">QR</th>
            <th scope="col">ชื่อ / ปลายทาง</th>
            <th scope="col" class="d-none d-md-table-cell">ประเภท / รูปแบบ</th>
            <?php if ($canViewAll): ?><th scope="col" class="d-none d-lg-table-cell">ผู้สร้าง</th><?php endif; ?>
            <th scope="col" class="d-none d-lg-table-cell">แก้ไขล่าสุด</th>
            <th scope="col">สถานะ</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($result['rows'] as $row): ?>
            <tr>
              <td><a href="<?= e(url('/qrcode/' . (int) $row['id'])) ?>" class="d-block qr-thumb" aria-label="ดูรายละเอียด <?= e($row['name']) ?>"><?= $thumb($row) ?></a></td>
              <td class="text-break">
                <a href="<?= e(url('/qrcode/' . (int) $row['id'])) ?>" class="fw-semibold text-decoration-none"><?= e($row['name']) ?></a>
                <div class="small text-body-secondary text-truncate" style="max-width:28rem"><?= e($row['destination']) ?></div>
                <div class="small text-body-secondary d-md-none"><?= e($types[$row['qr_type']][0] ?? $row['qr_type']) ?></div>
              </td>
              <td class="d-none d-md-table-cell small"><i class="bi bi-<?= e($types[$row['qr_type']][1] ?? 'qr-code') ?> me-1"></i><?= e($types[$row['qr_type']][0] ?? $row['qr_type']) ?>
                <div class="mt-1">
                  <?php if ($row['mode'] === 'dynamic'): ?>
                    <span class="badge text-bg-info">Dynamic</span> <span class="text-body-secondary" title="จำนวนการสแกน"><i class="bi bi-broadcast me-1"></i><?= number_format((int) $row['scan_count']) ?> ครั้ง</span>
                  <?php else: ?>
                    <span class="badge text-bg-light border">Static</span>
                  <?php endif; ?>
                </div>
              </td>
              <?php if ($canViewAll): ?>
                <td class="d-none d-lg-table-cell small"><?= e($row['creator_name'] !== '' ? $row['creator_name'] : (string) ($row['creator_username'] ?? '-')) ?></td>
              <?php endif; ?>
              <td class="d-none d-lg-table-cell small text-nowrap"><?= e(thai_date((string) ($row['updated_at'] ?? $row['created_at']))) ?></td>
              <td><span class="badge <?= $row['status'] === 'active' ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= e($statuses[$row['status']] ?? $row['status']) ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <?php if ($result['pages'] > 1): ?>
    <nav class="mt-3" aria-label="หน้า">
      <ul class="pagination pagination-sm justify-content-center flex-wrap">
        <li class="page-item<?= $result['page'] <= 1 ? ' disabled' : '' ?>"><a class="page-link" href="<?= e($query(['page' => $result['page'] - 1])) ?>" aria-label="ก่อนหน้า">&laquo;</a></li>
        <?php for ($i = max(1, $result['page'] - 3); $i <= min($result['pages'], $result['page'] + 3); $i++): ?>
          <li class="page-item<?= $i === $result['page'] ? ' active' : '' ?>"><a class="page-link" href="<?= e($query(['page' => $i])) ?>"<?= $i === $result['page'] ? ' aria-current="page"' : '' ?>><?= $i ?></a></li>
        <?php endfor; ?>
        <li class="page-item<?= $result['page'] >= $result['pages'] ? ' disabled' : '' ?>"><a class="page-link" href="<?= e($query(['page' => $result['page'] + 1])) ?>" aria-label="ถัดไป">&raquo;</a></li>
      </ul>
    </nav>
  <?php endif; ?>
  <div class="small text-body-secondary text-center mt-2">ทั้งหมด <?= number_format($result['total']) ?> รายการ · หน้า <?= $result['page'] ?> / <?= $result['pages'] ?></div>
<?php endif; ?>
