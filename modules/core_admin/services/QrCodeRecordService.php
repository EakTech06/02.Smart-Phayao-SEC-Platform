<?php

declare(strict_types=1);

namespace Modules\CoreAdmin\Services;

use Core\Audit;
use Core\Auth;
use Core\Crypto;
use Core\Database;
use Core\Exceptions\HttpException;
use Core\Exceptions\ValidationException;
use Core\Qr\QrRenderer;
use Core\Qr\QrStyle;
use Core\Rbac;
use Core\Validator;

/**
 * QR Code ที่บันทึกไว้ (ประวัติ / จัดการ / สิทธิ์)
 *
 * สิทธิ์:
 *   core.qrcode.create_own  สร้าง บันทึก และจัดการ QR ของตนเอง
 *   core.qrcode.read_all    ดูและดาวน์โหลด QR ของทุกคน
 *   core.qrcode.manage_all  แก้ไข เปลี่ยนสถานะ ลบ QR ของทุกคน
 *
 * qr_content และ form_data เข้ารหัสด้วย Core\Crypto (มีรหัสผ่าน Wi-Fi / ข้อมูลส่วนบุคคลได้)
 * Dynamic QR: qr_content = ปลายทางจริง, ภาพ QR = URL กลาง /q/{short_code} (QrDynamicService)
 */
final class QrCodeRecordService
{
    public const STATUSES = ['active' => 'ใช้งาน', 'inactive' => 'ไม่ใช้งาน'];
    public const MODES = ['static' => 'Static QR', 'dynamic' => 'Dynamic QR'];
    public const PER_PAGE = 20;

    /** ช่องรูปแบบที่บันทึกใน style (นอกจาก qr_color / background_color / error_correction) */
    private const STYLE_KEYS = ['corner_custom', 'corner_color', 'dot_style', 'corner_style', 'corner_dot_style', 'margin', 'logo_ratio'];

    private const SELECT = 'SELECT q.*, u.username AS creator_username,
            TRIM(CONCAT(COALESCE(e.title_name, \'\'), COALESCE(e.first_name, \'\'), \' \', COALESCE(e.last_name, \'\'))) AS creator_name
        FROM qr_codes q
        LEFT JOIN users u ON u.id = q.created_by
        LEFT JOIN employees e ON e.id = u.employee_id';

    // ------------------------------------------------------------------ สิทธิ์

    public static function canCreate(): bool
    {
        return Rbac::can('core.qrcode.create_own');
    }

    public static function canViewAll(): bool
    {
        return Rbac::canAny(['core.qrcode.read_all', 'core.qrcode.manage_all']);
    }

    public static function canView(array $row): bool
    {
        return self::isOwner($row) || self::canViewAll();
    }

    public static function canManage(array $row): bool
    {
        return (self::isOwner($row) && self::canCreate()) || Rbac::can('core.qrcode.manage_all');
    }

    private static function isOwner(array $row): bool
    {
        return $row['created_by'] !== null && (int) $row['created_by'] === (int) Auth::id();
    }

    /** เงื่อนไข SQL จำกัดรายการตามสิทธิ์ @return array{string, list<mixed>} */
    private static function scope(bool $mineOnly = false): array
    {
        if ($mineOnly || !self::canViewAll()) {
            return ['q.created_by = ?', [(int) Auth::id()]];
        }

        return ['1 = 1', []];
    }

    // ------------------------------------------------------------------ อ่าน

    public static function find(int $id): ?array
    {
        return Database::instance()->fetch(self::SELECT . ' WHERE q.id = ?', [$id]);
    }

    /** หา QR ที่ผู้ใช้มีสิทธิ์ดู · ไม่มีสิทธิ์ตอบ 404 (ไม่บอกว่ามีรายการอยู่) */
    public static function findVisible(int $id): array
    {
        $row = self::find($id);
        if ($row === null || !self::canView($row)) {
            throw new HttpException(404);
        }

        return $row;
    }

    public static function findManageable(int $id): array
    {
        $row = self::findVisible($id);
        if (!self::canManage($row)) {
            throw new HttpException(403);
        }

        return $row;
    }

    /** @return array{total:int, active:int, inactive:int, dynamic:int, static:int, scans:int, by_type:array<string,int>, latest:list<array>, scope_all:bool} */
    public static function dashboard(): array
    {
        $db = Database::instance();
        [$where, $params] = self::scope();
        $counts = $db->fetch("SELECT COUNT(*) AS total, COALESCE(SUM(q.status = 'active'), 0) AS active,
                COALESCE(SUM(q.mode = 'dynamic'), 0) AS dynamic, COALESCE(SUM(q.scan_count), 0) AS scans
            FROM qr_codes q WHERE {$where}", $params) ?? [];
        $byType = array_fill_keys(array_keys(QrPayloadBuilder::TYPES), 0);
        foreach ($db->fetchAll("SELECT q.qr_type, COUNT(*) AS n FROM qr_codes q WHERE {$where} GROUP BY q.qr_type", $params) as $r) {
            if (isset($byType[$r['qr_type']])) {
                $byType[$r['qr_type']] = (int) $r['n'];
            }
        }

        return [
            'total' => (int) ($counts['total'] ?? 0),
            'active' => (int) ($counts['active'] ?? 0),
            'inactive' => (int) ($counts['total'] ?? 0) - (int) ($counts['active'] ?? 0),
            'dynamic' => (int) ($counts['dynamic'] ?? 0),
            'static' => (int) ($counts['total'] ?? 0) - (int) ($counts['dynamic'] ?? 0),
            'scans' => (int) ($counts['scans'] ?? 0),
            'by_type' => $byType,
            'latest' => $db->fetchAll(self::SELECT . " WHERE {$where} ORDER BY q.id DESC LIMIT 6", $params),
            'scope_all' => self::canViewAll(),
        ];
    }

    /**
     * @param array{q?:string,type?:string,mode?:string,status?:string,owner?:string,page?:int} $f
     * @return array{rows:list<array>, total:int, page:int, pages:int}
     */
    public static function paginate(array $f): array
    {
        [$where, $params] = self::scope(($f['owner'] ?? '') === 'mine');
        $q = trim((string) ($f['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . addcslashes(mb_substr($q, 0, 100), '%_\\') . '%';
            $where .= ' AND (q.name LIKE ? OR q.description LIKE ? OR q.destination LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        if (array_key_exists((string) ($f['type'] ?? ''), QrPayloadBuilder::TYPES)) {
            $where .= ' AND q.qr_type = ?';
            $params[] = $f['type'];
        }
        if (array_key_exists((string) ($f['mode'] ?? ''), self::MODES)) {
            $where .= ' AND q.mode = ?';
            $params[] = $f['mode'];
        }
        if (array_key_exists((string) ($f['status'] ?? ''), self::STATUSES)) {
            $where .= ' AND q.status = ?';
            $params[] = $f['status'];
        }
        $db = Database::instance();
        $total = (int) $db->fetchColumn("SELECT COUNT(*) FROM qr_codes q WHERE {$where}", $params);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = max(1, min($pages, (int) ($f['page'] ?? 1)));
        $offset = ($page - 1) * self::PER_PAGE;
        $rows = $db->fetchAll(self::SELECT . " WHERE {$where} ORDER BY q.id DESC LIMIT " . self::PER_PAGE . " OFFSET {$offset}", $params);

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /**
     * id ของ Dynamic QR ที่ผู้ใช้ดูสถิติได้ · null = ทุกรายการ (ผู้มีสิทธิ์ดูทั้งหมดและไม่ได้เลือกเฉพาะของฉัน)
     * @return list<int>|null
     */
    public static function dynamicIds(bool $mineOnly = false): ?array
    {
        if (!$mineOnly && self::canViewAll()) {
            return null;
        }

        return array_map('intval', array_column(Database::instance()->fetchAll(
            "SELECT id FROM qr_codes WHERE mode = 'dynamic' AND created_by = ?", [(int) Auth::id()]), 'id'));
    }

    /** สรุป Dynamic QR ตามสิทธิ์ @return array{total:int, active:int, scans:int} */
    public static function dynamicSummary(bool $mineOnly = false): array
    {
        [$where, $params] = self::scope($mineOnly);
        $r = Database::instance()->fetch("SELECT COUNT(*) AS total, COALESCE(SUM(q.status = 'active'), 0) AS active, COALESCE(SUM(q.scan_count), 0) AS scans
            FROM qr_codes q WHERE {$where} AND q.mode = 'dynamic'", $params) ?? [];

        return ['total' => (int) ($r['total'] ?? 0), 'active' => (int) ($r['active'] ?? 0), 'scans' => (int) ($r['scans'] ?? 0)];
    }

    /** ค่าที่ใช้เติมฟอร์มแก้ไข (ถอดรหัส form_data) */
    public static function formState(array $row): array
    {
        $form = json_decode(Crypto::decrypt((string) $row['form_data']), true) ?: [];
        $style = json_decode((string) $row['style'], true) ?: [];

        return $form + [
            'qr_type' => $row['qr_type'],
            'mode' => $row['mode'],
            'fg_color' => $row['qr_color'],
            'bg_color' => $row['background_color'] ?? '#ffffff',
            'bg_transparent' => $row['background_color'] === null ? '1' : '',
            'error_correction' => $row['error_correction'],
            'name' => $row['name'],
            'description' => (string) $row['description'],
            'format' => $row['qr_format'],
        ] + $style;
    }

    /** ตัววาด QR จากข้อมูลที่บันทึก */
    public static function renderer(array $row): QrRenderer
    {
        $style = json_decode((string) $row['style'], true) ?: [];
        $logo = self::logoFile($row);

        return QrRenderer::make(self::encodedData($row), QrStyle::fromArray([
            'level' => $row['error_correction'],
            'foreground' => $row['qr_color'],
            'background' => $row['background_color'],
            'corner_color' => ($style['corner_custom'] ?? '') === '1' ? ($style['corner_color'] ?? null) : null,
            'dot_style' => $style['dot_style'] ?? 'square',
            'corner_style' => $style['corner_style'] ?? 'square',
            'corner_dot_style' => $style['corner_dot_style'] ?? 'square',
            'margin' => (int) ($style['margin'] ?? 4),
            'logo_file' => $logo,
            'logo_ratio' => ((int) ($style['logo_ratio'] ?? 22)) / 100,
        ]));
    }

    /** ข้อมูลที่บรรจุในภาพ QR: Static = ข้อมูลจริง · Dynamic = URL กลางของระบบ */
    public static function encodedData(array $row): string
    {
        if ($row['mode'] === 'dynamic') {
            return QrDynamicService::scanUrl((string) $row['short_code']);
        }

        return Crypto::decrypt((string) $row['qr_content']);
    }

    /** ปลายทางจริงของ Dynamic QR (ถอดรหัส) */
    public static function dynamicDestination(array $row): ?string
    {
        return $row['mode'] === 'dynamic' ? QrDynamicService::destination($row) : null;
    }

    public static function logoFile(array $row): ?string
    {
        $rel = (string) ($row['logo_path'] ?? '');
        if (preg_match('#^saved/[0-9]+-[0-9a-f]{16}\.png$#', $rel) !== 1) {
            return null;
        }
        $path = self::storageDir() . '/' . $rel;

        return is_file($path) ? $path : null;
    }

    // ------------------------------------------------------------------ เขียน

    /** @throws ValidationException */
    public static function create(array $input): int
    {
        $meta = self::validateMeta($input);
        unset($input['record_id']);
        ['payload' => $payload, 'type' => $type, 'renderer' => $r, 'mode' => $mode] = QrCodeService::fromInput($input);
        $style = $r->style;
        $db = Database::instance();
        $code = $mode === 'dynamic' ? QrDynamicService::generateCode() : null;

        $id = $db->transaction(static function () use ($db, $meta, $payload, $type, $style, $input, $mode, $code): int {
            $id = $db->insert('qr_codes', self::row($meta, $payload, $type, $style, $input) + [
                'mode' => $mode,
                'short_code' => $code,
                'status' => 'active',
                'created_by' => Auth::id(),
                'created_at' => Database::now(),
            ]);
            if ($style->logoFile !== null) {
                $db->update('qr_codes', ['logo_path' => self::storeLogo($id, $style->logoFile)], ['id' => $id]);
            }

            return $id;
        });
        self::discardTempLogo($input);
        Audit::log('qrcode.create', 'core', 'qr_code', $id, null, ['name' => $meta['name'], 'qr_type' => $type, 'mode' => $mode]);

        return $id;
    }

    /** @throws ValidationException */
    public static function update(array $row, array $input): void
    {
        $meta = self::validateMeta($input);
        $input['logo_saved'] = (string) $row['id']; // ใช้โลโก้เดิมได้ ถ้าไม่ได้อัปโหลดใหม่หรือนำออก
        // โหมดเปลี่ยนไม่ได้หลังบันทึก (ภาพที่พิมพ์ไปแล้วจะใช้ไม่ได้) · Dynamic ใช้รหัสเดิม QR ที่พิมพ์แล้วจึงชี้ปลายทางใหม่ทันที
        $input['mode'] = (string) $row['mode'];
        $input['record_id'] = (string) $row['id'];
        ['payload' => $payload, 'type' => $type, 'renderer' => $r] = QrCodeService::fromInput($input);
        $style = $r->style;
        $id = (int) $row['id'];
        $oldLogo = self::logoFile($row);

        $data = self::row($meta, $payload, $type, $style, $input) + ['updated_by' => Auth::id(), 'updated_at' => Database::now()];
        if ($style->logoFile === null) {
            $data['logo_path'] = null;
        } elseif ($style->logoFile !== $oldLogo) {
            $data['logo_path'] = self::storeLogo($id, $style->logoFile);
        }
        Database::instance()->update('qr_codes', $data, ['id' => $id]);
        if ($oldLogo !== null && ($style->logoFile === null || $style->logoFile !== $oldLogo)) {
            @unlink($oldLogo);
        }
        self::discardTempLogo($input);
        // บันทึกว่าเปลี่ยนปลายทาง Dynamic หรือไม่ (ไม่บันทึกตัว URL ลงประวัติการใช้งาน)
        $changed = $row['mode'] === 'dynamic' && QrDynamicService::destination($row) !== $payload;
        Audit::log('qrcode.update', 'core', 'qr_code', $id,
            ['name' => $row['name'], 'qr_type' => $row['qr_type']],
            ['name' => $meta['name'], 'qr_type' => $type] + ($row['mode'] === 'dynamic' ? ['destination_changed' => $changed] : []));
    }

    public static function setStatus(array $row, string $status): void
    {
        if (!array_key_exists($status, self::STATUSES)) {
            throw new ValidationException(['status' => ['สถานะไม่ถูกต้อง']]);
        }
        Database::instance()->update('qr_codes', ['status' => $status, 'updated_by' => Auth::id(), 'updated_at' => Database::now()],
            ['id' => (int) $row['id']]);
        Audit::log('qrcode.status', 'core', 'qr_code', (int) $row['id'], ['status' => $row['status']], ['status' => $status]);
    }

    public static function delete(array $row): void
    {
        $logo = self::logoFile($row);
        Database::instance()->delete('qr_codes', ['id' => (int) $row['id']]);
        if ($logo !== null) {
            @unlink($logo);
        }
        Audit::log('qrcode.delete', 'core', 'qr_code', (int) $row['id'],
            ['name' => $row['name'], 'qr_type' => $row['qr_type'], 'mode' => $row['mode'], 'scan_count' => (int) $row['scan_count']]);
    }

    /** รูปแบบไฟล์ล่าสุดที่ดาวน์โหลด (ใช้เป็นค่าเริ่มต้นครั้งถัดไป) */
    public static function rememberFormat(array $row, string $format): void
    {
        if ($format !== $row['qr_format'] && array_key_exists($format, QrCodeService::FORMATS)) {
            Database::instance()->update('qr_codes', ['qr_format' => $format], ['id' => (int) $row['id']]);
        }
    }

    // ------------------------------------------------------------------ ภายใน

    /** @return array{name:string, description:?string} */
    private static function validateMeta(array $input): array
    {
        $d = Validator::validate($input, ['name' => 'required|max:150', 'description' => 'nullable|max:1000'],
            ['name' => 'ชื่อ QR Code', 'description' => 'รายละเอียด']);

        return ['name' => (string) $d['name'], 'description' => $d['description']];
    }

    private static function row(array $meta, string $payload, string $type, QrStyle $style, array $input): array
    {
        $styleData = [];
        foreach (self::STYLE_KEYS as $k) {
            $styleData[$k] = match ($k) {
                'corner_custom' => ($input['corner_custom'] ?? '') === '1' ? '1' : '',
                'corner_color' => $style->cornerColor,
                'dot_style' => $style->dotStyle,
                'corner_style' => $style->cornerStyle,
                'corner_dot_style' => $style->cornerDotStyle,
                'margin' => $style->margin,
                default => (int) round($style->logoRatio * 100),
            };
        }
        $form = [];
        foreach (QrPayloadBuilder::FIELDS[$type] as $field) {
            $value = $input[$field] ?? '';
            $form[$field] = is_string($value) ? mb_substr($value, 0, 2000) : '';
        }

        return [
            'name' => $meta['name'],
            'description' => $meta['description'],
            'qr_type' => $type,
            'qr_content' => Crypto::encrypt($payload),
            'form_data' => Crypto::encrypt((string) json_encode($form, JSON_UNESCAPED_UNICODE)),
            'destination' => QrPayloadBuilder::summary($type, $input),
            'qr_color' => $style->foreground,
            'background_color' => $style->background,
            'style' => json_encode($styleData),
            'error_correction' => $style->level,
        ];
    }

    private static function storeLogo(int $id, string $source): string
    {
        $dir = self::storageDir() . '/saved';
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('สร้างโฟลเดอร์เก็บโลโก้ไม่ได้');
        }
        $rel = 'saved/' . $id . '-' . bin2hex(random_bytes(8)) . '.png';
        if (!copy($source, self::storageDir() . '/' . $rel)) {
            throw new \RuntimeException('บันทึกไฟล์โลโก้ไม่สำเร็จ');
        }

        return $rel;
    }

    private static function discardTempLogo(array $input): void
    {
        $token = (string) ($input['logo_token'] ?? '');
        if ($token !== '') {
            QrCodeService::deleteLogo($token);
        }
    }

    private static function storageDir(): string
    {
        return BASE_PATH . '/storage/qrcode';
    }
}
