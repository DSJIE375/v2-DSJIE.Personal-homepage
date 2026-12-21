<?php
/**
 * DSJIE 更新检查：版本发布权只属于项目开发者（GitHub Releases）。
 * 站长端只读远端 Release，不在本地创建/编辑/删除版本记录。
 */
require_once __DIR__ . '/../lib.php';

function release_repo(): string {
    return defined('SITE_GITHUB_REPO') ? trim((string)SITE_GITHUB_REPO) : '';
}

function release_version_display(string $v): string {
    $v = trim($v);
    if ($v === '') return $v;
    return 'V' . ltrim($v, 'vV');
}
function release_current_version(): string {
    // 独立版本文件，升级时可替换 version.txt 而保留站长自己的 config.php。
    $file = dirname(__DIR__) . '/version.txt';
    if (is_file($file)) {
        $version = trim((string)@file_get_contents($file));
        if ($version !== '' && preg_match('/^[vV]?[0-9]+(?:\.[0-9]+){1,3}(?:[-+][A-Za-z0-9.-]+)?$/', $version)) return release_version_display($version);
    }
    return defined('SITE_RELEASE') ? SITE_RELEASE : 'V2.7.8';
}

function release_meta_file(): string {
    return dirname(DATA_FILE) . '/update_meta.json';
}

/** 本地只缓存 GitHub 查询结果，不保存站长自己创建的版本记录。 */
function release_meta(): array {
    $meta = [
        'repo' => release_repo(),
        'checked_at' => '',
        'attempted_at' => '',
        'last_error' => '',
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
function release_record_failure(string $message): void {
    release_meta_save([
        'attempted_at' => date('Y-m-d H:i:s'),
        'last_error' => mb_substr($message, 0, 500, 'UTF-8'),
    ]);
}

/** 使用 HTTPS 请求 GitHub API，并保留网络层诊断信息。 */
function release_http_get(string $url, bool $followRedirects = false): array {
    // 网络抖动自动重试（限流 403/429 不重试，避免加重限制）
    $result = release_http_get_once($url, $followRedirects);
    foreach ([1, 3] as $wait) {
        $status = (int)($result['status'] ?? 0);
        if ($status !== 0 && $status < 500) break;
        sleep($wait);
        $result = release_http_get_once($url, $followRedirects);
    }
    return $result;
}

function release_http_get_once(string $url, bool $followRedirects = false): array {
    $body = false; $status = 0; $detail = ''; $headers = [];
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => $followRedirects,
            CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 25,
            CURLOPT_USERAGENT => 'DSJIE-Personal-Homepage-Updater/2.7.8',
            CURLOPT_HTTPHEADER => ['Accept: application/vnd.github+json', 'X-GitHub-Api-Version: 2022-11-28'],
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_ENCODING => '',
            CURLOPT_HEADERFUNCTION => static function($ch, $line) use (&$headers) {
                $len = strlen($line); $parts = explode(':', $line, 2);
                if (count($parts) === 2) $headers[strtolower(trim($parts[0]))] = trim($parts[1]);
                return $len;
            },
        ]);
        if ($followRedirects) curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
        $body = curl_exec($ch); $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($body === false) $detail = 'cURL ' . curl_errno($ch) . ': ' . curl_error($ch);
        curl_close($ch);
    }
    if (!is_string($body)) {
        if (!filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
            if ($detail === '') $detail = 'PHP 未启用 cURL，且 allow_url_fopen 已关闭';
        } else {
            $ctx = stream_context_create(['http' => [
                'method' => 'GET', 'timeout' => 25, 'ignore_errors' => true,
                'header' => "User-Agent: DSJIE-Personal-Homepage-Updater/2.7.8\r\nAccept: application/vnd.github+json\r\nX-GitHub-Api-Version: 2022-11-28\r\n",
            ], 'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
            $streamBody = @file_get_contents($url, false, $ctx);
            if (is_string($streamBody)) {
                $body = $streamBody; $detail = '';
                if (isset($http_response_header) && is_array($http_response_header)) foreach ($http_response_header as $line) {
                    if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $sm)) $status = (int)$sm[1];
                    $parts = explode(':', $line, 2);
                    if (count($parts) === 2) $headers[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
            } elseif ($detail === '') {
                $last = error_get_last(); $detail = isset($last['message']) ? (string)$last['message'] : 'PHP HTTPS 请求失败';
            }
        }
    }
    return ['body'=>$body, 'status'=>$status, 'detail'=>$detail, 'headers'=>$headers];
}

/** GitHub Releases API；只认正式 Release，不把普通站点本地记录当作开发者发布。 */
function release_remote_check(bool $force = true): array {
    $meta = release_meta();
    if (!$force && $meta['remote_version'] !== '' && $meta['checked_at'] !== '') {
        $checked = strtotime($meta['checked_at']);
        if ($checked && (time() - $checked) < 1800) return [
            'ok'=>true, 'cached'=>true, 'version'=>$meta['remote_version'], 'url'=>$meta['remote_url'],
            'title'=>$meta['remote_title'], 'date'=>$meta['remote_date'], 'notes'=>$meta['remote_notes'], 'zip'=>$meta['remote_zip'],
        ];
    }
    $repo = release_repo();
    if ($repo === '') {
        $msg = '还没配置更新源：在站点根目录的 config.php 里把 SITE_GITHUB_REPO 改成「你的GitHub用户名/仓库名」。';
        release_record_failure($msg);
        return ['ok'=>false, 'msg'=>$msg, 'cached'=>false];
    }
    if (!preg_match('#^([A-Za-z0-9_.-]+)/([A-Za-z0-9_.-]+)$#', $repo, $m)) {
        $msg = '源码仓库配置无效（应该是「用户名/仓库名」，例如 DSJIE375/v2-DSJIE.Personal-homepage）';
        release_record_failure($msg);
        return ['ok'=>false, 'msg'=>$msg, 'cached'=>$meta['remote_version'] !== ''];
    }
    $url = 'https://api.github.com/repos/' . rawurlencode($m[1]) . '/' . rawurlencode($m[2]) . '/releases/latest';
    $http = release_http_get($url); $status = (int)$http['status'];
    $json = is_string($http['body']) ? json_decode($http['body'], true) : null;
    if ($status !== 200 || !is_array($json) || empty($json['tag_name']) || !empty($json['draft']) || !empty($json['prerelease'])) {
        if ($status === 404) $reason = 'GitHub 返回 404：仓库路径无效，或仓库尚未发布正式 Release。';
        elseif ($status === 403 || $status === 429) {
            $reset = $http['headers']['x-ratelimit-reset'] ?? '';
            $when = ctype_digit((string)$reset) ? date('Y-m-d H:i:s', (int)$reset) : '';
            $reason = 'GitHub API 请求受限（HTTP ' . $status . '），可能触发访问频率限制。' . ($when ? '预计重置时间：' . $when . '。' : '请稍后重试。');
        } elseif ($status >= 500) $reason = 'GitHub 服务暂时异常（HTTP ' . $status . '），请稍后重试。';
        elseif ($status > 0) $reason = 'GitHub API 返回 HTTP ' . $status . '，请检查仓库可访问性和 API 响应。';
        else $reason = '服务器无法建立到 GitHub API 的 HTTPS 连接。请检查宝塔服务器 DNS、出站网络、PHP cURL/allow_url_fopen 和 CA 证书。' . ($http['detail'] !== '' ? ' 诊断信息：' . $http['detail'] : '');
        release_record_failure($reason);
        return ['ok'=>false, 'msg'=>$reason, 'cached'=>$meta['remote_version'] !== ''];
    }
    $tag = trim((string)$json['tag_name']); $page = (string)($json['html_url'] ?? '');
    $expectedPrefix = 'https://github.com/' . $repo . '/releases/tag/';
    if ($tag === '' || strpos($page, $expectedPrefix) !== 0 || !preg_match('/^[vV]?[0-9]+(?:\.[0-9]+){1,3}(?:[-+][A-Za-z0-9.-]+)?$/', $tag)) {
        $msg = 'GitHub 返回的 Release 信息校验失败：标签或页面地址不符合项目版本格式。'; release_record_failure($msg);
        return ['ok'=>false, 'msg'=>$msg, 'cached'=>$meta['remote_version'] !== ''];
    }
    $published = (string)($json['published_at'] ?? ''); $ts = $published !== '' ? strtotime($published) : false; $date = $ts ? date('Y-m-d H:i', $ts) : '';
    $zip = (string)($json['zipball_url'] ?? ''); $notes = trim((string)($json['body'] ?? ''));
    $title = trim((string)($json['name'] ?? '')); if ($title === '') $title = 'DSJIE 个人主页 ' . $tag;
    if ($zip !== '' && strpos($zip, 'https://api.github.com/repos/' . $repo . '/') !== 0) $zip = '';
    $now = date('Y-m-d H:i:s');
    $saveOk = release_meta_save([
        'checked_at'=>$now, 'attempted_at'=>$now, 'last_error'=>'',
        'remote_version'=>mb_substr($tag, 0, 40, 'UTF-8'), 'remote_url'=>mb_substr($page, 0, 500, 'UTF-8'),
        'remote_title'=>mb_substr($title, 0, 160, 'UTF-8'), 'remote_date'=>mb_substr($date, 0, 20, 'UTF-8'),
        'remote_notes'=>mb_substr($notes, 0, 8000, 'UTF-8'), 'remote_zip'=>mb_substr($zip, 0, 500, 'UTF-8'),
    ]);
    if (!$saveOk) return ['ok'=>false, 'msg'=>'已读取 GitHub Release，但缓存失败：请检查 data/ 目录写权限。', 'cached'=>$meta['remote_version'] !== ''];
    return ['ok'=>true, 'cached'=>false, 'version'=>$tag, 'url'=>$page, 'title'=>$title, 'date'=>$date, 'notes'=>$notes, 'zip'=>$zip];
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
