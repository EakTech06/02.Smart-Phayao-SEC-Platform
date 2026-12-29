<?php

declare(strict_types=1);

use Core\Router;
use Modules\CoreAdmin\Controllers\AffiliationController;
use Modules\CoreAdmin\Controllers\Api\UserApiController;
use Modules\CoreAdmin\Controllers\AuditController;
use Modules\CoreAdmin\Controllers\AuthController;
use Modules\CoreAdmin\Controllers\CalendarController;
use Modules\CoreAdmin\Controllers\DashboardController;
use Modules\CoreAdmin\Controllers\DepartmentController;
use Modules\CoreAdmin\Controllers\FileController;
use Modules\CoreAdmin\Controllers\NotificationController;
use Modules\CoreAdmin\Controllers\PdpaController;
use Modules\CoreAdmin\Controllers\PersonnelController;
use Modules\CoreAdmin\Controllers\ProfileController;
use Modules\CoreAdmin\Controllers\QrCodeController;
use Modules\CoreAdmin\Controllers\QrRedirectController;
use Modules\CoreAdmin\Controllers\ReportController;
use Modules\CoreAdmin\Controllers\RoleController;
use Modules\CoreAdmin\Controllers\ServiceRoomController;
use Modules\CoreAdmin\Controllers\ServiceStructureController;
use Modules\CoreAdmin\Controllers\SessionController;
use Modules\CoreAdmin\Controllers\SettingController;
use Modules\CoreAdmin\Controllers\TelegramController;
use Modules\CoreAdmin\Controllers\UserController;
use Modules\CoreAdmin\Controllers\UserPermissionController;

/** @var Router $router */

$userRead = 'perm:core.users.read_all,core.users.read_service_unit,core.users.read_department,core.users.read_own';
$userUpdate = 'perm:core.users.update_all,core.users.update_department';

$router->get('/', [DashboardController::class, 'home']);

// URL กลางของ Dynamic QR (สาธารณะ: ผู้สแกนไม่ต้องเข้าสู่ระบบ) บันทึกการสแกนแล้ว Redirect ไปปลายทาง
$router->get('/q/{code:[a-z0-9]+}', [QrRedirectController::class, 'go']);

$router->group(['middleware' => ['guest']], static function (Router $r): void {
    $r->get('/login', [AuthController::class, 'showLogin']);
    $r->post('/login', [AuthController::class, 'login'], ['csrf']);
});

$router->group(['middleware' => ['guest', '2fa.pending']], static function (Router $r): void {
    $r->get('/2fa', [AuthController::class, 'showTwoFactor']);
    $r->post('/2fa', [AuthController::class, 'verifyTwoFactor'], ['csrf']);
    $r->get('/2fa/setup', [AuthController::class, 'showTwoFactorSetup']);
    $r->post('/2fa/setup', [AuthController::class, 'confirmTwoFactorSetup'], ['csrf']);
});

$router->group(['middleware' => ['auth']], static function (Router $r): void {
    $r->post('/logout', [AuthController::class, 'logout'], ['csrf']);
    $r->get('/password/change', [AuthController::class, 'showChangePassword']);
    $r->post('/password/change', [AuthController::class, 'changePassword'], ['csrf']);
});

$router->group(['middleware' => ['auth', 'password.fresh']], static function (Router $r) use ($userRead, $userUpdate): void {
    $r->get('/dashboard', [DashboardController::class, 'index'], ['perm:core.dashboard.view']);

    $r->get('/users', [UserController::class, 'index'], [$userRead]);
    $r->get('/users/create', [UserController::class, 'create'], ['perm:core.users.create_all']);
    $r->post('/users', [UserController::class, 'store'], ['csrf', 'perm:core.users.create_all']);
    $r->get('/users/{id:\d+}', [UserController::class, 'show'], [$userRead]);
    $r->get('/users/{id:\d+}/edit', [UserController::class, 'edit'], [$userUpdate]);
    $r->put('/users/{id:\d+}', [UserController::class, 'update'], ['csrf', $userUpdate]);
    $r->post('/users/{id:\d+}/status', [UserController::class, 'toggleStatus'], ['csrf', $userUpdate]);
    $r->post('/users/{id:\d+}/reset-password', [UserController::class, 'resetPassword'], ['csrf', $userUpdate]);
    $r->delete('/users/{id:\d+}', [UserController::class, 'destroy'], ['csrf', 'perm:core.users.delete_all']);
});

$router->group(['prefix' => '/api/v1', 'middleware' => ['auth', 'password.fresh']], static function (Router $r) use ($userRead): void {
    $r->get('/me', [UserApiController::class, 'me']);
    $r->get('/users', [UserApiController::class, 'index'], [$userRead]);
    $r->get('/users/{id:\d+}', [UserApiController::class, 'show'], [$userRead]);
});

// เมนูผู้ดูแลระบบ + โปรไฟล์: ต้องเข้าสู่ระบบ และเปลี่ยนรหัสผ่านชั่วคราวแล้ว
$router->group(['middleware' => ['auth', 'password.fresh']], static function (Router $r): void {
    // Roles & Matrix
    $r->get('/roles', [RoleController::class, 'index'], ['perm:core.roles.read_all']);
    $r->post('/roles/{id:\d+}/matrix', [RoleController::class, 'updateMatrix'], ['csrf', 'perm:core.roles.update_all']);

    // User Permissions Override
    $r->get('/users/{id:\d+}/permissions', [UserPermissionController::class, 'edit'], ['perm:core.permissions.assign_all']);
    $r->post('/users/{id:\d+}/permissions', [UserPermissionController::class, 'store'], ['csrf', 'perm:core.permissions.assign_all']);
    $r->post('/users/{id:\d+}/permissions/delete', [UserPermissionController::class, 'destroy'], ['csrf', 'perm:core.permissions.assign_all']);

    // Audit Logs
    $r->get('/audit-logs', [AuditController::class, 'index'], ['perm:core.audit.read_all']);

    // Settings
    $r->get('/settings', [SettingController::class, 'index'], ['perm:core.settings.manage']);
    $r->post('/settings', [SettingController::class, 'update'], ['csrf', 'perm:core.settings.manage']);

    // Sessions Management
    $r->get('/sessions', [SessionController::class, 'index'], ['perm:core.sessions.read_all']);
    $r->delete('/sessions/{id}', [SessionController::class, 'destroy'], ['csrf', 'perm:core.sessions.manage_all']);

    // Phase 2: Personnel Base & Account Sync
    $empRead = 'perm:core.employees.read_all,core.employees.read_service_unit,core.employees.read_department,core.employees.read_own';
    // update_own: แก้ข้อมูลส่วนตัวของตนเอง (ฟิลด์ตาม PersonnelService::SELF_EDIT_FIELDS)
    $empUpdate = 'perm:core.employees.update_all,core.employees.update_department,core.employees.update_own';
    $r->get('/personnel', [PersonnelController::class, 'index'], [$empRead]);
    $r->get('/personnel/create', [PersonnelController::class, 'create'], ['perm:core.employees.create_all']);
    $r->post('/personnel', [PersonnelController::class, 'store'], ['csrf', 'perm:core.employees.create_all']);
    $r->get('/personnel/import', [PersonnelController::class, 'importForm'], ['perm:core.employees.import_all']);
    $r->get('/personnel/import/template', [PersonnelController::class, 'importTemplate'], ['perm:core.employees.import_all']);
    $r->post('/personnel/import', [PersonnelController::class, 'importPreview'], ['csrf', 'perm:core.employees.import_all']);
    $r->post('/personnel/import/confirm', [PersonnelController::class, 'importCommit'], ['csrf', 'perm:core.employees.import_all']);
    $r->post('/personnel/accounts/bulk', [PersonnelController::class, 'bulkAccounts'], ['csrf', 'perm:core.users.create_all']);
    $r->get('/personnel/{id:\d+}', [PersonnelController::class, 'show'], [$empRead]);
    $r->get('/personnel/{id:\d+}/edit', [PersonnelController::class, 'edit'], [$empUpdate]);
    $r->put('/personnel/{id:\d+}', [PersonnelController::class, 'update'], ['csrf', $empUpdate]);
    $r->delete('/personnel/{id:\d+}', [PersonnelController::class, 'destroy'], ['csrf', 'perm:core.employees.delete_all']);
    $r->post('/personnel/{id:\d+}/national-id', [PersonnelController::class, 'revealNationalId'], ['csrf', 'perm:core.employees.read_sensitive_all']);
    $r->post('/personnel/{id:\d+}/account', [PersonnelController::class, 'createAccount'], ['csrf', 'perm:core.users.create_all']);
    $r->post('/personnel/{id:\d+}/account/link', [PersonnelController::class, 'linkAccount'], ['csrf', 'perm:core.users.update_all']);

    // ข้อมูลห้องบริการ
    $r->get('/service-rooms', [ServiceRoomController::class, 'index'], ['perm:core.service_rooms.read_all']);
    $r->get('/service-rooms/create', [ServiceRoomController::class, 'create'], ['perm:core.service_rooms.manage_all']);
    $r->post('/service-rooms', [ServiceRoomController::class, 'store'], ['csrf', 'perm:core.service_rooms.manage_all']);
    $r->get('/service-rooms/{id:\d+}/edit', [ServiceRoomController::class, 'edit'], ['perm:core.service_rooms.manage_all']);
    $r->put('/service-rooms/{id:\d+}', [ServiceRoomController::class, 'update'], ['csrf', 'perm:core.service_rooms.manage_all']);
    $r->delete('/service-rooms/{id:\d+}', [ServiceRoomController::class, 'destroy'], ['csrf', 'perm:core.service_rooms.manage_all']);
    // ข้อมูลหลัก 3 ระดับ: ประเภท / ลักษณะ / ห้องเรียน-สถานที่ให้บริการ (หน้ารายการ = /service-rooms?tab=...)
    $r->post('/service-structure/{level:modes|types|locations}', [ServiceStructureController::class, 'store'], ['csrf', 'perm:core.service_rooms.manage_all']);
    $r->put('/service-structure/{level:modes|types|locations}/{id:\d+}', [ServiceStructureController::class, 'update'], ['csrf', 'perm:core.service_rooms.manage_all']);
    $r->post('/service-structure/{level:modes|types|locations}/{id:\d+}/active', [ServiceStructureController::class, 'toggle'], ['csrf', 'perm:core.service_rooms.manage_all']);
    $r->post('/service-structure/{level:modes|types|locations}/{id:\d+}/move', [ServiceStructureController::class, 'move'], ['csrf', 'perm:core.service_rooms.manage_all']);

    // ข้อมูลฝ่าย: สังกัดบุคลากร 3 ระดับ (สังกัดหลัก/สังกัดรอง/สังกัดย่อย) = ฝ่าย/หน่วยสำหรับสิทธิ์ผู้ใช้งานด้วย
    $r->get('/departments', [DepartmentController::class, 'index'], ['perm:core.departments.read_all']);
    $r->get('/affiliations/create', [AffiliationController::class, 'create'], ['perm:core.departments.update_all']);
    $r->post('/affiliations', [AffiliationController::class, 'store'], ['csrf', 'perm:core.departments.update_all']);
    $r->get('/affiliations/{id:\d+}/edit', [AffiliationController::class, 'edit'], ['perm:core.departments.update_all']);
    $r->put('/affiliations/{id:\d+}', [AffiliationController::class, 'update'], ['csrf', 'perm:core.departments.update_all']);
    $r->post('/affiliations/{id:\d+}/active', [AffiliationController::class, 'toggle'], ['csrf', 'perm:core.departments.update_all']);
    $r->post('/affiliations/{id:\d+}/move', [AffiliationController::class, 'move'], ['csrf', 'perm:core.departments.update_all']);

    // Phase 3: Shared Services & Google Integration
    // ไฟล์/เอกสาร (Google Shared Drive)
    $r->get('/files', [FileController::class, 'index'], ['perm:core.files.read_own']);
    $r->post('/files', [FileController::class, 'store'], ['csrf', 'perm:core.files.upload_own']);
    $r->get('/files/{uuid:[0-9a-f-]+}/download', [FileController::class, 'download']);
    $r->delete('/files/{uuid:[0-9a-f-]+}', [FileController::class, 'destroy'], ['csrf']);

    // ปฏิทินกลาง
    $r->get('/calendar', [CalendarController::class, 'index'], ['perm:core.calendar.read_all']);
    $r->get('/calendar/create', [CalendarController::class, 'create'], ['perm:core.calendar.read_all']);
    $r->post('/calendar', [CalendarController::class, 'store'], ['csrf', 'perm:core.calendar.read_all']);
    $r->get('/calendar/{id:\d+}', [CalendarController::class, 'show'], ['perm:core.calendar.read_all']);
    $r->get('/calendar/{id:\d+}/edit', [CalendarController::class, 'edit'], ['perm:core.calendar.read_all']);
    $r->put('/calendar/{id:\d+}', [CalendarController::class, 'update'], ['csrf', 'perm:core.calendar.read_all']);
    $r->delete('/calendar/{id:\d+}', [CalendarController::class, 'destroy'], ['csrf', 'perm:core.calendar.read_all']);

    // QR Code (บริการกลาง): ระยะที่ 1 Static QR + ปรับแต่ง + ดาวน์โหลด · ระยะที่ 2 บันทึกประวัติ + จัดการ + สิทธิ์
    // สิทธิ์รายการ (ของตนเอง / ทุกคน) ตรวจซ้ำใน QrCodeRecordService::findVisible / findManageable
    $qrAny = 'perm:core.qrcode.create_own,core.qrcode.read_all,core.qrcode.manage_all';
    $qrEdit = 'perm:core.qrcode.create_own,core.qrcode.manage_all';
    $r->get('/qrcode', [QrCodeController::class, 'dashboard'], [$qrAny]);
    $r->get('/qrcode/history', [QrCodeController::class, 'history'], [$qrAny]);
    $r->get('/qrcode/analytics', [QrCodeController::class, 'analytics'], [$qrAny]);
    $r->get('/qrcode/create', [QrCodeController::class, 'create'], ['perm:core.qrcode.create_own']);
    $r->post('/qrcode', [QrCodeController::class, 'store'], ['csrf', 'perm:core.qrcode.create_own']);
    $r->get('/qrcode/{id:\d+}', [QrCodeController::class, 'show'], [$qrAny]);
    $r->get('/qrcode/{id:\d+}/edit', [QrCodeController::class, 'edit'], [$qrEdit]);
    $r->put('/qrcode/{id:\d+}', [QrCodeController::class, 'update'], ['csrf', $qrEdit]);
    $r->post('/qrcode/{id:\d+}/status', [QrCodeController::class, 'status'], ['csrf', $qrEdit]);
    $r->delete('/qrcode/{id:\d+}', [QrCodeController::class, 'destroy'], ['csrf', $qrEdit]);
    $r->post('/qrcode/{id:\d+}/download', [QrCodeController::class, 'downloadSaved'], ['csrf', $qrAny]);
    $r->post('/qrcode/preview', [QrCodeController::class, 'preview'], ['csrf', $qrEdit]);
    $r->post('/qrcode/download', [QrCodeController::class, 'download'], ['csrf', $qrEdit]);
    $r->post('/qrcode/logo', [QrCodeController::class, 'uploadLogo'], ['csrf', $qrEdit]);
    $r->delete('/qrcode/logo/{token:[0-9a-f]+}', [QrCodeController::class, 'deleteLogo'], ['csrf', $qrEdit]);

    // การแจ้งเตือน (ของตนเองเท่านั้น)
    $r->get('/notifications', [NotificationController::class, 'index']);
    $r->get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
    $r->post('/notifications/read-all', [NotificationController::class, 'readAll'], ['csrf']);
    $r->post('/notifications/{id:\d+}/open', [NotificationController::class, 'open'], ['csrf']);
    // ผู้ใช้ลบการแจ้งเตือนของตนเองที่อ่านแล้ว
    $r->delete('/notifications/{id:\d+}', [NotificationController::class, 'destroy'], ['csrf']);
    $r->post('/notifications/delete-read', [NotificationController::class, 'destroyRead'], ['csrf']);

    // คำขอใช้สิทธิ์ PDPA
    $r->get('/pdpa', [PdpaController::class, 'index'], ['perm:core.pdpa.request_own']);
    $r->post('/pdpa', [PdpaController::class, 'store'], ['csrf', 'perm:core.pdpa.request_own']);
    $r->get('/pdpa/export', [PdpaController::class, 'export'], ['perm:core.pdpa.request_own']);
    $r->get('/pdpa/manage', [PdpaController::class, 'manage'], ['perm:core.pdpa.manage_all']);
    $r->get('/pdpa/{id:\d+}', [PdpaController::class, 'show'], ['perm:core.pdpa.request_own,core.pdpa.manage_all']);
    $r->post('/pdpa/{id:\d+}/cancel', [PdpaController::class, 'cancel'], ['csrf', 'perm:core.pdpa.request_own']);
    $r->post('/pdpa/{id:\d+}/handle', [PdpaController::class, 'handle'], ['csrf', 'perm:core.pdpa.manage_all']);

    // Phase 4: รายงานภาพรวมของหน่วยงาน (ทั้งหน่วยงาน หรือเฉพาะฝ่ายที่สังกัด)
    $r->get('/reports/overview', [ReportController::class, 'overview'], ['perm:core.reports.view_all,core.reports.view_department']);
    $r->get('/reports/overview/export', [ReportController::class, 'export'], ['perm:core.reports.view_all,core.reports.view_department']);

    // ทดสอบการเชื่อมต่อ Google Workspace
    $r->post('/settings/google-test', [SettingController::class, 'testGoogle'], ['csrf', 'perm:core.settings.manage']);
    // Telegram Bot: ทดสอบ / ตั้งหรือยกเลิก Webhook
    $r->post('/settings/telegram-test', [TelegramController::class, 'adminTest'], ['csrf', 'perm:core.settings.manage']);
    $r->post('/settings/telegram-webhook', [TelegramController::class, 'adminWebhook'], ['csrf', 'perm:core.settings.manage']);
    $r->delete('/settings/telegram-webhook', [TelegramController::class, 'adminWebhook'], ['csrf', 'perm:core.settings.manage']);

    // Profile
    $r->get('/profile', [ProfileController::class, 'index']);
    $r->post('/profile', [ProfileController::class, 'update'], ['csrf']);
    $r->post('/profile/password', [ProfileController::class, 'updatePassword'], ['csrf']);
    // ลายเซ็นสำหรับลงนามเอกสาร (ดูภาพได้เฉพาะเจ้าของ)
    $r->post('/profile/signature', [ProfileController::class, 'signatureStore'], ['csrf']);
    $r->delete('/profile/signature', [ProfileController::class, 'signatureDestroy'], ['csrf']);
    $r->get('/profile/signature/image', [ProfileController::class, 'signatureImage']);
    $r->put('/profile/signature/style', [ProfileController::class, 'signatureStyle'], ['csrf']);
    // เชื่อมบัญชี Telegram เพื่อรับการแจ้งเตือน
    $r->post('/profile/telegram/link', [TelegramController::class, 'link'], ['csrf']);
    $r->post('/profile/telegram/check', [TelegramController::class, 'check'], ['csrf']);
    $r->post('/profile/telegram/test', [TelegramController::class, 'test'], ['csrf']);
    $r->put('/profile/telegram', [TelegramController::class, 'update'], ['csrf']);
    $r->delete('/profile/telegram', [TelegramController::class, 'destroy'], ['csrf']);
});

// Webhook ของ Telegram Bot (ไม่ต้องเข้าสู่ระบบ ตรวจด้วย secret token ใน header)
$router->post('/telegram/webhook', [TelegramController::class, 'webhook']);
