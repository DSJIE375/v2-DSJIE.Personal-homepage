<?php
/**
 * 安全升级脚本（命令行）
 * ------------------------------------------------------------------
 * 用法：
 *   php tools/apply-update.php ../dsjie-update-2.8.6.zip
 *   php tools/apply-update.php ../dsjie-full-2.8.6.zip --dry-run
 *   php tools/apply-update.php ../dsjie-update-2.8.6.zip --backup
 *
 * 它只做一件事：把压缩包里的「程序文件」复制到站点根目录。
 * 下面这些运行数据永远不会被写入、覆盖或删除：
 *   data/  uploads/  files/  img/  config.php  .user.ini  .git/
 * 包内若带 REMOVED.txt，只删程序文件，且同样跳过上面的保护范围。
 *
 * 解压方式按环境自动选：PHP zip 扩展 → PharData → 系统 unzip 命令。
 * 升级前建议加 --backup：会把受保护的运行数据复制到 data/backups/pre-update-时间/。
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This script can only be run from the command line.');
}

$root = dirname(__DIR__);
$args = array_slice($argv, 1);
$zipPath = '';
$dryRun = false;
$doBackup = false;

foreach ($args as $arg) {
    if ($arg === '--dry-run') { $dryRun = true; continue; }
    if ($arg === '--backup') { $doBackup = true; continue; }
    if ($arg === '-h' || $arg === '--help') {
        echo "用法：php tools/apply-update.php <升级包.zip> [--dry-run] [--backup]\n";
        exit(0);
    }
    if ($zipPath === '') $zipPath = $arg;
}

if ($zipPath === '') {
    fwrite(STDERR, "缺升级包路径。\n用法：php tools/apply-update.php <升级包.zip> [--dry-run] [--backup]\n");
    exit(1);
}
if (!is_file($zipPath)) {
    fwrite(STDERR, "找不到升级包：$zipPath\n");
    exit(1);
}
$zipPath = realpath($zipPath);

/** 受保护的路径：这些绝不写入、覆盖、删除 */
function apply_protected(string $rel): bool {
    $rel = ltrim(str_replace('\\', '/', $rel), '/');
    if (preg_match('#^(data|uploads|files|img|dist|custom|\.git)(/|$)#', $rel)) return true;
    if (in_array($rel, ['config.php', '.user.ini', '.htaccess', 'tools/apply-update.php', 'sitemap.xml', 'robots.txt'], true)) return true;
    return false;
}

/** 站长把后台目录改名过（ADMIN_DIR）时，包里的 admin/ 要落到实际目录 */
function apply_admin_dir(): string {
    $cfg = dirname(__DIR__) . '/config.php';
    if (is_file($cfg)) {
        $src = (string)@file_get_contents($cfg);
        if (preg_match('/define\(\s*[\'"]ADMIN_DIR[\'"]\s*,\s*[\'"]([A-Za-z0-9_\-]{2,32})[\'"]\s*\)/', $src, $m)) {
            return $m[1];
        }
    }
    return 'admin';
}

/** 把包内相对路径按后台改名规则映射 */
function apply_map_path(string $rel, string $adminDir): string {
    if ($adminDir === 'admin') return $rel;
    if ($rel === 'admin') return $adminDir;
    if (strpos($rel, 'admin/') === 0) return $adminDir . substr($rel, 5);
    return $rel;
}

/** 递归复制目录（用于备份受保护数据） */
function apply_copy_tree(string $src, string $dst, int &$count): void {
    if (!is_dir($src)) return;
    if (!is_dir($dst)) @mkdir($dst, 0755, true);
    $items = @scandir($src);
    if (!is_array($items)) return;
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') continue;
        $from = $src . '/' . $item;
        $to = $dst . '/' . $item;
        if (is_dir($from)) {
            if ($item === 'backups' && basename($src) === 'data') continue;   // 不把备份套进备份
            apply_copy_tree($from, $to, $count);
        } elseif (is_file($from)) {
            if (@copy($from, $to)) $count++;
        }
    }
}

/* ---------- 解压到临时目录（按环境选一种方式） ---------- */
$tmp = rtrim(sys_get_temp_dir(), '/') . '/dsjie-update-' . bin2hex(random_bytes(4));
if (!@mkdir($tmp, 0700, true) && !is_dir($tmp)) {
    fwrite(STDERR, "无法创建临时目录，请检查服务器 /tmp 权限。\n");
    exit(1);
}

$extracted = false;
$how = '';

if (class_exists('ZipArchive')) {
    $zip = new ZipArchive();
    if ($zip->open($zipPath) === true) {
        if ($zip->extractTo($tmp)) { $extracted = true; $how = 'PHP zip 扩展'; }
        $zip->close();
    }
}

if (!$extracted && class_exists('PharData')) {
    try {
        $phar = new PharData($zipPath);
        $phar->extractTo($tmp, null, true);
        $extracted = true;
        $how = 'PharData';
    } catch (Throwable $e) {
        // 继续尝试下一种
    }
}

if (!$extracted && function_exists('exec')) {
    $bin = '';
    foreach (['unzip', '/usr/bin/unzip', '/bin/unzip'] as $cand) {
        $test = @exec((strpos($cand, '/') === 0 ? escapeshellcmd($cand) : $cand) . ' -v 2>/dev/null', $o, $code);
        if ($code === 0) { $bin = $cand; break; }
    }
    if ($bin !== '') {
        $cmd = escapeshellcmd($bin) . ' -q -o ' . escapeshellarg($zipPath) . ' -d ' . escapeshellarg($tmp) . ' 2>&1';
        @exec($cmd, $out, $code);
        if ($code === 0) { $extracted = true; $how = '系统 unzip'; }
    }
}

if (!$extracted) {
    fwrite(STDERR, "这台服务器没法自动解压（zip 扩展、PharData、unzip 都不可用）。\n");
    fwrite(STDERR, "那就手动解压：把包里的程序文件覆盖到站点根目录即可，注意不要覆盖 data/ uploads/ files/ img/ 和 config.php。\n");
    exit(1);
}
echo "解压方式：$how\n";

/* ---------- 可选：升级前备份受保护的数据 ---------- */
if ($doBackup) {
    $stamp = date('Ymd_His');
    $dest = $root . '/data/backups/pre-update-' . $stamp;
    if (!is_dir($dest) && !@mkdir($dest, 0755, true) && !is_dir($dest)) {
        fwrite(STDERR, "无法创建备份目录：$dest\n");
        exit(1);
    }
    $copied = 0;
    foreach (['data', 'uploads', 'files', 'img'] as $dir) {
        apply_copy_tree($root . '/' . $dir, $dest . '/' . $dir, $copied);
    }
    if (is_file($root . '/config.php')) { @copy($root . '/config.php', $dest . '/config.php'); $copied++; }
    echo "已备份 $copied 个数据文件 → data/backups/pre-update-$stamp\n";
}

/* ---------- 逐个文件落地 ---------- */
$written = 0; $skipped = 0; $failed = 0;
$changed = [];
$removed = 0;

$it = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::LEAVES_ONLY
);

$removedList = [];
$adminDir = apply_admin_dir();
foreach ($it as $item) {
    if (!$item->isFile()) continue;
    $rel = ltrim(str_replace('\\', '/', substr($item->getPathname(), strlen($tmp))), '/');
    if ($rel === '' || strpos($rel, '__MACOSX/') === 0 || basename($rel) === '.DS_Store') continue;
    if ($rel === 'REMOVED.txt') {
        foreach (preg_split('/\r?\n/', (string)@file_get_contents($item->getPathname())) as $line) {
            $one = ltrim(trim($line), '/');
            if ($one !== '') $removedList[] = $one;
        }
        continue;
    }
    if (apply_protected($rel)) { $skipped++; continue; }
    $rel = apply_map_path($rel, $adminDir);

    $target = $root . '/' . $rel;
    if ($dryRun) { $changed[] = $rel; continue; }

    if (!is_dir(dirname($target)) && !@mkdir(dirname($target), 0755, true) && !is_dir(dirname($target))) {
        fwrite(STDERR, "无法创建目录：" . dirname($rel) . "\n");
        $failed++;
        continue;
    }
    if (!@copy($item->getPathname(), $target)) {
        fwrite(STDERR, "写入失败：$rel\n");
        $failed++;
        continue;
    }
    @chmod($target, 0644);
    $written++;
    $changed[] = $rel;
}

/* ---------- 删除清单：只删程序文件 ---------- */
foreach ($removedList as $rel) {
    if (apply_protected($rel)) continue;
    $rel = apply_map_path($rel, $adminDir);
    $target = $root . '/' . $rel;
    if (is_file($target)) {
        if ($dryRun) { $removed++; }
        elseif (@unlink($target)) { $removed++; }
    }
}

/* ---------- 清理临时目录 ---------- */
$cleanup = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::CHILD_FIRST
);
foreach ($cleanup as $item) {
    $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
}
@rmdir($tmp);

/* ---------- 报告 ---------- */
if ($dryRun) {
    echo "== 预演（未写入任何文件）==\n";
    echo "将更新 " . count($changed) . " 个文件，跳过保护路径 $skipped 个";
    if ($removed) echo "，将删除 $removed 个旧文件";
    echo "\n";
    foreach (array_slice($changed, 0, 40) as $f) echo "  · $f\n";
    if (count($changed) > 40) echo "  … 其余 " . (count($changed) - 40) . " 个\n";
    exit($failed ? 1 : 0);
}

echo "== 升级完成 ==\n";
echo "已更新 $written 个文件，跳过数据/配置 $skipped 个";
if ($removed) echo "，删除旧文件 $removed 个";
if ($failed) echo "，失败 $failed 个（见上方错误）";
echo "\n";
echo "数据目录 data/、uploads/、files/、img/ 与 config.php 均未改动。\n";
echo "建议：1) 打开前台看首页与音乐播放器；2) 登录后台确认版本号；3) 有异常先回滚备份。\n";
exit($failed ? 1 : 0);
