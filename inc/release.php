<?php
/**
 * DSJIE 更新检查：版本发布权只属于项目开发者（GitHub Releases）。
 * 站长端只读远端 Release，不在本地创建/编辑/删除版本记录。
 */
require_once __DIR__ . '/../lib.php';

function release_repo(): string {
    return defined('SITE_GITHUB_REPO') ? SITE_GITHUB_REPO : 'DSJIE375/v2-DSJIE.Personal-homepage';
}

function release_current_version(): string {
    // 独立版本文件，升级时可替换 version.txt 而保留站长自己的 config.php。
    $file = dirname(__DIR__) . '/version.txt';
    if (is_file($file)) {
        $version = trim((string)@file_get_contents($file));
        if ($version !== '' && preg_match('/^[vV]?[0-9]+(?:\.[0-9]+){1,3}(?:[-+][A-Za-z0-9.-]+)?$/', $version)) return $version;
    }
    return defined('SITE_RELEASE') ? SITE_RELEASE : 'V2.7.6';
}

function release_meta_file(): string {
    return dirname(DATA_FILE) . '/update_meta.json';
}

/** 本地只缓存 GitHub 查询结果，不保存站长自己创建的版本记录。 */
function release_meta(): array {
    $meta = [
        'repo' => release_repo(),
        'checked_at' => '',
        'remote_version' => '',
        'remote_url' => '',
        'remote_title' => '',
        'remote_date' => '',
        'remote_notes' => '',
        'remote_zip' => '',
    ];
    $file = release_meta_file();
    if (!is_file($file)) return $meta;
    $raw = (string)@file_get_contents($file);
    $raw = preg_replace('/^<\?php exit;\/\//', '', $raw);
    $saved = json_decode($raw, true);
    if (!is_array($saved)) return $meta;
    foreach (array_keys($meta) as $key) {
        if (isset($saved[$key]) && is_scalar($saved[$key])) $meta[$key] = (string)$saved[$key];
    }
    // 仓库地址由源码固定，防止每个站长改成任意更新源。
    $meta['repo'] = release_repo();
    return $meta;
}

function release_meta_save(array $updates): bool {
    $meta = array_merge(release_meta(), $updates);
    $meta['repo'] = release_repo();
    $json = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if (!is_string($json)) return false;
    $file = release_meta_file();
    $dir = dirname($file);
    if (!is_dir($dir) || !is_writable($dir)) return false;
    $tmp = $file . '.tmp';
    if (@file_put_contents($tmp, '<?php exit;//' . $json, LOCK_EX) === false) return false;
    @chmod($tmp, 0640);
    if (@rename($tmp, $file)) return true;
    @unlink($tmp);
    return false;
}

function release_is_newer(string $a, string $b): bool {
    $a = ltrim(trim($a), 'vV ');
    $b = ltrim(trim($b), 'vV ');
    if ($a === '') return false;
    if ($b === '') return true;
    return version_compare($a, $b, '>');
}

/** GitHub Releases API；只认正式 Release，不把普通站点本地记录当作开发者发布。 */
function release_remote_check(bool $force = true): array {
    $meta = release_meta();
    if (!$force && $meta['remote_version'] !== '' && $meta['checked_at'] !== '') {
        $checked = strtotime($meta['checked_at']);
        if ($checked && (time() - $checked) < 1800) {
            return [
                'ok' => true, 'cached' => true,
                'version' => $meta['remote_version'], 'url' => $meta['remote_url'],
                'title' => $meta['remote_title'], 'date' => $meta['remote_date'],
                'notes' => $meta['remote_notes'], 'zip' => $meta['remote_zip'],
            ];
        }
    }

    $repo = release_repo();
    if (!preg_match('#^([A-Za-z0-9_.-]+)/([A-Za-z0-9_.-]+)$#', $repo, $m)) {
        return ['ok' => false, 'msg' => '源码仓库配置无效'];
    }
    $url = 'https://api.github.com/repos/' . rawurlencode($m[1]) . '/' . rawurlencode($m[2]) . '/releases/latest';
    $body = false;
    $status = 0;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_USERAGENT => 'DSJIE-Personal-Homepage-Updater/2.7.6',
            CURLOPT_HTTPHEADER => ['Accept: application/vnd.github+json'],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
    } else {
        $ctx = stream_context_create([
            'http' => [
                'timeout' => 10,
                'ignore_errors' => true,
                'header' => "User-Agent: DSJIE-Personal-Homepage-Updater/2.7.6\r\nAccept: application/vnd.github+json\r\n",
            ],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $body = @file_get_contents($url, false, $ctx);
        if (isset($http_response_header) && is_array($http_response_header)) {
            foreach ($http_response_header as $line) if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $sm)) $status = (int)$sm[1];
        }
    }

    $json = is_string($body) ? json_decode($body, true) : null;
    if ($status !== 200 || !is_array($json) || empty($json['tag_name']) || !empty($json['draft']) || !empty($json['prerelease'])) {
        $reason = $status === 404 ? 'GitHub 仓库还没有正式发布 Release。' : '暂时无法连接 GitHub 或读取 Release。';
        return ['ok' => false, 'msg' => $reason, 'cached' => $meta['remote_version'] !== ''];
    }

    $tag = trim((string)$json['tag_name']);
    $page = (string)($json['html_url'] ?? '');
    // 只接受目标仓库的 GitHub Release 页面链接。
    $expectedPrefix = 'https://github.com/' . $repo . '/releases/tag/';
    if ($tag === '' || strpos($page, $expectedPrefix) !== 0) {
        return ['ok' => false, 'msg' => 'GitHub 返回的 Release 信息校验失败'];
    }
    $published = (string)($json['published_at'] ?? '');
    $date = $published !== '' ? substr($published, 0, 10) : '';
    $zip = (string)($json['zipball_url'] ?? '');
    $notes = trim((string)($json['body'] ?? ''));
    $title = trim((string)($json['name'] ?? ''));
    if ($title === '') $title = 'DSJIE 个人主页 ' . $tag;

    $saveOk = release_meta_save([
        'checked_at' => date('Y-m-d H:i:s'),
        'remote_version' => mb_substr($tag, 0, 40, 'UTF-8'),
        'remote_url' => mb_substr($page, 0, 500, 'UTF-8'),
        'remote_title' => mb_substr($title, 0, 160, 'UTF-8'),
        'remote_date' => mb_substr($date, 0, 20, 'UTF-8'),
        'remote_notes' => mb_substr($notes, 0, 8000, 'UTF-8'),
        'remote_zip' => mb_substr($zip, 0, 500, 'UTF-8'),
    ]);
    if (!$saveOk) return ['ok' => false, 'msg' => '已读取 GitHub Release，但缓存失败：请检查 data/ 目录写权限'];
    return ['ok' => true, 'cached' => false, 'version' => $tag, 'url' => $page, 'title' => $title, 'date' => $date, 'notes' => $notes, 'zip' => $zip];
}

/** 后台顶部提醒仅使用已检查并缓存的 GitHub 正式 Release。 */
function release_pending(): ?array {
    $meta = release_meta();
    if ($meta['remote_version'] === '' || !release_is_newer($meta['remote_version'], release_current_version())) return null;
    $items = [];
    foreach (preg_split('/\r?\n/', $meta['remote_notes']) as $line) {
        $line = trim(preg_replace('/^\s*(?:[-*+]\s+|#{1,6}\s*)/', '', strip_tags($line)));
        if ($line !== '') $items[] = mb_substr($line, 0, 180, 'UTF-8');
        if (count($items) >= 6) break;
    }
    return [
        'version' => $meta['remote_version'],
        'title' => $meta['remote_title'],
        'date' => $meta['remote_date'],
        'items' => $items,
        'url' => $meta['remote_url'],
    ];
}
