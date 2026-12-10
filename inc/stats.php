<?php
/**
 * 深度统计：访问趋势 / 来源域名 / 热门页面 / 地区分布 / 内容互动
 * ------------------------------------------------------------------
 * 数据源全部是站点自己的：data/visits.php（访问日志）+ data/analytics 事件 + data/likes.json
 * 地区解析见 inc/geoip.php（有本地纯真库就用本地库，没有才联网，结果缓存 30 天）
 */
require_once __DIR__ . '/../lib_visits.php';
require_once __DIR__ . '/../lib_analytics.php';
require_once __DIR__ . '/geoip.php';
require_once __DIR__ . '/likes.php';

/** 来源域名归一：去掉 www、协议、路径 */
function stat_ref_domain(string $ref): string {
    $ref = trim($ref);
    if ($ref === '') return '直接访问';
    $host = parse_url($ref, PHP_URL_HOST);
    if (!$host) {
        $host = preg_replace('#^//#', '', $ref);
        $host = preg_split('#[/?]#', $host)[0] ?? '';
    }
    $host = strtolower(trim((string)$host));
    if ($host === '') return '直接访问';
    $host = preg_replace('/^www\./', '', $host);
    return $host;
}

/** 热门内容：点赞排行 + 板块曝光 */
function stat_hot_content(array $data, int $limit = 10): array {
    $rows = [];
    $summary = like_summary();
    $labelType = ['works' => '作品', 'essays' => '笔记', 'gallery' => '图库', 'updates' => '动态'];
    foreach ($summary['top'] as $row) {
        $type = $row['type'];
        $id = $row['id'];
        $title = '';
        foreach ((array)($data[$type] ?? []) as $item) {
            if ((string)($item['id'] ?? '') === $id) {
                $title = (string)($item['title'] ?? $item['caption'] ?? $item['name'] ?? '');
                break;
            }
        }
        $rows[] = [
            'type' => $labelType[$type] ?? $type,
            'title' => $title !== '' ? $title : ('已删除内容 #' . mb_substr($id, 0, 6)),
            'count' => (int)$row['count'],
        ];
    }
    usort($rows, static function ($a, $b) { return $b['count'] <=> $a['count']; });
    return array_slice($rows, 0, $limit);
}

/**
 * 汇总统计
 * @param int  $days         统计天数
 * @param bool $resolveGeo   是否解析地区（会联网，后台手动触发更稳）
 */
function stat_build(array $data, int $days = 30, bool $resolveGeo = true): array {
    $days = max(1, min(365, $days));
    $since = time() - $days * 86400;
    $rows = visit_read();   // 新 → 旧

    $pv = 0; $bot = 0; $ips = []; $daily = []; $hourly = array_fill(0, 24, 0);
    $dev = []; $br = []; $os = []; $ref = []; $page = []; $ipCount = [];

    // 先铺满日期轴，没数据的日期显示 0，曲线不会断
    for ($i = $days - 1; $i >= 0; $i--) {
        $daily[date('Y-m-d', time() - $i * 86400)] = 0;
    }

    foreach ($rows as $r) {
        $ts = strtotime((string)($r['t'] ?? ''));
        if ($ts === false || $ts < $since) continue;
        $isBot = !empty($r['bot']);
        $day = date('Y-m-d', $ts);
        if (!$isBot) {
            $pv++;
            if (isset($daily[$day])) $daily[$day]++;
            $hourly[(int)date('G', $ts)]++;
            $ip = (string)($r['ip'] ?? '');
            if ($ip !== '') {
                $ips[$ip] = true;
                $ipCount[$ip] = ($ipCount[$ip] ?? 0) + 1;
            }
            $dev[(string)($r['dev'] ?? '未知')] = ($dev[(string)($r['dev'] ?? '未知')] ?? 0) + 1;
            $br[(string)($r['br'] ?? '未知')] = ($br[(string)($r['br'] ?? '未知')] ?? 0) + 1;
            $os[(string)($r['os'] ?? '未知')] = ($os[(string)($r['os'] ?? '未知')] ?? 0) + 1;
            $d = stat_ref_domain((string)($r['r'] ?? ''));
            $ref[$d] = ($ref[$d] ?? 0) + 1;
            $p = (string)($r['p'] ?? '/');
            if ($p === '') $p = '/';
            $page[$p] = ($page[$p] ?? 0) + 1;
        } else {
            $bot++;
        }
    }

    arsort($ref); arsort($page); arsort($dev); arsort($br); arsort($os);
    arsort($ipCount);

    // 地区
    $regions = [];
    $geoPending = 0;
    $geoMap = [];
    if ($resolveGeo) {
        $top = array_keys(array_slice($ipCount, 0, 300, true));
        $res = geo_resolve_many($top, true);
        $geoMap = $res['map'];
        $geoPending = $res['pending'];
    }
    foreach ($ipCount as $ip => $n) {
        if (geo_is_private((string)$ip)) continue;
        $name = $geoMap[(string)$ip] ?? '未解析';
        if ($name === '未知' || $name === '未解析') continue;
        // 只取到省级/国家一级，避免细碎
        $key = stat_region_key($name);
        $regions[$key] = ($regions[$key] ?? 0) + $n;
    }
    arsort($regions);

    $events = analytics_read_events($since);
    $views = []; $clicks = 0;
    foreach ($events as $e) {
        $t = (string)($e['type'] ?? '');
        if ($t === 'page_view') continue;
        $clicks++;
        $label = trim((string)($e['label'] ?? ''));
        if ($label === '') continue;
        $module = (string)($e['module'] ?? 'legacy');
        $views[$module . '|' . $label] = ($views[$module . '|' . $label] ?? 0) + 1;
    }
    arsort($views);
    $topActions = [];
    foreach (array_slice($views, 0, 10, true) as $k => $n) {
        [$module, $label] = explode('|', $k, 2);
        $topActions[] = ['module' => $module, 'label' => $label, 'count' => $n];
    }

    $likeSummary = like_summary();

    return [
        'days' => $days,
        'pv' => $pv,
        'uv' => count($ips),
        'bot' => $bot,
        'daily' => $daily,
        'hourly' => $hourly,
        'devices' => $dev,
        'browsers' => $br,
        'os' => $os,
        'referrers' => $ref,
        'pages' => $page,
        'regions' => $regions,
        'geo_pending' => $geoPending,
        'geo_local' => geo_qqwry_path() !== '',
        'hot' => stat_hot_content($data),
        'likes_total' => $likeSummary['total'],
        'actions' => $topActions,
        'clicks' => $clicks,
    ];
}

/** 地区名取到「国家 + 省」一级 */
function stat_region_key(string $name): string {
    $name = trim($name);
    if ($name === '') return '未知';
    $parts = preg_split('/\s+/u', $name);
    if (count($parts) === 0) return $name;
    $country = $parts[0];
    if (in_array($country, ['中国', '中华人民共和国'], true)) {
        return isset($parts[1]) ? $parts[1] : '中国';
    }
    return $country;
}

/* ---------- 轻量图表（纯 CSS / SVG，不引第三方库） ---------- */

/** 横向条形图 */
function stat_bars(array $map, int $limit = 8, string $emptyText = '暂无数据'): string {
    if (!$map) return '<p class="hint">' . e($emptyText) . '</p>';
    $map = array_slice($map, 0, $limit, true);
    $max = max(array_map('intval', array_values($map))) ?: 1;
    $h = '<div class="statbars">';
    foreach ($map as $label => $n) {
        $pct = round(((int)$n / $max) * 100, 1);
        $h .= '<div class="statbar"><span class="statbar-l" title="' . e((string)$label) . '">' . e((string)$label) . '</span>'
            . '<span class="statbar-t"><i style="width:' . $pct . '%"></i></span>'
            . '<b class="statbar-n">' . (int)$n . '</b></div>';
    }
    return $h . '</div>';
}

/** 折线图（日趋势） */
function stat_line(array $daily, int $height = 120): string {
    $vals = array_values(array_map('intval', $daily));
    $n = count($vals);
    if ($n < 2) return '<p class="hint">数据太少，先在站上逛逛攒点访问。</p>';
    $max = max($vals) ?: 1;
    $w = 640;
    $step = $w / ($n - 1);
    $pts = [];
    foreach ($vals as $i => $v) {
        $x = round($i * $step, 2);
        $y = round($height - ($v / $max) * ($height - 10) - 4, 2);
        $pts[] = $x . ',' . $y;
    }
    $area = '0,' . $height . ' ' . implode(' ', $pts) . ' ' . $w . ',' . $height;
    $first = array_key_first($daily);
    $last = array_key_last($daily);
    $sum = array_sum($vals);
    return '<div class="statline"><svg viewBox="0 0 ' . $w . ' ' . $height . '" preserveAspectRatio="none" role="img" aria-label="访问趋势">'
        . '<polygon points="' . $area . '" class="sl-fill"></polygon>'
        . '<polyline points="' . implode(' ', $pts) . '" class="sl-line"></polyline>'
        . '</svg><div class="sl-axis"><span>' . e((string)$first) . '</span><span>峰值 ' . $max . ' · 合计 ' . $sum . '</span><span>' . e((string)$last) . '</span></div></div>';
}

/** 24 小时柱状图 */
function stat_hours(array $hourly): string {
    $max = max($hourly) ?: 1;
    $h = '<div class="stathours" aria-label="24 小时分布">';
    foreach ($hourly as $hour => $n) {
        $pct = round(($n / $max) * 100, 1);
        $h .= '<span class="sth" title="' . $hour . ':00 · ' . $n . ' 次"><i style="height:' . max($pct, 2) . '%"></i><em>' . ($hour % 3 === 0 ? $hour : '') . '</em></span>';
    }
    return $h . '</div>';
}
