<?php
/**
 * 后台 · 数据分析中心（kind = insight）
 * ------------------------------------------------------------------
 * 数据来源：
 *   data/visits.php + visits_1.php   每次前台访问（时间 / IP / 设备 / 浏览器 / 页面 / 来路）
 *   data/events_YYYYMM.php           匿名互动事件（板块浏览 / 点击 / 下载 / 留言）
 * 输出：
 *   核心指标、访问趋势、时段分布、设备与来源结构、页面排行、内容互动排行、转化漏斗
 * 全部现场聚合，无需外部依赖；图表用内联 SVG 与 CSS 绘制，不引入图表库。
 */
require_once __DIR__ . '/../lib_visits.php';
require_once __DIR__ . '/../lib_analytics.php';
require_once __DIR__ . '/../inc/ui.php';
require_once __DIR__ . '/geo-map.php';

/** 来源归类 */
function insight_ref_group(string $ref): string {
    $ref = trim($ref);
    if ($ref === '') return '直接访问';
    $host = (string)parse_url($ref, PHP_URL_HOST);
    if ($host === '') return '直接访问';
    $self = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $self = preg_replace('/:\d+$/', '', $self);
    if ($self !== '' && strpos(strtolower($host), $self) !== false) return '站内跳转';
    if (preg_match('/baidu\.|google\.|bing\.|sogou\.|so\.com|sm\.cn|yandex|duckduckgo|haosou|360\.cn/i', $host)) return '搜索引擎';
    if (preg_match('/weixin|wechat|qq\.com|qzone|weibo|douyin|zhihu|bilibili|xiaohongshu|xhs|t\.me|telegram|facebook|twitter|x\.com|instagram/i', $host)) return '社交平台';
    return '外部链接';
}

/** 页面路径归一化（去掉查询串，太长的截断） */
function insight_path(string $p): string {
    $p = (string)preg_replace('/\?.*$/', '', $p);
    if ($p === '' || $p === '/') return '/';
    return mb_substr($p, 0, 60, 'UTF-8');
}

/**
 * 聚合指标
 * @return array<string,mixed>
 */
function insight_collect(int $days): array {
    $days = in_array($days, [7, 30, 90], true) ? $days : 30;
    $now = time();

    // 两分钟缓存：后台多个模块同屏渲染时不必重复扫日志
    $cacheFile = dirname(DATA_FILE) . '/cache_insight_' . $days . '.json';
    if (is_file($cacheFile) && (int)@filemtime($cacheFile) > $now - 120) {
        $rawCache = preg_replace('/^<\?php exit;\/\//', '', (string)@file_get_contents($cacheFile));
        $cached = json_decode((string)$rawCache, true);
        if (is_array($cached) && isset($cached['pv'])) { $cached['online'] = analytics_online_count(); return $cached; } // 在线数不走缓存
    }
    $start = $now - $days * 86400;
    $startDay = strtotime(date('Y-m-d', $start) . ' 00:00:00');

    $rows = visit_read();          // 新 → 旧，含归档
    $events = analytics_read_events($start);

    $pv = 0; $botPv = 0;
    $uvSet = [];            // 范围内独立 IP（真人）
    $historicalIps = [];    // 范围之前出现过的 IP
    $byIp = [];             // ip => [时间戳...]
    $byDay = [];
    $byHour = array_fill(0, 24, 0);
    $dev = []; $br = []; $os = [];
    $pages = []; $refs = [];
    $monthsStart = strtotime(date('Y-m-01', $start));

    // 先取历史 IP（范围之前）
    foreach ($rows as $r) {
        $t = strtotime((string)($r['t'] ?? ''));
        if ($t === false) continue;
        $ip = (string)($r['ip'] ?? '-');
        if ($t < $start) { $historicalIps[$ip] = true; continue; }
        if ($t > $now + 3600) continue;
    }

    foreach ($rows as $r) {
        $t = strtotime((string)($r['t'] ?? ''));
        if ($t === false || $t < $start || $t > $now + 3600) continue;
        $isBot = !empty($r['bot']);
        if ($isBot) { $botPv++; continue; }
        $ip = (string)($r['ip'] ?? '-');
        $pv++;
        $uvSet[$ip] = true;
        $byIp[$ip][] = $t;
        $day = date('Y-m-d', $t);
        if (!isset($byDay[$day])) $byDay[$day] = ['pv' => 0, 'uv' => []];
        $byDay[$day]['pv']++;
        $byDay[$day]['uv'][$ip] = true;
        $byHour[(int)date('G', $t)]++;
        $dev[(string)($r['dev'] ?? '其他')] = ($dev[(string)($r['dev'] ?? '其他')] ?? 0) + 1;
        $br[(string)($r['br'] ?? '其他')] = ($br[(string)($r['br'] ?? '其他')] ?? 0) + 1;
        $os[(string)($r['os'] ?? '其他')] = ($os[(string)($r['os'] ?? '其他')] ?? 0) + 1;
        $path = insight_path((string)($r['p'] ?? '/'));
        $pages[$path] = ($pages[$path] ?? 0) + 1;
        $grp = insight_ref_group((string)($r['r'] ?? ''));
        $refs[$grp] = ($refs[$grp] ?? 0) + 1;
    }

    // 会话切分：同 IP 间隔 > 30 分钟算新会话
    $sessions = 0; $bounced = 0; $durations = [];
    foreach ($byIp as $ip => $times) {
        sort($times);
        $sessionStart = null; $last = null; $count = 0;
        foreach ($times as $t) {
            if ($sessionStart === null || ($t - $last) > 1800) {
                if ($sessionStart !== null) {
                    $sessions++;
                    if ($count === 1) $bounced++;
                    else $durations[] = max(0, $last - $sessionStart);
                }
                $sessionStart = $t; $count = 1;
            } else {
                $count++;
            }
            $last = $t;
        }
        if ($sessionStart !== null) {
            $sessions++;
            if ($count === 1) $bounced++;
            else $durations[] = max(0, $last - $sessionStart);
        }
    }

    // 新老访客
    $newVisitors = 0;
    foreach ($uvSet as $ip => $_) {
        if (!isset($historicalIps[$ip])) $newVisitors++;
    }

    // 事件聚合
    $evCount = [];          // type => n
    $evVisitors = [];       // type => [visitor => true]
    $contentHits = [];      // "module|label" => ['n'=>, 'v'=>[]]
    $visitorFirst = [];
    foreach ($events as $ev) {
        $type = (string)($ev['type'] ?? '');
        $visitor = (string)($ev['visitor'] ?? '');
        $evCount[$type] = ($evCount[$type] ?? 0) + 1;
        $evVisitors[$type][$visitor] = true;
        $module = (string)($ev['module'] ?? 'site');
        $label = trim((string)($ev['label'] ?? ''));
        if ($label === '') continue;
        // 只保留有意义的互动（板块浏览、点击、下载），页面级数据太多不进排行
        if (in_array($type, ['button_click', 'link_click', 'download', 'section_view'], true)) {
            $key = $module . '|' . $label;
            if (!isset($contentHits[$key])) $contentHits[$key] = ['module' => $module, 'label' => $label, 'type' => $type, 'n' => 0, 'v' => []];
            $contentHits[$key]['n']++;
            $contentHits[$key]['v'][$visitor] = true;
        }
        if ($visitor !== '' && (!isset($visitorFirst[$visitor]) || strtotime((string)($ev['t'] ?? '')) < $visitorFirst[$visitor])) {
            $visitorFirst[$visitor] = strtotime((string)($ev['t'] ?? '')) ?: $now;
        }
    }
    uasort($contentHits, static function ($a, $b) { return $b['n'] <=> $a['n']; });

    // 趋势补齐缺失日期
    $trend = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime('-' . $i . ' days'));
        $trend[] = [
            'day' => $d,
            'label' => date('m/d', strtotime($d)),
            'pv' => isset($byDay[$d]) ? (int)$byDay[$d]['pv'] : 0,
            'uv' => isset($byDay[$d]) ? count($byDay[$d]['uv']) : 0,
        ];
    }

    // 异常会话剔除：同 IP 长时间挂机/自动刷新链出的 >2 小时会话不进均值
    $stayKept = array_values(array_filter($durations, static function ($d) { return $d <= 7200; }));
    $stayExcluded = count($durations) - count($stayKept);
    $avgStay = $stayKept ? (int)round(array_sum($stayKept) / count($stayKept)) : 0;
    sort($stayKept);
    $medianStay = $stayKept ? (int)$stayKept[intdiv(count($stayKept), 2)] : 0;

    // 转化漏斗：同一批访客逐步交集（访问→浏览板块→点击→下载/留言），
    // 点击为按钮/链接并集，转化 为下载/留言并集；逐步只减不增，转化率不超 100%。
    $fTop = (array)($evVisitors['page_view'] ?? []);
    $fBrowse = array_intersect_key((array)($evVisitors['section_view'] ?? []), $fTop);
    $fClickAll = (array)($evVisitors['button_click'] ?? []) + (array)($evVisitors['link_click'] ?? []);
    $fClick = array_intersect_key($fClickAll, $fBrowse);
    $fConvAll = (array)($evVisitors['download'] ?? []) + (array)($evVisitors['guestbook_submit'] ?? []);
    $fConv = array_intersect_key($fConvAll, $fClick);
    $funnel = [count($fTop), count($fBrowse), count($fClick), count($fConv)];

    $result = [
        'funnel' => $funnel,
        'days' => $days,
        'pv' => $pv,
        'botPv' => $botPv,
        'uv' => count($uvSet),
        'sessions' => $sessions,
        'bounceRate' => $sessions > 0 ? round($bounced / $sessions * 100, 1) : 0,
        'avgStay' => $avgStay,
        'medianStay' => $medianStay,
        'stayExcluded' => $stayExcluded,
        'staySessions' => count($stayKept),
        'newVisitors' => $newVisitors,
        'returning' => max(0, count($uvSet) - $newVisitors),
        'pageViews' => (int)($evCount['page_view'] ?? 0),
        'guestbook' => (int)($evCount['guestbook_submit'] ?? 0),
        'downloads' => (int)($evCount['download'] ?? 0),
        'clicks' => (int)(($evCount['button_click'] ?? 0) + ($evCount['link_click'] ?? 0)),
        'sectionViews' => (int)($evCount['section_view'] ?? 0),
        'uniqueVisitors' => count($evVisitors['page_view'] ?? []),
        'trend' => $trend,
        'hours' => $byHour,
        'dev' => $dev,
        'br' => $br,
        'os' => $os,
        'pages' => $pages,
        'refs' => $refs,
        'content' => $contentHits,
        'evVisitors' => array_map('count', $evVisitors),
        'events' => count($events),
        'online' => analytics_online_count(),
        'startDay' => $startDay,
    ];
    // 洞察缓存可丢弃重建，旧缓存损坏直接覆盖
    @write_auto($cacheFile, '<?php exit;//' . json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), null, true);
    return $result;
}

/** 折线图（内联 SVG） */
function insight_line_svg(array $trend, string $labelA = '浏览量', string $labelB = '访客数'): string {
    $n = count($trend);
    if ($n < 1) return '';
    $w = 660; $h = 190; $padL = 34; $padR = 12; $padT = 16; $padB = 26;
    $innerW = $w - $padL - $padR;
    $innerH = $h - $padT - $padB;
    $max = 1;
    foreach ($trend as $p) {
        $max = max($max, (int)$p['pv'], (int)$p['uv']);
    }
    $max = (int)ceil($max * 1.15);
    $x = static function (int $i) use ($n, $padL, $innerW) {
        return $n <= 1 ? $padL + $innerW / 2 : $padL + ($i * $innerW / ($n - 1));
    };
    $y = static function (int $v) use ($max, $padT, $innerH) {
        return $padT + $innerH - ($v / $max) * $innerH;
    };
    $ptsA = []; $ptsB = [];
    foreach ($trend as $i => $p) {
        $ptsA[] = round($x($i), 1) . ',' . round($y((int)$p['pv']), 1);
        $ptsB[] = round($x($i), 1) . ',' . round($y((int)$p['uv']), 1);
    }
    $grid = '';
    for ($g = 0; $g <= 3; $g++) {
        $val = (int)round($max * $g / 3);
        $gy = round($y($val), 1);
        $grid .= '<line x1="' . $padL . '" y1="' . $gy . '" x2="' . ($w - $padR) . '" y2="' . $gy . '" stroke="currentColor" stroke-opacity=".12" stroke-width="1"/>'
            . '<text x="' . ($padL - 8) . '" y="' . ($gy + 3.5) . '" text-anchor="end" font-size="9" fill="currentColor" opacity=".45">' . $val . '</text>';
    }
    $labels = '';
    // 日期标签最多 8 个、等距取点且首尾必取：旧算法步进取点再硬加最后一天，
    // 30 天时会出现 12/17 与 12/18 相邻两标签叠在一起。首尾标签锚点向内收防裁切。
    $labelIdx = [];
    if ($n <= 8) {
        $labelIdx = range(0, $n - 1);
    } else {
        for ($k = 0; $k < 8; $k++) $labelIdx[] = (int)round($k * ($n - 1) / 7);
        $labelIdx = array_values(array_unique($labelIdx));
    }
    foreach ($labelIdx as $pos => $i) {
        $anchor = $pos === 0 ? 'start' : ($pos === count($labelIdx) - 1 ? 'end' : 'middle');
        $labels .= '<text x="' . round($x($i), 1) . '" y="' . ($h - 8) . '" text-anchor="' . $anchor . '" font-size="9" fill="currentColor" opacity=".45">' . htmlspecialchars($trend[$i]['label'], ENT_QUOTES, 'UTF-8') . '</text>';
    }
    $areaA = 'M' . $padL . ',' . ($padT + $innerH) . ' L' . implode(' L', $ptsA) . ' L' . ($w - $padR) . ',' . ($padT + $innerH) . ' Z';
    return '<div class="ins-chart"><svg viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none" role="img" aria-label="访问趋势">'
        . '<defs><linearGradient id="insFill" x1="0" y1="0" x2="0" y2="1">'
        . '<stop offset="0%" stop-color="currentColor" stop-opacity=".18"/><stop offset="100%" stop-color="currentColor" stop-opacity="0"/></linearGradient></defs>'
        . $grid
        . '<path d="' . $areaA . '" fill="url(#insFill)"/>'
        . '<polyline points="' . implode(' ', $ptsB) . '" fill="none" stroke="currentColor" stroke-opacity=".45" stroke-width="1.6" stroke-dasharray="4 3" stroke-linejoin="round"/>'
        . '<polyline points="' . implode(' ', $ptsA) . '" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>'
        . $labels
        . '</svg>'
        . '<div class="ins-legend"><span><i class="dot solid"></i>' . htmlspecialchars($labelA, ENT_QUOTES, 'UTF-8') . '</span><span><i class="dot dash"></i>' . htmlspecialchars($labelB, ENT_QUOTES, 'UTF-8') . '</span></div>'
        . '</div>';
}

/** 条形占比列表 */
function insight_bars(array $map, int $total, int $limit = 6): string {
    if (!$map) return '<p class="ins-none">暂无数据</p>';
    arsort($map);
    $out = '<div class="ins-bars">';
    $i = 0;
    foreach ($map as $k => $v) {
        if ($i++ >= $limit) break;
        $pct = $total > 0 ? round($v / $total * 100, 1) : 0;
        $out .= '<div class="ins-bar"><span class="bl">' . htmlspecialchars((string)$k, ENT_QUOTES, 'UTF-8') . '</span>'
            . '<span class="bt"><i style="width:' . min(100, $pct) . '%"></i></span>'
            . '<span class="bv">' . $v . '<em>' . $pct . '%</em></span></div>';
    }
    return $out . '</div>';
}

/** 数字格式化 */
function insight_human(int $n): string {
    if ($n >= 100000000) return round($n / 100000000, 1) . ' 亿';
    if ($n >= 10000) return round($n / 10000, 1) . ' 万';
    return (string)$n;
}

/** 秒 → 时长文案 */
function insight_duration(int $s): string {
    if ($s <= 0) return '—';
    if ($s < 60) return $s . ' 秒';
    $m = (int)floor($s / 60);
    $sec = $s % 60;
    if ($m < 60) return $m . ' 分 ' . $sec . ' 秒';
    return (int)floor($m / 60) . ' 小时 ' . ($m % 60) . ' 分';
}

/**
 * 本周小结（概览页卡片用）：近 7 天 PV/UV、新增留言、热门内容 Top3、新友链申请。
 * PV/UV 与热门复用 insight_collect(7)（含两分钟缓存），不重复扫日志。
 */
function insight_weekly_summary(array $data): array {
    $m = insight_collect(7);
    $since = time() - 7 * 86400;

    $newMessages = 0;
    foreach ((array)($data['messages'] ?? []) as $msg) {
        if (!is_array($msg)) continue;
        $t = strtotime((string)($msg['time'] ?? ''));
        if ($t !== false && $t > $since) $newMessages++;
    }

    $newFriendApps = 0;
    $newFriendPending = 0;
    if (function_exists('fa_load')) {
        foreach (fa_load() as $app) {
            if (!is_array($app)) continue;
            $t = strtotime((string)($app['time'] ?? ''));
            if ($t !== false && $t > $since) {
                $newFriendApps++;
                if (($app['status'] ?? '') === 'pending') $newFriendPending++;
            }
        }
    }

    $moduleLabels = [
        'site' => '网站整体', 'profile' => '头像区', 'navigation' => '导航', 'about' => '关于我',
        'works' => '作品', 'essays' => '笔记', 'gallery' => '图库', 'updates' => '动态',
        'friends' => '友链', 'downloads' => '下载', 'guestbook' => '留言板', 'year' => '年度回顾', 'copyright' => '版权',
    ];
    $hot = [];
    foreach ((array)($m['content'] ?? []) as $c) {   // 已按次数从高到低排好
        if (count($hot) >= 3) break;
        $hot[] = [
            'label' => (string)($c['label'] ?? ''),
            'sub' => $moduleLabels[$c['module'] ?? ''] ?? (string)($c['module'] ?? ''),
            'n' => (int)($c['n'] ?? 0),
        ];
    }
    if (!$hot) {   // 还没有互动数据时，退而看访问最多的页面
        $pages = (array)($m['pages'] ?? []);
        arsort($pages);
        foreach ($pages as $path => $n) {
            if (count($hot) >= 3) break;
            $hot[] = ['label' => (string)$path, 'sub' => '页面访问', 'n' => (int)$n];
        }
    }

    return [
        'pv' => (int)($m['pv'] ?? 0),
        'uv' => (int)($m['uv'] ?? 0),
        'messages' => $newMessages,
        'friend_apps' => $newFriendApps,
        'friend_apps_pending' => $newFriendPending,
        'hot' => $hot,
    ];
}

/** 主视图 */
function view_insight(array $data = []): void {
    $days = (int)($_GET['range'] ?? 30);
    $m = insight_collect($days);
    $days = (int)$m['days'];
    $base = 'index.php?p=insight&range=';

    echo '<style>
.ins-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:12px;margin-bottom:18px;}
.ins-kpi{background:var(--tint);border:1px solid var(--border);border-radius:14px;padding:13px 15px;}
.ins-kpi span{font-size:12px;color:var(--t3);letter-spacing:.5px;display:flex;align-items:center;gap:5px;}
.ins-kpi b{display:block;font-size:23px;color:var(--t1);margin-top:5px;line-height:1.15;font-variant-numeric:tabular-nums;}
.ins-kpi em{font-style:normal;font-size:11.5px;color:var(--t3);display:block;margin-top:3px;}
.ins-tabs{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px;}
.ins-tab{border:1px solid var(--border);border-radius:999px;padding:6px 15px;font-size:12.5px;color:var(--t2);text-decoration:none;transition:.18s;}
.ins-tab:hover{color:var(--t1);border-color:var(--t1);}
.ins-tab.on{background:var(--t1);color:var(--btntx);border-color:transparent;}
.ins-block{border:1px solid var(--border);border-radius:16px;padding:16px 18px 14px;margin-bottom:16px;background:var(--card);}
.ins-htop{display:flex;align-items:baseline;justify-content:space-between;gap:10px;margin-bottom:12px;flex-wrap:wrap;}
.ins-htop h3{font-size:14.5px;color:var(--t1);margin:0;}
.ins-htop span{font-size:11.5px;color:var(--t3);}
.ins-chart{color:var(--t1);width:100%;}
.ins-chart svg{width:100%;height:190px;display:block;overflow:visible;}
.ins-legend{display:flex;gap:16px;justify-content:center;margin-top:6px;font-size:11.5px;color:var(--t3);}
.ins-legend span{display:flex;align-items:center;gap:6px;}
.dot{display:inline-block;width:14px;height:0;border-top-width:2px;border-top-style:solid;border-color:var(--t1);}
.dot.dash{border-top-style:dashed;opacity:.5;}
.ins-hours{display:flex;align-items:flex-end;gap:3px;height:110px;padding-top:6px;}
.ins-h{flex:1;display:flex;flex-direction:column;justify-content:flex-end;align-items:center;gap:4px;min-width:0;}
.ins-h i{display:block;width:100%;max-width:14px;background:var(--t1);opacity:.72;border-radius:3px 3px 0 0;min-height:2px;}
.ins-h b{font-size:9px;color:var(--t3);font-weight:400;}
.ins-hl{display:flex;gap:3px;margin-top:4px;}
.ins-hl span{flex:1;text-align:center;font-size:9px;color:var(--t3);}
.ins-cols{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:16px;}
.ins-bars{display:flex;flex-direction:column;gap:8px;}
.ins-bar{display:grid;grid-template-columns:78px 1fr 78px;gap:9px;align-items:center;font-size:12px;}
.ins-bar .bl{color:var(--t1);overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
.ins-bar .bt{height:7px;border-radius:99px;background:var(--tint);overflow:hidden;display:block;}
.ins-bar .bt i{display:block;height:100%;background:var(--t1);opacity:.75;border-radius:99px;}
.ins-bar .bv{color:var(--t2);text-align:right;font-variant-numeric:tabular-nums;}
.ins-bar .bv em{font-style:normal;color:var(--t3);font-size:10.5px;margin-left:4px;}
.ins-none{font-size:12.5px;color:var(--t3);margin:6px 0;}
.ins-funnel{display:flex;flex-direction:column;gap:8px;}
.ins-step{display:grid;grid-template-columns:96px 1fr 84px;gap:10px;align-items:center;font-size:12.5px;}
.ins-step span{color:var(--t1);}
.ins-step .bar{height:26px;border-radius:8px;background:var(--tint);overflow:hidden;}
.ins-step .bar i{display:block;height:100%;background:var(--t1);opacity:.14;border-radius:8px;}
.ins-step b{text-align:right;color:var(--t2);font-variant-numeric:tabular-nums;font-weight:600;}
.ins-step em{font-style:normal;color:var(--t3);font-size:10.5px;}
.ins-tbl{width:100%;border-collapse:collapse;font-size:12.5px;}
.ins-tbl th{text-align:left;color:var(--t3);font-weight:500;font-size:11.5px;padding:6px 8px;border-bottom:1px solid var(--border);}
.ins-tbl td{padding:7px 8px;border-bottom:1px solid var(--border);color:var(--t2);word-break:break-all;}
.ins-tbl td:first-child{color:var(--t1);}
.ins-tbl tr:last-child td{border-bottom:0;}
.ins-note{font-size:11.5px;color:var(--t3);line-height:1.7;margin:8px 0 0;}
@media (max-width:640px){
  .ins-kpi b{font-size:19px;}
  .ins-chart svg{height:160px;}
  .ins-bar{grid-template-columns:64px 1fr 66px;font-size:11.5px;}
  .ins-step{grid-template-columns:74px 1fr 130px;}
}
</style>';

    echo '<div class="panel"><div class="ptop"><h2>数据分析中心 <span class="num">最近 ' . $days . ' 天</span></h2>'
        . '<a class="vbtn" style="border:1px solid var(--border);border-radius:10px;padding:7px 14px;font-size:13px;text-decoration:none;color:inherit" href="index.php?p=insight&range=' . $days . '&export=csv">导出 CSV</a></div>';

    echo '<div class="ins-tabs">'
        . '<a class="ins-tab' . ($days === 7 ? ' on' : '') . '" href="' . $base . '7">近 7 天</a>'
        . '<a class="ins-tab' . ($days === 30 ? ' on' : '') . '" href="' . $base . '30">近 30 天</a>'
        . '<a class="ins-tab' . ($days === 90 ? ' on' : '') . '" href="' . $base . '90">近 90 天</a>'
        . '</div>';

    if ($m['pv'] === 0 && $m['events'] === 0) {
        echo ui_empty_block('还没有足够的数据', '前台被访问后，这里会自动出现访问趋势、来源结构和内容排行。', 'empty');
        echo '<p class="ins-note">数据来自访客浏览器上报；开启广告拦截或拒绝统计的访客不计入。</p></div>';
        return;
    }

    // KPI
    echo '<div class="ins-kpis">'
        . '<div class="ins-kpi"><span>浏览量 PV</span><b>' . insight_human($m['pv']) . '</b><em>不含爬虫</em></div>'
        . '<div class="ins-kpi"><span>独立访客 UV</span><b>' . insight_human($m['uv']) . '</b><em>按 IP 去重</em></div>'
        . '<div class="ins-kpi"><span>会话数</span><b>' . insight_human($m['sessions']) . '</b><em>30 分钟无操作算结束</em></div>'
        . '<div class="ins-kpi"><span>跳出率</span><b>' . $m['bounceRate'] . '%</b><em>只看了 1 页就离开</em></div>'
        . '<div class="ins-kpi"><span>平均停留</span><b>' . insight_duration((int)$m['avgStay']) . '</b><em>多页会话均值 · 中位 ' . insight_duration((int)($m['medianStay'] ?? 0))
        . ((int)($m['stayExcluded'] ?? 0) > 0 ? ' · 已剔除异常会话 ' . (int)$m['stayExcluded'] . ' 个（>2 小时）' : '') . '</em></div>'
        . '<div class="ins-kpi"><span>新访客</span><b>' . insight_human($m['newVisitors']) . '</b><em>回访 ' . insight_human($m['returning']) . ' 人</em></div>'
        . '<div class="ins-kpi"><span>当前在线</span><b>' . (int)$m['online'] . '</b><em>最近 150 秒内活跃</em></div>'
        . '<div class="ins-kpi"><span>互动次数</span><b>' . insight_human($m['sectionViews'] + $m['clicks'] + $m['downloads']) . '</b><em>浏览 + 点击 + 下载</em></div>'
        . '</div>';

    // 趋势
    echo '<div class="ins-block"><div class="ins-htop"><h3>访问趋势</h3><span>每日浏览量 / 访客数</span></div>'
        . insight_line_svg($m['trend']) . '</div>';

    // 时段
    echo '<div class="ins-block"><div class="ins-htop"><h3>时段分布</h3><span>访客最常在几点打开站点</span></div>';
    $maxH = max(1, max($m['hours']));
    echo '<div class="ins-hours">';
    for ($h = 0; $h < 24; $h++) {
        $v = (int)$m['hours'][$h];
        $pct = (int)round($v / $maxH * 100);
        echo '<div class="ins-h"><i style="height:' . max(2, $pct) . '%" title="' . $h . ':00 · ' . $v . ' 次"></i><b>' . ($h % 2 === 0 ? $h : '') . '</b></div>';
    }
    echo '</div></div>';

    // 设备 / 系统 / 来源
    $devTotal = array_sum($m['dev']);
    $brTotal = array_sum($m['br']);
    $refTotal = array_sum($m['refs']);
    echo '<div class="ins-block"><div class="ins-htop"><h3>访客构成</h3><span>设备 / 浏览器 / 来源</span></div><div class="ins-cols">'
        . '<div><h4 style="font-size:12px;color:var(--t3);margin:0 0 8px">设备</h4>' . insight_bars((array)$m['dev'], $devTotal) . '</div>'
        . '<div><h4 style="font-size:12px;color:var(--t3);margin:0 0 8px">浏览器</h4>' . insight_bars((array)$m['br'], $brTotal) . '</div>'
        . '<div><h4 style="font-size:12px;color:var(--t3);margin:0 0 8px">来源</h4>' . insight_bars((array)$m['refs'], $refTotal) . '</div>'
        . '</div></div>';

    // 页面排行
    $pages = (array)$m['pages'];
    arsort($pages);
    echo '<div class="ins-block"><div class="ins-htop"><h3>页面排行</h3><span>访问次数最多的地址</span></div>';
    if (!$pages) {
        echo '<p class="ins-none">暂无页面数据</p>';
    } else {
        echo '<table class="ins-tbl"><tr><th>页面</th><th style="width:80px;text-align:right">访问</th><th style="width:70px;text-align:right">占比</th></tr>';
        $i = 0;
        foreach ($pages as $p => $n) {
            if ($i++ >= 8) break;
            $pct = $m['pv'] > 0 ? round($n / $m['pv'] * 100, 1) : 0;
            echo '<tr><td>' . htmlspecialchars((string)$p, ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td style="text-align:right">' . (int)$n . '</td>'
                . '<td style="text-align:right">' . $pct . '%</td></tr>';
        }
        echo '</table>';
    }
    echo '</div>';

    /* ---------- 2.8.2：原来的「深度统计」并进来，不再单开一个模块 ---------- */
    require_once __DIR__ . '/../inc/stats.php';
    $hasLocal = geo_qqwry_path() !== '';
    $deep = stat_build($data, $days, isset($_GET['geo']) || $hasLocal);

    echo '<div class="ins-block"><div class="ins-htop"><h3>来源域名</h3><span>访客从哪里点进来的</span></div>';
    echo $deep['referrers'] ? insight_bars((array)$deep['referrers'], array_sum((array)$deep['referrers']))
        : '<p class="ins-none">还没有外部来源，访客都是直接进来的。</p>';
    echo '</div>';

    echo '<div class="ins-block"><div class="ins-htop"><h3>地区分布</h3><span>'
        . ($deep['geo_local'] ? '使用本地 IP 库，离线可解析' : '按需联网解析，结果缓存 30 天')
        . '</span></div>';
    echo $deep['regions'] ? insight_bars((array)$deep['regions'], array_sum((array)$deep['regions']))
        : '<p class="ins-none">还没有地区数据。'
          . ($deep['geo_local'] ? '' : '点下面的按钮联网解析，或把 qqwry.dat 放到 data/ 目录完全离线使用。') . '</p>';
    echo '<p class="ins-note">'
        . '<a class="vbtn" style="display:inline-block;margin-top:4px;text-decoration:none" href="index.php?p=insight&range=' . $days . '&geo=1">'
        . ($deep['regions'] ? '继续解析地区' : '解析地区') . '</a>'
        . ($deep['geo_pending'] > 0 ? ' 还有 ' . (int)$deep['geo_pending'] . ' 个 IP 待解析。' : '')
        . '</p></div>';

    // 访客定位：仅访客在地图弹窗同意定位后记录，经纬度为高德坐标（GCJ-02）
    $geoStart = time() - $days * 86400;
    $geoRows = array_values(array_filter(visit_geo_read(), static function ($gr) use ($geoStart) {
        $t = strtotime((string)($gr['t'] ?? ''));
        return $t !== false && $t >= $geoStart;
    }));
    echo '<div class="ins-block"><div class="ins-htop"><h3>访客定位</h3><span>同意定位后记录 · 共 ' . count($geoRows) . ' 条</span></div>';
    if (!$geoRows) {
        echo '<p class="ins-none">暂无定位记录。访客在前台地图弹窗同意定位后，经纬度将记录在此处。</p>';
    } else {
        echo '<table class="ins-tbl"><tr><th>时间</th><th>IP</th><th>设备</th><th>经纬度（GCJ-02）</th><th style="width:86px;text-align:right">距站长</th><th style="width:76px">地图</th></tr>';
        foreach (array_slice($geoRows, 0, 10) as $gr) {
            $coord = number_format((float)$gr['lat'], 6, '.', '') . ', ' . number_format((float)$gr['lng'], 6, '.', '');
            $dist = isset($gr['dist']) && is_numeric($gr['dist']) ? number_format((float)$gr['dist'], 1, '.', '') . ' 公里' : '—';
            echo '<tr><td>' . htmlspecialchars((string)($gr['t'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td>' . htmlspecialchars((string)($gr['ip'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td>' . htmlspecialchars(trim((string)($gr['dev'] ?? '') . ' · ' . (string)($gr['br'] ?? ''), ' ·'), ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td>' . htmlspecialchars($coord, ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td style="text-align:right">' . htmlspecialchars($dist, ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td>' . admin_geo_map_button((float)$gr['lat'], (float)$gr['lng'], '查看地图', '') . '</td></tr>';
        }
        echo '</table>' . admin_geo_map_assets((array)($data['site'] ?? []));
    }
    echo '</div>';

    echo '<div class="ins-block"><div class="ins-htop"><h3>热门内容</h3><span>按点赞数排</span></div>';
    if (!$deep['hot']) {
        echo '<p class="ins-none">暂无点赞。访客在作品或笔记卡片点赞后将统计到此处。</p>';
    } else {
        $hotMap = [];
        foreach ($deep['hot'] as $h) $hotMap[$h['type'] . ' · ' . $h['title']] = $h['count'];
        echo insight_bars($hotMap, array_sum($hotMap));
    }
    echo '</div>';

    // 内容互动排行
    $content = (array)$m['content'];
    $moduleLabels = [
        'site' => '网站整体', 'profile' => '头像区', 'navigation' => '导航', 'about' => '关于我',
        'works' => '作品', 'essays' => '笔记', 'gallery' => '图库', 'updates' => '动态',
        'friends' => '友链', 'downloads' => '下载', 'guestbook' => '留言板', 'year' => '年度回顾', 'copyright' => '版权',
    ];
    $typeLabels = ['button_click' => '点击', 'link_click' => '链接', 'download' => '下载', 'section_view' => '浏览'];
    echo '<div class="ins-block"><div class="ins-htop"><h3>内容互动排行</h3><span>访客真正在点什么</span></div>';
    if (!$content) {
        echo '<p class="ins-none">暂无互动数据</p>';
    } else {
        echo '<table class="ins-tbl"><tr><th>内容</th><th style="width:76px">所在板块</th><th style="width:56px">动作</th><th style="width:70px;text-align:right">次数</th><th style="width:70px;text-align:right">访客</th></tr>';
        $i = 0;
        foreach ($content as $c) {
            if ($i++ >= 10) break;
            echo '<tr><td>' . htmlspecialchars((string)$c['label'], ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td>' . htmlspecialchars($moduleLabels[$c['module']] ?? (string)$c['module'], ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td>' . htmlspecialchars($typeLabels[$c['type']] ?? (string)$c['type'], ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td style="text-align:right">' . (int)$c['n'] . '</td>'
                . '<td style="text-align:right">' . count($c['v']) . '</td></tr>';
        }
        echo '</table>';
    }
    echo '</div>';

    // 转化漏斗
    $f = (array)($m['funnel'] ?? []);
    $steps = [
        ['访问站点', (int)($f[0] ?? $m['uv'])],
        ['浏览板块', (int)($f[1] ?? 0)],
        ['点击内容', (int)($f[2] ?? 0)],
        ['下载 / 留言', (int)($f[3] ?? 0)],
    ];
    $top = max(1, (int)$steps[0][1]);
    echo '<div class="ins-block"><div class="ins-htop"><h3>转化漏斗</h3><span>同一批访客逐步转化（拒绝统计者不计入）</span></div><div class="ins-funnel">';
    foreach ($steps as $idx => $st) {
        $pct = (int)round(((int)$st[1]) / $top * 100);
        $rate = $idx === 0 ? 100 : round(((int)$st[1]) / max(1, (int)$steps[$idx - 1][1]) * 100, 1);
        echo '<div class="ins-step"><span>' . htmlspecialchars($st[0], ENT_QUOTES, 'UTF-8') . '</span>'
            . '<span class="bar"><i style="width:' . min(100, $pct) . '%"></i></span>'
            . '<b>' . (int)$st[1] . ' 人 <em>' . ($idx === 0 ? '基准 100%' : '逐步转化 ' . $rate . '% · 累计 ' . $pct . '%') . '</em></b></div>';
    }
    echo '</div></div>';

    echo '<p class="ins-note">数据来自访问日志；拒绝统计的访客不计入，爬虫单独统计。</p>';
    echo '</div>';
}

/** 导出 CSV（由 layout.php 在输出页面前调用） */
function insight_export(): void {
    while (ob_get_level() > 0) { @ob_end_clean(); }
    $days = (int)($_GET['range'] ?? 30);
    $m = insight_collect($days);
    if (!headers_sent()) {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="analytics_' . date('Ymd') . '_' . (int)$m['days'] . 'd.csv"');
        header('Cache-Control: no-store');
    }
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['指标', '数值']);
    fputcsv($out, ['统计范围（天）', $m['days']]);
    fputcsv($out, ['浏览量 PV', $m['pv']]);
    fputcsv($out, ['独立访客 UV', $m['uv']]);
    fputcsv($out, ['会话数', $m['sessions']]);
    fputcsv($out, ['跳出率(%)', $m['bounceRate']]);
    fputcsv($out, ['平均停留(秒)', $m['avgStay']]);
    fputcsv($out, ['新访客', $m['newVisitors']]);
    fputcsv($out, ['回访访客', $m['returning']]);
    fputcsv($out, ['爬虫访问', $m['botPv']]);
    fputcsv($out, []);
    fputcsv($out, ['日期', '浏览量', '访客数']);
    foreach ($m['trend'] as $row) {
        fputcsv($out, [$row['day'], $row['pv'], $row['uv']]);
    }
    fputcsv($out, []);
    fputcsv($out, ['页面', '访问次数']);
    $pages = (array)$m['pages'];
    arsort($pages);
    foreach ($pages as $p => $n) {
        fputcsv($out, [$p, $n]);
    }
    fputcsv($out, []);
    fputcsv($out, ['内容', '板块', '动作', '次数', '访客数']);
    foreach ((array)$m['content'] as $c) {
        fputcsv($out, [$c['label'], $c['module'], $c['type'], $c['n'], count($c['v'])]);
    }
    fclose($out);
    exit;
}
