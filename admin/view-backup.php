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
        $r = backup_restore($name, (string)($_POST['backup_password'] ?? ''));
        if (!empty($r['snapshot']) && strpos($r['msg'], (string)$r['snapshot']) === false) {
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
    $statsRetention = load_data()['site']['stats_retention_days'] ?? null;
        // 统计保留天数（site.stats_retention_days）设过就以它为准：0 = 永久保留、不清理日志与事件；
        // 没设过的老站保持原行为（隐私设置里的两个保留天数）。自动清理仍走 privacy.json，见报告说明。
        if (isset($data['site']['stats_retention_days'])) {
            $statsDays = (int)$data['site']['stats_retention_days'];
            $pr = $statsDays === 0
                ? ['visits' => 0, 'events' => 0]
                : privacy_prune($statsDays, $statsDays);
        } else {
            $pr = privacy_prune((int)($cfg['retention_days'] ?? 180), (int)($cfg['analytics_retention_days'] ?? 90));
        }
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
        // 统计保留天数存 site 字段（默认 365，0 = 永久保留）
        if (!isset($data['site']) || !is_array($data['site'])) $data['site'] = [];
        $data['site']['stats_retention_days'] = (string)max(0, min(3650, (int)($_POST['stats_retention_days'] ?? 365)));
        $data['site']['footprints_enabled'] = !empty($_POST['footprints_enabled']) ? '1' : '0';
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

/**
 * 恢复前预览摘要（B13）：只流式扫 zip 本地文件头，不把整包读进内存；
 * 仅 data/content.json（小于 5MB 时）解出来数条目。加密备份无法预览内容。
 * 返回 null = 备份不存在/名称不合法。
 */
function backup_preview_summary(string $name): ?array {
    $path = backup_resolve($name);
    if ($path === null) return null;
    $out = [
        'name' => $name,
        'bytes' => (int)@filesize($path),
        'time' => (int)@filemtime($path),
        'type' => strpos($name, '_full_') !== false ? '含上传文件' : '仅数据',
        'encrypted' => backup_is_encrypted_name($name),
        'entries' => 0,
        'data_files' => [],
        'upload_files' => 0,
        'upload_bytes' => 0,
        'counts' => null,
        'site_name' => '',
    ];
    // 文件名里的时间比 mtime 更准（拷贝备份时 mtime 会变）
    if (preg_match('/^backup_(\d{4})(\d{2})(\d{2})_(\d{2})(\d{2})(\d{2})_/', $name, $tm)) {
        $ts = strtotime($tm[1] . '-' . $tm[2] . '-' . $tm[3] . ' ' . $tm[4] . ':' . $tm[5] . ':' . $tm[6]);
        if ($ts !== false) $out['time'] = $ts;
    }
    if ($out['encrypted']) return $out;
    $fh = @fopen($path, 'rb');
    if (!$fh) return $out;
    while (!feof($fh)) {
        $sig = fread($fh, 4);
        if ($sig === false || strlen($sig) < 4 || $sig !== "PK\x03\x04") break;
        $h = fread($fh, 26);
        if ($h === false || strlen($h) < 26) break;
        $p = unpack('vver/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vsize/vnameLen/vextraLen', $h);
        $entryName = $p['nameLen'] > 0 ? (string)fread($fh, $p['nameLen']) : '';
        if ($p['extraLen'] > 0) fseek($fh, (int)$p['extraLen'], SEEK_CUR);
        $csize = (int)$p['csize'];
        $usize = (int)$p['size'];
        $out['entries']++;
        $entryName = str_replace('\\', '/', $entryName);
        if (strpos($entryName, 'data/') === 0) {
            $out['data_files'][] = basename($entryName);
        } elseif (preg_match('#^(uploads|files)/#', $entryName)) {
            $out['upload_files']++;
            $out['upload_bytes'] += $usize;
        }
        if ($entryName === 'data/content.json' && $csize > 0 && $csize <= 5 * 1048576) {
            $raw = (string)fread($fh, $csize);
            $json = (int)$p['method'] === 8 ? @gzinflate($raw) : $raw;
            if (is_string($json) && $json !== '') {
                $json = preg_replace('/^<\?php exit;\/\//', '', trim($json)) ?? $json;
                $decoded = json_decode($json, true);
                if (is_array($decoded)) {
                    $counts = [];
                    foreach (['works' => '作品', 'essays' => '笔记', 'gallery' => '图库', 'updates' => '动态',
                              'downloads' => '下载', 'friends' => '友链', 'messages' => '留言'] as $k => $label) {
                        $counts[$label] = is_array($decoded[$k] ?? null) ? count($decoded[$k]) : 0;
                    }
                    $out['counts'] = $counts;
                    $out['site_name'] = (string)($decoded['site']['name'] ?? '');
                }
            }
        } else {
            fseek($fh, $csize, SEEK_CUR);
        }
        if ($out['entries'] > 5000) break;
    }
    fclose($fh);
    return $out;
}

/** 主视图 */
function view_backup(): void {
    $list = backup_list();
    $usage = backup_usage();
    $cfg = privacy_config();
    $siteCfg = (array)(load_data()['site'] ?? []);
    $statsRetention = $siteCfg['stats_retention_days'] ?? null;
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
.bk-fld label{font-size:13.5px;font-weight:700;color:var(--t1);}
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
        . '<form method="post" style="display:inline;margin-left:8px" data-confirm="备份数据和上传文件？包含 uploads 与 files 目录，文件较多时需要等待一会儿。" data-confirm-ok="确定备份">'
        . '<input type="hidden" name="do" value="backup_create"><input type="hidden" name="p" value="backup"><input type="hidden" name="with_uploads" value="1">'
        . '<button class="mini" type="submit">备份数据 + 上传文件</button></form>'
        . '<p class="bk-note">备份包含站点内容与全部配置，文件仅供登录后台后下载。</p>'
        . '</div>';


    // 恢复前预览（B13）：先看清这份备份是什么时候的、里面有多少内容，确认后才恢复
    $previewName = (string)($_GET['restore_preview'] ?? '');
    if ($previewName !== '') {
        $pv = backup_preview_summary($previewName);
        echo '<div class="bk-sec" id="restore-preview"><h3>恢复前预览 <span>确认无误再点恢复</span></h3>';
        if ($pv === null) {
            echo '<p class="bk-note">这份备份不存在或名称不合法，可能已经被删除。</p>'
                . '<div class="bk-btns"><a class="mini" href="index.php?p=backup">返回备份记录</a></div>';
        } else {
            echo '<p class="bk-note" style="margin-top:0">备份时间：<b>' . date('Y-m-d H:i:s', (int)$pv['time']) . '</b>'
                . ' · 类型：' . e($pv['type']) . ($pv['encrypted'] ? '（加密）' : '')
                . ' · 大小：' . backup_human((int)$pv['bytes'])
                . '<br>文件：<code>' . e($pv['name']) . '</code></p>';
            if ($pv['encrypted']) {
                echo '<p class="bk-note">这是加密备份，输入口令前不显示条目数。口令正确后将解密并恢复。</p>';
            } else {
                echo '<p class="bk-note">包内共 ' . (int)$pv['entries'] . ' 个文件'
                    . ($pv['data_files'] ? '，数据文件：' . e(implode('、', $pv['data_files'])) : '')
                    . ($pv['upload_files'] > 0 ? '；上传文件 ' . (int)$pv['upload_files'] . ' 个（' . backup_human((int)$pv['upload_bytes']) . '）' : '')
                    . '。</p>';
                if (is_array($pv['counts'])) {
                    $parts = [];
                    foreach ($pv['counts'] as $label => $n) $parts[] = $label . ' ' . $n . ' 条';
                    echo '<p class="bk-note">内容概要' . ($pv['site_name'] !== '' ? '（站点名：' . e($pv['site_name']) . '）' : '')
                        . '：' . e(implode(' · ', $parts)) . '。恢复后站点会回到这份备份时的样子。</p>';
                } else {
                    echo '<p class="bk-note">无法读取内容概要（content.json 过大或已损坏）。恢复时将再次校验，损坏则中止。</p>';
                }
            }
            echo '<form method="post" data-confirm="恢复这份备份？当前数据会先自动存一份快照，恢复错了还能退回。" data-confirm-ok="确定恢复">'
                . '<input type="hidden" name="do" value="backup_restore"><input type="hidden" name="p" value="backup">'
                . '<input type="hidden" name="name" value="' . e($pv['name']) . '">';
            if ($pv['encrypted']) {
                echo '<div class="bk-fld"><label>备份口令（加密备份必填）</label>'
                    . '<input type="password" name="backup_password" autocomplete="off" required></div>';
            }
            echo '<div class="bk-btns"><button class="mini primary" type="submit">恢复这份备份</button>'
                . '<a class="mini" href="index.php?p=backup">取消，不恢复了</a></div></form>';
        }
        echo '</div>';
    }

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
                . '<a class="mini" href="index.php?p=backup&amp;restore_preview=' . rawurlencode($b['name']) . '#restore-preview">恢复</a>'
                . '<form method="post" style="display:inline" data-confirm="删除这个备份文件？删除后无法恢复。">'
                . '<input type="hidden" name="do" value="backup_delete"><input type="hidden" name="p" value="backup">'
                . '<input type="hidden" name="name" value="' . e($b['name']) . '"><button class="mini danger" type="submit">删除</button></form>'
                . '</span></div>';
        }
    }
    echo '</div>';

    feat_autobackup_admin_html();

    // 清理
    echo '<div class="bk-sec"><h3>数据清理 <span>按保留期删除旧记录，不影响现有内容</span></h3>'
        . '<div class="bk-btns"><form method="post" data-confirm="按保留期清理过期日志、事件、缩略图与限流记录？清理后无法恢复。">'
        . '<input type="hidden" name="do" value="backup_cleanup"><input type="hidden" name="p" value="backup">'
        . '<button class="mini" type="submit">立即清理过期数据</button></form>'
        . '<span class="bk-meta">访问日志保留 ' . (int)$cfg['retention_days'] . ' 天 · 统计事件保留 ' . (int)$cfg['analytics_retention_days'] . ' 天</span></div>'
        . '<p class="bk-note">清理过期日志、缓存及旧备份。站点内容、留言与上传文件不受影响。</p>'
        . '</div>';

    // 隐私设置
    echo '<div class="bk-sec"><h3>访客隐私设置 <span>影响前台首次访问提示与隐私说明页</span></h3>'
        . '<form method="post"><input type="hidden" name="do" value="backup_privacy"><input type="hidden" name="p" value="backup">'
        . '<label class="bk-check"><input type="checkbox" name="notice_enabled" value="1" data-instant="privacy:notice_enabled"' . ($cfg['notice_enabled'] === '1' ? ' checked' : '') . '> 首次访问显示隐私提示条</label>'
        . '<label class="bk-check"><input type="checkbox" name="allow_optout" value="1" data-instant="privacy:allow_optout"' . ($cfg['allow_optout'] === '1' ? ' checked' : '') . '> 允许访客一键退出匿名统计</label>'
        . '<label class="bk-check"><input type="checkbox" name="footprints_enabled" value="1" data-instant="site:footprints_enabled"' . ((string)($siteCfg['footprints_enabled'] ?? '1') !== '0' ? ' checked' : '') . '> 在距离地图里显示访客足迹（按累计浏览次数统计，只显示城市汇总）</label>'
        . '<div class="bk-fld"><label>提示文案（最多 200 字，访客看到的那一句）</label>'
        . '<textarea name="notice_text" maxlength="200" data-instant="privacy:notice_text">' . e((string)$cfg['notice_text']) . '</textarea></div>'
        . '<div class="bk-grid">'
        . '<div class="bk-fld"><label>访问日志保留（天）</label><input type="number" name="retention_days" min="7" max="3650" value="' . (int)$cfg['retention_days'] . '" data-instant="privacy:retention_days"></div>'
        . '<div class="bk-fld"><label>统计事件保留（天）</label><input type="number" name="analytics_retention_days" min="7" max="3650" value="' . (int)$cfg['analytics_retention_days'] . '" data-instant="privacy:analytics_retention_days"></div>'
        . '<div class="bk-fld"><label>统计保留天数（访问日志+统计事件，0 = 永久保留）</label><input type="number" name="stats_retention_days" min="0" max="3650" value="' . ($statsRetention === null ? 365 : (int)$statsRetention) . '" data-instant="privacy:stats_retention_days"></div>'
        . '</div>'
        . '<p class="bk-note">默认保留 365 天，填 0 为永久保留。</p>'
        . '<div class="bk-btns">' . '<button type="button" class="mini" data-admin-reset=\'' . e(json_encode([
            'title' => '恢复「访客隐私设置」默认？',
            'desc' => "将改动以下设置，并自动保存：\n· 首次访问隐私提示条 → 显示\n· 允许访客退出匿名统计 → 允许\n· 访客足迹 → 显示\n· 提示文案 → 恢复默认句\n· 访问日志保留 → 180 天\n· 统计事件保留 → 90 天\n· 统计保留天数 → 365 天\n\n已有日志和统计数据不会被删除，只是之后的自动清理按新天数算。",
            'set' => [
                ['[data-instant="privacy:notice_enabled"]', '1'],
                ['[data-instant="privacy:allow_optout"]', '1'],
                ['[data-instant="site:footprints_enabled"]', '1'],
                ['[data-instant="privacy:notice_text"]', '本站仅记录访问时间、页面、设备与来源等匿名统计信息，用于改进内容。不写入广告 Cookie，不出售、不共享给第三方。'],
                ['[data-instant="privacy:retention_days"]', '180'],
                ['[data-instant="privacy:analytics_retention_days"]', '90'],
                ['[data-instant="privacy:stats_retention_days"]', '365'],
            ],
        ], JSON_UNESCAPED_UNICODE)) . '\'>恢复默认</button>' . '<button class="mini primary" type="submit">保存隐私设置</button>'
        . '<a class="mini" href="../privacy.php" target="_blank" rel="noopener">查看隐私说明页 ↗</a></div>'
        . '<p class="bk-note">访客确认后不再重复显示。</p>'
        . '</form></div>';

    // 第 N 位访客
    require_once __DIR__ . '/../inc/visitor_extras.php';
    $extras = visitor_extras_config($siteCfg);
    echo '<div class="bk-sec"><h3>第 N 位访客 <span>打开主页时的小提示</span></h3>'
        . '<label class="bk-check"><input type="checkbox" name="milestone_enabled" value="1" data-instant="site:milestone_enabled"' . ($extras['visitor_no'] ? ' checked' : '') . '> 访客打开主页时提示「您是第 xxx 位访问的访客」</label>'
        . '<p class="bk-note">当前累计访问 ' . (int)visit_counter_total() . ' 次；同一访客只在首次访问时提示，可关闭自动消失。</p>'
        . '</div>';

    echo '</div>';
}
