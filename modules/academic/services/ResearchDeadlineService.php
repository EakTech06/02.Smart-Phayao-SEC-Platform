<?php

declare(strict_types=1);

namespace Modules\Academic\Services;

use Core\Database;

/**
 * ข้อความแจ้งเตือนกำหนดส่งบนแดชบอร์ดงานวิจัย (เฉพาะผู้ใช้ที่เปิดหน้า ไม่ส่งการแจ้งเตือน)
 * - งานวิจัยที่รอผู้ใช้ตรวจ / รอมอบหมายผู้ตรวจ (หัวหน้างานวิจัยฯ)
 * - รอบการส่งที่เปิดรับอยู่: ใกล้ครบกำหนด / ครบกำหนดวันนี้ / เลยกำหนด (แสดงต่อไม่เกิน OVERDUE_DAYS วัน)
 *   งานวิจัยมี 2 กำหนด: ส่งโครงร่าง และส่งฉบับสมบูรณ์
 *   ครู: ส่งแล้วหรือยังในปีการศึกษา/ภาคเรียนของรอบ · ผู้ตรวจ/ผู้ดูทั้งหมด: จำนวนครูที่ยังไม่ส่ง
 * - สื่อนวัตกรรมของตนเองที่ยังไม่ส่งรายงานการใช้สื่อ: ใกล้ครบกำหนด / เลยกำหนด
 */
final class ResearchDeadlineService
{
    /** แสดงรอบที่เลยกำหนดต่อไปอีกกี่วัน */
    public const OVERDUE_DAYS = 30;

    /**
     * @return list<array{tone: string, icon: string, title: string, text: string, links: list<array{0: string, 1: string}>}>
     */
    public static function alerts(int $userId, ?string $today = null): array
    {
        $today ??= date('Y-m-d');
        $db = Database::instance();
        $window = max(ResearchLookup::remindDays());
        $canSubmit = ResearchService::canSubmit($userId);
        $canSeePending = ResearchService::canReview($userId) || ResearchService::canReadAll($userId);
        $alerts = [];

        // งานวิจัยที่รอผู้ใช้นี้ตรวจ / รอมอบหมายผู้ตรวจ (หัวหน้างานวิจัยฯ)
        $queue = ResearchService::reviewQueue($userId);
        if ($queue['mine'] > 0) {
            $alerts[] = self::alert('warning', 'clipboard-check', "งานวิจัยรอคุณตรวจ {$queue['mine']} เรื่อง",
                'ตรวจไฟล์ เขียนข้อเสนอแนะบน PDF และบันทึกผลการตรวจ', [['/academic/research/works?view=assigned&year_id=0', 'ไปที่งานที่ได้รับมอบหมาย']]);
        }
        if ($queue['unassigned'] > 0) {
            $alerts[] = self::alert('warning', 'person-plus', "งานวิจัยรอมอบหมายผู้ตรวจ {$queue['unassigned']} เรื่อง",
                'มอบหมายผู้ตรวจหรือตรวจเองได้ที่หน้างานวิจัย', [['/academic/research/works?view=all&reviewer=none&year_id=0', 'ดูงานที่ยังไม่มอบหมาย']]);
        }

        $rounds = $db->fetchAll(
            "SELECT r.*, y.name AS year_name FROM research_rounds r
             JOIN academic_years y ON y.id = r.academic_year_id
             WHERE r.is_active = 1 AND (r.opens_on IS NULL OR r.opens_on <= ?)
               AND (DATEDIFF(r.due_on, ?) >= ? OR (r.outline_due_on IS NOT NULL AND DATEDIFF(r.outline_due_on, ?) >= ?))
             ORDER BY COALESCE(r.outline_due_on, r.due_on), r.kind",
            [$today, $today, -self::OVERDUE_DAYS, $today, -self::OVERDUE_DAYS]
        );
        foreach ($rounds as $r) {
            $isResearch = $r['kind'] === 'research';
            foreach (ResearchReminderService::milestones($r, $today) as $m) {
                $days = $m['days_left'];
                if ($days < -self::OVERDUE_DAYS) {
                    continue;
                }
                $what = $m['what'];
                $due = thai_date($m['due'], false, true);
                $title = ($days < 0 ? 'เลยกำหนดส่ง' : ($days === 0 ? 'ครบกำหนดส่งวันนี้' : 'กำหนดส่ง')) . "{$what}: " . $r['title'];

                // 1 กำหนดส่ง = 1 ข้อความ: สถานะของตนเอง (ครู) + จำนวนครูที่ยังไม่ส่ง (ผู้ตรวจ/ผู้ดูทั้งหมด)
                $parts = ["ครบกำหนด {$due} (" . self::when($days) . ')'];
                $links = [];
                $urgent = false;
                if ($canSubmit) {
                    [$done, $link] = self::ownStatus($userId, $r, $m['phase']);
                    if ($done) {
                        $parts[] = "คุณส่ง{$what}แล้ว";
                    } else {
                        $parts[] = "คุณยังไม่ได้ส่ง{$what}";
                        $links[] = $link;
                        $urgent = true;
                    }
                }
                if ($canSeePending) {
                    $pending = count(ResearchReminderService::pendingUsers($r, $m['phase']));
                    $parts[] = $pending === 0 ? 'ครูส่งครบทุกคนแล้ว' : "ครูที่ยังไม่ส่ง {$pending} คน";
                    $links[] = [($isResearch ? '/academic/research/works' : '/academic/innovation/media') . '?year_id=' . (int) $r['academic_year_id'] . '&semester=' . (int) $r['semester'], 'ดูรายการ'];
                    $urgent = $urgent || $pending > 0;
                }
                if (!$canSubmit && !$canSeePending) {
                    continue;
                }
                $tone = $urgent ? self::tone($days, $window) : 'success';
                $alerts[] = self::alert($tone, $tone === 'success' ? 'check-circle' : ($days < 0 ? 'exclamation-octagon' : 'alarm'), $title, implode(' · ', $parts), $links);
            }
        }

        // สื่อนวัตกรรมของตนเอง: รายงานการใช้สื่อใกล้/เลยกำหนด
        foreach ($db->fetchAll(
            "SELECT id, title, status, report_due_on, DATEDIFF(report_due_on, ?) AS days_left FROM innovation_media
             WHERE owner_user_id = ? AND deleted_at IS NULL AND status IN ('in_use', 'report_draft') AND report_due_on IS NOT NULL
               AND DATEDIFF(report_due_on, ?) <= ? ORDER BY report_due_on",
            [$today, $userId, $today, $window]
        ) as $m) {
            $days = (int) $m['days_left'];
            $alerts[] = self::alert(self::tone($days, $window), $days < 0 ? 'exclamation-octagon' : 'hourglass-split',
                ($days < 0 ? 'เลยกำหนดส่ง' : ($days === 0 ? 'ครบกำหนดส่งวันนี้ ' : 'ใกล้ครบกำหนดส่ง')) . 'รายงานการใช้สื่อ: ' . mb_substr((string) $m['title'], 0, 120),
                'ครบกำหนด ' . thai_date((string) $m['report_due_on'], false, true) . ' (' . self::when($days) . ')'
                    . ($m['status'] === 'report_draft' ? ' · บันทึกรายงานแล้ว รอลงนามและส่ง' : ''),
                [[InnovationService::link((int) $m['id']) . ($m['status'] === 'report_draft' ? '/sign' : '/report'),
                    $m['status'] === 'report_draft' ? 'ลงนามและส่ง' : 'ส่งรายงาน']]);
        }

        // เลยกำหนดก่อน แล้วตามลำดับความเร่งด่วน
        $rank = ['danger' => 0, 'warning' => 1, 'info' => 2, 'success' => 3];
        usort($alerts, static fn (array $a, array $b): int => $rank[$a['tone']] <=> $rank[$b['tone']]);

        return $alerts;
    }

    /**
     * ครูส่งงานของกำหนดนี้แล้วหรือยัง พร้อมปุ่มไปส่ง
     * งานวิจัย phase 1 = มีงานที่ส่งแล้วในภาคเรียน, phase 2 = ส่งฉบับสมบูรณ์แล้ว · สื่อ = มีสื่อที่ส่งแล้ว
     * @return array{0: bool, 1: array{0: string, 1: string}}
     */
    private static function ownStatus(int $userId, array $round, ?int $phase): array
    {
        $db = Database::instance();
        if ($round['kind'] !== 'research') {
            $done = (bool) $db->fetchColumn(
                "SELECT 1 FROM innovation_media WHERE owner_user_id = ? AND academic_year_id = ? AND semester = ?
                   AND deleted_at IS NULL AND status NOT IN ('draft', 'cancelled') LIMIT 1",
                [$userId, (int) $round['academic_year_id'], (int) $round['semester']]
            );

            return [$done, ['/academic/innovation/media/create', 'ส่งสื่อนวัตกรรม']];
        }
        $work = $db->fetch(
            "SELECT id, status, phase FROM research_works WHERE owner_user_id = ? AND academic_year_id = ? AND semester = ?
               AND deleted_at IS NULL AND status NOT IN ('cancelled', 'failed') ORDER BY id DESC LIMIT 1",
            [$userId, (int) $round['academic_year_id'], (int) $round['semester']]
        );
        if ($work === null) {
            return [false, ['/academic/research/works/create', 'ส่งโครงร่างงานวิจัย']];
        }
        $done = $phase === 2 ? (int) $work['phase'] === 2 && $work['status'] !== 'draft' : $work['status'] !== 'draft';

        return [$done, [ResearchService::link((int) $work['id']), $phase === 2 ? 'ส่งฉบับสมบูรณ์' : 'ส่งโครงร่าง']];
    }

    private static function tone(int $days, int $window): string
    {
        return $days < 0 ? 'danger' : ($days <= $window ? 'warning' : 'info');
    }

    private static function when(int $days): string
    {
        return $days < 0 ? 'เลยกำหนด ' . abs($days) . ' วัน' : ($days === 0 ? 'วันนี้' : 'อีก ' . $days . ' วัน');
    }

    /** @param list<array{0: string, 1: string}> $links [path, ข้อความปุ่ม] */
    private static function alert(string $tone, string $icon, string $title, string $text, array $links): array
    {
        return ['tone' => $tone, 'icon' => $icon, 'title' => $title, 'text' => $text, 'links' => $links];
    }
}
