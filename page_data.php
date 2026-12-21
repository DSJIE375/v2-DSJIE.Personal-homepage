<?php
require_once __DIR__ . '/boot.php';
/** 页面大块数据外置（板块 HTML / 语言词条）：独立缓存，不再内联进每个页面。 */
$type = (string)($_GET['type'] ?? '');
header('Content-Type: application/javascript; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if ($type === 'i18n') {
    require_once __DIR__ . '/inc/i18n.php';
    $etag = '"' . md5((string)@filemtime(__DIR__ . '/inc/i18n.php') . ':' . (string)@filemtime(__DIR__ . '/data/i18n.json')) . '"';
    header('ETag: ' . $etag);
    header('Cache-Control: public, max-age=604800, immutable');
    if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) { http_response_code(304); exit; }
    echo 'window.__I18N=' . json_encode(i18n_config(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';';
    exit;
}

if ($type === 'sections') {
    $preview = !empty($_GET['preview']);
    if (!$preview) {
        $etagSrc = '';
        foreach (['data/content.json', 'version.txt', 'data/visit_geo.php'] as $f) {
            $p = __DIR__ . '/' . $f;
            $etagSrc .= $f . ':' . (is_file($p) ? filemtime($p) . ':' . filesize($p) : '0') . ';';
        }
        $etag = '"' . md5($etagSrc) . '"';
        header('ETag: ' . $etag);
        header('Cache-Control: public, max-age=60, must-revalidate');
        if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) { http_response_code(304); exit; }
    } else {
        header('Cache-Control: no-store, private');
    }
    require __DIR__ . '/setup.php';
    echo 'window.__SECTIONS=' . json_encode($sections, $enc) . ';';
    exit;
}

http_response_code(404);
echo '/* unknown */';
