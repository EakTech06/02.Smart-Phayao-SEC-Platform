<?php

declare(strict_types=1);

namespace Modules\Academic\Services;

use Core\Database;

/**
 * รายงานสรุปงานวิจัยและสื่อนวัตกรรม (ข้อ 7): แยกตามประเภท สถานะ ประเภทความพิการ และปีการศึกษา
 * นับเฉพาะงานที่ส่งแล้ว (ไม่รวมร่าง) ใช้ตัวกรองชุดเดียวกับแดชบอร์ด
 */
final class ResearchReportService
{
    /** กลุ่มสถานะงานวิจัย (คอลัมน์ของตาราง) */
    public const RESEARCH_GROUPS = [
        'pending' => ['รอตรวจ/กำลังตรวจ', ['submitted', 'reviewing', 'resubmitted']],
        'revision' => ['ส่งกลับแก้ไข', ['revision']],
        'outline' => ['โครงร่างผ่าน (รอฉบับสมบูรณ์)', ['outline_passed']],
        'approved' => ['ผ่านฉบับสมบูรณ์', ['approved']],
        'closed' => ['ไม่ผ่าน/ยกเลิก', ['failed', 'cancelled']],
    ];

    /** กลุ่มสถานะสื่อนวัตกรรม: ส่งคู่มือแล้ว / อยู่ระหว่างใช้ / เสร็จสมบูรณ์ */
    public const MEDIA_GROUPS = [
        'manual' => ['ส่งคู่มือแล้ว (ตรวจ/ลงนาม)', ['manual_submitted', 'manual_reviewing', 'manual_revision', 'manual_resubmitted', 'manual_passed', 'manual_sign_3', 'manual_sign_4']],
        'in_use' => ['อยู่ระหว่างใช้สื่อ/รายงานผล', ['in_use', 'report_draft', 'report_submitted', 'report_reviewing', 'report_revision', 'report_resubmitted', 'report_passed', 'report_sign_3', 'report_sign_4']],
        'completed' => ['เสร็จสมบูรณ์', ['completed']],
        'closed' => ['ไม่ผ่าน/ยกเลิก', ['failed', 'cancelled']],
    ];

    public static function build(array $filters): array
    {
        $research = self::research($filters);
        $media = self::media($filters);
        $disabilities = [];
        foreach (StudentLookup::DISABILITY_TYPES as $k => $label) {
            $disabilities[] = ['key' => $k, 'label' => $label, 'research' => $research['disabilities'][$k] ?? 0, 'media' => $media['disabilities'][$k] ?? 0];
        }

        return [
            'filters' => self::filterLabels($filters),
            'generated_at' => date('Y-m-d H:i:s'),
            'research' => $research,
            'media' => $media,
            'disabilities' => $disabilities,
            'years' => self::byYear($filters),
        ];
    }

    // ---------------------------------------------------------------- งานวิจัย

    private static function research(array $filters): array
    {
        [$where, $params] = self::researchWhere($filters);
        $db = Database::instance();

        $status = array_fill_keys(array_diff(array_keys(ResearchLookup::STATUSES), ['draft']), 0);
        $types = [];
        foreach ($db->fetchAll(
            "SELECT w.type_id, t.name, t.is_active, w.status, COUNT(*) AS n FROM research_works w JOIN research_types t ON t.id = w.type_id
             WHERE {$where} GROUP BY w.type_id, t.name, t.is_active, w.status",
            $params
        ) as $r) {
            $status[$r['status']] = ($status[$r['status']] ?? 0) + (int) $r['n'];
            $types[(int) $r['type_id']] ??= ['label' => (string) $r['name'], 'groups' => array_fill_keys(array_keys(self::RESEARCH_GROUPS), 0), 'total' => 0];
            $g = self::groupOf($r['status'], self::RESEARCH_GROUPS);
            if ($g !== null) {
                $types[(int) $r['type_id']]['groups'][$g] += (int) $r['n'];
            }
            $types[(int) $r['type_id']]['total'] += (int) $r['n'];
        }
        // ประเภทที่ยังใช้งานแต่ไม่มีงาน แสดงเป็น 0 (ตามตัวกรองประเภท)
        foreach (ResearchService::types('research') as $t) {
            if (((int) ($filters['type_id'] ?? 0) === 0 || (int) $filters['type_id'] === (int) $t['id']) && !isset($types[(int) $t['id']])) {
                $types[(int) $t['id']] = ['label' => (string) $t['name'], 'groups' => array_fill_keys(array_keys(self::RESEARCH_GROUPS), 0), 'total' => 0];
            }
        }

        $disabilities = [];
        foreach ($db->fetchAll(
            "SELECT w.disability_type, COUNT(*) AS n FROM research_works w
             WHERE {$where} AND w.disability_type IS NOT NULL GROUP BY w.disability_type",
            $params
        ) as $r) {
            $disabilities[$r['disability_type']] = (int) $r['n'];
        }

        return [
            'total' => array_sum($status),
            'groups' => self::groupTotals($status, self::RESEARCH_GROUPS),
            'status' => self::statusList($status, [ResearchLookup::class, 'statusLabel']),
            'types' => array_values($types),
            'disabilities' => $disabilities,
        ];
    }

    // ---------------------------------------------------------------- สื่อนวัตกรรม

    private static function media(array $filters): array
    {
        [$where, $params] = self::mediaWhere($filters);
        $db = Database::instance();

        $status = array_fill_keys(array_diff(array_keys(InnovationLookup::STATUSES), ['draft']), 0);
        $types = [];
        foreach ($db->fetchAll(
            "SELECT m.type_id, t.name, m.status, COUNT(*) AS n FROM innovation_media m JOIN research_types t ON t.id = m.type_id
             WHERE {$where} GROUP BY m.type_id, t.name, m.status",
            $params
        ) as $r) {
            $status[$r['status']] = ($status[$r['status']] ?? 0) + (int) $r['n'];
            $types[(int) $r['type_id']] ??= ['label' => (string) $r['name'], 'groups' => array_fill_keys(array_keys(self::MEDIA_GROUPS), 0), 'total' => 0];
            $g = self::groupOf($r['status'], self::MEDIA_GROUPS);
            if ($g !== null) {
                $types[(int) $r['type_id']]['groups'][$g] += (int) $r['n'];
            }
            $types[(int) $r['type_id']]['total'] += (int) $r['n'];
        }
        foreach (ResearchService::types('innovation') as $t) {
            if (((int) ($filters['media_type_id'] ?? 0) === 0 || (int) $filters['media_type_id'] === (int) $t['id']) && !isset($types[(int) $t['id']])) {
                $types[(int) $t['id']] = ['label' => (string) $t['name'], 'groups' => array_fill_keys(array_keys(self::MEDIA_GROUPS), 0), 'total' => 0];
            }
        }

        // จำนวนชิ้นสื่อตามประเภทความพิการที่ใช้กับสื่อ (คู่มือ) + จำนวนคนใช้จริง (รายงานการใช้สื่อ)
        $disabilities = [];
        $actual = array_fill_keys(array_keys(StudentLookup::DISABILITY_TYPES), 0);
        foreach ($db->fetchAll(
            "SELECT d.disability_type, COUNT(*) AS n FROM innovation_disabilities d JOIN innovation_media m ON m.id = d.media_id
             WHERE {$where} AND d.is_subtype = 0 GROUP BY d.disability_type",
            $params
        ) as $r) {
            if (isset($actual[$r['disability_type']])) {
                $disabilities[$r['disability_type']] = (int) $r['n'];
            }
        }
        foreach ($db->fetchAll(
            "SELECT d.disability_type, SUM(d.target_count) AS total FROM innovation_targets d JOIN innovation_media m ON m.id = d.media_id
             WHERE {$where} AND d.phase = 'actual' AND d.target_count > 0 GROUP BY d.disability_type",
            $params
        ) as $r) {
            if (isset($actual[$r['disability_type']])) {
                $actual[$r['disability_type']] = (int) $r['total'];
            }
        }
        $targets = [];
        foreach (StudentLookup::DISABILITY_TYPES as $k => $label) {
            $targets[] = ['key' => $k, 'label' => $label, 'media' => $disabilities[$k] ?? 0, 'actual' => $actual[$k]];
        }

        $overdue = (int) $db->fetchColumn(
            "SELECT COUNT(*) FROM innovation_media m WHERE {$where} AND m.status IN ('in_use', 'report_draft') AND m.report_due_on < ?",
            [...$params, date('Y-m-d')]
        );

        return [
            'total' => array_sum($status),
            'groups' => self::groupTotals($status, self::MEDIA_GROUPS),
            'status' => self::statusList($status, [InnovationLookup::class, 'statusLabel']),
            'types' => array_values($types),
            'disabilities' => $disabilities,
            'targets' => $targets,
            'overdue' => $overdue,
        ];
    }

    // ---------------------------------------------------------------- ปีการศึกษา (ทุกปี ตามตัวกรองอื่น)

    private static function byYear(array $filters): array
    {
        $filters['year_id'] = 0;
        $db = Database::instance();
        $rows = [];
        foreach (ResearchService::years() as $y) {
            $rows[(int) $y['id']] = ['label' => (string) $y['name'], 'year_be' => (int) $y['year_be'],
                'research' => 0, 'research_approved' => 0, 'media' => 0, 'media_completed' => 0];
        }
        [$where, $params] = self::researchWhere($filters);
        foreach ($db->fetchAll(
            "SELECT w.academic_year_id AS y, COUNT(*) AS n, SUM(w.status = 'approved') AS ok FROM research_works w WHERE {$where} GROUP BY w.academic_year_id",
            $params
        ) as $r) {
            if (isset($rows[(int) $r['y']])) {
                $rows[(int) $r['y']]['research'] = (int) $r['n'];
                $rows[(int) $r['y']]['research_approved'] = (int) $r['ok'];
            }
        }
        [$where, $params] = self::mediaWhere($filters);
        foreach ($db->fetchAll(
            "SELECT m.academic_year_id AS y, COUNT(*) AS n, SUM(m.status = 'completed') AS ok FROM innovation_media m WHERE {$where} GROUP BY m.academic_year_id",
            $params
        ) as $r) {
            if (isset($rows[(int) $r['y']])) {
                $rows[(int) $r['y']]['media'] = (int) $r['n'];
                $rows[(int) $r['y']]['media_completed'] = (int) $r['ok'];
            }
        }
        // แสดงปีที่มีงาน และปีปัจจุบัน/ปีที่เลือก (เรียงจากปีล่าสุด)
        $current = (int) (ResearchService::currentYearId() ?? 0);

        return array_values(array_filter($rows, static fn (array $r, int $id): bool => $r['research'] + $r['media'] > 0 || $id === $current,
            ARRAY_FILTER_USE_BOTH));
    }

    // ---------------------------------------------------------------- Excel

    /** @return array<string, list<list<scalar|null>>> */
    public static function toSheets(array $report, string $orgName, bool $withLists): array
    {
        $f = $report['filters'];
        $head = [
            ['รายงานสรุปงานวิจัยและพัฒนานวัตกรรม'],
            [$orgName],
            ['ตัวกรอง: ' . $f['text']],
            ['ออกรายงานเมื่อ ' . thai_date($report['generated_at'])],
            [],
        ];
        $r = $report['research'];
        $m = $report['media'];
        $pct = static fn (int $n, int $t): string => $t > 0 ? number_format($n * 100 / $t, 1) : '-';

        $summary = [...$head, ['รายการ', 'จำนวน']];
        $summary[] = ['งานวิจัยที่ส่งแล้ว (ชิ้น)', $r['total']];
        foreach (self::RESEARCH_GROUPS as $k => [$label]) {
            $summary[] = ['  งานวิจัย: ' . $label, $r['groups'][$k]];
        }
        $summary[] = ['สื่อนวัตกรรมที่ส่งแล้ว (ชิ้น)', $m['total']];
        foreach (self::MEDIA_GROUPS as $k => [$label]) {
            $summary[] = ['  สื่อนวัตกรรม: ' . $label, $m['groups'][$k]];
        }
        $summary[] = ['รายงานการใช้สื่อที่เลยกำหนดส่ง', $m['overdue']];

        $typeSheet = static function (array $rows, array $groups, string $title) use ($head): array {
            $out = [...$head, [$title], ['ประเภท', ...array_column($groups, 0), 'รวม']];
            $sum = array_fill_keys(array_keys($groups), 0);
            foreach ($rows as $t) {
                $out[] = [$t['label'], ...array_values($t['groups']), $t['total']];
                foreach ($t['groups'] as $k => $n) {
                    $sum[$k] += $n;
                }
            }
            $out[] = ['รวม', ...array_values($sum), array_sum($sum)];

            return $out;
        };
        $statusSheet = static function (array $status, int $total, string $title) use ($head, $pct): array {
            $out = [...$head, [$title], ['สถานะ', 'จำนวน', 'ร้อยละ']];
            foreach ($status as $s) {
                $out[] = [$s['label'], $s['count'], $pct($s['count'], $total)];
            }
            $out[] = ['รวม', $total, $total > 0 ? '100.0' : '-'];

            return $out;
        };

        $dis = [...$head, ['จำนวนงานแยกตามประเภทความพิการ (งาน 1 ชิ้นระบุได้หลายประเภท)'], ['ประเภทความพิการ', 'งานวิจัย', 'สื่อนวัตกรรม', 'รวม']];
        foreach ($report['disabilities'] as $d) {
            $dis[] = [$d['label'], $d['research'], $d['media'], $d['research'] + $d['media']];
        }
        $years = [...$head, ['จำนวนงานแยกตามปีการศึกษา'], ['ปีการศึกษา', 'งานวิจัยที่ส่ง', 'งานวิจัยที่ผ่านฉบับสมบูรณ์', 'สื่อนวัตกรรมที่ส่ง', 'สื่อที่เสร็จสมบูรณ์']];
        foreach ($report['years'] as $y) {
            $years[] = [$y['label'], $y['research'], $y['research_approved'], $y['media'], $y['media_completed']];
        }
        $targets = [...$head, ['กลุ่มเป้าหมายของสื่อนวัตกรรม แยกตามประเภทความพิการ'], ['ประเภทความพิการ', 'จำนวนสื่อที่ใช้กับประเภทนี้ (ชิ้น)', 'ผู้เรียนที่ใช้จริง (คน)']];
        foreach ($m['targets'] as $t) {
            $targets[] = [$t['label'], $t['media'], $t['actual']];
        }
        $targets[] = ['รวมผู้เรียนที่ใช้จริง', '', array_sum(array_column($m['targets'], 'actual'))];

        $sheets = [
            'สรุป' => $summary,
            'งานวิจัยตามประเภท' => $typeSheet($r['types'], self::RESEARCH_GROUPS, 'จำนวนงานวิจัยแยกตามประเภทและกลุ่มสถานะ'),
            'งานวิจัยตามสถานะ' => $statusSheet($r['status'], $r['total'], 'จำนวนงานวิจัยแยกตามสถานะ'),
            'สื่อตามประเภท' => $typeSheet($m['types'], self::MEDIA_GROUPS, 'จำนวนสื่อนวัตกรรมแยกตามประเภทและกลุ่มสถานะ'),
            'สื่อตามสถานะ' => $statusSheet($m['status'], $m['total'], 'จำนวนสื่อนวัตกรรมแยกตามสถานะ'),
            'ตามประเภทความพิการ' => $dis,
            'ตามปีการศึกษา' => $years,
            'กลุ่มเป้าหมายของสื่อ' => $targets,
        ];

        if ($withLists) {
            $filters = $f['raw'];
            $list = [...$head, ['ที่', 'ชื่อเรื่อง', 'ผู้จัดทำ', 'ประเภท', 'ปีการศึกษา', 'ภาคเรียน', 'ประเภทความพิการ', 'รอบการส่ง', 'สถานะ', 'ผู้ตรวจ', 'ส่งเมื่อ']];
            $i = 0;
            foreach (ResearchService::list($filters, false, 2000) as $w) {
                if ($w['status'] === 'draft') {
                    continue;
                }
                $list[] = [++$i, $w['title'], $w['owner_name'], $w['type_name'], $w['year_be'], (int) $w['semester'],
                    ResearchLookup::disabilityText($w['disability_type'], $w['disabilities']), ResearchLookup::phaseLabel((int) $w['phase']),
                    ResearchLookup::statusLabel($w['status']), $w['reviewer_name'] ?? '', $w['submitted_at'] ? thai_date_numeric(substr((string) $w['submitted_at'], 0, 10)) : ''];
            }
            $sheets['รายการงานวิจัย'] = $list;
            $list = [...$head, ['ที่', 'ชื่อสื่อนวัตกรรม', 'ผู้จัดทำ', 'ประเภท', 'ปีการศึกษา', 'ภาคเรียน', 'ประเภทความพิการที่ใช้กับสื่อ', 'ผู้เรียนที่ใช้จริง (คน)', 'กำหนดส่งรายงาน', 'สถานะ']];
            $i = 0;
            foreach (InnovationService::list($filters, false, 2000) as $w) {
                if ($w['status'] === 'draft') {
                    continue;
                }
                $list[] = [++$i, $w['title'], $w['owner_name'], $w['type_name'], $w['year_be'], (int) $w['semester'], InnovationService::disabilityText($w['disabilities']),
                    (int) $w['actual_total'], $w['report_due_on'] ? thai_date_numeric((string) $w['report_due_on']) : '', InnovationLookup::statusLabel($w['status'])];
            }
            $sheets['รายการสื่อนวัตกรรม'] = $list;
        }

        return $sheets;
    }

    // ---------------------------------------------------------------- ภายใน

    /** @return array{0: string, 1: list<mixed>} */
    private static function researchWhere(array $filters): array
    {
        [$where, $params] = ResearchService::filterSql($filters, false);
        $where[] = "w.status <> 'draft'";

        return [implode(' AND ', $where), $params];
    }

    /** @return array{0: string, 1: list<mixed>} */
    private static function mediaWhere(array $filters): array
    {
        [$where, $params] = InnovationService::filterSql($filters, false);
        $where[] = "m.status <> 'draft'";

        return [implode(' AND ', $where), $params];
    }

    private static function groupOf(string $status, array $groups): ?string
    {
        foreach ($groups as $k => [, $statuses]) {
            if (in_array($status, $statuses, true)) {
                return $k;
            }
        }

        return null;
    }

    /** @return array<string, int> */
    private static function groupTotals(array $status, array $groups): array
    {
        $out = [];
        foreach ($groups as $k => [, $statuses]) {
            $out[$k] = array_sum(array_intersect_key($status, array_flip($statuses)));
        }

        return $out;
    }

    private static function statusList(array $status, callable $label): array
    {
        $out = [];
        foreach ($status as $k => $n) {
            $out[] = ['key' => $k, 'label' => $label($k), 'count' => $n];
        }

        return $out;
    }

    /** ข้อความอธิบายตัวกรองสำหรับหัวรายงาน @return array{text: string, raw: array} */
    private static function filterLabels(array $filters): array
    {
        $parts = [];
        $year = null;
        foreach (ResearchService::years() as $y) {
            if ((int) $y['id'] === (int) $filters['year_id']) {
                $year = 'ปีการศึกษา ' . $y['name'];
            }
        }
        $parts[] = $year ?? 'ทุกปีการศึกษา';
        $parts[] = ResearchLookup::SEMESTERS[(int) $filters['semester']] ?? 'ทุกภาคเรียน';
        foreach ([['type_id', 'research', 'ประเภทงานวิจัย'], ['media_type_id', 'innovation', 'ประเภทสื่อ']] as [$key, $kind, $label]) {
            if ((int) ($filters[$key] ?? 0) > 0) {
                foreach (ResearchService::types($kind, false) as $t) {
                    if ((int) $t['id'] === (int) $filters[$key]) {
                        $parts[] = $label . ': ' . $t['name'];
                    }
                }
            }
        }
        if (($filters['disability'] ?? '') !== '') {
            $parts[] = 'ประเภทความพิการ: ' . (StudentLookup::DISABILITY_TYPES[$filters['disability']] ?? $filters['disability']);
        }

        return ['text' => implode(' · ', $parts), 'raw' => $filters];
    }
}
