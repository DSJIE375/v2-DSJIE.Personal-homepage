<?php
/**
 * 本地预览路由器（仅用于 php -S 本地/预览部署，生产环境请用 Nginx/Apache 规则，见 docs/部署说明.md）
 * 用法：php -S 127.0.0.1:8080 -t . router.php
 * 作用：禁止 Web 访问 data/、config.php、源码目录等敏感路径；未知路径返回真正的 404。
 */
$uri = urldecode((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
$path = '/' . ltrim($uri, '/');

$denyPrefixes = ['/data/', '/src/', '/templates/', '/custom/overrides/', '/install-data/', '/tools/', '/.git/'];
$denyFiles = ['/config.php', '/config.example.php', '/composer.json', '/router.php'];
/* 被拒路径显示自带 403 页（error_page 内部会设 403 状态码），与生产环境 error_page 效果一致 */
$forbidden = static function (): bool {
    if (is_file(__DIR__ . '/403.php')) { require __DIR__ . '/403.php'; }
    else { http_response_code(403); echo '403 Forbidden'; }
    return true;
};
foreach ($denyPrefixes as $p) {
    if (strpos($path, $p) === 0) return $forbidden();
}
if (in_array($path, $denyFiles, true)
    || preg_match('/\.(bak|lock|log|sh)$/i', $path)
    || (preg_match('/^\/[^\/]+\.(md|txt)$/i', $path) && $path !== '/robots.txt')) {
    return $forbidden();
}

$file = __DIR__ . $path;
if ($path !== '/' && is_file($file)) {
    return false; // 交给内置服务器处理静态文件与 PHP 脚本
}
if ($path === '/' || $path === '/index.php') {
    require __DIR__ . '/index.php';
    return true;
}
if (is_dir($file) && is_file(rtrim($file, '/') . '/index.php')) {
    return false;
}
http_response_code(404);
if (is_file(__DIR__ . '/404.php')) { require __DIR__ . '/404.php'; } else { echo '404 Not Found'; }
return true;
