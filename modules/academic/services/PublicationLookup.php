<?php

declare(strict_types=1);

namespace Modules\Academic\Services;

/** ค่าคงที่ของการเผยแพร่งานวิจัย/สื่อนวัตกรรมสู่สาธารณะ */
final class PublicationLookup
{
    public const PERM_PUBLISH = 'academic.research.publish';

    public const DOC_TYPES = ['research' => 'งานวิจัย', 'innovation' => 'สื่อนวัตกรรม'];

    /** สถานะของงานต้นทางที่เผยแพร่ได้ (ผ่านการตรวจ/ลงนามครบแล้ว) */
    public const FINAL_STATUS = ['research' => 'approved', 'innovation' => 'completed'];

    /** สถานะ => [ข้อความ, สี bootstrap, ไอคอน] */
    public const STATUSES = [
        'draft' => ['ยังไม่ขอเผยแพร่', 'secondary', 'pencil'],
        'requested' => ['รออนุมัติเผยแพร่', 'info', 'hourglass-split'],
        'published' => ['เผยแพร่แล้ว', 'success', 'globe2'],
        'rejected' => ['ไม่อนุมัติเผยแพร่', 'danger', 'x-circle'],
        'withdrawn' => ['ถอนการเผยแพร่', 'dark', 'eye-slash'],
    ];

    /** หมวดหมู่สาธารณะของประเภทงาน (research_types.public_category) */
    public const CATEGORIES = [
        'research' => 'งานวิจัย',
        'classroom' => 'วิจัยในชั้นเรียน',
        'innovation' => 'นวัตกรรม',
        'best_practice' => 'Best Practice',
    ];
    /** หมวดหมู่ที่ใช้กับประเภทงานวิจัยได้ (นวัตกรรมใช้กับสื่อนวัตกรรมเท่านั้น) */
    public const RESEARCH_CATEGORIES = ['research', 'classroom', 'best_practice'];

    /** สัญญาอนุญาต => [ชื่อย่อ, ชื่อเต็ม, URL, คำอธิบายสั้น] */
    public const LICENCES = [
        'cc-by-nc-nd' => ['CC BY-NC-ND 4.0', 'Creative Commons Attribution-NonCommercial-NoDerivatives 4.0', 'https://creativecommons.org/licenses/by-nc-nd/4.0/deed.th', 'ต้องอ้างอิงที่มา ห้ามใช้เพื่อการค้า ห้ามดัดแปลง'],
        'cc-by-nc-sa' => ['CC BY-NC-SA 4.0', 'Creative Commons Attribution-NonCommercial-ShareAlike 4.0', 'https://creativecommons.org/licenses/by-nc-sa/4.0/deed.th', 'ต้องอ้างอิงที่มา ห้ามใช้เพื่อการค้า ดัดแปลงได้โดยเผยแพร่ด้วยสัญญาอนุญาตเดียวกัน'],
        'cc-by-nc' => ['CC BY-NC 4.0', 'Creative Commons Attribution-NonCommercial 4.0', 'https://creativecommons.org/licenses/by-nc/4.0/deed.th', 'ต้องอ้างอิงที่มา ห้ามใช้เพื่อการค้า'],
        'cc-by-sa' => ['CC BY-SA 4.0', 'Creative Commons Attribution-ShareAlike 4.0', 'https://creativecommons.org/licenses/by-sa/4.0/deed.th', 'ต้องอ้างอิงที่มา ดัดแปลงได้โดยเผยแพร่ด้วยสัญญาอนุญาตเดียวกัน'],
        'cc-by' => ['CC BY 4.0', 'Creative Commons Attribution 4.0', 'https://creativecommons.org/licenses/by/4.0/deed.th', 'ต้องอ้างอิงที่มา'],
        'all-rights' => ['สงวนลิขสิทธิ์', 'All rights reserved', '', 'สงวนลิขสิทธิ์ ใช้อ้างอิงได้ ห้ามทำซ้ำหรือดัดแปลงโดยไม่ได้รับอนุญาต'],
    ];
    public const DEFAULT_LICENCE = 'cc-by-nc-nd';

    public const MAX_TEXT = 5000;
    public const MAX_MEDIA = 8;
    public const MAX_IMAGE_BYTES = 5 * 1024 * 1024;
    public const IMAGE_MAX_SIDE = 1600;

    public const NOTIFY_TYPE = 'research';

    /** ไฟล์ PDF ที่เผยแพร่ของสื่อนวัตกรรม (ฉบับสมบูรณ์ที่ลงนามครบ) */
    public const INNOVATION_PDFS = ['manual' => 'คู่มือการใช้สื่อนวัตกรรม', 'report' => 'รายงานการใช้สื่อนวัตกรรม'];

    /**
     * ชื่อช่องข้อมูลเผยแพร่ตามประเภทเอกสาร (สื่อนวัตกรรมไม่มีคำสำคัญ/วัตถุประสงค์/สรุปผล)
     * @return array{title: string, title_en: string, abstract_th: string, abstract_en: string}
     */
    public static function labels(string $docType): array
    {
        return $docType === 'innovation'
            ? ['title' => 'ชื่อสื่อนวัตกรรม (ภาษาไทย)', 'title_en' => 'ชื่อสื่อนวัตกรรม (ภาษาอังกฤษ)', 'abstract_th' => 'วัตถุประสงค์การผลิตสื่อนวัตกรรม', 'abstract_en' => 'ผลการนำไปใช้']
            : ['title' => 'ชื่อเรื่อง (ภาษาไทย)', 'title_en' => 'ชื่อเรื่อง (ภาษาอังกฤษ)', 'abstract_th' => 'บทคัดย่อ (ภาษาไทย)', 'abstract_en' => 'บทคัดย่อ (ภาษาอังกฤษ)'];
    }

    public static function statusLabel(string $status): string
    {
        return self::STATUSES[$status][0] ?? $status;
    }

    public static function statusBadge(string $status): string
    {
        [$label, $tone, $icon] = self::STATUSES[$status] ?? [$status, 'secondary', 'circle'];

        return '<span class="badge text-bg-' . e($tone) . '"><i class="bi bi-' . e($icon) . ' me-1" aria-hidden="true"></i>' . e($label) . '</span>';
    }

    public static function licence(string $code): array
    {
        return self::LICENCES[$code] ?? self::LICENCES[self::DEFAULT_LICENCE];
    }

    /** YouTube video id จากลิงก์ (watch?v= / youtu.be / shorts / embed) */
    public static function youtubeId(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }
        $patterns = [
            '#^https://(?:www\.|m\.)?youtube\.com/watch\?(?:[^\s]*&)?v=([A-Za-z0-9_-]{11})(?:[&\#].*)?$#',
            '#^https://youtu\.be/([A-Za-z0-9_-]{11})(?:[?\#].*)?$#',
            '#^https://(?:www\.)?youtube(?:-nocookie)?\.com/(?:embed|shorts)/([A-Za-z0-9_-]{11})(?:[?\#].*)?$#',
        ];
        foreach ($patterns as $p) {
            if (preg_match($p, $url, $m) === 1) {
                return $m[1];
            }
        }

        return null;
    }

    /** @return list<string> คำสำคัญ คั่นด้วย , ; หรือขึ้นบรรทัดใหม่ (ไม่ซ้ำ ไม่เกิน 50 ตัวอักษร/คำ) */
    public static function keywords(string $raw): array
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
}
