<?php

use Modules\CoreAdmin\Services\AffiliationService;

/** @var string $tab main|secondary|sub */
/** @var array<string, list<array>> $affiliations สังกัดบุคลากรแยกตามระดับ */
/** @var bool $canManage */
?>
<div class="mb-3">
  <h1 class="h4 mb-0">ข้อมูลฝ่าย</h1>
  <div class="small text-muted">สังกัดของบุคลากร 3 ระดับ: สังกัดหลัก → สังกัดรอง → สังกัดย่อย · ทุกรายการใช้เป็นฝ่าย/หน่วยสำหรับสิทธิ์ผู้ใช้งาน ปฏิทินกลาง ไฟล์ และรายงานด้วย · ปิดการใช้งานแล้วจะไม่แสดงในตัวเลือก (ข้อมูลที่บันทึกไว้แล้วยังคงอยู่)</div>
</div>

<ul class="nav nav-tabs mb-3 flex-nowrap overflow-x-auto overflow-y-hidden text-nowrap">
  <?php foreach (AffiliationService::LEVELS as $key => $label): ?>
    <li class="nav-item">
      <a class="nav-link<?= $tab === $key ? ' active' : '' ?>" href="<?= e(url('/departments?tab=' . $key)) ?>"<?= $tab === $key ? ' aria-current="page"' : '' ?>>
        <?= e($label) ?> <span class="badge rounded-pill text-bg-light border"><?= count($affiliations[$key]) ?></span>
      </a>
    </li>
  <?php endforeach; ?>
</ul>

<?= \Core\View::render('core_admin::departments/_affiliations', ['level' => $tab, 'affiliations' => $affiliations, 'canManage' => $canManage], null) ?>
<script src="<?= e(asset('js/departments.js')) ?>" defer></script>
