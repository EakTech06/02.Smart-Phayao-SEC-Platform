<?php

declare(strict_types=1);

namespace Modules\CoreAdmin\Controllers;

use Core\Audit;
use Core\Auth;
use Core\Controller;
use Core\ErrorHandler;
use Core\Response;
use Core\Session;
use Modules\CoreAdmin\Services\NotificationService;
use Modules\CoreAdmin\Services\TelegramException;
use Modules\CoreAdmin\Services\TelegramService;

/** เชื่อมบัญชี Telegram จากหน้าโปรไฟล์, Webhook ของ Bot และการตั้งค่าของผู้ดูแลระบบ */
final class TelegramController extends Controller
{
    private const BACK = '/profile#telegram';

    // ---------------------------------------------------------------- ผู้ใช้ (หน้าโปรไฟล์)

    /** ขอลิงก์เชื่อมใหม่ (ใช้ได้ครั้งเดียวภายใน 15 นาที) แสดงในแท็บ Telegram */
    public function link(): Response
    {
        try {
            $link = TelegramService::createLinkCode((int) Auth::id());
            Session::flash('telegram_link', $link);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
        }

        return $this->redirect(self::BACK);
    }

    /** ตรวจว่าเชื่อมสำเร็จหรือยัง (ถ้าไม่ได้ตั้ง Webhook ระบบดึงข้อความจาก Bot ตอนนี้) */
    public function check(): Response
    {
        $userId = (int) Auth::id();
        if (TelegramService::link($userId) === null) {
            try {
                TelegramService::poll();
            } catch (TelegramException $e) {
                // ตั้ง Webhook ไว้แล้ว Telegram ไม่ให้ getUpdates (409) = ข้อความเข้ามาทาง Webhook เอง
                if (!str_contains($e->getMessage(), '409')) {
                    Session::flash('error', 'ตรวจสอบกับ Telegram ไม่สำเร็จ: ' . $e->getMessage());

                    return $this->redirect(self::BACK);
                }
            }
        }
        if (TelegramService::link($userId) !== null) {
            Session::flash('success', 'เชื่อมบัญชี Telegram เรียบร้อยแล้ว');
        } else {
            Session::flash('warning', 'ยังไม่พบการเชื่อม: เปิดลิงก์ใน Telegram แล้วกด "เริ่ม" (Start) ก่อน จากนั้นกดตรวจสอบอีกครั้ง');
        }

        return $this->redirect(self::BACK);
    }

    public function update(): Response
    {
        $userId = (int) Auth::id();
        if (TelegramService::link($userId) !== null) {
            $on = (string) $this->request->input('enabled', '0') === '1';
            TelegramService::setEnabled($userId, $on);
            Session::flash('success', $on ? 'เปิดรับการแจ้งเตือนทาง Telegram แล้ว' : 'ปิดรับการแจ้งเตือนทาง Telegram แล้ว');
        }

        return $this->redirect(self::BACK);
    }

    /** ส่งข้อความทดสอบถึงตนเอง */
    public function test(): Response
    {
        $userId = (int) Auth::id();
        $link = TelegramService::link($userId);
        if ($link === null) {
            return $this->redirect(self::BACK);
        }
        try {
            TelegramService::sendNow((int) $link['chat_id'], TelegramService::format('ทดสอบการแจ้งเตือน', 'ถ้าเห็นข้อความนี้ แสดงว่าการแจ้งเตือนทาง Telegram ใช้งานได้', '/notifications'));
            Session::flash('success', 'ส่งข้อความทดสอบแล้ว ตรวจดูในแชตกับ Bot');
        } catch (TelegramException $e) {
            Session::flash('error', 'ส่งไม่สำเร็จ: ' . $e->getMessage());
        }

        return $this->redirect(self::BACK);
    }

    public function destroy(): Response
    {
        if (TelegramService::unlink((int) Auth::id())) {
            Session::flash('success', 'ยกเลิกการเชื่อม Telegram แล้ว');
        }

        return $this->redirect(self::BACK);
    }

    // ---------------------------------------------------------------- Webhook (Telegram เรียกเข้ามา)

    public function webhook(): Response
    {
        $secret = (string) ($this->request->header('X-Telegram-Bot-Api-Secret-Token') ?? '');
        if (!TelegramService::isConfigured() || $secret === '' || !hash_equals(TelegramService::webhookSecret(), $secret)) {
            return new Response('', 403);
        }
        try {
            TelegramService::handleUpdate($this->request->all());
        } catch (\Throwable $e) {
            ErrorHandler::log($e); // ตอบ 200 เสมอ ไม่ให้ Telegram ส่งข้อความเดิมซ้ำไม่รู้จบ
        }

        return Response::json(['ok' => true]);
    }

    // ---------------------------------------------------------------- ผู้ดูแลระบบ (หน้าตั้งค่าระบบ)

    public function adminTest(): Response
    {
        $this->authorize('core.settings.manage');
        try {
            $s = TelegramService::status();
            $hook = (string) ($s['webhook']['url'] ?? '');
            $err = (string) ($s['webhook']['last_error_message'] ?? '');
            Session::flash('success', sprintf(
                'เชื่อมต่อ Telegram สำเร็จ — Bot: @%s · รับข้อความ: %s%s · ค้างในคิว: %d',
                (string) ($s['bot']['username'] ?? '-'),
                $hook !== '' ? 'Webhook' : 'ดึงข้อความเอง (ไม่ได้ตั้ง Webhook)',
                $err !== '' ? ' (ข้อผิดพลาดล่าสุด: ' . $err . ')' : '',
                (int) ($s['webhook']['pending_update_count'] ?? 0)
            ));
            if (strcasecmp((string) ($s['bot']['username'] ?? ''), TelegramService::botUsername()) !== 0) {
                Session::flash('warning', 'ชื่อ Bot ใน config (telegram.bot_username) ไม่ตรงกับ token: ลิงก์เชื่อมบัญชีจะเปิด Bot ผิดตัว');
            }
        } catch (TelegramException $e) {
            Session::flash('error', 'เชื่อมต่อ Telegram ไม่สำเร็จ: ' . $e->getMessage());
        }

        return $this->redirect('/settings');
    }

    public function adminWebhook(): Response
    {
        $this->authorize('core.settings.manage');
        try {
            if ($this->request->method() === 'DELETE') {
                TelegramService::deleteWebhook();
                Session::flash('success', 'ยกเลิก Webhook แล้ว ระบบจะดึงข้อความจาก Bot เอง');
            } else {
                $url = NotificationService::absoluteUrl('/telegram/webhook');
                TelegramService::setWebhook($url);
                Session::flash('success', 'ตั้ง Webhook แล้ว: ' . $url);
            }
            Audit::log('settings.telegram_webhook', 'core', 'setting', 'telegram', null, ['action' => $this->request->method()]);
        } catch (TelegramException $e) {
            Session::flash('error', 'ตั้งค่า Webhook ไม่สำเร็จ: ' . $e->getMessage());
        }

        return $this->redirect('/settings');
    }
}
