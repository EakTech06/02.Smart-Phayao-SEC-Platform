<?php

declare(strict_types=1);

namespace Modules\Academic\Controllers;

use Core\Controller;
use Core\Exceptions\HttpException;
use Core\Exceptions\ValidationException;
use Core\Flash;
use Core\Response;
use Modules\Academic\Services\PublicationLookup;
use Modules\Academic\Services\PublicationService;
use Modules\Academic\Services\PublicContactService;

/** งานวิจัยฯ: จัดการข้อมูลเผยแพร่สู่สาธารณะ (ผู้จัดทำ) และอนุมัติเผยแพร่ (academic.research.publish) */
final class PublicationController extends Controller
{
    /** รายการคำขอ/ผลงานที่เผยแพร่: ผู้อนุมัติเห็นทั้งหมด ผู้จัดทำเห็นของตนเอง */
    public function index(): Response
    {
        $approver = PublicationService::canPublish();
        $mine = !$approver || $this->request->query('view', '') === 'mine';
        $status = (string) $this->request->query('status', $approver && !$mine ? 'requested' : '');
        $status = isset(PublicationLookup::STATUSES[$status]) ? $status : '';

        return $this->view('academic::research/publications', [
            'title' => $mine ? 'การเผยแพร่ผลงานของฉัน' : 'อนุมัติเผยแพร่ผลงานสู่สาธารณะ',
            'items' => PublicationService::list($status, $mine),
            'counts' => PublicationService::counts($mine),
            'status' => $status,
            'mine' => $mine,
            'approver' => $approver,
        ]);
    }

    /** ข้อความจากบุคคลทั่วไปถึงผลงานของฉัน (อ่านแล้วทำเครื่องหมายอ่านแล้ว) */
    public function messages(): Response
    {
        $items = PublicContactService::inbox();
        $unread = array_values(array_map(static fn (array $m): int => (int) $m['id'], array_filter($items, static fn (array $m): bool => $m['read_at'] === null)));
        $response = $this->view('academic::research/messages', [
            'title' => 'ข้อความจากผู้สนใจผลงาน',
            'items' => $items,
            'unread' => $unread,
        ]);
        PublicContactService::markRead($unread);

        return $response;
    }

    public function messageDestroy(string $mid): Response
    {
        PublicContactService::delete((int) $mid);
        Flash::success('ลบข้อความแล้ว');

        return $this->redirect('/academic/research/messages');
    }

    public function edit(string $doc, string $id): Response
    {
        $ctx = PublicationService::context($doc, (int) $id);

        return $this->view('academic::research/publish', [
            'title' => 'ข้อมูลเผยแพร่: ' . $ctx['source']['title'],
            'ctx' => $ctx,
            'finalPdf' => PublicationService::finalPdf($ctx['source']),
        ]);
    }

    public function save(string $doc, string $id): Response
    {
        $ctx = PublicationService::context($doc, (int) $id);
        $request = $this->request->input('action') === 'request';
        $to = PublicationService::save($ctx, $this->request->all(), [
            'cover' => $this->uploadedFile('cover'),
            'public_pdf' => $this->uploadedFile('public_pdf'),
        ], $request, $this->request->input('pdpa') === '1');
        $was = (string) $ctx['pub']['status'];
        Flash::success(match (true) {
            $to === 'requested' && $was === 'published' => 'บันทึกแล้ว ผลงานถูกซ่อนจากหน้าสาธารณะชั่วคราว รอผู้อนุมัติตรวจข้อมูลที่แก้ไข',
            $to === 'requested' && $was !== 'requested' => 'ส่งคำขออนุมัติเผยแพร่แล้ว ผู้อนุมัติจะได้รับการแจ้งเตือน',
            default => 'บันทึกข้อมูลเผยแพร่แล้ว',
        });

        return $this->back($doc, (int) $id);
    }

    public function cancel(string $doc, string $id): Response
    {
        PublicationService::cancelRequest(PublicationService::context($doc, (int) $id));
        Flash::success('ยกเลิกคำขอเผยแพร่แล้ว');

        return $this->back($doc, (int) $id);
    }

    public function decide(string $doc, string $id): Response
    {
        $ctx = PublicationService::context($doc, (int) $id);
        $note = mb_substr(trim((string) $this->request->input('note', '')), 0, 1000);
        $to = PublicationService::decide($ctx, (string) $this->request->input('decision', ''), $note !== '' ? $note : null);
        Flash::success('เปลี่ยนสถานะเป็น "' . PublicationLookup::statusLabel($to) . '" แล้ว');

        return $this->back($doc, (int) $id);
    }

    public function featured(string $doc, string $id): Response
    {
        $ctx = PublicationService::context($doc, (int) $id);
        $award = trim((string) $this->request->input('award_text', ''));
        PublicationService::setFeatured($ctx, $this->request->input('is_featured') === '1', $award !== '' ? $award : null);
        Flash::success('บันทึกผลงานเด่น/รางวัลแล้ว');

        return $this->back($doc, (int) $id, '#featured');
    }

    public function mediaStore(string $doc, string $id): Response
    {
        $ctx = PublicationService::context($doc, (int) $id);
        $file = $this->uploadedFile('image') ?? throw new ValidationException(['media' => ['กรุณาเลือกไฟล์ภาพ']]);
        PublicationService::addMedia($ctx, $file, (string) $this->request->input('kind', 'image'), (string) $this->request->input('alt_text', ''));
        Flash::success('เพิ่มภาพประกอบแล้ว' . ($ctx['pub']['status'] === 'published' ? ' ผลงานถูกซ่อนจากหน้าสาธารณะชั่วคราว รออนุมัติใหม่' : ''));

        return $this->back($doc, (int) $id, '#media');
    }

    public function mediaDestroy(string $doc, string $id, string $mid): Response
    {
        $ctx = PublicationService::context($doc, (int) $id);
        PublicationService::removeMedia($ctx, (int) $mid);
        Flash::success('นำภาพออกแล้ว');

        return $this->back($doc, (int) $id, '#media');
    }

    /** ดูไฟล์ภายใน (ผู้จัดทำ/ผู้อนุมัติ): cover, pdf (ไฟล์ที่จะเผยแพร่), manual/report (สื่อนวัตกรรม) */
    public function file(string $doc, string $id, string $what): Response
    {
        $ctx = PublicationService::context($doc, (int) $id);
        if ($what === 'cover') {
            $path = (string) ($ctx['pub']['cover_path'] ?? '');
            if ($path === '') {
                throw new HttpException(404);
            }

            return self::imageResponse(PublicationService::readStored($path), str_ends_with($path, '.png') ? 'image/png' : 'image/jpeg');
        }
        $file = PublicationService::publicPdf($ctx['pub'], $ctx['source'], $what === 'pdf' ? null : $what) ?? throw new HttpException(404);
        $name = (string) $file['name'];

        return new Response(PublicationService::readPdf($file), 200, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'Content-Disposition' => "inline; filename=\"" . preg_replace('/[^A-Za-z0-9._-]/', '_', $name) . "\"; filename*=UTF-8''" . rawurlencode($name),
            'Content-Security-Policy' => "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; frame-ancestors 'self'",
            'X-Frame-Options' => 'SAMEORIGIN',
        ]);
    }

    public function media(string $doc, string $id, string $mid): Response
    {
        $ctx = PublicationService::context($doc, (int) $id);
        if ($ctx['pub']['id'] === null) {
            throw new HttpException(404);
        }
        $m = PublicationService::findMedia((int) $ctx['pub']['id'], (int) $mid);

        return self::imageResponse(PublicationService::readStored((string) $m['storage_path']), (string) $m['mime_type']);
    }

    private static function imageResponse(string $bytes, string $mime): Response
    {
        return new Response($bytes, 200, [
            'Content-Type' => $mime,
            'Content-Length' => (string) strlen($bytes),
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    /** กลับหน้าข้อมูลเผยแพร่ · ส่งผ่าน XHR (แถบ % อัปโหลด) ตอบ JSON ให้สคริปต์เปลี่ยนหน้าเอง (ข้อความ Flash แสดงในหน้าถัดไป) */
    private function back(string $doc, int $id, string $anchor = ''): Response
    {
        $path = PublicationService::link($doc, $id) . $anchor;
        if ($this->request->expectsJson()) {
            return $this->success(['redirect' => url($path)]);
        }

        return $this->redirect($path);
    }

    private function uploadedFile(string $key): ?array
    {
        $file = $_FILES[$key] ?? null;

        return is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE ? $file : null;
    }
}
