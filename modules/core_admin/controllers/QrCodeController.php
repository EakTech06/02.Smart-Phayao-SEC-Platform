<?php

declare(strict_types=1);

namespace Modules\CoreAdmin\Controllers;

use Core\Controller;
use Core\Exceptions\HttpException;
use Core\Exceptions\ValidationException;
use Core\Flash;
use Core\Qr\QrException;
use Core\Qr\QrStyle;
use Core\Response;
use Modules\CoreAdmin\Services\QrCodeRecordService as Records;
use Modules\CoreAdmin\Services\QrCodeService;
use Modules\CoreAdmin\Services\QrDynamicService;
use Modules\CoreAdmin\Services\QrPayloadBuilder;

/**
 * บริการกลาง: QR Code
 * ระยะที่ 1 สร้าง/ปรับแต่ง/ดาวน์โหลด · ระยะที่ 2 บันทึกประวัติ จัดการ และสิทธิ์ · ระยะที่ 3 Dynamic QR + สถิติการสแกน
 */
final class QrCodeController extends Controller
{
    // ------------------------------------------------------------------ หน้า

    public function dashboard(): Response
    {
        return $this->view('core_admin::qrcode/dashboard', [
            'title' => 'QR Code',
            'stats' => Records::dashboard(),
            'types' => QrPayloadBuilder::TYPES,
            'canCreate' => Records::canCreate(),
        ]);
    }

    public function history(): Response
    {
        $filters = [
            'q' => trim((string) $this->request->query('q', '')),
            'type' => (string) $this->request->query('type', ''),
            'mode' => (string) $this->request->query('mode', ''),
            'status' => (string) $this->request->query('status', ''),
            'owner' => (string) $this->request->query('owner', ''),
            'page' => (int) $this->request->query('page', 1),
        ];

        return $this->view('core_admin::qrcode/history', [
            'title' => 'ประวัติ QR Code',
            'result' => Records::paginate($filters),
            'filters' => $filters,
            'types' => QrPayloadBuilder::TYPES,
            'statuses' => Records::STATUSES,
            'modes' => Records::MODES,
            'canViewAll' => Records::canViewAll(),
            'canCreate' => Records::canCreate(),
        ]);
    }

    /** Dashboard วิเคราะห์สถิติการสแกน Dynamic QR */
    public function analytics(): Response
    {
        $days = (int) $this->request->query('days', 30);
        $days = array_key_exists($days, QrDynamicService::RANGES) ? $days : 30;
        $mine = $this->request->query('owner', '') === 'mine';
        $ids = Records::dynamicIds($mine);

        return $this->view('core_admin::qrcode/analytics', [
            'title' => 'สถิติการสแกน QR Code',
            'days' => $days,
            'mine' => $mine,
            'summary' => Records::dynamicSummary($mine),
            'stats' => QrDynamicService::stats($ids, $days),
            'top' => QrDynamicService::top($ids, $days),
            'types' => QrPayloadBuilder::TYPES,
            'ranges' => QrDynamicService::RANGES,
            'devices' => QrDynamicService::DEVICES,
            'canViewAll' => Records::canViewAll(),
            'canCreate' => Records::canCreate(),
        ]);
    }

    public function create(): Response
    {
        return $this->renderForm(null);
    }

    public function show(string $id): Response
    {
        $row = Records::findVisible((int) $id);
        try {
            $renderer = Records::renderer($row);
            $svg = $renderer->svg(360, 'QR Code: ' . $row['name']);
            $warnings = $renderer->warnings();
        } catch (QrException $e) {
            $svg = null;
            $warnings = [$e->getMessage()];
        }

        $dynamic = null;
        if ($row['mode'] === 'dynamic') {
            $days = (int) $this->request->query('days', 30);
            $days = array_key_exists($days, QrDynamicService::RANGES) ? $days : 30;
            $dynamic = [
                'scan_url' => QrDynamicService::scanUrl((string) $row['short_code']),
                'destination' => Records::dynamicDestination($row),
                'base_local' => QrDynamicService::baseIsLocal(),
                'days' => $days,
                'stats' => QrDynamicService::stats([(int) $row['id']], $days),
                'recent' => QrDynamicService::recent((int) $row['id'], 15),
                'ranges' => QrDynamicService::RANGES,
                'devices' => QrDynamicService::DEVICES,
            ];
        }

        return $this->view('core_admin::qrcode/show', [
            'title' => $row['name'],
            'row' => $row,
            'dynamic' => $dynamic,
            'modes' => Records::MODES,
            'svg' => $svg,
            'warnings' => $warnings,
            'types' => QrPayloadBuilder::TYPES,
            'statuses' => Records::STATUSES,
            'canManage' => Records::canManage($row),
            'pngSizes' => QrCodeService::PNG_SIZES,
            'dpis' => QrCodeService::DPIS,
            'pdfPages' => QrCodeService::PDF_PAGES,
        ]);
    }

    public function edit(string $id): Response
    {
        return $this->renderForm(Records::findManageable((int) $id));
    }

    // ------------------------------------------------------------------ บันทึก (fetch → JSON)

    public function store(): Response
    {
        $id = Records::create($this->request->all());
        Flash::success('บันทึก QR Code เรียบร้อยแล้ว');

        return $this->success(['id' => $id, 'redirect' => url('/qrcode/' . $id)], 201);
    }

    public function update(string $id): Response
    {
        $row = Records::findManageable((int) $id);
        Records::update($row, $this->request->all());
        Flash::success('บันทึกการแก้ไข QR Code เรียบร้อยแล้ว');

        return $this->success(['id' => (int) $row['id'], 'redirect' => url('/qrcode/' . (int) $row['id'])]);
    }

    // ------------------------------------------------------------------ จัดการ (ฟอร์มปกติ → redirect)

    public function status(string $id): Response
    {
        $row = Records::findManageable((int) $id);
        $status = (string) $this->request->input('status', '');
        Records::setStatus($row, $status);
        Flash::success(($status === 'active' ? 'เปิดใช้งาน' : 'ปิดใช้งาน') . ' QR Code ' . $row['name'] . ' เรียบร้อยแล้ว');

        return $this->redirect('/qrcode/' . (int) $row['id']);
    }

    public function destroy(string $id): Response
    {
        $row = Records::findManageable((int) $id);
        Records::delete($row);
        Flash::success('ลบ QR Code ' . $row['name'] . ' เรียบร้อยแล้ว');

        return $this->redirect('/qrcode/history');
    }

    /** ดาวน์โหลดซ้ำจาก QR ที่บันทึกไว้ */
    public function downloadSaved(string $id): Response
    {
        $row = Records::findVisible((int) $id);
        $input = $this->request->all();
        if (trim((string) ($input['file_name'] ?? '')) === '') {
            $input['file_name'] = (string) $row['name'];
        }
        try {
            $renderer = Records::renderer($row);
        } catch (QrException $e) {
            throw new ValidationException(['_qr' => [$e->getMessage()]]);
        }
        $file = QrCodeService::export($renderer, (string) $row['qr_type'], $input, (int) $row['id']);
        if (Records::canManage($row)) {
            Records::rememberFormat($row, $file['format']);
        }

        return $this->file($file);
    }

    // ------------------------------------------------------------------ ระยะที่ 1 (fetch)

    /** ตัวอย่างแบบ Real-time */
    public function preview(): Response
    {
        $result = QrCodeService::fromInput($this->request->all());
        $r = $result['renderer'];

        return $this->success([
            'svg' => $r->svg(512, 'ตัวอย่าง QR Code'),
            'version' => $r->version(),
            'modules' => $r->modules(),
            'level' => $r->style->level,
            'bytes' => strlen($result['data']),
            'warnings' => $r->warnings(),
            'mode' => $result['mode'],
            // Dynamic: URL ที่อยู่ในภาพ (null = ยังไม่บันทึก ภาพตัวอย่างใช้รหัสจำลอง)
            'scan_url' => $result['code'] !== null ? QrDynamicService::scanUrl($result['code']) : null,
        ]);
    }

    public function download(): Response
    {
        return $this->file(QrCodeService::download($this->request->all()));
    }

    public function uploadLogo(): Response
    {
        $file = $_FILES['logo'] ?? null;
        if (!is_array($file)) {
            throw new ValidationException(['logo' => ['กรุณาเลือกไฟล์โลโก้']]);
        }

        return $this->success(QrCodeService::storeLogo($file));
    }

    public function deleteLogo(string $token): Response
    {
        QrCodeService::deleteLogo($token);

        return $this->success();
    }

    // ------------------------------------------------------------------ ภายใน

    /** @param array{body:string,mime:string,filename:string} $file */
    private function file(array $file): Response
    {
        $ascii = (string) preg_replace('/[^A-Za-z0-9_.-]/', '_', $file['filename']);

        return new Response($file['body'], 200, [
            'Content-Type' => $file['mime'],
            'Content-Length' => (string) strlen($file['body']),
            'Content-Disposition' => 'attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($file['filename']),
        ]);
    }

    private function renderForm(?array $row): Response
    {
        if ($row === null && !Records::canCreate()) {
            throw new HttpException(403);
        }

        return $this->view('core_admin::qrcode/create', [
            'title' => $row === null ? 'สร้าง QR Code' : 'แก้ไข QR Code',
            'record' => $row,
            'initial' => $row !== null ? Records::formState($row) + ['logo_saved' => Records::logoFile($row) !== null ? (string) $row['id'] : ''] : null,
            'canSave' => $row !== null || Records::canCreate(),
            'modes' => Records::MODES,
            'dynamicTypes' => QrDynamicService::TYPES,
            'scanUrl' => $row !== null && $row['mode'] === 'dynamic' ? QrDynamicService::scanUrl((string) $row['short_code']) : null,
            'scanBase' => QrDynamicService::baseUrl() . '/q/',
            'baseLocal' => QrDynamicService::baseIsLocal(),
            'initialMode' => $this->request->query('mode', '') === 'dynamic' ? 'dynamic' : 'static',
            'types' => QrPayloadBuilder::TYPES,
            'wifiEncryptions' => QrPayloadBuilder::WIFI_ENCRYPTIONS,
            'promptpayTypes' => QrPayloadBuilder::PROMPTPAY_TYPES,
            'dotStyles' => QrStyle::DOT_STYLES,
            'cornerStyles' => QrStyle::CORNER_STYLES,
            'cornerDotStyles' => QrStyle::CORNER_DOT_STYLES,
            'levels' => QrCodeService::LEVEL_LABELS,
            'pngSizes' => QrCodeService::PNG_SIZES,
            'dpis' => QrCodeService::DPIS,
            'pdfPages' => QrCodeService::PDF_PAGES,
        ]);
    }
}
