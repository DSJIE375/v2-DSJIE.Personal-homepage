<?php
/**
 * 新功能合集（features）
 * ------------------------------------------------------------------
 * 自动备份到邮箱 / 内容版本历史 / 友链动态聚合 / 访客邮箱订阅 /
 * 笔记阅读增强 / 后台两步验证 TOTP。
 * 数据文件（都在 data/，备份会自动带上）：
 *   features.json         订阅者、友链动态缓存、开关
 *   versions.json         内容版本历史（单独存，前台不加载）
 *   autobackup_state.json 自动备份设置与上次发送记录（小文件，访问时查到期）
 * TOTP 密钥与恢复码哈希存在 data/admin.json（与账号同级保护）。
 * 全部 PHP+JSON，无新依赖；旧数据零迁移（文件不存在即空）。
 */
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath((string)$_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}
require_once dirname(__DIR__) . '/lib.php';

/* ---------------- 存储 ---------------- */

function feat_file(): string { return dirname(DATA_FILE) . '/features.json'; }
function feat_versions_file(): string { return dirname(DATA_FILE) . '/versions.json'; }
function feat_autobackup_file(): string { return dirname(DATA_FILE) . '/autobackup_state.json'; }

function feat_defaults(): array {
    return ['pages' => [], 'subscribers' => [], 'friendfeed' => [],
            'friendfeed_enabled' => '1', 'sent_notifications' => []];
}

function feat_load(): array {
    try {
        $d = DsjieStorage::readJson(feat_file(), []);
    } catch (Throwable $e) {
        return feat_defaults();
    }
    if (!is_array($d)) $d = [];
    foreach (feat_defaults() as $k => $v) {
        if (!isset($d[$k]) || gettype($d[$k]) !== gettype($v)) $d[$k] = $v;
    }
    return $d;
}

/** 锁内读-改-写 features.json；$fn 返回 [新数据|null, 业务返回值] */
function feat_update(callable $fn) {
    return DsjieStorage::withLock(feat_file(), static function () use ($fn) {
        $d = feat_load();
        $pair = $fn($d);
        if (is_array($pair) && array_key_exists(0, $pair)) {
            if (is_array($pair[0])) DsjieStorage::writeJson(feat_file(), $pair[0]);
            return $pair[1] ?? null;
        }
        return $pair;
    });
}

function feat_json_load(string $file, array $default): array {
    try {
        $d = DsjieStorage::readJson($file, $default);
    } catch (Throwable $e) {
        return $default;
    }
    return is_array($d) ? $d : $default;
}

function feat_json_update(string $file, array $default, callable $fn) {
    return DsjieStorage::withLock($file, static function () use ($file, $default, $fn) {
        $d = feat_json_load($file, $default);
        $pair = $fn($d);
        if (is_array($pair) && array_key_exists(0, $pair)) {
            if (is_array($pair[0])) DsjieStorage::writeJson($file, $pair[0]);
            return $pair[1] ?? null;
        }
        return $pair;
    });
}

/** 站点根地址（配置优先，其次按当前请求推断；后台目录自动剥掉） */
function feat_base_url(): string {
    if (function_exists('seo_base_url')) {
        $b = seo_base_url();
        if ($b !== '') return $b;
    }
    $cfg = defined('SITE_URL') ? trim((string)SITE_URL) : '';
    if ($cfg === '') {
        $d = load_data();
        $cfg = trim((string)($d['site']['site_url'] ?? ''));
    }
    if ($cfg !== '' && preg_match('#^https?://#i', $cfg)) return rtrim($cfg, '/');
    if (PHP_SAPI === 'cli') return '';
    $https = function_exists('sec_is_https')
        ? sec_is_https()
        : (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $host = (string)($_SERVER['HTTP_HOST'] ?? '');
    if ($host === '' || !preg_match('/^[A-Za-z0-9.:\-\[\]]+$/', $host)) return '';
    $dir = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
    if ($dir === '/' || $dir === '.') $dir = '';
    $adminDir = function_exists('admin_dir_name') ? admin_dir_name() : 'admin';
    $suffix = '/' . $adminDir;
    if ($dir !== '' && substr($dir, -strlen($suffix)) === $suffix) {
        $dir = substr($dir, 0, -strlen($suffix));
    }
    return ($https ? 'https://' : 'http://') . $host . $dir;
}

function feat_abs_url(string $path): string {
    $base = feat_base_url();
    return $base === '' ? $path : $base . '/' . ltrim($path, '/');
}

/* ---------------- 1. 自动备份到邮箱 ---------------- */

function feat_autobackup_defaults(): array {
    return ['enabled' => '0', 'freq' => 'daily', 'email' => '',
            'last_sent' => 0, 'last_try' => 0, 'last_error' => '', 'last_file' => ''];
}

function feat_autobackup_config(): array {
    $c = feat_json_load(feat_autobackup_file(), []);
    foreach (feat_autobackup_defaults() as $k => $v) {
        if (!isset($c[$k])) $c[$k] = $v;
    }
    return $c;
}

function feat_autobackup_save(array $updates): array {
    return feat_json_update(feat_autobackup_file(), [], static function (array $c) use ($updates) {
        foreach (feat_autobackup_defaults() as $k => $v) if (!isset($c[$k])) $c[$k] = $v;
        foreach ($updates as $k => $v) $c[$k] = $v;
        return [$c, $c];
    });
}

function feat_autobackup_due(array $c, int $now): bool {
    if ((string)($c['enabled'] ?? '0') !== '1') return false;
    if (!filter_var((string)($c['email'] ?? ''), FILTER_VALIDATE_EMAIL)) return false;
    $interval = ((string)($c['freq'] ?? 'daily') === 'weekly') ? 7 * 86400 : 86400;
    if ($now - (int)($c['last_sent'] ?? 0) < $interval) return false;
    // 失败后 1 小时内不重试，避免每次访问都打一遍 SMTP
    if ($now - (int)($c['last_try'] ?? 0) < 3600 && (int)($c['last_try'] ?? 0) > (int)($c['last_sent'] ?? 0)) return false;
    return true;
}

/**
 * 执行一次自动备份并邮件发送。$force=true 为后台「立即发送一份」手动触发。
 * 防重复：先在锁内认领（写 last_try），认领成功的请求才真正打包发送。
 * 返回 [ok, msg]。
 */
function feat_autobackup_run(bool $force = false): array {
    $now = time();
    $claim = feat_json_update(feat_autobackup_file(), [], static function (array $c) use ($force, $now) {
        foreach (feat_autobackup_defaults() as $k => $v) if (!isset($c[$k])) $c[$k] = $v;
        if (!$force && !feat_autobackup_due($c, $now)) return [null, null];
        if ($force && !filter_var((string)($c['email'] ?? ''), FILTER_VALIDATE_EMAIL)) {
            return [null, ['ok' => false, 'msg' => '先填好接收备份的邮箱，再点发送。']];
        }
        // 手动连点防重复：10 分钟内只认领一次
        if ($force && $now - (int)$c['last_try'] < 600 && (int)$c['last_try'] > 0
            && (int)$c['last_sent'] >= (int)$c['last_try']) {
            return [null, ['ok' => false, 'msg' => '刚刚已经发过一份了，10 分钟后再试，避免邮箱被刷屏。']];
        }
        $c['last_try'] = $now;
        return [$c, $c];
    });
    if ($claim === null) return ['ok' => false, 'msg' => '还没到自动备份时间。'];
    if (isset($claim['ok'])) return $claim;
    $cfg = $claim;

    $fail = static function (string $msg): array {
        feat_autobackup_save(['last_error' => $msg]);
        return ['ok' => false, 'msg' => $msg];
    };

    $status = function_exists('smtp_notification_status') ? smtp_notification_status() : '发信功能不可用';
    if ($status !== '') return $fail('发信邮箱还没配好：' . $status);

    require_once __DIR__ . '/backup.php';
    $r = backup_create(false, '自动备份（邮件发送）');
    if (empty($r['ok'])) return $fail('打包备份失败：' . (string)($r['msg'] ?? '未知原因'));
    $path = backup_resolve((string)$r['file']);
    if ($path === null) return $fail('备份文件生成后找不到了，请检查 data/backups/ 权限。');
    $bytes = (string)@file_get_contents($path);
    if ($bytes === '') return $fail('备份文件是空的，已中止发送。');
    if (strlen($bytes) > 15 * 1024 * 1024) {
        return $fail('备份文件超过 15MB，邮件发不出去。请到后台手动下载备份，或清理数据后再试。');
    }

    $siteName = trim((string)(load_data()['site']['name'] ?? '我的主页'));
    $subject = '站点自动备份 ' . date('Y-m-d');
    $body = "这是「" . $siteName . "」的自动备份，附件就是备份文件。\n\n"
        . "生成时间：" . date('Y-m-d H:i') . "\n"
        . "包含：站点内容、账号、身份与发信配置、订阅名单等数据（不含上传的图片文件）。\n\n"
        . "恢复方法：登录后台 → 备份恢复，把这份文件放回服务器 data/backups/ 后点「恢复」；"
        . "或者换新服务器时先装好程序，再用这份备份恢复。\n"
        . "提醒：备份里有账号与发信配置，别转发给别人。\n";
    $html = function_exists('notification_email_html')
        ? notification_email_html('站点自动备份', '附件就是今天的备份文件，存好它，服务器出事也能恢复。', [
            '生成时间' => date('Y-m-d H:i'),
            '包含内容' => '站点内容、账号、身份与发信配置、订阅名单（不含上传图片）',
            '恢复方法' => '后台 → 备份恢复，选择这份备份恢复',
        ]) : '';
    $ok = send_notification_email((string)$cfg['email'], $subject, $body, $html, [
        ['name' => (string)$r['file'], 'content' => $bytes, 'mime' => 'application/zip'],
    ]);
    if (!$ok) return $fail('备份已生成，但邮件发送失败，请检查发信邮箱设置（SMTP）后到后台手动重试。');
    feat_autobackup_save(['last_sent' => time(), 'last_error' => '', 'last_file' => (string)$r['file']]);
    return ['ok' => true, 'msg' => '备份已发送到 ' . (string)$cfg['email']];
}

/** 访问触发检查（前台每次打开顺手看一眼；没到期直接返回，几乎无开销） */
function feat_autobackup_maybe(): void {
    static $done = false;
    if ($done || PHP_SAPI === 'cli') return;
    $done = true;
    if (!is_file(feat_autobackup_file())) return;
    $c = feat_autobackup_config();
    if (!feat_autobackup_due($c, time())) return;
    try { feat_autobackup_run(false); } catch (Throwable $e) { /* 不影响访客打开页面 */ }
}

/* ---------------- 3. 内容版本历史 ---------------- */

/** 保存前把旧版本留一份（每条最多 10 版，内容没变不重复留） */
function feat_version_record(string $type, array $oldItem): void {
    $id = (string)($oldItem['id'] ?? '');
    if ($id === '') return;
    $key = $type . ':' . $id;
    $hash = sha1((string)json_encode($oldItem, JSON_UNESCAPED_UNICODE));
    feat_json_update(feat_versions_file(), [], static function (array $all) use ($key, $oldItem, $hash) {
        $list = (array)($all[$key] ?? []);
        if ($list && (string)($list[0]['hash'] ?? '') === $hash) return [null, null];
        array_unshift($list, [
            'ts' => time(),
            'at' => date('Y-m-d H:i'),
            'hash' => $hash,
            'title' => (string)($oldItem['title'] ?? $oldItem['caption'] ?? $oldItem['name'] ?? ''),
            'item' => $oldItem,
        ]);
        $all[$key] = array_slice($list, 0, 10);
        return [$all, true];
    });
}

function feat_version_list(string $type, string $id): array {
    $all = feat_json_load(feat_versions_file(), []);
    return array_values((array)($all[$type . ':' . $id] ?? []));
}

/* ---------------- 4. 友链动态聚合 ---------------- */

/**
 * 安全 GET（复用友链检测的 SSRF 防护：先校验域名解析全是公网 IP，再直连 IP）。
 * 返回 [code, body, location]；失败 code=0。body 上限 $maxBytes。
 */
function feat_http_get(string $url, float $deadline, int $maxBytes = 262144): array {
    require_once __DIR__ . '/linkcheck.php';
    $v = linkcheck_validate($url);
    if (!$v['ok']) return [0, '', ''];
    foreach (array_slice($v['ips'], 0, 3) as $ip) {
        $remain = $deadline - microtime(true);
        if ($remain <= 0.1) return [0, '', ''];
        $isV6 = strpos($ip, ':') !== false;
        $remote = ($v['scheme'] === 'https' ? 'ssl' : 'tcp') . '://'
            . ($isV6 ? '[' . $ip . ']' : $ip) . ':' . $v['port'];
        $ctx = stream_context_create(['ssl' => [
            'verify_peer' => true, 'verify_peer_name' => true,
            'peer_name' => $v['host'], 'SNI_enabled' => true,
            'disable_compression' => true,
        ]]);
        $errno = 0; $errstr = '';
        $sock = @stream_socket_client($remote, $errno, $errstr, max(0.2, $remain), STREAM_CLIENT_CONNECT, $ctx);
        if ($sock === false) continue;
        $remain = max(0.1, $deadline - microtime(true));
        stream_set_timeout($sock, (int)$remain, (int)(($remain - (int)$remain) * 1000000));
        $hostHeader = (strpos($v['host'], ':') !== false ? '[' . $v['host'] . ']' : $v['host'])
            . ((($v['scheme'] === 'https' && $v['port'] !== 443) || ($v['scheme'] === 'http' && $v['port'] !== 80))
                ? ':' . $v['port'] : '');
        $req = 'GET ' . $v['path'] . " HTTP/1.1\r\n"
            . 'Host: ' . $hostHeader . "\r\n"
            . "User-Agent: DSJIE-FriendFeed/1.0\r\n"
            . "Accept: application/rss+xml, application/atom+xml, text/xml, text/html;q=0.8\r\n"
            . "Accept-Encoding: identity\r\nConnection: close\r\n\r\n";
        @fwrite($sock, $req);
        $buf = '';
        while (strlen($buf) < $maxBytes + 16384 && !feof($sock)) {
            if (microtime(true) >= $deadline) break;
            $chunk = @fread($sock, 8192);
            if ($chunk === false || $chunk === '') {
                $meta = stream_get_meta_data($sock);
                if (!empty($meta['timed_out']) || feof($sock)) break;
                usleep(20000);
                continue;
            }
            $buf .= $chunk;
        }
        fclose($sock);
        if (!preg_match('#^HTTP/\d(?:\.\d)?\s+(\d{3})#', $buf, $m)) continue;
        $code = (int)$m[1];
        $split = strpos($buf, "\r\n\r\n");
        $head = $split === false ? $buf : substr($buf, 0, $split);
        $body = $split === false ? '' : substr($buf, $split + 4);
        $location = '';
        if (preg_match('/^Location:\s*(.+)$/im', $head, $lm)) $location = trim($lm[1]);
        if (preg_match('/^Transfer-Encoding:\s*chunked/im', $head)) {
            $body = feat_dechunk($body);
        }
        return [$code, substr($body, 0, $maxBytes), $location !== '' ? linkcheck_resolve_location($v, $location) : ''];
    }
    return [0, '', ''];
}

function feat_dechunk(string $body): string {
    $out = '';
    $pos = 0;
    $len = strlen($body);
    while ($pos < $len) {
        $eol = strpos($body, "\r\n", $pos);
        if ($eol === false) break;
        $size = hexdec(trim(substr($body, $pos, $eol - $pos)));
        if ($size <= 0) break;
        $out .= substr($body, $eol + 2, $size);
        $pos = $eol + 2 + $size + 2;
    }
    return $out === '' ? $body : $out;
}

/** 解析 RSS / Atom，取最新几条 [title, link, ts]；解析不了返回空数组 */
function feat_parse_feed(string $xml, string $baseUrl): array {
    $items = [];
    $blocks = [];
    if (preg_match_all('/<item[\s>].*?<\/item>/is', $xml, $mm)) $blocks = $mm[0];
    elseif (preg_match_all('/<entry[\s>].*?<\/entry>/is', $xml, $mm)) $blocks = $mm[0];
    $pick = static function (string $block, array $tags): string {
        foreach ($tags as $tag) {
            if (preg_match('/<' . $tag . '(?:\s[^>]*)?>(.*?)<\/' . $tag . '>/is', $block, $m)) {
                $v = trim($m[1]);
                if (preg_match('/^<!\[CDATA\[(.*)\]\]>$/s', $v, $cm)) $v = trim($cm[1]);
                return trim(html_entity_decode(strip_tags($v), ENT_QUOTES, 'UTF-8'));
            }
        }
        return '';
    };
    foreach (array_slice($blocks, 0, 5) as $block) {
        $title = $pick($block, ['title']);
        $link = $pick($block, ['link', 'guid']);
        if ($link === '' && preg_match('/<link[^>]*href=["\']([^"\']+)["\']/i', $block, $lm)) {
            $link = html_entity_decode($lm[1], ENT_QUOTES, 'UTF-8');
        }
        if ($title === '' || $link === '') continue;
        if (!preg_match('#^https?://#i', $link)) {
            $p = parse_url($baseUrl);
            if (!is_array($p) || empty($p['host'])) continue;
            $origin = ($p['scheme'] ?? 'https') . '://' . $p['host']
                . (isset($p['port']) ? ':' . $p['port'] : '');
            $link = $origin . '/' . ltrim($link, '/');
        }
        $date = $pick($block, ['pubDate', 'published', 'updated', 'dc:date']);
        $ts = $date !== '' ? (int)strtotime($date) : 0;
        $items[] = ['title' => mb_substr($title, 0, 120, 'UTF-8'), 'link' => $link, 'ts' => $ts];
    }
    return $items;
}

/** 抓一个友链站的最新文章：先找页面里声明的 RSS，找不到试常见地址 */
function feat_fetch_friend_feed(string $url, float $deadline): array {
    $try = static function (string $u) use ($deadline): array {
        for ($hop = 0; $hop <= 3; $hop++) {
            [$code, $body, $loc] = feat_http_get($u, $deadline);
            if (in_array($code, [301, 302, 303, 307, 308], true) && $loc !== '') { $u = $loc; continue; }
            return [$code, $body, $u];
        }
        return [0, '', $u];
    };
    [$code, $body, $finalUrl] = $try($url);
    if ($code >= 200 && $code < 400 && $body !== '') {
        $items = feat_parse_feed($body, $finalUrl);
        if ($items) return $items;
        // 页面里声明了 RSS 地址就用它
        if (preg_match_all('/<link[^>]+>/i', $body, $tags)) {
            foreach ($tags[0] as $tag) {
                if (stripos($tag, 'alternate') === false) continue;
                if (stripos($tag, 'rss') === false && stripos($tag, 'atom') === false) continue;
                if (!preg_match('/href=["\']([^"\']+)["\']/i', $tag, $hm)) continue;
                $feedUrl = html_entity_decode($hm[1], ENT_QUOTES, 'UTF-8');
                if (!preg_match('#^https?://#i', $feedUrl)) {
                    $p = parse_url($finalUrl);
                    if (!is_array($p) || empty($p['host'])) continue;
                    $feedUrl = ($p['scheme'] ?? 'https') . '://' . $p['host']
                        . (isset($p['port']) ? ':' . $p['port'] : '') . '/' . ltrim($feedUrl, '/');
                }
                if (microtime(true) >= $deadline) return [];
                [$c2, $b2, $u2] = $try($feedUrl);
                if ($c2 >= 200 && $c2 < 400) {
                    $items = feat_parse_feed($b2, $u2);
                    if ($items) return $items;
                }
                break;
            }
        }
    }
    $p = parse_url($url);
    if (is_array($p) && !empty($p['host'])) {
        $origin = ($p['scheme'] ?? 'https') . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
        foreach (['/feed', '/feed.xml', '/rss.xml', '/atom.xml'] as $suffix) {
            if (microtime(true) >= $deadline) break;
            [$c, $b, $u] = $try($origin . $suffix);
            if ($c >= 200 && $c < 400 && $b !== '') {
                $items = feat_parse_feed($b, $u);
                if ($items) return $items;
            }
        }
    }
    return [];
}

/**
 * 友链最新动态（聚合展示用）：缓存 6 小时；单次请求最多新抓 3 个站、
 * 总耗时约 4 秒，抓不到就用旧缓存或跳过，绝不报错拖慢首页。
 * 返回 [ ['site'=>站名,'title'=>标题,'link'=>链接,'ts'=>时间], ... ] 新在前。
 */
function feat_friend_feed_aggregate(array $friends): array {
    $feat = feat_load();
    if ((string)($feat['friendfeed_enabled'] ?? '1') !== '1') return [];
    $cache = (array)($feat['friendfeed'] ?? []);
    $now = time();
    $stale = [];
    foreach ($friends as $fr) {
        if (!is_array($fr)) continue;
        $url = trim((string)($fr['url'] ?? ''));
        if (!preg_match('#^https?://#i', $url)) continue;
        $key = sha1($url);
        if (!isset($cache[$key]) || $now - (int)($cache[$key]['ts'] ?? 0) > 6 * 3600) {
            $stale[] = [$key, $url];
        }
    }
    if ($stale) {
        $deadline = microtime(true) + 4.0;
        $fresh = [];
        foreach (array_slice($stale, 0, 3) as [$key, $url]) {
            if (microtime(true) >= $deadline) break;
            try {
                $items = feat_fetch_friend_feed($url, min($deadline, microtime(true) + 2.5));
            } catch (Throwable $e) {
                $items = [];
            }
            $fresh[$key] = ['ts' => $now, 'items' => $items];
        }
        if ($fresh) {
            feat_update(static function (array $d) use ($fresh) {
                foreach ($fresh as $k => $v) {
                    // 抓失败保留旧文章，只更新时间，避免动态忽有忽无
                    if (!$v['items'] && !empty($d['friendfeed'][$k]['items'])) {
                        $v['items'] = $d['friendfeed'][$k]['items'];
                    }
                    $d['friendfeed'][$k] = $v;
                }
                return [$d, null];
            });
            foreach ($fresh as $k => $v) {
                if (!$v['items'] && !empty($cache[$k]['items'])) $v['items'] = $cache[$k]['items'];
                $cache[$k] = $v;
            }
        }
    }
    $rows = [];
    foreach ($friends as $fr) {
        if (!is_array($fr)) continue;
        $url = trim((string)($fr['url'] ?? ''));
        $key = sha1($url);
        foreach ((array)($cache[$key]['items'] ?? []) as $it) {
            $rows[] = ['site' => (string)($fr['name'] ?? ''), 'title' => (string)$it['title'],
                       'link' => (string)$it['link'], 'ts' => (int)($it['ts'] ?? 0)];
        }
    }
    usort($rows, static function ($a, $b) { return $b['ts'] <=> $a['ts']; });
    return array_slice($rows, 0, 8);
}

function feat_friend_feed_html(array $friends): string {
    try {
        $rows = feat_friend_feed_aggregate($friends);
    } catch (Throwable $e) {
        return '';
    }
    if (!$rows) return '';
    $h = "<div class='ffeed'><h3 class='ffeed-title'>友链最新动态</h3><ul class='ffeed-list'>";
    foreach ($rows as $r) {
        $date = $r['ts'] > 0 ? date('m-d', $r['ts']) : '';
        $h .= "<li><a href='" . e($r['link']) . "' target='_blank' rel='noopener nofollow'>"
            . "<span class='ffeed-site'>" . e($r['site']) . "</span>"
            . "<span class='ffeed-t'>" . e($r['title']) . "</span>"
            . ($date !== '' ? "<time>" . e($date) . "</time>" : '')
            . "</a></li>";
    }
    return $h . "</ul></div>";
}

/* ---------------- 5. 访客邮箱订阅 ---------------- */

function feat_sub_token(): string { return bin2hex(random_bytes(24)); }

/**
 * 提交订阅：先发确认邮件，点确认链接才算订阅成功（防拿别人邮箱乱订）。
 * 返回给访客看的提示（不暴露邮箱是否已订阅）。
 */
function feat_subscribe(string $email): string {
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return '邮箱格式不太对，检查一下再提交。';
    $generic = '如果邮箱没填错，确认邮件已经在路上了，点邮件里的链接就订阅成功。没收到就看看垃圾箱。';
    $confirmToken = feat_sub_token();
    $unsubToken = feat_sub_token();
    $action = feat_update(static function (array $d) use ($email, $confirmToken, $unsubToken) {
        foreach ($d['subscribers'] as $i => $s) {
            if (strtolower((string)($s['email'] ?? '')) !== $email) continue;
            if (($s['status'] ?? '') === 'confirmed') return [null, 'done'];
            if (time() - (int)($s['last_sent'] ?? 0) < 600) return [null, 'wait'];
            $d['subscribers'][$i]['status'] = 'pending';
            $d['subscribers'][$i]['confirm_hash'] = hash('sha256', $confirmToken);
            $d['subscribers'][$i]['unsub_hash'] = hash('sha256', $unsubToken);
            $d['subscribers'][$i]['last_sent'] = time();
            return [$d, 'send'];
        }
        $d['subscribers'][] = [
            'email' => $email, 'status' => 'pending',
            'confirm_hash' => hash('sha256', $confirmToken),
            'unsub_hash' => hash('sha256', $unsubToken),
            'created_at' => date('Y-m-d H:i'), 'last_sent' => time(),
        ];
        return [$d, 'send'];
    });
    if ($action !== 'send') return $generic;
    $siteName = trim((string)(load_data()['site']['name'] ?? '我的主页'));
    $link = feat_abs_url('subscribe.php?action=confirm&email=' . rawurlencode($email) . '&token=' . $confirmToken);
    $body = "你（或有人用这个邮箱）在「" . $siteName . "」订阅了更新提醒。\n\n"
        . "点下面链接确认订阅，之后站长发新笔记/新动态时会邮件告诉你：\n" . $link . "\n\n"
        . "如果不是你本人操作，忽略这封邮件即可，不会订阅成功。\n";
    $html = function_exists('notification_email_html')
        ? notification_email_html('确认订阅', '点下面的链接确认订阅，之后有新内容会邮件提醒你。不是你本人操作就忽略这封邮件。', [
            '确认链接' => $link,
        ]) : '';
    send_notification_email($email, '确认订阅更新提醒', $body, $html);
    return $generic;
}

function feat_subscribe_confirm(string $email, string $token): bool {
    $email = strtolower(trim($email));
    return (bool)feat_update(static function (array $d) use ($email, $token) {
        foreach ($d['subscribers'] as $i => $s) {
            if (strtolower((string)($s['email'] ?? '')) !== $email) continue;
            if (!hash_equals((string)($s['confirm_hash'] ?? ''), hash('sha256', $token))) return [null, false];
            $d['subscribers'][$i]['status'] = 'confirmed';
            $d['subscribers'][$i]['confirmed_at'] = date('Y-m-d H:i');
            $d['subscribers'][$i]['confirm_hash'] = '';
            return [$d, true];
        }
        return [null, false];
    });
}

/**
 * 申请退订：填邮箱后发一封带退订链接的邮件，点了才真退（防别人拿邮箱乱退）。
 * 提示统一不暴露邮箱是否已订阅；邮件只发给已确认订阅的邮箱。
 * 退订令牌轮换新的一枚，旧提醒邮件里的退订链接随之失效。
 */
function feat_subscribe_request_unsubscribe(string $email): string {
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return '邮箱格式不太对，检查一下再提交。';
    $generic = '如果这个邮箱订阅过，退订邮件已经在路上了，点邮件里的链接就退订成功。没收到就看看垃圾箱。';
    $unsubToken = feat_sub_token();
    $action = feat_update(static function (array $d) use ($email, $unsubToken) {
        foreach ($d['subscribers'] as $i => $s) {
            if (strtolower((string)($s['email'] ?? '')) !== $email) continue;
            if (($s['status'] ?? '') !== 'confirmed') return [null, 'done'];
            if (time() - (int)($s['last_unsub_sent'] ?? 0) < 600) return [null, 'wait'];
            $d['subscribers'][$i]['unsub_hash'] = hash('sha256', $unsubToken);
            $d['subscribers'][$i]['last_unsub_sent'] = time();
            return [$d, 'send'];
        }
        return [null, 'done'];
    });
    if ($action !== 'send') return $generic;
    $siteName = trim((string)(load_data()['site']['name'] ?? '我的主页'));
    $link = feat_abs_url('subscribe.php?action=unsubscribe&email=' . rawurlencode($email) . '&token=' . $unsubToken);
    $body = "你（或有人用这个邮箱）在「" . $siteName . "」申请了退订更新提醒。\n\n"
        . "点下面链接确认退订，之后不会再收到新笔记/新动态的提醒邮件：\n" . $link . "\n\n"
        . "如果不是你本人操作，忽略这封邮件即可，订阅不会被取消。\n";
    $html = function_exists('notification_email_html')
        ? notification_email_html('确认退订', '点下面的链接确认退订，之后不会再收到更新提醒。不是你本人操作就忽略这封邮件。', [
            '退订链接' => $link,
        ]) : '';
    send_notification_email($email, '确认退订更新提醒', $body, $html);
    return $generic;
}

function feat_subscribe_unsubscribe(string $email, string $token): bool {
    $email = strtolower(trim($email));
    return (bool)feat_update(static function (array $d) use ($email, $token) {
        foreach ($d['subscribers'] as $i => $s) {
            if (strtolower((string)($s['email'] ?? '')) !== $email) continue;
            if (!hash_equals((string)($s['unsub_hash'] ?? ''), hash('sha256', $token))) return [null, false];
            $d['subscribers'][$i]['status'] = 'unsubscribed';
            return [$d, true];
        }
        return [null, false];
    });
}

/** 订阅邮件摘要：优先手填摘要，没有就从正文截一段纯文本（去 Markdown 记号） */
function feat_mail_summary(array $item, int $max = 160): string {
    $text = trim((string)($item['excerpt'] ?? ''));
    if ($text === '') $text = trim((string)($item['text'] ?? ''));
    if ($text === '') $text = trim((string)($item['desc'] ?? ''));
    if ($text === '') {
        $raw = (string)($item['content'] ?? '');
        // 去掉图片/链接语法与标题、引用、代码围栏等记号，只留可读文字
        $raw = (string)preg_replace('/!\[[^\]]*\]\([^)]*\)/', '', $raw);
        $raw = (string)preg_replace('/\[([^\]]+)\]\([^)]*\)/', '$1', $raw);
        $raw = (string)preg_replace('/^#{1,6}\s+/m', '', $raw);
        $raw = str_replace(['**', '__', '`', '> '], '', $raw);
        $text = trim(strip_tags($raw));
    }
    $text = trim((string)preg_replace('/\s+/u', ' ', $text));
    if (mb_strlen($text, 'UTF-8') > $max) {
        $text = rtrim(mb_substr($text, 0, $max, 'UTF-8')) . '…';
    }
    return $text;
}

/**
 * 订阅邮件封面图（绝对 URL）：依次找封面字段、正文第一张图。
 * 找不到或地址不可靠（data:/脚本等）返回空串，邮件就不放图，不留空框。
 */
function feat_mail_cover_url(array $item): string {
    $cover = '';
    foreach (['cover', 'img', 'pic', 'image'] as $key) {
        $v = trim((string)($item[$key] ?? ''));
        if ($v !== '') { $cover = $v; break; }
    }
    if ($cover === '') {
        $raw = (string)($item['content'] ?? $item['text'] ?? '');
        if (preg_match('/!\[[^\]]*\]\(\s*([^)\s]+)/', $raw, $m)) $cover = trim($m[1]);
        elseif (preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', $raw, $m)) $cover = trim($m[1]);
    }
    if ($cover === '' || preg_match('/[\x00-\x20\'"<>\\\\]/', $cover)) return '';
    if (preg_match('#^https?://#i', $cover)) return $cover;
    if (strpos($cover, '//') === 0) return 'https:' . $cover;
    if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $cover)) return ''; // data: 等一律不用
    $base = feat_base_url();
    if ($base === '') return ''; // 拼不出绝对地址就不放图，免得邮件里裂图
    return $base . '/' . ltrim($cover, '/');
}

/** 订阅提醒 HTML 邮件：封面图（有才放）+ 标题 + 摘要 + 打开按钮 + 退订 */
function feat_subscribe_email_html(string $siteName, string $label, string $title, string $summary, string $coverUrl, string $url, string $unsub): string {
    $coverHtml = $coverUrl !== ''
        ? '<tr><td style="padding:0"><a href="' . e($url) . '"><img src="' . e($coverUrl) . '" alt="' . e($title) . '" width="600" style="display:block;width:100%;max-width:600px;height:auto;border:0"></a></td></tr>'
        : '';
    $summaryHtml = $summary !== ''
        ? '<p style="margin:12px 0 0;color:#555;font-size:14px;line-height:1.8">' . e($summary) . '</p>'
        : '';
    return '<!doctype html><html lang="zh-CN"><body style="margin:0;padding:24px 12px;background:#f2f3f5;color:#222;font-family:Arial,\'Microsoft YaHei\',sans-serif">'
        . '<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="max-width:600px;margin:0 auto;background:#fff;border:1px solid #e5e7eb;border-radius:12px;overflow:hidden">'
        . '<tr><td style="padding:18px 24px;background:#111827;color:#fff"><div style="font-size:12px;opacity:.72">' . e($siteName) . ' · ' . e($label) . '</div></td></tr>'
        . $coverHtml
        . '<tr><td style="padding:22px 24px 24px"><div style="font-size:20px;font-weight:700;line-height:1.45">' . e($title) . '</div>'
        . $summaryHtml
        . '<p style="margin:22px 0 0"><a href="' . e($url) . '" style="display:inline-block;padding:11px 26px;background:#111827;color:#fff;border-radius:999px;text-decoration:none;font-size:14px;font-weight:600">打开看看</a></p>'
        . '</td></tr>'
        . '<tr><td style="padding:14px 24px;border-top:1px solid #eee;color:#999;font-size:11px;line-height:1.7">你收到这封邮件，是因为你订阅了「' . e($siteName) . '」的更新提醒。'
        . '<a href="' . e($unsub) . '" style="color:#999">退订</a> · 此邮件由系统自动发送，请勿直接回复。</td></tr>'
        . '</table></body></html>';
}

/**
 * 新笔记/新动态发布后通知订阅者。同一条内容只通知一次（sent_notifications 防重复），
 * 单次最多发 200 封，避免保存时卡太久。退订链接每封都带。
 */
function feat_notify_subscribers(string $type, array $item): void {
    if (!in_array($type, ['essays', 'updates'], true)) return;
    if ((string)($item['status'] ?? 'published') === 'draft') return;
    $publishAt = trim((string)($item['publish_at'] ?? ''));
    if ($publishAt !== '' && strtotime($publishAt) !== false && strtotime($publishAt) > time()) return;
    $id = (string)($item['id'] ?? '');
    if ($id === '') return;
    $key = $type . ':' . $id;

    // 先认领再发送：两个请求同时保存也只发一轮
    $recipients = feat_update(static function (array $d) use ($key) {
        if (in_array($key, (array)$d['sent_notifications'], true)) return [null, []];
        $d['sent_notifications'][] = $key;
        $d['sent_notifications'] = array_slice($d['sent_notifications'], -200);
        $list = [];
        foreach ($d['subscribers'] as $s) {
            if (($s['status'] ?? '') === 'confirmed') $list[] = $s;
        }
        return [$d, array_slice($list, 0, 200)];
    });
    if (!$recipients) return;

    $siteName = trim((string)(load_data()['site']['name'] ?? '我的主页'));
    $title = trim((string)($item['title'] ?? '新内容'));
    $label = $type === 'essays' ? '新笔记' : '新动态';
    $url = $type === 'essays'
        ? feat_abs_url('item.php?type=essays&id=' . rawurlencode($id))
        : feat_abs_url('index.php#updates');
    $excerpt = feat_mail_summary($item);
    $coverUrl = feat_mail_cover_url($item);
    foreach ($recipients as $s) {
        $email = (string)$s['email'];
        // 退订令牌只存哈希，邮件里需要原文链接：每次发送时轮换一枚新退订令牌
        $unsubToken = feat_sub_token();
        feat_update(static function (array $d) use ($email, $unsubToken) {
            foreach ($d['subscribers'] as $i => $row) {
                if (strtolower((string)($row['email'] ?? '')) === strtolower($email)) {
                    $d['subscribers'][$i]['unsub_hash'] = hash('sha256', $unsubToken);
                    break;
                }
            }
            return [$d, null];
        });
        $unsub = feat_abs_url('subscribe.php?action=unsubscribe&email=' . rawurlencode($email) . '&token=' . $unsubToken);
        $body = "「" . $siteName . "」发布了" . $label . "：《" . $title . "》\n\n"
            . ($excerpt !== '' ? $excerpt . "\n\n" : '')
            . "打开看看：" . $url . "\n\n"
            . "不想再收到这类邮件，点这里退订：" . $unsub . "\n";
        $html = feat_subscribe_email_html($siteName, $label, $title,
            $excerpt !== '' ? $excerpt : '站长发布了新内容，点链接去看看。', $coverUrl, $url, $unsub);
        try {
            send_notification_email($email, $label . '：《' . $title . '》', $body, $html);
        } catch (Throwable $e) { /* 单封失败不影响其他人 */ }
    }
}

/** 定时内容到点上线时，顺带通知订阅者（inc/schedule.php 调用） */
function feat_notify_scheduled(array $rows, array $data): void {
    foreach ($rows as $r) {
        $type = (string)($r['type'] ?? '');
        if (!in_array($type, ['essays', 'updates'], true)) continue;
        foreach ((array)($data[$type] ?? []) as $item) {
            if ((string)($item['id'] ?? '') === (string)($r['id'] ?? '')) {
                feat_notify_subscribers($type, $item);
                break;
            }
        }
    }
}

function feat_subscribe_box_html(string $prefix = ''): string {
    return "<div class='subbox'><div class='subbox-t'>订阅更新</div>"
        . "<p class='subbox-d'>留个邮箱，有新笔记、新动态时邮件提醒你。先发确认邮件，不会乱订；每封都能一键退订。</p>"
        . "<form class='subbox-f' method='post' action='" . e($prefix) . "subscribe.php'>"
        . "<input type='email' name='email' required maxlength='120' placeholder='you@example.com' aria-label='订阅邮箱'>"
        . "<input type='text' name='hp' tabindex='-1' autocomplete='off' aria-hidden='true' style='position:absolute;left:-9999px;width:1px;height:1px;opacity:0'>"
        . "<button type='submit'>订阅</button></form>"
        . "<p class='subbox-unsub'><a href='" . e($prefix) . "subscribe.php#unsubscribe'>已订阅，想退订？</a></p></div>";
}

/* ---------------- 6. 笔记阅读增强 ---------------- */

/** 给正文标题加锚点 id 并生成目录；返回 [html, tocHtml] */
function feat_toc(string $html, string $prefix): array {
    $toc = [];
    $n = 0;
    $html = preg_replace_callback('/<h([23]) class="md-h">(.*?)<\/h\1>/s',
        static function ($m) use (&$toc, &$n, $prefix) {
            $n++;
            $id = $prefix . '-h' . $n;
            $text = trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES, 'UTF-8'));
            if ($text !== '') $toc[] = ['level' => (int)$m[1], 'id' => $id, 'text' => $text];
            return '<h' . $m[1] . ' class="md-h" id="' . $id . '">' . $m[2] . '</h' . $m[1] . '>';
        }, $html);
    if (count($toc) < 2) return [(string)$html, ''];
    $h = "<nav class='etoc' aria-label='目录'><div class='etoc-t'>目录</div><ul>";
    foreach ($toc as $t) {
        $h .= "<li class='etoc-l" . $t['level'] . "'><a href='#" . e($t['id'])
            . "' data-toc='" . e($t['id']) . "'>" . e($t['text']) . "</a></li>";
    }
    return [(string)$html, $h . "</ul></nav>"];
}

function feat_reading_meta(string $content): string {
    $plain = function_exists('md_plain') ? md_plain($content, 100000) : strip_tags($content);
    $chars = mb_strlen(preg_replace('/\s+/u', '', $plain), 'UTF-8');
    if ($chars < 50) return '';
    $minutes = max(1, (int)ceil($chars / 400));
    return "<div class='ereadmeta'>约 " . $chars . " 字 · 读完约 " . $minutes . " 分钟</div>";
}

/** 相关推荐：同分类 +2、同标签每个 +1，取前 3 */
function feat_related_html(array $data, array $item, string $prefix = ''): string {
    $myTags = array_filter(array_map('trim', preg_split('/[,，]/u', (string)($item['tags'] ?? '')) ?: []));
    $myCat = trim((string)($item['cat'] ?? ''));
    if (!$myTags && $myCat === '') return '';
    $scored = [];
    foreach ((array)($data['essays'] ?? []) as $row) {
        if (!is_array($row) || (string)($row['id'] ?? '') === (string)($item['id'] ?? '')) continue;
        if ((string)($row['status'] ?? '') === 'draft') continue;
        $score = 0;
        if ($myCat !== '' && trim((string)($row['cat'] ?? '')) === $myCat) $score += 2;
        $tags = array_filter(array_map('trim', preg_split('/[,，]/u', (string)($row['tags'] ?? '')) ?: []));
        $score += count(array_intersect($myTags, $tags));
        if ($score > 0) $scored[] = ['score' => $score, 'item' => $row];
    }
    if (!$scored) return '';
    usort($scored, static function ($a, $b) { return $b['score'] <=> $a['score']; });
    $h = "<div class='erelated'><div class='erelated-t'>相关推荐</div><ul>";
    foreach (array_slice($scored, 0, 3) as $s) {
        $row = $s['item'];
        $h .= "<li><a href='" . e($prefix) . "item.php?type=essays&amp;id=" . e((string)$row['id']) . "'>"
            . e((string)($row['title'] ?? '未命名')) . "</a>"
            . (trim((string)($row['date'] ?? '')) !== '' ? "<span>" . e((string)$row['date']) . "</span>" : '')
            . "</li>";
    }
    return $h . "</ul></div>";
}

/* ---------------- 8. 后台两步验证 TOTP ---------------- */

function feat_totp_admin_raw(): array {
    if (!is_file(ADMIN_FILE)) return [];
    try {
        $j = DsjieStorage::readJson(ADMIN_FILE, []);
    } catch (Throwable $e) {
        return [];
    }
    return is_array($j) ? $j : [];
}

function feat_totp_secret(): string {
    return (string)(feat_totp_admin_raw()['totp_secret'] ?? '');
}

function feat_totp_enabled(): bool { return feat_totp_secret() !== ''; }

function feat_totp_save(array $updates): bool {
    $j = feat_totp_admin_raw();
    foreach ($updates as $k => $v) {
        if ($v === null) unset($j[$k]);
        else $j[$k] = $v;
    }
    return DsjieStorage::writeJson(ADMIN_FILE, $j);
}

function feat_base32_encode(string $bin): string {
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $out = '';
    $bits = 0; $value = 0;
    foreach (str_split($bin) as $ch) {
        $value = ($value << 8) | ord($ch);
        $bits += 8;
        while ($bits >= 5) {
            $out .= $alphabet[($value >> ($bits - 5)) & 31];
            $bits -= 5;
        }
    }
    if ($bits > 0) $out .= $alphabet[($value << (5 - $bits)) & 31];
    return $out;
}

function feat_base32_decode(string $s): string {
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $s = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $s));
    $out = '';
    $bits = 0; $value = 0;
    foreach (str_split($s) as $ch) {
        $pos = strpos($alphabet, $ch);
        if ($pos === false) continue;
        $value = ($value << 5) | $pos;
        $bits += 5;
        if ($bits >= 8) {
            $out .= chr(($value >> ($bits - 8)) & 0xFF);
            $bits -= 8;
        }
    }
    return $out;
}

function feat_totp_code(string $secretB32, int $counter): string {
    $key = feat_base32_decode($secretB32);
    $binCounter = pack('N*', 0) . pack('N*', $counter);
    $hash = hash_hmac('sha1', $binCounter, $key, true);
    $offset = ord($hash[19]) & 0x0F;
    $code = ((ord($hash[$offset]) & 0x7F) << 24)
        | (ord($hash[$offset + 1]) << 16)
        | (ord($hash[$offset + 2]) << 8)
        | ord($hash[$offset + 3]);
    return str_pad((string)($code % 1000000), 6, '0', STR_PAD_LEFT);
}

function feat_totp_verify(string $secretB32, string $code): bool {
    $code = preg_replace('/\D/', '', $code);
    if (strlen($code) !== 6 || $secretB32 === '') return false;
    $counter = (int)floor(time() / 30);
    foreach ([$counter - 1, $counter, $counter + 1] as $c) {
        if (hash_equals(feat_totp_code($secretB32, $c), $code)) return true;
    }
    return false;
}

/** 恢复码校验并消耗（用一次少一次） */
function feat_totp_use_recovery(string $code): bool {
    $norm = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
    if (strlen($norm) < 10) return false;
    $j = feat_totp_admin_raw();
    $hashes = (array)($j['totp_recovery'] ?? []);
    foreach ($hashes as $i => $h) {
        if (hash_equals((string)$h, hash('sha256', $norm))) {
            unset($hashes[$i]);
            feat_totp_save(['totp_recovery' => array_values($hashes)]);
            return true;
        }
    }
    return false;
}

function feat_totp_new_recovery_codes(): array {
    $codes = [];
    $hashes = [];
    for ($i = 0; $i < 8; $i++) {
        $raw = strtoupper(substr(feat_base32_encode(random_bytes(8)), 0, 12));
        $codes[] = substr($raw, 0, 4) . '-' . substr($raw, 4, 4) . '-' . substr($raw, 8, 4);
        $hashes[] = hash('sha256', $raw);
    }
    return [$codes, $hashes];
}

/** 笔记正文增强版 HTML：阅读时长 + 目录 + 正文（标题带锚点）+ 相关推荐 */
function feat_essay_body_html(array $data, array $item, string $prefix = ''): string {
    $full = trim((string)($item['content'] ?? ''));
    if ($full === '') return '';
    $eid = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($item['id'] ?? 'x'));
    [$body, $toc] = feat_toc(md_render($full), 'es-' . $eid);
    return feat_reading_meta($full) . $toc . $body . feat_related_html($data, $item, $prefix);
}
