<?php

declare(strict_types=1);

namespace Modules\CoreAdmin\Controllers;

use Core\Controller;
use Core\Database;
use Core\Flash;
use Core\Response;
use Core\Audit;

final class SettingController extends Controller
{
    public function index(): Response
    {
        $this->authorize('core.settings.manage');
        $settings = Database::instance()->fetchAll('SELECT * FROM settings');
        
        return $this->view('core_admin::settings/index', [
            'title' => 'ตั้งค่าระบบ',
            'settings' => $settings,
        ]);
    }

    public function update(): Response
    {
        $this->authorize('core.settings.manage');
        $inputs = (array) $this->request->input('settings', []);
        $inputs = self::validateBranding($inputs);
        $inputs = self::validateAcademicYearDates($inputs);
        unset($inputs[self::LOGO_KEY]); // โลโก้เปลี่ยนได้ผ่านการอัปโหลด/ลบเท่านั้น
        $logo = $this->processLogo(); // null = ไม่เปลี่ยน, '' = ลบ, ชื่อไฟล์ = อัปโหลดใหม่
        $oldLogo = basename((string) \Core\Setting::get(self::LOGO_KEY, ''));
        if ($logo !== null) {
            $inputs[self::LOGO_KEY] = $logo;
        }
        $db = Database::instance();

        $db->transaction(static function (Database $db) use ($inputs): void {
            foreach ($inputs as $key => $val) {
                $db->update(
                    'settings', 
                    ['setting_value' => is_scalar($val) ? (string) $val : ''], 
                    ['setting_key' => $key]
                );
            }
            // วันที่ปีการศึกษาในตั้งค่าคือวันที่ของปีการศึกษาปัจจุบัน: อัปเดต academic_years ให้ตรงกัน
            if (isset($inputs[self::AY_START_KEY], $inputs[self::AY_END_KEY])) {
                $db->update(
                    'academic_years',
                    ['start_date' => $inputs[self::AY_START_KEY], 'end_date' => $inputs[self::AY_END_KEY]],
                    ['is_current' => 1]
                );
            }
        });

        if ($logo !== null && $oldLogo !== '' && $oldLogo !== $logo && is_file(self::logoDir() . $oldLogo)) {
            @unlink(self::logoDir() . $oldLogo);
        }

        Audit::log('settings.updated', 'core', 'settings', null, null, $inputs);
        Flash::success('บันทึกการตั้งค่าเรียบร้อยแล้ว');
        return $this->redirect('/settings');
    }

    public const LOGO_KEY = 'app.logo';
    private const LOGO_MAX_SIZE = 1024 * 1024; // 1MB
    private const LOGO_MIME = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];

    private static function logoDir(): string
    {
        return BASE_PATH . '/public/uploads/branding/';
    }

    /**
     * โลโก้ระบบ: ตรวจว่าเป็นไฟล์ภาพจริง (PNG/JPG/WebP ไม่เกิน 1MB) ตั้งชื่อไฟล์ใหม่แบบสุ่ม
     * ไม่รับ SVG เพราะเปิดตรงแล้วรันสคริปต์ได้
     * @return ?string null = ไม่เปลี่ยน, '' = ลบโลโก้, อื่น ๆ = ชื่อไฟล์ใหม่
     */
    private function processLogo(): ?string
    {
        $f = $_FILES['logo'] ?? null;
        if (is_array($f) && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $fail = static fn (string $msg) => throw new \Core\Exceptions\ValidationException(['logo' => [$msg]]);
            if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
                $fail('อัปโหลดโลโก้ไม่สำเร็จ');
            }
            if ((int) $f['size'] > self::LOGO_MAX_SIZE) {
                $fail('ขนาดไฟล์โลโก้ต้องไม่เกิน 1MB');
            }
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file((string) $f['tmp_name']);
            $size = @getimagesize((string) $f['tmp_name']);
            if (!isset(self::LOGO_MIME[$mime]) || $size === false) {
                $fail('โลโก้ต้องเป็นไฟล์ภาพ PNG, JPG หรือ WebP');
            }
            if ($size[0] < 32 || $size[1] < 32 || $size[0] > 4096 || $size[1] > 4096) {
                $fail('ขนาดภาพโลโก้ต้องอยู่ระหว่าง 32-4096 พิกเซล');
            }
            if (!is_dir(self::logoDir()) && !mkdir(self::logoDir(), 0755, true)) {
                $fail('ไม่สามารถสร้างโฟลเดอร์เก็บโลโก้ได้');
            }
            $name = 'logo_' . bin2hex(random_bytes(8)) . '.' . self::LOGO_MIME[$mime];
            if (!move_uploaded_file((string) $f['tmp_name'], self::logoDir() . $name)) {
                $fail('บันทึกไฟล์โลโก้ไม่สำเร็จ');
            }

            return $name;
        }

        return $this->request->input('remove_logo') === '1' ? '' : null;
    }

    /** ชื่อระบบ: key => [ชื่อช่อง, ความยาวสูงสุด, บังคับกรอก] */
    public const BRANDING = [
        'app.name' => ['ชื่อระบบ (เต็ม)', 120, true],
        'app.brand_main' => ['ชื่อบรรทัดหลัก', 40, true],
        'app.brand_sub' => ['ชื่อบรรทัดรอง', 40, false],
        'app.short_name' => ['ชื่อย่อ (มือถือ)', 20, true],
        'app.tagline' => ['คำอธิบายระบบ', 150, false],
    ];

    /** ตัดช่องว่างหัวท้าย ตรวจความยาว/ค่าว่าง ของช่องชื่อระบบ (ช่องอื่นผ่านไปตามเดิม) */
    private static function validateBranding(array $inputs): array
    {
        $errors = [];
        foreach (self::BRANDING as $key => [$label, $max, $required]) {
            if (!array_key_exists($key, $inputs)) {
                continue;
            }
            $value = trim(preg_replace('/\s+/u', ' ', is_scalar($inputs[$key]) ? (string) $inputs[$key] : '') ?? '');
            $field = 'settings.' . $key;
            if ($required && $value === '') {
                $errors[$field][] = "กรุณากรอก{$label}";
            } elseif (mb_strlen($value) > $max) {
                $errors[$field][] = "{$label} ต้องไม่เกิน {$max} ตัวอักษร";
            }
            $inputs[$key] = $value;
        }
        if ($errors !== []) {
            throw new \Core\Exceptions\ValidationException($errors);
        }

        return $inputs;
    }

    public const AY_START_KEY = 'academic_year.start_date';
    public const AY_END_KEY = 'academic_year.end_date';
    /** ช่องที่แสดงเป็นตัวเลือกวันที่ (Y-m-d) */
    public const DATE_KEYS = [self::AY_START_KEY, self::AY_END_KEY];

    /** วันที่เริ่มต้น/สิ้นสุดปีการศึกษา: ต้องกรอกทั้งคู่ เป็นวันที่จริง วันสิ้นสุดหลังวันเริ่มต้น และช่วงไม่เกิน 1 ปี */
    private static function validateAcademicYearDates(array $inputs): array
    {
        if (!array_key_exists(self::AY_START_KEY, $inputs) && !array_key_exists(self::AY_END_KEY, $inputs)) {
            return $inputs;
        }
        $errors = [];
        $dates = [];
        foreach ([self::AY_START_KEY => 'วันที่เริ่มต้นปีการศึกษา', self::AY_END_KEY => 'วันที่สิ้นสุดปีการศึกษา'] as $key => $label) {
            $value = trim(is_scalar($inputs[$key] ?? null) ? (string) $inputs[$key] : '');
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            if ($value === '') {
                $errors['settings.' . $key][] = "กรุณาเลือก{$label}";
            } elseif ($d === false || $d->format('Y-m-d') !== $value) {
                $errors['settings.' . $key][] = "{$label}ไม่ถูกต้อง";
            } else {
                $dates[$key] = $d;
            }
            $inputs[$key] = $value;
        }
        if (count($dates) === 2) {
            $start = $dates[self::AY_START_KEY];
            $end = $dates[self::AY_END_KEY];
            if ($end <= $start) {
                $errors['settings.' . self::AY_END_KEY][] = 'วันที่สิ้นสุดต้องอยู่หลังวันที่เริ่มต้นปีการศึกษา';
            } elseif ($end > $start->modify('+1 year')) {
                $errors['settings.' . self::AY_END_KEY][] = 'ช่วงปีการศึกษาต้องไม่เกิน 1 ปี';
            }
        }
        if ($errors !== []) {
            throw new \Core\Exceptions\ValidationException($errors);
        }

        return $inputs;
    }

    /** ping Apps Script: ตรวจลายเซ็น, สิทธิ์ Shared Drive, Calendar และโควตาอีเมล */
    public function testGoogle(): Response
    {
        $this->authorize('core.settings.manage');
        try {
            $info = \Core\GoogleWorkspace::call('ping');
            Flash::success(sprintf(
                'เชื่อมต่อ Google Workspace สำเร็จ — บัญชี: %s · โฟลเดอร์ Shared Drive: %s · ปฏิทิน: %s · โควตาอีเมลวันนี้: %s',
                (string) ($info['account'] ?? '-'),
                (string) ($info['folder'] ?? '-'),
                (string) ($info['calendar'] ?? 'ไม่ได้ตั้ง CALENDAR_ID'),
                (string) ($info['mailQuota'] ?? '-')
            ));
        } catch (\Core\GoogleWorkspaceException $e) {
            Flash::error('เชื่อมต่อไม่สำเร็จ: ' . $e->getMessage());
        }

        return $this->redirect('/settings');
    }
}