<?php
/**
 * 统一引导（boot.php）
 * ------------------------------------------------------------
 * 目的：让同一份源码包既能给全新站点用，也能直接覆盖到老站点上。
 *   · 老站：config.php 已存在 → 这里一个字节都不改，data/uploads/files 原样
 *   · 新站：还没有 config.php → 从 config.example.php 生成一份，并补齐运行目录
 * 每个入口文件顶部都会先经过这里，require_once 幂等，重复包含无副作用。
 */
if (defined('DSJIE_BOOT')) return;
define('DSJIE_BOOT', true);

$__root = __DIR__;

// 1) 配置：只在“全新解压、还没有配置”时生成；永远不覆盖站长已有的 config.php
if (!is_file($__root . '/config.php') && is_file($__root . '/config.example.php')) {
    @copy($__root . '/config.example.php', $__root . '/config.php');
    @chmod($__root . '/config.php', 0640);
}

// 2) 运行目录：有些解压工具会丢掉空目录，这里补齐（已存在则跳过）
foreach (array('data', 'uploads', 'files') as $__d) {
    if (!is_dir($__root . '/' . $__d)) @mkdir($__root . '/' . $__d, 0755, true);
}

// 2.5) 数据目录保护文件：只在缺失时补，老站已有的绝不改动
$__protect = array(
    '.htaccess' => "# 禁止通过 Web 访问数据目录（配置/账号/访问日志）\n"
                 . "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n"
                 . "<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n",
    'index.php' => "<?php http_response_code(403); exit(\"Forbidden\");\n",
);
foreach ($__protect as $__f => $__c) {
    if (!is_file($__root . '/data/' . $__f)) @file_put_contents($__root . '/data/' . $__f, $__c);
}
unset($__protect, $__f, $__c);

// 2.6) 上传目录保护：禁止脚本执行（Apache）。Nginx 规则见 docs/SECURITY.md 模板。
// 只在缺失时补，不覆盖站长已有规则。svg/html 即使被上传也只会当附件/沙盒内容。
$__uploadProtect = "# 上传目录禁止执行脚本（纵深防御）\n"
    . "Options -Indexes -ExecCGI\n"
    . "<FilesMatch \"\\.(php[0-9]*|phtml|phar|cgi|pl|asp|aspx|jsp|shtml|html?)$\">\n"
    . "    <IfModule mod_authz_core.c>\n        Require all denied\n    </IfModule>\n"
    . "    <IfModule !mod_authz_core.c>\n        Order allow,deny\n        Deny from all\n    </IfModule>\n"
    . "</FilesMatch>\n"
    . "<IfModule mod_headers.c>\n"
    . "    Header set X-Content-Type-Options \"nosniff\"\n"
    . "    <FilesMatch \"\\.svg$\">\n"
    . "        Header set Content-Security-Policy \"sandbox\"\n"
    . "        Header set Content-Disposition \"attachment\"\n"
    . "    </FilesMatch>\n"
    . "</IfModule>\n";
foreach (array('uploads', 'files') as $__d) {
    if (!is_file($__root . '/' . $__d . '/.htaccess')) {
        @file_put_contents($__root . '/' . $__d . '/.htaccess', $__uploadProtect);
    }
    if (!is_file($__root . '/' . $__d . '/index.php')) {
        @file_put_contents($__root . '/' . $__d . '/index.php', "<?php http_response_code(403); exit(\"Forbidden\");\n");
    }
}
unset($__uploadProtect);

// 3) 还是缺配置（目录不可写 / 模板缺失）→ 给一页人话说明，不白屏
if (!is_file($__root . '/config.php')) {
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "缺少 config.php：请确认站点根目录可写，或手动把 config.example.php 复制成 config.php。\n");
        exit(1);
    }
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
    }
    echo '<!doctype html><html lang="zh-CN"><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<title>还差一步</title>'
       . '<body style="margin:0;display:flex;min-height:100vh;align-items:center;justify-content:center;'
       . 'background:#0e0e10;color:#eaeaea;font:15px/1.8 -apple-system,BlinkMacSystemFont,\'Segoe UI\',sans-serif">'
       . '<div style="max-width:460px;padding:28px 26px;border:1px solid #2a2a2e;border-radius:16px;background:#151518">'
       . '<h1 style="font-size:20px;margin:0 0 12px">站点配置还没生成</h1>'
       . '<p style="margin:0 0 10px;color:#a9a9b2">程序需要根目录有 config.php。通常是站点根目录不可写。可以：</p>'
       . '<ol style="margin:0 0 14px;padding-left:20px;color:#cfcfd6">'
       . '<li>把站点根目录权限设为可写（755 / 644，属主为运行 PHP 的用户）</li>'
       . '<li>或者手动把 <code>config.example.php</code> 复制一份，改名成 <code>config.php</code></li>'
       . '</ol>'
       . '<p style="margin:0;color:#7d7d88;font-size:13px">处理完刷新本页即可继续安装。</p>'
       . '</div></body></html>';
    exit;
}

require_once $__root . '/config.php';

// 4) 老站用的是旧版 config.php 时，补齐本版新增的默认值，避免“未定义常量”
$__defaults = array(
    'DSJIE_ROOT'         => $__root,
    'DATA_FILE'          => $__root . '/data/content.json',
    'ADMIN_FILE'         => $__root . '/data/admin.json',
    'IDENTITY_FILE'      => $__root . '/data/identity.php',
    'UPLOAD_DIR'         => $__root . '/uploads',
    'FILES_DIR'          => $__root . '/files',
    'SITE_GITHUB_REPO'   => '',
    'ADMIN_USER_DEFAULT' => 'admin',
    'ADMIN_PASS_DEFAULT' => '',
    'MAX_UPLOAD_MB'      => 20,
    'GB_COOLDOWN'        => 8,
    'ADMIN_DIR'          => 'admin',
    'SITE_URL'           => '',
    // 可信反向代理网段（逗号分隔 CIDR，如 '127.0.0.1/32,::1/128'）。
    // 默认空 = 不信任任何 X-Forwarded-For，只用 REMOTE_ADDR（防伪造 IP 绕限流）。
    'TRUSTED_PROXIES'    => '',
    // 在线地区解析默认关闭：开启后会把访客 IP 以 HTTPS 发给第三方（见 docs/SECURITY.md）。
    'GEOIP_REMOTE_ENABLED' => false,
    // 恢复密钥（可选）：身份文件丢失/重装时在安装向导里输入；留空则只能用令牌文件。
    'RECOVERY_KEY'       => '',
    // 调试开关：生产默认关（不向访客显示 PHP 错误详情，只写 error_log）。
    'DSJIE_DEBUG'        => false,
);
foreach ($__defaults as $__k => $__v) {
    if (!defined($__k)) define($__k, $__v);
}
unset($__defaults, $__k, $__v);

// 5) 安装状态三态：installed（双文件齐）/ fresh（双文件都缺，首次安装）/
//    partial（只缺一个：疑似误删或恢复不完整，绝不开放未授权重装，
//    必须用令牌文件或 RECOVERY_KEY 证明服务器控制权，见 install.php）。
if (!defined('DSJIE_INSTALLED')) {
    define('DSJIE_INSTALLED', is_file(IDENTITY_FILE) && is_file(ADMIN_FILE));
}
if (!defined('DSJIE_INSTALL_STATE')) {
    $__hasId = is_file(IDENTITY_FILE);
    $__hasAdmin = is_file(ADMIN_FILE);
    define('DSJIE_INSTALL_STATE', ($__hasId && $__hasAdmin) ? 'installed'
        : ((!$__hasId && !$__hasAdmin) ? 'fresh' : 'partial'));
    unset($__hasId, $__hasAdmin);
}

// 5.5) 版本号单一来源：根目录 version.txt（代码里不再写死版本号）
if (!defined('DSJIE_VERSION')) {
    $__v = is_file($__root . '/version.txt') ? trim((string)@file_get_contents($__root . '/version.txt')) : '';
    define('DSJIE_VERSION', preg_match('/^[vV]?[0-9]+(?:\.[0-9]+){1,3}(?:[-+][A-Za-z0-9.-]+)?$/', $__v) ? $__v : '');
    unset($__v);
}

// 5.6) 生产环境不向访客显示错误详情（路径/堆栈），只记录日志；CLI 与调试模式除外
if (PHP_SAPI !== 'cli' && !DSJIE_DEBUG) {
    @ini_set('display_errors', '0');
    @ini_set('display_startup_errors', '0');
    @ini_set('log_errors', '1');
}

// 6) 会话目录兜底：主机把 session.save_path 指到不存在/不可写的位置时，后台会一直登不进去
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    // 会话 Cookie 安全默认值（各入口 session_start 前统一生效，不依赖 php.ini）
    @ini_set('session.use_strict_mode', '1');
    @ini_set('session.cookie_httponly', '1');
    @ini_set('session.cookie_samesite', 'Lax');
    $__https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    if (!$__https && TRUSTED_PROXIES !== ''
        && (string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') {
        // 仅在配置了可信代理时才采信转发协议（精确网段校验在 inc/security.php）
        $__https = true;
    }
    if ($__https) @ini_set('session.cookie_secure', '1');
    unset($__https);
    $__sp = (string)ini_get('session.save_path');
    $__sp = $__sp !== '' ? preg_replace('/^\d+;/', '', $__sp) : '';
    if ($__sp === '' || !is_dir($__sp) || !is_writable($__sp)) {
        $__tmp = sys_get_temp_dir();
        if ($__tmp !== '' && is_dir($__tmp) && is_writable($__tmp)) {
            @ini_set('session.save_path', $__tmp);
        }
    }
    unset($__tmp);
}
unset($__sp);

// 7) 静态资源自动版本号：按文件修改时间生成 ?v=，改完文件刷新即是新版，不用手动改版本号、不用清缓存
if (!function_exists('asset_url')) {
    function asset_url(string $path, string $prefix = ''): string {
        $clean = ltrim(str_replace('\\', '/', $path), '/');
        $file = __DIR__ . '/' . $clean;
        $v = is_file($file) ? (string)@filemtime($file) : '';
        return $prefix . $clean . ($v !== '' && $v !== '0' ? '?v=' . $v : '');
    }
}

unset($__root, $__d);
