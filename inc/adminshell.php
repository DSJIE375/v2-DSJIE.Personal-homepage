<?php
/**
 * 后台入口自定义 / 隐藏
 * ------------------------------------------------------------------
 * 默认后台在 /admin/。站长可以在安装向导里换，也可以随时在后台「后台入口」里改。
 * 做法：把服务器上的目录真的改名（不是遮掩），并把新名字写进 config.php 的 ADMIN_DIR，
 *       所以直接访问 /admin/ 会变成 404，扫描器找不到后台。
 * 改名后升级包里的 admin/ 会自动映射到新目录（tools/apply-update.php 和 inc/upgrade.php 都处理了）。
 */
require_once dirname(__DIR__) . '/lib.php';

function admin_dir_name(): string {
    if (defined('ADMIN_DIR')) {
        $v = trim((string)ADMIN_DIR);
        if (preg_match('/^[A-Za-z0-9_\-]{2,32}$/', $v) && $v !== '.' && $v !== '..') return $v;
    }
    return 'admin';
}

function admin_dir_reserved(): array {
    // 注意：不要放 'admin' —— 那是默认后台名，站长想从自定义名改回来时必须允许。
    // 目标目录已经存在的情况由 admin_dir_rename() 里的 file_exists 判断兜住。
    return ['data', 'uploads', 'files', 'img', 'assets', 'inc', 'tools', 'install-data', 'introduce',
        'api', 'index', 'install', 'setup', 'boot', 'lib', 'render', 'render2', 'theme',
        'search', 'thumb', 'feed', 'privacy', 'error', 'release', 'content_updates', 'docs', 'node'];
}

/**
 * 改后台目录名
 * @return array{ok:bool,msg:string,dir:string}
 */
function admin_dir_rename(string $new): array {
    $new = trim($new);
    $new = ltrim($new, '/');
    $new = rtrim($new, '/');
    if ($new === '') return ['ok' => false, 'msg' => '新目录名不能为空', 'dir' => admin_dir_name()];
    if (!preg_match('/^[A-Za-z0-9_\-]{2,32}$/', $new)) {
        return ['ok' => false, 'msg' => '只能用字母、数字、下划线和短横线，长度 2-32 位', 'dir' => admin_dir_name()];
    }
    $lower = strtolower($new);
    if (in_array($lower, admin_dir_reserved(), true)) {
        return ['ok' => false, 'msg' => '这个名称和站点已有文件/目录冲突，换一个', 'dir' => admin_dir_name()];
    }
    $root = defined('DSJIE_ROOT') ? DSJIE_ROOT : dirname(__DIR__);
    $current = admin_dir_name();
    if ($new === $current) return ['ok' => true, 'msg' => '后台地址没有变化', 'dir' => $current];

    $src = $root . '/' . $current;
    $dst = $root . '/' . $new;
    if (!is_dir($src)) return ['ok' => false, 'msg' => '没找到当前后台目录 ' . $current . '，请手动确认', 'dir' => $current];
    if (file_exists($dst)) return ['ok' => false, 'msg' => '目录 ' . $new . ' 已存在，换一个名字', 'dir' => $current];
    if (!is_writable($root)) return ['ok' => false, 'msg' => '站点根目录不可写，无法改名。请在宝塔/主机面板里把根目录权限放开后重试', 'dir' => $current];

    if (!@rename($src, $dst)) {
        return ['ok' => false, 'msg' => '改名失败，可能是文件权限或目录被占用。可先用 FTP 手动改名，再回来改配置', 'dir' => $current];
    }
    if (!admin_config_set('ADMIN_DIR', $new)) {
        // 配置没写进去就退回原目录，别把后台弄丢
        @rename($dst, $src);
        return ['ok' => false, 'msg' => '配置写入失败（config.php 不可写），已自动改回原目录', 'dir' => $current];
    }
    @file_put_contents($root . '/' . $new . '/.htaccess', "Options -Indexes\n<IfModule mod_rewrite.c>\nRewriteEngine On\nRewriteRule ^index\\.php$ - [L]\n</IfModule>\n");
    return ['ok' => true, 'msg' => '后台地址已改为 /' . $new . '/，请收藏新地址；旧地址 /' . $current . '/ 已经不存在了', 'dir' => $new];
}

/**
 * 读写 config.php 里的某个常量
 * 只替换/追加单行 define，不动站长其他配置，改之前先留一份 config.php.bak
 */
function admin_config_set(string $key, string $value): bool {
    $file = (defined('DSJIE_ROOT') ? DSJIE_ROOT : dirname(__DIR__)) . '/config.php';
    if (!is_file($file) || !is_writable($file)) return false;
    $src = (string)file_get_contents($file);
    $line = "define('" . $key . "', " . var_export((string)$value, true) . ');';
    $pattern = "/^[ \\t]*define\\(\\s*['\"]" . preg_quote($key, '/') . "['\"]\\s*,.*?\\);[ \\t]*$/m";
    if (preg_match($pattern, $src)) {
        $new = preg_replace($pattern, $line, $src, 1);
    } else {
        // 有闭合标签就插在它前面，没有就追加到文件末尾
        if (preg_match('/\\?>\\s*$/', $src)) {
            $new = preg_replace('/\\?>\\s*$/', "\n" . $line . "\n", $src, 1);
        } else {
            $new = rtrim($src, "\n") . "\n\n" . $line . "\n";
        }
    }
    if (!is_string($new) || $new === $src) return false;
    @copy($file, $file . '.bak');
    return write_auto($file, $new);
}

/** 当前后台地址（给后台页面显示用） */
function admin_dir_url(): string {
    return '/' . admin_dir_name() . '/';
}
