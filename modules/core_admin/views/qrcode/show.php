<?php
/** @var array $row */
/** @var string|null $svg */
/** @var list<string> $warnings */
/** @var array<string, array{0:string,1:string}> $types */
/** @var array<string, string> $statuses */
/** @var bool $canManage */
/** @var list<int> $pngSizes */
/** @var list<int> $dpis */
/** @var array<string, string> $pdfPages */
/** @var array<string, string> $modes */
/** @var array{scan_url:string,destination:?string,base_local:bool,days:int,stats:array,recent:list<array>,ranges:array<int,string>,devices:array<string,string>}|null $dynamic */

use Core\SvgChart;

$id = (int) $row['id'];
$active = $row['status'] === 'active';
$creator = $row['creator_name'] !== '' && $row['creator_name'] !== null ? $row['creator_name'] : (string) ($row['creator_username'] ?? '-');
$style = json_decode((string) $row['style'], true) ?: [];
$isDynamic = $dynamic !== null;
?>
<a href="<?= e(url('/qrcode/history')) ?>" class="btn btn-link px-0 mb-2"><i class="bi bi-arrow-left"></i> ประวัติ QR Code</a>

<div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
  <div class="min-w-0">
    <h1 class="h4 mb-1 text-break"><?= e($row['name']) ?></h1>
    <span class="badge <?= $active ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= e($statuses[$row['status']] ?? $row['status']) ?></span>
    <span class="badge text-bg-light border"><i class="bi bi-<?= e($types[$row['qr_type']][1] ?? 'qr-code') ?> me-1"></i><?= e($types[$row['qr_type']][0] ?? $row['qr_type']) ?></span>
    <?php if ($isDynamic): ?>
      <span class="badge text-bg-info"><i class="bi bi-broadcast me-1"></i>Dynamic QR</span>
    <?php else: ?>
      <span class="badge text-bg-light border">Static QR</span>
    <?php endif; ?>
  </div>
  <?php if ($canManage): ?>
    <div class="d-flex flex-wrap gap-2">
      <a href="<?= e(url('/qrcode/' . $id . '/edit')) ?>" class="btn btn-outline-primary"><i class="bi bi-pencil me-1"></i>แก้ไขข้อมูลและปรับแต่ง</a>
      <form method="post" action="<?= e(url('/qrcode/' . $id . '/status')) ?>" data-confirm-variant="warning"
            data-confirm="<?= $active ? 'ปิดใช้งาน QR Code นี้ใช่หรือไม่?' : 'เปิดใช้งาน QR Code นี้ใช่หรือไม่?' ?>"
            data-confirm-text="<?= $isDynamic
                ? ($active ? 'ผู้ที่สแกน QR Code นี้จะเห็นหน้าแจ้งว่าปิดใช้งาน และไม่ถูกส่งต่อไปยังปลายทาง จนกว่าจะเปิดใช้งานอีกครั้ง' : 'ผู้ที่สแกนจะถูกส่งต่อไปยังปลายทางตามปกติ')
                : ($active ? 'Static QR Code ที่แจกจ่ายไปแล้วยังสแกนได้ตามปกติ สถานะนี้ใช้จัดการรายการในระบบเท่านั้น' : '') ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="status" value="<?= $active ? 'inactive' : 'active' ?>">
        <button type="submit" class="btn btn-outline-secondary"><i class="bi bi-<?= $active ? 'pause-circle' : 'play-circle' ?> me-1"></i><?= $active ? 'ปิดใช้งาน' : 'เปิดใช้งาน' ?></button>
      </form>
      <form method="post" action="<?= e(url('/qrcode/' . $id)) ?>" data-confirm-variant="delete"
            data-confirm="ลบ QR Code &quot;<?= e($row['name']) ?>&quot; ใช่หรือไม่?" data-confirm-text="<?= $isDynamic ? 'ลบแล้วกู้คืนไม่ได้ · QR ที่พิมพ์แจกไปแล้วจะสแกนไม่ได้อีก และประวัติการสแกนทั้งหมดจะถูกลบด้วย' : 'ลบแล้วกู้คืนไม่ได้ (ไฟล์ QR ที่ดาวน์โหลดไปแล้วยังใช้งานได้)' ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="_method" value="DELETE">
        <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash3 me-1"></i>ลบ</button>
      </form>
    </div>
  <?php endif; ?>
</div>

<?php if (!$active && $isDynamic): ?>
  <div class="alert alert-warning small"><i class="bi bi-pause-circle me-1"></i>
    Dynamic QR นี้ปิดใช้งานอยู่ · ผู้ที่สแกนจะเห็นหน้าแจ้งว่า QR Code ถูกปิดใช้งาน และไม่ถูกส่งต่อไปยังปลายทาง</div>
<?php elseif (!$active): ?>
  <div class="alert alert-secondary small"><i class="bi bi-info-circle me-1"></i>
    QR Code นี้ถูกตั้งเป็น "ไม่ใช้งาน" · เนื่องจากเป็น Static QR ข้อมูลอยู่ในภาพโดยตรง ไฟล์ที่แจกจ่ายไปแล้วจึงยังสแกนได้ หากต้องการยกเลิกการใช้งานจริง ให้นำภาพออกจากจุดที่ติดตั้ง</div>
<?php endif; ?>
<?php if ($isDynamic && $dynamic['base_local']): ?>
  <div class="alert alert-warning small"><i class="bi bi-exclamation-triangle me-1"></i>
    URL กลางในภาพ QR ตอนนี้คือ <code><?= e($dynamic['scan_url']) ?></code> ซึ่งเปิดได้เฉพาะในเครื่องนี้หรือวงแลนเดียวกัน ·
    ก่อนพิมพ์ใช้งานจริงให้ผู้ดูแลระบบตั้งค่า <code>app.url</code> (หรือ <code>app.qr_url</code>) เป็นโดเมนจริงของระบบ แล้วดาวน์โหลดภาพใหม่ (รหัส QR เดิมยังใช้ได้)</div>
<?php endif; ?>

<div class="row g-3">
  <div class="col-12 col-lg-5 col-xxl-4">
    <div class="card shadow-sm mb-3">
      <div class="card-body">
        <div class="qr-preview-box mx-auto"><?= $svg ?? '<div class="text-danger p-4">แสดง QR Code ไม่ได้</div>' ?></div>
        <?php foreach ($warnings as $w): ?>
          <div class="alert alert-warning small py-2 mt-2 mb-0"><i class="bi bi-exclamation-triangle me-1"></i><?= e($w) ?></div>
        <?php endforeach; ?>
      </div>
    </div>

    <form class="card shadow-sm" id="qr-saved-download" novalidate data-download-url="<?= e(url('/qrcode/' . $id . '/download')) ?>">
      <div class="card-header bg-transparent fw-semibold"><i class="bi bi-download me-2"></i>ดาวน์โหลดซ้ำ</div>
      <div class="card-body">
        <?= csrf_field() ?>
        <div class="btn-group w-100 mb-3" role="group" aria-label="รูปแบบไฟล์">
          <?php foreach (['png' => 'PNG', 'svg' => 'SVG', 'pdf' => 'PDF'] as $fmt => $label): ?>
            <input type="radio" class="btn-check" name="format" id="d-format-<?= e($fmt) ?>" value="<?= e($fmt) ?>"<?= $row['qr_format'] === $fmt ? ' checked' : '' ?>>
            <label class="btn btn-outline-primary" for="d-format-<?= e($fmt) ?>"><?= e($label) ?></label>
          <?php endforeach; ?>
        </div>
        <div class="row g-2 mb-3" data-format-panel="png svg">
          <div class="col-6">
            <label class="form-label" for="d-size_px">ขนาดภาพ (พิกเซล)</label>
            <select class="form-select" id="d-size_px" name="size_px">
              <?php foreach ($pngSizes as $px): ?><option value="<?= $px ?>"<?= $px === 1024 ? ' selected' : '' ?>><?= number_format($px) ?> × <?= number_format($px) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-6" data-format-panel="png">
            <label class="form-label" for="d-dpi">ความละเอียด (DPI)</label>
            <select class="form-select" id="d-dpi" name="dpi">
              <?php foreach ($dpis as $dpi): ?><option value="<?= $dpi ?>"<?= $dpi === 300 ? ' selected' : '' ?>><?= $dpi ?> DPI</option><?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="row g-2 mb-3" data-format-panel="pdf">
          <div class="col-6">
            <label class="form-label" for="d-pdf_mm">ขนาดพิมพ์ (มม.)</label>
            <input type="number" class="form-control" id="d-pdf_mm" name="pdf_mm" min="10" max="300" value="50">
          </div>
          <div class="col-6">
            <label class="form-label" for="d-pdf_page">หน้ากระดาษ</label>
            <select class="form-select" id="d-pdf_page" name="pdf_page">
              <?php foreach ($pdfPages as $value => $label): ?><option value="<?= e($value) ?>"><?= e($label) ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>
        <button type="submit" class="btn btn-primary w-100"><i class="bi bi-download me-1"></i>ดาวน์โหลด</button>
      </div>
    </form>
  </div>

  <div class="col-12 col-lg-7 col-xxl-8">
    <div class="card shadow-sm mb-3">
      <div class="card-header bg-transparent fw-semibold"><i class="bi bi-info-circle me-2"></i>รายละเอียด</div>
      <div class="card-body">
        <dl class="row mb-0">
          <dt class="col-sm-4 text-body-secondary fw-normal">ชื่อ QR Code</dt><dd class="col-sm-8 text-break"><?= e($row['name']) ?></dd>
          <dt class="col-sm-4 text-body-secondary fw-normal">รายละเอียด</dt><dd class="col-sm-8 text-break" style="white-space:pre-line"><?= $row['description'] !== null && $row['description'] !== '' ? e($row['description']) : '<span class="text-body-secondary">-</span>' ?></dd>
          <dt class="col-sm-4 text-body-secondary fw-normal">ประเภท</dt><dd class="col-sm-8"><?= e($types[$row['qr_type']][0] ?? $row['qr_type']) ?></dd>
          <dt class="col-sm-4 text-body-secondary fw-normal">รูปแบบ</dt><dd class="col-sm-8"><?= e($modes[$row['mode']] ?? $row['mode']) ?>
            <span class="text-body-secondary small">· <?= $isDynamic ? 'Redirect ผ่าน URL กลาง เปลี่ยนปลายทางได้โดยไม่ต้องพิมพ์ QR ใหม่' : 'ข้อมูลอยู่ในภาพ QR โดยตรง' ?></span></dd>
          <?php if ($isDynamic): ?>
            <dt class="col-sm-4 text-body-secondary fw-normal">URL กลาง (ในภาพ QR)</dt>
            <dd class="col-sm-8 text-break"><code><?= e($dynamic['scan_url']) ?></code></dd>
            <dt class="col-sm-4 text-body-secondary fw-normal">ปลายทางปัจจุบัน</dt>
            <dd class="col-sm-8 text-break"><?php if ($dynamic['destination'] !== null): ?><a href="<?= e($dynamic['destination']) ?>" target="_blank" rel="noopener noreferrer"><?= e($dynamic['destination']) ?> <i class="bi bi-box-arrow-up-right small"></i></a><?php else: ?><span class="text-danger">อ่านปลายทางไม่ได้</span><?php endif; ?></dd>
            <dt class="col-sm-4 text-body-secondary fw-normal">จำนวนการสแกน</dt>
            <dd class="col-sm-8"><?= number_format((int) $row['scan_count']) ?> ครั้ง<?= $row['last_scanned_at'] !== null ? ' · ล่าสุด ' . e(thai_date((string) $row['last_scanned_at'])) : '' ?></dd>
          <?php else: ?>
            <dt class="col-sm-4 text-body-secondary fw-normal">ข้อมูลปลายทาง</dt><dd class="col-sm-8 text-break"><?= e($row['destination'] !== '' ? $row['destination'] : '-') ?></dd>
          <?php endif; ?>
          <dt class="col-sm-4 text-body-secondary fw-normal">ผู้สร้าง</dt><dd class="col-sm-8"><?= e($creator) ?></dd>
          <dt class="col-sm-4 text-body-secondary fw-normal">วันที่สร้าง</dt><dd class="col-sm-8"><?= e(thai_date((string) $row['created_at'])) ?></dd>
          <dt class="col-sm-4 text-body-secondary fw-normal">แก้ไขล่าสุด</dt><dd class="col-sm-8"><?= $row['updated_at'] !== null ? e(thai_date((string) $row['updated_at'])) : '<span class="text-body-secondary">-</span>' ?></dd>
        </dl>
      </div>
    </div>
    <div class="card shadow-sm">
      <div class="card-header bg-transparent fw-semibold"><i class="bi bi-palette me-2"></i>การปรับแต่ง</div>
      <div class="card-body">
        <dl class="row mb-0 small">
          <dt class="col-sm-4 text-body-secondary fw-normal">สี QR / พื้นหลัง</dt>
          <dd class="col-sm-8">
            <span class="d-inline-block border rounded align-middle" style="width:18px;height:18px;background:<?= e($row['qr_color']) ?>"></span> <?= e($row['qr_color']) ?>
            &nbsp;/&nbsp;
            <?php if ($row['background_color'] === null): ?>โปร่งใส<?php else: ?>
              <span class="d-inline-block border rounded align-middle" style="width:18px;height:18px;background:<?= e($row['background_color']) ?>"></span> <?= e($row['background_color']) ?>
            <?php endif; ?>
          </dd>
          <dt class="col-sm-4 text-body-secondary fw-normal">รูปแบบจุด / มุม</dt>
          <dd class="col-sm-8"><?= e(\Core\Qr\QrStyle::DOT_STYLES[$style['dot_style'] ?? 'square'] ?? '-') ?> / <?= e(\Core\Qr\QrStyle::CORNER_STYLES[$style['corner_style'] ?? 'square'] ?? '-') ?></dd>
          <dt class="col-sm-4 text-body-secondary fw-normal">Error Correction</dt><dd class="col-sm-8"><?= e($row['error_correction']) ?></dd>
          <dt class="col-sm-4 text-body-secondary fw-normal">โลโก้</dt><dd class="col-sm-8"><?= $row['logo_path'] !== null ? 'มี (' . (int) ($style['logo_ratio'] ?? 22) . '%)' : 'ไม่มี' ?></dd>
        </dl>
      </div>
    </div>
  </div>
</div>

<?php if ($isDynamic): ?>
  <?php
  $st = $dynamic['stats'];
  $daily = $st['daily'];
  $every = max(1, (int) ceil(count($daily) / 10));
  $dailyChart = SvgChart::columns(
      array_map(static fn (array $d): string => (int) substr($d['date'], 8, 2) . '/' . (int) substr($d['date'], 5, 2), $daily),
      array_column($daily, 'n'), 'จำนวนการสแกนรายวัน', 720, 220, $every,
      array_map(static fn (array $d): string => thai_date($d['date'], false), $daily)
  );
  $hourChart = SvgChart::columns(array_map(static fn (int $h): string => (string) $h, range(0, 23)), $st['hours'], 'จำนวนการสแกนตามช่วงเวลาของวัน', 720, 180, 3,
      array_map(static fn (int $h): string => sprintf('%02d:00–%02d:59 น.', $h, $h), range(0, 23)), SvgChart::color(5));
  $deviceItems = [];
  $i = 0;
  foreach ($dynamic['devices'] as $k => $label) {
      $deviceItems[] = ['label' => $label, 'value' => $st['devices'][$k] ?? 0, 'color' => SvgChart::color($i++)];
  }
  ?>
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-4 mb-3" id="scan-stats">
    <h2 class="h5 mb-0"><i class="bi bi-graph-up me-2"></i>สถิติการสแกน</h2>
    <div class="btn-group btn-group-sm" role="group" aria-label="ช่วงเวลา">
      <?php foreach ($dynamic['ranges'] as $d => $label): ?>
        <a href="<?= e(url('/qrcode/' . $id . '?days=' . $d . '#scan-stats')) ?>" class="btn btn-outline-primary<?= $dynamic['days'] === $d ? ' active' : '' ?>"<?= $dynamic['days'] === $d ? ' aria-current="true"' : '' ?>><?= e($label) ?></a>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="row g-3 mb-3">
    <?php foreach ([
        ['การสแกน (' . $dynamic['ranges'][$dynamic['days']] . ')', $st['total'], 'broadcast', 'primary'],
        ['ผู้สแกนไม่ซ้ำ (นับรายวัน)', $st['unique'], 'people', 'success'],
        ['วันนี้', $st['today'], 'calendar-day', 'info'],
        ['ทั้งหมดตั้งแต่สร้าง', (int) $row['scan_count'], 'collection', 'secondary'],
    ] as [$label, $value, $icon, $color]): ?>
      <div class="col-6 col-xl-3">
        <div class="card shadow-sm h-100"><div class="card-body d-flex align-items-center gap-3">
          <span class="rounded-3 d-inline-flex align-items-center justify-content-center bg-<?= e($color) ?>-subtle text-<?= e($color) ?>-emphasis" style="width:44px;height:44px"><i class="bi bi-<?= e($icon) ?> fs-5"></i></span>
          <div><div class="text-body-secondary small"><?= e($label) ?></div><div class="fs-4 fw-semibold"><?= number_format($value) ?></div></div>
        </div></div>
      </div>
    <?php endforeach; ?>
  </div>
  <?php if ($st['total'] === 0): ?>
    <div class="card shadow-sm"><div class="card-body text-center text-body-secondary py-5">
      <i class="bi bi-broadcast fs-1 d-block mb-2"></i>ยังไม่มีการสแกนในช่วง <?= e($dynamic['ranges'][$dynamic['days']]) ?>
      <div class="small mt-1">ทดลองสแกน QR Code ด้วยโทรศัพท์ หรือเปิด <code><?= e($dynamic['scan_url']) ?></code> แล้วกลับมาดูหน้านี้</div>
    </div></div>
  <?php else: ?>
    <div class="row g-3">
      <div class="col-12 col-xl-8">
        <div class="card shadow-sm mb-3"><div class="card-header bg-transparent fw-semibold">การสแกนรายวัน</div>
          <div class="card-body qr-chart"><?= $dailyChart ?></div></div>
        <div class="card shadow-sm"><div class="card-header bg-transparent fw-semibold">ช่วงเวลาที่สแกน (นาฬิกา)</div>
          <div class="card-body qr-chart"><?= $hourChart ?></div></div>
      </div>
      <div class="col-12 col-xl-4">
        <div class="card shadow-sm mb-3"><div class="card-header bg-transparent fw-semibold">อุปกรณ์</div>
          <div class="card-body">
            <div class="mx-auto qr-chart" style="max-width:180px"><?= SvgChart::donut($deviceItems, 'สัดส่วนอุปกรณ์ที่สแกน', 180, 'ครั้ง') ?></div>
            <ul class="list-unstyled small mt-3 mb-0">
              <?php foreach ($deviceItems as $it): ?>
                <li class="d-flex align-items-center gap-2 mb-1"><span class="d-inline-block rounded" style="width:12px;height:12px;background:<?= e($it['color']) ?>"></span>
                  <?= e($it['label']) ?><span class="ms-auto fw-semibold"><?= number_format($it['value']) ?></span></li>
              <?php endforeach; ?>
            </ul>
          </div></div>
        <div class="card shadow-sm"><div class="card-header bg-transparent fw-semibold">ระบบปฏิบัติการ / เบราว์เซอร์</div>
          <div class="card-body small">
            <?php foreach (['os' => 'ระบบปฏิบัติการ', 'browsers' => 'เบราว์เซอร์ / แอป'] as $key => $title): ?>
              <div class="text-body-secondary mb-1"><?= e($title) ?></div>
              <ul class="list-unstyled mb-3">
                <?php foreach ($st[$key] as $name => $n): ?>
                  <li class="d-flex"><?= e((string) $name) ?><span class="ms-auto fw-semibold"><?= number_format($n) ?></span></li>
                <?php endforeach; ?>
              </ul>
            <?php endforeach; ?>
          </div></div>
      </div>
    </div>
    <div class="card shadow-sm mt-3">
      <div class="card-header bg-transparent fw-semibold">การสแกนล่าสุด <span class="text-body-secondary fw-normal small">· ไม่เก็บ IP หรือข้อมูลระบุตัวผู้สแกน</span></div>
      <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
          <thead><tr><th scope="col">วันเวลา</th><th scope="col">อุปกรณ์</th><th scope="col">ระบบปฏิบัติการ</th><th scope="col">เบราว์เซอร์ / แอป</th></tr></thead>
          <tbody>
            <?php foreach ($dynamic['recent'] as $log): ?>
              <tr>
                <td class="text-nowrap"><?= e(thai_date((string) $log['scanned_at'])) ?></td>
                <td><?= e($dynamic['devices'][$log['device']] ?? $log['device']) ?></td>
                <td><?= e($log['os'] !== '' ? $log['os'] : '-') ?></td>
                <td><?= e($log['browser'] !== '' ? $log['browser'] : '-') ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>
<?php endif; ?>

<script src="<?= e(asset('js/qrcode-saved.js')) ?>" defer></script>
