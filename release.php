<?php
require_once __DIR__ . '/boot.php';
/** 公开只读版本信息接口：仅返回当前程序版本和已缓存的 GitHub Release 信息。 */
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/inc/security.php';
require_once __DIR__ . '/inc/release.php';

sec_headers(false);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$rl = sec_rate_hit('release', sec_client_ip(), 60, 60);
if (!$rl['ok']) {
    http_response_code(429);
    echo json_encode(['ok' => false], JSON_UNESCAPED_UNICODE);
    exit;
}
$meta = release_meta();
echo json_encode([
    'ok' => true,
    'version' => release_current_version(),
    'latest' => $meta['remote_version'] !== '' ? [
        'version' => $meta['remote_version'],
        'title' => $meta['remote_title'],
        'date' => $meta['remote_date'],
        'url' => $meta['remote_url'],
    ] : null,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
