<?php

/**
 * ช่อง "รูปแบบที่ประทับเพิ่มเติม (ไม่บังคับ)" ในหน้าลงนาม: ติ๊กแล้วมีกรอบแยกให้ลากวางบน PDF (ทำงานคู่กับ sign-placement.js)
 * checkbox ไม่มี name: รายการที่เลือกและตำแหน่งส่งไปกับช่อง boxes
 * @var array{items: array<string, array{label: string, text: string}>, boxes: array<string, array>, order: int} $extras
 */
?>
<fieldset class="mb-3">
  <legend class="form-label small fw-semibold mb-1">รูปแบบที่ประทับเพิ่มเติม <span class="text-body-secondary fw-normal">(ไม่บังคับ)</span></legend>
  <div class="border rounded">
    <?php foreach ($extras['items'] as $kind => $item): $empty = $item['text'] === ''; ?>
      <div class="d-flex align-items-center gap-2 px-2 py-2 sign-extra-row">
        <div class="form-check mb-0 flex-grow-1 min-w-0">
          <input class="form-check-input" type="checkbox" id="sign-extra-<?= e($kind) ?>" autocomplete="off" data-sign-extra="<?= e($kind) ?>"<?= isset($extras['boxes'][$kind]) ? ' checked' : '' ?><?= $empty ? ' disabled' : '' ?>>
          <label class="form-check-label d-block" for="sign-extra-<?= e($kind) ?>">
            <span class="small fw-semibold d-block"><?= e($item['label']) ?></span>
            <span class="small text-body-secondary d-block text-break"><?= $empty ? 'ไม่มีข้อมูลในระบบ' : e($item['text']) ?></span>
          </label>
        </div>
        <span class="d-none text-nowrap" data-sign-extra-tools="<?= e($kind) ?>">
          <button type="button" class="btn btn-sm btn-outline-secondary" data-sign-here="<?= e($kind) ?>" title="ย้ายกรอบมาหน้าที่แสดงอยู่"><i class="bi bi-box-arrow-in-down" aria-hidden="true"></i><span class="visually-hidden">ย้ายกรอบ<?= e($item['label']) ?>มาหน้านี้</span></button>
          <button type="button" class="btn btn-sm btn-link px-1" data-sign-goto="<?= e($kind) ?>">ไปที่กรอบ<span class="visually-hidden"><?= e($item['label']) ?></span></button>
        </span>
      </div>
    <?php endforeach; ?>
  </div>
  <div class="form-text">เลือกแล้วลากกรอบไปวางบนเอกสาร แต่ละรายการมีกรอบแยกจากลายเซ็น</div>
</fieldset>
