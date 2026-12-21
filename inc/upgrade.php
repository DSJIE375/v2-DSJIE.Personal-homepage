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
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath((string)$_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/release.php';
require_once __DIR__ . '/adminshell.php';

function upgrade_work_dir(): string {
    $dir = dirname(DATA_FILE) . '/upgrades';
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    @chmod($dir, 0700);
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
    try {
        DsjieStorage::writeJson(upgrade_progress_file(), $state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES, true);
    } catch (DsjieStorageException $e) { /* 进度是临时状态，写失败不中断升级 */ }
}

function upgrade_progress_read(): array {
    $file = upgrade_progress_file();
    if (!is_file($file)) return ['id' => '', 'stage' => '', 'title' => '', 'percent' => 0, 'message' => '', 'active' => false];
    try { $state = DsjieStorage::readJson($file, []); } catch (DsjieStorageException $e) { $state = []; }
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
    try { $j = DsjieStorage::readJson(upgrade_state_file(), []); } catch (DsjieStorageException $e) { $j = []; }
    return is_array($j) ? array_merge($default, $j) : $default;
}

function upgrade_state_save(array $state): void {
    DsjieStorage::writeJson(upgrade_state_file(), $state);
}

/** 受保护路径：升级绝不触碰（数据/上传/配置/备份残留/自定义覆盖） */
function upgrade_protected(string $rel): bool {
    $rel = ltrim(str_replace('\\', '/', $rel), '/');
    if (preg_match('#^(data|uploads|files|img|dist|custom|\.git|\.github)(/|$)#', $rel)) return true;
    if (in_array($rel, ['config.php', '.user.ini', 'tools/apply-update.php', 'sitemap.xml', 'robots.txt'], true)) return true;
    if (preg_match('/\.bak$/i', $rel)) return true;              // config.php.bak 等备份残留
    if (preg_match('#(^|/)install-token\.txt$#', $rel)) return true;
    return false;
}

/**
 * 相对路径归一化（删除清单/回滚清单/包内路径共用）：
 * 拒绝绝对路径、盘符、空字节与任何 .. 逃逸；返回干净的相对路径或 null。
 */
function upgrade_normalize_rel(string $rel): ?string {
    $rel = trim(str_replace('\\', '/', $rel));
    if ($rel === '' || strpos($rel, "\0") !== false) return null;
    if ($rel[0] === '/' || preg_match('/^[A-Za-z]:\//', $rel)) return null;
    $parts = [];
    foreach (explode('/', $rel) as $part) {
        if ($part === '' || $part === '.') continue;
        if ($part === '..') return null;
        $parts[] = $part;
    }
    return $parts ? implode('/', $parts) : null;
}

/** 下载地址主机白名单（只允许 GitHub 官方域名 + HTTPS） */
function upgrade_download_url_ok(string $url): bool {
    $p = parse_url($url);
    if (!is_array($p) || strtolower((string)($p['scheme'] ?? '')) !== 'https') return false;
    $host = strtolower((string)($p['host'] ?? ''));
    return in_array($host, [
        'github.com', 'api.github.com', 'codeload.github.com',
        'objects.githubusercontent.com', 'release-assets.githubusercontent.com',
    ], true);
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
            $zipFallback = '';
            $zipSize = 0;
            $zipAssetName = '';
            $sha = '';
            $manifest = '';
            foreach ((array)($j['assets'] ?? []) as $asset) {
                $name = strtolower((string)($asset['name'] ?? ''));
                if (substr($name, -4) === '.zip' && ($zip === '' || strpos($name, 'universal') !== false)) {
                    $zip = (string)($asset['browser_download_url'] ?? '');
                    $zipAssetName = $name;
                    $zipSize = (int)($asset['size'] ?? 0);
                    $assetId = (int)($asset['id'] ?? 0);
                    // 备选官方下载入口（同一附件、同一 SHA256）：主地址连不上时改走 API 入口。
                    // 不回退 codeload 源码包：内容与附件不同，清单 SHA256 对不上，校验必然失败。
                    $zipFallback = $assetId > 0
                        ? 'https://api.github.com/repos/' . release_repo() . '/releases/assets/' . $assetId
                        : '';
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
                'zip_fallback' => $zipFallback,
                'zip_size' => $zipSize,
                'sha256' => $sha,
                'notes' => (string)($j['body'] ?? ''),
                'published' => (string)($j['published_at'] ?? ''),
                'source' => 'github',
                'sha_required' => true,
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

function upgrade_format_size($bytes): string {
    $bytes = max(0, (int)$bytes);
    return $bytes >= 1048576
        ? number_format($bytes / 1048576, 1) . ' MB'
        : number_format($bytes / 1024, 0) . ' KB';
}

/** 校验失败时删除下载包及其断点文件（网络失败不删，留着续传） */
function upgrade_discard_download(string $path): void {
    $work = realpath(upgrade_work_dir());
    $dir = realpath(dirname($path));
    if ($work === false || $dir === false || $dir !== $work) return;
    $base = preg_replace('/\.(zip|part)$/', '', basename($path));
    if (strpos($base, 'pkg-') !== 0) return;
    foreach (['.zip', '.part', '.part.meta.json'] as $ext) @unlink($work . '/' . $base . $ext);
}

/**
 * 下载升级包到本地，返回文件路径。
 * 抗中断：断点文件按目标包固定命名（pkg-<hash>.part），失败保留；
 * 自动重试+退避，服务器支持 Range 时从已下载处续传，不支持时整包重下；
 * 连接超时与单次传输超时分开，长时间无速度自动断开重试而不是干等。
 * 安全不变：仅 GitHub 官方 HTTPS 白名单、体积上限、后续 SHA256 强校验。
 */
function upgrade_download(string $url, ?string &$error = null, string $resumeKey = '', int $expectedSize = 0): ?string {
    $error = '';
    // 仅命令行自测时允许本地模拟服务器（网页请求永远走白名单）
    $testLocal = PHP_SAPI === 'cli' && getenv('DSJIE_UPGRADE_TEST_ALLOW_LOCAL') === '1';
    if (!$testLocal && !upgrade_download_url_ok($url)) {
        $error = '升级包地址不在允许范围（仅限 GitHub 官方 HTTPS 地址），已拒绝下载。';
        return null;
    }
    $maxBytes = 100 * 1024 * 1024;
    $key = hash('sha256', $resumeKey !== '' ? $resumeKey : $url);
    $base = upgrade_work_dir() . '/pkg-' . substr($key, 0, 24);
    $target = $base . '.zip';
    $part = $base . '.part';
    $metaFile = $base . '.part.meta.json';
    if (is_file($target) && filesize($target) >= 2048
        && ($expectedSize <= 0 || filesize($target) === $expectedSize)) {
        return $target; // 上次已下完整、只是后续步骤失败，直接复用
    }
    $meta = [];
    if (is_file($metaFile)) {
        $decoded = json_decode((string)@file_get_contents($metaFile), true);
        if (is_array($decoded)) $meta = $decoded;
    }
    $total = $expectedSize > 0 ? $expectedSize : (int)($meta['total'] ?? 0);
    $saveMeta = static function () use ($metaFile, $url, &$total) {
        @file_put_contents($metaFile, json_encode(
            ['url' => $url, 'total' => $total, 'updated_at' => time()],
            JSON_UNESCAPED_SLASHES
        ), LOCK_EX);
    };

    $maxAttempts = $testLocal ? max(1, (int)(getenv('DSJIE_UPGRADE_TEST_ATTEMPTS') ?: 5)) : 5;
    $backoffs = $testLocal ? [1, 1, 1, 1] : [2, 5, 10, 20];
    $deadline = time() + 1500;
    $lastError = '';

    for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
        clearstatcache(true, $part);
        $offset = is_file($part) ? (int)filesize($part) : 0;
        if ($total > 0 && $offset > $total) { @unlink($part); $offset = 0; }
        if ($total > 0 && $offset === $total && $offset >= 2048) break;
        if ($attempt > 1 || $offset > 0) {
            upgrade_progress_update('download', '正在下载升级包', 15,
                ($offset > 0 ? '断点续传：已下载 ' . upgrade_format_size($offset)
                    . ($total > 0 ? ' / ' . upgrade_format_size($total) : '') . '，继续下载。' : '正在重新连接 GitHub。')
                . '（第 ' . $attempt . '/' . $maxAttempts . ' 次尝试）');
        }
        $result = upgrade_download_attempt($url, $part, $offset, $total, $maxBytes, $testLocal, $attempt, $maxAttempts);
        $total = $result['total'] > 0 ? $result['total'] : $total;
        $saveMeta();
        clearstatcache(true, $part);
        $size = is_file($part) ? (int)filesize($part) : 0;
        if ($result['ok'] && $size >= 2048 && $size <= $maxBytes
            && ($total <= 0 || $size === $total)
            && ($expectedSize <= 0 || $size === $expectedSize)) {
            break;
        }
        if ($result['fatal'] !== '') { $lastError = $result['fatal']; break; }
        $lastError = $result['error'] !== '' ? $result['error'] : '下载传输中断。';
        if ($size > $maxBytes) { upgrade_discard_download($part); $lastError = '升级包超过 100 MB 上限，已丢弃。'; break; }
        if ($attempt >= $maxAttempts || time() >= $deadline) break;
        $wait = $backoffs[min($attempt - 1, count($backoffs) - 1)];
        upgrade_progress_update('download', '下载中断，正在自动重试', 15,
            '已保留 ' . upgrade_format_size($size) . '，' . $wait . ' 秒后从断点继续（第 '
            . ($attempt + 1) . '/' . $maxAttempts . ' 次尝试）。');
        sleep($wait);
    }

    clearstatcache(true, $part);
    $size = is_file($part) ? (int)filesize($part) : 0;
    $complete = $size >= 2048 && $size <= $maxBytes
        && ($total <= 0 || $size === $total)
        && ($expectedSize <= 0 || $size === $expectedSize);
    if (!$complete) {
        // 网络失败保留断点，下次点一键升级从这里续传，不从头下
        $error = ($lastError !== '' ? $lastError : '下载失败。')
            . ($size > 0 ? ' 已下载的 ' . upgrade_format_size($size) . ' 已保留，再点一次一键升级会从断点续传。' : '');
        return null;
    }
    if (!@rename($part, $target)) {
        $error = '下载完成但保存升级包失败，请检查 data/ 目录权限。已下载部分已保留。';
        return null;
    }
    @unlink($metaFile);
    upgrade_progress_update('downloaded', '升级包下载完成', 69, '升级包已下载，正在校验文件。');
    return $target;
}

/** 单次下载尝试：Range 续传；服务器忽略 Range 返回整包时自动截断重写 */
function upgrade_download_attempt(string $url, string $part, int $offset, int $knownTotal, int $maxBytes, bool $testLocal, int $attempt, int $maxAttempts): array {
    $out = ['ok' => false, 'error' => '', 'fatal' => '', 'total' => $knownTotal];
    if (!function_exists('curl_init')) {
        $out['fatal'] = '服务器未启用 PHP cURL，无法在线下载，请改用「上传升级包」。';
        return $out;
    }
    $fp = @fopen($part, 'c+b');
    if (!$fp) { $out['fatal'] = '无法写入临时文件，请检查 data/ 目录权限。'; return $out; }
    fseek($fp, 0, SEEK_END);

    $status = 0; $total = $knownTotal; $truncated = false; $written = 0;
    $lastProgressAt = 0; $lastPercent = -1;
    $ch = curl_init($url);
    $headers = ['Accept-Encoding: identity'];
    if (strpos($url, 'https://api.github.com/') !== false) $headers[] = 'Accept: application/octet-stream';
    if ($offset > 0) $headers[] = 'Range: bytes=' . $offset . '-';
    curl_setopt_array($ch, [
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => $testLocal ? 30 : 300,
        CURLOPT_LOW_SPEED_LIMIT => 2048,
        CURLOPT_LOW_SPEED_TIME => 45,
        CURLOPT_USERAGENT => 'DSJIE-Updater/3.0',
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_HEADERFUNCTION => static function ($ch, $line) use (&$status, &$total, $offset) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) $status = (int)$m[1];
            if (preg_match('/^Content-Range:\s*bytes\s+\d+-\d+\/(\d+)/i', $line, $m)) $total = (int)$m[1];
            elseif (preg_match('/^Content-Length:\s*(\d+)/i', $line, $m) && $status === 200) $total = (int)$m[1];
            return strlen($line);
        },
        CURLOPT_WRITEFUNCTION => static function ($ch, $data) use ($fp, &$status, &$truncated, &$written, $offset, $maxBytes) {
            if ($status >= 400) return strlen($data); // 错误页不写入断点文件
            if ($status === 200 && $offset > 0 && !$truncated) {
                ftruncate($fp, 0); rewind($fp); $truncated = true; // 服务器不支持续传，整包重写
            }
            $len = strlen($data);
            $written += $len;
            if (($truncated ? $written : $offset + $written) > $maxBytes) return 0;
            return fwrite($fp, $data) === false ? 0 : $len;
        },
        CURLOPT_NOPROGRESS => false,
        CURLOPT_PROGRESSFUNCTION => static function ($res, $dlTotal, $downloaded) use (&$lastProgressAt, &$lastPercent, &$total, $offset, &$truncated, $attempt, $maxAttempts) {
            $current = ($truncated || $offset === 0) ? (int)$downloaded : $offset + (int)$downloaded;
            $grand = $total > 0 ? $total : (int)$dlTotal + ($truncated ? 0 : $offset);
            if ($grand <= 0 || $current <= 0) return 0;
            $percent = min(68, 15 + (int)floor(($current / $grand) * 53));
            if (time() !== $lastProgressAt && ($percent >= $lastPercent + 2 || time() - $lastProgressAt >= 2)) {
                upgrade_progress_update('download', '正在下载升级包', $percent,
                    '已下载 ' . upgrade_format_size($current) . ' / ' . upgrade_format_size($grand)
                    . ($attempt > 1 ? '（第 ' . $attempt . '/' . $maxAttempts . ' 次尝试，断点续传）' : ''));
                $lastProgressAt = time(); $lastPercent = $percent;
            }
            return 0;
        },
    ]);
    $ok = curl_exec($ch);
    $errno = curl_errno($ch);
    $curlError = curl_error($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $effective = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    curl_close($ch);
    fflush($fp); fclose($fp);
    $out['total'] = $total;

    if (!$testLocal && $effective !== '' && !upgrade_download_url_ok($effective)) {
        upgrade_discard_download($part);
        $out['fatal'] = '下载被重定向到非 GitHub 官方地址，已丢弃。';
        return $out;
    }
    if ($status === 416 && $total > 0) { $out['ok'] = true; return $out; } // 断点已是完整文件
    if ($ok !== false && ($status === 200 || $status === 206)) { $out['ok'] = true; return $out; }
    if (in_array($status, [400, 401, 403, 404, 410], true)) {
        $out['fatal'] = '下载失败（HTTP ' . $status . '），升级包地址可能已失效。';
        return $out;
    }
    $out['error'] = $errno === 28
        ? '下载超时或长时间无速度，连接已断开。'
        : '下载传输中断' . ($status > 0 ? '（HTTP ' . $status . '）' : '') . ($curlError !== '' ? '：' . $curlError : '。');
    return $out;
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
    // 在线升级强制校验：发布清单没有 SHA256 就拒绝，不再静默跳过
    if (!preg_match('/^[a-f0-9]{64}$/i', trim($expectSha))) {
        $error = '发布清单缺少有效的 SHA256 校验值，已拒绝在线升级。可改用手动上传升级包并填写 SHA256。';
        return null;
    }
    $actual = hash_file('sha256', $zipPath);
    if (!hash_equals(strtolower(trim($expectSha)), strtolower((string)$actual))) {
        upgrade_discard_download($zipPath); // 校验失败才删包，下次重新下载
        $error = '校验不通过：文件 SHA256 与发布清单不一致，已删除该包（不会改动任何文件），再点一键升级会重新下载。';
        return null;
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

/**
 * 解压前校验包内条目（Zip Slip 防护）：拒绝绝对路径/.. 逃逸/符号链接，
 * 并限制条目数与展开总大小。无法列出条目时返回 false（宁可拒绝）。
 */
function upgrade_zip_entries_safe(string $zipPath, ?string &$error = null): bool {
    $error = '';
    $names = [];
    $totalSize = 0;
    if (class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CHECKCONS) !== true) {
            $error = '升级包校验失败：ZIP 文件未完整下载或内容已损坏，未开始安装。';
            return false;
        }
        if ($zip->numFiles > 10000) {
            $zip->close();
            $error = '升级包条目过多，已拒绝。';
            return false;
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if (!is_array($stat)) continue;
            $names[] = (string)$stat['name'];
            $totalSize += (int)($stat['size'] ?? 0);
            if ((int)($stat['size'] ?? 0) > 100 * 1024 * 1024) {
                $zip->close();
                $error = '升级包内单个文件过大，已拒绝。';
                return false;
            }
            // Unix 符号链接条目（外部属性高 16 位为文件类型 0120000）
            $opsys = 0;
            $attr = 0;
            if ($zip->getExternalAttributesIndex($i, $opsys, $attr) && $opsys === ZipArchive::OPSYS_UNIX) {
                if ((($attr >> 16) & 0170000) === 0120000) {
                    $zip->close();
                    $error = '升级包包含符号链接条目，已拒绝。';
                    return false;
                }
            }
        }
        $zip->close();
    } elseif (class_exists('PharData')) {
        try {
            $phar = new PharData($zipPath);
            foreach (new RecursiveIteratorIterator($phar) as $file) {
                $names[] = str_replace('\\', '/', substr($file->getPathname(), strlen('phar://' . $zipPath) + 1));
                $totalSize += (int)$file->getSize();
                if (count($names) > 10000) { $error = '升级包条目过多，已拒绝。'; return false; }
            }
        } catch (Throwable $e) {
            $error = '升级包校验失败：ZIP 文件未完整下载或内容已损坏，未开始安装。';
            return false;
        }
    } else {
        $error = '这台服务器没法校验升级包内容（zip 扩展 / PharData 都不可用），请手动覆盖升级。';
        return false;
    }
    if ($totalSize > 300 * 1024 * 1024) {
        $error = '升级包展开后体积过大，已拒绝。';
        return false;
    }
    foreach ($names as $name) {
        $name = str_replace('\\', '/', $name);
        if ($name === '' || substr($name, -1) === '/') continue;
        if (upgrade_normalize_rel($name) === null) {
            $error = '升级包包含不安全路径（' . $name . '），已拒绝。';
            return false;
        }
    }
    return true;
}

/** 解压后校验：无符号链接、所有文件都落在解压目录内 */
function upgrade_extracted_tree_safe(string $dir): bool {
    $base = realpath($dir);
    if ($base === false) return false;
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($it as $file) {
        if ($file->isLink()) return false;
        $real = realpath($file->getPathname());
        if ($real === false || strpos($real, $base) !== 0) return false;
    }
    return true;
}

/** 解压并检查 ZIP 完整性（ZipArchive → 系统 unzip → PharData） */
function upgrade_extract(string $zipPath, ?string &$error = null): ?string {
    $error = '';
    if (!upgrade_zip_entries_safe($zipPath, $error)) return null;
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
        if ($extracted) {
            if (!upgrade_extracted_tree_safe($tmp)) {
                upgrade_rmtree($tmp);
                $error = '升级包解压后包含不安全路径，已拒绝。';
                return null;
            }
            return $tmp;
        }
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
            if ($code2 === 0) {
                if (!upgrade_extracted_tree_safe($tmp)) {
                    upgrade_rmtree($tmp);
                    $error = '升级包解压后包含不安全路径，已拒绝。';
                    return null;
                }
                return $tmp;
            }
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
            if ($phar->extractTo($tmp, null, true)) {
                if (!upgrade_extracted_tree_safe($tmp)) {
                    upgrade_rmtree($tmp);
                    $error = '升级包解压后包含不安全路径，已拒绝。';
                    return null;
                }
                return $tmp;
            }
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

/** 升级备份保留策略：升级数据/回滚点各只留最近 1 份，旧升级包删除 */
function upgrade_prune_old(int $keep = 1): void {
    $base = dirname(DATA_FILE) . '/backups';
    foreach (['upgrade-files-', 'upgrade-'] as $prefix) {
        $dirs = [];
        foreach ((array)@scandir($base) as $name) {
            if (strpos($name, $prefix) !== 0) continue;
            if ($prefix === 'upgrade-' && strpos($name, 'upgrade-files-') === 0) continue;
            if (is_dir($base . '/' . $name)) $dirs[$name] = (int)@filemtime($base . '/' . $name);
        }
        arsort($dirs);
        foreach (array_slice(array_keys($dirs), $keep) as $old) upgrade_rmtree($base . '/' . $old);
    }
    $work = upgrade_work_dir();
    foreach ((array)@glob($work . '/pkg-*.zip') as $zip) @unlink($zip);
    foreach ((array)@glob($work . '/x-*') as $dir) if (is_dir($dir)) upgrade_rmtree($dir);
}

/** 备份受保护数据（升级前保险） */
function upgrade_backup_data(): string {
    $dest = dirname(DATA_FILE) . '/backups/upgrade-' . date('Ymd_His') . '-' . bin2hex(random_bytes(6));
    @mkdir($dest, 0700, true);
    @chmod($dest, 0700);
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
function upgrade_apply(string $zipPath, string $expectSha = '', bool $dryRun = false, ?string &$error = null, string $preparedDir = '', bool $requireSha = false): array {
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
    // 在线升级（preparedDir 路径）或调用方要求时，SHA256 强制校验；
    // 手动上传包未填 SHA 时仍可安装，但后台应明确提示站长核对来源。
    if (($requireSha || $preparedDir !== '') && !preg_match('/^[a-f0-9]{64}$/i', trim($expectSha))) {
        if ($extractDir !== '') upgrade_rmtree($extractDir);
        $error = '缺少有效的 SHA256 校验值，已拒绝安装。';
        return $result;
    }
    if ($expectSha !== '') {
        $actual = hash_file('sha256', $zipPath);
        if (!hash_equals(strtolower(trim($expectSha)), strtolower((string)$actual))) {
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
    $rollback = dirname(DATA_FILE) . '/backups/upgrade-files-' . date('Ymd_His') . '-' . bin2hex(random_bytes(4));
    if (!$dryRun) { @mkdir($rollback, 0700, true); @chmod($rollback, 0700); }

    $totalFiles = 0;
    $countIt = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::LEAVES_ONLY);
    foreach ($countIt as $countFile) if ($countFile->isFile()) $totalFiles++;
    $manifest = [];
    $added = [];
    $removed = [];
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
        $relRaw = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($tmp))), '/');
        $rel = upgrade_normalize_rel($relRaw);
        if ($rel === null) { $result['skipped']++; continue; }
        if (strpos($rel, '__MACOSX/') === 0 || basename($rel) === '.DS_Store') continue;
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

        // 覆盖前存一份旧文件，供回滚；新文件单独记录，回滚时删除
        $existed = is_file($dest);
        if ($existed) {
            $bak = $rollback . '/files/' . $target;
            @mkdir(dirname($bak), 0700, true);
            @copy($dest, $bak);
        }
        if (@copy($file->getPathname(), $dest)) {
            @chmod($dest, 0644);
            $result['written']++;
            $manifest[] = $target;
            if (!$existed) $added[] = $target;
        } else {
            $result['failed']++;
        }
    }

    // 删除清单：路径归一化 + 保护范围白名单，删前备份到回滚点（可完整回滚）
    if (!$dryRun && is_file($tmp . '/REMOVED.txt')) {
        foreach (preg_split('/\r?\n/', (string)file_get_contents($tmp . '/REMOVED.txt')) as $line) {
            $one = upgrade_normalize_rel(trim($line));
            if ($one === null || upgrade_protected($one)) continue;
            if ($adminDir !== 'admin' && strpos($one, 'admin/') === 0) {
                $one = $adminDir . substr($one, 5);
                if (upgrade_normalize_rel($one) === null || upgrade_protected($one)) continue;
            }
            $victim = $root . '/' . $one;
            if (is_file($victim) && !is_link($victim)) {
                $bak = $rollback . '/removed/' . $one;
                @mkdir(dirname($bak), 0700, true);
                if (@copy($victim, $bak) && @unlink($victim)) $removed[] = $one;
            }
        }
    }

    if (!$dryRun) {
        upgrade_progress_update('finalize', '正在完成升级', 98, '正在保存升级记录并清理临时文件。');
        DsjieStorage::writeJson($rollback . '/manifest.json',
            ['at' => date('c'), 'files' => $manifest, 'added' => $added, 'removed' => $removed]);
        upgrade_rmtree($extractDir);
        // 清 OPcache：部分主机（如宝塔默认）开了 OPcache 且不校验文件时间戳，
        // 覆盖 PHP 文件后仍会运行旧缓存，导致升级“没生效”；成功时清一次。
        // 失败走自动回滚时由 upgrade_rollback() 清理，这里不重复清。
        if ($result['failed'] === 0 && function_exists('opcache_reset')) { @opcache_reset(); }
        if ($result['failed'] === 0) upgrade_prune_old(1);
        // 升级后重建 SEO 静态文件
        if (is_file($root . '/inc/seo.php')) {
            require_once $root . '/inc/seo.php';
            $data = load_data();
            @seo_generate($data);
        }
    } else {
        upgrade_rmtree($extractDir);
    }

    // 部分文件写失败：自动回滚已覆盖/新增/删除的文件，避免半升级状态
    $autoRolledBack = false;
    if (!$dryRun && $result['failed'] > 0) {
        $rbErr = '';
        $autoRolledBack = upgrade_rollback($rollback, $rbErr);
    }
    $result['ok'] = $result['failed'] === 0;
    $result['rollback_dir'] = $rollback;
    $result['message'] = $dryRun
        ? '预演完成：将更新 ' . $result['written'] . ' 个文件，跳过 ' . $result['skipped'] . ' 个数据文件。'
        : ($result['failed']
            ? '升级失败：' . $result['failed'] . ' 个文件写入失败' . ($autoRolledBack ? '，已自动回滚到升级前状态。' : '，自动回滚未完全成功，请在后台手动回滚。')
            : '升级完成：更新 ' . $result['written'] . ' 个文件，跳过数据 ' . $result['skipped'] . ' 个。');
    return $result;
}

/** 回滚到某个备份点（恢复被覆盖文件、删除升级新增文件、恢复被删文件） */
function upgrade_rollback(string $rollbackDir, ?string &$error = null): bool {
    $error = '';
    $backupsBase = realpath(dirname(DATA_FILE) . '/backups');
    $realDir = realpath($rollbackDir);
    if ($backupsBase === false || $realDir === false
        || strpos($realDir, $backupsBase . DIRECTORY_SEPARATOR) !== 0) {
        $error = '回滚目录不在备份目录内，已拒绝。';
        return false;
    }
    $manifestFile = $realDir . '/manifest.json';
    if (!is_file($manifestFile)) { $error = '找不到这个备份点的清单。'; return false; }
    try {
        $m = DsjieStorage::readJson($manifestFile, []);
    } catch (DsjieStorageException $e) {
        $error = '回滚清单已损坏。';
        return false;
    }
    $root = defined('DSJIE_ROOT') ? DSJIE_ROOT : dirname(__DIR__);
    $restored = 0;
    $addedSet = [];
    foreach ((array)($m['added'] ?? []) as $rel) {
        $norm = upgrade_normalize_rel((string)$rel);
        if ($norm !== null) $addedSet[$norm] = true;
    }
    foreach ((array)($m['files'] ?? []) as $rel) {
        $norm = upgrade_normalize_rel((string)$rel);
        if ($norm === null || upgrade_protected($norm)) continue;
        if (isset($addedSet[$norm])) continue; // 新增文件下面统一删除
        $bak = $realDir . '/files/' . $norm;
        if (!is_file($bak) || is_link($bak)) continue;
        $dest = $root . '/' . $norm;
        @mkdir(dirname($dest), 0755, true);
        if (@copy($bak, $dest)) { @chmod($dest, 0644); $restored++; }
    }
    foreach (array_keys($addedSet) as $norm) {
        if (upgrade_protected($norm)) continue;
        $dest = $root . '/' . $norm;
        if (is_file($dest) && !is_link($dest) && @unlink($dest)) $restored++;
    }
    foreach ((array)($m['removed'] ?? []) as $rel) {
        $norm = upgrade_normalize_rel((string)$rel);
        if ($norm === null || upgrade_protected($norm)) continue;
        $bak = $realDir . '/removed/' . $norm;
        if (!is_file($bak) || is_link($bak)) continue;
        $dest = $root . '/' . $norm;
        @mkdir(dirname($dest), 0755, true);
        if (@copy($bak, $dest)) { @chmod($dest, 0644); $restored++; }
    }
    if ($restored === 0) { $error = '备份里没有可还原的文件。'; return false; }
    // 同 upgrade_apply：回滚覆盖了 PHP 文件后清 OPcache，避免继续运行升级后的旧缓存
    if (function_exists('opcache_reset')) { @opcache_reset(); }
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
