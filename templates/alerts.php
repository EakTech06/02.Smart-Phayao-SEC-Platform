<?php
/*
 * Bootstrap Alert จาก Session::flash('success'|'error'|'warning'|'info') แบบเดิม
 * ใช้กับข้อความที่ควรค้างอยู่ในหน้า (เช่น ข้อผิดพลาดการเข้าสู่ระบบ คำแนะนำให้เปลี่ยนรหัสผ่าน)
 * ผลลัพธ์การเพิ่ม/แก้ไข/ลบ ให้ใช้ Core\Flash (แสดงผ่าน SweetAlert2 ใน notify_assets.php)
 */
foreach (['success' => 'success', 'error' => 'danger', 'warning' => 'warning', 'info' => 'info'] as $key => $type):
    $msg = Core\Session::getFlash($key);
    if (is_string($msg) && $msg !== ''):
        echo alert_box($type, $msg);
    endif;
endforeach;
