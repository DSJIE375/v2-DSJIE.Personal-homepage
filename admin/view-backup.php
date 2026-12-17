<?php
/**
 * 后台 · 数据备份与恢复中心（kind = backup）
 * ------------------------------------------------------------------
 * 备份：站点数据（content / 账号 / 身份 / 版本 / 隐私配置）或含上传文件
 * 恢复：先自动做一份「恢复前快照」，再按白名单写回，误操作可退回
 * 清理：过期访问日志、统计事件、缩略图缓存、限流记录、旧备份
 * 隐私：访客提示开关、数据保留天数、是否允许访客退出统计
 */
require_once __DIR__ . '/../inc/backup.php';
require_once __DIR__ . '/../inc/security.php';
require_once __DIR__ . '/../inc/media.php';
require_once __DIR__ . '/../inc/ui.php';

/** POST 处理 */
function admin_post_backup(string $do, array &$data, string $m): ?string {
    if ($do === 'backup_create') {
        $full = !empty($_POST['with_uploads']);
        $r = backup_create($full, '');
        return $r['msg'];
    }
    if ($do === 'backup_restore') {
        $name = (string)($_POST['name'] ?? '');
        $r = backup_restore($name);
        if ($r['ok'] && !empty($r['snapshot'])) {
            return $r['msg'] . '（恢复前快照：' . $r['snapshot'] . '）';
        }
        return $r['msg'];
    }
    if ($do === 'backup_delete') {
        $name = (string)($_POST['name'] ?? '');
        return backup_delete($name) ? '备份已删除' : '删除失败：文件不存在';
    }
    if ($do === 'backup_cleanup') {
        $cfg = privacy_config();
        $pr = privacy_prune((int)($cfg['retention_days'] ?? 180), (int)($cfg['analytics_retention_days'] ?? 90));
        $thumbs = media_prune_thumbs(45);
        $rl = sec_rate_prune(3600);
        $bk = backup_prune(10);
        return '清理完成：访问日志 ' . $pr['visits'] . ' 条、统计事件 ' . $pr['events'] . ' 条、缩略图 ' . $thumbs . ' 张、限流记录 ' . $rl . ' 条、旧备份 ' . $bk . ' 份';
    }
    if ($do === 'backup_privacy') {
        $ok = privacy_save([
            'notice_enabled' => !empty($_POST['notice_enabled']) ? '1' : '0',
            'notice_text' => mb_substr(trim(strip_tags((string)($_POST['notice_text'] ?? ''))), 0, 200, 'UTF-8'),
            'retention_days' => (string)max(7, min(3650, (int)($_POST['retention_days'] ?? 180))),
            'analytics_retention_days' => (string)max(7, min(3650, (int)($_POST['analytics_retention_days'] ?? 90))),
            'allow_optout' => !empty($_POST['allow_optout']) ? '1' : '0',
        ]);
        return $ok ? '隐私设置已保存' : '保存失败：data/ 目录不可写';
    }
    return null;
}

/** 下载备份（需登录，由 layout.php 在输出前调用） */
function backup_download(): void {
    while (ob_get_level() > 0) { @ob_end_clean(); }
    if (empty($_SESSION['admin'])) {
        http_response_code(403);
        exit('Forbidden');
    }
    $name = (string)($_GET['download'] ?? '');
    $path = backup_resolve($name);
    if ($path === null) {
        http_response_code(404);
        exit('备份不存在');
    }
    if (headers_sent()) exit;
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . basename($path) . '"');
    header('Content-Length: ' . (string)filesize($path));
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    @readfile($path);
    exit;
}

/** 主视图 */
function view_backup(): void {
    $list = backup_list();
    $usage = backup_usage();
    $cfg = privacy_config();
    $cache = media_cache_size();
    $last = $list ? $list[0] : null;

    echo '<style>
.bk-head{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin-bottom:16px;}
.bk-card{background:var(--tint);border:1px solid var(--border);border-radius:14px;padding:12px 15px;}
.bk-card span{font-size:12px;color:var(--t3);}
.bk-card b{display:block;font-size:19px;color:var(--t1);margin-top:4px;line-height:1.25;}
.bk-card b.sm{font-size:13px;font-weight:600;line-height:1.5;margin-top:6px;}
.bk-sec{border:1px solid var(--border);border-radius:16px;padding:16px 18px;margin-bottom:16px;background:var(--card);}
.bk-sec h3{font-size:14px;color:var(--t1);margin:0 0 10px;display:flex;align-items:center;gap:8px;flex-wrap:wrap;}
.bk-sec h3 span{font-size:11.5px;color:var(--t3);font-weight:400;}
.bk-btns{display:flex;gap:9px;flex-wrap:wrap;align-items:center;}
.bk-row{display:flex;align-items:center;gap:12px;padding:11px 0;border-bottom:1px solid var(--border);flex-wrap:wrap;}
.bk-row:last-child{border-bottom:0;}
.bk-name{font:600 12.5px/1.5 ui-monospace,Consolas,monospace;color:var(--t1);word-break:break-all;flex:1;min-width:180px;}
.bk-meta{font-size:11.5px;color:var(--t3);white-space:nowrap;}
.bk-tag{font-size:10.5px;border:1px solid var(--border);border-radius:5px;padding:2px 6px;color:var(--t3);white-space:nowrap;}
.bk-tag.full{color:var(--t1);border-color:var(--t1);}
.bk-acts{display:flex;gap:7px;flex-wrap:wrap;}
.mini{font-size:12px;border:1px solid var(--border);border-radius:8px;padding:5px 11px;color:var(--t2);background:transparent;cursor:pointer;text-decoration:none;white-space:nowrap;}
.mini:hover{color:var(--t1);border-color:var(--t1);}
.mini.danger{color:var(--danger);border-color:var(--danger);}
.mini.primary{background:var(--t1);color:var(--btntx);border-color:transparent;}
.bk-fld{display:flex;flex-direction:column;gap:5px;margin-bottom:12px;}
.bk-fld label{font-size:12px;color:var(--t3);}
.bk-fld input[type=text],.bk-fld input[type=number]{height:36px;border:1px solid var(--border);border-radius:9px;background:var(--card);color:var(--t1);font-size:13px;padding:0 10px;outline:none;max-width:240px;}
.bk-fld textarea{min-height:70px;border:1px solid var(--border);border-radius:9px;background:var(--card);color:var(--t1);font-size:13px;padding:9px 10px;outline:none;resize:vertical;line-height:1.7;}
.bk-fld input:focus,.bk-fld textarea:focus{border-color:var(--t1);}
.bk-check{display:flex;align-items:center;gap:8px;font-size:12.5px;color:var(--t2);margin-bottom:8px;}
.bk-check input{accent-color:var(--t1);width:16px;height:16px;}
.bk-note{font-size:11.5px;color:var(--t3);line-height:1.75;margin:8px 0 0;}
.bk-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;}
@media (max-width:640px){
  .bk-row{gap:8px;}
  .bk-name{flex-basis:100%;}
}
</style>';

    echo '<div class="panel"><div class="ptop"><h2>数据备份与恢复 <span class="num">保留最近 10 份</span></h2></div>';

    echo '<div class="bk-head">'
        . '<div class="bk-card"><span>备份数量</span><b>' . (int)$usage['count'] . '</b></div>'
        . '<div class="bk-card"><span>占用空间</span><b>' . backup_human((int)$usage['bytes']) . '</b></div>'
        . '<div class="bk-card"><span>最近一次备份</span><b class="sm">' . ($last ? date('Y-m-d H:i', (int)$last['time']) : '还没有备份') . '</b></div>'
        . '<div class="bk-card"><span>缩略图缓存</span><b class="sm">' . (int)$cache['count'] . ' 张 · ' . backup_human((int)$cache['bytes']) . '</b></div>'
        . '</div>';

    // 备份操作
    echo '<div class="bk-sec"><h3>立即备份 <span>数据文件很小，含上传文件的备份受 200MB 上限保护</span></h3>'
        . '<form method="post" style="display:inline"><input type="hidden" name="do" value="backup_create"><input type="hidden" name="p" value="backup">'
        . '<button class="mini primary" type="submit">备份站点数据</button></form>'
        . '<form method="post" style="display:inline;margin-left:8px" onsubmit="return confirm(\'包含 uploads 与 files 目录，文件较多时需要等待一会儿，继续？\')">'
        . '<input type="hidden" name="do" value="backup_create"><input type="hidden" name="p" value="backup"><input type="hidden" name="with_uploads" value="1">'
        . '<button class="mini" type="submit">备份数据 + 上传文件</button></form>'
        . '<p class="bk-note">备份包含：站点内容、账号、身份与 SMTP 配置、版本日志、隐私设置、自定义垃圾词。备份文件存放在 data/backups/，只能登录后台下载。</p>'
        . '</div>';

    // 列表
    echo '<div class="bk-sec"><h3>备份记录 <span>恢复会先自动存一份当前状态</span></h3>';
    if (!$list) {
        echo ui_empty_block('还没有备份', '点上面的「备份站点数据」创建第一份。', 'file');
    } else {
        foreach ($list as $b) {
            echo '<div class="bk-row">'
                . '<span class="bk-name">' . e($b['name']) . '</span>'
                . '<span class="bk-tag' . (strpos($b['name'], '_full_') !== false ? ' full' : '') . '">' . e($b['type']) . '</span>'
                . '<span class="bk-meta">' . backup_human((int)$b['bytes']) . ' · ' . date('Y-m-d H:i', (int)$b['time']) . '</span>'
                . '<span class="bk-acts">'
                . '<a class="mini" href="index.php?p=backup&download=' . rawurlencode($b['name']) . '">下载</a>'
                . '<form method="post" style="display:inline" onsubmit="return confirm(\'恢复这个备份？当前数据会先自动存一份快照。\')">'
                . '<input type="hidden" name="do" value="backup_restore"><input type="hidden" name="p" value="backup">'
                . '<input type="hidden" name="name" value="' . e($b['name']) . '"><button class="mini" type="submit">恢复</button></form>'
                . '<form method="post" style="display:inline" onsubmit="return confirm(\'删除这个备份文件？\')">'
                . '<input type="hidden" name="do" value="backup_delete"><input type="hidden" name="p" value="backup">'
                . '<input type="hidden" name="name" value="' . e($b['name']) . '"><button class="mini danger" type="submit">删除</button></form>'
                . '</span></div>';
        }
    }
    echo '</div>';

    feat_autobackup_admin_html();

    // 清理
    echo '<div class="bk-sec"><h3>数据清理 <span>按保留期删除旧记录，不影响现有内容</span></h3>'
        . '<div class="bk-btns"><form method="post" onsubmit="return confirm(\'按保留期清理过期日志、事件、缩略图与限流记录，继续？\')">'
        . '<input type="hidden" name="do" value="backup_cleanup"><input type="hidden" name="p" value="backup">'
        . '<button class="mini" type="submit">立即清理过期数据</button></form>'
        . '<span class="bk-meta">访问日志保留 ' . (int)$cfg['retention_days'] . ' 天 · 统计事件保留 ' . (int)$cfg['analytics_retention_days'] . ' 天</span></div>'
        . '<p class="bk-note">清理内容包括：超过保留期的访问日志与点击事件、45 天未使用的缩略图缓存、失效的频率限制记录，以及第 10 份之后的旧备份。站点内容、留言与上传文件不会被删除。</p>'
        . '</div>';

    // 隐私设置
    echo '<div class="bk-sec"><h3>访客隐私设置 <span>影响前台首次访问提示与隐私说明页</span></h3>'
        . '<form method="post"><input type="hidden" name="do" value="backup_privacy"><input type="hidden" name="p" value="backup">'
        . '<label class="bk-check"><input type="checkbox" name="notice_enabled" value="1"' . ($cfg['notice_enabled'] === '1' ? ' checked' : '') . '> 首次访问显示隐私提示条</label>'
        . '<label class="bk-check"><input type="checkbox" name="allow_optout" value="1"' . ($cfg['allow_optout'] === '1' ? ' checked' : '') . '> 允许访客一键退出匿名统计</label>'
        . '<div class="bk-fld"><label>提示文案（最多 200 字，访客看到的那一句）</label>'
        . '<textarea name="notice_text" maxlength="200">' . e((string)$cfg['notice_text']) . '</textarea></div>'
        . '<div class="bk-grid">'
        . '<div class="bk-fld"><label>访问日志保留（天）</label><input type="number" name="retention_days" min="7" max="3650" value="' . (int)$cfg['retention_days'] . '"></div>'
        . '<div class="bk-fld"><label>统计事件保留（天）</label><input type="number" name="analytics_retention_days" min="7" max="3650" value="' . (int)$cfg['analytics_retention_days'] . '"></div>'
        . '</div>'
        . '<div class="bk-btns"><button class="mini primary" type="submit">保存隐私设置</button>'
        . '<a class="mini" href="../privacy.php" target="_blank" rel="noopener">查看隐私说明页 ↗</a></div>'
        . '<p class="bk-note">提示开关和文案控制首页首次访问时显示的隐私提示条；访客确认后本机不再重复显示（测试时可清除浏览器的 <code>dsjie_privacy_ack</code>，或使用无痕窗口）。保留天数显示在 <code>privacy.php</code>，允许退出统计会控制隐私说明页上的退出按钮。</p>'
        . '</form></div>';

    echo '</div>';
}
