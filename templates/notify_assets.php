<?php
/*
 * ระบบแจ้งเตือนกลาง: SweetAlert2 + NotificationService/ConfirmService + Flash Message จาก PHP
 * ใช้ร่วมกันทุก layout (layout, auth_layout, public_layout) — ต้อง require ก่อนสคริปต์ของหน้า
 *
 * Flash Message ส่งเป็น JSON ใน <script type="application/json"> (ไม่ถูกรันเป็นโค้ด)
 * และ encode ด้วย JSON_HEX_* จึงไม่สามารถปิดแท็ก </script> หรือแทรก HTML ได้ (กัน XSS)
 */
$flashMessages = Core\Flash::pull();
?>
<?php if ($flashMessages !== []): ?>
<script type="application/json" id="flash-message"><?= json_encode(
    $flashMessages,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
) ?></script>
<?php endif; ?>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.26.28/dist/sweetalert2.all.min.js"
        integrity="sha384-dBkkHCj71/ardnpAAutGl7bDkHoiAWtqr0+/eMoN90imydFo7Nb/eNmD/X6GvBzL"
        crossorigin="anonymous"></script>
<script src="<?= e(asset('js/notification-service.js')) ?>"></script>
