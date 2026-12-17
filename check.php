<?php
require_once __DIR__ . '/boot.php';
/**
 * DSJIE 部署体检：仅登录后的站长可见（自检信息不对外披露）。
 * 逐项检查 data 可达性、上传禁执行、HTTPS、display_errors、
 * install.php 是否删除、robots 是否泄露后台名等部署易漏项。
 */
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/inc/security.php';

sec_headers(false);
sec_session_start(['idle' => 7200, 'absolute' => 43200]);
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

if (empty($_SESSION['admin'])) {
    http_response_code(403);
    echo "Forbidden\n部署体检仅登录后的站长可见，请先登录后台再访问本页。\n";
    exit;
}

$root = __DIR__;
$adminDir = defined('ADMIN_DIR') ? (string)ADMIN_DIR : 'admin';
$robots = is_file($root . '/robots.txt') ? (string)@file_get_contents($root . '/robots.txt') : '';

// data/ 可达性探针（登录后才触发自请求）
$exposed = null;
$host = strtolower(trim((string)($_SERVER['SERVER_NAME'] ?? $_SERVER['HTTP_HOST'] ?? '')));
if ($host !== '' && preg_match('/^[a-z0-9.\-]+(:\d+)?$/', $host)) {
    $dir = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/check.php'))), '/');
    $probe = 'probe-' . bin2hex(random_bytes(6)) . '.txt';
    $marker = 'dsjie-probe-' . bin2hex(random_bytes(6));
    $probePath = dirname(DATA_FILE) . '/' . $probe;
    if (@file_put_contents($probePath, $marker) !== false) {
        $url = (sec_is_https() ? 'https://' : 'http://') . $host . $dir . '/data/' . $probe;
        $ctx = stream_context_create([
            'http' => ['timeout' => 2, 'ignore_errors' => true, 'follow_location' => 0],
            'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
        ]);
        $body = @file_get_contents($url, false, $ctx);
        @unlink($probePath);
        $exposed = is_string($body) && strpos($body, $marker) !== false;
    }
}

$checks = [
    ['程序版本', dsjie_version() !== '', dsjie_version() ?: 'version.txt 缺失或格式异常'],
    ['PHP 版本 >= 8.0', version_compare(PHP_VERSION, '8.0', '>='), PHP_VERSION],
    ['已安装（账号+身份文件齐全）', DSJIE_INSTALLED, DSJIE_INSTALL_STATE],
    ['data/ 可写', is_dir(dirname(DATA_FILE)) && is_writable(dirname(DATA_FILE)), ''],
    ['data/.htaccess 存在（Apache）', is_file(dirname(DATA_FILE) . '/.htaccess'), 'Nginx 请另加 location ^~ /data/ { deny all; }'],
    ['data/ 不可被 Web 直接访问', $exposed === false, $exposed === null ? '自检请求未完成，请手动访问 /data/content.json 确认返回 403/404 或空白' : ($exposed ? '已暴露！立即按 docs/SECURITY.md 加服务器规则' : '')],
    ['uploads/.htaccess 禁脚本执行', is_file(UPLOAD_DIR . '/.htaccess'), 'Nginx 规则见 docs/SECURITY.md'],
    ['files/.htaccess 禁脚本执行', is_file(FILES_DIR . '/.htaccess'), ''],
    ['HTTPS', sec_is_https(), sec_is_https() ? '' : '未检测到 HTTPS，登录与留言口令会明文传输'],
    ['display_errors 关闭', !filter_var(ini_get('display_errors'), FILTER_VALIDATE_BOOLEAN), '生产环境应关闭（DSJIE_DEBUG=false）'],
    ['install.php 已删除', !is_file($root . '/install.php'), is_file($root . '/install.php') ? '装完请删除 install.php，需要时再上传' : ''],
    ['robots.txt 不泄露后台目录名', $robots === '' || strpos($robots, '/' . $adminDir . '/') === false, '在后台重新生成 SEO 文件可清理旧 robots'],
    ['无 config.php.bak 残留', !is_file($root . '/config.php.bak'), is_file($root . '/config.php.bak') ? '根目录 .bak 可能被直接下载，请删除' : ''],
    ['恢复密钥已设置', defined('RECOVERY_KEY') && trim((string)RECOVERY_KEY) !== '', 'config.php 设置 RECOVERY_KEY 并离线保存，忘记密码时用它恢复'],
    ['mbstring', extension_loaded('mbstring'), extension_loaded('mbstring') ? '' : '未启用时走兼容层，建议开启'],
    ['GD（缩略图/EXIF 剥离）', extension_loaded('gd'), ''],
    ['OpenSSL（SMTP TLS/备份加密）', extension_loaded('openssl'), ''],
    ['cURL（在线升级/地区解析）', extension_loaded('curl'), extension_loaded('curl') ? '' : '未启用时走 HTTPS Stream 兜底'],
    ['可信代理配置', true, sec_trusted_proxies() ? implode(',', sec_trusted_proxies()) : '未配置（默认不信任 X-Forwarded-For，推荐）'],
    ['在线地区解析', true, (defined('GEOIP_REMOTE_ENABLED') && GEOIP_REMOTE_ENABLED) ? '已开启：访客 IP 会以 HTTPS 发给第三方' : '已关闭（默认）'],
];

echo 'DSJIE 部署体检（仅站长可见）' . "\n\n";
foreach ($checks as [$label, $ok, $note]) {
    echo ($ok ? '[OK]   ' : '[CHECK]') . ' ' . $label . ($note !== '' ? ' — ' . $note : '') . "\n";
}
