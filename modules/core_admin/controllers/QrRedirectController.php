<?php

declare(strict_types=1);

namespace Modules\CoreAdmin\Controllers;

use Core\Controller;
use Core\Response;
use Modules\CoreAdmin\Services\QrDynamicService;

/**
 * URL กลางของ Dynamic QR (สาธารณะ ไม่ต้องเข้าสู่ระบบ: ผู้สแกนเป็นบุคคลทั่วไป)
 * พบและเปิดใช้งาน → บันทึกการสแกนแล้ว Redirect ไปปลายทาง · ปิดใช้งาน/ไม่พบ → หน้าแจ้ง ไม่เปิดเผยชื่อหรือปลายทาง
 */
final class QrRedirectController extends Controller
{
    public function go(string $code): Response
    {
        $row = QrDynamicService::findByCode($code);
        if ($row === null) {
            return $this->unavailable('notfound', 404);
        }
        if ($row['status'] !== 'active') {
            return $this->unavailable('inactive', 410);
        }
        $to = QrDynamicService::destination($row);
        if ($to === null) {
            return $this->unavailable('notfound', 404);
        }
        try {
            QrDynamicService::recordScan((int) $row['id'], $this->request->userAgent(), $this->request->ip());
        } catch (\Throwable $e) {
            // การนับสถิติล้มเหลวต้องไม่ทำให้ผู้สแกนไปปลายทางไม่ได้
            error_log('qr scan log failed: ' . $e->getMessage());
        }

        return Response::redirect($to, 302)
            ->withHeader('Cache-Control', 'no-store, max-age=0')
            ->withHeader('Referrer-Policy', 'no-referrer')
            ->withHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    private function unavailable(string $reason, int $status): Response
    {
        $html = $this->view('core_admin::qrcode/unavailable', ['title' => 'QR Code ใช้งานไม่ได้', 'reason' => $reason], 'public_layout')->body();

        return (new Response($html, $status, ['Content-Type' => 'text/html; charset=UTF-8']))
            ->withHeader('Cache-Control', 'no-store, max-age=0')
            ->withHeader('X-Robots-Tag', 'noindex, nofollow');
    }
}
