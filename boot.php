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
    @chmod($__root . '/config.php', 0644);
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
);
foreach ($__defaults as $__k => $__v) {
    if (!defined($__k)) define($__k, $__v);
}
unset($__defaults, $__k, $__v);

// 5) 安装状态：给入口与安装向导共用（有账号 + 有站点身份 = 已安装）
if (!defined('DSJIE_INSTALLED')) {
    define('DSJIE_INSTALLED', is_file(IDENTITY_FILE) && is_file(ADMIN_FILE));
}

// 6) 会话目录兜底：主机把 session.save_path 指到不存在/不可写的位置时，后台会一直登不进去
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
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

unset($__root, $__d);
