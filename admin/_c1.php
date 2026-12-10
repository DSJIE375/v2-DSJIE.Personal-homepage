<?php
/**
 * v3 新增后台模块视图
 * 回收站 / SEO / 邮件通知 / 数据导出 / 在线升级 / 友链申请 / 深度统计 / 后台入口
 * 由 _a3b.php 按 kind 分发调用
 */
require_once __DIR__ . '/../inc/trash.php';
require_once __DIR__ . '/../inc/seo.php';
require_once __DIR__ . '/../inc/export.php';
require_once __DIR__ . '/../inc/friendapps.php';
require_once __DIR__ . '/../inc/adminshell.php';
require_once __DIR__ . '/../inc/schedule.php';

/* ---------------- 回收站 ---------------- */
function view_trash(): void {
    $rows = trash_load();
    $labels = ['works' => '作品', 'essays' => '笔记', 'gallery' => '图库', 'downloads' => '下载',
        'updates' => '动态', 'friends' => '友链', 'messages' => '留言'];

    echo '<div class="panel"><div class="ptop"><h2>回收站 <span class="num">' . count($rows) . ' 条 · 保留 7 天</span></h2>'
        . ($rows ? '<form method="post" onsubmit="return confirm(\'清空回收站后所有内容都无法恢复，确定？\')">'
            . '<input type="hidden" name="do" value="trash_empty"><input type="hidden" name="p" value="trash">'
            . '<button class="mini danger">清空回收站</button></form>' : '')
        . '</div>'
        . '<p class="hint">删除的内容会先进这里，7 天内随时可以恢复；超过 7 天自动清掉。恢复时如果原条目还在，会自动生成一条新记录，不会覆盖现有内容。</p>';

    if (!$rows) {
        echo ui_empty_block('回收站是空的', '在内容管理里删除条目后，会先出现在这里，7 天内可恢复。', 'empty');
        echo '</div>';
        return;
    }
    echo '<table class="tbl"><tr><th>类型</th><th>内容</th><th>删除时间</th><th>剩余</th><th class="ops">操作</th></tr>';
    foreach ($rows as $row) {
        $type = (string)($row['type'] ?? '');
        $item = (array)($row['item'] ?? []);
        $left = trash_days_left($row);
        echo '<tr>'
            . '<td data-label="类型">' . e($labels[$type] ?? $type) . '</td>'
            . '<td data-label="内容">' . e((string)($row['label'] ?? trash_label($type, $item))) . '</td>'
            . '<td data-label="删除时间">' . e((string)($row['deleted_at'] ?? '')) . '</td>'
            . '<td data-label="剩余">' . ($left > 0 ? $left . ' 天' : '即将清理') . '</td>'
            . '<td class="ops">'
            . '<form method="post" class="sortaction"><input type="hidden" name="do" value="trash_restore">'
            . '<input type="hidden" name="p" value="trash"><input type="hidden" name="tid" value="' . e((string)($row['tid'] ?? '')) . '">'
            . '<button class="mini">恢复</button></form>'
            . '<form method="post" class="delf" onsubmit="return confirm(\'彻底删除后无法恢复，确定？\')"><input type="hidden" name="do" value="trash_drop">'
            . '<input type="hidden" name="p" value="trash"><input type="hidden" name="tid" value="' . e((string)($row['tid'] ?? '')) . '">'
            . '<button class="mini danger">彻底删除</button></form>'
            . '</td></tr>';
    }
    echo '</table></div>';
}

/* ---------------- SEO ---------------- */
function view_seo(array $data): void {
    $site = (array)($data['site'] ?? []);
    $pages = (array)($site['seo_pages'] ?? []);
    $base = seo_base_url();
    $root = defined('DSJIE_ROOT') ? DSJIE_ROOT : dirname(__DIR__);
    $sm = is_file($root . '/sitemap.xml') ? (int)filemtime($root . '/sitemap.xml') : 0;
    $rb = is_file($root . '/robots.txt') ? (int)filemtime($root . '/robots.txt') : 0;
    $smCount = 0;
    if ($sm) {
        $xml = (string)@file_get_contents($root . '/sitemap.xml');
        $smCount = substr_count($xml, '<url>');
    }

    echo '<div class="panel"><div class="ptop"><h2>SEO 管理</h2>'
        . '<form method="post"><input type="hidden" name="do" value="seo_generate_now"><input type="hidden" name="p" value="seo">'
        . '<button class="mini">重新生成 sitemap / robots</button></form></div>';

    echo '<div class="v3stats">'
        . '<div class="v3card"><span>站点地址</span><b class="sm">' . ($base !== '' ? e($base) : '未识别') . '</b></div>'
        . '<div class="v3card"><span>sitemap.xml</span><b class="sm">' . ($sm ? date('m-d H:i') . ' · ' . $smCount . ' 条' : '还没生成') . '</b></div>'
        . '<div class="v3card"><span>robots.txt</span><b class="sm">' . ($rb ? date('m-d H:i') : '还没生成') . '</b></div>'
        . '</div>';

    echo '<form method="post" class="fbox"><input type="hidden" name="do" value="seo_save"><input type="hidden" name="p" value="seo">';
    echo '<div class="fldgroup">站点与静态文件</div>';
    echo '<label class="fld"><span>站点网址（生成 sitemap 用；换域名后改这里再点重新生成）</span>'
        . '<input name="site_url" value="' . e((string)($site['site_url'] ?? '')) . '" placeholder="https://example.com"></label>';

    echo '<div class="fldgroup">页面级 SEO（留空 = 用「站点设置」里的默认值）</div>';
    foreach (seo_page_keys() as $key => $label) {
        $p = (array)($pages[$key] ?? []);
        echo '<div class="seo-block"><h3>' . e($label) . '</h3>'
            . '<label class="fld"><span>标题 title</span><input name="seo[' . $key . '][title]" value="' . e((string)($p['title'] ?? '')) . '"></label>'
            . '<label class="fld"><span>关键词 keywords（逗号分隔）</span><input name="seo[' . $key . '][keywords]" value="' . e((string)($p['keywords'] ?? '')) . '"></label>'
            . '<label class="fld"><span>描述 description（建议 80-160 字）</span><textarea name="seo[' . $key . '][desc]" rows="2">' . e((string)($p['desc'] ?? '')) . '</textarea></label>'
            . '</div>';
    }

    echo '<div class="fldgroup">第三方统计（填了自动注入前台，不用改模板）</div>';
    echo '<label class="fld"><span>百度统计 ID（hm.js? 后面那串）</span><input name="stat_baidu" value="' . e((string)($site['stat_baidu'] ?? '')) . '"></label>';
    echo '<label class="fld"><span>Google Analytics 衡量 ID（G-XXXX 或 UA-XXXX）</span><input name="stat_google" value="' . e((string)($site['stat_google'] ?? '')) . '"></label>';
    echo '<label class="fld"><span>Cloudflare Web Analytics Token（可选）</span><input name="stat_cf_analytics" value="' . e((string)($site['stat_cf_analytics'] ?? '')) . '"></label>';
    echo '<div class="fbtns"><button class="btn">保存 SEO 设置</button></div></form>';

    echo '<p class="hint">保存或发布内容时会自动重写 sitemap.xml；内容没变但想手动更新，点上面的「重新生成」。笔记和作品都提供了独立页面（item.php），所以每篇都能被单独收录。</p>';
    echo '</div>';
}

/* ---------------- 邮件通知 ---------------- */
function view_mail(array $data): void {
    $site = (array)($data['site'] ?? []);
    $identity = identity_config();
    $status = smtp_notification_status();
    $to = (string)($identity['mail_notify_to'] ?? '');

    echo '<div class="panel"><div class="ptop"><h2>邮件通知</h2></div>';
    echo '<p class="hint">' . ($status === ''
        ? 'SMTP 已就绪，收件邮箱：' . e($to !== '' ? $to : '未填写')
        : 'SMTP 暂不可用：' . e($status)) . '</p>';
    echo '<p class="hint">SMTP 服务器、账号、授权码在「站点设置 → 邮件通知」里填。这里只控制哪些事件发信。</p>';

    echo '<form method="post" class="fbox"><input type="hidden" name="do" value="mail_save"><input type="hidden" name="p" value="mail">';
    $events = [
        'mail_on_message' => ['新留言', '访客在留言板留言时提醒你'],
        'mail_on_friend' => ['友链申请', '有人提交友链申请时提醒你（带审核入口）'],
        'mail_on_reply' => ['留言回复', '有人回复留言时提醒你'],
        'mail_to_visitor' => ['回复告知访客', '你回复留言时给访客发一封邮件'],
    ];
    echo '<div class="fldgroup">提醒我这些事</div><div class="swrows">';
    foreach ($events as $key => $def) {
        $on = (string)($site[$key] ?? '1') === '1';
        echo '<div class="swrow"><input type="hidden" name="' . e($key) . '" value="0">'
            . '<label class="swtxt" for="sw_' . e($key) . '"><b>' . e($def[0]) . '</b><span>' . e($def[1]) . '</span></label>'
            . '<label class="sw" aria-label="' . e($def[0]) . '">'
            . '<input type="checkbox" id="sw_' . e($key) . '" name="' . e($key) . '" value="1"' . ($on ? ' checked' : '') . '>'
            . '<i aria-hidden="true"></i></label></div>';
    }
    echo '</div>';
    echo '<div class="fbtns"><button class="btn">保存通知设置</button></div></form>';

    echo '<form method="post" class="fbox narrow" style="margin-top:18px"><input type="hidden" name="do" value="mail_test"><input type="hidden" name="p" value="mail">'
        . '<div class="fldgroup">发一封测试邮件</div>'
        . '<label class="fld"><span>收件邮箱（留空 = 用站点设置里的通知邮箱）</span><input name="test_to" placeholder="you@example.com"></label>'
        . '<div class="fbtns"><button class="btn ghost">发送测试邮件</button></div></form>';

    echo '<p class="hint">发信失败最常见的原因：授权码过期、端口被主机封（465/587 都试试）、发件邮箱和 SMTP 账号不一致。后台保存留言/回复时如果发信失败会直接提示原因。</p>';
    echo '</div>';
}

/* ---------------- 数据导出 ---------------- */
function view_export(array $data): void {
    $counts = export_counts($data);
    echo '<div class="panel"><div class="ptop"><h2>数据导出</h2></div>'
        . '<p class="hint">选好内容和格式，点导出就会下载。JSON 是完整字段（换站可直接导入），CSV 用 Excel 打开不乱码，Markdown 适合把笔记搬去别的写作工具。留言导出时邮箱会自动打码。</p>'
        . '<form method="get" action="index.php" class="fbox">'
        . '<input type="hidden" name="p" value="export"><input type="hidden" name="download" value="1">'
        . '<div class="fldgroup">选择内容</div><div class="exp-grid">';
    foreach (export_types() as $key => $label) {
        echo '<label class="exp-item"><input type="checkbox" name="types[]" value="' . $key . '"' . ($key === 'essays' ? ' checked' : '') . '>'
            . '<span>' . e($label) . '</span><b>' . (int)($counts[$key] ?? 0) . '</b></label>';
    }
    echo '</div><label class="fld"><span>格式</span><select name="fmt">';
    foreach (export_formats() as $k => $v) echo '<option value="' . $k . '">' . e($v) . '</option>';
    echo '</select></label><div class="fbtns"><button class="btn">导出并下载</button></div></form>';

    echo '<div class="fldgroup">整站数据都在哪</div>'
        . '<p class="hint">内容：data/content.json · 账号：data/admin.json · 身份与 SMTP：data/identity.php · 歌单：data/music.json · 回收站：data/trash.json · 点赞：data/likes.json<br>'
        . '图片：uploads/ · 附件与安装包：files/ · 音频：uploads/music/<br>'
        . '整站搬家 = 打包整个目录（或用「备份恢复」勾选包含 uploads），到新站解压覆盖即可。</p>';
    echo '</div>';
}

/* ---------------- 一键在线升级（2.8.2：不再是独立模块，并入「版本与升级」） ---------------- */
function view_upgrade_block(): void {
    require_once __DIR__ . '/../inc/upgrade.php';
    $current = release_current_version();
    $state = upgrade_state();
    $points = upgrade_rollback_points();
    $meta = release_meta();

    echo '<div class="fldgroup">一键在线升级</div>';

    echo '<div class="v3stats">'
        . '<div class="v3card"><span>当前版本</span><b>' . e($current) . '</b></div>'
        . '<div class="v3card"><span>发布仓库</span><b class="sm">' . e(release_repo()) . '</b></div>'
        . '<div class="v3card"><span>最近检查</span><b class="sm">' . e((string)($meta['checked_at'] ?: '还没检查过')) . '</b></div>'
        . '</div>';

    echo '<div class="upbox">'
        . '<form method="post" style="display:inline">'
        . '<input type="hidden" name="do" value="upgrade_check"><input type="hidden" name="p" value="release">'
        . '<button class="btn">检查更新</button></form> '
        . '<form method="post" style="display:inline" onsubmit="return confirm(\'会先自动备份 data/，再覆盖程序文件。确定现在升级？\')">'
        . '<input type="hidden" name="do" value="upgrade_run"><input type="hidden" name="p" value="release">'
        . '<button class="btn primary">一键升级到最新版</button></form>'
        . '<span class="hint">升级只覆盖程序文件；data/、uploads/、files/、config.php 一个字节都不动。</span></div>';

    if (!empty($meta['remote_version'])) {
        echo '<p class="hint">远端最新版本：<b>' . e((string)$meta['remote_version']) . '</b>'
            . (release_is_newer((string)$meta['remote_version'], $current) ? ' · 有新版本可用' : ' · 已是最新') . '</p>';
    }
    if (!empty($meta['last_error'])) {
        echo '<p class="hint">上次检查失败：' . e((string)$meta['last_error']) . '</p>';
    }

    echo '<div class="fldgroup">升级包上传（服务器连不上 GitHub 时用这个）</div>'
        . '<form method="post" enctype="multipart/form-data" class="fbox narrow">'
        . '<input type="hidden" name="do" value="upgrade_upload"><input type="hidden" name="p" value="release">'
        . '<label class="fld"><span>选择升级包（.zip）</span><input type="file" name="pkg" accept=".zip" required></label>'
        . '<label class="fld"><span>SHA256（可选，填了就校验）</span><input name="sha256" placeholder="发布页 SHA256SUMS.txt 里的值"></label>'
        . '<div class="fbtns"><button class="btn">上传并升级</button></div></form>';

    if (!empty($state['at'])) {
        echo '<div class="fldgroup">上次升级记录</div><p class="hint">'
            . e((string)$state['at']) . ' · 从 ' . e((string)$state['from']) . ' 到 ' . e((string)$state['to'])
            . ' · ' . e((string)$state['message']) . '</p>';
    }

    echo '<div class="fldgroup">回滚点</div>';
    if (!$points) {
        echo '<p class="hint">还没有回滚点。每次一键升级前会自动在 data/backups/ 里留一份被覆盖文件的副本。</p>';
    } else {
        echo '<table class="tbl"><tr><th>时间</th><th>目录</th><th class="ops">操作</th></tr>';
        foreach (array_slice($points, 0, 8) as $p) {
            echo '<tr><td data-label="时间">' . e($p['at']) . '</td><td data-label="目录">' . e($p['name']) . '</td>'
                . '<td class="ops"><form method="post" onsubmit="return confirm(\'把这批程序文件还原成升级前的版本？数据不会被改动。\')">'
                . '<input type="hidden" name="do" value="upgrade_rollback"><input type="hidden" name="p" value="release">'
                . '<input type="hidden" name="dir" value="' . e($p['dir']) . '"><button class="mini danger">回滚到这一版</button></form></td></tr>';
        }
        echo '</table>';
    }

    echo '<p class="hint">命令行方式仍然可用：<code>php tools/apply-update.php 升级包.zip --backup</code>。'
        . '后台目录改名过的话，升级包里 admin/ 会自动落到你的新目录。</p>';
}

/* ---------------- 友链申请 ---------------- */
function view_friendapps(): void {
    $rows = fa_load();
    $pending = array_values(array_filter($rows, static function ($r) { return ($r['status'] ?? '') === 'pending'; }));
    $others = array_values(array_filter($rows, static function ($r) { return ($r['status'] ?? '') !== 'pending'; }));

    echo '<div class="panel"><div class="ptop"><h2>友链申请 <span class="num">待审核 ' . count($pending) . ' 条</span></h2></div>'
        . '<p class="hint">申请入口：前台「友链」板块的「申请友链」按钮，或直接发 <code>friend-apply.php</code> 这个地址给朋友。审核通过后会自动写进友链列表。</p>';

    if (!$pending) {
        echo ui_empty_block('没有待审核的申请', '有人提交申请后会出现在这里，同时（开启邮件通知时）会发一封邮件提醒你。', 'empty');
    } else {
        echo '<table class="tbl"><tr><th>站点</th><th>网址</th><th>简介</th><th>时间</th><th class="ops">审核</th></tr>';
        foreach ($pending as $r) {
            echo '<tr><td data-label="站点">' . e((string)$r['name']) . '</td>'
                . '<td data-label="网址"><a href="' . e((string)$r['url']) . '" target="_blank" rel="noopener">' . e(mb_substr((string)$r['url'], 0, 40, 'UTF-8')) . '</a></td>'
                . '<td data-label="简介">' . e((string)($r['desc'] ?? '')) . '</td>'
                . '<td data-label="时间">' . e((string)($r['time'] ?? '')) . '</td>'
                . '<td class="ops">'
                . '<form method="post" class="sortaction"><input type="hidden" name="do" value="fa_review">'
                . '<input type="hidden" name="p" value="friendapps"><input type="hidden" name="id" value="' . e((string)$r['id']) . '">'
                . '<input type="hidden" name="status" value="approved"><button class="mini">通过并展示</button></form>'
                . '<form method="post" class="sortaction"><input type="hidden" name="do" value="fa_review">'
                . '<input type="hidden" name="p" value="friendapps"><input type="hidden" name="id" value="' . e((string)$r['id']) . '">'
                . '<input type="hidden" name="status" value="rejected"><button class="mini ghost">拒绝</button></form>'
                . '<form method="post" class="delf"><input type="hidden" name="do" value="fa_delete">'
                . '<input type="hidden" name="p" value="friendapps"><input type="hidden" name="id" value="' . e((string)$r['id']) . '">'
                . '<button class="mini danger">删除</button></form>'
                . '</td></tr>';
        }
        echo '</table>';
    }

    if ($others) {
        echo '<h3 class="sub" style="margin-top:24px">已处理</h3><table class="tbl"><tr><th>站点</th><th>网址</th><th>状态</th><th>时间</th><th class="ops">操作</th></tr>';
        foreach (array_slice($others, 0, 50) as $r) {
            $st = (string)($r['status'] ?? '');
            echo '<tr><td data-label="站点">' . e((string)$r['name']) . '</td>'
                . '<td data-label="网址">' . e(mb_substr((string)($r['url'] ?? ''), 0, 40, 'UTF-8')) . '</td>'
                . '<td data-label="状态">' . ($st === 'approved' ? '已通过' : '已拒绝') . '</td>'
                . '<td data-label="时间">' . e((string)($r['time'] ?? '')) . '</td>'
                . '<td class="ops"><form method="post" class="delf"><input type="hidden" name="do" value="fa_delete">'
                . '<input type="hidden" name="p" value="friendapps"><input type="hidden" name="id" value="' . e((string)$r['id']) . '">'
                . '<button class="mini danger">删除</button></form></td></tr>';
        }
        echo '</table>';
    }
    echo '</div>';
}

/* ---------------- 后台入口（2.8.2：并入「站点设置」，不再单开模块） ---------------- */
function view_admin_access_block(): void {
    $dir = admin_dir_name();
    $root = defined('DSJIE_ROOT') ? DSJIE_ROOT : dirname(__DIR__);
    $writable = is_writable($root);

    echo '<div class="fldgroup">后台入口（隐藏登录地址）</div>';
    echo '<div class="v3stats"><div class="v3card"><span>当前后台地址</span><b class="sm">' . e(admin_dir_url()) . '</b></div>'
        . '<div class="v3card"><span>站点根目录可写</span><b class="sm">' . ($writable ? '是' : '否（改名需要可写）') . '</b></div></div>';

    echo '<p class="hint">改名后 <code>/admin/</code> 就不存在了，扫描器扫不到后台入口。'
        . '改名会真实移动服务器上的目录，并自动更新 config.php；配置写不进去时会把目录改回来，不会把你锁在外面。'
        . '忘了新地址就打开站点根目录的 config.php 看 <code>ADMIN_DIR</code>。</p>';

    echo '<form method="post" class="fbox narrow" onsubmit="return confirm(\'确认修改后台地址？改完要用新地址登录。\')">'
        . '<input type="hidden" name="do" value="adminshell_change"><input type="hidden" name="p" value="site">'
        . '<label class="fld"><span>新的后台目录名（字母/数字/下划线/短横线，2-32 位）</span>'
        . '<input name="new_dir" value="" placeholder="例如 my-panel-2026" required pattern="[A-Za-z0-9_\\-]{2,32}"></label>'
        . '<div class="fbtns"><button class="btn">修改后台地址</button></div></form>';

    echo '<ul class="v3ul">'
        . '<li>后台登录密码设长一点（12 位以上，别用生日/QQ 号）。</li>'
        . '<li>服务器上给 config.php 和 data/ 收紧权限（755 目录 / 604 文件），别用 777。</li>'
        . '<li>改完名后到「SEO 管理」重新生成 robots.txt，Disallow 会自动写成新目录。</li>'
        . '<li>装个 CDN 或 WAF 限制后台路径的访问频率，能挡掉大部分撞库。</li>'
        . '</ul>';
}
