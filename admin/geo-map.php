<?php
/** 后台定位记录地图：站内弹窗查看访客与站长位置，不跳转外部地图网站。 */

/**
 * 后台地图配置：即使前台地图入口关闭，只要站长坐标已填写，
 * 查看历史定位记录时仍显示站长位置；坐标未填时只显示访客位置。
 */
function admin_geo_map_config(array $site): array {
    $forced = $site;
    $forced['map_enabled'] = '1';
    $cfg = function_exists('site_map_config') ? site_map_config($forced) : null;
    if ($cfg === null) {
        return [
            'owner' => null,
            'amap_key' => trim((string)($site['map_amap_key'] ?? '')),
            'amap_security' => trim((string)($site['map_amap_security'] ?? '')),
        ];
    }
    $avatar = trim((string)($cfg['avatar'] ?? ''));
    if ($avatar !== '' && !preg_match('#^(https?:)?//|^/|^data:|^\.\./#i', $avatar)) {
        $avatar = '../' . ltrim($avatar, '/');
    }
    return [
        'owner' => [
            'nickname' => (string)($cfg['nickname'] ?? ''),
            'avatar' => $avatar,
            'avatar_text' => (string)($cfg['avatar_text'] ?? ''),
            'name' => (string)($cfg['name'] ?? ''),
            'lat' => (float)$cfg['lat'],
            'lng' => (float)$cfg['lng'],
        ],
        'amap_key' => (string)($cfg['amap_key'] ?? ''),
        'amap_security' => (string)($cfg['amap_security'] ?? ''),
    ];
}

/** 输出站内地图按钮；坐标均为 GCJ-02。 */
function admin_geo_map_button(float $lat, float $lng, string $label, string $class = 'vgeo'): string {
    return '<button type="button" class="' . e($class) . ' admin-geo-map-btn" data-admin-geo-map'
        . ' data-lat="' . e(number_format($lat, 6, '.', '')) . '"'
        . ' data-lng="' . e(number_format($lng, 6, '.', '')) . '"'
        . ' title="查看地图">' . e($label) . '</button>';
}

/** 输出配置与脚本（同一请求只输出一次）。 */
function admin_geo_map_assets(array $site): string {
    static $done = false;
    if ($done) return '';
    $done = true;
    if (!$site && !empty($GLOBALS['data']['site']) && is_array($GLOBALS['data']['site'])) {
        $site = $GLOBALS['data']['site'];
    }
    $cfg = admin_geo_map_config($site);
    return '<script>window.ADMIN_GEO_MAP_CONFIG='
        . json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        . ';</script><script defer src="' . e(asset_url('admin/geo-map.js', '../')) . '"></script>';
}
