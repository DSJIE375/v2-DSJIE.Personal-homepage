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
// 极端输入：字段传数组/对象直接拒绝，避免 (string) 强转成 "Array" 或警告刷屏
foreach ($in as $k => $v) {
    if ($v !== null && !is_scalar($v)) out(['ok' => 0, 'msg' => '字段「' . $k . '」格式错误']);
}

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

// 留言分页（首页只嵌入第一页，点「查看更多」再来拉）：单独限流，不占提交配额
if ($act === 'list_msgs') {
    $listLimit = sec_rate_hit('gb_list', sec_client_ip(), 60, 60);
    if (!$listLimit['ok']) out(['ok' => 0, 'msg' => '操作太频繁了，请过一会儿再试']);
    $offset = max(0, (int)($in['offset'] ?? 0));
    $limit = max(1, min(50, (int)($in['limit'] ?? 20)));
    $all = array_values(array_filter((array)(load_data()['messages'] ?? []), static function ($m) {
        return is_array($m) && (string)($m['status'] ?? '') !== 'pending';
    }));
    $page = public_messages(['messages' => array_slice($all, $offset, $limit)]);
    out(['ok' => 1, 'messages' => $page, 'total' => count($all), 'offset' => $offset]);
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

    // 身份标签先判定：QQ 与口令同时匹配才授予（dev=内置开发者身份，哈希未填时
    // 不生效 / master=站长），校验沿用 auth_role 的哈希比对，伪造不了。
    $role = auth_role($data, $qq, $pass);

    // 特权 QQ（站长/开发者）发言必须校验通过，口令为空或错误一律拒绝（防顶号冒充）
    if ($role === '' && is_priv_qq($data, $qq)) {
        out(['ok' => 0, 'msg' => '身份口令校验未通过，该 QQ 发言必须填写正确口令']);
    }

    // 反垃圾：蜜罐 + 提交耗时 + 关键词 / 链接 / 重复率 / 灌水频率。
    // 已验证的站长/开发者跳过整套拦截（不然含敏感词、多链接、重复内容或
    // 提交太快/页面开太久都会被自己站的防垃圾挡下）；普通访客逻辑不变。
    $spam = ['ok' => true, 'reason' => '', 'score' => 0, 'score_no_link' => 0, 'links' => 0];
    if ($role === '') {
        $hp = spam_honeypot_reject($in);
        if ($hp !== '') {
            spam_log_block('honeypot', text_truncate($text, 60));
            out(['ok' => 0, 'msg' => $hp]);
        }
        $spam = spam_check($text, $data, ['ip' => sec_client_ip(), 'max_per_10min' => 5, 'qq' => $qq, 'email' => $email]);
        if (!$spam['ok']) {
            spam_log_block('content', text_truncate($text, 60));
            out(['ok' => 0, 'msg' => $spam['reason']]);
        }
    }

    // 待审核判定：带链接（后台开关默认开）或垃圾评分偏高（40-69，>=70 已在上面拦截）
    // 先进审核队列，站长在后台留言页通过后才公开；站长/开发者本人发言免审
    $linkReview = (string)($data['site']['guestbook_link_review'] ?? '1') !== '0';
    $pendingReview = false; $reviewReason = '';
    if ($role === '') {
        if ($linkReview && (int)($spam['links'] ?? 0) > 0) {
            $pendingReview = true; $reviewReason = '带链接';
        } elseif ((int)($spam['score_no_link'] ?? $spam['score'] ?? 0) >= 40) {
            $pendingReview = true; $reviewReason = '垃圾评分 ' . (int)$spam['score'];
        }
    }

    // 提交计数（用于同一 IP 短时间灌水判定）：校验都通过后才计，
    // 填错口令/邮箱等失败尝试不算灌水，避免越试越被锁
    sec_rate_hit('gb_post', sec_client_ip(), 1000, 600);

    // 锁内读-改-写：并发留言互不覆盖；回复目标在锁内再确认一次
    $replyNotification = null;
    $affectedId = '';
    $savedData = null;
    $saveError = '';
    try {
        $savedData = update_data(static function (array $data) use ($act, $in, $qq, $email, $text, $role, $pendingReview, $reviewReason, $spam, &$replyNotification, &$saveError, &$affectedId) {
            if ($act === 'add_msg') {
                $message = [
                    'id' => nid(), 'qq' => $qq, 'email' => $email,
                    'text' => $text, 'time' => now_str(), 'role' => $role, 'replies' => [],
                ];
                if ($pendingReview) {
                    $message['status'] = 'pending';
                    $message['review_reason'] = $reviewReason;
                    $message['spam_score'] = (int)($spam['score'] ?? 0);
                }
                $affectedId = (string)$message['id'];
                array_unshift($data['messages'], set_guestbook_role($message, $role));
                return [$data, $data];
            }
            $mid = (string)($in['id'] ?? '');
            foreach ($data['messages'] as $k => $m) {
                if (($m['id'] ?? '') === $mid) {
                    if ((string)($m['status'] ?? '') === 'pending') {
                        $saveError = '留言不存在或已被删除';
                        return [null, null];
                    }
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
                    if ($pendingReview) {
                        $reply['status'] = 'pending';
                        $reply['review_reason'] = $reviewReason;
                        $reply['spam_score'] = (int)($spam['score'] ?? 0);
                    }
                    $affectedId = $mid;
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

    // 邮件延后发：先把成功结果回给访客，再发通知信。
    // PHP-FPM 下 fastcgi_finish_request 后访客立刻拿到响应，慢 SMTP 不拖提交；
    // 非 FPM 环境则每封信最多等 5 秒（超时上限），也不会卡几十秒。
    $mailJobs = [];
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
            $subject = $pendingReview ? '新留言待审核' : '新留言通知';
            $body = "网站收到一条新留言。" . ($pendingReview ? "（{$reviewReason}，审核通过后公开）" : '') . "\n\nQQ：{$qq}\n邮箱：{$email}\n时间：" . now_str() . "\n\n留言内容：\n{$text}\n";
            $html = notification_email_html($subject, $pendingReview ? '网站收到一条新留言，审核通过后公开。' : '网站收到一条新留言。', [
                '留言内容' => $text,
                '访客邮箱' => $email,
                'QQ' => $qq,
                '时间' => now_str(),
            ]);
            $mailJobs[] = static function () use ($notifyTo, $subject, $body, $html) {
                send_notification_email($notifyTo, $subject, $body, $html, [], 5);
            };
        }
    } elseif (is_array($replyNotification)) {
        // 给原留言者：mail_to_visitor 开关。待审核回复先不发，通过后再发（防借回复给别人塞广告）
        $visitorMailed = false;
        if (!$pendingReview && filter_var($replyNotification['to'], FILTER_VALIDATE_EMAIL)
            && (string)($data['site']['mail_to_visitor'] ?? '1') === '1'
            && $mailAllowed($replyNotification['to'])) {
            $subject = '留言回复通知';
            $body = "您的留言收到一条新回复。\n\n原留言：\n" . $replyNotification['original'] . "\n\n回复内容：\n" . $replyNotification['reply'] . "\n";
            $html = notification_email_html($subject, '您的留言收到一条新回复。', [
                '原留言' => $replyNotification['original'],
                '回复内容' => $replyNotification['reply'],
            ]);
            $mailJobs[] = static function () use ($replyNotification, $subject, $body, $html, &$visitorMailed) {
                $visitorMailed = send_notification_email($replyNotification['to'], $subject, $body, $html, [], 5);
                if (!$visitorMailed) {
                    error_log('Guestbook reply notification could not be sent.');
                }
            };
        }
        // 给站长：mail_on_reply 开关。站长/开发者自己回复不发；
        // 与原留言者是同一邮箱且刚发过通知时不重复发。
        $notifyTo = trim((string)(identity_config()['mail_notify_to'] ?? ''));
        $mailOnReply = (string)($data['site']['mail_on_reply'] ?? '1') === '1';
        if ($notifyTo !== '' && $mailOnReply && $role === ''
            && strcasecmp($notifyTo, $email) !== 0
            && $mailAllowed($notifyTo)) {
            $subject = $pendingReview ? '留言回复待审核' : '留言回复通知';
            $body = "网站留言收到一条新回复。" . ($pendingReview ? "（{$reviewReason}，审核通过后公开）" : '') . "\n\n原留言：\n" . $replyNotification['original']
                . "\n\n回复内容：\n" . $replyNotification['reply']
                . "\n\n回复者 QQ：{$qq}\n回复者邮箱：{$email}\n时间：" . now_str() . "\n";
            $html = notification_email_html($subject, $pendingReview ? '网站留言收到一条新回复，审核通过后公开。' : '网站留言收到一条新回复。', [
                '原留言' => $replyNotification['original'],
                '回复内容' => $replyNotification['reply'],
                '回复者邮箱' => $email,
                'QQ' => $qq,
                '时间' => now_str(),
            ]);
            $mailJobs[] = static function () use ($notifyTo, $subject, $body, $html, $replyNotification, &$visitorMailed) {
                // 与原留言者同一邮箱且刚发过通知就不重复发（运行时判断）
                if ($visitorMailed && strcasecmp($notifyTo, $replyNotification['to']) === 0) return;
                if (!send_notification_email($notifyTo, $subject, $body, $html, [], 5)) {
                    error_log('Guestbook reply owner notification could not be sent.');
                }
            };
        }
    }
    $_SESSION['gb_last'] = time();
    // 只回第一页 + 总数 + 刚动过的那一条，前端合并进已加载列表，不回全量（待审核的不进公开列表/总数）
    $allMsgs = array_values(array_filter((array)($data['messages'] ?? []), static function ($m) {
        return is_array($m) && (string)($m['status'] ?? '') !== 'pending';
    }));
    $one = null;
    foreach ($allMsgs as $m) {
        if ((string)($m['id'] ?? '') === $affectedId) {
            $one = public_messages(['messages' => [$m]])[0] ?? null;
            break;
        }
    }
    echo json_encode(['ok' => 1,
         'pending' => $pendingReview ? 1 : 0,
         'msg' => $pendingReview ? '留言已提交，审核通过后显示' : '',
         'messages' => public_messages(['messages' => array_slice($allMsgs, 0, 20)]),
         'total' => count($allMsgs),
         'message' => $pendingReview ? null : $one], JSON_UNESCAPED_UNICODE);
    // 响应先送出（关 session 锁 + FPM 提前结束请求），邮件在后台慢慢发
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    foreach ($mailJobs as $job) {
        try { $job(); } catch (Throwable $e) { error_log('[dsjie] guestbook mail failed: ' . $e->getMessage()); }
    }
    exit;
}

out(['ok' => 0, 'msg' => '未知操作']);
