<?php

declare(strict_types=1);

namespace Modules\Academic\Services;

use Core\Database;
use Modules\CoreAdmin\Services\NotificationService;

/**
 * แจ้งเตือนกำหนดส่งตามรอบการส่ง (งานวิจัย / คู่มือสื่อนวัตกรรม) และกำหนดส่งรายงานการใช้สื่อรายชิ้น
 * - งานวิจัยมี 2 กำหนด: ส่งโครงร่าง (outline_due_on, alert_key ขึ้นต้น o_) และส่งฉบับสมบูรณ์ (due_on)
 * - ใกล้ครบกำหนด (ค่าเริ่มต้น 7 / 3 / 1 วัน ตั้งได้ที่ research.remind_days): แจ้งครู (ผู้มีสิทธิ์ส่งงาน) ที่ยังไม่ได้ส่งงานในปีการศึกษา/ภาคเรียนนั้น
 * - เลยกำหนด: แจ้งครูที่ยังไม่ส่ง และแจ้งผู้ตรวจเป็นจำนวนสรุป
 * แต่ละระดับแจ้งครั้งเดียวต่อรอบ (research_round_alerts) ถ้าระบบไม่ได้ตรวจในวันนั้นพอดี จะแจ้งระดับที่ใกล้ที่สุดแทน
 * - สื่อที่อยู่ระหว่างใช้: ถึงวันสิ้นสุดการใช้สื่อตามแผน (เตือนส่งรายงาน) / ใกล้ครบกำหนดส่งรายงาน (วันเดียวกับข้างต้น) → ครูเจ้าของ
 *   เลยกำหนดส่งรายงาน → ครูเจ้าของ + ผู้ตรวจ (innovation_alerts กันแจ้งซ้ำ)
 */
final class ResearchReminderService
{
    private const CHECKED_KEY = 'academic.research_checked_on';

    /** ตรวจวันละครั้ง (เรียกจากแดชบอร์ด) — ล้มเหลวได้โดยไม่กระทบหน้าที่เรียก */
    public static function runDaily(): ?int
    {
        $today = date('Y-m-d');
        try {
            $db = Database::instance();
            $db->query(
                "INSERT IGNORE INTO settings (setting_group, setting_key, setting_value, value_type, description)
                 VALUES ('academic', ?, NULL, 'string', 'วันที่ตรวจแจ้งเตือนกำหนดส่งงานวิจัยครั้งล่าสุด (ระบบบันทึกเอง)')",
                [self::CHECKED_KEY]
            );
            $claimed = $db->query(
                'UPDATE settings SET setting_value = ? WHERE setting_key = ? AND (setting_value IS NULL OR setting_value <> ?)',
                [$today, self::CHECKED_KEY, $today]
            )->rowCount() === 1;

            return $claimed ? self::run() : null;
        } catch (\Throwable $e) {
            error_log('research reminder failed: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * กำหนดส่งของรอบ: งานวิจัย = โครงร่าง (ถ้ากำหนด) + ฉบับสมบูรณ์, สื่อนวัตกรรม = คู่มือ
     * @return list<array{prefix: string, phase: int|null, due: string, days_left: int, what: string}>
     */
    public static function milestones(array $round, string $today): array
    {
        $days = static fn (string $due): int => (int) (new \DateTimeImmutable($today))->diff(new \DateTimeImmutable($due))->format('%r%a');
        if ($round['kind'] !== 'research') {
            return [['prefix' => '', 'phase' => null, 'due' => (string) $round['due_on'], 'days_left' => $days((string) $round['due_on']), 'what' => 'คู่มือการใช้สื่อนวัตกรรม']];
        }
        $list = [];
        if (!empty($round['outline_due_on'])) {
            $list[] = ['prefix' => 'o_', 'phase' => 1, 'due' => (string) $round['outline_due_on'], 'days_left' => $days((string) $round['outline_due_on']), 'what' => 'โครงร่างงานวิจัย'];
        }
        $list[] = ['prefix' => '', 'phase' => 2, 'due' => (string) $round['due_on'], 'days_left' => $days((string) $round['due_on']), 'what' => 'งานวิจัยฉบับสมบูรณ์'];

        return $list;
    }

    /** @return int จำนวนการแจ้งเตือนที่ส่ง */
    public static function run(?string $today = null): int
    {
        $today ??= date('Y-m-d');
        $db = Database::instance();
        $window = max(ResearchLookup::remindDays());
        $rounds = $db->fetchAll(
            "SELECT r.* FROM research_rounds r
             WHERE r.is_active = 1 AND (r.opens_on IS NULL OR r.opens_on <= ?)
               AND (DATEDIFF(r.due_on, ?) <= ? OR (r.outline_due_on IS NOT NULL AND DATEDIFF(r.outline_due_on, ?) <= ?))",
            [$today, $today, $window, $today, $window]
        );
        $sent = 0;
        foreach ($rounds as $round) {
            foreach (self::milestones($round, $today) as $m) {
                $level = self::alertKey($m['days_left']);
                if ($level === null) {
                    continue;
                }
                $pending = self::pendingUsers($round, $m['phase']);
                // จองระดับนี้แบบอะตอมมิก (กันแจ้งซ้ำเมื่อรันพร้อมกัน)
                $claimed = $db->query(
                    'INSERT IGNORE INTO research_round_alerts (round_id, alert_key, recipients) VALUES (?, ?, ?)',
                    [(int) $round['id'], $m['prefix'] . $level, count($pending)]
                )->rowCount() === 1;
                if (!$claimed || $pending === []) {
                    continue;
                }
                $sent += self::notifyMilestone($round, $m, $level, $pending);
            }
        }

        return $sent + self::runMediaReports($today);
    }

    private static function notifyMilestone(array $round, array $m, string $level, array $pending): int
    {
        $due = thai_date($m['due'], false, true);
        $what = $m['what'];
        $isResearch = $round['kind'] === 'research';
        // ยังไม่มีงานในภาคเรียน = ส่งงานใหม่ / มีโครงร่างแล้ว = ไปที่งานของฉัน
        $link = !$isResearch ? '/academic/innovation/media/create' : ($m['phase'] === 1 ? '/academic/research/works/create' : '/academic/research/works?view=mine');
        $sent = 0;
        if ($level === 'overdue') {
            $sent += NotificationService::notify($pending, ResearchLookup::NOTIFY_TYPE,
                "เลยกำหนดส่ง{$what}: " . $round['title'], "ครบกำหนดส่งเมื่อ {$due} และยังไม่มี{$what}ของคุณในรอบนี้", $link, true);
            $sent += NotificationService::notify(NotificationService::usersWithPermission(ResearchLookup::PERM_REVIEW), ResearchLookup::NOTIFY_TYPE,
                "เลยกำหนดส่ง{$what}: " . $round['title'], 'ครูที่ยังไม่ส่ง ' . count($pending) . " คน (ครบกำหนด {$due})",
                ($isResearch ? '/academic/research/works' : '/academic/innovation/media') . '?year_id=' . (int) $round['academic_year_id'] . '&semester=' . (int) $round['semester']);
        } else {
            $days = $m['days_left'];
            $when = $days <= 0 ? 'วันนี้' : "อีก {$days} วัน";
            $sent += NotificationService::notify($pending, ResearchLookup::NOTIFY_TYPE,
                "ใกล้ครบกำหนดส่ง{$what} ({$when}): " . $round['title'], "ครบกำหนดส่ง {$due}", $link, true);
        }

        return $sent;
    }

    /** แจ้งเตือนส่งรายงานการใช้สื่อของสื่อที่อยู่ระหว่างใช้ (ครูเจ้าของ; เลยกำหนดแจ้งผู้ตรวจด้วย) */
    public static function runMediaReports(?string $today = null): int
    {
        $today ??= date('Y-m-d');
        $db = Database::instance();
        $rows = $db->fetchAll(
            "SELECT id, owner_user_id, title, plan_end, report_due_on, DATEDIFF(report_due_on, ?) AS days_left FROM innovation_media
             WHERE status = 'in_use' AND deleted_at IS NULL AND report_due_on IS NOT NULL AND (plan_end <= ? OR DATEDIFF(report_due_on, ?) <= ?)",
            [$today, $today, $today, max(ResearchLookup::remindDays())]
        );
        $claim = static fn (int $id, string $key): bool => $db->query(
            'INSERT IGNORE INTO innovation_alerts (media_id, alert_key) VALUES (?, ?)', [$id, $key]
        )->rowCount() === 1;
        $sent = 0;
        foreach ($rows as $m) {
            $id = (int) $m['id'];
            $owner = [(int) $m['owner_user_id']];
            $link = InnovationService::link($id);
            $title = mb_substr((string) $m['title'], 0, 120);
            $due = thai_date((string) $m['report_due_on'], false, true);
            if ($m['plan_end'] <= $today && $claim($id, 'plan_end')) {
                $sent += NotificationService::notify($owner, ResearchLookup::NOTIFY_TYPE, 'ถึงวันสิ้นสุดการใช้สื่อตามแผน กรุณาส่งรายงานการใช้สื่อ: ' . $title,
                    "ส่งรายงานภายใน {$due}", $link, true);
            }
            $key = self::alertKey((int) $m['days_left']);
            if ($key === null || !$claim($id, $key)) {
                continue;
            }
            if ($key === 'overdue') {
                $sent += NotificationService::notify($owner, ResearchLookup::NOTIFY_TYPE, 'เลยกำหนดส่งรายงานการใช้สื่อนวัตกรรม: ' . $title,
                    "ครบกำหนดส่งเมื่อ {$due}", $link, true);
                $sent += NotificationService::notify(NotificationService::usersWithPermission(ResearchLookup::PERM_REVIEW), ResearchLookup::NOTIFY_TYPE,
                    'เลยกำหนดส่งรายงานการใช้สื่อนวัตกรรม: ' . $title, "ครบกำหนดส่งเมื่อ {$due}", $link);
            } else {
                $days = (int) $m['days_left'];
                $sent += NotificationService::notify($owner, ResearchLookup::NOTIFY_TYPE,
                    'ใกล้ครบกำหนดส่งรายงานการใช้สื่อ (' . ($days <= 0 ? 'วันนี้' : "อีก {$days} วัน") . '): ' . $title, "ครบกำหนดส่ง {$due}", $link, true);
            }
        }

        return $sent;
    }

    /** ระดับการแจ้งเตือนของจำนวนวันที่เหลือ (null = ยังไม่ถึงเวลาแจ้ง) */
    public static function alertKey(int $daysLeft): ?string
    {
        if ($daysLeft < 0) {
            return 'overdue';
        }
        $levels = ResearchLookup::remindDays();
        sort($levels);
        foreach ($levels as $level) {
            if ($daysLeft <= $level) {
                return 'd' . $level;
            }
        }

        return null;
    }

    /**
     * ผู้มีสิทธิ์ส่งงานที่ยังไม่ส่งในปีการศึกษา/ภาคเรียนของรอบ (ไม่นับร่าง/ยกเลิก)
     * งานวิจัย phase 1 = ยังไม่ส่งโครงร่าง (ไม่มีงานเลย), phase 2 = ยังไม่ส่งฉบับสมบูรณ์ · สื่อนวัตกรรม = ยังไม่มีสื่อ
     * @return list<int>
     */
    public static function pendingUsers(array $round, ?int $phase = null): array
    {
        $submitters = NotificationService::usersWithPermission(ResearchLookup::PERM_SUBMIT);
        if ($submitters === []) {
            return [];
        }
        $isMedia = ($round['kind'] ?? 'research') === 'innovation';
        $table = $isMedia ? 'innovation_media' : 'research_works';
        $phaseSql = !$isMedia && $phase === 2 ? ' AND phase = 2' : '';
        $done = array_map('intval', array_column(Database::instance()->fetchAll(
            "SELECT DISTINCT owner_user_id FROM {$table}
             WHERE academic_year_id = ? AND semester = ? AND deleted_at IS NULL AND status NOT IN ('draft', 'cancelled'){$phaseSql}",
            [(int) $round['academic_year_id'], (int) $round['semester']]
        ), 'owner_user_id'));

        return array_values(array_diff($submitters, $done));
    }
}
