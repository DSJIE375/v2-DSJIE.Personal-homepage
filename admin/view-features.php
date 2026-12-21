<?php
/**
 * 后台 · 新功能合集视图与 POST 处理
 * 订阅名单 / 自动备份设置 / 两步验证 / 版本历史 / 友链动态开关
 * 逻辑在 inc/features.php；这里只负责后台界面与表单处理。
 */
require_once __DIR__ . '/../inc/features.php';
require_once __DIR__ . '/../inc/markdown.php';

/* ---------------- POST 处理（post-router 模块链调用） ---------------- */

function admin_post_features(string $do, array &$data, string $m): ?string {
    /* 自动备份 */
    if ($do === 'autobackup_save') {
        $email = trim((string)($_POST['autobackup_email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return '接收备份的邮箱格式不对，检查一下再保存。';
        }
        feat_autobackup_save([
            'enabled' => !empty($_POST['autobackup_enabled']) ? '1' : '0',
            'freq' => (string)($_POST['autobackup_freq'] ?? 'daily') === 'weekly' ? 'weekly' : 'daily',
            'email' => $email,
        ]);
        return !empty($_POST['autobackup_enabled'])
            ? '自动备份已开启：到期后有访客访问时将自动打包并发送到邮箱。'
            : '自动备份已关闭。';
    }
    if ($do === 'autobackup_send_now') {
        $r = feat_autobackup_run(true);
        return $r['msg'];
    }

    /* 友链动态开关 */
    if ($do === 'friendfeed_toggle') {
        $on = !empty($_POST['friendfeed_enabled']);
        feat_update(static function (array $d) use ($on) {
            $d['friendfeed_enabled'] = $on ? '1' : '0';
            if (!$on) $d['friendfeed'] = [];
            return [$d, null];
        });
        return $on ? '友链最新动态已开启，首页友链区将显示对方最新文章（缓存 6 小时）。'
                   : '友链最新动态已关闭。';
    }

    /* 订阅名单管理 */
    if ($do === 'subscriber_delete') {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $removed = feat_update(static function (array $d) use ($email) {
            $before = count((array)$d['subscribers']);
            $d['subscribers'] = array_values(array_filter((array)$d['subscribers'], static function ($s) use ($email) {
                return strtolower((string)($s['email'] ?? '')) !== $email;
            }));
            $n = $before - count($d['subscribers']);
            return [$n > 0 ? $d : null, $n];
        });
        return $removed > 0
            ? '已从订阅名单移除 ' . $email . '。'
            : '订阅名单里没有这个邮箱，可能已经被移除。';
    }

    /* 内容版本回滚 */
    if ($do === 'version_rollback') {
        $t = (string)($_POST['type'] ?? '');
        $id = (string)($_POST['id'] ?? '');
        $ts = (int)($_POST['ts'] ?? 0);
        if (!isset($GLOBALS['TYPES'][$t]) && !in_array($t, ['works','essays','gallery','updates','downloads','friends'], true)) {
            return '内容类型不对，无法回滚。';
        }
        $target = null;
        foreach (feat_version_list($t, $id) as $v) {
            if ((int)($v['ts'] ?? 0) === $ts) { $target = (array)$v['item']; break; }
        }
        if ($target === null) return '该版本不存在，可能已被新版本替代（每条保留最近 10 版）。';
        foreach ((array)($data[$t] ?? []) as $i => $row) {
            if ((string)($row['id'] ?? '') !== $id) continue;
            feat_version_record($t, $row); // 回滚前先把当前版留一份，后悔还能回来
            $target['id'] = $id;
            $data[$t][$i] = $target;
            return '已回滚到 ' . date('Y-m-d H:i', $ts) . ' 的版本（回滚前的版本也留了一份）。';
        }
        return '这条内容不存在，无法回滚。';
    }

    /* 两步验证 TOTP */
    if ($do === 'totp_begin') {
        if (feat_totp_enabled()) return '两步验证已经开启了。';
        $_SESSION['totp_pending_secret'] = feat_base32_encode(random_bytes(20));
        return '密钥已生成。请在验证器 App 中添加下方密钥，再填写 App 显示的 6 位码确认。';
    }
    if ($do === 'totp_confirm') {
        $secret = (string)($_SESSION['totp_pending_secret'] ?? '');
        if ($secret === '') return '先点「开始开启」生成密钥。';
        if (!feat_totp_verify($secret, (string)($_POST['totp_code'] ?? ''))) {
            return '6 位码不正确。请确认 App 时间准确后，填写当前显示的码。';
        }
        [$codes, $hashes] = feat_totp_new_recovery_codes();
        if (!feat_totp_save(['totp_secret' => $secret, 'totp_recovery' => $hashes])) {
            return '保存失败：data/ 目录不可写。';
        }
        unset($_SESSION['totp_pending_secret']);
        $_SESSION['totp_new_recovery'] = $codes;
        return '两步验证已开启。请保存下方恢复码（仅显示一次）。';
    }
    if ($do === 'totp_recovery_regen') {
        if (!feat_totp_enabled()) return '两步验证还没开启。';
        $creds = admin_creds();
        if (!admin_check((string)$creds['user'], (string)($_POST['totp_pass'] ?? ''))) {
            return '密码不对，没有重新生成恢复码。';
        }
        [$codes, $hashes] = feat_totp_new_recovery_codes();
        if (!feat_totp_save(['totp_recovery' => $hashes])) {
            return '保存失败：账号文件写入失败（请检查 data/ 权限），旧恢复码仍然有效。';
        }
        $_SESSION['totp_new_recovery'] = $codes;
        return '新恢复码已生成，旧恢复码已作废。请保存（仅显示一次）。';
    }
    if ($do === 'totp_disable') {
        if (!feat_totp_enabled()) return '两步验证还没开启。';
        $creds = admin_creds();
        if (!admin_check((string)$creds['user'], (string)($_POST['totp_pass'] ?? ''))) {
            return '密码不对，没有关闭两步验证。';
        }
        $code = (string)($_POST['totp_code'] ?? '');
        if (!feat_totp_verify(feat_totp_secret(), $code) && !feat_totp_use_recovery($code)) {
            return '动态码/恢复码不对，没有关闭。手机丢了可以用恢复码。';
        }
        if (!feat_totp_save(['totp_secret' => null, 'totp_recovery' => null])) {
            return '保存失败：账号文件写入失败（请检查 data/ 权限），两步验证仍然开启。';
        }
        return '两步验证已关闭，登录只用账号密码了。';
    }
    return null;
}

/* ---------------- 订阅名单视图 ---------------- */

function view_subscribers(): void {
    $subs = (array)feat_load()['subscribers'];
    $confirmed = array_values(array_filter($subs, static function ($s) { return ($s['status'] ?? '') === 'confirmed'; }));
    $pending = array_values(array_filter($subs, static function ($s) { return ($s['status'] ?? '') === 'pending'; }));
    echo '<div class="panel"><div class="ptop"><h2>订阅名单 <span class="num">已订阅 ' . count($confirmed)
        . ' 人 · 待确认 ' . count($pending) . ' 人</span></h2></div>'
        . '<p class="hint">访客提交邮箱后需点击确认邮件，方可完成订阅。'
        . '发布新内容时将自动邮件通知订阅者，邮件附退订链接。</p>';
    if (!$subs) {
        echo ui_empty_block('还没有人订阅', '访客在前台留言板下方留邮箱后会出现在这里。', 'empty');
    } else {
        echo '<div class="tblwrap"><table class="tbl"><thead><tr><th>邮箱</th><th>状态</th><th>时间</th><th class="ops">操作</th></tr></thead><tbody>';
        foreach (array_reverse($subs) as $s) {
            $st = (string)($s['status'] ?? '');
            $label = $st === 'confirmed' ? '已订阅' : ($st === 'pending' ? '待确认' : '已退订');
            echo '<tr><td data-label="邮箱">' . e((string)$s['email']) . '</td>'
                . '<td data-label="状态">' . $label . '</td>'
                . '<td data-label="时间">' . e((string)($s['confirmed_at'] ?? $s['created_at'] ?? '')) . '</td>'
                . '<td class="ops"><form method="post" class="delf" data-confirm="从名单里移除这个邮箱？移除后对方不会再收到通知邮件。">'
                . '<input type="hidden" name="do" value="subscriber_delete"><input type="hidden" name="p" value="subscribers">'
                . '<input type="hidden" name="email" value="' . e((string)$s['email']) . '">'
                . '<button class="mini danger">移除</button></form></td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</div>';
}

/* ---------------- 自动备份设置块（嵌进备份恢复页） ---------------- */

function feat_autobackup_admin_html(): void {
    $c = feat_autobackup_config();
    $status = smtp_notification_status();
    echo '<div class="bk-sec"><h3>自动备份到邮箱 <span>到期后自动打包并发送邮件</span></h3>'
        . '<form method="post"><input type="hidden" name="do" value="autobackup_save"><input type="hidden" name="p" value="backup">'
        . '<label class="bk-check"><input type="checkbox" name="autobackup_enabled" value="1" data-instant="features:autobackup_enabled"'
        . ((string)$c['enabled'] === '1' ? ' checked' : '') . '> 开启自动备份（到期后访问时发送）</label>'
        . '<div class="bk-grid">'
        . '<div class="bk-fld"><label>接收备份的邮箱</label>'
        . '<input type="text" name="autobackup_email" value="' . e((string)$c['email']) . '" placeholder="you@example.com"></div>'
        . '<div class="bk-fld"><label>多久发一次</label><select name="autobackup_freq" data-instant="features:autobackup_freq" style="height:36px;border:1px solid var(--border);border-radius:9px;background:var(--card);color:var(--t1);font-size:13px;padding:0 10px;max-width:240px">'
        . '<option value="daily"' . ((string)$c['freq'] !== 'weekly' ? ' selected' : '') . '>每天</option>'
        . '<option value="weekly"' . ((string)$c['freq'] === 'weekly' ? ' selected' : '') . '>每周</option>'
        . '</select></div></div>'
        . '<div class="bk-btns">' . '<button type="button" class="mini" data-admin-reset=\'' . e(json_encode([
            'title' => '恢复「自动备份到邮箱」默认？',
            'desc' => "将改动以下设置，并自动保存：\n· 自动备份 → 关闭\n· 多久发一次 → 每天\n\n接收备份的邮箱不受影响，之后想开随时能再打开。",
            'set' => [
                ['[data-instant="features:autobackup_enabled"]', '0'],
                ['[data-instant="features:autobackup_freq"]', 'daily'],
            ],
        ], JSON_UNESCAPED_UNICODE)) . '\'>恢复默认</button>' . '<button class="mini primary" type="submit">保存自动备份设置</button></div></form>'
        . '<form method="post" style="margin-top:10px"><input type="hidden" name="do" value="autobackup_send_now"><input type="hidden" name="p" value="backup">'
        . '<button class="mini" type="submit">立即发送一份到邮箱（测试）</button></form>'
        . '<p class="bk-note">'
        . ((int)$c['last_sent'] > 0 ? '上次发送：' . date('Y-m-d H:i', (int)$c['last_sent']) . '。' : '还没发送过。')
        . ((string)$c['last_error'] !== '' ? '上次失败：' . e((string)$c['last_error']) : '')
        . ($status !== '' ? '发信邮箱还没配好：' . e($status) . '（在「站点设置 → 邮件通知（高级）」里填）' : '')
        . '备份含账号与发信配置，请勿转发；超过 15MB 发送失败。</p>'
        . '</div>';
}

/* ---------------- 两步验证块（嵌进账号页） ---------------- */

function feat_totp_admin_html(): void {
    echo '<div class="panel" style="margin-top:16px"><div class="ptop"><h2>两步验证（登录动态码）</h2></div>';
    if (!empty($_SESSION['totp_new_recovery'])) {
        echo '<div class="flash flash-ok" role="status"><span class="flash-text">恢复码（仅显示一次，请保存；每枚只能使用一次）：<br><code style="font-size:14px;line-height:2">'
            . implode('　', array_map('e', (array)$_SESSION['totp_new_recovery'])) . '</code></span></div>';
        unset($_SESSION['totp_new_recovery']);
    }
    if (!feat_totp_enabled()) {
        $pending = (string)($_SESSION['totp_pending_secret'] ?? '');
        echo '<p class="hint">开启后可用 6 位动态码登录（支持主流验证器应用）。</p>';
        if ($pending === '') {
            echo '<form method="post"><input type="hidden" name="do" value="totp_begin"><input type="hidden" name="p" value="account">'
                . '<button class="btn" type="submit">开始开启两步验证</button></form>';
        } else {
            $siteName = trim((string)(load_data()['site']['name'] ?? 'DSJIE'));
            $otpauth = 'otpauth://totp/' . rawurlencode($siteName . ' 后台')
                . '?secret=' . $pending . '&issuer=' . rawurlencode($siteName) . '&digits=6&period=30';
            $grouped = trim(chunk_split($pending, 4, ' '));
            echo '<p class="hint">1）用验证器 App 扫码添加，或手动输入下面这串密钥：</p>'
                . '<div id="totpQr" style="width:196px;height:196px;background:#fff;border:1px solid var(--border);border-radius:12px;padding:10px;margin:8px 0" role="img" aria-label="两步验证二维码"></div>'
                . '<script src="qrcode.js"></script>'
                . '<script>(function(){try{var qr=qrcode(0,"M");qr.addData(' . json_encode($otpauth) . ');qr.make();document.getElementById("totpQr").innerHTML=qr.createSvgTag({cellSize:5,margin:0,scalable:true});}catch(e){}})();</script>'
                . '<p><code style="font-size:16px;letter-spacing:1px">' . e($grouped) . '</code></p>'
                . '<p class="hint"><a href="' . e($otpauth) . '">在装有验证器 App 的设备上点这里添加 ↗</a></p>'
                . '<p class="hint">2）填 App 当前显示的 6 位码，确认开启：</p>'
                . '<form method="post" class="fbox narrow"><input type="hidden" name="do" value="totp_confirm"><input type="hidden" name="p" value="account">'
                . '<label class="fld"><span>6 位动态码</span><input name="totp_code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required></label>'
                . '<div class="fbtns"><button class="btn">确认开启</button></div></form>';
        }
    } else {
        $left = count((array)(feat_totp_admin_raw()['totp_recovery'] ?? []));
        echo '<p class="hint">两步验证已开启。登录可二选一：账号+密码，或账号+6 位动态码。恢复码还剩 <b>' . $left . '</b> 枚'
            . ($left <= 2 ? '，建议重新生成一份新的存好。' : '。') . '</p>'
            . '<form method="post" class="fbox narrow"><input type="hidden" name="do" value="totp_recovery_regen"><input type="hidden" name="p" value="account">'
            . '<label class="fld"><span>重新生成恢复码（填当前密码确认，旧恢复码全部作废）</span>'
            . '<input name="totp_pass" type="password" autocomplete="current-password"></label>'
            . '<div class="fbtns"><button class="btn ghost">重新生成恢复码</button></div></form>'
            . '<form method="post" class="fbox narrow" style="margin-top:14px"><input type="hidden" name="do" value="totp_disable"><input type="hidden" name="p" value="account">'
            . '<label class="fld"><span>关闭两步验证：当前密码</span><input name="totp_pass" type="password" autocomplete="current-password"></label>'
            . '<label class="fld"><span>6 位动态码（或一枚恢复码）</span><input name="totp_code" autocomplete="one-time-code"></label>'
            . '<div class="fbtns"><button class="btn ghost">关闭两步验证</button></div></form>';
    }
    echo '</div>';
}

/* ---------------- 版本历史块（嵌进内容编辑页） ---------------- */

function feat_versions_admin_html(string $type, string $id): void {
    if ($id === '') return;
    $list = feat_version_list($type, $id);
    echo '<div class="panel" style="margin-top:16px"><div class="ptop"><h2>版本历史 <span class="num">最近 '
        . count($list) . ' 版（最多留 10 版）</span></h2></div>'
        . '<p class="hint">每次保存自动保留上一版本，可随时回滚。</p>';
    if (!$list) {
        echo '<p class="hint">还没有历史版本，下次保存后这里就会出现。</p></div>';
        return;
    }
    foreach ($list as $v) {
        $item = (array)($v['item'] ?? []);
        $preview = '';
        foreach (['title', 'caption', 'name', 'desc', 'excerpt', 'text', 'content', 'note'] as $k) {
            if (!empty($item[$k])) { $preview .= $k . '：' . mb_substr((string)$item[$k], 0, 300, 'UTF-8') . "\n"; }
        }
        echo '<div class="bk-row" style="display:flex;align-items:center;gap:12px;padding:11px 0;border-bottom:1px solid var(--border);flex-wrap:wrap">'
            . '<span style="flex:1;min-width:200px"><b>' . e((string)($v['at'] ?? '')) . '</b> '
            . e(mb_substr((string)($v['title'] ?? ''), 0, 40, 'UTF-8'))
            . '<details style="margin-top:6px"><summary class="hint" style="cursor:pointer">预览这版内容</summary>'
            . '<pre style="white-space:pre-wrap;font-size:12.5px;line-height:1.7;color:var(--t2);margin:8px 0 0">'
            . e($preview !== '' ? $preview : '（无文字内容）') . '</pre></details></span>'
            . '<form method="post" data-confirm="回滚到这一版？当前内容会先留一份历史，不会丢。">'
            . '<input type="hidden" name="do" value="version_rollback"><input type="hidden" name="p" value="' . e($type) . '">'
            . '<input type="hidden" name="type" value="' . e($type) . '"><input type="hidden" name="id" value="' . e($id) . '">'
            . '<input type="hidden" name="ts" value="' . (int)($v['ts'] ?? 0) . '">'
            . '<button class="mini" type="submit">回滚到这版</button></form></div>';
    }
    echo '</div>';
}

/* ---------------- 友链动态开关块（嵌进友链申请页） ---------------- */

function feat_friendfeed_admin_html(): void {
    $on = (string)(feat_load()['friendfeed_enabled'] ?? '1') === '1';
    echo '<div class="panel" style="margin-top:16px"><div class="ptop"><h2>友链最新动态</h2></div>'
        . '<p class="hint">开启后首页友链区下方显示友链最新文章，自动保存。</p>'
        . '<form method="post"><input type="hidden" name="do" value="friendfeed_toggle"><input type="hidden" name="p" value="friendapps">'
        . '<label class="bk-check" style="display:flex;align-items:center;gap:8px;font-size:13px;color:var(--t2);margin-bottom:12px">'
        . '<input type="checkbox" name="friendfeed_enabled" value="1" data-instant="features:friendfeed_enabled"' . ($on ? ' checked' : '') . '> 显示友链最新动态</label>'
        . '<div class="fbtns">' . '<button type="button" class="mini" data-admin-reset=\'' . e(json_encode([
            'title' => '恢复「友链最新动态」默认？',
            'desc' => "将改动以下设置，并自动保存：\n· 显示友链最新动态 → 开启\n\n友链本身不受影响。",
            'set' => [
                ['[data-instant="features:friendfeed_enabled"]', '1'],
            ],
        ], JSON_UNESCAPED_UNICODE)) . '\'>恢复默认</button>' . '</div></form></div>';
}
