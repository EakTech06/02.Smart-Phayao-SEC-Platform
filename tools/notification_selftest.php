<?php

declare(strict_types=1);

// ทดสอบระบบแจ้งเตือนกลาง (Core\Flash, alert_box(), templates/notify_assets.php, ErrorHandler 419,
// เซสชันหมดอายุ) และตรวจโค้ดแบบ static ว่ายังไม่มีการเรียก SweetAlert/alert()/confirm() นอกระบบกลาง
// ไม่แตะฐานข้อมูล ไม่ส่งอีเมล/Telegram — รันซ้ำได้ทุกครั้งหลังแก้โค้ดแจ้งเตือน
//   php tools/notification_selftest.php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/core/bootstrap.php';

use Core\Flash;

$passed = 0;
$failed = [];
$check = static function (string $name, bool $ok, string $detail = '') use (&$passed, &$failed): void {
    if ($ok) {
        $passed++;
        echo "  ✓ {$name}\n";
    } else {
        $failed[] = $name;
        echo "  ✗ {$name}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
};
$render = static function (): string {
    ob_start();
    require BASE_PATH . '/templates/notify_assets.php';

    return (string) ob_get_clean();
};
$flashJson = static function (string $html): ?array {
    if (!preg_match('#<script type="application/json" id="flash-message">(.*?)</script>#s', $html, $m)) {
        return null;
    }

    return json_decode($m[1], true);
};

echo "Flash (PHP Session)\n";
$_SESSION = [];
Flash::success('บันทึกการแก้ไขเรียบร้อยแล้ว');
$check('เก็บรูปแบบตามเอกสาร $_SESSION[flash_message] = [type,title,message]',
    ($_SESSION['flash_message'] ?? null) === ['type' => 'success', 'title' => 'สำเร็จ', 'message' => 'บันทึกการแก้ไขเรียบร้อยแล้ว']);
$check('has() เป็น true เมื่อมีข้อความ', Flash::has());
$list = Flash::pull();
$check('pull() คืนรายการ 1 ข้อความ', count($list) === 1 && $list[0]['type'] === 'success');
$check('pull() ลบออกจาก Session (ไม่แสดงซ้ำเมื่อ Refresh)', !isset($_SESSION['flash_message']) && Flash::pull() === []);

Flash::success('A');
Flash::warning('B');
Flash::warning('B');
$list = Flash::pull();
$check('คิวหลายข้อความตามลำดับ และตัดข้อความซ้ำ', array_column($list, 'message') === ['A', 'B']);

foreach (['1', '2', '3', '4', '5'] as $m) {
    Flash::info($m);
}
$check('เก็บไม่เกิน 3 ข้อความ (ล่าสุด)', array_column(Flash::pull(), 'message') === ['3', '4', '5']);

Flash::set('evil', 'x');
$check('ประเภทที่ไม่รู้จักเปลี่ยนเป็น info', (Flash::pull()[0]['type'] ?? null) === 'info');

Flash::error(str_repeat('ก', 900), str_repeat('ข', 300));
$item = Flash::pull()[0];
$check('ตัดข้อความยาว (message ≤ 500, title ≤ 120)', mb_strlen($item['message']) === 500 && mb_strlen($item['title']) === 120);

$_SESSION['flash_message'] = ['type' => 'warning', 'message' => 'ตั้งเองตามเอกสาร'];
$item = Flash::pull()[0] ?? [];
$check('รับค่าที่ตั้งตรงใน $_SESSION (ไม่มี title ใช้ค่าเริ่มต้น)', ($item['title'] ?? '') === 'คำเตือน');

$_SESSION['flash_message'] = 'not-an-array';
$check('ข้อมูลเสียใน Session ไม่ทำให้ระบบล้ม', Flash::pull() === []);

flash_message('success', 'จาก helper');
$check('helper flash_message()', (Flash::pull()[0]['message'] ?? '') === 'จาก helper');

echo "notify_assets.php (PHP → JavaScript)\n";
$_SESSION = [];
$xss = '</script><script>alert(1)</script><img src=x onerror=alert(1)> "q" \'a\' &amp;';
Flash::error($xss, '<b>หัวเรื่อง</b>');
$html = $render();
preg_match('#id="flash-message">(.*?)</script>#s', $html, $m);
$raw = $m[1] ?? '';
$check('JSON ไม่มี < > & \' " แบบดิบ (ปิดแท็ก/แทรก HTML ไม่ได้)', $raw !== '' && strpbrk($raw, "<>&'") === false && !str_contains($raw, '</'));
$decoded = $flashJson($html);
$check('ถอด JSON แล้วได้ข้อความเดิมครบ', ($decoded[0]['message'] ?? null) === $xss && ($decoded[0]['title'] ?? null) === '<b>หัวเรื่อง</b>');
$check('มี <script> SweetAlert2 แบบระบุเวอร์ชันและ SRI', (bool) preg_match('#sweetalert2@\d+\.\d+\.\d+/.+integrity="sha384-#s', $html));
$check('โหลด notification-service.js', str_contains($html, 'js/notification-service.js'));
$check('Render ครั้งที่สองไม่มี flash (ลบหลังแสดง)', $flashJson($render()) === null);

echo "alert_box() (Bootstrap Alert)\n";
$box = alert_box('error', '<script>x</script>', true, 'หัว<เรื่อง>');
$check('error → alert-danger + role=alert + ปุ่มปิด', str_contains($box, 'alert-danger') && str_contains($box, 'role="alert"') && str_contains($box, 'btn-close'));
$check('escape ข้อความและหัวเรื่อง', !str_contains($box, '<script>') && str_contains($box, '&lt;script&gt;') && str_contains($box, 'หัว&lt;เรื่อง&gt;'));
$check('info → role=status aria-live=polite', str_contains(alert_box('info', 'x'), 'aria-live="polite"'));
$check('ประเภทที่ไม่รู้จักเป็น alert-info', str_contains(alert_box('weird', 'x'), 'alert-info'));
$check('ไม่ต้องการปุ่มปิด', !str_contains(alert_box('primary', 'x', false), 'btn-close') && str_contains(alert_box('primary', 'x', false), 'alert-primary'));

echo "ErrorHandler / Session\n";
$_SESSION = [];
$_SERVER = ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/x', 'HTTP_REFERER' => 'http://localhost/form', 'HTTP_ACCEPT' => 'text/html'];
$res = Core\ErrorHandler::toResponse(new Core\Exceptions\HttpException(419), Core\Request::capture());
$item = Flash::pull()[0] ?? [];
$check('419 (CSRF หมดอายุ) → redirect กลับ + Flash warning "หน้าเว็บหมดอายุ"',
    $res->status() === 302 && ($item['type'] ?? '') === 'warning' && ($item['title'] ?? '') === 'หน้าเว็บหมดอายุ');

$_SERVER['HTTP_ACCEPT'] = 'application/json';
$res = Core\ErrorHandler::toResponse(new Core\Exceptions\HttpException(403), Core\Request::capture());
$check('403 แบบ AJAX → JSON 403 ไม่ตั้ง Flash', $res->status() === 403 && !Flash::has());

$_SESSION = ['_uid' => 1, '_created' => time() - 10, '_last_activity' => time() - 999999];
$m = new ReflectionMethod(Core\Session::class, 'enforceTimeouts');
$m->invoke(null, 3600, 43200);
$item = Flash::pull()[0] ?? [];
$check('เซสชันหมดอายุ → ออกจากระบบ + Flash warning "หมดเวลาใช้งาน"', !isset($_SESSION['_uid']) && ($item['title'] ?? '') === 'หมดเวลาใช้งาน');

echo "Static: ใช้ระบบแจ้งเตือนกลางทั้งระบบ\n";
$js = glob(BASE_PATH . '/public/assets/js/*.js') ?: [];
$direct = [];
foreach ($js as $file) {
    if (basename($file) === 'notification-service.js') {
        continue;
    }
    $src = (string) file_get_contents($file);
    if (preg_match('/\bSwal\.(fire|mixin)\b/', $src)) {
        $direct[] = basename($file) . ' (Swal.fire)';
    }
    // อนุญาตเฉพาะ window.confirm ที่เป็นตัวสำรองเมื่อโหลดระบบกลางไม่ได้ใน app.js
    $count = preg_match_all('/(?<![\w.])(window\.)?(alert|confirm|prompt)\s*\(/', $src);
    if ($count > (basename($file) === 'app.js' ? 1 : 0)) {
        $direct[] = basename($file) . ' (alert/confirm/prompt)';
    }
}
$check('ไม่มี Swal.fire / alert() / confirm() / prompt() นอก notification-service.js', $direct === [], implode(', ', $direct));

$views = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(BASE_PATH . '/modules', FilesystemIterator::SKIP_DOTS));
$missing = [];
$inline = [];
foreach ($views as $file) {
    $path = $file->getPathname();
    if (!str_contains(str_replace('\\', '/', $path), '/views/') || !str_ends_with($path, '.php')) {
        continue;
    }
    $src = (string) file_get_contents($path);
    $rel = substr(str_replace('\\', '/', $path), strlen(str_replace('\\', '/', BASE_PATH)) + 1);
    // ฟอร์มลบ (method_field DELETE หรือ _method=DELETE) ต้องมี data-confirm ภายในแท็ก <form ...>
    if (preg_match_all('/<form\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>(?:(?!<\/form>).){0,600}?(?:name="_method" value="DELETE"|method_field\(\'DELETE\'\))/is', $src, $mm)) {
        foreach ($mm[0] as $form) {
            // แยกเฉพาะแท็กเปิด <form ...> แบบรู้จักเครื่องหมายคำพูด (ค่า attribute อาจมีแท็กปิดของ PHP อยู่ในเครื่องหมายคำพูด)
            preg_match('/^<form\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/is', $form, $tag);
            if (!str_contains($tag[0] ?? '', 'data-confirm=')) {
                $missing[] = $rel;
            }
        }
    }
    if (preg_match('/onclick\s*=\s*["\']\s*return\s+confirm/i', $src) || preg_match('/<script>(?:(?!<\/script>).)*\balert\(/is', $src)) {
        $inline[] = $rel;
    }
}
$check('ทุกฟอร์มลบ (DELETE) มีการยืนยัน data-confirm', $missing === [], implode(', ', array_unique($missing)));
$check('ไม่มี onclick="return confirm()" หรือ alert() แบบ inline ใน view', $inline === [], implode(', ', $inline));

$layouts = ['layout.php' => 'scripts.php', 'auth_layout.php' => 'notify_assets.php', 'public_layout.php' => 'notify_assets.php'];
foreach ($layouts as $layout => $needle) {
    $check("{$layout} โหลดระบบแจ้งเตือนกลาง", str_contains((string) file_get_contents(BASE_PATH . "/templates/{$layout}"), $needle));
}
$check('scripts.php โหลด notify_assets.php', str_contains((string) file_get_contents(BASE_PATH . '/templates/scripts.php'), 'notify_assets.php'));

$total = $passed + count($failed);
echo "\nผล: ผ่าน {$passed}/{$total}" . ($failed === [] ? " ✓\n" : "\nไม่ผ่าน: " . implode(' | ', $failed) . "\n");
exit($failed === [] ? 0 : 1);
