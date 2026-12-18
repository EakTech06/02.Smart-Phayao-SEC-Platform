<?php

/** แบบฟอร์มติดต่อผู้วิจัย (ไม่เปิดเผยอีเมลผู้วิจัย) */
/** @var array $pub */
/** @var array{question: string, token: string} $contact */
/** @var callable $old */

$id = (int) $pub['id'];
$field = static function (string $name): array {
    $err = error_for($name);

    return [$err !== null ? ' is-invalid' : '', $err !== null ? '<div class="invalid-feedback d-block" id="c-' . e($name) . '-err">' . e($err) . '</div>' : '', $err !== null ? ' aria-invalid="true" aria-describedby="c-' . e($name) . '-err"' : ''];
};
?>
<section class="card shadow-sm mb-3 contact-card" id="contact" aria-labelledby="h-contact">
  <div class="card-header" id="h-contact"><i class="bi bi-envelope me-1" aria-hidden="true"></i>ติดต่อผู้วิจัย / ข้อเสนอแนะ</div>
  <form method="post" action="<?= e(url('/research/' . $id . '/contact')) ?>" class="card-body" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= e($contact['token']) ?>">
    <p class="small text-body-secondary">ข้อความจะส่งถึงผู้วิจัยผ่านระบบ ผู้วิจัยจะตอบกลับทางอีเมลของท่าน (ระบบไม่เปิดเผยอีเมลของผู้วิจัย)</p>
    <div class="hp-field" aria-hidden="true">
      <label for="c-website">เว็บไซต์ (เว้นว่าง)</label>
      <input type="text" id="c-website" name="website" tabindex="-1" autocomplete="off">
    </div>
    <?php [$cls, $msg, $aria] = $field('name'); ?>
    <div class="mb-2">
      <label class="form-label small fw-semibold" for="c-name">ชื่อ-นามสกุล <span class="text-danger" aria-hidden="true">*</span></label>
      <input type="text" id="c-name" name="name" required maxlength="150" autocomplete="name" class="form-control form-control-sm<?= $cls ?>" value="<?= e($old('name')) ?>"<?= $aria ?>>
      <?= $msg ?>
    </div>
    <?php [$cls, $msg, $aria] = $field('email'); ?>
    <div class="mb-2">
      <label class="form-label small fw-semibold" for="c-email">อีเมลสำหรับตอบกลับ <span class="text-danger" aria-hidden="true">*</span></label>
      <input type="email" id="c-email" name="email" required maxlength="191" autocomplete="email" class="form-control form-control-sm<?= $cls ?>" value="<?= e($old('email')) ?>"<?= $aria ?>>
      <?= $msg ?>
    </div>
    <?php [$cls, $msg, $aria] = $field('org'); ?>
    <div class="mb-2">
      <label class="form-label small fw-semibold" for="c-org">หน่วยงาน/สถานศึกษา</label>
      <input type="text" id="c-org" name="org" maxlength="200" autocomplete="organization" class="form-control form-control-sm<?= $cls ?>" value="<?= e($old('org')) ?>"<?= $aria ?>>
      <?= $msg ?>
    </div>
    <?php [$cls, $msg, $aria] = $field('message'); ?>
    <div class="mb-2">
      <label class="form-label small fw-semibold" for="c-message">ข้อความ <span class="text-danger" aria-hidden="true">*</span></label>
      <textarea id="c-message" name="message" required minlength="10" maxlength="2000" rows="4" class="form-control form-control-sm<?= $cls ?>"<?= $aria ?>><?= e($old('message')) ?></textarea>
      <?= $msg ?>
    </div>
    <?php [$cls, $msg, $aria] = $field('answer'); ?>
    <div class="mb-3">
      <label class="form-label small fw-semibold" for="c-answer">คำถามกันสแปม: <?= e($contact['question']) ?> <span class="text-danger" aria-hidden="true">*</span></label>
      <input type="text" id="c-answer" name="answer" required inputmode="numeric" maxlength="3" autocomplete="off" class="form-control form-control-sm<?= $cls ?>" style="max-width: 7rem"<?= $aria ?>>
      <?= $msg ?>
    </div>
    <p class="small text-body-secondary">ข้อมูลของท่านใช้เพื่อการติดต่อกลับเรื่องผลงานนี้เท่านั้น</p>
    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-send me-1" aria-hidden="true"></i>ส่งข้อความ</button>
  </form>
</section>
