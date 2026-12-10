<?php
/**
 * 一键在线升级
 * ------------------------------------------------------------------
 * 后台点一次：检查新版 → 下载升级包 → 校验 SHA256 → 备份数据 → 覆盖程序文件 → 报告结果
 * 硬规则（和命令行脚本 tools/apply-update.php 完全一致）：
 *   data/ uploads/ files/ img/ config.php .user.ini 永远不写、不删
 *   后台目录被改名过（ADMIN_DIR）时，包里的 admin/ 会自动映射到你的实际目录
 * 失败可回滚：覆盖前把被改的文件存到 data/backups/upgrade-<时间>/，回滚按钮一键还原
 */
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/release.php';
require_once __DIR__ . '/adminshell.php';

function upgrade_work_dir(): string {
    $dir = dirname(DATA_FILE) . '/upgrades';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    return $dir;
}

function upgrade_state_file(): string {
    return dirname(DATA_FILE) . '/upgrade_state.json';
}

function upgrade_state(): array {
    $default = ['at' => '', 'from' => '', 'to' => '', 'result' => '', 'message' => '', 'written' => 0, 'skipped' => 0, 'failed' => 0, 'rollback_dir' => ''];
    if (!is_file(upgrade_state_file())) return $default;
    $j = json_decode((string)@file_get_contents(upgrade_state_file()), true);
    return is_array($j) ? array_merge($default, $j) : $default;
}

function upgrade_state_save(array $state): void {
    write_auto(upgrade_state_file(), json_encode($state, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}

/** 受保护路径：升级绝不触碰 */
function upgrade_protected(string $rel): bool {
    $rel = ltrim(str_replace('\\', '/', $rel), '/');
    if (preg_match('#^(data|uploads|files|img|dist|\.git|\.github)(/|$)#', $rel)) return true;
    if (in_array($rel, ['config.php', '.user.ini', 'tools/apply-update.php', 'sitemap.xml', 'robots.txt'], true)) return true;
    return false;
}

/** 检查最新版：优先进程 latest.json（自建发布包），退回 GitHub Release */
function upgrade_check(?string &$error = null): ?array {
    $error = '';
    // 1) GitHub Release API
    $api = 'https://api.github.com/repos/' . release_repo() . '/releases/latest';
    $res = release_http_get($api);
    $status = (int)($res['status'] ?? 0);
    if ($status === 200 && is_string($res['body'] ?? null) && $res['body'] !== '') {
        $j = json_decode((string)$res['body'], true);
        if (is_array($j) && !empty($j['tag_name'])) {
            $version = (string)$j['tag_name'];
            $zip = '';
            $sha = '';
            $manifest = '';
            foreach ((array)($j['assets'] ?? []) as $asset) {
                $name = strtolower((string)($asset['name'] ?? ''));
                if (substr($name, -4) === '.zip' && ($zip === '' || strpos($name, 'universal') !== false)) {
                    $zip = (string)($asset['browser_download_url'] ?? '');
                }
                if ($name === 'latest.json') $manifest = (string)($asset['browser_download_url'] ?? '');
            }
            if ($manifest !== '') {
                $mj = release_http_get($manifest);
                if ((int)($mj['status'] ?? 0) === 200 && is_string($mj['body'] ?? null) && $mj['body'] !== '') {
                    $m = json_decode((string)$mj['body'], true);
                    if (is_array($m)) {
                        $pkg = (array)($m['packages'] ?? []);
                        $first = $pkg ? reset($pkg) : [];
                        if (is_array($first)) {
                            if (!empty($first['url'])) $zip = (string)$first['url'];
                            if (!empty($first['sha256'])) $sha = (string)$first['sha256'];
                        }
                    }
                }
            }
            if ($zip !== '' && strpos($zip, 'http') !== 0) {
                $zip = 'https://github.com/' . release_repo() . '/releases/download/' . rawurlencode($version) . '/' . rawurlencode(basename($zip));
            }
            return [
                'version' => $version,
                'current' => release_current_version(),
                'newer' => release_is_newer($version, release_current_version()),
                'zip' => $zip,
                'sha256' => $sha,
                'notes' => (string)($j['body'] ?? ''),
                'published' => (string)($j['published_at'] ?? ''),
                'source' => 'github',
            ];
        }
        $error = 'GitHub API 返回的数据无效，未找到正式 Release 版本信息。';
        return null;
    }
    if ($status === 404) {
        $error = 'GitHub 返回 404：仓库路径无效，或仓库尚未发布正式 Release。';
    } elseif ($status === 403 || $status === 429) {
        $error = 'GitHub API 请求受限（HTTP ' . $status . '），可能触发访问频率限制。请稍后重试。';
    } elseif ($status >= 500) {
        $error = 'GitHub 服务暂时异常（HTTP ' . $status . '），请稍后重试。';
    } elseif ($status > 0) {
        $error = 'GitHub API 返回 HTTP ' . $status . '，请检查仓库可访问性和 API 响应。';
    } else {
        $detail = trim((string)($res['detail'] ?? ''));
        $error = '服务器无法连接 GitHub API。请检查服务器 DNS、出站网络、PHP cURL/allow_url_fopen 和 CA 证书。'
            . ($detail !== '' ? ' 诊断信息：' . $detail : '');
    }
    return null;
}

/** 下载升级包到本地，返回文件路径 */
function upgrade_download(string $url, ?string &$error = null): ?string {
    $error = '';
    if (!preg_match('#^https?://#i', $url)) { $error = '升级包地址无效。'; return null; }
    $name = 'pkg-' . date('YmdHis') . '-' . bin2hex(random_bytes(3)) . '.zip';
    $target = upgrade_work_dir() . '/' . $name;

    $ok = false;
    if (function_exists('curl_init')) {
        $fp = @fopen($target, 'wb');
        if ($fp) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_FILE => $fp,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 5,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => 180,
                CURLOPT_USERAGENT => 'DSJIE-Updater/3.0',
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);
            $ok = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if ($ok === false || $status >= 400) {
                $error = '下载失败（HTTP ' . $status . '）：' . curl_error($ch);
                $ok = false;
            }
            curl_close($ch);
            fclose($fp);
        } else {
            $error = '无法写入临时文件，请检查 data/ 目录权限。';
        }
    }
    if (!$ok && $error === '' && filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
        $ctx = stream_context_create(['http' => ['timeout' => 120, 'follow_location' => 1]]);
        $body = @file_get_contents($url, false, $ctx);
        if (is_string($body) && $body !== '') { file_put_contents($target, $body); $ok = true; }
        else $error = '下载失败，服务器可能连不上外网。';
    }
    if (!$ok) {
        @unlink($target);
        if ($error === '') $error = '下载失败，请改用「上传升级包」。';
        return null;
    }
    if (filesize($target) < 2048) {
        @unlink($target);
        $error = '下载到的文件太小，不像升级包，已丢弃。';
        return null;
    }
    return $target;
}

/** 解压（zip 扩展 → PharData → 系统 unzip） */
function upgrade_extract(string $zipPath, ?string &$error = null): ?string {
    $error = '';
    $tmp = upgrade_work_dir() . '/x-' . bin2hex(random_bytes(4));
    if (!@mkdir($tmp, 0700, true) && !is_dir($tmp)) { $error = '无法创建解压目录。'; return null; }

    if (class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) === true) {
            $zip->extractTo($tmp);
            $zip->close();
            return $tmp;
        }
    }
    if (class_exists('PharData')) {
        try {
            $phar = new PharData($zipPath);
            $phar->extractTo($tmp, null, true);
            return $tmp;
        } catch (Throwable $e) { /* 继续 */ }
    }
    if (function_exists('exec')) {
        foreach (['unzip', '/usr/bin/unzip', '/bin/unzip'] as $bin) {
            @exec(escapeshellcmd($bin) . ' -v >/dev/null 2>&1', $o, $code);
            if ($code !== 0) continue;
            @exec(escapeshellcmd($bin) . ' -q -o ' . escapeshellarg($zipPath) . ' -d ' . escapeshellarg($tmp) . ' 2>&1', $out, $code2);
            if ($code2 === 0) return $tmp;
        }
    }
    $error = '这台服务器没法自动解压（zip 扩展 / PharData / unzip 都不可用），请手动覆盖升级。';
    return null;
}

function upgrade_rmtree(string $dir): void {
    if (!is_dir($dir)) return;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($dir);
}

/** 备份受保护数据（升级前保险） */
function upgrade_backup_data(): string {
    $dest = dirname(DATA_FILE) . '/backups/upgrade-' . date('Ymd_His');
    @mkdir($dest, 0755, true);
    $root = dirname(DATA_FILE);
    foreach (['content.json', 'admin.json', 'identity.php', 'music.json', 'trash.json', 'likes.json', 'like_votes.json', 'friend_apps.json'] as $f) {
        if (is_file($root . '/' . $f)) @copy($root . '/' . $f, $dest . '/' . $f);
    }
    return $dest;
}

/**
 * 应用升级包
 * @return array{ok:bool,message:string,written:int,skipped:int,failed:int,rollback_dir:string}
 */
function upgrade_apply(string $zipPath, string $expectSha = '', bool $dryRun = false, ?string &$error = null): array {
    $error = '';
    $result = ['ok' => false, 'message' => '', 'written' => 0, 'skipped' => 0, 'failed' => 0, 'rollback_dir' => ''];

    if (!is_file($zipPath)) { $error = '升级包不存在。'; return $result; }

    // 校验完整性
    if ($expectSha !== '') {
        $actual = hash_file('sha256', $zipPath);
        if (!hash_equals(strtolower($expectSha), strtolower((string)$actual))) {
            $error = '校验不通过：文件 SHA256 与发布清单不一致，已中止（不会改动任何文件）。';
            return $result;
        }
    }

    $tmp = upgrade_extract($zipPath, $error);
    if ($tmp === null) return $result;

    // 兼容「包里有单层根目录」的情况
    $entries = array_values(array_diff(scandir($tmp) ?: [], ['.', '..']));
    if (count($entries) === 1 && is_dir($tmp . '/' . $entries[0]) && !is_file($tmp . '/index.php')) {
        $tmp = $tmp . '/' . $entries[0];
    }

    $root = defined('DSJIE_ROOT') ? DSJIE_ROOT : dirname(__DIR__);
    $adminDir = function_exists('admin_dir_name') ? admin_dir_name() : 'admin';
    $rollback = dirname(DATA_FILE) . '/backups/upgrade-files-' . date('Ymd_His');
    if (!$dryRun) @mkdir($rollback, 0755, true);

    $manifest = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::LEAVES_ONLY);
    foreach ($it as $file) {
        if (!$file->isFile()) continue;
        $rel = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($tmp))), '/');
        if ($rel === '' || strpos($rel, '__MACOSX/') === 0 || basename($rel) === '.DS_Store') continue;
        if ($rel === 'REMOVED.txt') continue;
        if (upgrade_protected($rel)) { $result['skipped']++; continue; }

        // 后台目录改名映射：包里的 admin/ 落到真实目录
        $target = $rel;
        if ($adminDir !== 'admin') {
            if ($rel === 'admin') $target = $adminDir;
            elseif (strpos($rel, 'admin/') === 0) $target = $adminDir . substr($rel, 5);
        }
        $dest = $root . '/' . $target;

        if ($dryRun) { $manifest[] = $target; $result['written']++; continue; }

        $dir = dirname($dest);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) { $result['failed']++; continue; }

        // 覆盖前存一份旧文件，供回滚
        if (is_file($dest)) {
            $bak = $rollback . '/files/' . $target;
            @mkdir(dirname($bak), 0755, true);
            @copy($dest, $bak);
        }
        if (@copy($file->getPathname(), $dest)) {
            @chmod($dest, 0644);
            $result['written']++;
            $manifest[] = $target;
        } else {
            $result['failed']++;
        }
    }

    // 删除清单
    if (!$dryRun && is_file($tmp . '/REMOVED.txt')) {
        foreach (preg_split('/\r?\n/', (string)file_get_contents($tmp . '/REMOVED.txt')) as $line) {
            $one = ltrim(trim($line), '/');
            if ($one === '' || upgrade_protected($one)) continue;
            if ($adminDir !== 'admin' && strpos($one, 'admin/') === 0) $one = $adminDir . substr($one, 5);
            if (is_file($root . '/' . $one)) @unlink($root . '/' . $one);
        }
    }

    if (!$dryRun) {
        @file_put_contents($rollback . '/manifest.json', json_encode(['at' => date('c'), 'files' => $manifest], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        upgrade_rmtree($tmp);
        // 升级后重建 SEO 静态文件
        if (is_file($root . '/inc/seo.php')) {
            require_once $root . '/inc/seo.php';
            $data = load_data();
            @seo_generate($data);
        }
    } else {
        upgrade_rmtree($tmp);
    }

    $result['ok'] = $result['failed'] === 0;
    $result['rollback_dir'] = $rollback;
    $result['message'] = $dryRun
        ? '预演完成：将更新 ' . $result['written'] . ' 个文件，跳过 ' . $result['skipped'] . ' 个数据文件。'
        : '升级完成：更新 ' . $result['written'] . ' 个文件，跳过数据 ' . $result['skipped'] . ' 个' . ($result['failed'] ? '，失败 ' . $result['failed'] . ' 个' : '') . '。';
    return $result;
}

/** 回滚到某个备份点 */
function upgrade_rollback(string $rollbackDir, ?string &$error = null): bool {
    $error = '';
    $manifestFile = $rollbackDir . '/manifest.json';
    if (!is_file($manifestFile)) { $error = '找不到这个备份点的清单。'; return false; }
    $m = json_decode((string)file_get_contents($manifestFile), true);
    $files = (array)($m['files'] ?? []);
    $root = defined('DSJIE_ROOT') ? DSJIE_ROOT : dirname(__DIR__);
    $restored = 0;
    foreach ($files as $rel) {
        $bak = $rollbackDir . '/files/' . $rel;
        if (!is_file($bak)) continue;
        $dest = $root . '/' . $rel;
        @mkdir(dirname($dest), 0755, true);
        if (@copy($bak, $dest)) $restored++;
    }
    if ($restored === 0) { $error = '备份里没有可还原的文件。'; return false; }
    return true;
}

/** 列出可回滚的备份点 */
function upgrade_rollback_points(): array {
    $dir = dirname(DATA_FILE) . '/backups';
    $out = [];
    if (!is_dir($dir)) return $out;
    foreach ((array)scandir($dir) as $name) {
        if (strpos($name, 'upgrade-files-') !== 0) continue;
        $full = $dir . '/' . $name;
        if (!is_file($full . '/manifest.json')) continue;
        $out[] = ['dir' => $full, 'name' => $name, 'at' => date('Y-m-d H:i:s', (int)filemtime($full . '/manifest.json'))];
    }
    usort($out, static function ($a, $b) { return strcmp($b['at'], $a['at']); });
    return $out;
}
