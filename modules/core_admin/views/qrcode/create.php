<?php
/** @var array<string, array{0:string,1:string}> $types */
/** @var array<string, string> $wifiEncryptions */
/** @var array<string, string> $promptpayTypes */
/** @var array<string, string> $dotStyles */
/** @var array<string, string> $cornerStyles */
/** @var array<string, string> $cornerDotStyles */
/** @var array<string, string> $levels */
/** @var list<int> $pngSizes */
/** @var list<int> $dpis */
/** @var array<string, string> $pdfPages */
/** @var array<string, string> $modes */
/** @var list<string> $dynamicTypes */
/** @var string|null $scanUrl URL กลางของ Dynamic QR ที่บันทึกแล้ว */
/** @var string $scanBase */
/** @var bool $baseLocal */
/** @var string $initialMode */

$field = static function (string $name, string $label, string $type = 'text', array $attr = []): string {
    $id = 'q-' . $name;
    $required = !empty($attr['required']);
    $help = $attr['help'] ?? null;
    unset($attr['help']);
    $extra = '';
    foreach ($attr as $k => $v) {
        $extra .= $v === true ? ' ' . e($k) : ' ' . e($k) . '="' . e((string) $v) . '"';
    }
    $control = $type === 'textarea'
        ? '<textarea id="' . e($id) . '" name="' . e($name) . '" class="form-control"' . (isset($attr['rows']) ? '' : ' rows="3"') . $extra . '></textarea>'
        : '<input id="' . e($id) . '" name="' . e($name) . '" type="' . e($type) . '" class="form-control"' . $extra . '>';

    return '<label class="form-label" for="' . e($id) . '">' . e($label) . ($required ? ' <span class="text-danger">*</span>' : '') . '</label>'
        . $control . '<div class="invalid-feedback" data-error-for="' . e($name) . '"></div>'
        . ($help !== null ? '<div class="form-text">' . e($help) . '</div>' : '');
};
$select = static function (string $name, string $label, array $options, string $selected = ''): string {
    $id = 'q-' . $name;
    $html = '<label class="form-label" for="' . e($id) . '">' . e($label) . '</label><select id="' . e($id) . '" name="' . e($name) . '" class="form-select">';
    foreach ($options as $value => $text) {
        $html .= '<option value="' . e((string) $value) . '"' . ((string) $value === $selected ? ' selected' : '') . '>' . e($text) . '</option>';
    }

    return $html . '</select><div class="invalid-feedback" data-error-for="' . e($name) . '"></div>';
};
?>
<?php $isEdit = $record !== null; $mode = $isEdit ? (string) $record['mode'] : $initialMode; ?>
<?php if ($isEdit): ?>
  <a href="<?= e(url('/qrcode/' . (int) $record['id'])) ?>" class="btn btn-link px-0 mb-2"><i class="bi bi-arrow-left"></i> กลับไปหน้ารายละเอียด</a>
<?php else: $qrActive = 'create'; require __DIR__ . '/_nav.php'; endif; ?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
  <div>
    <h1 class="h4 mb-1"><i class="bi bi-qr-code me-2"></i><?= $isEdit ? 'แก้ไข QR Code: ' . e($record['name']) : 'สร้าง QR Code' ?></h1>
    <p class="text-body-secondary mb-0 small">บริการกลาง · เลือก Static QR (ข้อมูลอยู่ในภาพ) หรือ Dynamic QR (ผ่าน URL กลาง เปลี่ยนปลายทางและดูสถิติได้)</p>
  </div>
</div>
<?php if ($isEdit && $mode === 'dynamic'): ?>
  <div class="alert alert-info small"><i class="bi bi-broadcast me-1"></i>
    Dynamic QR · เมื่อบันทึกแล้ว QR ที่พิมพ์หรือแจกจ่ายไปแล้วจะพาไปยังปลายทางใหม่ทันที (URL กลาง <code><?= e((string) $scanUrl) ?></code> ไม่เปลี่ยน) ·
    การปรับสีและรูปแบบมีผลเฉพาะไฟล์ที่ดาวน์โหลดใหม่</div>
<?php elseif ($isEdit): ?>
  <div class="alert alert-warning small"><i class="bi bi-exclamation-triangle me-1"></i>
    Static QR Code ที่พิมพ์หรือแจกจ่ายไปแล้วจะยังมีข้อมูลเดิม การแก้ไขข้อมูลปลายทางมีผลเฉพาะไฟล์ที่ดาวน์โหลดใหม่หลังบันทึก</div>
<?php endif; ?>

<?php if ($initial !== null): ?>
  <script type="application/json" id="qr-initial"><?= json_encode($initial, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php endif; ?>

<form id="qr-form" class="row g-3" novalidate autocomplete="off"
      data-preview-url="<?= e(url('/qrcode/preview')) ?>"
      data-download-url="<?= e(url('/qrcode/download')) ?>"
      data-logo-url="<?= e(url('/qrcode/logo')) ?>"
      data-save-url="<?= e(url($isEdit ? '/qrcode/' . (int) $record['id'] : '/qrcode')) ?>"
      data-save-method="<?= $isEdit ? 'PUT' : 'POST' ?>"
      data-dynamic-types="<?= e(implode(' ', $dynamicTypes)) ?>"
      data-has-record="<?= $isEdit ? '1' : '' ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="qr_type" id="q-qr_type" value="url">
  <input type="hidden" name="logo_token" id="q-logo_token" value="">
  <input type="hidden" name="logo_saved" id="q-logo_saved" value="">
  <input type="hidden" name="logo_remove" id="q-logo_remove" value="">
  <?php if ($isEdit): ?>
    <input type="hidden" name="record_id" value="<?= (int) $record['id'] ?>">
    <input type="hidden" name="mode" value="<?= e($mode) ?>">
  <?php endif; ?>

  <!-- ด้านซ้าย: แบบฟอร์ม -->
  <div class="col-12 col-lg-7 col-xxl-8">
    <div class="card shadow-sm mb-3">
      <div class="card-header bg-transparent fw-semibold"><span class="badge text-bg-primary me-2">0</span>รูปแบบ QR Code
        <?php if ($isEdit): ?><span class="text-body-secondary fw-normal small ms-1">· เปลี่ยนไม่ได้หลังบันทึก</span><?php endif; ?></div>
      <div class="card-body">
        <div class="row g-2" role="radiogroup" aria-label="รูปแบบ QR Code">
          <?php foreach ([
              'static' => ['qr-code', 'ข้อมูลบรรจุในภาพโดยตรง ใช้งานได้ถาวรโดยไม่ผ่านระบบ ใช้ได้ทุกประเภท · แก้ไขปลายทางภายหลังไม่ได้ และนับการสแกนไม่ได้'],
              'dynamic' => ['broadcast', 'ภาพบรรจุ URL กลางของระบบ แล้ว Redirect ไปปลายทาง · เปลี่ยนปลายทาง ปิด/เปิดใช้งาน และดูสถิติการสแกนได้โดยไม่ต้องพิมพ์ QR ใหม่ · ใช้กับ URL, LINE และ Google Maps · ต้องบันทึกก่อนดาวน์โหลด'],
          ] as $key => [$icon, $help]): ?>
            <div class="col-12 col-md-6">
              <input type="radio" class="btn-check" id="q-mode-<?= e($key) ?>" value="<?= e($key) ?>" autocomplete="off"
                     <?= $isEdit ? 'disabled' : 'name="mode"' ?><?= $mode === $key ? ' checked' : '' ?>>
              <label class="btn btn-outline-primary w-100 h-100 text-start p-3" for="q-mode-<?= e($key) ?>">
                <span class="fw-semibold"><i class="bi bi-<?= e($icon) ?> me-1"></i><?= e($modes[$key]) ?></span>
                <span class="d-block small mt-1 opacity-75"><?= e($help) ?></span>
              </label>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="invalid-feedback d-block" data-error-for="mode"></div>
        <?php if ($baseLocal): ?>
          <div class="alert alert-warning small mt-3 mb-0<?= $mode === 'dynamic' ? '' : ' d-none' ?>" id="qr-base-local">
            <i class="bi bi-exclamation-triangle me-1"></i>URL กลางตอนนี้คือ <code><?= e($scanBase) ?>…</code> ซึ่งเปิดได้เฉพาะในเครื่องนี้หรือวงแลนเดียวกัน
            · ก่อนพิมพ์ใช้งานจริงให้ผู้ดูแลระบบตั้งค่า <code>app.url</code> เป็นโดเมนจริง แล้วดาวน์โหลดใหม่ (รหัส QR ที่บันทึกไว้ยังใช้ต่อได้)
          </div>
        <?php endif; ?>
      </div>
    </div>
    <div class="card shadow-sm mb-3">
      <div class="card-header bg-transparent fw-semibold"><span class="badge text-bg-primary me-2">1</span>เลือกประเภท QR Code</div>
      <div class="card-body">
        <div class="row row-cols-2 row-cols-sm-3 row-cols-xl-5 g-2" role="radiogroup" aria-label="ประเภท QR Code">
          <?php foreach ($types as $key => [$label, $icon]): ?>
            <div class="col">
              <button type="button" class="btn btn-outline-primary w-100 h-100 qr-type-btn py-2<?= $key === 'url' ? ' active' : '' ?>"
                      role="radio" aria-checked="<?= $key === 'url' ? 'true' : 'false' ?>" data-qr-type="<?= e($key) ?>"
                      <?= in_array($key, $dynamicTypes, true) ? 'data-dynamic-ok="1"' : '' ?>>
                <i class="bi bi-<?= e($icon) ?> d-block fs-4 mb-1"></i><span class="small"><?= e($label) ?></span>
              </button>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="form-text d-none" id="qr-dynamic-types-hint"><i class="bi bi-info-circle me-1"></i>Dynamic QR ใช้ได้กับ URL / เว็บไซต์, LINE Official Account และ Google Maps (ปลายทางเป็นลิงก์จึง Redirect ได้)</div>
      </div>
    </div>

    <div class="card shadow-sm mb-3">
      <div class="card-header bg-transparent fw-semibold"><span class="badge text-bg-primary me-2">2</span>ข้อมูลปลายทาง
        <span class="text-body-secondary fw-normal small ms-1" id="qr-type-label"><?= e($types['url'][0]) ?></span></div>
      <div class="card-body">
        <div class="alert alert-danger d-none" id="qr-form-error" role="alert"></div>

        <fieldset data-type-panel="url">
          <legend class="visually-hidden">URL / เว็บไซต์</legend>
          <?= $field('url', 'URL / ลิงก์เว็บไซต์', 'url', ['required' => true, 'maxlength' => 2000, 'placeholder' => 'https://www.example.go.th', 'inputmode' => 'url',
              'help' => 'ถ้าไม่ระบุ http:// หรือ https:// ระบบจะเติม https:// ให้']) ?>
        </fieldset>

        <fieldset data-type-panel="text" hidden>
          <legend class="visually-hidden">ข้อความทั่วไป</legend>
          <?= $field('text', 'ข้อความ', 'textarea', ['required' => true, 'maxlength' => 2000, 'rows' => 4]) ?>
          <div class="form-text"><span id="qr-text-count">0</span> / 2,000 ตัวอักษร</div>
        </fieldset>

        <fieldset data-type-panel="wifi" hidden>
          <legend class="visually-hidden">Wi-Fi</legend>
          <div class="row g-3">
            <div class="col-md-6"><?= $field('wifi_ssid', 'ชื่อเครือข่าย (SSID)', 'text', ['required' => true, 'maxlength' => 32]) ?></div>
            <div class="col-md-6"><?= $select('wifi_encryption', 'ประเภทการเข้ารหัส', $wifiEncryptions, 'WPA') ?></div>
            <div class="col-md-6 js-wifi-pass">
              <label class="form-label" for="q-wifi_password">รหัสผ่าน <span class="text-danger">*</span></label>
              <div class="input-group has-validation">
                <input id="q-wifi_password" name="wifi_password" type="password" class="form-control" maxlength="63" autocomplete="new-password">
                <button class="btn btn-outline-secondary" type="button" id="qr-wifi-toggle" aria-label="แสดง/ซ่อนรหัสผ่าน"><i class="bi bi-eye"></i></button>
                <div class="invalid-feedback" data-error-for="wifi_password"></div>
              </div>
              <div class="form-text">เมื่อบันทึก QR Code รหัสผ่านจะถูกเข้ารหัสก่อนเก็บ และไม่ถูกบันทึกในประวัติการใช้งาน (Log)</div>
            </div>
            <div class="col-md-6 d-flex align-items-end">
              <div class="form-check form-switch mb-2">
                <input class="form-check-input" type="checkbox" role="switch" id="q-wifi_hidden" name="wifi_hidden" value="1">
                <label class="form-check-label" for="q-wifi_hidden">เครือข่ายซ่อน (Hidden SSID)</label>
              </div>
            </div>
          </div>
        </fieldset>

        <fieldset data-type-panel="phone" hidden>
          <legend class="visually-hidden">เบอร์โทรศัพท์</legend>
          <?= $field('phone', 'เบอร์โทรศัพท์', 'tel', ['required' => true, 'maxlength' => 30, 'placeholder' => '054 123 456', 'inputmode' => 'tel',
              'help' => 'สแกนแล้วเปิดหน้าโทรออกพร้อมเบอร์นี้']) ?>
        </fieldset>

        <fieldset data-type-panel="email" hidden>
          <legend class="visually-hidden">อีเมล</legend>
          <div class="row g-3">
            <div class="col-12"><?= $field('email_to', 'อีเมลผู้รับ', 'email', ['required' => true, 'maxlength' => 254, 'placeholder' => 'name@example.com']) ?></div>
            <div class="col-12"><?= $field('email_subject', 'หัวเรื่อง', 'text', ['maxlength' => 200]) ?></div>
            <div class="col-12"><?= $field('email_body', 'ข้อความ', 'textarea', ['maxlength' => 1000]) ?></div>
          </div>
        </fieldset>

        <fieldset data-type-panel="sms" hidden>
          <legend class="visually-hidden">SMS</legend>
          <div class="row g-3">
            <div class="col-md-6"><?= $field('sms_phone', 'เบอร์โทรศัพท์ผู้รับ', 'tel', ['required' => true, 'maxlength' => 30, 'inputmode' => 'tel']) ?></div>
            <div class="col-12"><?= $field('sms_message', 'ข้อความ SMS', 'textarea', ['maxlength' => 500]) ?></div>
          </div>
        </fieldset>

        <fieldset data-type-panel="line" hidden>
          <legend class="visually-hidden">LINE Official Account</legend>
          <?= $field('line_id', 'LINE Official Account ID หรือลิงก์', 'text', ['required' => true, 'maxlength' => 255, 'placeholder' => '@phayaosec หรือ https://lin.ee/xxxx',
              'help' => 'สแกนแล้วเปิดหน้าเพิ่มเพื่อนของบัญชี LINE OA']) ?>
        </fieldset>

        <fieldset data-type-panel="location" hidden>
          <legend class="visually-hidden">Google Maps / ตำแหน่ง</legend>
          <div class="row g-3">
            <div class="col-12"><?= $field('loc_url', 'ลิงก์ Google Maps', 'url', ['maxlength' => 2000, 'placeholder' => 'https://maps.app.goo.gl/...',
                'help' => 'วางลิงก์ "แชร์" จาก Google Maps หรือเว้นว่างแล้วกรอกพิกัดด้านล่าง']) ?></div>
            <div class="col-6"><?= $field('loc_lat', 'ละติจูด', 'text', ['maxlength' => 20, 'placeholder' => '19.1666', 'inputmode' => 'decimal']) ?></div>
            <div class="col-6"><?= $field('loc_lng', 'ลองจิจูด', 'text', ['maxlength' => 20, 'placeholder' => '99.9019', 'inputmode' => 'decimal']) ?></div>
          </div>
        </fieldset>

        <fieldset data-type-panel="vcard" hidden>
          <legend class="visually-hidden">ข้อมูลติดต่อ (vCard)</legend>
          <div class="row g-3">
            <div class="col-md-6"><?= $field('vc_first_name', 'ชื่อ', 'text', ['required' => true, 'maxlength' => 100]) ?></div>
            <div class="col-md-6"><?= $field('vc_last_name', 'นามสกุล', 'text', ['maxlength' => 100]) ?></div>
            <div class="col-md-6"><?= $field('vc_organization', 'หน่วยงาน', 'text', ['maxlength' => 200]) ?></div>
            <div class="col-md-6"><?= $field('vc_title', 'ตำแหน่ง', 'text', ['maxlength' => 100]) ?></div>
            <div class="col-md-6"><?= $field('vc_mobile', 'โทรศัพท์มือถือ', 'tel', ['maxlength' => 30, 'inputmode' => 'tel']) ?></div>
            <div class="col-md-6"><?= $field('vc_phone', 'โทรศัพท์ที่ทำงาน', 'tel', ['maxlength' => 30, 'inputmode' => 'tel']) ?></div>
            <div class="col-md-6"><?= $field('vc_email', 'อีเมล', 'email', ['maxlength' => 254]) ?></div>
            <div class="col-md-6"><?= $field('vc_website', 'เว็บไซต์', 'url', ['maxlength' => 500]) ?></div>
            <div class="col-12"><?= $field('vc_address', 'ที่อยู่', 'textarea', ['maxlength' => 500, 'rows' => 2]) ?></div>
            <div class="col-12"><?= $field('vc_note', 'หมายเหตุ', 'text', ['maxlength' => 500]) ?></div>
          </div>
        </fieldset>

        <fieldset data-type-panel="promptpay" hidden>
          <legend class="visually-hidden">พร้อมเพย์</legend>
          <div class="row g-3">
            <div class="col-md-6"><?= $select('pp_type', 'ประเภทบัญชีพร้อมเพย์', $promptpayTypes, 'mobile') ?></div>
            <div class="col-md-6"><?= $field('pp_id', 'หมายเลขพร้อมเพย์', 'text', ['required' => true, 'maxlength' => 30, 'inputmode' => 'numeric', 'placeholder' => '0812345678']) ?></div>
            <div class="col-md-6"><?= $field('pp_amount', 'จำนวนเงิน (บาท)', 'text', ['maxlength' => 15, 'inputmode' => 'decimal', 'placeholder' => 'ไม่ระบุ = ผู้จ่ายกรอกเอง']) ?></div>
            <div class="col-12">
              <div class="alert alert-info small mb-0"><i class="bi bi-info-circle me-1"></i>
                สร้างตามมาตรฐาน Thai QR Payment (EMVCo) ใช้ได้กับแอปธนาคารทุกแห่ง ควรทดลองสแกนด้วยแอปธนาคารและตรวจชื่อบัญชีผู้รับก่อนนำไปใช้จริง</div>
            </div>
          </div>
        </fieldset>
      </div>
    </div>

    <div class="card shadow-sm mb-3">
      <div class="card-header bg-transparent fw-semibold"><span class="badge text-bg-primary me-2">3</span>ปรับแต่ง QR Code</div>
      <div class="card-body">
        <h2 class="h6 text-body-secondary mb-2"><i class="bi bi-palette me-1"></i>สี</h2>
        <div class="row g-3 mb-3">
          <div class="col-6 col-md-3">
            <label class="form-label" for="q-fg_color">สี QR Code</label>
            <input type="color" class="form-control form-control-color w-100" id="q-fg_color" name="fg_color" value="#000000">
          </div>
          <div class="col-6 col-md-3">
            <label class="form-label" for="q-bg_color">สีพื้นหลัง</label>
            <input type="color" class="form-control form-control-color w-100" id="q-bg_color" name="bg_color" value="#ffffff">
            <div class="form-check mt-1">
              <input class="form-check-input" type="checkbox" id="q-bg_transparent" name="bg_transparent" value="1">
              <label class="form-check-label small" for="q-bg_transparent">พื้นหลังโปร่งใส</label>
            </div>
          </div>
          <div class="col-6 col-md-3">
            <label class="form-label" for="q-corner_color">สีมุม (ตามุม)</label>
            <input type="color" class="form-control form-control-color w-100" id="q-corner_color" name="corner_color" value="#000000" disabled>
            <div class="form-check mt-1">
              <input class="form-check-input" type="checkbox" id="q-corner_custom" name="corner_custom" value="1">
              <label class="form-check-label small" for="q-corner_custom">กำหนดสีมุมเอง</label>
            </div>
          </div>
          <div class="col-6 col-md-3">
            <span class="form-label d-block">ชุดสีแนะนำ</span>
            <div class="d-flex flex-wrap gap-1" id="qr-presets">
              <?php foreach ([['#000000', '#ffffff'], ['#0d3b66', '#ffffff'], ['#6f1d1b', '#fff8f0'], ['#14532d', '#f0fdf4'], ['#4c1d95', '#faf5ff']] as [$fg, $bg]): ?>
                <button type="button" class="btn btn-sm border p-0 qr-preset" style="width:28px;height:28px;background:linear-gradient(135deg, <?= e($fg) ?> 50%, <?= e($bg) ?> 50%)"
                        data-fg="<?= e($fg) ?>" data-bg="<?= e($bg) ?>" aria-label="ชุดสี <?= e($fg) ?> บน <?= e($bg) ?>"></button>
              <?php endforeach; ?>
            </div>
          </div>
        </div>

        <h2 class="h6 text-body-secondary mb-2"><i class="bi bi-grid-3x3-gap me-1"></i>รูปแบบ</h2>
        <div class="row g-3 mb-3">
          <div class="col-md-4"><?= $select('dot_style', 'รูปแบบจุด', $dotStyles, 'square') ?></div>
          <div class="col-md-4"><?= $select('corner_style', 'รูปแบบกรอบมุม', $cornerStyles, 'square') ?></div>
          <div class="col-md-4"><?= $select('corner_dot_style', 'รูปแบบจุดกลางมุม', $cornerDotStyles, 'square') ?></div>
        </div>

        <h2 class="h6 text-body-secondary mb-2"><i class="bi bi-image me-1"></i>โลโก้ตรงกลาง</h2>
        <div class="row g-3 mb-3 align-items-start">
          <div class="col-md-6">
            <label class="form-label" for="q-logo">อัปโหลดโลโก้</label>
            <input type="file" class="form-control" id="q-logo" accept="image/png,image/jpeg,image/webp">
            <div class="invalid-feedback" data-error-for="logo"></div>
            <div class="form-text">PNG, JPG หรือ WEBP ไม่เกิน 2 MB · แนะนำ PNG พื้นโปร่งใส</div>
            <div class="d-flex align-items-center gap-2 mt-2 d-none" id="qr-logo-saved-box">
              <span class="badge text-bg-secondary"><i class="bi bi-image me-1"></i>ใช้โลโก้เดิมที่บันทึกไว้</span>
              <button type="button" class="btn btn-sm btn-outline-danger" id="qr-logo-saved-remove"><i class="bi bi-x-lg me-1"></i>นำโลโก้ออก</button>
            </div>
            <div class="d-flex align-items-center gap-2 mt-2 d-none" id="qr-logo-current">
              <img src="" alt="โลโก้ที่เลือก" id="qr-logo-thumb" class="border rounded bg-body-tertiary" style="width:48px;height:48px;object-fit:contain">
              <button type="button" class="btn btn-sm btn-outline-danger" id="qr-logo-remove"><i class="bi bi-x-lg me-1"></i>นำโลโก้ออก</button>
            </div>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="q-logo_ratio">ขนาดโลโก้ <span class="text-body-secondary" id="qr-logo-ratio-val">22%</span></label>
            <input type="range" class="form-range" id="q-logo_ratio" name="logo_ratio" min="10" max="30" step="1" value="22">
            <div class="form-text">สัดส่วนต่อความกว้าง QR Code · โลโก้ใหญ่ควรใช้ระดับการแก้ไขข้อผิดพลาด H</div>
          </div>
        </div>

        <h2 class="h6 text-body-secondary mb-2"><i class="bi bi-sliders me-1"></i>ขั้นสูง</h2>
        <div class="row g-3">
          <div class="col-md-8"><?= $select('error_correction', 'ระดับการแก้ไขข้อผิดพลาด (Error Correction)', $levels, 'M') ?></div>
          <div class="col-md-4">
            <label class="form-label" for="q-margin">ขอบว่าง <span class="text-body-secondary" id="qr-margin-val">4</span> โมดูล</label>
            <input type="range" class="form-range" id="q-margin" name="margin" min="0" max="10" step="1" value="4">
          </div>
        </div>
      </div>
    </div>

    <?php if ($canSave): ?>
      <div class="card shadow-sm mb-3">
        <div class="card-header bg-transparent fw-semibold"><span class="badge text-bg-primary me-2">4</span>บันทึกเข้าประวัติ QR Code</div>
        <div class="card-body">
          <div class="row g-3">
            <div class="col-12"><?= $field('name', 'ชื่อ QR Code', 'text', ['required' => true, 'maxlength' => 150, 'placeholder' => 'เช่น Wi-Fi ห้องประชุม, ลิงก์แบบประเมินความพึงพอใจ']) ?></div>
            <div class="col-12"><?= $field('description', 'รายละเอียด', 'textarea', ['maxlength' => 1000, 'rows' => 2, 'placeholder' => 'ใช้ทำอะไร ติดไว้ที่ไหน']) ?></div>
          </div>
          <div class="form-text mt-2">บันทึกแล้วกลับมาดาวน์โหลดซ้ำ แก้ไข หรือเปลี่ยนสถานะได้ที่ "ประวัติ QR Code" · ไม่บันทึกก็ดาวน์โหลดได้ตามปกติ</div>
        </div>
      </div>
    <?php endif; ?>
  </div>

  <!-- ด้านขวา: ตัวอย่างและดาวน์โหลด -->
  <div class="col-12 col-lg-5 col-xxl-4">
    <div class="qr-sticky">
      <div class="card shadow-sm mb-3">
        <div class="card-header bg-transparent fw-semibold d-flex align-items-center">
          <i class="bi bi-eye me-2"></i>ตัวอย่าง
          <span class="spinner-border spinner-border-sm ms-auto d-none" id="qr-loading" role="status" aria-label="กำลังสร้างตัวอย่าง"></span>
        </div>
        <div class="card-body">
          <div class="qr-preview-box mx-auto" id="qr-preview" aria-live="polite">
            <div class="qr-placeholder text-center text-body-secondary p-4">
              <i class="bi bi-qr-code fs-1 d-block mb-2"></i>กรอกข้อมูลด้านซ้ายเพื่อดูตัวอย่าง QR Code
            </div>
          </div>
          <div class="small text-body-secondary text-center mt-2" id="qr-meta">&nbsp;</div>
          <div class="alert alert-info small py-2 mt-2 mb-0 text-break d-none" id="qr-dynamic-note" role="status"
               data-saved-url="<?= e((string) $scanUrl) ?>"></div>
          <div id="qr-warnings" class="mt-2"></div>
        </div>
      </div>

      <div class="card shadow-sm">
        <div class="card-header bg-transparent fw-semibold"><i class="bi bi-download me-2"></i>ดาวน์โหลด</div>
        <div class="card-body">
          <div class="mb-3">
            <label class="form-label" for="q-file_name">ชื่อไฟล์</label>
            <input type="text" class="form-control" id="q-file_name" name="file_name" maxlength="80" placeholder="qrcode">
          </div>
          <div class="btn-group w-100 mb-3" role="group" aria-label="รูปแบบไฟล์">
            <?php foreach (['png' => 'PNG', 'svg' => 'SVG', 'pdf' => 'PDF'] as $fmt => $label): ?>
              <input type="radio" class="btn-check" name="format" id="q-format-<?= e($fmt) ?>" value="<?= e($fmt) ?>"<?= $fmt === 'png' ? ' checked' : '' ?>>
              <label class="btn btn-outline-primary" for="q-format-<?= e($fmt) ?>"><?= e($label) ?></label>
            <?php endforeach; ?>
          </div>

          <div class="row g-2 mb-3" data-format-panel="png svg">
            <div class="col-6">
              <label class="form-label" for="q-size_px">ขนาดภาพ (พิกเซล)</label>
              <select class="form-select" id="q-size_px" name="size_px">
                <?php foreach ($pngSizes as $px): ?>
                  <option value="<?= $px ?>"<?= $px === 1024 ? ' selected' : '' ?>><?= number_format($px) ?> × <?= number_format($px) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-6" data-format-panel="png">
              <label class="form-label" for="q-dpi">ความละเอียด (DPI)</label>
              <select class="form-select" id="q-dpi" name="dpi">
                <?php foreach ($dpis as $dpi): ?>
                  <option value="<?= $dpi ?>"<?= $dpi === 300 ? ' selected' : '' ?>><?= $dpi ?> DPI</option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-12 form-text" data-format-panel="png" id="qr-print-size"></div>
            <div class="col-12 form-text" data-format-panel="svg">SVG เป็นภาพเวกเตอร์ ขยายได้ไม่จำกัดโดยไม่แตก เหมาะกับงานออกแบบและป้ายขนาดใหญ่</div>
          </div>

          <div class="row g-2 mb-3" data-format-panel="pdf" hidden>
            <div class="col-6">
              <label class="form-label" for="q-pdf_mm">ขนาดพิมพ์ (มม.)</label>
              <input type="number" class="form-control" id="q-pdf_mm" name="pdf_mm" min="10" max="300" step="1" value="50">
            </div>
            <div class="col-6">
              <label class="form-label" for="q-pdf_page">หน้ากระดาษ</label>
              <select class="form-select" id="q-pdf_page" name="pdf_page">
                <?php foreach ($pdfPages as $value => $label): ?>
                  <option value="<?= e($value) ?>"><?= e($label) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-12 form-text">PDF แบบเวกเตอร์ คมชัดทุกขนาดพิมพ์ · ขนาดที่แนะนำสำหรับสแกนทั่วไปอย่างน้อย 20 มม.</div>
          </div>

          <div class="d-grid gap-2">
            <button type="button" class="btn btn-outline-primary" id="qr-generate"><i class="bi bi-arrow-repeat me-1"></i>สร้าง QR Code</button>
            <button type="button" class="btn btn-primary" id="qr-download" disabled><i class="bi bi-download me-1"></i>ดาวน์โหลด</button>
            <?php if ($canSave): ?>
              <button type="button" class="btn btn-success" id="qr-save"><i class="bi bi-floppy me-1"></i><?= $isEdit ? 'บันทึกการแก้ไข' : 'บันทึก QR Code' ?></button>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</form>

<script src="<?= e(asset('js/qrcode.js')) ?>" defer></script>
