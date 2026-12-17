<?php
/**
 * 后台 · 新功能合集视图与 POST 处理
 * 自定义页面 / 订阅名单 / 自动备份设置 / 两步验证 / 版本历史 / 友链动态开关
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
            ? '自动备份已开启：到期后有人访问网站就会自动打包发到邮箱（不用设定时任务）。'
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
        return $on ? '友链最新动态已开启，首页友链区会显示对方最新文章（缓存 6 小时）。'
                   : '友链最新动态已关闭。';
    }

    /* 自定义页面 */
    if ($do === 'page_create_sponsor') {
        $id = nid();
        $msg = feat_update(static function (array $d) use ($id) {
            $slugs = array_column((array)$d['pages'], 'slug');
            $slug = 'sponsor';
            $n = 2;
            while (in_array($slug, $slugs, true)) { $slug = 'sponsor-' . $n; $n++; }
            $d['pages'][] = [
                'id' => $id, 'slug' => $slug, 'title' => '支持一下',
                'nav_label' => '赞助', 'template' => 'sponsor',
                'content' => "## 谢谢你的支持\n\n这个站点的内容都是我利用业余时间一点点做的。如果它对你有帮助，欢迎请我喝杯咖啡——金额随意，心意最重要。\n\n扫下面的收款码就可以，记得备注你的昵称，我会在这里感谢你。",
                'cover' => '', 'wechat_qr' => '', 'alipay_qr' => '',
                'buttons' => '', 'thanks' => '每一份支持我都记在心里，谢谢你。',
                'show_nav' => '1', 'visible' => '1', 'sort' => count((array)$d['pages']),
                'seo_desc' => '', 'created_at' => date('Y-m-d H:i'),
            ];
            return [$d, '赞助页已建好（地址 page.php?slug=' . $slug . '），点下面「编辑」上传微信/支付宝收款码就能用了。'];
        });
        return $msg;
    }
    if ($do === 'page_save') {
        $id = (string)($_POST['id'] ?? '');
        $title = clean_text((string)($_POST['title'] ?? ''), 80);
        if ($title === '') return '还差一步：先给页面起个标题，再点保存。';
        $slug = feat_slugify((string)($_POST['slug'] ?? ''), '');
        if ($slug === '') $slug = feat_slugify($title, 'page-' . substr(bin2hex(random_bytes(3)), 0, 6));
        $uploads = [];
        foreach (['cover', 'wechat_qr', 'alipay_qr'] as $field) {
            $file = $_FILES[$field . '_file'] ?? null;
            if (is_array($file) && (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                $reason = '';
                $path = handle_upload($file, 'uploads', $reason);
                if ($path === null) return '图片上传失败：' . $reason;
                $uploads[$field] = $path;
            }
        }
        return feat_update(static function (array $d) use ($id, $title, $slug, $uploads) {
            foreach ((array)$d['pages'] as $p) {
                if ((string)($p['slug'] ?? '') === $slug && (string)($p['id'] ?? '') !== $id) {
                    return [null, '网址别名「' . $slug . '」已经被另一个页面用了，换一个。'];
                }
            }
            $page = null; $idx = -1;
            foreach ((array)$d['pages'] as $i => $p) {
                if ((string)($p['id'] ?? '') === $id) { $page = $p; $idx = $i; break; }
            }
            if ($page === null) { $page = ['id' => nid(), 'created_at' => date('Y-m-d H:i')]; }
            $page['slug'] = $slug;
            $page['title'] = $title;
            $page['nav_label'] = clean_text((string)($_POST['nav_label'] ?? ''), 20);
            $page['template'] = (string)($_POST['template'] ?? 'normal') === 'sponsor' ? 'sponsor' : 'normal';
            $page['content'] = mb_substr(trim((string)($_POST['content'] ?? '')), 0, 60000, 'UTF-8');
            foreach (['cover', 'wechat_qr', 'alipay_qr'] as $field) {
                $url = trim((string)($_POST[$field] ?? ''));
                if (isset($uploads[$field])) $page[$field] = $uploads[$field];
                elseif ($url !== '' || isset($_POST[$field])) $page[$field] = $url;
            }
            $page['buttons'] = mb_substr(trim((string)($_POST['buttons'] ?? '')), 0, 2000, 'UTF-8');
            $page['thanks'] = clean_text((string)($_POST['thanks'] ?? ''), 300);
            $page['seo_desc'] = clean_text((string)($_POST['seo_desc'] ?? ''), 200);
            $page['show_nav'] = !empty($_POST['show_nav']) ? '1' : '0';
            $page['visible'] = !empty($_POST['visible']) ? '1' : '0';
            $page['sort'] = (int)($_POST['sort'] ?? 0);
            $page['updated_at'] = date('Y-m-d H:i');
            if ($idx >= 0) $d['pages'][$idx] = $page;
            else $d['pages'][] = $page;
            return [$d, '页面已保存，地址 page.php?slug=' . $slug
                . ($page['show_nav'] === '1' ? '，已挂到前台导航。' : '。')];
        });
    }
    if ($do === 'page_delete') {
        $id = (string)($_POST['id'] ?? '');
        feat_update(static function (array $d) use ($id) {
            $d['pages'] = array_values(array_filter((array)$d['pages'], static function ($p) use ($id) {
                return (string)($p['id'] ?? '') !== $id;
            }));
            return [$d, null];
        });
        return '页面已删除。';
    }
    if ($do === 'page_move') {
        $id = (string)($_POST['id'] ?? '');
        $dir = (string)($_POST['direction'] ?? '') === 'up' ? -1 : 1;
        feat_update(static function (array $d) use ($id, $dir) {
            $pages = array_values((array)$d['pages']);
            usort($pages, static function ($a, $b) {
                return ((int)($a['sort'] ?? 0) <=> (int)($b['sort'] ?? 0));
            });
            foreach ($pages as $i => $p) {
                if ((string)($p['id'] ?? '') !== $id) continue;
                $j = $i + $dir;
                if ($j < 0 || $j >= count($pages)) return [null, null];
                $tmp = $pages[$i]; $pages[$i] = $pages[$j]; $pages[$j] = $tmp;
                break;
            }
            foreach ($pages as $i => $p) $pages[$i]['sort'] = $i;
            $d['pages'] = $pages;
            return [$d, null];
        });
        return '导航顺序已调整。';
    }

    /* 订阅名单管理 */
    if ($do === 'subscriber_delete') {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        feat_update(static function (array $d) use ($email) {
            $d['subscribers'] = array_values(array_filter((array)$d['subscribers'], static function ($s) use ($email) {
                return strtolower((string)($s['email'] ?? '')) !== $email;
            }));
            return [$d, null];
        });
        return '已从订阅名单移除 ' . $email . '。';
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
        if ($target === null) return '这个版本找不到了，可能已被更新的版本顶掉（每条只留最近 10 版）。';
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
        return '密钥已生成：用验证器 App（Google Authenticator / 微软 Authenticator / 1Password 等）添加下面的密钥，再填 App 显示的 6 位码确认。';
    }
    if ($do === 'totp_confirm') {
        $secret = (string)($_SESSION['totp_pending_secret'] ?? '');
        if ($secret === '') return '先点「开始开启」生成密钥。';
        if (!feat_totp_verify($secret, (string)($_POST['totp_code'] ?? ''))) {
            return '6 位码不对：确认 App 里的时间是准的，再填当前显示的码。';
        }
        [$codes, $hashes] = feat_totp_new_recovery_codes();
        if (!feat_totp_save(['totp_secret' => $secret, 'totp_recovery' => $hashes])) {
            return '保存失败：data/ 目录不可写。';
        }
        unset($_SESSION['totp_pending_secret']);
        $_SESSION['totp_new_recovery'] = $codes;
        return '两步验证已开启！下面是恢复码，马上抄下来存好（只显示这一次）。';
    }
    if ($do === 'totp_recovery_regen') {
        if (!feat_totp_enabled()) return '两步验证还没开启。';
        $creds = admin_creds();
        if (!admin_check((string)$creds['user'], (string)($_POST['totp_pass'] ?? ''))) {
            return '密码不对，没有重新生成恢复码。';
        }
        [$codes, $hashes] = feat_totp_new_recovery_codes();
        feat_totp_save(['totp_recovery' => $hashes]);
        $_SESSION['totp_new_recovery'] = $codes;
        return '新的恢复码已生成，旧的全部作废。马上抄下来存好（只显示这一次）。';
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
        feat_totp_save(['totp_secret' => null, 'totp_recovery' => null]);
        return '两步验证已关闭，登录只用账号密码了。';
    }
    return null;
}

/* ---------------- 自定义页面视图 ---------------- */

function view_pages(): void {
    $act = (string)($_GET['page_act'] ?? '');
    $editId = (string)($_GET['page_id'] ?? '');
    $pages = feat_pages();
    if ($act === 'edit' || $act === 'new') {
        $page = null;
        foreach ($pages as $p) if ((string)($p['id'] ?? '') === $editId) $page = $p;
        if ($act === 'new') $page = ['id' => '', 'template' => 'normal', 'visible' => '1', 'show_nav' => '1', 'sort' => count($pages)];
        if ($page !== null) { view_page_form($page); return; }
    }
    echo '<div class="panel"><div class="ptop"><h2>自定义页面 <span class="num">共 ' . count($pages) . ' 个</span></h2>'
        . '<a class="btn" href="index.php?p=pages&amp;page_act=new">＋ 新建页面</a></div>'
        . '<p class="hint">自己建独立页面（赞助、关于本站、链接集合……），有独立网址，可以挂到前台导航。'
        . '想收赞助？点下面一键建赞助页，上传收款码就能用。</p>'
        . '<form method="post" style="margin:12px 0"><input type="hidden" name="do" value="page_create_sponsor">'
        . '<input type="hidden" name="p" value="pages"><button class="btn ghost" type="submit">♥ 一键建赞助页（预设模板）</button></form>';
    if (!$pages) {
        echo ui_empty_block('还没有自定义页面', '点「新建页面」自己写一个，或一键建赞助页。', 'empty');
    } else {
        echo '<div class="tblwrap"><table class="tbl"><thead><tr><th>标题</th><th>网址</th><th>导航</th><th>状态</th><th class="ops">操作</th></tr></thead><tbody>';
        foreach ($pages as $i => $p) {
            $slug = (string)($p['slug'] ?? '');
            echo '<tr><td data-label="标题">' . e((string)($p['title'] ?? ''))
                . (($p['template'] ?? '') === 'sponsor' ? ' <span class="tg">赞助页</span>' : '') . '</td>'
                . '<td data-label="网址"><a href="../page.php?slug=' . e($slug) . '" target="_blank" rel="noopener">page.php?slug=' . e($slug) . ' ↗</a></td>'
                . '<td data-label="导航">' . ((string)($p['show_nav'] ?? '0') === '1' ? '显示「' . e((string)($p['nav_label'] ?: $p['title'])) . '」' : '不显示') . '</td>'
                . '<td data-label="状态">' . ((string)($p['visible'] ?? '1') === '1' ? '已发布' : '已隐藏') . '</td>'
                . '<td class="ops">'
                . '<form method="post" class="sortaction"><input type="hidden" name="do" value="page_move"><input type="hidden" name="p" value="pages">'
                . '<input type="hidden" name="id" value="' . e((string)$p['id']) . '"><input type="hidden" name="direction" value="up">'
                . '<button class="mini" type="submit" ' . ($i === 0 ? 'disabled' : '') . ' aria-label="上移">↑</button></form>'
                . '<form method="post" class="sortaction"><input type="hidden" name="do" value="page_move"><input type="hidden" name="p" value="pages">'
                . '<input type="hidden" name="id" value="' . e((string)$p['id']) . '"><input type="hidden" name="direction" value="down">'
                . '<button class="mini" type="submit" ' . ($i === count($pages) - 1 ? 'disabled' : '') . ' aria-label="下移">↓</button></form>'
                . '<a class="mini" href="index.php?p=pages&amp;page_act=edit&amp;page_id=' . e((string)$p['id']) . '">编辑</a>'
                . '<form method="post" class="delf" data-confirm="删除这个页面？网址会失效，导航里的入口也会消失。">'
                . '<input type="hidden" name="do" value="page_delete"><input type="hidden" name="p" value="pages">'
                . '<input type="hidden" name="id" value="' . e((string)$p['id']) . '"><button class="mini danger">删除</button></form>'
                . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</div>';
}

function view_page_form(array $page): void {
    $isNew = (string)($page['id'] ?? '') === '';
    $v = static function (string $k) use ($page): string { return e((string)($page[$k] ?? '')); };
    echo '<div class="panel"><div class="ptop"><h2>自定义页面 · ' . ($isNew ? '新建' : '编辑') . '</h2>'
        . '<a class="btn ghost" href="index.php?p=pages">← 返回列表</a></div>'
        . '<form method="post" class="fbox" enctype="multipart/form-data">'
        . '<input type="hidden" name="do" value="page_save"><input type="hidden" name="p" value="pages">'
        . '<input type="hidden" name="id" value="' . $v('id') . '">'
        . '<label class="fld"><span class="fld-title">标题</span><input name="title" value="' . $v('title') . '" placeholder="例如：支持一下" required>'
        . '<small class="hint">页面大标题，必填。</small></label>'
        . '<label class="fld"><span class="fld-title">网址别名</span><input name="slug" value="' . $v('slug') . '" placeholder="例如 sponsor（留空自动生成）">'
        . '<small class="hint">页面地址是 page.php?slug=别名。只能用小写字母、数字和短横线；改别名旧地址会失效。</small></label>'
        . '<label class="fld"><span class="fld-title">导航显示文字</span><input name="nav_label" value="' . $v('nav_label') . '" placeholder="例如：赞助（留空用标题）">'
        . '<small class="hint">挂到前台导航时显示的字，越短越好。</small></label>'
        . '<label class="fld"><span class="fld-title">页面样式</span><select name="template">'
        . '<option value="normal"' . (($page['template'] ?? '') !== 'sponsor' ? ' selected' : '') . '>普通页面</option>'
        . '<option value="sponsor"' . (($page['template'] ?? '') === 'sponsor' ? ' selected' : '') . '>赞助页（收款码大图展示）</option>'
        . '</select><small class="hint">赞助页会把微信/支付宝收款码并排大图展示，手机上自动上下排。</small></label>'
        . '<label class="fld"><span class="fld-title">正文（Markdown）</span>'
        . '<textarea name="content" rows="12" placeholder="用 Markdown 写：## 小标题、**加粗**、- 列表、![图片](链接)">' . $v('content') . '</textarea>'
        . '<small class="hint">和笔记一样的 Markdown 写法，图片可贴链接。</small></label>'
        . '<label class="fld"><span class="fld-title">封面图</span><input name="cover" value="' . $v('cover') . '" placeholder="图片链接，或下面上传">'
        . '<input type="file" name="cover_file" accept="image/*"><small class="hint">显示在标题下方；留空不显示。</small></label>'
        . '<div class="fldgroup">收款码（赞助页用，普通页可不填）</div>'
        . '<label class="fld"><span class="fld-title">微信收款码</span><input name="wechat_qr" value="' . $v('wechat_qr') . '" placeholder="图片链接，或下面上传">'
        . '<input type="file" name="wechat_qr_file" accept="image/*"><small class="hint">微信里「收付款 → 二维码收款」截图上传即可。</small></label>'
        . '<label class="fld"><span class="fld-title">支付宝收款码</span><input name="alipay_qr" value="' . $v('alipay_qr') . '" placeholder="图片链接，或下面上传">'
        . '<input type="file" name="alipay_qr_file" accept="image/*"><small class="hint">支付宝「收钱」页面截图上传即可。两个都留空就不显示收款区。</small></label>'
        . '<label class="fld"><span class="fld-title">感谢语</span><input name="thanks" value="' . $v('thanks') . '" placeholder="例如：每一份支持我都记在心里">'
        . '<small class="hint">显示在收款码下方的一句话；留空不显示。</small></label>'
        . '<label class="fld"><span class="fld-title">按钮链接</span>'
        . '<textarea name="buttons" rows="3" placeholder="每行一个，格式：文字|链接&#10;例如：去 GitHub|https://github.com/you">' . $v('buttons') . '</textarea>'
        . '<small class="hint">页面底部的大按钮，最多 6 个。</small></label>'
        . '<label class="fld"><span class="fld-title">SEO 描述</span><input name="seo_desc" value="' . $v('seo_desc') . '" placeholder="搜索结果里标题下面那段话">'
        . '<small class="hint">留空自动取正文开头。</small></label>'
        . '<label class="fld"><span class="fld-title">导航排序</span><input name="sort" type="number" value="' . (int)($page['sort'] ?? 0) . '">'
        . '<small class="hint">数字越小越靠前；也可以在列表页用 ↑↓ 调整。</small></label>'
        . '<div class="swrows">'
        . '<div class="swrow"><label class="swtxt" for="pgNav"><b>挂到前台导航</b><span>桌面导航列和手机底部栏都会出现入口</span></label>'
        . '<label class="sw"><input type="checkbox" id="pgNav" name="show_nav" value="1"' . ((string)($page['show_nav'] ?? '0') === '1' ? ' checked' : '') . '><i aria-hidden="true"></i></label></div>'
        . '<div class="swrow"><label class="swtxt" for="pgVis"><b>发布这个页面</b><span>关掉后访客打开地址会看到 404，导航入口也消失</span></label>'
        . '<label class="sw"><input type="checkbox" id="pgVis" name="visible" value="1"' . ((string)($page['visible'] ?? '1') === '1' ? ' checked' : '') . '><i aria-hidden="true"></i></label></div>'
        . '</div>'
        . '<div class="fbtns sticky-save"><button class="btn">保存页面</button>'
        . '<span class="save-note">保存后立即生效。</span></div></form></div>';
}

/* ---------------- 订阅名单视图 ---------------- */

function view_subscribers(): void {
    $subs = (array)feat_load()['subscribers'];
    $confirmed = array_values(array_filter($subs, static function ($s) { return ($s['status'] ?? '') === 'confirmed'; }));
    $pending = array_values(array_filter($subs, static function ($s) { return ($s['status'] ?? '') === 'pending'; }));
    echo '<div class="panel"><div class="ptop"><h2>订阅名单 <span class="num">已订阅 ' . count($confirmed)
        . ' 人 · 待确认 ' . count($pending) . ' 人</span></h2></div>'
        . '<p class="hint">访客在留言板下方或订阅页留邮箱，先收到确认邮件，点了确认才算订阅成功（防拿别人邮箱乱订）。'
        . '你发布新笔记/新动态时，会自动邮件通知已订阅的人，每封都带退订链接。发信走「站点设置 → 邮件通知」里的发信邮箱。</p>';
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
                . '<td class="ops"><form method="post" class="delf" data-confirm="从名单里移除这个邮箱？">'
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
    echo '<div class="bk-sec"><h3>自动备份到邮箱 <span>到期自动打包发邮件，不用设定时任务</span></h3>'
        . '<form method="post"><input type="hidden" name="do" value="autobackup_save"><input type="hidden" name="p" value="backup">'
        . '<label class="bk-check"><input type="checkbox" name="autobackup_enabled" value="1"'
        . ((string)$c['enabled'] === '1' ? ' checked' : '') . '> 开启自动备份（有人访问网站时检查到期，到期就发）</label>'
        . '<div class="bk-grid">'
        . '<div class="bk-fld"><label>接收备份的邮箱</label>'
        . '<input type="text" name="autobackup_email" value="' . e((string)$c['email']) . '" placeholder="you@example.com"></div>'
        . '<div class="bk-fld"><label>多久发一次</label><select name="autobackup_freq" style="height:36px;border:1px solid var(--border);border-radius:9px;background:var(--card);color:var(--t1);font-size:13px;padding:0 10px;max-width:240px">'
        . '<option value="daily"' . ((string)$c['freq'] !== 'weekly' ? ' selected' : '') . '>每天</option>'
        . '<option value="weekly"' . ((string)$c['freq'] === 'weekly' ? ' selected' : '') . '>每周</option>'
        . '</select></div></div>'
        . '<div class="bk-btns"><button class="mini primary" type="submit">保存自动备份设置</button></div></form>'
        . '<form method="post" style="margin-top:10px"><input type="hidden" name="do" value="autobackup_send_now"><input type="hidden" name="p" value="backup">'
        . '<button class="mini" type="submit">立即发送一份到邮箱（测试）</button></form>'
        . '<p class="bk-note">'
        . ((int)$c['last_sent'] > 0 ? '上次发送：' . date('Y-m-d H:i', (int)$c['last_sent']) . '。' : '还没发送过。')
        . ((string)$c['last_error'] !== '' ? '上次失败：' . e((string)$c['last_error']) : '')
        . ($status !== '' ? '发信邮箱还没配好：' . e($status) . '（在「站点设置 → 邮件通知（高级）」里填）' : '')
        . '备份包含站点数据（不含上传图片），附件超过 15MB 会发不出去并在这里提示。备份里有账号与发信配置，别转发。</p>'
        . '</div>';
}

/* ---------------- 两步验证块（嵌进账号页） ---------------- */

function feat_totp_admin_html(): void {
    echo '<div class="panel" style="margin-top:16px"><div class="ptop"><h2>两步验证（登录动态码）</h2></div>';
    if (!empty($_SESSION['totp_new_recovery'])) {
        echo '<div class="flash flash-ok" role="status"><span class="flash-text">恢复码（只显示这一次，抄下来存好；手机丢了靠它登录，每枚只能用一次）：<br><code style="font-size:14px;line-height:2">'
            . implode('　', array_map('e', (array)$_SESSION['totp_new_recovery'])) . '</code></span></div>';
        unset($_SESSION['totp_new_recovery']);
    }
    if (!feat_totp_enabled()) {
        $pending = (string)($_SESSION['totp_pending_secret'] ?? '');
        echo '<p class="hint">开启后，登录页多一个「动态码登录」：账号 + 手机验证器 App 的 6 位动态码就能进，和密码登录二选一，不用两样都填。'
            . '用 Google Authenticator、微软 Authenticator、1Password 等 App 都行。</p>';
        if ($pending === '') {
            echo '<form method="post"><input type="hidden" name="do" value="totp_begin"><input type="hidden" name="p" value="account">'
                . '<button class="btn" type="submit">开始开启两步验证</button></form>';
        } else {
            $siteName = trim((string)(load_data()['site']['name'] ?? 'DSJIE'));
            $otpauth = 'otpauth://totp/' . rawurlencode($siteName . ' 后台')
                . '?secret=' . $pending . '&issuer=' . rawurlencode($siteName) . '&digits=6&period=30';
            $grouped = trim(chunk_split($pending, 4, ' '));
            echo '<p class="hint">1）打开验证器 App，选「手动输入密钥」，填下面这串（或点链接在手机上打开）：</p>'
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
        . '<p class="hint">每次保存都会把改之前的内容留一份。改错了点「回滚到这版」就能恢复，回滚前的版本也会留一份。</p>';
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
        . '<p class="hint">开启后，首页友链区下方会显示友链站的最新文章（自动抓对方 RSS，缓存 6 小时，抓不到就不显示，不影响打开速度）。</p>'
        . '<form method="post"><input type="hidden" name="do" value="friendfeed_toggle"><input type="hidden" name="p" value="friendapps">'
        . '<label class="bk-check" style="display:flex;align-items:center;gap:8px;font-size:13px;color:var(--t2);margin-bottom:12px">'
        . '<input type="checkbox" name="friendfeed_enabled" value="1"' . ($on ? ' checked' : '') . '> 显示友链最新动态</label>'
        . '<button class="mini primary" type="submit">保存</button></form></div>';
}
