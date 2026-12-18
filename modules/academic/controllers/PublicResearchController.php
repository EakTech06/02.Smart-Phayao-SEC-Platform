<?php

declare(strict_types=1);

namespace Modules\Academic\Controllers;

use Core\Controller;
use Core\Exceptions\HttpException;
use Core\Flash;
use Core\Response;
use Core\Setting;
use Modules\Academic\Services\PublicationLookup;
use Modules\Academic\Services\PublicationService;
use Modules\Academic\Services\PublicContactService;
use Modules\Academic\Services\PublicResearchService;
use Modules\Academic\Services\StudentLookup;
use Core\Qr\QrRenderer;
use Core\Qr\QrStyle;

/** หน้าสาธารณะ: คลังงานวิจัยและพัฒนานวัตกรรม (ไม่ต้องเข้าสู่ระบบ แสดงเฉพาะผลงานที่อนุมัติเผยแพร่) */
final class PublicResearchController extends Controller
{
    public function index(): Response
    {
        $f = $this->filters();
        $page = max(1, (int) $this->request->query('page', 1));
        $result = PublicResearchService::search($f, $page);

        return $this->view('academic::public/index', [
            'title' => 'คลังงานวิจัยและนวัตกรรม',
            'meta' => [
                'description' => 'ค้นหางานวิจัย วิจัยในชั้นเรียน สื่อนวัตกรรม และ Best Practice ด้านการศึกษาพิเศษ ของ' . self::orgName() . ' อ่านออนไลน์และดาวน์โหลดได้ฟรี',
                'canonical' => PublicResearchService::absoluteUrl('/research' . ($result['page'] > 1 ? '?page=' . $result['page'] : '')),
                // หน้าผลการค้นหา/ตัวกรอง ไม่ให้เครื่องมือค้นหาเก็บซ้ำ
                'robots' => ($f['q'] !== '' || $f['year_id'] > 0 || $f['category'] !== '' || $f['disability'] !== '' || $f['sort'] !== 'latest') ? 'noindex, follow' : 'index, follow',
            ],
            'filters' => $f,
            'result' => $result,
            'years' => PublicResearchService::years(),
            'totals' => PublicResearchService::totals(),
        ], 'public_layout');
    }

    public function show(string $id): Response
    {
        $pub = PublicResearchService::find((int) $id) ?? throw new HttpException(404);
        PublicResearchService::hit((int) $pub['id'], 'view', $this->request->ip(), $this->request->userAgent());
        $url = PublicResearchService::absoluteUrl(PublicResearchService::link((int) $pub['id']));
        $files = PublicationService::publicPdfs($pub, $pub);
        $desc = $pub['excerpt'] !== '' ? $pub['excerpt'] : $pub['title'];
        $image = $pub['cover_path'] ? PublicResearchService::absoluteUrl(PublicResearchService::link((int) $pub['id']) . '/cover') : null;

        $html = $this->view('academic::public/show', [
            'title' => $pub['title'],
            'meta' => [
                'description' => $desc,
                'canonical' => $url,
                'robots' => 'index, follow',
                'og_type' => 'article',
                'image' => $image,
                'image_alt' => $pub['cover_alt'] ?: $pub['title'],
                'keywords' => (string) $pub['keywords'],
                'jsonld' => self::jsonLd($pub, $url, $image, $files),
            ],
            'pub' => $pub,
            'url' => $url,
            'files' => $files,
            'citation' => PublicResearchService::apa($pub),
            'related' => PublicResearchService::related($pub),
            'youtube' => PublicationLookup::youtubeId($pub['video_url']),
            'qr' => self::qrRenderer($url)->svg(160, 'QR Code ลิงก์หน้าผลงานนี้'),
            'contact' => PublicContactService::challenge((int) $pub['id']),
        ], 'public_layout');

        return $html->withHeader('Content-Security-Policy', Response::contentSecurityPolicy('frame-src https://www.youtube-nocookie.com'));
    }

    /** ติดต่อผู้วิจัย (กันสแปม: honeypot + โทเคนเวลา + คำถาม + จำกัดจำนวน) */
    public function contact(string $id): Response
    {
        $pub = PublicResearchService::find((int) $id) ?? throw new HttpException(404);
        PublicContactService::submit($pub, $this->request->all(), $this->request->ip(), $this->request->userAgent());
        Flash::success('ส่งข้อความถึงผู้วิจัยแล้ว ขอบคุณที่สนใจผลงาน');

        return $this->redirect(PublicResearchService::link((int) $pub['id']) . '#contact');
    }

    /** สถิติผลงานที่เผยแพร่ แยกตามปีการศึกษาและประเภท */
    public function stats(): Response
    {
        return $this->view('academic::public/stats', [
            'title' => 'สถิติผลงานวิจัยและนวัตกรรม',
            'meta' => [
                'description' => 'จำนวนงานวิจัย วิจัยในชั้นเรียน สื่อนวัตกรรม และ Best Practice ที่เผยแพร่ แยกตามปีการศึกษาและประเภท',
                'canonical' => PublicResearchService::absoluteUrl('/research/stats'),
                'robots' => 'index, follow',
            ],
            'stats' => PublicResearchService::stats(),
        ], 'public_layout');
    }

    /** อ่านออนไลน์ (inline) / ดาวน์โหลด (attachment) นับเป็นการดาวน์โหลด */
    public function pdf(string $id, ?string $f = null): Response
    {
        return $this->file((int) $id, true, $f);
    }

    public function download(string $id, ?string $f = null): Response
    {
        return $this->file((int) $id, false, $f);
    }

    /** path ของไฟล์บนหน้าสาธารณะ: main = /pdf, /download · สื่อนวัตกรรม = /pdf/{manual|report} */
    public static function fileUrl(int $id, string $key, bool $inline): string
    {
        return PublicResearchService::link($id) . ($inline ? '/pdf' : '/download') . ($key === 'main' ? '' : '/' . $key);
    }

    public function cover(string $id): Response
    {
        $pub = PublicResearchService::find((int) $id) ?? throw new HttpException(404);
        if (!$pub['cover_path']) {
            throw new HttpException(404);
        }

        return self::image(PublicationService::readStored((string) $pub['cover_path']), str_ends_with((string) $pub['cover_path'], '.png') ? 'image/png' : 'image/jpeg');
    }

    public function media(string $id, string $mid): Response
    {
        $pub = PublicResearchService::find((int) $id) ?? throw new HttpException(404);
        $m = PublicationService::findMedia((int) $pub['id'], (int) $mid);

        return self::image(PublicationService::readStored((string) $m['storage_path']), (string) $m['mime_type']);
    }

    /** QR Code ของหน้าผลงาน (PNG พิมพ์ได้) */
    public function qr(string $id): Response
    {
        $pub = PublicResearchService::find((int) $id) ?? throw new HttpException(404);
        $png = self::qrRenderer(PublicResearchService::absoluteUrl(PublicResearchService::link((int) $pub['id'])))->png(1024, 300);

        return new Response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Length' => (string) strlen($png),
            'Cache-Control' => 'public, max-age=86400',
            'Content-Disposition' => 'attachment; filename="research-' . (int) $pub['id'] . '-qr.png"',
        ]);
    }

    public function sitemap(): Response
    {
        $urls = [
            ['loc' => PublicResearchService::absoluteUrl('/'), 'lastmod' => null],
            ['loc' => PublicResearchService::absoluteUrl('/research'), 'lastmod' => null],
            ['loc' => PublicResearchService::absoluteUrl('/research/stats'), 'lastmod' => null],
        ];
        foreach (PublicResearchService::sitemapRows() as $r) {
            $urls[] = ['loc' => PublicResearchService::absoluteUrl(PublicResearchService::link((int) $r['id'])), 'lastmod' => $r['lastmod'] ? date('Y-m-d', strtotime((string) $r['lastmod'])) : null];
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as $u) {
            $xml .= '  <url><loc>' . htmlspecialchars($u['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc>' . ($u['lastmod'] ? '<lastmod>' . $u['lastmod'] . '</lastmod>' : '') . "</url>\n";
        }
        $xml .= "</urlset>\n";

        return new Response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    public function robots(): Response
    {
        $txt = "User-agent: *\nAllow: /\nAllow: /research\nDisallow: /academic/\nDisallow: /login\nDisallow: /q/\nDisallow: /verify/\n\nSitemap: "
            . PublicResearchService::absoluteUrl('/sitemap.xml') . "\n";

        return new Response($txt, 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'public, max-age=86400']);
    }

    // ---------------------------------------------------------------- ภายใน

    private function file(int $id, bool $inline, ?string $key = null): Response
    {
        $pub = PublicResearchService::find($id) ?? throw new HttpException(404);
        $files = PublicationService::publicPdfs($pub, $pub);
        $key ??= (string) array_key_first($files);
        $file = $files[$key] ?? throw new HttpException(404);
        $content = PublicationService::readPdf($file);
        PublicResearchService::hit((int) $pub['id'], 'download', $this->request->ip(), $this->request->userAgent());
        $name = mb_substr((string) preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/u', ' ', ($key === 'main' ? '' : $file['label'] . ' - ') . $pub['title']), 0, 120) . '.pdf';
        $ascii = 'research-' . (int) $pub['id'] . ($key === 'main' ? '' : '-' . $key) . '.pdf';

        return new Response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Length' => (string) strlen($content),
            'Cache-Control' => 'public, max-age=600',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment') . "; filename=\"{$ascii}\"; filename*=UTF-8''" . rawurlencode($name),
            'Content-Security-Policy' => "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; frame-ancestors 'self'",
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    private static function image(string $bytes, string $mime): Response
    {
        return new Response($bytes, 200, [
            'Content-Type' => $mime,
            'Content-Length' => (string) strlen($bytes),
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    /** @return array{q: string, year_id: int, category: string, disability: string, sort: string} */
    private function filters(): array
    {
        $category = (string) $this->request->query('category', '');
        $disability = (string) $this->request->query('disability', '');
        $sort = (string) $this->request->query('sort', 'latest');

        return [
            'q' => mb_substr(trim((string) $this->request->query('q', '')), 0, 100),
            'year_id' => max(0, (int) $this->request->query('year', 0)),
            'category' => isset(PublicationLookup::CATEGORIES[$category]) ? $category : '',
            'disability' => isset(StudentLookup::DISABILITY_TYPES[$disability]) ? $disability : '',
            'sort' => isset(PublicResearchService::SORTS[$sort]) ? $sort : 'latest',
        ];
    }

    /** QR ลิงก์หน้าผลงาน (รูปแบบประชาสัมพันธ์/เว็บไซต์) */
    private static function qrRenderer(string $url): QrRenderer
    {
        return QrRenderer::make($url, QrStyle::fromArray(['level' => 'H', 'foreground' => '#0d6efd', 'dot_style' => 'dots', 'corner_style' => 'rounded', 'corner_dot_style' => 'circle']));
    }

    private static function orgName(): string
    {
        return (string) Setting::get('org.name', config('app.org'));
    }

    private static function jsonLd(array $pub, string $url, ?string $image, array $files): array
    {
        $licence = PublicationLookup::licence((string) $pub['licence']);
        $ld = [
            '@context' => 'https://schema.org',
            '@type' => $pub['public_category'] === 'innovation' ? 'CreativeWork' : 'ScholarlyArticle',
            'name' => $pub['title'],
            'headline' => mb_substr((string) $pub['title'], 0, 110),
            'author' => ['@type' => 'Person', 'name' => $pub['author_name']],
            'publisher' => ['@type' => 'EducationalOrganization', 'name' => self::orgName()],
            'datePublished' => date('Y-m-d', strtotime((string) $pub['published_at'])),
            'inLanguage' => 'th',
            'url' => $url,
            'abstract' => (string) $pub['abstract_th'],
            'keywords' => (string) $pub['keywords'],
            'isAccessibleForFree' => true,
        ];
        if ($pub['title_en']) {
            $ld['alternateName'] = $pub['title_en'];
        }
        if ($licence[2] !== '') {
            $ld['license'] = $licence[2];
        }
        if ($image !== null) {
            $ld['image'] = $image;
        }
        if ($files !== []) {
            $ld['encoding'] = array_map(
                static fn (string $k): array => ['@type' => 'MediaObject', 'name' => $files[$k]['label'], 'encodingFormat' => 'application/pdf',
                    'contentUrl' => PublicResearchService::absoluteUrl(self::fileUrl((int) $pub['id'], $k, false))],
                array_keys($files)
            );
        }

        return $ld;
    }
}
