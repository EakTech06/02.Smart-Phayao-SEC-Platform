<?php

declare(strict_types=1);

namespace Modules\Academic\Controllers;

use Core\Audit;
use Core\Auth;
use Core\Controller;
use Core\Exceptions\HttpException;
use Core\Exceptions\ValidationException;
use Core\Response;
use Core\Session;
use Core\Setting;
use Core\XlsxWriter;
use Modules\Academic\Services\InnovationService;
use Modules\Academic\Services\ResearchAnnotationService;
use Modules\Academic\Services\ResearchDeadlineService;
use Modules\Academic\Services\ResearchLookup;
use Modules\Academic\Services\ResearchReminderService;
use Modules\Academic\Services\ResearchReportService;
use Modules\Academic\Services\ResearchService;
use Modules\Academic\Services\ResearchStorage;
use Modules\Academic\Services\StudentLookup;

/** งานวิจัยและพัฒนานวัตกรรม: แดชบอร์ด และระบบส่งงานวิจัย */
final class ResearchController extends Controller
{
    // ---------------------------------------------------------------- แดชบอร์ด

    public function dashboard(): Response
    {
        ResearchReminderService::runDaily();
        $filters = $this->filters();
        $mine = $this->mineView();

        $recent = [];
        if ($mine || self::canListAll()) {
            $recent = ResearchService::list($filters, $mine, 8);
        }

        return $this->view('academic::research/dashboard', [
            'title' => 'งานวิจัยและพัฒนานวัตกรรม',
            'filters' => $filters,
            'mine' => $mine,
            'stats' => self::stats($filters, $mine),
            'recent' => $recent,
            'recentMedia' => $mine || self::canListAll() ? InnovationService::list($filters, $mine, 5) : [],
            'canListAll' => self::canListAll(),
            'types' => ResearchService::types('research', false),
            'mediaTypes' => ResearchService::types('innovation', false),
            'years' => ResearchService::years(),
            'deadlines' => ResearchDeadlineService::alerts((int) Auth::id()),
        ]);
    }

    /** ข้อมูลแดชบอร์ดล่าสุด (หน้าแดชบอร์ดดึงซ้ำเป็นระยะ ไม่ต้องรีเฟรชหน้า) */
    public function dashboardData(): Response
    {
        return Response::json(['data' => self::stats($this->filters(), $this->mineView()), 'at' => date('c')]);
    }

    /** รวมตัวเลขงานวิจัยและสื่อนวัตกรรมสำหรับแดชบอร์ด */
    private static function stats(array $filters, bool $mine): array
    {
        $r = ResearchService::dashboard($filters, $mine);
        $m = InnovationService::dashboard($filters, $mine);
        $rc = $r['cards'];
        $mc = $m['cards'];

        return [
            'cards' => [
                'research_total' => $rc['research_total'],
                'media_total' => $mc['media_total'],
                'pending_review' => $rc['pending_review'] + $mc['pending_review'],
                'revision' => $rc['revision'] + $mc['revision'],
                'approved' => $rc['approved'] + $mc['approved'],
                'in_use' => $mc['in_use'],
                'overdue_reports' => $mc['overdue_reports'],
                'draft' => $rc['draft'] + $mc['draft'],
            ],
            'research' => ['status' => $r['status'], 'types' => $r['types']],
            'media' => ['status' => $m['status'], 'types' => $m['types'], 'targets' => $m['targets']],
            // จำนวนชิ้นงานแยกตามประเภทความพิการ: งานวิจัย + สื่อนวัตกรรม (ซ้อนกัน)
            'disabilities' => array_map(
                static fn (array $d): array => $d + ['media' => (int) ($m['disabilities'][$d['key']] ?? 0)],
                $r['disabilities']
            ),
        ];
    }

    // ---------------------------------------------------------------- รายงาน (ข้อ 7)

    /** รายงานสรุปพร้อมกราฟ พิมพ์ A4 / บันทึก PDF จากเบราว์เซอร์ */
    public function report(): Response
    {
        $filters = $this->filters();

        return $this->view('academic::research/report', [
            'title' => 'รายงานงานวิจัยและพัฒนานวัตกรรม',
            'report' => ResearchReportService::build($filters),
            'filters' => $filters,
            'orgName' => (string) Setting::get('org.name', config('app.org')),
            'types' => ResearchService::types('research', false),
            'mediaTypes' => ResearchService::types('innovation', false),
            'years' => ResearchService::years(),
        ]);
    }

    /** ส่งออก Excel: ตารางสรุปทุกส่วน + รายการงานวิจัย/สื่อ (ผู้มีสิทธิ์ดูทั้งหมด) */
    public function reportExport(): Response
    {
        $filters = $this->filters();
        $report = ResearchReportService::build($filters);
        $xlsx = new XlsxWriter();
        foreach (ResearchReportService::toSheets($report, (string) Setting::get('org.name', config('app.org')), self::canListAll()) as $name => $rows) {
            $xlsx->addSheet($name, $rows);
        }
        $content = $xlsx->build();
        Audit::log('research.report_export', 'academic', 'report', 'research', null, ['filters' => $report['filters']['text'], 'format' => 'xlsx']);
        $name = 'รายงานงานวิจัยและนวัตกรรม_' . date('Y-m-d') . '.xlsx';

        return new Response($content, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Length' => (string) strlen($content),
            'Content-Disposition' => 'attachment; filename="research-report-' . date('Ymd') . ".xlsx\"; filename*=UTF-8''" . rawurlencode($name),
        ]);
    }

    // ---------------------------------------------------------------- รายการ

    public function index(): Response
    {
        $filters = $this->filters();
        $filters['q'] = mb_substr(trim((string) $this->request->query('q', '')), 0, 100);
        $status = (string) $this->request->query('status', '');
        $filters['status'] = isset(ResearchLookup::STATUSES[$status]) ? $status : '';
        $filters['phase'] = in_array((int) $this->request->query('phase', 0), [1, 2], true) ? (int) $this->request->query('phase') : 0;
        $canAssigned = ResearchService::canReviewAssigned() || ResearchService::canReview();
        $view = (string) $this->request->query('view', '');
        if ($view === 'assigned' && $canAssigned) {
            // งานที่ได้รับมอบหมายให้ตรวจ
            $mine = false;
            $filters['reviewer'] = (int) Auth::id();
        } else {
            // ครูที่ไม่มีสิทธิ์ดูงานทั้งหมด เห็นรายการเฉพาะงานของตนเองเสมอ
            $mine = $this->mineView(!self::canListAll()) || !self::canListAll();
            $view = $mine ? 'mine' : 'all';
            $reviewer = (string) $this->request->query('reviewer', '');
            $filters['reviewer'] = !$mine && ($reviewer === 'none' || (int) $reviewer > 0) ? ($reviewer === 'none' ? 'none' : (int) $reviewer) : '';
        }

        return $this->view('academic::research/index', [
            'title' => match ($view) { 'assigned' => 'งานวิจัยที่ได้รับมอบหมายให้ตรวจ', 'mine' => 'งานวิจัยของฉัน', default => 'งานวิจัยทั้งหมด' },
            'works' => ResearchService::list($filters, $mine),
            'filters' => $filters,
            'mine' => $mine,
            'view' => $view,
            'canAssigned' => $canAssigned,
            'reviewers' => ResearchService::canReview() || ResearchService::canReadAll() ? ResearchService::assignableReviewers() : [],
            'canListAll' => self::canListAll(),
            'types' => ResearchService::types('research', false),
            'years' => ResearchService::years(),
        ]);
    }

    // ---------------------------------------------------------------- ส่งงาน

    public function create(): Response
    {
        $this->authorize(ResearchLookup::PERM_SUBMIT);

        return $this->renderForm(null);
    }

    public function store(): Response
    {
        $this->authorize(ResearchLookup::PERM_SUBMIT);
        $data = $this->validated(null);
        $file = $this->uploadedFile('file') ?? throw new ValidationException(['file' => ['กรุณาแนบไฟล์โครงร่างงานวิจัย (PDF)']]);
        $submit = $this->request->input('action') === 'submit';
        $id = ResearchService::create($data, $file);
        if ($submit) {
            ResearchService::submit(ResearchService::findOwned($id));
            Session::flash('success', 'ส่งโครงร่างงานวิจัย (รอบที่ 1) เรียบร้อยแล้ว ผู้ตรวจจะได้รับการแจ้งเตือน');

            return $this->redirect(ResearchService::link($id));
        }
        Session::flash('success', 'บันทึกร่างงานวิจัยเรียบร้อยแล้ว');

        return $this->redirect(ResearchService::link($id));
    }

    public function show(string $id): Response
    {
        $work = ResearchService::findVisible((int) $id);
        $isOwner = ResearchService::isOwner($work);

        return $this->view('academic::research/show', [
            'title' => $work['title'],
            'work' => $work,
            'isOwner' => $isOwner,
            'canReview' => ResearchService::canReviewWork($work),
            'canAssign' => ResearchService::canReview() && !$isOwner,
            'canDelete' => ResearchService::canDelete($work),
            'reviewers' => ResearchService::canReview() ? ResearchService::assignableReviewers() : [],
            'canAnnotate' => ResearchAnnotationService::canAnnotate($work),
            'annotations' => ResearchAnnotationService::forWork((int) $work['id']),
            'versions' => ResearchService::versions((int) $work['id']),
            'logs' => ResearchService::statusLogs((int) $work['id']),
            'threads' => ResearchService::comments((int) $work['id']),
            'round' => ResearchService::round('research', (int) $work['academic_year_id'], (int) $work['semester']),
        ]);
    }

    public function edit(string $id): Response
    {
        $work = ResearchService::findOwned((int) $id);
        if (!in_array($work['status'], ResearchLookup::OWNER_EDITABLE, true)) {
            Session::flash('error', 'แก้ไขได้เฉพาะงานที่เป็นร่างหรือถูกส่งกลับแก้ไข');

            return $this->redirect(ResearchService::link((int) $work['id']));
        }

        return $this->renderForm($work);
    }

    public function update(string $id): Response
    {
        $work = ResearchService::findOwned((int) $id);
        ResearchService::updateMeta($work, $this->validated($work));
        Session::flash('success', 'บันทึกข้อมูลงานวิจัยเรียบร้อยแล้ว');

        return $this->redirect(ResearchService::link((int) $work['id']));
    }

    /** อัปโหลดไฟล์ฉบับใหม่ (submit=1 ส่งต่อทันที) */
    public function versionStore(string $id): Response
    {
        $work = ResearchService::findOwned((int) $id);
        $file = $this->uploadedFile('file') ?? throw new ValidationException(['file' => ['กรุณาเลือกไฟล์ฉบับใหม่']]);
        $note = mb_substr(trim((string) $this->request->input('note', '')), 0, 500);
        $no = ResearchService::addVersion($work, $file, $note !== '' ? $note : null);
        if ($this->request->input('submit') === '1') {
            $to = ResearchService::submit(ResearchService::findOwned((int) $work['id']));
            Session::flash('success', "อัปโหลดไฟล์เวอร์ชันที่ {$no} และส่งแล้ว: " . ResearchLookup::statusLabel($to) . ' ผู้ตรวจจะได้รับการแจ้งเตือน');

            return $this->redirect(ResearchService::link((int) $work['id']));
        }
        Session::flash('success', "อัปโหลดไฟล์เวอร์ชันที่ {$no} เรียบร้อยแล้ว");

        return $this->redirect(ResearchService::link((int) $work['id']));
    }

    /** ครูส่งงานจากไฟล์ล่าสุด (โครงร่าง / ฉบับแก้ไข / ฉบับสมบูรณ์) */
    public function submit(string $id): Response
    {
        $work = ResearchService::findOwned((int) $id);
        $to = ResearchService::submit($work);
        $after = ResearchService::findOwned((int) $id);
        Session::flash('success', 'ส่งงานวิจัยแล้ว: ' . ResearchLookup::phaseLabel((int) $after['phase']) . ' · ' . ResearchLookup::statusLabel($to) . ' ผู้ตรวจจะได้รับการแจ้งเตือน');

        return $this->redirect(ResearchService::link((int) $work['id']));
    }

    /** หัวหน้างานวิจัยฯ มอบหมาย/เปลี่ยน/ยกเลิกผู้ตรวจ */
    public function assign(string $id): Response
    {
        $this->authorize(ResearchLookup::PERM_REVIEW);
        $work = ResearchService::findVisible((int) $id);
        $reviewer = (int) $this->request->input('reviewer_user_id', 0);
        ResearchService::assign($work, $reviewer > 0 ? $reviewer : null);
        Session::flash('success', $reviewer > 0 ? 'มอบหมายผู้ตรวจแล้ว และแจ้งผู้ตรวจแล้ว' : 'ยกเลิกการมอบหมายผู้ตรวจแล้ว');

        return $this->redirect(ResearchService::link((int) $work['id']));
    }

    // ---------------------------------------------------------------- เขียนข้อเสนอแนะบน PDF

    /** หน้าเขียนข้อเสนอแนะบนไฟล์ PDF ล่าสุด (ผู้ตรวจของงาน) */
    public function annotate(string $id): Response
    {
        $work = ResearchService::findVisible((int) $id);
        $version = ResearchService::currentVersion($work);
        if (!ResearchAnnotationService::canAnnotate($work, $version)) {
            Session::flash('error', 'เขียนข้อเสนอแนะได้เฉพาะผู้ตรวจของงานนี้ ระหว่างรอตรวจ และไฟล์ล่าสุดเป็น PDF');

            return $this->redirect(ResearchService::link((int) $work['id']));
        }

        return $this->view('academic::research/annotate', [
            'title' => 'เขียนข้อเสนอแนะบน PDF: ' . $work['title'],
            'work' => $work,
            'version' => $version,
            'existing' => ResearchAnnotationService::mine((int) $version['id'], (int) Auth::id()),
        ]);
    }

    public function annotationStore(string $id): Response
    {
        $work = ResearchService::findVisible((int) $id);
        $saved = ResearchAnnotationService::save($work, (string) $this->request->input('data', ''), (string) $this->request->input('images', '[]'));
        Session::flash('success', $saved === null
            ? 'ลบข้อเสนอแนะบน PDF ของเวอร์ชันนี้แล้ว (ไม่มีการเขียน)'
            : 'บันทึกข้อเสนอแนะบน PDF แล้ว (' . (int) $saved['item_count'] . ' รายการ) ครูเจ้าของงานเปิดดูและดาวน์โหลดได้ที่หน้างานวิจัย');

        return $this->redirect(ResearchService::link((int) $work['id']) . '#annotations');
    }

    /** ไฟล์ PDF ที่มีข้อเสนอแนะ (ทุกคนที่ดูงานนี้ได้) */
    public function annotationFile(string $id, string $aid): Response
    {
        $work = ResearchService::findVisible((int) $id);
        $annotation = ResearchAnnotationService::find((int) $work['id'], (int) $aid);
        $version = ResearchService::version((int) $work['id'], (int) $annotation['version_id']);
        $content = ResearchStorage::read($annotation);
        Audit::log('research.annotation_downloaded', 'academic', 'research_annotations', (int) $annotation['id'], null, ['work_id' => (int) $work['id']]);

        return $this->pdfResponse($content, 'ข้อเสนอแนะ_v' . (int) $version['version_no'] . '_' . $version['original_name'], $this->request->query('inline', '') === '1');
    }

    /** ผู้ตรวจเปลี่ยนสถานะ */
    public function review(string $id): Response
    {
        $work = ResearchService::findVisible((int) $id);
        $result = (string) $this->request->input('to_status', '');
        if (!isset(ResearchLookup::REVIEW_TRANSITIONS[$result])) {
            throw new ValidationException(['to_status' => ['กรุณาเลือกผลการตรวจ']]);
        }
        $note = mb_substr(trim((string) $this->request->input('note', '')), 0, 1000);
        $to = ResearchService::review($work, $result, $note !== '' ? $note : null);
        Session::flash('success', 'เปลี่ยนสถานะเป็น "' . ResearchLookup::statusLabel($to) . '" แล้ว และแจ้งครูเจ้าของงานแล้ว');

        return $this->redirect(ResearchService::link((int) $work['id']));
    }

    public function cancel(string $id): Response
    {
        $work = ResearchService::findOwned((int) $id);
        $note = mb_substr(trim((string) $this->request->input('note', '')), 0, 1000);
        ResearchService::cancelByOwner($work, $note !== '' ? $note : null);
        Session::flash('success', 'ยกเลิกงานวิจัยแล้ว');

        return $this->redirect(ResearchService::link((int) $work['id']));
    }

    public function destroy(string $id): Response
    {
        $work = ResearchService::findVisible((int) $id);
        $reason = mb_substr(trim((string) $this->request->input('reason', '')), 0, 1000);
        ResearchService::delete($work, $reason !== '' ? $reason : null);
        Session::flash('success', 'ลบงานวิจัย "' . $work['title'] . '" แล้ว');

        return $this->redirect('/academic/research/works' . (ResearchService::isOwner($work) ? '?view=mine' : ''));
    }

    public function commentStore(string $id): Response
    {
        $work = ResearchService::findVisible((int) $id);
        $body = trim((string) $this->request->input('body', ''));
        if ($body === '') {
            throw new ValidationException(['body' => ['กรุณาพิมพ์ข้อความ']]);
        }
        if (mb_strlen($body) > 3000) {
            throw new ValidationException(['body' => ['ข้อความต้องไม่เกิน 3000 ตัวอักษร']]);
        }
        $parent = (int) $this->request->input('parent_id', 0);
        ResearchService::addComment($work, $body, $parent > 0 ? $parent : null);
        Session::flash('success', $parent > 0 ? 'ตอบกลับแล้ว' : 'บันทึกข้อเสนอแนะแล้ว');

        return $this->redirect(ResearchService::link((int) $work['id']) . '#feedback');
    }

    /** ไฟล์ของแต่ละเวอร์ชัน (ตรวจสิทธิ์ตามงาน) */
    public function download(string $id, string $vid): Response
    {
        $work = ResearchService::findVisible((int) $id);
        $version = ResearchService::version((int) $work['id'], (int) $vid);
        $content = ResearchStorage::read($version);
        $inline = $this->request->query('inline', '') === '1' && $version['mime_type'] === 'application/pdf';
        Audit::log('research.file_downloaded', 'academic', 'research_versions', (int) $version['id'], null, ['work_id' => (int) $work['id']]);

        return $this->pdfResponse($content, (string) $version['original_name'], $inline, (string) $version['mime_type']);
    }

    private function pdfResponse(string $content, string $name, bool $inline, string $mime = 'application/pdf'): Response
    {
        $ascii = preg_replace('/[^A-Za-z0-9._-]/', '_', $name);

        return new Response($content, 200, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store',
            'Content-Length' => (string) strlen($content),
            'Content-Disposition' => ($inline ? 'inline' : 'attachment') . "; filename=\"{$ascii}\"; filename*=UTF-8''" . rawurlencode($name),
            'Content-Security-Policy' => "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; frame-ancestors 'self'",
            'X-Frame-Options' => 'SAMEORIGIN',
        ]);
    }

    // ---------------------------------------------------------------- ภายใน

    private function renderForm(?array $work): Response
    {
        $types = ResearchService::types('research');
        // งานเดิมที่ใช้ประเภทซึ่งถูกปิดไปแล้ว ยังแสดงประเภทเดิมให้เลือกได้
        if ($work !== null && !in_array((int) $work['type_id'], array_map('intval', array_column($types, 'id')), true)) {
            $types[] = ['id' => $work['type_id'], 'name' => $work['type_name'] . ' (ปิดใช้งาน)'];
        }

        return $this->view('academic::research/form', [
            'title' => $work === null ? 'ส่งงานวิจัย' : 'แก้ไขงานวิจัย',
            'work' => $work,
            'types' => $types,
            'years' => ResearchService::years(),
            'currentYearId' => ResearchService::currentYearId(),
        ]);
    }

    /** @return array{title: string, type_id: int, academic_year_id: int, semester: int, target_count: int, keywords: ?string, disabilities: list<string>} */
    private function validated(?array $work): array
    {
        $v = $this->validate([
            'title' => 'required|max:300',
            'type_id' => 'required|integer',
            'academic_year_id' => 'required|integer',
            'semester' => 'required|in:1,2',
            'target_count' => 'required|integer',
            'keywords' => 'nullable|max:500',
        ], [
            'title' => 'ชื่องานวิจัย', 'type_id' => 'ประเภทงานวิจัย', 'academic_year_id' => 'ปีการศึกษา',
            'semester' => 'ภาคเรียน', 'target_count' => 'จำนวนกลุ่มเป้าหมาย', 'keywords' => 'คำสำคัญ',
        ]);
        $errors = [];
        $typeId = (int) $v['type_id'];
        $activeTypes = array_map('intval', array_column(ResearchService::types('research'), 'id'));
        if (!in_array($typeId, $activeTypes, true) && ($work === null || $typeId !== (int) $work['type_id'])) {
            $errors['type_id'][] = 'ประเภทงานวิจัยไม่ถูกต้อง';
        }
        $yearId = (int) $v['academic_year_id'];
        if (!in_array($yearId, array_map('intval', array_column(ResearchService::years(), 'id')), true)) {
            $errors['academic_year_id'][] = 'ปีการศึกษาไม่ถูกต้อง';
        }
        $count = (int) $v['target_count'];
        if ($count < 1 || $count > 9999) {
            $errors['target_count'][] = 'จำนวนกลุ่มเป้าหมายต้องอยู่ระหว่าง 1 - 9999 คน';
        }
        // ประเภทความพิการ 1 ประเภท · พิการซ้อน = เลือกประเภทย่อย 2 ประเภทขึ้นไป
        $disability = (string) $this->request->input('disability_type', '');
        $disabilities = [];
        if (!isset(StudentLookup::DISABILITY_TYPES[$disability])) {
            $errors['disability_type'][] = 'กรุณาเลือกประเภทความพิการของกลุ่มเป้าหมาย 1 ประเภท';
        } elseif ($disability === ResearchLookup::MULTIPLE) {
            $disabilities = array_values(array_unique(array_filter(
                array_map('strval', (array) $this->request->input('disabilities', [])),
                static fn (string $d): bool => isset(ResearchLookup::multipleSubtypes()[$d])
            )));
            if (count($disabilities) < ResearchLookup::MULTIPLE_MIN) {
                $errors['disabilities'][] = 'บุคคลพิการซ้อน: กรุณาเลือกประเภทความพิการอย่างน้อย ' . ResearchLookup::MULTIPLE_MIN . ' ประเภท';
            }
        }
        $keywords = self::keywords((string) ($v['keywords'] ?? ''));
        if (count($keywords) > ResearchLookup::MAX_KEYWORDS) {
            $errors['keywords'][] = 'คำสำคัญไม่เกิน ' . ResearchLookup::MAX_KEYWORDS . ' คำ';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return [
            'title' => trim((string) preg_replace('/\s+/u', ' ', (string) $v['title'])),
            'type_id' => $typeId,
            'academic_year_id' => $yearId,
            'semester' => (int) $v['semester'],
            'target_count' => $count,
            'keywords' => $keywords !== [] ? implode(', ', $keywords) : null,
            'disability_type' => $disability,
            'disabilities' => $disabilities,
        ];
    }

    /** @return list<string> คำสำคัญ คั่นด้วย , หรือขึ้นบรรทัดใหม่ */
    private static function keywords(string $raw): array
    {
        $words = [];
        foreach (preg_split('/[,\n;]+/u', $raw) ?: [] as $w) {
            $w = trim((string) preg_replace('/\s+/u', ' ', $w));
            if ($w !== '' && !in_array(mb_strtolower($w), array_map('mb_strtolower', $words), true)) {
                $words[] = mb_substr($w, 0, 50);
            }
        }

        return $words;
    }

    private function uploadedFile(string $key): ?array
    {
        $file = $_FILES[$key] ?? null;

        return is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE ? $file : null;
    }

    /** มุมมอง "เฉพาะของฉัน" / "ทั้งหมด" (?view=mine|all) */
    private function mineView(bool $default = false): bool
    {
        $view = (string) $this->request->query('view', '');

        return $view === 'mine' || ($view !== 'all' && $default);
    }

    /** ดูรายการ/รายละเอียดงานของผู้อื่นได้ (ครูทั่วไปเห็นเฉพาะตัวเลขสรุปและกราฟในมุมมอง "ทั้งหมด") */
    private static function canListAll(): bool
    {
        return ResearchService::canReadAll() || ResearchService::canReview();
    }

    /** @return array{year_id: int, semester: int, type_id: int, disability: string} */
    private function filters(): array
    {
        $year = $this->request->query('year_id', null);
        $disability = (string) $this->request->query('disability', '');

        return [
            // ไม่ระบุ = ปีการศึกษาปัจจุบัน, 0 = ทุกปี
            'year_id' => $year === null || $year === '' ? (int) (ResearchService::currentYearId() ?? 0) : max(0, (int) $year),
            'semester' => in_array((int) $this->request->query('semester', 0), [1, 2], true) ? (int) $this->request->query('semester') : 0,
            'type_id' => max(0, (int) $this->request->query('type_id', 0)),
            'media_type_id' => max(0, (int) $this->request->query('media_type_id', 0)),
            'disability' => isset(StudentLookup::DISABILITY_TYPES[$disability]) ? $disability : '',
        ];
    }
}
