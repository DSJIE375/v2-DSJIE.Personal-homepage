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

function upgrade_progress_file(): string {
    return upgrade_work_dir() . '/progress.json';
}

function upgrade_progress_update(string $stage, string $title, int $percent, string $message, bool $active = true): void {
    $id = (string)($GLOBALS['upgrade_progress_id'] ?? '');
    if (!preg_match('/^[a-f0-9]{24}$/', $id)) return;
    $state = [
        'id' => $id,
        'stage' => $stage,
        'title' => $title,
        'percent' => max(0, min(100, $percent)),
        'message' => $message,
        'active' => $active,
        'updated_at' => time(),
    ];
    write_auto(upgrade_progress_file(), json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

function upgrade_progress_read(): array {
    $file = upgrade_progress_file();
    if (!is_file($file)) return ['id' => '', 'stage' => '', 'title' => '', 'percent' => 0, 'message' => '', 'active' => false];
    $state = json_decode((string)@file_get_contents($file), true);
    if (!is_array($state) || !isset($state['updated_at']) || time() - (int)$state['updated_at'] > 3600) {
        return ['id' => '', 'stage' => '', 'title' => '', 'percent' => 0, 'message' => '', 'active' => false];
    }
    return $state;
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

/** 检查最新版：优先使用 Release 附件；缺少 ZIP 时回退到该 tag 的源码压缩包。 */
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
            if (!preg_match('/^[vV]?[0-9]+(?:\.[0-9]+){1,3}(?:[-+][A-Za-z0-9.-]+)?$/', $version)) {
                $error = 'GitHub Release 标签不符合项目版本格式。';
                return null;
            }
            $zip = '';
            $zipAssetName = '';
            $sha = '';
            $manifest = '';
            foreach ((array)($j['assets'] ?? []) as $asset) {
                $name = strtolower((string)($asset['name'] ?? ''));
                if (substr($name, -4) === '.zip' && ($zip === '' || strpos($name, 'universal') !== false)) {
                    $zip = (string)($asset['browser_download_url'] ?? '');
                    $zipAssetName = $name;
                }
                if ($name === 'latest.json') $manifest = (string)($asset['browser_download_url'] ?? '');
            }
            if ($manifest !== '') {
                $mj = release_http_get($manifest, true);
                if ((int)($mj['status'] ?? 0) === 200 && is_string($mj['body'] ?? null) && $mj['body'] !== '') {
                    $m = json_decode((string)$mj['body'], true);
                    if (is_array($m)) {
                        $pkg = (array)($m['packages'] ?? []);
                        $first = $pkg['universal'] ?? ($pkg ? reset($pkg) : []);
                        if (is_array($first)) {
                            $manifestFile = strtolower(basename((string)($first['file'] ?? $first['url'] ?? '')));
                            if ($zip !== '' && $manifestFile !== '' && $manifestFile === $zipAssetName && !empty($first['sha256'])) {
                                $sha = (string)$first['sha256'];
                            }
                        }
                    }
                }
            }
            if ($zip === '') {
                $zip = 'https://codeload.github.com/' . release_repo() . '/zip/refs/tags/' . rawurlencode($version);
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
            $lastProgressAt = 0;
            $lastProgressPercent = -1;
            curl_setopt_array($ch, [
                CURLOPT_FILE => $fp,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 5,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => 540,
                CURLOPT_NOPROGRESS => false,
                CURLOPT_PROGRESSFUNCTION => static function($resource, $downloadTotal, $downloaded, $uploadTotal, $uploaded) use (&$lastProgressAt, &$lastProgressPercent) {
                    if ($downloadTotal <= 0) return 0;
                    $percent = min(68, 15 + (int)floor(($downloaded / $downloadTotal) * 53));
                    if (time() !== $lastProgressAt && ($percent >= $lastProgressPercent + 2 || time() - $lastProgressAt >= 1)) {
                        $formatSize = static function($bytes) {
                            return $bytes >= 1048576
                                ? number_format($bytes / 1048576, 1) . ' MB'
                                : number_format($bytes / 1024, 0) . ' KB';
                        };
                        upgrade_progress_update(
                            'download',
                            '正在下载升级包',
                            $percent,
                            '已下载 ' . $formatSize($downloaded) . ' / ' . $formatSize($downloadTotal)
                        );
                        $lastProgressAt = time();
                        $lastProgressPercent = $percent;
                    }
                    return 0;
                },
                CURLOPT_USERAGENT => 'DSJIE-Updater/3.0',
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);
            $ok = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if ($ok === false) {
                $error = '下载传输中断（HTTP ' . $status . '）：' . curl_error($ch);
                $ok = false;
            } elseif ($status >= 400) {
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
        $ctx = stream_context_create(['http' => ['timeout' => 540, 'follow_location' => 1]]);
        $body = @file_get_contents($url, false, $ctx);
        if (is_string($body) && $body !== '') { file_put_contents($target, $body); $ok = true; }
        else $error = '下载失败，服务器可能连不上外网。';
    }
    if (!$ok) {
        @unlink($target);
        if ($error === '') $error = '下载失败，请改用「上传升级包」。';
        return null;
    }
    upgrade_progress_update('downloaded', '升级包下载完成', 69, '升级包已下载，正在校验文件。');
    if (filesize($target) < 2048) {
        @unlink($target);
        $error = '下载到的文件太小，不像升级包，已丢弃。';
        return null;
    }
    return $target;
}

function upgrade_package_root(string $dir): string {
    $entries = array_values(array_diff(scandir($dir) ?: [], ['.', '..']));
    if (count($entries) === 1 && is_dir($dir . '/' . $entries[0]) && !is_file($dir . '/index.php')) {
        return $dir . '/' . $entries[0];
    }
    return $dir;
}

function upgrade_validate_extracted(string $dir, ?string &$error = null): bool {
    $error = '';
    $root = upgrade_package_root($dir);
    if (!is_dir($root)) {
        $error = '升级包解压后没有可安装的程序文件，未开始安装。';
        return false;
    }
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::LEAVES_ONLY);
    foreach ($files as $file) if ($file->isFile()) return true;
    $error = '升级包解压后没有可安装的程序文件，未开始安装。';
    return false;
}

function upgrade_prepare_package(string $zipPath, string $expectSha = '', ?string &$error = null): ?string {
    $error = '';
    if (!is_file($zipPath) || filesize($zipPath) < 2048) {
        $error = '升级包文件不存在或体积异常，未开始安装。';
        return null;
    }
    upgrade_progress_update('verify', '正在校验升级包', 70, '检查下载文件完整性和 SHA256。');
    if ($expectSha !== '') {
        $actual = hash_file('sha256', $zipPath);
        if (!hash_equals(strtolower($expectSha), strtolower((string)$actual))) {
            $error = '校验不通过：文件 SHA256 与发布清单不一致，已中止（不会改动任何文件）。';
            return null;
        }
    }
    upgrade_progress_update('extract', '正在检查升级包内容', 73, '确认 ZIP 完整可解压，并检查程序文件清单。');
    $dir = upgrade_extract($zipPath, $error);
    if ($dir === null) return null;
    if (!upgrade_validate_extracted($dir, $error)) {
        upgrade_rmtree($dir);
        return null;
    }
    upgrade_progress_update('verified', '升级包检查通过', 77, '下载文件完整，解压后的程序文件已就绪。');
    return $dir;
}

/** 解压并检查 ZIP 完整性（ZipArchive → 系统 unzip → PharData） */
function upgrade_extract(string $zipPath, ?string &$error = null): ?string {
    $error = '';
    $tmp = upgrade_work_dir() . '/x-' . bin2hex(random_bytes(4));
    if (!@mkdir($tmp, 0700, true) && !is_dir($tmp)) { $error = '无法创建解压目录。'; return null; }

    if (class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CHECKCONS) !== true) {
            upgrade_rmtree($tmp);
            $error = '升级包校验失败：ZIP 文件未完整下载或内容已损坏，未开始安装。';
            return null;
        }
        $extracted = $zip->extractTo($tmp);
        $zip->close();
        if ($extracted) return $tmp;
        upgrade_rmtree($tmp);
        $error = '升级包校验失败：ZIP 内容未能完整解压，未开始安装。';
        return null;
    }
    $invalidArchive = false;
    $unzipAvailable = false;
    if (function_exists('exec')) {
        foreach (['unzip', '/usr/bin/unzip', '/bin/unzip'] as $bin) {
            @exec(escapeshellcmd($bin) . ' -v >/dev/null 2>&1', $o, $code);
            if ($code !== 0) continue;
            $unzipAvailable = true;
            @exec(escapeshellcmd($bin) . ' -tqq ' . escapeshellarg($zipPath) . ' >/dev/null 2>&1', $testOut, $testCode);
            if ($testCode !== 0) { $invalidArchive = true; continue; }
            @exec(escapeshellcmd($bin) . ' -q -o ' . escapeshellarg($zipPath) . ' -d ' . escapeshellarg($tmp) . ' 2>&1', $out, $code2);
            if ($code2 === 0) return $tmp;
        }
    }
    if ($unzipAvailable) {
        upgrade_rmtree($tmp);
        $error = $invalidArchive
            ? '升级包校验失败：ZIP 文件未完整下载或内容已损坏，未开始安装。'
            : '升级包无法完整解压，已中止安装。';
        return null;
    }
    $pharFailed = false;
    if (class_exists('PharData')) {
        try {
            $phar = new PharData($zipPath);
            if ($phar->extractTo($tmp, null, true)) return $tmp;
            $pharFailed = true;
        } catch (Throwable $e) { $pharFailed = true; }
    }
    upgrade_rmtree($tmp);
    $error = $pharFailed
        ? '升级包校验失败：ZIP 文件未完整下载或内容已损坏，未开始安装。'
        : '这台服务器没法自动解压（zip 扩展 / PharData / unzip 都不可用），请手动覆盖升级。';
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
function upgrade_apply(string $zipPath, string $expectSha = '', bool $dryRun = false, ?string &$error = null, string $preparedDir = ''): array {
    $error = '';
    $result = ['ok' => false, 'message' => '', 'written' => 0, 'skipped' => 0, 'failed' => 0, 'rollback_dir' => ''];

    if (!is_file($zipPath)) { $error = '升级包不存在。'; return $result; }

    $extractDir = '';
    if ($preparedDir !== '') {
        $workDir = realpath(upgrade_work_dir());
        $preparedPath = realpath($preparedDir);
        if ($workDir === false || $preparedPath === false || strpos($preparedPath, $workDir . DIRECTORY_SEPARATOR) !== 0 || !is_dir($preparedPath)) {
            $error = '预检升级包目录无效，已中止安装。';
            return $result;
        }
        $extractDir = $preparedPath;
    }

    // 校验完整性
    upgrade_progress_update('verify', '正在校验升级包', $preparedDir !== '' ? 79 : 72, '检查升级包完整性。');
    if ($expectSha !== '') {
        $actual = hash_file('sha256', $zipPath);
        if (!hash_equals(strtolower($expectSha), strtolower((string)$actual))) {
            if ($extractDir !== '') upgrade_rmtree($extractDir);
            $error = '校验不通过：文件 SHA256 与发布清单不一致，已中止（不会改动任何文件）。';
            return $result;
        }
    }

    if ($extractDir === '') {
        upgrade_progress_update('extract', '正在解压升级包', 75, '读取升级包并检查程序文件。');
        $extractDir = upgrade_extract($zipPath, $error);
        if ($extractDir === null) return $result;
    }
    if (!upgrade_validate_extracted($extractDir, $error)) {
        upgrade_rmtree($extractDir);
        return $result;
    }
    $tmp = upgrade_package_root($extractDir);

    $root = defined('DSJIE_ROOT') ? DSJIE_ROOT : dirname(__DIR__);
    $adminDir = function_exists('admin_dir_name') ? admin_dir_name() : 'admin';
    $rollback = dirname(DATA_FILE) . '/backups/upgrade-files-' . date('Ymd_His');
    if (!$dryRun) @mkdir($rollback, 0755, true);

    $totalFiles = 0;
    $countIt = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::LEAVES_ONLY);
    foreach ($countIt as $countFile) if ($countFile->isFile()) $totalFiles++;
    $manifest = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::LEAVES_ONLY);
    $processedFiles = 0;
    $lastProgressAt = 0;
    upgrade_progress_update('install', '正在备份并安装文件', 80, '正在逐个处理程序文件，站点数据目录不会被覆盖。');
    foreach ($it as $file) {
        if (!$file->isFile()) continue;
        $processedFiles++;
        if (!$dryRun && ($processedFiles === $totalFiles || time() - $lastProgressAt >= 1)) {
            $percent = 80 + (int)floor(($processedFiles / max(1, $totalFiles)) * 16);
            upgrade_progress_update('install', '正在备份并安装文件', min(96, $percent), '已处理 ' . $processedFiles . ' / ' . $totalFiles . ' 个文件。');
            $lastProgressAt = time();
        }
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
        upgrade_progress_update('finalize', '正在完成升级', 98, '正在保存升级记录并清理临时文件。');
        @file_put_contents($rollback . '/manifest.json', json_encode(['at' => date('c'), 'files' => $manifest], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        upgrade_rmtree($extractDir);
        // 升级后重建 SEO 静态文件
        if (is_file($root . '/inc/seo.php')) {
            require_once $root . '/inc/seo.php';
            $data = load_data();
            @seo_generate($data);
        }
    } else {
        upgrade_rmtree($extractDir);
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
