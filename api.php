<?php
require_once __DIR__ . '/boot.php';
/** 留言板 API：前台提交 / 回复，返回最新公开留言列表 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/inc/security.php';

sec_headers(false);
sec_session_start();

function out(array $a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }

// 同源校验：跨站页面/无来源头的脚本不能借访客浏览器刷留言、点赞或触发邮件
if (!sec_request_same_origin()) {
    http_response_code(403);
    out(['ok' => 0, 'msg' => '请求来源校验失败，请从本站页面操作']);
}
privacy_prune_maybe();

// 请求体上限：正常留言远小于这个值，超了直接拒，挡住刷接口的
$rawIn = (string)file_get_contents('php://input');
if (strlen($rawIn) > 8192) out(['ok' => 0, 'msg' => '请求内容过大']);
$in = json_decode($rawIn, true);
if (!is_array($in)) out(['ok' => 0, 'msg' => '请求格式错误']);

// 点赞：独立限流，不占留言配额；内容必须真实存在，避免刷不存在的条目
if ((string)($in['action'] ?? '') === 'like') {
    $lim = sec_rate_hit('like', sec_client_ip(), 60, 60);
    if (!$lim['ok']) out(['ok' => false, 'msg' => '点太快了，歇一会儿再点']);
    $dayLim = sec_rate_hit('like_ip_day', sec_client_ip(), 300, 86400);
    if (!$dayLim['ok']) out(['ok' => false, 'msg' => '今天点得有点多，明天再来']);
    require_once __DIR__ . '/inc/likes.php';
    $type = (string)($in['type'] ?? '');
    $id = (string)($in['id'] ?? '');
    $visitor = preg_replace('/[^a-f0-9]/', '', strtolower((string)($in['visitor'] ?? '')));
    if (strlen($visitor) < 16 || strlen($visitor) > 64) out(['ok' => false, 'msg' => '访客标识无效']);
    if (!in_array($type, likes_types(), true)) out(['ok' => false, 'msg' => '类型无效']);
    $exists = false;
    foreach ((array)(load_data()[$type] ?? []) as $item) {
        if ((string)($item['id'] ?? '') === $id) { $exists = true; break; }
    }
    if (!$exists) out(['ok' => false, 'msg' => '内容不存在']);
    $res = like_toggle($type, $id, substr($visitor, 0, 32));
    out(['ok' => (bool)$res['ok'], 'count' => (int)$res['count'], 'liked' => (bool)$res['liked']]);
}

$act = (string)($in['action'] ?? '');
if ($act === 'check_identity') {
    // 身份探测单独限流，不占留言配额（打字输 QQ 会触发多次探测）；
    // 超限时直接要求填口令（宁可多显示口令框，也不误拒特权用户）
    $idLimit = sec_rate_hit('gb_identity', sec_client_ip(), 20, 60);
    if (!$idLimit['ok']) out(['ok' => 1, 'required' => true]);
    $qq = (string)($in['qq'] ?? '');
    $required = preg_match('/^[0-9]{5,12}$/', $qq) && is_priv_qq(load_data(), $qq);
    out(['ok' => 1, 'required' => (bool)$required]);
}

// 全局限流：同一 IP 每分钟最多 30 次留言提交接口调用
$global = sec_rate_hit('gb_api', sec_client_ip(), 30, 60);
if (!$global['ok']) out(['ok' => 0, 'msg' => '操作太频繁了，请过一会儿再试']);

$last = (int)($_SESSION['gb_last'] ?? 0);
if (time() - $last < GB_COOLDOWN) out(['ok' => 0, 'msg' => '提交太频繁，请稍等几秒再试']);

$data = load_data();

if ($act === 'add_msg' || $act === 'add_reply') {
    $qq    = (string)($in['qq'] ?? '');
    $pass  = (string)($in['pass'] ?? '');
    $email = trim((string)($in['email'] ?? ''));
    $text  = clean_text((string)($in['text'] ?? ''), 200);

    if (!preg_match('/^[0-9]{5,12}$/', $qq))        out(['ok' => 0, 'msg' => 'QQ 号需为 5-12 位数字']);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) out(['ok' => 0, 'msg' => '邮箱格式不正确']);
    if ($text === '')                               out(['ok' => 0, 'msg' => '内容不能为空']);

    // 反垃圾：蜜罐 + 提交耗时 + 关键词 / 链接 / 重复率 / 灌水频率
    $hp = spam_honeypot_reject($in);
    if ($hp !== '') {
        spam_log_block('honeypot', mb_substr($text, 0, 60, 'UTF-8'));
        out(['ok' => 0, 'msg' => $hp]);
    }
    $spam = spam_check($text, $data, ['ip' => sec_client_ip(), 'max_per_10min' => 5]);
    if (!$spam['ok']) {
        spam_log_block('content', mb_substr($text, 0, 60, 'UTF-8'));
        out(['ok' => 0, 'msg' => $spam['reason']]);
    }
    // 身份标签：QQ 与口令同时匹配才授予（dev=内置开发者身份，哈希未填时不生效 / master=站长）
    $role = auth_role($data, $qq, $pass);

    // 特权 QQ（站长/开发者）发言必须校验通过，口令为空或错误一律拒绝（防顶号冒充）
    if ($role === '' && is_priv_qq($data, $qq)) {
        out(['ok' => 0, 'msg' => '身份口令校验未通过，该 QQ 发言必须填写正确口令']);
    }

    // 提交计数（用于同一 IP 短时间灌水判定）：校验都通过后才计，
    // 填错口令/邮箱等失败尝试不算灌水，避免越试越被锁
    sec_rate_hit('gb_post', sec_client_ip(), 1000, 600);

    // 锁内读-改-写：并发留言互不覆盖；回复目标在锁内再确认一次
    $replyNotification = null;
    $savedData = null;
    $saveError = '';
    try {
        $savedData = update_data(static function (array $data) use ($act, $in, $qq, $email, $text, $role, &$replyNotification, &$saveError) {
            if ($act === 'add_msg') {
                $message = [
                    'id' => nid(), 'qq' => $qq, 'email' => $email,
                    'text' => $text, 'time' => now_str(), 'role' => $role, 'replies' => [],
                ];
                array_unshift($data['messages'], set_guestbook_role($message, $role));
                return [$data, $data];
            }
            $mid = (string)($in['id'] ?? '');
            foreach ($data['messages'] as $k => $m) {
                if (($m['id'] ?? '') === $mid) {
                    $replyNotification = [
                        'to' => (string)($m['email'] ?? ''),
                        'original' => (string)($m['text'] ?? ''),
                        'reply' => $text,
                    ];
                    if (!isset($data['messages'][$k]['replies']) || !is_array($data['messages'][$k]['replies'])) {
                        $data['messages'][$k]['replies'] = [];
                    }
                    $reply = [
                        'id' => nid(), 'qq' => $qq, 'email' => $email,
                        'text' => $text, 'time' => now_str(), 'role' => $role,
                    ];
                    $data['messages'][$k]['replies'][] = set_guestbook_role($reply, $role);
                    return [$data, $data];
                }
            }
            $saveError = '留言不存在或已被删除';
            return [null, null];
        });
    } catch (Throwable $e) {
        error_log('[dsjie] guestbook save failed: ' . $e->getMessage());
        out(['ok' => 0, 'msg' => '服务器保存失败']);
    }
    if ($saveError !== '') out(['ok' => 0, 'msg' => $saveError]);
    if (is_array($savedData)) $data = $savedData;

    // 邮件通知限流：全局 + 收件人级，防止被用来轰炸邮箱/消耗 SMTP 配额
    $mailAllowed = static function (string $to): bool {
        $global = sec_rate_hit('mail_notify_global', 'all', 30, 3600);
        if (!$global['ok']) return false;
        $per = sec_rate_hit('mail_notify_to', hash('sha256', strtolower($to)), 5, 3600);
        return $per['ok'];
    };
    if ($act === 'add_msg') {
        $notifyTo = trim((string)(identity_config()['mail_notify_to'] ?? ''));
        $mailOn = (string)($data['site']['mail_on_message'] ?? '1') === '1';
        if ($notifyTo !== '' && $mailOn && $mailAllowed($notifyTo)) {
            $subject = '新留言通知';
            $body = "网站收到一条新留言。\n\nQQ：{$qq}\n邮箱：{$email}\n时间：" . now_str() . "\n\n留言内容：\n{$text}\n";
            $html = notification_email_html($subject, '访客刚刚在你的网站发表了留言。', [
                '留言内容' => $text,
                '访客邮箱' => $email,
                'QQ' => $qq,
                '时间' => now_str(),
            ]);
            send_notification_email($notifyTo, $subject, $body, $html);
        }
    } elseif (is_array($replyNotification)) {
        // 给原留言者：mail_to_visitor 开关
        $visitorMailed = false;
        if (filter_var($replyNotification['to'], FILTER_VALIDATE_EMAIL)
            && (string)($data['site']['mail_to_visitor'] ?? '1') === '1'
            && $mailAllowed($replyNotification['to'])) {
            $subject = '你的留言收到新回复';
            $body = "你的留言收到了新回复。\n\n原留言：\n" . $replyNotification['original'] . "\n\n回复内容：\n" . $replyNotification['reply'] . "\n";
            $html = notification_email_html($subject, '有人回复了你在网站上的留言。', [
                '原留言' => $replyNotification['original'],
                '回复内容' => $replyNotification['reply'],
            ]);
            $visitorMailed = send_notification_email($replyNotification['to'], $subject, $body, $html);
            if (!$visitorMailed) {
                error_log('Guestbook reply notification could not be sent.');
            }
        }
        // 给站长：mail_on_reply 开关。站长/开发者自己回复不发；
        // 与原留言者是同一邮箱且刚发过通知时不重复发。
        $notifyTo = trim((string)(identity_config()['mail_notify_to'] ?? ''));
        $mailOnReply = (string)($data['site']['mail_on_reply'] ?? '1') === '1';
        if ($notifyTo !== '' && $mailOnReply && $role === ''
            && !($visitorMailed && strcasecmp($notifyTo, $replyNotification['to']) === 0)
            && strcasecmp($notifyTo, $email) !== 0
            && $mailAllowed($notifyTo)) {
            $subject = '留言收到新回复';
            $body = "网站留言收到一条新回复。\n\n原留言：\n" . $replyNotification['original']
                . "\n\n回复内容：\n" . $replyNotification['reply']
                . "\n\n回复者 QQ：{$qq}\n回复者邮箱：{$email}\n时间：" . now_str() . "\n";
            $html = notification_email_html($subject, '访客刚刚回复了网站上的一条留言。', [
                '原留言' => $replyNotification['original'],
                '回复内容' => $replyNotification['reply'],
                '回复者邮箱' => $email,
                'QQ' => $qq,
                '时间' => now_str(),
            ]);
            if (!send_notification_email($notifyTo, $subject, $body, $html)) {
                error_log('Guestbook reply owner notification could not be sent.');
            }
        }
    }
    $_SESSION['gb_last'] = time();
    out(['ok' => 1, 'messages' => public_messages($data)]);
}

out(['ok' => 0, 'msg' => '未知操作']);
