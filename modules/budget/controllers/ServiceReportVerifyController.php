<?php

declare(strict_types=1);

namespace Modules\Budget\Controllers;

use Core\Controller;
use Core\Response;
use Modules\Budget\Services\ServiceReportSigningService;

/** ตรวจสอบรายงาน ปว. ที่ลงนามครบ 4 ลำดับจาก QR Code (สาธารณะ: ไม่มีไฟล์และไม่มีข้อมูลนักเรียน) */
final class ServiceReportVerifyController extends Controller
{
    public function show(string $token): Response
    {
        return $this->view('academic::signing/verify', [
            'title' => 'ตรวจสอบเอกสาร',
            'doc' => ServiceReportSigningService::findByToken($token),
            'meta' => ['robots' => 'noindex, nofollow'],
        ], 'public_layout');
    }
}
