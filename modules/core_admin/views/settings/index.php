<?php
/** @var array $settings */
use Modules\CoreAdmin\Controllers\SettingController;

$grouped = [];
$values = array_column($settings, 'setting_value', 'setting_key');
$oldInput = Core\Session::getFlash('old', []);
$oldSettings = is_array($oldInput['settings'] ?? null) ? $oldInput['settings'] : [];
// ที่แสดงผลของแต่ละช่องชื่อระบบ
$brandingHints = [
    'app.name' => 'แท็บเบราว์เซอร์ · หน้าเข้าสู่ระบบ · อีเมลแจ้งเตือน · แอปยืนยันตัวตน 2 ขั้นตอน · ท้ายกระดาษรายงาน',
    'app.brand_main' => 'โลโก้เมนูด้านข้าง · แถบบนหน้าแรก · หัวข้อหน้าแรกสาธารณะ',
    'app.brand_sub' => 'บรรทัดเล็กใต้ชื่อหลัก (เว้นว่างได้)',
    'app.short_name' => 'แถบบนเมื่อเปิดบนมือถือ (พื้นที่จำกัด ควรสั้น)',
    'app.tagline' => 'ข้อความหน้าชื่อหน่วยงานในหน้าแรกสาธารณะ (เว้นว่างได้)',
];
foreach ($settings as $s) {
    if (isset(SettingController::BRANDING[$s['setting_key']]) || $s['setting_key'] === SettingController::LOGO_KEY) {
        continue; // แสดงในการ์ด "ชื่อระบบ" ด้านบน
    }
    if (($s['setting_group'] ?? '') === 'research') {
        continue; // ตั้งค่าในหน้า "ตั้งค่างานวิจัย/นวัตกรรม" (ตรวจค่าที่นั่น)
    }
    $g = $s['setting_group'] ?? ($s['group'] ?? 'general');
    $grouped[$g][] = $s;
}
?>
<h1 class="h4 mb-3">ตั้งค่าระบบ</h1>

<!-- Google Workspace (ค่าเชื่อมต่ออยู่ใน config/local.php ไม่เก็บในฐานข้อมูล) -->
<div class="card shadow-sm mb-3">
  <div class="card-body d-flex flex-wrap align-items-center gap-2">
    <div class="me-auto">
      <div class="fw-semibold"><i class="bi bi-google me-1"></i>Google Workspace (Shared Drive · Calendar · Gmail)</div>
      <div class="small text-muted">
        <?php if (Core\GoogleWorkspace::isConfigured()): ?>
          ตั้งค่าแล้ว: <span class="font-monospace"><?= e(preg_replace('#(/macros/s/.{6}).+(/exec)$#', '$1…$2', (string) config('google.apps_script_url'))) ?></span>
        <?php else: ?>
          ยังไม่ได้ตั้งค่า — ใส่ google.apps_script_url และ google.shared_secret ใน config/local.php (ดู tools/google-apps-script/README.md)
        <?php endif; ?>
      </div>
    </div>
    <form method="post" action="<?= e(url('/settings/google-test')) ?>">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-outline-primary" <?= Core\GoogleWorkspace::isConfigured() ? '' : 'disabled' ?>><i class="bi bi-plug me-1"></i>ทดสอบการเชื่อมต่อ</button>
    </form>
  </div>
</div>

<!-- Telegram Bot (token อยู่ใน config/local.php ไม่เก็บในฐานข้อมูล) -->
<?php $tgReady = Modules\CoreAdmin\Services\TelegramService::isConfigured(); $tgLog = Modules\CoreAdmin\Services\TelegramService::isLogDriver(); ?>
<div class="card shadow-sm mb-3">
  <div class="card-body d-flex flex-wrap align-items-center gap-2">
    <div class="me-auto">
      <div class="fw-semibold"><i class="bi bi-telegram me-1"></i>Telegram Bot (แจ้งเตือนผู้ใช้ที่เชื่อมบัญชีจากหน้าโปรไฟล์)</div>
      <div class="small text-muted">
        <?php if ($tgReady): ?>
          ตั้งค่าแล้ว: Bot <span class="font-monospace">@<?= e(Modules\CoreAdmin\Services\TelegramService::botUsername()) ?></span>
          · ผู้ใช้ที่เชื่อมแล้ว <?= (int) Core\Database::instance()->fetchColumn('SELECT COUNT(*) FROM user_telegram') ?> คน
          <?= $tgLog ? '· <span class="text-warning-emphasis">โหมด log (ไม่ส่งจริง เขียนลง storage/logs/telegram.log)</span>' : '' ?>
        <?php else: ?>
          ยังไม่ได้ตั้งค่า — สร้าง Bot กับ @BotFather แล้วใส่ telegram.bot_token และ telegram.bot_username ใน config/local.php
        <?php endif; ?>
      </div>
      <?php if ($tgReady && !$tgLog): ?>
        <div class="small text-muted">รับข้อความ /start: ตั้ง Webhook (โฮสต์ต้องเป็น HTTPS) หรือไม่ตั้งก็ได้ ระบบจะดึงข้อความเองเมื่อผู้ใช้กด "ตรวจสอบการเชื่อม"</div>
      <?php endif; ?>
    </div>
    <form method="post" action="<?= e(url('/settings/telegram-test')) ?>">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-outline-primary" <?= $tgReady && !$tgLog ? '' : 'disabled' ?>><i class="bi bi-plug me-1"></i>ทดสอบการเชื่อมต่อ</button>
    </form>
    <?php if ($tgReady && !$tgLog): ?>
      <form method="post" action="<?= e(url('/settings/telegram-webhook')) ?>">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-outline-secondary"><i class="bi bi-link me-1"></i>ตั้ง Webhook</button>
      </form>
      <form method="post" action="<?= e(url('/settings/telegram-webhook')) ?>" data-confirm-variant="warning" data-confirm="ยกเลิก Webhook? ระบบจะดึงข้อความจาก Bot เองเมื่อผู้ใช้กดตรวจสอบการเชื่อม">
        <?= csrf_field() ?><input type="hidden" name="_method" value="DELETE">
        <button type="submit" class="btn btn-link text-danger px-1">ยกเลิก Webhook</button>
      </form>
    <?php endif; ?>
  </div>
</div>

<form method="post" action="<?= e(url('/settings')) ?>" enctype="multipart/form-data">
  <?= csrf_field() ?>
  <div class="card shadow-sm mb-3" id="branding">
    <div class="card-header fw-semibold"><i class="bi bi-type me-1"></i>ชื่อระบบและโลโก้</div>
    <div class="card-body">
      <?php $logoUrl = app_logo_url(); $logoErr = error_for('logo'); ?>
      <div class="row g-3 align-items-center mb-3">
        <div class="col-12 col-lg-5">
          <div class="d-flex align-items-center gap-2 p-3 rounded-3 border bg-body-tertiary" aria-label="ตัวอย่างโลโก้เมนูด้านข้าง">
            <span class="brand-mark brand-mark-preview<?= $logoUrl !== null ? ' has-logo' : '' ?>">
              <img src="<?= e($logoUrl ?? '') ?>" alt="" id="logo-preview" data-default-src="<?= e($logoUrl ?? '') ?>"<?= $logoUrl === null ? ' hidden' : '' ?>>
              <i class="bi bi-mortarboard-fill" id="logo-preview-icon"<?= $logoUrl !== null ? ' hidden' : '' ?>></i>
            </span>
            <span class="brand-text"><strong><?= e(app_name('brand_main')) ?></strong><small><?= e(app_name('brand_sub')) ?></small></span>
            <span class="ms-auto small text-body-secondary">ตัวอย่าง</span>
          </div>
        </div>
        <div class="col-12 col-lg-7">
          <label class="form-label fw-semibold small" for="set-logo">โลโก้ระบบ</label>
          <input type="file" id="set-logo" name="logo" accept="image/png,image/jpeg,image/webp"
                 class="form-control<?= $logoErr ? ' is-invalid' : '' ?>" data-logo-input aria-describedby="set-logo-hint">
          <?php if ($logoErr): ?><div class="invalid-feedback"><?= e($logoErr) ?></div><?php endif; ?>
          <div class="form-text" id="set-logo-hint">PNG, JPG หรือ WebP ไม่เกิน 1MB ภาพจัตุรัสพื้นโปร่งใสจะดูดีที่สุด · แสดงที่ เมนูด้านข้าง · หน้าเข้าสู่ระบบ · หน้าแรกสาธารณะ · ไอคอนแท็บเบราว์เซอร์</div>
          <?php if ($logoUrl !== null): ?>
            <div class="form-check mt-1">
              <input class="form-check-input" type="checkbox" name="remove_logo" value="1" id="remove-logo" data-logo-remove>
              <label class="form-check-label small" for="remove-logo">ลบโลโก้ (กลับไปใช้ไอคอนเริ่มต้น)</label>
            </div>
          <?php endif; ?>
        </div>
      </div>
      <div class="row g-3">
        <?php foreach (SettingController::BRANDING as $key => [$label, $max, $required]): ?>
          <?php $field = 'settings.' . $key; $err = error_for($field); $id = 'set-' . str_replace('.', '-', $key); ?>
          <div class="col-12 <?= $key === 'app.name' ? 'col-md-8' : 'col-md-4' ?>">
            <label class="form-label fw-semibold small" for="<?= e($id) ?>"><?= e($label) ?><?= $required ? ' <span class="text-danger">*</span>' : '' ?></label>
            <input type="text" id="<?= e($id) ?>" name="settings[<?= e($key) ?>]" maxlength="<?= (int) $max ?>" <?= $required ? 'required' : '' ?>
                   value="<?= e(is_scalar($oldSettings[$key] ?? null) ? (string) $oldSettings[$key] : ($values[$key] ?? app_name(substr($key, 4)))) ?>"
                   class="form-control<?= $err ? ' is-invalid' : '' ?>" aria-describedby="<?= e($id) ?>-hint">
            <?php if ($err): ?><div class="invalid-feedback"><?= e($err) ?></div><?php endif; ?>
            <div class="form-text" id="<?= e($id) ?>-hint"><?= e($brandingHints[$key]) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <?php foreach ($grouped as $group => $items): ?>
    <div class="card shadow-sm mb-3">
      <div class="card-header bg-white fw-semibold">กลุ่ม: <?= e(strtoupper((string)$group)) ?></div>
      <div class="card-body">
        <div class="row g-3">
          <?php foreach ($items as $item): ?>
            <?php 
              $settingKey = $item['setting_key'] ?? ($item['key'] ?? '');
              $settingDesc = $item['description'] ?? $settingKey;
              $settingVal = $item['setting_value'] ?? ($item['value'] ?? '');
            ?>
            <?php if (in_array($settingKey, SettingController::DATE_KEYS, true)): ?>
              <?php
                $field = 'settings.' . $settingKey; $err = error_for($field); $id = 'set-' . str_replace('.', '-', $settingKey);
                $dateVal = is_scalar($oldSettings[$settingKey] ?? null) ? (string) $oldSettings[$settingKey] : (string) $settingVal;
                $currentAy ??= (string) Core\Database::instance()->fetchColumn('SELECT name FROM academic_years WHERE is_current = 1 LIMIT 1');
              ?>
              <div class="col-12 col-md-6">
                <label class="form-label fw-semibold small" for="<?= e($id) ?>"><?= e($settingDesc) ?> <span class="text-danger">*</span></label>
                <input type="date" id="<?= e($id) ?>" name="settings[<?= e($settingKey) ?>]" value="<?= e($dateVal) ?>" required
                       class="form-control<?= $err ? ' is-invalid' : '' ?>" aria-describedby="<?= e($id) ?>-hint">
                <?php if ($err): ?><div class="invalid-feedback"><?= e($err) ?></div><?php endif; ?>
                <div class="form-text" id="<?= e($id) ?>-hint">
                  <?= $dateVal !== '' ? e(thai_date($dateVal, false, true)) . ' · ' : '' ?>ใช้กับ<?= $currentAy !== '' ? e($currentAy) . ' (ปีการศึกษาปัจจุบัน)' : 'ปีการศึกษาปัจจุบัน' ?>
                  <span class="font-monospace d-block" style="font-size: 0.75rem;">Key: <?= e($settingKey) ?></span>
                </div>
              </div>
              <?php continue; ?>
            <?php endif; ?>
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold small"><?= e($settingDesc) ?></label>
              <input type="text" name="settings[<?= e($settingKey) ?>]" value="<?= e($settingVal) ?>" class="form-control">
              <div class="form-text font-monospace" style="font-size: 0.75rem;">Key: <?= e($settingKey) ?></div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  <?php endforeach; ?>

  <div class="d-flex justify-content-end mb-4">
    <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>บันทึกการตั้งค่า</button>
  </div>
</form>