<?php
/* ---------- 设置视图（站点 / 关于）：分组折叠高级项，说明说人话 ---------- */
function view_settings(string $sec, array $defs, array $data): void {
    $cur = $data[$sec] ?? [];
    // 老站缺字段时表单按统一默认值显示（与前台一致），保存不会顺手改设置
    if ($sec === 'site') $cur = site_with_defaults((array)$cur);
    if ($sec === 'site') {
        $identity = identity_config();
        foreach (['master_qq', 'master_pwd', 'mail_notify_to', 'mail_from', 'smtp_host', 'smtp_port', 'smtp_secure', 'smtp_username'] as $key) {
            $cur[$key] = (string)($identity[$key] ?? '');
        }
        $cur['smtp_password'] = '';
    }
    $appHidden = $sec === 'site' && admin_module_hidden($data, 'app');
    echo '<div class="panel"><div class="ptop"><h2>' . e($defs['label']) . '</h2></div>'
       . '<p class="hint form-lead">开关与选项切换后自动保存；文字内容修改后点击底部「保存」生效。背景设置见「装修中心」，SEO 设置见「SEO」页。</p>'
       . '<form method="post" class="fbox" enctype="multipart/form-data" data-autosave="settings-' . e($sec) . '">'
       . '<input type="hidden" name="do" value="save_settings"><input type="hidden" name="p" value="' . e($sec) . '">'
       . '<div class="autosave-bar" hidden></div>';
    $inAdv = false;
    $skipGroup = false;
    foreach ($defs['fields'] as $f) {
        if (($f['type'] ?? '') === 'heading') {
            if ($inAdv) { echo '</details>'; $inAdv = false; }
            $skipGroup = $appHidden && ($f['key'] ?? '') === 'grp_app';
            if ($skipGroup) {
                echo '<div class="fldgroup" id="set-grp_app">App 下载（已隐藏）</div>'
                    . '<p class="hint">App 模块已在「概览 · 后台模块显示」里隐藏，这里的设置原样保留，重新打开模块即可继续编辑。</p>';
                continue;
            }
            if (!empty($f['adv'])) {
                echo '<details class="adv-box" id="set-' . e($f['key']) . '"><summary>' . e($f['label']) . '<span>不填不影响站点运行，点开再改</span></summary>';
                $inAdv = true;
                continue;
            }
            field_input($f, '');
            continue;
        }
        if ($skipGroup) continue;
        field_input($f, (string)($cur[$f['key']] ?? ''), ['instant' => $sec === 'site']);
    }
    if ($inAdv) echo '</details>';
    if ($sec === 'site') {
        echo '<div id="set-socials"><h3 class="sub">社交账号 <em class="fld-where">前台：侧栏与页脚</em></h3>'
            . '<p class="hint">名称为显示文字，图标按名称自动匹配。拖动 ≡ 调整顺序；多余行留空即可。</p>';
        for ($i = 0; $i < count($cur['socials'] ?? []) + 3; $i++) {
            $lb = (string)($cur['socials'][$i]['label'] ?? '');
            $ur = (string)($cur['socials'][$i]['url'] ?? '');
            echo '<div class="srow"><span class="sh" title="按住拖拽调整顺序">≡</span><input class="sname" name="social_label[' . $i . ']" placeholder="名称（如 GitHub）" value="' . e($lb) . '">'
               . '<input name="social_url[' . $i . ']" placeholder="链接（https://…）" value="' . e($ur) . '"></div>';
        }
        echo '</div>';
    }
    echo '<div class="fbtns sticky-save"><button class="btn">保存</button>'
        . '<span class="save-note">保存后立即生效，刷新前台即可看到。</span></div></form>';
    if ($sec === 'site') {
        media_picker_html($data);
        require_once __DIR__ . '/../inc/social_icons.php';
        echo '<script>window.SIM=' . json_encode(social_icon_map(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . ';window.SIFB=' . json_encode(social_icon_fallback(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . ';</script><script src="' . asset_url('admin/sicon.js', '../') . '"></script>';
        $mailStatus = smtp_notification_status();
        echo '<p class="hint mail-status">' . ($mailStatus === '' ? '发信邮箱已配置好，留言通知可以正常发送。' : '发信邮箱还没配好：' . e($mailStatus) . '（在上方「邮件通知（高级）」里填）') . '</p>';
        echo '<div id="set-admin-access">';
        view_admin_access_block();
        echo '</div>';
    }
    echo '</div>';
    color_js();
}

/* ---------- 留言管理 ---------- */
function view_messages(array $rows, array $site = []): void {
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
        . '<form method="post" class="row" style="margin:0 0 10px"><input type="hidden" name="do" value="gb_link_review_save"><input type="hidden" name="p" value="messages">'
        . '<label style="display:flex;gap:8px;align-items:center;font-size:13px;color:var(--t1)"><input type="checkbox" name="guestbook_link_review" value="1" data-instant="site:guestbook_link_review"'
        . ((string)($site['guestbook_link_review'] ?? '1') !== '0' ? ' checked' : '')
        . '> 带链接的留言先审核再公开（推荐）</label>'
        . '<span class="hint">关掉后带链接直接公开；垃圾评分高的仍会拦截或进审核队列</span></form>'
        . '<form method="post"><input type="hidden" name="do" value="save_spamwords"><input type="hidden" name="p" value="messages">'
        . '<textarea name="spamwords" data-instant="site:spamwords" placeholder="每行一个词，命中即拦截。例如：&#10;加我微信&#10;低价代充&#10;兼职日结">' . e(implode("\n", $custom)) . '</textarea>'
        . '<div class="row">' . '<button type="button" class="mini" data-admin-reset=\'' . e(json_encode([
            'title' => '恢复「垃圾留言防护」默认？',
            'desc' => "将改动以下设置，并自动保存：\n· 带链接的留言先审核再公开 → 开启\n· 自定义垃圾词 → 全部清空，只用内置词库\n\n已有的留言和拦截记录不受影响。",
            'set' => [
                ['[data-instant="site:guestbook_link_review"]', '1'],
                ['[data-instant="site:spamwords"]', ''],
            ],
        ], JSON_UNESCAPED_UNICODE)) . '\'>恢复默认</button>' . '<button class="mini" type="submit">保存垃圾词</button><span class="hint">留空保存 = 清空自定义词，仅用内置词库</span></div>'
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

    $pendingRows = array_values(array_filter($rows, static function ($m) {
        if (!is_array($m)) return false;
        if ((string)($m['status'] ?? '') === 'pending') return true;
        foreach ((array)($m['replies'] ?? []) as $r) {
            if (is_array($r) && (string)($r['status'] ?? '') === 'pending') return true;
        }
        return false;
    }));
    $pendingCount = 0;
    foreach ($pendingRows as $pm) {
        if ((string)($pm['status'] ?? '') === 'pending') $pendingCount++;
        foreach ((array)($pm['replies'] ?? []) as $pr) {
            if (is_array($pr) && (string)($pr['status'] ?? '') === 'pending') $pendingCount++;
        }
    }
    if ($pendingCount > 0) {
        echo '<div class="guard" style="border-color:#d97706"><h3>待审核队列 <span>' . $pendingCount
            . ' 条 · 通过后才在前台显示，拒绝的留言进回收站</span></h3></div>';
    }
    // 待审核的排最前，站长进来先处理队列
    $orderedRows = array_merge($pendingRows, array_values(array_filter($rows, static function ($m) use ($pendingRows) {
        return !in_array($m, $pendingRows, true);
    })));
    if (!$rows) echo ui_empty_block('还没有留言', '访客留言后会出现在这里，垃圾内容会被自动拦截。', 'empty');
    foreach ($orderedRows as $m) {
        $msgPending = (string)($m['status'] ?? '') === 'pending';
        echo '<div class="msgbox"><div class="mhead"><b>' . e($m['qq'] ?? '') . '</b><span class="mmail">' . e($m['email'] ?? '') . '</span><span>' . e($m['time'] ?? '') . '</span>'
           . '<form method="post" class="delf" data-confirm="删除这条留言？会移入回收站，7 天内可恢复。">'
           . '<input type="hidden" name="do" value="delete_msg"><input type="hidden" name="p" value="messages">'
           . '<input type="hidden" name="id" value="' . e($m['id'] ?? '') . '"><button class="mini danger">删除留言</button></form></div>'
           . '<p class="mtext">' . e($m['text'] ?? '') . '</p>';
        if ($msgPending) {
            echo '<div class="row" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin:8px 0">'
                . '<span class="hint">待审核：' . e((string)($m['review_reason'] ?? '带链接')) . '</span>'
                . '<form method="post"><input type="hidden" name="do" value="gb_review"><input type="hidden" name="p" value="messages">'
                . '<input type="hidden" name="id" value="' . e($m['id'] ?? '') . '"><input type="hidden" name="status" value="approved">'
                . '<button class="mini" type="submit">通过并公开</button></form>'
                . '<form method="post" data-confirm="拒绝这条留言？会移入回收站。"><input type="hidden" name="do" value="gb_review"><input type="hidden" name="p" value="messages">'
                . '<input type="hidden" name="id" value="' . e($m['id'] ?? '') . '"><input type="hidden" name="status" value="rejected">'
                . '<button class="mini danger" type="submit">拒绝</button></form></div>';
        }
        foreach (($m['replies'] ?? []) as $r) {
            $repPending = (string)($r['status'] ?? '') === 'pending';
            echo '<div class="mrep"><b>' . e($r['qq'] ?? '') . '</b><span>' . e($r['time'] ?? '') . '</span>　' . e($r['text'] ?? '')
               . ($repPending ? ' <span class="hint">（待审核：' . e((string)($r['review_reason'] ?? '带链接')) . '）</span>'
                   . '<form method="post" class="delf"><input type="hidden" name="do" value="gb_review"><input type="hidden" name="p" value="messages">'
                   . '<input type="hidden" name="id" value="' . e($m['id'] ?? '') . '"><input type="hidden" name="rid" value="' . e($r['id'] ?? '') . '">'
                   . '<input type="hidden" name="status" value="approved"><button class="mini" type="submit">通过</button></form>'
                   . '<form method="post" class="delf" data-confirm="拒绝这条回复？拒绝后这条回复会被删除，无法恢复。"><input type="hidden" name="do" value="gb_review"><input type="hidden" name="p" value="messages">'
                   . '<input type="hidden" name="id" value="' . e($m['id'] ?? '') . '"><input type="hidden" name="rid" value="' . e($r['id'] ?? '') . '">'
                   . '<input type="hidden" name="status" value="rejected"><button class="mini danger" type="submit">拒绝</button></form>' : '')
               . '<form method="post" class="delf" data-confirm="删除这条回复？删除后 5 分钟内可撤销。">'
               . '<input type="hidden" name="do" value="delete_reply"><input type="hidden" name="p" value="messages">'
               . '<input type="hidden" name="msg_id" value="' . e($m['id'] ?? '') . '"><input type="hidden" name="rid" value="' . e($r['id'] ?? '') . '">'
               . '<button class="mini danger">删除</button></form></div>';
        }
        if (!$msgPending) echo '<form method="post" class="reps"><input type="hidden" name="do" value="save_reply">'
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
       . '<label class="fld"><span>新密码（留空 = 不修改，至少 6 位；正式使用建议设长一点）</span><input name="pass1" type="password" autocomplete="new-password"></label>'
       . '<label class="fld"><span>确认新密码</span><input name="pass2" type="password" autocomplete="new-password"></label>'
       . '<div class="fbtns"><button class="btn">保存账号</button></div></form>'
       . '<p class="hint">忘记密码：删 data/admin.json 后用 config.php 默认账号登录。</p></div>';
    feat_totp_admin_html();
}


require __DIR__ . '/view-visits.php';
require __DIR__ . '/view-perf.php';
require __DIR__ . '/view-analytics.php';
require __DIR__ . '/view-overview.php';
require __DIR__ . '/layout.php';
