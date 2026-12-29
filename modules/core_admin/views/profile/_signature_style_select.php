<?php
/**
 * ตัวเลือกรูปแบบที่ประทับในหน้าลงนาม (ใช้ร่วมกันทุกโมดูล) บันทึกลงโปรไฟล์ของผู้ลงนามทันที · ทำงานคู่กับ sign-placement.js
 * select ไม่มี name จึงไม่ถูกส่งไปกับฟอร์มลงนาม
 */
use Core\Auth;
use Modules\CoreAdmin\Services\SignatureService;

$current = SignatureService::style((int) Auth::id());
?>
<div class="mb-3">
  <div class="d-flex justify-content-between small">
    <label class="fw-semibold" for="sign-style">รูปแบบที่ประทับ</label>
    <a href="<?= e(url('/profile#signature')) ?>">จัดการลายเซ็น</a>
  </div>
  <select id="sign-style" class="form-select mt-1" autocomplete="off" data-sign-style data-url="<?= e(url('/profile/signature/style')) ?>" data-ready="<?= SignatureService::ready((int) Auth::id()) ? '1' : '0' ?>">
    <?php foreach (SignatureService::STYLES as $code => $label): ?>
      <option value="<?= e($code) ?>"<?= $code === $current ? ' selected' : '' ?>><?= e($label) ?></option>
    <?php endforeach; ?>
  </select>
  <div class="form-text">ระบบจำไว้ใช้ครั้งถัดไป ดูผลได้ที่ "ดูตัวอย่างหลังลงนาม"</div>
</div>
