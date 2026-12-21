<?php
require_once __DIR__ . '/boot.php';
/** 前台匿名互动统计 API */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/lib_analytics.php';
require_once __DIR__ . '/inc/security.php';

sec_headers(false);
if (!sec_request_same_origin()) {
    http_response_code(403);
    echo json_encode(['ok' => 0], JSON_UNESCAPED_UNICODE);
    exit;
}
privacy_prune_maybe();

function analytics_reply(array $response, int $status = 200): void {
    http_response_code($status);
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    analytics_reply(['ok' => 0], 405);
}

// 访客已在隐私说明页选择「退出统计」：收下请求但一条都不记
if (isset($_COOKIE['dsjie_optout']) && (string)$_COOKIE['dsjie_optout'] === '1') {
    analytics_reply(['ok' => 1, 'optout' => 1, 'online' => analytics_online_count(), 'visits' => visit_counter_total()]);
}

// 频率限制：同一 IP 每分钟最多 120 次上报
$limit = sec_rate_hit('analytics', sec_client_ip(), 120, 60);
if (!$limit['ok']) analytics_reply(['ok' => 0], 429);

$raw = (string)file_get_contents('php://input');
if (strlen($raw) > 2048) analytics_reply(['ok' => 0], 413);
$input = json_decode($raw, true);
if (!is_array($input)) analytics_reply(['ok' => 0], 400);

$visitor = strtolower((string)($input['visitor'] ?? ''));
if (!analytics_valid_visitor($visitor)) analytics_reply(['ok' => 0], 400);
list(, , , $isBot) = ua_info((string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
if ($isBot) analytics_reply(['ok' => 1, 'online' => analytics_online_count(), 'visits' => visit_counter_total()]);

if (($input['action'] ?? '') === 'heartbeat') {
    analytics_reply(['ok' => 1, 'online' => analytics_online_update($visitor), 'visits' => visit_counter_total()]);
}

// 访客主动定位：仅地图弹窗中访客同意浏览器定位后上报（GCJ-02）。
// 地图功能未开启不收；坐标范围校验 + 单独限频，防刷定位记录。
if (($input['action'] ?? '') === 'geo') {
    $mapCfg = null;
    try {
        $siteData = load_data();
        $mapCfg = site_map_config((array)($siteData['site'] ?? []));
    } catch (Throwable $e) {}
    if ($mapCfg === null) analytics_reply(['ok' => 0], 403);
    $lat = $input['lat'] ?? null;
    $lng = $input['lng'] ?? null;
    if (!is_numeric($lat) || !is_numeric($lng)) analytics_reply(['ok' => 0], 400);
    $lat = (float)$lat;
    $lng = (float)$lng;
    if (!is_finite($lat) || !is_finite($lng)
        || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180
        || ($lat === 0.0 && $lng === 0.0)) {
        analytics_reply(['ok' => 0], 400);
    }
    $geoLimit = sec_rate_hit('analytics_geo', sec_client_ip(), 20, 3600);
    if (!$geoLimit['ok']) analytics_reply(['ok' => 0], 429);
    $acc = $input['accuracy'] ?? null;
    $acc = is_numeric($acc) && is_finite((float)$acc)
        ? max(0, min(100000, (int)round((float)$acc)))
        : null;
    list($dev, $br, $os) = ua_info((string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
    // 与站长位置的直线距离（公里，服务端算，不采信前端数值）
    $dLat = deg2rad($lat - (float)$mapCfg['lat']);
    $dLng = deg2rad($lng - (float)$mapCfg['lng']);
    $hav = sin($dLat / 2) ** 2
        + cos(deg2rad((float)$mapCfg['lat'])) * cos(deg2rad($lat)) * sin($dLng / 2) ** 2;
    $distKm = round(2 * 6371 * asin(min(1.0, sqrt($hav))), 1);
    $refPath = (string)(parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_PATH) ?? '');
    // 城市/省份/国家由访客浏览器逆地理编码后随上报（足迹热力图只聚合市级，不展示坐标）
    require_once __DIR__ . '/inc/visitor_extras.php';
    $country = strtoupper(substr(trim((string)($input['country'] ?? '')), 0, 2));
    $saved = visit_geo_log([
        't' => date('Y-m-d H:i:s'),
        'city' => footprint_city_clean($input['city'] ?? ''),
        'province' => footprint_province_normalize($input['province'] ?? ''),
        'country' => preg_match('/^[A-Z]{2}$/', $country) ? $country : '',
        'ip' => mb_substr(sec_client_ip(), 0, 45, 'UTF-8'),
        'visitor' => $visitor,
        'dev' => $dev, 'br' => $br, 'os' => $os,
        'lat' => round($lat, 6),
        'lng' => round($lng, 6),
        'acc' => $acc,
        'dist' => $distKm,
        'p' => mb_substr($refPath !== '' ? $refPath : '/', 0, 200),
    ]);
    analytics_reply(['ok' => $saved ? 1 : 0], $saved ? 200 : 500);
}

if (($input['action'] ?? '') !== 'event') analytics_reply(['ok' => 0], 400);
$type = (string)($input['type'] ?? '');
$allowed = ['page_view', 'section_view', 'button_click', 'link_click', 'download', 'guestbook_submit', 'guestbook_reply'];
if (!in_array($type, $allowed, true)) analytics_reply(['ok' => 0], 400);
$module = (string)($input['module'] ?? 'site');
$allowedModules = ['site', 'profile', 'navigation', 'about', 'works', 'essays', 'gallery', 'updates', 'friends', 'downloads', 'guestbook', 'copyright'];
if (!in_array($module, $allowedModules, true)) $module = 'site';
$label = clean_text((string)($input['label'] ?? ''), 80);
if ($label === '') $label = $type;
$saved = analytics_event_log([
    't' => date('Y-m-d H:i:s'),
    'visitor' => $visitor,
    'type' => $type,
    'module' => $module,
    'label' => $label,
]);
analytics_reply(['ok' => $saved ? 1 : 0], $saved ? 200 : 500);