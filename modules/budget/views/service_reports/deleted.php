<?php

use Modules\Budget\Services\ServiceReportLookup;

/** @var array $rows รายงานที่ลบ (ใหม่ → เก่า) */

$base = ServiceReportLookup::BASE_URL;
$errs = errors();
$firstError = $errs !== [] ? (string) (array_values($errs)[0][0] ?? '') : '';
?>
<nav aria-label="breadcrumb"><ol class="breadcrumb small mb-2">
  <li class="breadcrumb-item"><a href="<?= e(url($base)) ?>">ข้อมูลการเข้ารับบริการ (ปว.)</a></li>
  <li class="breadcrumb-item active" aria-current="page">รายงานที่ลบ</li>
</ol></nav>
<h1 class="h4 mb-1">รายงานที่ลบ</h1>
<p class="small text-muted">กู้คืนแล้วรายงานจะกลับมาพร้อมสถานะ ลายเซ็น และประวัติเดิม</p>

<?php if ($firstError !== ''): ?><div class="alert alert-danger"><?= e($firstError) ?></div><?php endif; ?>

<div class="card shadow-sm">
  <?php if ($rows === []): ?>
    <div class="card-body text-muted">ไม่มีรายงานที่ลบ</div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light"><tr><th>เดือนที่รายงาน</th><th>ครู / ห้องบริการ</th><th>สถานะก่อนลบ</th><th>ลบเมื่อ / โดย</th><th>เหตุผล</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td class="text-nowrap fw-semibold"><?= e(ServiceReportLookup::monthLabel((string) $r['report_month'])) ?></td>
              <td><?= e($r['teacher_name']) ?><br><span class="small text-muted"><?= e($r['room_name']) ?></span></td>
              <td><?= ServiceReportLookup::statusBadge((string) $r['status']) ?>
                <div class="small text-muted"><?= $r['doc_no'] !== null ? e($r['doc_no']) . ' · ' : '' ?>ลายเซ็น <?= (int) $r['signature_count'] ?> ลำดับ</div></td>
              <td class="small text-nowrap"><?= e(thai_date((string) $r['deleted_at'])) ?><br><span class="text-muted"><?= e((string) ($r['deleted_by_name'] ?? '-')) ?></span></td>
              <td class="small" style="white-space: pre-line"><?= e((string) $r['delete_reason']) ?></td>
              <td class="text-end text-nowrap">
                <?php if ((int) $r['has_new'] === 1): ?>
                  <a href="<?= e(url($base . '/assignments/' . (int) $r['assignment_id'])) ?>" class="small" title="ต้องลบฉบับใหม่ก่อนจึงกู้คืนฉบับนี้ได้">มีฉบับใหม่แล้ว</a>
                <?php else: ?>
                  <form method="post" action="<?= e(url($base . '/reports/' . (int) $r['id'] . '/restore')) ?>" class="d-inline" data-confirm="กู้คืนรายงานฉบับนี้?">
                    <?= csrf_field() ?><button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-counterclockwise me-1"></i>กู้คืน</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
