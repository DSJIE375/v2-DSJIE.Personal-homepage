<?php
/* ---------- 设置视图（站点 / 关于） ---------- */
function view_settings(string $sec, array $defs, array $data): void {
    $cur = $data[$sec] ?? [];
    if ($sec === 'site') {
        $identity = identity_config();
        foreach (['master_qq', 'master_pwd', 'mail_notify_to', 'mail_from', 'smtp_host', 'smtp_port', 'smtp_secure', 'smtp_username'] as $key) {
            $cur[$key] = (string)($identity[$key] ?? '');
        }
        $cur['smtp_password'] = '';
    }
    echo '<div class="panel"><div class="ptop"><h2>' . e($defs['label']) . '</h2></div>'
       . '<form method="post" class="fbox" enctype="multipart/form-data">'
       . '<input type="hidden" name="do" value="save_settings"><input type="hidden" name="p" value="' . e($sec) . '">';
    foreach ($defs['fields'] as $f) field_input($f, (string)($cur[$f['key']] ?? ''));
    if ($sec === 'site') {
        echo '<h3 class="sub">社交链接（条目与站点一致、底部多 3 个空位可直接新增；名称即显示文字，图标按名称自动匹配）</h3>';        for ($i = 0; $i < count($cur['socials'] ?? []) + 3; $i++) {
            $lb = (string)($cur['socials'][$i]['label'] ?? '');
            $ur = (string)($cur['socials'][$i]['url'] ?? '');
            echo '<div class="srow"><span class="sh" title="按住拖拽调整顺序">≡</span><input class="sname" name="social_label[' . $i . ']" placeholder="名称（输名字显示对应图标）" value="' . e($lb) . '">'
               . '<input name="social_url[' . $i . ']" placeholder="链接（空=显示 #）" value="' . e($ur) . '"></div>';
        }
    }
    echo '<div class="fbtns"><button class="btn">保 存</button></div></form>';
    if ($sec === 'site') {
        require_once __DIR__ . '/../inc/social_icons.php';
        echo '<script>window.SIM=' . json_encode(social_icon_map(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . ';window.SIFB=' . json_encode(social_icon_fallback(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . ';</script><script src="sicon.js"></script>';
        $mailStatus = smtp_notification_status();
        echo '<p class="hint mail-status">' . ($mailStatus === '' ? 'SMTP 配置已就绪。' : 'SMTP 暂不可用：' . e($mailStatus)) . '</p>';
        // 2.8.2：后台入口不再是独立模块，收进站点设置（站长改地址时都在「设置」里想，不用翻导航）
        view_admin_access_block();
    }
    echo '</div>';
    color_js();   // 站点/关于设置页：色盘与色值框联动脚本
}

/* ---------- 留言管理 ---------- */
function view_messages(array $rows): void {
    $blocked = spam_read_log(15);
    $custom = spam_custom_words();
    $todayBlocked = 0;
    $today = date('Y-m-d');
    foreach ($blocked as $b) {
        if (strpos((string)($b['t'] ?? ''), $today) === 0) $todayBlocked++;
    }

    echo '<style>
.guard{background:var(--tint);border:1px solid var(--border);border-radius:16px;padding:14px 16px;margin-bottom:16px;}
.guard h3{font-size:13.5px;color:var(--t1);margin:0 0 8px;display:flex;align-items:center;gap:8px;flex-wrap:wrap;}
.guard h3 span{font-size:11.5px;color:var(--t3);font-weight:400;}
.guard .stats{display:flex;gap:18px;flex-wrap:wrap;font-size:12.5px;color:var(--t2);margin-bottom:10px;}
.guard .stats b{color:var(--t1);font-size:15px;}
.guard textarea{width:100%;min-height:70px;border:1px solid var(--border);border-radius:10px;background:var(--card);color:var(--t1);font-size:13px;padding:9px 11px;outline:none;line-height:1.7;}
.guard textarea:focus{border-color:var(--t1);}
.guard .row{display:flex;gap:9px;align-items:center;flex-wrap:wrap;margin-top:9px;}
.guard .log{font-size:11.5px;color:var(--t3);line-height:1.7;margin-top:8px;max-height:110px;overflow:auto;}
.guard .log code{font-family:ui-monospace,Consolas,monospace;color:var(--t2);}
</style>';

    echo '<div class="panel"><div class="ptop"><h2>留言板 <span class="num">' . count($rows) . ' 条</span></h2></div>';

    echo '<div class="guard"><h3>垃圾留言与恶意请求防护 <span>关键词 / 链接密度 / 重复率 / 灌水频率 / 蜜罐校验</span></h3>'
        . '<div class="stats"><span>今日拦截 <b>' . $todayBlocked . '</b> 条</span>'
        . '<span>最近拦截记录 <b>' . count($blocked) . '</b> 条</span>'
        . '<span>自定义垃圾词 <b>' . count($custom) . '</b> 个</span>'
        . '<span>同一 IP 上限 <b>5</b> 条 / 10 分钟</span></div>'
        . '<form method="post"><input type="hidden" name="do" value="save_spamwords"><input type="hidden" name="p" value="messages">'
        . '<textarea name="spamwords" placeholder="每行一个词，命中即拦截。例如：&#10;加我微信&#10;低价代充&#10;兼职日结">' . e(implode("\n", $custom)) . '</textarea>'
        . '<div class="row"><button class="mini" type="submit">保存垃圾词</button><span class="hint">留空保存 = 清空自定义词，仅用内置词库</span></div>'
        . '</form>';
    if ($blocked) {
        echo '<div class="log">';
        foreach (array_slice($blocked, 0, 8) as $b) {
            echo '<div><code>' . e((string)($b['t'] ?? '')) . '</code> · ' . e((string)($b['ip'] ?? '')) . ' · '
                . e((string)($b['k'] === 'honeypot' ? '蜜罐' : '内容')) . ' · ' . e((string)($b['d'] ?? '')) . '</div>';
        }
        echo '</div>';
    }
    echo '</div>';

    if (!$rows) echo ui_empty_block('还没有留言', '访客留言后会出现在这里，垃圾内容会被自动拦截。', 'empty');
    foreach ($rows as $m) {
        echo '<div class="msgbox"><div class="mhead"><b>' . e($m['qq'] ?? '') . '</b><span class="mmail">' . e($m['email'] ?? '') . '</span><span>' . e($m['time'] ?? '') . '</span>'
           . '<form method="post" class="delf" onsubmit="return confirm(\'删除这条留言？\')">'
           . '<input type="hidden" name="do" value="delete_msg"><input type="hidden" name="p" value="messages">'
           . '<input type="hidden" name="id" value="' . e($m['id'] ?? '') . '"><button class="mini danger">删除留言</button></form></div>'
           . '<p class="mtext">' . e($m['text'] ?? '') . '</p>';
        foreach (($m['replies'] ?? []) as $r) {
            echo '<div class="mrep"><b>' . e($r['qq'] ?? '') . '</b><span>' . e($r['time'] ?? '') . '</span>　' . e($r['text'] ?? '')
               . '<form method="post" class="delf" onsubmit="return confirm(\'删除这条回复？\')">'
               . '<input type="hidden" name="do" value="delete_reply"><input type="hidden" name="p" value="messages">'
               . '<input type="hidden" name="msg_id" value="' . e($m['id'] ?? '') . '"><input type="hidden" name="rid" value="' . e($r['id'] ?? '') . '">'
               . '<button class="mini danger">删</button></form></div>';
        }
        echo '<form method="post" class="reps"><input type="hidden" name="do" value="save_reply">'
           . '<input type="hidden" name="p" value="messages"><input type="hidden" name="msg_id" value="' . e($m['id'] ?? '') . '">'
           . '<textarea name="reply" rows="2" maxlength="200" placeholder="以站长身份回复…"></textarea><button class="btn">回复</button></form></div>';
    }
    echo '</div>';
}

/* ---------- 账号 ---------- */
function view_account(array $c): void {
    echo '<div class="panel"><div class="ptop"><h2>账号安全</h2></div><form method="post" class="fbox narrow">'
       . '<input type="hidden" name="do" value="save_account"><input type="hidden" name="p" value="account">'
       . '<label class="fld"><span>用户名</span><input name="user" value="' . e($c['user']) . '" required></label>'
       . '<label class="fld"><span>新密码（留空 = 不修改）</span><input name="pass1" type="password" autocomplete="new-password"></label>'
       . '<label class="fld"><span>确认新密码</span><input name="pass2" type="password" autocomplete="new-password"></label>'
       . '<div class="fbtns"><button class="btn">保存账号</button></div></form>'
       . '<p class="hint">修改后立即生效；忘记密码可删除 data/admin.json 后用 config.php 中的默认账号登录。</p></div>';
}

require __DIR__ . '/_a4.php';
require __DIR__ . '/_a6.php';
require __DIR__ . '/_a5.php';
require __DIR__ . '/_a3b.php';