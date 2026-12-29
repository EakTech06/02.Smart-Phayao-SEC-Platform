<?php
use Modules\CoreAdmin\Services\SignatureService;

/** @var array $user */ /** @var array|null $signature */ /** @var string $signatureStyle */
/** @var array|null $telegram */ /** @var bool $telegramReady */ /** @var string $telegramBot */ /** @var array|null $telegramLink */
?>
<h1 class="h4 mb-3">โปรไฟล์ของฉัน</h1>

<ul class="nav nav-tabs mb-3">
  <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-info" type="button">ข้อมูลส่วนตัว</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-password" type="button">เปลี่ยนรหัสผ่าน</button></li>
  <li class="nav-item"><button class="nav-link" id="signature-tab" data-bs-toggle="tab" data-bs-target="#tab-signature" type="button">ลายเซ็น</button></li>
  <li class="nav-item"><button class="nav-link" id="telegram-tab" data-bs-toggle="tab" data-bs-target="#tab-telegram" type="button"><i class="bi bi-telegram me-1"></i>Telegram</button></li>
</ul>

<div class="tab-content">

  <!-- ===== แท็บ 1: ข้อมูลส่วนตัว + รูป ===== -->
  <div class="tab-pane fade show active" id="tab-info">
    <form method="post" action="<?= e(url('/profile')) ?>" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <div class="row g-3">

        <div class="col-12 col-md-4">
          <div class="card shadow-sm text-center h-100">
            <div class="card-body">
              <?php if (!empty($user['avatar'])): ?>
                <img id="avatarPreview" src="<?= e(url('uploads/avatars/' . $user['avatar'])) ?>"
                     class="rounded-circle shadow-sm mb-3" width="120" height="120" style="object-fit:cover;" alt="Avatar">
              <?php else: ?>
                <img id="avatarPreview" src="" class="rounded-circle shadow-sm mb-3 d-none" width="120" height="120" style="object-fit:cover;" alt="Avatar">
                <div id="avatarFallback" class="rounded-circle bg-secondary text-white d-inline-flex align-items-center justify-content-center shadow-sm mb-3"
                     style="width:120px;height:120px;font-size:3rem;">
                  <?= e(mb_substr($user['first_name'] ?? 'U', 0, 1)) ?>
                </div>
              <?php endif; ?>

              <input type="file" name="avatar" id="avatarInput" class="form-control form-control-sm"
                     accept="image/jpeg,image/png,image/webp">
              <div class="form-text">JPG, PNG, WebP — เลือกแล้วปรับกรอบครอปรูปเป็นสี่เหลี่ยมจัตุรัสได้ก่อนบันทึก</div>

              <?php if (!empty($user['avatar'])): ?>
                <div class="form-check mt-2 text-start d-inline-block">
                  <input class="form-check-input" type="checkbox" name="remove_avatar" value="1" id="removeAvatar">
                  <label class="form-check-label small" for="removeAvatar">ลบรูปโปรไฟล์</label>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <div class="col-12 col-md-8">
          <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold">ข้อมูลที่แก้ไขได้</div>
            <div class="card-body">
              <div class="row g-3">
                <div class="col-md-3">
                  <label class="form-label fw-semibold">คำนำหน้า</label>
                  <input type="text" name="title_name" class="form-control" value="<?= e($user['title_name'] ?? '') ?>" maxlength="50">
                </div>
                <div class="col-md-4">
                  <label class="form-label fw-semibold">ชื่อ</label>
                  <input type="text" name="first_name" class="form-control" value="<?= e($user['first_name'] ?? '') ?>" required maxlength="100">
                </div>
                <div class="col-md-5">
                  <label class="form-label fw-semibold">นามสกุล</label>
                  <input type="text" name="last_name" class="form-control" value="<?= e($user['last_name'] ?? '') ?>" required maxlength="100">
                </div>
                <div class="col-md-7">
                  <label class="form-label fw-semibold">อีเมล</label>
                  <input type="email" name="email" class="form-control" value="<?= e($user['email'] ?? '') ?>" required>
                </div>
                <div class="col-md-5">
                  <label class="form-label fw-semibold">เบอร์โทรศัพท์</label>
                  <input type="text" name="phone" class="form-control" value="<?= e($user['phone'] ?? '') ?>" maxlength="30">
                </div>
              </div>
            </div>
          </div>

          <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold">ข้อมูลที่แก้ไขไม่ได้ (ติดต่อผู้ดูแลระบบ)</div>
            <div class="card-body small">
              <div class="row mb-1"><div class="col-4 fw-semibold">ชื่อผู้ใช้</div><div class="col-8"><?= e($user['username'] ?? '-') ?></div></div>
              <div class="row mb-1"><div class="col-4 fw-semibold">สังกัด</div><div class="col-8"><?= e($user['department_name'] ?? '-') ?></div></div>
            </div>
          </div>

          <div class="d-flex justify-content-end gap-2">
            <a href="<?= e(url('/dashboard')) ?>" class="btn btn-outline-secondary">ยกเลิก</a>
            <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>บันทึก</button>
          </div>
        </div>
      </div>
    </form>
  </div>
           
  <!-- ===== แท็บ 2: เปลี่ยนรหัสผ่าน ===== -->
  <div class="tab-pane fade" id="tab-password">
    <div class="card shadow-sm" style="max-width:520px;">
      <div class="card-body">
        <h5 class="card-title mb-3"><i class="bi bi-shield-lock me-1"></i> เปลี่ยนรหัสผ่าน</h5>
        <form method="post" action="<?= e(url('/profile/password')) ?>">
          <?= csrf_field() ?>
          
          <!-- รหัสผ่านปัจจุบัน -->
          <div class="mb-3">
            <label class="form-label fw-semibold">รหัสผ่านปัจจุบัน</label>
            <div class="input-group">
              <input type="password" name="current_password" id="current_password" class="form-control" required>
              <button class="btn btn-outline-secondary toggle-password" type="button" data-target="current_password">
                <i class="bi bi-eye"></i>
              </button>
            </div>
          </div>

          <!-- รหัสผ่านใหม่ -->
          <div class="mb-3">
            <label class="form-label fw-semibold">รหัสผ่านใหม่</label>
            <div class="input-group">
              <input type="password" name="new_password" id="new_password" class="form-control" required>
              <button class="btn btn-outline-secondary toggle-password" type="button" data-target="new_password">
                <i class="bi bi-eye"></i>
              </button>
            </div>
          </div>

          <!-- ยืนยันรหัสผ่านใหม่ -->
          <div class="mb-3">
            <label class="form-label fw-semibold">ยืนยันรหัสผ่านใหม่</label>
            <div class="input-group">
              <input type="password" name="new_password_confirmation" id="new_password_confirmation" class="form-control" required>
              <button class="btn btn-outline-secondary toggle-password" type="button" data-target="new_password_confirmation">
                <i class="bi bi-eye"></i>
              </button>
            </div>
          </div>

          <!-- ข้อความคำแนะนำนโยบายรหัสผ่าน -->
          <ul class="text-muted small ps-3 mb-4">
            <li>อย่างน้อย 8 ตัวอักษร มีพิมพ์ใหญ่ พิมพ์เล็ก ตัวเลข และอักขระพิเศษ</li>
            <li>ห้ามใช้เลขประจำตัวประชาชน และห้ามซ้ำกับรหัสผ่านเดิม</li>
          </ul>

          <button type="submit" class="btn btn-primary w-100">บันทึกรหัสผ่านใหม่</button>
        </form>
      </div>
    </div>
  </div>

  <!-- ===== แท็บ 3: ลายเซ็นสำหรับลงนามเอกสาร ===== -->
  <div class="tab-pane fade" id="tab-signature">
    <div class="card shadow-sm" style="max-width:720px;">
      <div class="card-body">
        <h5 class="card-title mb-1"><i class="bi bi-pen me-1"></i> ลายเซ็นสำหรับลงนามเอกสาร</h5>
        <p class="small text-body-secondary">ใช้ประทับในเอกสารสื่อนวัตกรรมและรายงาน ปว. เมื่อคุณลงนาม เก็บไว้นอกพื้นที่สาธารณะ ผู้ใช้อื่นดาวน์โหลดภาพนี้ไม่ได้</p>
        <?php foreach (['signature', 'signature_file', 'signature_style'] as $k): ?>
          <?php if ($err = error_for($k)): ?><div class="alert alert-danger py-2"><?= e($err) ?></div><?php endif; ?>
        <?php endforeach; ?>
        <div class="mb-3">
          <div class="small fw-semibold mb-1">ลายเซ็นปัจจุบัน</div>
          <?php if ($signature !== null): ?>
            <img src="<?= e(url('/profile/signature/image?v=' . substr((string) $signature['checksum_sha256'], 0, 12))) ?>" alt="ภาพลายเซ็นปัจจุบัน" class="signature-preview">
            <div class="small text-body-secondary mt-1"><?= $signature['source'] === 'draw' ? 'วาดบนจอ' : 'อัปโหลดภาพ' ?> · บันทึกเมื่อ <?= e(thai_date((string) $signature['updated_at'])) ?></div>
          <?php else: ?>
            <div class="alert alert-warning py-2 mb-0 small"><i class="bi bi-exclamation-triangle me-1"></i>ยังไม่มีลายเซ็น ต้องบันทึกก่อนจึงจะลงนามด้วยรูปแบบที่มีลายเซ็นได้</div>
          <?php endif; ?>
        </div>

        <?php
        $stampName = trim(($user['title_name'] ?? '') . ($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?: (string) $user['username'];
        $stampPosition = trim((string) ($user['position'] ?? '')) ?: 'ตำแหน่ง';
        ?>
        <form method="post" action="<?= e(url('/profile/signature/style')) ?>" class="border rounded-3 p-3 mb-3">
          <?= csrf_field() ?><input type="hidden" name="_method" value="PUT">
          <fieldset>
            <legend class="fs-6 fw-semibold mb-2">รูปแบบที่ประทับในเอกสาร</legend>
            <div class="row g-2">
              <?php foreach (SignatureService::STYLES as $code => $label): ?>
                <?php $withImage = SignatureService::needsImage($code); ?>
                <div class="col-12 col-sm-6">
                  <input type="radio" class="btn-check" name="signature_style" id="sig-style-<?= e($code) ?>" value="<?= e($code) ?>" required<?= $signatureStyle === $code ? ' checked' : '' ?>>
                  <label class="signature-style" for="sig-style-<?= e($code) ?>">
                    <span class="signature-style-title"><i class="bi bi-check-circle-fill" aria-hidden="true"></i><?= e($label) ?></span>
                    <span class="signature-style-sample" aria-hidden="true">
                      <?php if ($withImage && $signature !== null): ?>
                        <img src="<?= e(url('/profile/signature/image?v=' . substr((string) $signature['checksum_sha256'], 0, 12))) ?>" alt="">
                      <?php elseif ($withImage): ?>
                        <span class="fst-italic">ลายเซ็น</span>
                      <?php endif; ?>
                      <?php if (str_contains($code, 'name')): ?><span><?= e($withImage ? "({$stampName})" : $stampName) ?></span><?php endif; ?>
                      <?php if (str_contains($code, 'position')): ?><span><?= e($stampPosition) ?></span><?php endif; ?>
                    </span>
                  </label>
                </div>
              <?php endforeach; ?>
            </div>
          </fieldset>
          <div class="form-text">ชื่อและตำแหน่งมาจากข้อมูลบุคลากร เมื่อลงนามในฐานะผู้ตรวจหรือผู้อนุมัติ ระบบใช้ตำแหน่งตามลำดับที่ลงนาม</div>
          <button type="submit" class="btn btn-primary btn-sm mt-2"><i class="bi bi-save me-1"></i>บันทึกรูปแบบ</button>
        </form>

        <form method="post" action="<?= e(url('/profile/signature')) ?>" class="border rounded-3 p-3 mb-3" data-signature-form>
          <?= csrf_field() ?>
          <input type="hidden" name="mode" value="draw">
          <input type="hidden" name="signature" value="" data-signature-value>
          <div class="fw-semibold mb-2">วาดลายเซ็น</div>
          <canvas class="signature-pad" data-signature-pad aria-label="พื้นที่วาดลายเซ็น ใช้เมาส์ นิ้ว หรือปากกา"></canvas>
          <div class="d-flex flex-wrap gap-2 mt-2">
            <button type="button" class="btn btn-outline-secondary btn-sm" data-signature-clear><i class="bi bi-eraser me-1"></i>ล้าง</button>
            <button type="submit" class="btn btn-primary btn-sm ms-auto"><i class="bi bi-save me-1"></i>บันทึกลายเซ็นที่วาด</button>
          </div>
        </form>

        <form method="post" action="<?= e(url('/profile/signature')) ?>" enctype="multipart/form-data" class="border rounded-3 p-3 mb-3">
          <?= csrf_field() ?>
          <input type="hidden" name="mode" value="upload">
          <label class="form-label fw-semibold" for="signature-file">หรืออัปโหลดภาพลายเซ็น</label>
          <input type="file" id="signature-file" name="signature_file" required accept="image/png,image/jpeg,image/webp" class="form-control">
          <div class="form-text">PNG, JPG หรือ WEBP ไม่เกิน 2 MB · เซ็นด้วยปากกาสีเข้มบนกระดาษขาว ระบบทำพื้นหลังสีขาวให้โปร่งใส</div>
          <button type="submit" class="btn btn-outline-primary btn-sm mt-2"><i class="bi bi-upload me-1"></i>อัปโหลดลายเซ็น</button>
        </form>

        <?php if ($signature !== null): ?>
          <form method="post" action="<?= e(url('/profile/signature')) ?>" data-confirm-variant="delete" data-confirm="ลบภาพลายเซ็น? (ลายเซ็นที่ประทับในเอกสารแล้วไม่เปลี่ยนแปลง)">
            <?= csrf_field() ?><input type="hidden" name="_method" value="DELETE">
            <button type="submit" class="btn btn-link text-danger px-0 btn-sm"><i class="bi bi-trash me-1"></i>ลบภาพลายเซ็น</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- ===== แท็บ 4: เชื่อม Telegram เพื่อรับการแจ้งเตือน ===== -->
  <div class="tab-pane fade" id="tab-telegram">
    <div class="card shadow-sm" style="max-width:720px;">
      <div class="card-body">
        <h5 class="card-title mb-1"><i class="bi bi-telegram me-1"></i> แจ้งเตือนผ่าน Telegram</h5>
        <p class="small text-body-secondary">รับการแจ้งเตือนเดียวกับกระดิ่งในระบบทางแชต Telegram เช่น มีงานส่งใหม่ ผลการตรวจ ถึงคิวลงนาม และใกล้ครบกำหนดส่ง</p>

        <?php if ($telegram !== null): ?>
          <div class="d-flex flex-wrap align-items-center gap-2 border rounded-3 p-3 mb-3">
            <i class="bi bi-check-circle-fill text-success fs-4"></i>
            <div class="me-auto">
              <div class="fw-semibold">เชื่อมบัญชีแล้ว<?= $telegram['tg_name'] ? ': ' . e((string) $telegram['tg_name']) : '' ?><?= $telegram['tg_username'] ? ' (@' . e((string) $telegram['tg_username']) . ')' : '' ?></div>
              <div class="small text-body-secondary">เมื่อ <?= e(thai_date((string) $telegram['linked_at'])) ?><?= $telegramBot !== '' ? ' · Bot: @' . e($telegramBot) : '' ?></div>
            </div>
            <span class="badge <?= (int) $telegram['is_enabled'] === 1 ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= (int) $telegram['is_enabled'] === 1 ? 'รับการแจ้งเตือน' : 'ปิดรับอยู่' ?></span>
          </div>
          <?php if ((int) $telegram['is_enabled'] !== 1): ?>
            <div class="alert alert-warning py-2 small"><i class="bi bi-pause-circle me-1"></i>ปิดรับอยู่ (ถ้าไม่ได้ปิดเอง อาจเป็นเพราะบล็อกหรือลบแชตกับ Bot: เริ่มแชตกับ Bot ใหม่แล้วกดเปิดรับ)</div>
          <?php endif; ?>
          <div class="d-flex flex-wrap gap-2">
            <form method="post" action="<?= e(url('/profile/telegram')) ?>">
              <?= csrf_field() ?><input type="hidden" name="_method" value="PUT">
              <input type="hidden" name="enabled" value="<?= (int) $telegram['is_enabled'] === 1 ? '0' : '1' ?>">
              <button type="submit" class="btn btn-sm <?= (int) $telegram['is_enabled'] === 1 ? 'btn-outline-secondary' : 'btn-success' ?>">
                <i class="bi <?= (int) $telegram['is_enabled'] === 1 ? 'bi-bell-slash' : 'bi-bell' ?> me-1"></i><?= (int) $telegram['is_enabled'] === 1 ? 'ปิดรับชั่วคราว' : 'เปิดรับการแจ้งเตือน' ?>
              </button>
            </form>
            <form method="post" action="<?= e(url('/profile/telegram/test')) ?>">
              <?= csrf_field() ?>
              <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-send me-1"></i>ส่งข้อความทดสอบ</button>
            </form>
            <form method="post" action="<?= e(url('/profile/telegram')) ?>" class="ms-auto" data-confirm-variant="warning" data-confirm="ยกเลิกการเชื่อม Telegram? จะไม่ได้รับการแจ้งเตือนทางแชตอีก (เชื่อมใหม่ได้ภายหลัง)">
              <?= csrf_field() ?><input type="hidden" name="_method" value="DELETE">
              <button type="submit" class="btn btn-sm btn-link text-danger"><i class="bi bi-x-circle me-1"></i>ยกเลิกการเชื่อม</button>
            </form>
          </div>
        <?php elseif (!$telegramReady): ?>
          <div class="alert alert-secondary py-2 small mb-0"><i class="bi bi-info-circle me-1"></i>ผู้ดูแลระบบยังไม่ได้ตั้งค่า Telegram Bot ของหน่วยงาน</div>
        <?php elseif ($telegramLink !== null): ?>
          <div class="border rounded-3 p-3">
            <div class="row g-3 align-items-center">
              <div class="col-auto"><?= Core\Pdf\QrCode::svg((string) $telegramLink['url'], 168, 'QR Code สำหรับเปิด Bot ใน Telegram บนมือถือ') ?></div>
              <div class="col">
                <ol class="small ps-3 mb-2">
                  <li>กดปุ่มด้านล่าง หรือสแกน QR ด้วยมือถือที่มีแอป Telegram</li>
                  <li>ในแชตกับ Bot <strong>@<?= e($telegramBot) ?></strong> กด <strong>เริ่ม (Start)</strong></li>
                  <li>กลับมาที่หน้านี้ แล้วกด "ตรวจสอบการเชื่อม"</li>
                </ol>
                <div class="small text-body-secondary mb-2">ลิงก์ใช้ได้ครั้งเดียว ถึง <?= e(thai_date((string) $telegramLink['expires_at'])) ?> · อย่าส่งต่อให้ผู้อื่น</div>
                <div class="d-flex flex-wrap gap-2">
                  <a href="<?= e((string) $telegramLink['url']) ?>" target="_blank" rel="noopener" class="btn btn-primary btn-sm"><i class="bi bi-telegram me-1"></i>เปิด Telegram</a>
                  <form method="post" action="<?= e(url('/profile/telegram/check')) ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-success btn-sm"><i class="bi bi-arrow-repeat me-1"></i>ตรวจสอบการเชื่อม</button>
                  </form>
                </div>
              </div>
            </div>
          </div>
        <?php else: ?>
          <form method="post" action="<?= e(url('/profile/telegram/link')) ?>">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-primary"><i class="bi bi-link-45deg me-1"></i>เชื่อมบัญชี Telegram</button>
          </form>
          <form method="post" action="<?= e(url('/profile/telegram/check')) ?>" class="mt-2">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-link btn-sm px-0">กด Start ใน Telegram ไปแล้ว? ตรวจสอบการเชื่อม</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<script src="<?= e(asset('js/signature-pad.js')) ?>" defer></script>
<div class="modal fade" id="avatarCropModal" tabindex="-1" aria-labelledby="avatarCropTitle" aria-hidden="true" data-bs-backdrop="static">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title fs-6" id="avatarCropTitle"><i class="bi bi-crop me-1"></i>ปรับกรอบรูปโปรไฟล์</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="ยกเลิก"></button>
      </div>
      <div class="modal-body">
        <div class="avatar-crop-stage mx-auto" data-crop-stage tabindex="0" role="application"
             aria-label="พื้นที่ครอปรูป ลากหรือกดปุ่มลูกศรเพื่อเลื่อนรูป ปุ่ม + และ - เพื่อซูม ปุ่ม 0 เพื่อคืนค่าเริ่มต้น"
             aria-describedby="avatarCropHelp">
          <img data-crop-image alt="" draggable="false">
          <div class="avatar-crop-mask" aria-hidden="true"></div>
        </div>
        <p id="avatarCropHelp" class="small text-body-secondary text-center mt-2 mb-3">
          ลากรูปเพื่อจัดตำแหน่ง · ใช้ล้อเมาส์ บีบนิ้ว หรือแถบด้านล่างเพื่อซูม
        </p>
        <div class="d-flex align-items-center gap-2">
          <button type="button" class="btn btn-outline-secondary btn-sm" data-crop-zoom-step="-0.2" aria-label="ซูมออก"><i class="bi bi-zoom-out"></i></button>
          <label for="avatarCropZoom" class="visually-hidden">ระดับการซูม</label>
          <input type="range" class="form-range flex-grow-1" id="avatarCropZoom" min="1" max="4" step="0.01" value="1" data-crop-zoom>
          <button type="button" class="btn btn-outline-secondary btn-sm" data-crop-zoom-step="0.2" aria-label="ซูมเข้า"><i class="bi bi-zoom-in"></i></button>
          <button type="button" class="btn btn-outline-secondary btn-sm text-nowrap" data-crop-reset><i class="bi bi-arrow-counterclockwise me-1"></i>รีเซ็ต</button>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">ยกเลิก</button>
        <button type="button" class="btn btn-primary" data-crop-apply><i class="bi bi-check-lg me-1"></i>ใช้รูปนี้</button>
      </div>
    </div>
  </div>
</div>

<style>
.avatar-crop-stage { position: relative; width: min(100%, 320px); aspect-ratio: 1 / 1; overflow: hidden; background: #212529; border-radius: .5rem; touch-action: none; cursor: grab; user-select: none; }
.avatar-crop-stage:active { cursor: grabbing; }
.avatar-crop-stage:focus-visible { outline: 3px solid var(--bs-primary); outline-offset: 2px; }
.avatar-crop-stage img { position: absolute; top: 0; left: 0; max-width: none; transform-origin: 0 0; pointer-events: none; }
.avatar-crop-mask { position: absolute; inset: 0; border-radius: 50%; box-shadow: 0 0 0 999px rgba(0, 0, 0, .45); outline: 2px solid rgba(255, 255, 255, .85); outline-offset: -2px; pointer-events: none; }
</style>
<script src="<?= e(asset('js/avatar-cropper.js')) ?>" defer></script>