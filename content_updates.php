<?php
require_once __DIR__ . '/boot.php';
/** Public page content refresh endpoint. */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, max-age=0, must-revalidate');

require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/inc/security.php';
sec_headers(false);
$cuLimit = sec_rate_hit('content_updates', sec_client_ip(), 120, 60);
if (!$cuLimit['ok']) {
    http_response_code(429);
    echo json_encode(['ok' => false], JSON_UNESCAPED_UNICODE);
    exit;
}
require_once __DIR__ . '/setup.php';

$version = is_file(DATA_FILE) ? (string)hash_file('sha256', DATA_FILE) : '';
if ($version !== '') {
    header('ETag: "' . $version . '"');
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', (int)@filemtime(DATA_FILE)) . ' GMT');
    if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''), '"') === $version
        && empty($_GET['since'])) { http_response_code(304); exit; }
}
$since = substr((string)($_GET['since'] ?? ''), 0, 64);
if ($since !== '' && $version !== '' && hash_equals($version, $since)) {
    echo json_encode(['ok' => true, 'changed' => false, 'version' => $version], JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode([
    'ok' => true,
    'changed' => true,
    'version' => $version,
    'siteVersion' => $site_version,
    'sections' => $sections,
    'radar' => $radar,
    'gbook' => array_slice($gbook, 0, 20),
    'gbookTotal' => count($gbook),
    'siteName' => (string)($s['name'] ?? ''),
    'nickname' => site_nickname($s),
    'birthdayYear' => (int)($s['birthday_year'] ?? 0),
], $enc);
