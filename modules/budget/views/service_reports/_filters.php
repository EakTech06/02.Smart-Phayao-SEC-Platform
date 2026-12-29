<?php

use Modules\Budget\Services\ServiceReportLookup;

/**
 * ตัวกรองร่วมของ Dashboard และรายงาน ปว.
 * @var array $filters
 * @var array $options
 * @var string $action path ของฟอร์ม
 * @var array $hidden ค่าที่ส่งต่อ (เช่น type ของรายงาน)
 */
$hidden ??= [];
$sel = static fn (string $key, int|string $value): string => (string) $filters[$key] === (string) $value ? ' selected' : '';
?>
<form method="get" action="<?= e(url($action)) ?>" class="card shadow-sm mb-3 d-print-none">
  <?php foreach ($hidden as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e((string) $v) ?>"><?php endforeach; ?>
  <div class="card-body row g-2 align-items-end">
    <div class="col-6 col-md-3 col-xl-2">
      <label class="form-label small" for="f-month">เดือน</label>
      <select id="f-month" name="month" class="form-select form-select-sm">
        <option value="0">ทุกเดือน</option>
        <?php foreach (THAI_MONTHS as $n => $label): ?><?php if ($n < 1) { continue; } ?>
          <option value="<?= (int) $n ?>"<?= $sel('month', $n) ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-3 col-xl-2">
      <label class="form-label small" for="f-year">ปี พ.ศ.</label>
      <select id="f-year" name="year_be" class="form-select form-select-sm">
        <option value="0">ทุกปี</option>
        <?php foreach ($options['years_be'] as $y): ?><option value="<?= (int) $y ?>"<?= $sel('year_be', $y) ?>><?= (int) $y ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-3 col-xl-2">
      <label class="form-label small" for="f-ay">ปีการศึกษา</label>
      <select id="f-ay" name="academic_year_id" class="form-select form-select-sm">
        <option value="0">ทั้งหมด</option>
        <?php foreach ($options['academic_years'] as $y): ?><option value="<?= (int) $y['id'] ?>"<?= $sel('academic_year_id', (int) $y['id']) ?>><?= e($y['name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-3 col-xl-2">
      <label class="form-label small" for="f-fy">ปีงบประมาณ</label>
      <select id="f-fy" name="fiscal_year_id" class="form-select form-select-sm">
        <option value="0">ทั้งหมด</option>
        <?php foreach ($options['fiscal_years'] as $y): ?><option value="<?= (int) $y['id'] ?>"<?= $sel('fiscal_year_id', (int) $y['id']) ?>><?= e($y['name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
      <label class="form-label small" for="f-loc">หน่วยบริการ</label>
      <select id="f-loc" name="service_location_id" class="form-select form-select-sm">
        <option value="0">ทั้งหมด</option>
        <?php foreach ($options['locations'] as $l): ?><option value="<?= (int) $l['id'] ?>"<?= $sel('service_location_id', (int) $l['id']) ?>><?= e($l['name_th']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
      <label class="form-label small" for="f-room">ห้องบริการ</label>
      <select id="f-room" name="service_room_id" class="form-select form-select-sm">
        <option value="0">ทั้งหมด</option>
        <?php foreach ($options['rooms'] as $r): ?><option value="<?= (int) $r['id'] ?>"<?= $sel('service_room_id', (int) $r['id']) ?>><?= e($r['room_code'] . ' ' . $r['room_name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-4 col-xl-3">
      <label class="form-label small" for="f-teacher">ครู</label>
      <select id="f-teacher" name="employee_id" class="form-select form-select-sm">
        <option value="0">ทุกคน</option>
        <?php foreach ($options['teachers'] as $t): ?><option value="<?= (int) $t['id'] ?>"<?= $sel('employee_id', (int) $t['id']) ?>><?= e($t['name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
      <label class="form-label small" for="f-status">สถานะรายงาน</label>
      <select id="f-status" name="status" class="form-select form-select-sm">
        <option value="">ทุกสถานะ</option>
        <?php foreach (ServiceReportLookup::STATUSES as $k => [$label]): ?><option value="<?= e($k) ?>"<?= $sel('status', $k) ?>><?= e($label) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-12 col-md-4 col-xl-3 d-flex gap-2">
      <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-funnel me-1"></i>กรอง</button>
      <a href="<?= e(url($action . ($hidden !== [] ? '?' . http_build_query($hidden) : ''))) ?>" class="btn btn-sm btn-outline-secondary">ล้างตัวกรอง</a>
    </div>
  </div>
</form>
