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
            'friendfeed_enabled' => '1', 'sent_notifications' => [],
            'notify_retries' => []];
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

/** 严格读 features.json：损坏抛错（写路径用，绝不把空数据写回清空订阅名单） */
function feat_load_strict(): array {
    $d = DsjieStorage::readJson(feat_file(), []);
    if (!is_array($d)) $d = [];
    foreach (feat_defaults() as $k => $v) {
        if (!isset($d[$k]) || gettype($d[$k]) !== gettype($v)) $d[$k] = $v;
    }
    return $d;
}

/** 锁内读-改-写 features.json；$fn 返回 [新数据|null, 业务返回值]。损坏/写失败抛错。 */
function feat_update(callable $fn) {
    return DsjieStorage::withLock(feat_file(), static function () use ($fn) {
        $d = feat_load_strict();
        $pair = $fn($d);
        if (is_array($pair) && array_key_exists(0, $pair)) {
            if (is_array($pair[0]) && !DsjieStorage::writeJson(feat_file(), $pair[0])) {
                throw new DsjieStorageException('订阅数据写入失败：features.json');
            }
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
        // 写路径严格读：文件损坏抛错停手，不把默认值写回清空（版本历史/自动备份状态）
        $d = DsjieStorage::readJson($file, $default);
        if (!is_array($d)) $d = $default;
        $pair = $fn($d);
        if (is_array($pair) && array_key_exists(0, $pair)) {
            if (is_array($pair[0]) && !DsjieStorage::writeJson($file, $pair[0])) {
                throw new DsjieStorageException('数据文件写入失败：' . basename($file));
            }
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
    $subject = '自动备份 ' . date('Y-m-d');
    $body = "附件为「" . $siteName . "」的自动备份文件。\n\n"
        . "生成时间：" . date('Y-m-d H:i') . "\n"
        . "包含：站点内容、账号、发信配置与订阅名单（不含上传图片）。\n\n"
        . "恢复：在后台「备份恢复」中选择此文件恢复。\n"
        . "备份含账号与发信配置，请妥善保管，勿转发他人。\n";
    $html = function_exists('notification_email_html')
        ? notification_email_html('自动备份', '附件为今日的自动备份文件，请妥善保管。', [
            '生成时间' => date('Y-m-d H:i'),
            '包含内容' => '站点内容、账号、发信配置与订阅名单（不含上传图片）',
            '恢复方法' => '在后台「备份恢复」中选择此文件恢复',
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
    // 订阅群发补发队列也借这个前台触发点：到期就补发一批失败者（一次只
    // 处理一条队列，认领在锁内完成，并发访客不会重复补发），不用等站长
    // 下次发内容。没队列/没到期时只多读一次小文件。
    if (is_file(feat_file())) {
        try { feat_notify_process_retries(null, 1); } catch (Throwable $e) { /* 不影响访客打开页面 */ }
    }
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
    try {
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
    } catch (Throwable $e) {
        // 版本历史文件损坏/写失败只记日志：原文件保留不清空，也不挡住内容保存
        error_log('[dsjie] version record skipped: ' . $e->getMessage());
    }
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

/** 待确认订阅的有效期（秒）：确认链接 7 天内有效，过期自动清理，名单不无限涨 */
function feat_sub_pending_ttl(): int { return 7 * 86400; }

/** 这条待确认订阅是不是已过期（以最后一次发确认信为准，没有就看创建时间；都看不出就不删） */
function feat_sub_pending_expired(array $s, int $now): bool {
    if ((string)($s['status'] ?? '') !== 'pending') return false;
    $ts = (int)($s['last_sent'] ?? 0);
    if ($ts <= 0) {
        $created = strtotime((string)($s['created_at'] ?? ''));
        $ts = $created === false ? 0 : $created;
    }
    return $ts > 0 && $now - $ts > feat_sub_pending_ttl();
}

/** 清掉过期的待确认订阅（原地改 $d），返回清掉的条数 */
function feat_sub_prune_pending(array &$d, int $now = 0): int {
    if ($now <= 0) $now = time();
    $before = count((array)($d['subscribers'] ?? []));
    $d['subscribers'] = array_values(array_filter(
        (array)($d['subscribers'] ?? []),
        static function ($s) use ($now) {
            return !is_array($s) || !feat_sub_pending_expired($s, $now);
        }
    ));
    return $before - count($d['subscribers']);
}

/**
 * 这次发送是不是「结果不确定」：正文已经交给 SMTP 服务器（DATA 阶段
 * 服务器回了 354 让发正文），但没等到最终确认回应（超时/断线）。
 * 这种情况下邮件可能已经送达：不能回滚令牌（已送达邮件里的链接会
 * 失效），也不能自动重发（可能收到两封）。服务器明确回 4xx/5xx 拒收、
 * 或还没走到 DATA 阶段就失败的，都是确定没发出去，照常回滚/补发。
 */
function feat_mail_delivery_uncertain(array $diag): bool {
    return (string)($diag['stage'] ?? '') === 'data'
        && (int)($diag['code'] ?? 0) === 354;
}

/**
 * 提交订阅：先发确认邮件，点确认链接才算订阅成功（防拿别人邮箱乱订）。
 * 返回 [ok, 提示, 状态]：邮件真发出去（或已订阅/刚发过）才说「已经在路上」；
 * 确定发送失败如实告诉访客，并回滚令牌与发送时间，旧确认链接仍有效、
 * 可立即重发；结果不确定（可能已送达）不回滚，新旧确认链接都有效，
 * 提示访客先查收件箱。状态供 subscribe.php 决定要不要退还限流额度。
 * 提示不暴露邮箱是否已订阅。
 */
function feat_subscribe_result(string $email): array {
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return [false, '邮箱格式不太对，检查一下再提交。', 'invalid'];
    $generic = '如果邮箱没填错，确认邮件已经在路上了，点邮件里的链接就订阅成功。没收到就看看垃圾箱。';
    $confirmToken = feat_sub_token();
    $unsubToken = feat_sub_token();
    try {
        $action = feat_update(static function (array $d) use ($email, $confirmToken, $unsubToken) {
            feat_sub_prune_pending($d);
            foreach ($d['subscribers'] as $i => $s) {
                if (strtolower((string)($s['email'] ?? '')) !== $email) continue;
                if (($s['status'] ?? '') === 'confirmed') return [null, ['done', null]];
                if (time() - (int)($s['last_sent'] ?? 0) < 600) return [null, ['wait', null]];
                $prev = $s;
                $d['subscribers'][$i]['status'] = 'pending';
                // 旧确认令牌留作备用（confirm_hash_prev）：上一封确认邮件
                // 若其实已送达，它的链接点了也要能确认，不被这次重发顶掉。
                $d['subscribers'][$i]['confirm_hash_prev'] = (string)($s['confirm_hash'] ?? '');
                $d['subscribers'][$i]['confirm_hash'] = hash('sha256', $confirmToken);
                $d['subscribers'][$i]['unsub_hash'] = hash('sha256', $unsubToken);
                $d['subscribers'][$i]['unsub_hash_prev'] = '';
                $d['subscribers'][$i]['last_sent'] = time();
                return [$d, ['send', $prev]];
            }
            $d['subscribers'][] = [
                'email' => $email, 'status' => 'pending',
                'confirm_hash' => hash('sha256', $confirmToken),
                'confirm_hash_prev' => '',
                'unsub_hash' => hash('sha256', $unsubToken),
                'unsub_hash_prev' => '',
                'created_at' => date('Y-m-d H:i'), 'last_sent' => time(),
            ];
            return [$d, ['send', null]];
        });
    } catch (Throwable $e) {
        error_log('[dsjie] subscribe storage failed: ' . $e->getMessage());
        return [false, '订阅暂时没成功：站点数据出了点问题，请稍后再试，或联系站长。', 'storage'];
    }
    [$act, $prevRow] = $action;
    if ($act !== 'send') return [true, $generic, $act];
    $siteName = trim((string)(load_data()['site']['name'] ?? '我的主页'));
    $link = feat_abs_url('subscribe.php?action=confirm&email=' . rawurlencode($email) . '&token=' . $confirmToken);
    $body = "您正在订阅「" . $siteName . "」的更新提醒。\n\n"
        . "请点击以下链接确认订阅，确认后有新内容时将通过邮件通知您：\n" . $link . "\n\n"
        . "如非本人操作，请忽略此邮件。\n" . feat_mail_private_hint();
    $html = function_exists('notification_email_html')
        ? notification_email_html('确认订阅', '请点击以下链接确认订阅。确认后，有新内容时将通过邮件通知您。如非本人操作，请忽略此邮件。', [
            '确认链接' => $link,
        ]) : '';
    $sent = false;
    $diag = [];
    try {
        [$sent, $diag] = send_notification_email_result($email, '确认订阅', $body, $html);
    } catch (Throwable $e) {
        error_log('[dsjie] subscribe mail failed: ' . $e->getMessage());
    }
    if ($sent) return [true, $generic, 'sent'];
    if (feat_mail_delivery_uncertain($diag)) {
        // 可能已送达：不回滚，这封邮件里的确认链接保持有效；也不说失败
        // 催重发（重发会轮换令牌）。ok=true 是为了不退限流、不触发重试，
        // 文案如实说明不确定。
        return [true, '确认邮件可能已经发出去了，只是没等到服务器的确认回应。先看看收件箱和垃圾箱，'
            . '收到就点邮件里的链接确认订阅；过一会儿还没收到，再重新提交一次。', 'uncertain'];
    }
    // 确定发送失败才回滚：恢复旧令牌/旧发送时间（新邮箱则删掉这条 pending），
    // 旧确认链接继续有效，访客可以立即重新提交，不被 10 分钟锁住。
    try {
        feat_update(static function (array $d) use ($email, $confirmToken, $prevRow) {
            foreach ($d['subscribers'] as $i => $s) {
                if (strtolower((string)($s['email'] ?? '')) !== $email) continue;
                if (!hash_equals((string)($s['confirm_hash'] ?? ''), hash('sha256', $confirmToken))) {
                    return [null, null]; // 期间已被更新的提交接管，不动它
                }
                if (is_array($prevRow)) $d['subscribers'][$i] = $prevRow;
                else array_splice($d['subscribers'], $i, 1);
                return [$d, null];
            }
            return [null, null];
        });
    } catch (Throwable $e) {
        error_log('[dsjie] subscribe rollback failed: ' . $e->getMessage());
    }
    return [false, '确认邮件没发出去，订阅还没成功。可能是站长的发信设置有问题，请稍后再试一次，或联系站长。', 'failed'];
}

function feat_subscribe(string $email): string {
    return feat_subscribe_result($email)[1];
}

function feat_subscribe_confirm(string $email, string $token): bool {
    $email = strtolower(trim($email));
    return (bool)feat_update(static function (array $d) use ($email, $token) {
        foreach ($d['subscribers'] as $i => $s) {
            if (strtolower((string)($s['email'] ?? '')) !== $email) continue;
            if (feat_sub_pending_expired($s, time())) {
                // 确认链接已过期：清掉这条，访客重新提交即可
                array_splice($d['subscribers'], $i, 1);
                return [$d, false];
            }
            // 当前令牌和上一枚备用令牌都认：重发确认邮件不作废已送达的旧链接
            $tokenHash = hash('sha256', $token);
            if (!hash_equals((string)($s['confirm_hash'] ?? ''), $tokenHash)
                && !hash_equals((string)($s['confirm_hash_prev'] ?? ''), $tokenHash)) return [null, false];
            $d['subscribers'][$i]['status'] = 'confirmed';
            $d['subscribers'][$i]['confirmed_at'] = date('Y-m-d H:i');
            $d['subscribers'][$i]['confirm_hash'] = '';
            $d['subscribers'][$i]['confirm_hash_prev'] = '';
            return [$d, true];
        }
        return [null, false];
    });
}

/**
 * 申请退订：填邮箱后发一封带退订链接的邮件，点了才真退（防别人拿邮箱乱退）。
 * 提示统一不暴露邮箱是否已订阅；邮件只发给已确认订阅的邮箱。
 * 退订令牌轮换新的一枚，旧令牌留作备用：上一封邮件若其实已送达，
 * 它里面的退订链接点了仍有效。返回 [ok, 提示, 状态]，口径同订阅。
 */
function feat_subscribe_request_unsubscribe_result(string $email): array {
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return [false, '邮箱格式不太对，检查一下再提交。', 'invalid'];
    $generic = '如果这个邮箱订阅过，退订邮件已经在路上了，点邮件里的链接就退订成功。没收到就看看垃圾箱。';
    $unsubToken = feat_sub_token();
    try {
        $action = feat_update(static function (array $d) use ($email, $unsubToken) {
            foreach ($d['subscribers'] as $i => $s) {
                if (strtolower((string)($s['email'] ?? '')) !== $email) continue;
                if (($s['status'] ?? '') !== 'confirmed') return [null, ['done', null]];
                if (time() - (int)($s['last_unsub_sent'] ?? 0) < 600) return [null, ['wait', null]];
                $prev = $s;
                $d['subscribers'][$i]['unsub_hash_prev'] = (string)($s['unsub_hash'] ?? '');
                $d['subscribers'][$i]['unsub_hash'] = hash('sha256', $unsubToken);
                $d['subscribers'][$i]['last_unsub_sent'] = time();
                return [$d, ['send', $prev]];
            }
            return [null, ['done', null]];
        });
    } catch (Throwable $e) {
        error_log('[dsjie] unsubscribe storage failed: ' . $e->getMessage());
        return [false, '退订暂时没成功：站点数据出了点问题，请稍后再试，或联系站长。', 'storage'];
    }
    [$act, $prevRow] = $action;
    if ($act !== 'send') return [true, $generic, $act];
    $siteName = trim((string)(load_data()['site']['name'] ?? '我的主页'));
    $link = feat_abs_url('subscribe.php?action=unsubscribe&email=' . rawurlencode($email) . '&token=' . $unsubToken);
    $body = "您正在退订「" . $siteName . "」的更新提醒。\n\n"
        . "请点击以下链接确认退订，退订后将不再收到更新提醒邮件：\n" . $link . "\n\n"
        . "如非本人操作，请忽略此邮件，订阅不会取消。\n" . feat_mail_private_hint();
    $html = function_exists('notification_email_html')
        ? notification_email_html('确认退订', '请点击以下链接确认退订。退订后将不再收到更新提醒邮件。如非本人操作，请忽略此邮件。', [
            '退订链接' => $link,
        ]) : '';
    $sent = false;
    $diag = [];
    try {
        [$sent, $diag] = send_notification_email_result($email, '确认退订', $body, $html);
    } catch (Throwable $e) {
        error_log('[dsjie] unsubscribe mail failed: ' . $e->getMessage());
    }
    if ($sent) return [true, $generic, 'sent'];
    if (feat_mail_delivery_uncertain($diag)) {
        // 可能已送达：不回滚，这封退订邮件里的链接保持有效（旧链接也
        // 仍有效），文案如实说明不确定，不催重发。
        return [true, '退订邮件可能已经发出去了，只是没等到服务器的确认回应。先看看收件箱和垃圾箱，'
            . '收到就点邮件里的链接退订；过一会儿还没收到，再重新提交一次。', 'uncertain'];
    }
    // 确定发送失败才回滚旧退订令牌：旧提醒邮件里的退订链接继续有效，可立即重发
    try {
        feat_update(static function (array $d) use ($email, $unsubToken, $prevRow) {
            foreach ($d['subscribers'] as $i => $s) {
                if (strtolower((string)($s['email'] ?? '')) !== $email) continue;
                if (!hash_equals((string)($s['unsub_hash'] ?? ''), hash('sha256', $unsubToken))) {
                    return [null, null];
                }
                if (is_array($prevRow)) $d['subscribers'][$i] = $prevRow;
                return [$d, null];
            }
            return [null, null];
        });
    } catch (Throwable $e) {
        error_log('[dsjie] unsubscribe rollback failed: ' . $e->getMessage());
    }
    return [false, '退订邮件没发出去，退订还没成功。可能是站长的发信设置有问题，请稍后再试一次，或点任意一封提醒邮件里的退订链接。', 'failed'];
}

function feat_subscribe_request_unsubscribe(string $email): string {
    return feat_subscribe_request_unsubscribe_result($email)[1];
}

function feat_subscribe_unsubscribe(string $email, string $token): bool {
    $email = strtolower(trim($email));
    return (bool)feat_update(static function (array $d) use ($email, $token) {
        foreach ($d['subscribers'] as $i => $s) {
            if (strtolower((string)($s['email'] ?? '')) !== $email) continue;
            // 当前令牌和上一枚备用令牌都认（已送达的旧邮件链接不失效）
            $tokenHash = hash('sha256', $token);
            if (!hash_equals((string)($s['unsub_hash'] ?? ''), $tokenHash)
                && !hash_equals((string)($s['unsub_hash_prev'] ?? ''), $tokenHash)) return [null, false];
            $d['subscribers'][$i]['status'] = 'unsubscribed';
            $d['subscribers'][$i]['unsub_hash_prev'] = '';
            return [$d, true];
        }
        return [null, false];
    });
}

/** 主机名是不是内网/本机地址（邮件里的链接在外网打不开的那种） */
function feat_mail_host_is_private(string $host): bool {
    $host = strtolower(trim($host, " \t[]"));
    if ($host === '') return true;
    if ($host === 'localhost' || $host === '::1') return true;
    foreach (['.local', '.lan', '.internal', '.home', '.intranet'] as $suffix) {
        if (substr($host, -strlen($suffix)) === $suffix) return true;
    }
    if (strpos($host, '.') === false) return true; // 没有点的多半是内网机器名
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        // 私有/保留网段（192.168/10/172.16-31/127/169.254 等）都算内网
        return filter_var($host, FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }
    return false;
}

/** 邮件里用的站点地址是不是内网地址 */
function feat_mail_base_is_private(): bool {
    $base = feat_base_url();
    if ($base === '') return true;
    return feat_mail_host_is_private((string)(parse_url($base, PHP_URL_HOST) ?? ''));
}

/** 内网地址发信时的提示句（拼进邮件正文；公网地址返回空串） */
function feat_mail_private_hint(): string {
    if (!feat_mail_base_is_private()) return '';
    return "\n提示：本站使用内网地址（" . feat_base_url()
        . "），以上链接在外网可能无法打开。请在后台「站点设置」填写正式站点地址。\n";
}

/** 摘要纯文本化：去 Markdown 记号/代码围栏/HTML 标签，只留可读文字 */
function feat_mail_plain_text(string $raw): string {
    // 代码块整段去掉（代码进摘要没法读），围栏记号也不留
    $raw = (string)preg_replace('/^```[^\n]*\n.*?^```[ \t]*$/ms', ' ', $raw);
    $raw = (string)preg_replace('/^~~~[^\n]*\n.*?^~~~[ \t]*$/ms', ' ', $raw);
    $raw = str_replace(['```', '~~~'], ' ', $raw);
    // 图片去掉，链接只留文字
    $raw = (string)preg_replace('/!\[[^\]]*\]\([^)]*\)/', ' ', $raw);
    $raw = (string)preg_replace('/\[([^\]]+)\]\([^)]*\)/', '$1', $raw);
    $raw = (string)preg_replace('/\[([^\]]+)\]\[[^\]]*\]/', '$1', $raw);
    // 行首记号：标题 / 引用 / 列表 / 任务框
    $raw = (string)preg_replace('/^#{1,6}[ \t]+/m', '', $raw);
    $raw = (string)preg_replace('/^>[ \t]?/m', '', $raw);
    $raw = (string)preg_replace('/^[ \t]*[-*+][ \t]+\[[ xX]\][ \t]*/m', '', $raw);
    $raw = (string)preg_replace('/^[ \t]*[-*+][ \t]+/m', '', $raw);
    $raw = (string)preg_replace('/^[ \t]*\d+[.)][ \t]+/m', '', $raw);
    // 分隔线、表格分隔行整行去掉，表格竖线换空格
    $raw = (string)preg_replace('/^[ \t]*([-*_])(?:[ \t]*\1){2,}[ \t]*$/m', ' ', $raw);
    $raw = (string)preg_replace('/^[ \t]*\|?[ \t:|-]+[ \t]*$/m', ' ', $raw);
    $raw = str_replace('|', ' ', $raw);
    // 行内记号：粗体/斜体/删除线/行内代码，文字保留
    $raw = (string)preg_replace('/(\*\*|__)(.+?)\1/s', '$2', $raw);
    $raw = (string)preg_replace('/~~(.+?)~~/s', '$1', $raw);
    $raw = (string)preg_replace('/(?<![\w*])\*([^*\n]+)\*(?![\w*])/u', '$1', $raw);
    $raw = (string)preg_replace('/`([^`\n]+)`/', '$1', $raw);
    $raw = str_replace(['**', '__', '~~', '`'], '', $raw);
    $raw = strip_tags($raw);
    $raw = html_entity_decode($raw, ENT_QUOTES, 'UTF-8');
    return trim((string)preg_replace('/\s+/u', ' ', $raw));
}

/** 订阅邮件摘要：优先手填摘要，没有就从正文截一段纯文本（去 Markdown 记号） */
function feat_mail_summary(array $item, int $max = 160): string {
    $text = '';
    foreach (['excerpt', 'text', 'desc', 'content'] as $key) {
        $text = feat_mail_plain_text((string)($item[$key] ?? ''));
        if ($text !== '') break;
    }
    if (mb_strlen($text, 'UTF-8') > $max) {
        $text = rtrim(mb_substr($text, 0, $max, 'UTF-8')) . '…';
    }
    return $text;
}

/**
 * 封面候选图是不是不适合进邮件：小徽章/状态图、SVG/WebP（很多邮箱客户端裂图）、
 * 明确标了小尺寸的图、内网地址的图。$cand = [url, alt, w, h]（w/h 0=未知）。
 */
function feat_mail_cover_reject(array $cand): bool {
    $url = trim((string)($cand['url'] ?? ''));
    if ($url === '' || preg_match('/[\x00-\x20\'"<>\\\\]/', $url)) return true;
    if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $url) && !preg_match('#^https?://#i', $url)) return true; // data: 等
    $path = strtolower((string)(parse_url($url, PHP_URL_PATH) ?? $url));
    if (preg_match('/\.(svg|webp|ico|bmp|tiff?)$/', $path)) return true;
    $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?? ''));
    if ($host !== '' && feat_mail_host_is_private($host)) return true;
    // 徽章/状态图：shields、codecov 这类，或地址/说明里带 badge 字样
    $hay = $host . $path . ' ' . strtolower((string)($cand['alt'] ?? ''));
    foreach (['shields.io', 'badge', 'codecov', 'travis', 'circleci', 'appveyor',
              'gitter', '徽章', '状态图'] as $word) {
        if (strpos($hay, $word) !== false) return true;
    }
    // 明确的小尺寸：HTML 属性、地址参数（?w=100）或文件名里的 100x20
    $w = (int)($cand['w'] ?? 0);
    $h = (int)($cand['h'] ?? 0);
    if ($w > 0 && $w < 320) return true;
    if ($h > 0 && $h < 90) return true;
    $query = (string)(parse_url($url, PHP_URL_QUERY) ?? '');
    if (preg_match('/(?:^|[?&])(?:w|width)=(\d{1,4})(?:&|$)/', '?' . $query, $m)
        && (int)$m[1] < 320) return true;
    if (preg_match('/[-_](\d{2,4})x(\d{2,4})(?=[-_.]|$)/', basename($path), $m)
        && (int)$m[1] < 320) return true;
    // 本地图读真实尺寸：太小不做封面（放大必糊）
    $local = feat_mail_local_image_size($url);
    if ($local !== null && $local[0] < 320) return true;
    return false;
}

/** 本地相对路径图片的真实尺寸 [宽, 高]；不是本地文件/读不出返回 null */
function feat_mail_local_image_size(string $url): ?array {
    if (preg_match('#^https?://#i', $url) || strpos($url, '//') === 0) return null;
    $path = ltrim((string)(parse_url($url, PHP_URL_PATH) ?? ''), '/');
    if ($path === '' || strpos($path, '..') !== false) return null;
    $file = dirname(__DIR__) . '/' . $path;
    if (!is_file($file)) return null;
    $size = @getimagesize($file);
    return $size ? [(int)$size[0], (int)$size[1]] : null;
}

/** 封面比例是不是太极端（竖长图顶走正文、横条图没法看）；尺寸未知不拦 */
function feat_mail_cover_bad_aspect(array $cand): bool {
    $w = (int)($cand['w'] ?? 0);
    $h = (int)($cand['h'] ?? 0);
    if ($w <= 0 || $h <= 0) {
        $local = feat_mail_local_image_size((string)($cand['url'] ?? ''));
        if ($local === null) return false;
        [$w, $h] = $local;
    }
    return $h > $w * 2.2 || $w > $h * 4;
}

/**
 * 订阅邮件封面图（绝对 URL）：封面字段优先，其次正文里的图按顺序挑。
 * 跳过小徽章/SVG/WebP/小图/内网图；比例太极端的先跳过，实在没别的再用它
 * （邮件 HTML 里有高度上限兜底）。找不到返回空串，邮件就不放图，不留空框。
 */
function feat_mail_cover_url(array $item): string {
    $cands = [];
    foreach (['cover', 'img', 'pic', 'image'] as $key) {
        $v = trim((string)($item[$key] ?? ''));
        if ($v !== '') $cands[] = ['url' => $v, 'alt' => '', 'w' => 0, 'h' => 0];
    }
    $raw = (string)($item['content'] ?? $item['text'] ?? '');
    if (preg_match_all('/!\[([^\]]*)\]\(\s*([^)\s]+)/', $raw, $mm, PREG_SET_ORDER)) {
        foreach ($mm as $m) $cands[] = ['url' => trim($m[2]), 'alt' => trim($m[1]), 'w' => 0, 'h' => 0];
    }
    if (preg_match_all('/<img\b[^>]*>/i', $raw, $mm)) {
        foreach ($mm[0] as $tag) {
            if (!preg_match('/\bsrc=["\']([^"\']+)["\']/i', $tag, $sm)) continue;
            $alt = preg_match('/\balt=["\']([^"\']*)["\']/i', $tag, $am) ? $am[1] : '';
            $w = preg_match('/\bwidth=["\']?(\d+)/i', $tag, $wm) ? (int)$wm[1] : 0;
            $h = preg_match('/\bheight=["\']?(\d+)/i', $tag, $hm) ? (int)$hm[1] : 0;
            $cands[] = ['url' => trim($sm[1]), 'alt' => $alt, 'w' => $w, 'h' => $h];
        }
    }
    $fallback = '';
    foreach ($cands as $cand) {
        if (feat_mail_cover_reject($cand)) continue;
        $url = trim((string)$cand['url']);
        if (preg_match('#^https?://#i', $url)) {
            $abs = $url;
        } elseif (strpos($url, '//') === 0) {
            $abs = 'https:' . $url;
        } else {
            $base = feat_base_url();
            // 拼不出绝对地址、或拼出来是内网地址：外网邮箱加载不了，不放图
            if ($base === '' || feat_mail_base_is_private()) continue;
            $abs = $base . '/' . ltrim($url, '/');
        }
        if (!feat_mail_cover_bad_aspect($cand)) return $abs;
        if ($fallback === '') $fallback = $abs;
    }
    return $fallback;
}

/** 订阅提醒 HTML 邮件：封面图（有才放）+ 标题 + 摘要 + 打开按钮 + 退订 */
function feat_subscribe_email_html(string $siteName, string $label, string $title, string $summary, string $coverUrl, string $url, string $unsub): string {
    $coverHtml = $coverUrl !== ''
        ? '<tr><td style="padding:0"><a href="' . e($url) . '"><img src="' . e($coverUrl) . '" alt="' . e($title) . '" width="600" style="display:block;width:100%;max-width:600px;height:auto;max-height:360px;object-fit:cover;border:0"></a></td></tr>'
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
        . '<p style="margin:22px 0 0"><a href="' . e($url) . '" style="display:inline-block;padding:11px 26px;background:#111827;color:#fff;border-radius:999px;text-decoration:none;font-size:14px;font-weight:600">查看内容</a></p>'
        . '</td></tr>'
        . '<tr><td style="padding:14px 24px;border-top:1px solid #eee;color:#999;font-size:11px;line-height:1.7">您收到此邮件，是因为您订阅了「' . e($siteName) . '」的更新提醒。'
        . '<a href="' . e($unsub) . '" style="color:#999">退订</a> · 此邮件由系统自动发送，请勿直接回复。</td></tr>'
        . '</table></body></html>';
}

/**
 * 给一批订阅者发同一条内容的更新提醒（首发与补发共用）。
 * 退订链接每封都带（令牌按批轮换，一批一次写盘）：
 * - 确定发送失败的人回滚旧令牌，旧邮件里的退订链接继续有效；
 * - 结果不确定（可能已送达）的人保留新令牌、旧令牌留作备用，
 *   这封和旧邮件里的退订链接都有效，且不进补发名单（防重复收到）。
 * 返回汇报：[total, sent(含不确定), failed, uncertain,
 *            failed_emails(最多 20), failed_all(全部失败邮箱), private_base]
 */
function feat_notify_send_to(string $type, array $item, array $recipients): array {
    $report = ['total' => count($recipients), 'sent' => 0, 'failed' => 0,
               'uncertain' => 0, 'failed_emails' => [], 'failed_all' => [],
               'private_base' => feat_mail_base_is_private()];
    if (!$recipients) return $report;
    if ($report['total'] > 50) @set_time_limit(600); // 人多时别被 PHP 时限中途掐断

    $id = (string)($item['id'] ?? '');
    $siteName = trim((string)(load_data()['site']['name'] ?? '我的主页'));
    $title = trim((string)($item['title'] ?? '新内容'));
    $label = $type === 'essays' ? '新笔记' : '新动态';
    $url = $type === 'essays'
        ? feat_abs_url('item.php?type=essays&id=' . rawurlencode($id))
        : feat_abs_url('index.php#updates');
    $excerpt = feat_mail_summary($item);
    $coverUrl = feat_mail_cover_url($item);
    $hint = feat_mail_private_hint();

    foreach (array_chunk($recipients, 50) as $batchIdx => $batch) {
        if ($batchIdx > 0) usleep(300000); // 批间停 0.3 秒，给 SMTP 喘口气
        // 退订令牌只存哈希，邮件里需要原文链接：整批令牌一次轮换、一次写盘
        $tokens = [];
        foreach ($batch as $email) $tokens[$email] = feat_sub_token();
        // 记住轮换前的旧令牌（当前+备用）：失败/不确定时按结果恢复或保留
        $prevTokens = feat_update(static function (array $d) use ($tokens) {
            $prev = [];
            foreach ($d['subscribers'] as $i => $row) {
                $email = strtolower(trim((string)($row['email'] ?? '')));
                if (isset($tokens[$email])) {
                    $prev[$email] = [(string)($row['unsub_hash'] ?? ''),
                                     (string)($row['unsub_hash_prev'] ?? '')];
                    $d['subscribers'][$i]['unsub_hash'] = hash('sha256', $tokens[$email]);
                    $d['subscribers'][$i]['unsub_hash_prev'] = '';
                }
            }
            return [$d, $prev];
        });
        $batchFailed = [];
        $batchUncertain = [];
        foreach ($batch as $email) {
            $unsub = feat_abs_url('subscribe.php?action=unsubscribe&email=' . rawurlencode($email) . '&token=' . $tokens[$email]);
            $body = "「" . $siteName . "」发布了" . $label . "：《" . $title . "》\n\n"
                . ($excerpt !== '' ? $excerpt . "\n\n" : '')
                . "查看内容：" . $url . "\n"
                . $hint
                . "\n退订：" . $unsub . "\n";
            $html = feat_subscribe_email_html($siteName, $label, $title,
                $excerpt !== '' ? $excerpt : '本站发布了新内容，请点击下方链接查看。', $coverUrl, $url, $unsub);
            $ok = false;
            $diag = [];
            try {
                [$ok, $diag] = send_notification_email_result($email, $label . '：《' . $title . '》', $body, $html);
            } catch (Throwable $e) { /* 单封失败不影响其他人，下面统一汇报 */ }
            if ($ok) {
                $report['sent']++;
            } elseif (feat_mail_delivery_uncertain($diag)) {
                // 可能已送达：算已发（不补发防重复），令牌不回滚
                $report['sent']++;
                $report['uncertain']++;
                $batchUncertain[] = $email;
            } else {
                $report['failed']++;
                $batchFailed[] = $email;
                $report['failed_all'][] = $email;
                if (count($report['failed_emails']) < 20) $report['failed_emails'][] = $email;
            }
        }
        if ($batchFailed || $batchUncertain) {
            try {
                feat_update(static function (array $d) use ($batchFailed, $batchUncertain, $tokens, $prevTokens) {
                    foreach ($d['subscribers'] as $i => $row) {
                        $email = strtolower(trim((string)($row['email'] ?? '')));
                        $isFailed = in_array($email, $batchFailed, true);
                        if (!$isFailed && !in_array($email, $batchUncertain, true)) continue;
                        // 只动仍是本批令牌的（期间没被别的流程轮换过）
                        if (!hash_equals((string)($row['unsub_hash'] ?? ''), hash('sha256', $tokens[$email]))) continue;
                        if ($isFailed) {
                            // 确定没发出去：恢复旧令牌，旧邮件退订链接继续有效
                            $d['subscribers'][$i]['unsub_hash'] = (string)($prevTokens[$email][0] ?? '');
                            $d['subscribers'][$i]['unsub_hash_prev'] = (string)($prevTokens[$email][1] ?? '');
                        } else {
                            // 可能已送达：新令牌保留，旧令牌作备用，两边链接都有效
                            $d['subscribers'][$i]['unsub_hash_prev'] = (string)($prevTokens[$email][0] ?? '');
                        }
                    }
                    return [$d, null];
                });
            } catch (Throwable $e) {
                error_log('[dsjie] notify token rollback failed: ' . $e->getMessage());
            }
        }
    }
    return $report;
}

/** 群发/补发结果汇报给站长（失败名单 + 不确定 + 内网地址提醒；SMTP 本身坏了这封也发不出，error_log 兜底） */
function feat_notify_report_owner(string $type, array $item, array $report, bool $willRetry): void {
    $label = $type === 'essays' ? '新笔记' : '新动态';
    $title = trim((string)($item['title'] ?? '新内容'));
    error_log('[dsjie] 订阅群发汇报 ' . $label . '《' . $title . '》：共 ' . (int)$report['total']
        . ' 人，成功 ' . (int)$report['sent'] . '，失败 ' . (int)$report['failed']
        . ((int)($report['uncertain'] ?? 0) > 0 ? '，结果不确定 ' . (int)$report['uncertain'] : '')
        . ($willRetry ? '，失败者已排队自动补发' : '')
        . (!empty($report['private_base']) ? '；站点地址是内网地址，邮件链接外网可能打不开' : ''));
    $owner = function_exists('identity_config')
        ? trim((string)(identity_config()['mail_notify_to'] ?? '')) : '';
    if ($owner === '' || !filter_var($owner, FILTER_VALIDATE_EMAIL)) return;
    $lines = ['订阅通知发送报告', '',
        '内容：' . $label . '《' . $title . '》',
        '共 ' . (int)$report['total'] . ' 人，发送成功 ' . (int)$report['sent']
            . ' 封，失败 ' . (int)$report['failed'] . ' 封。'];
    if ((int)($report['uncertain'] ?? 0) > 0) {
        $lines[] = '其中 ' . (int)$report['uncertain'] . ' 封结果不确定，可能已送达。为避免重复发送，不再补发。';
    }
    if (!empty($report['failed_emails'])) {
        $lines[] = '失败的邮箱（最多列 20 个）：' . implode('、', $report['failed_emails']);
        $lines[] = $willRetry
            ? '系统将自动补发失败的邮件（最多 3 次）。请检查发信设置。'
            : '自动补发已结束，仍未成功。如需再次发送，请联系这些订阅者。';
    }
    if (!empty($report['private_base'])) {
        $lines[] = '注意：本站使用内网地址（' . feat_base_url()
            . '），邮件链接在外网无法打开。请在后台「站点设置」填写正式站点地址。';
    }
    try {
        send_notification_email($owner, '订阅通知发送报告：《' . $title . '》',
            implode("\n", $lines) . "\n");
    } catch (Throwable $e) { /* 汇报失败已记 error_log */ }
}

/** 把群发失败者排进补发队列（同一条内容只留一条队列，邮箱合并去重） */
function feat_notify_queue_retries(string $type, string $id, array $failedEmails, int $attempts = 0): void {
    $failedEmails = array_values(array_unique(array_filter(array_map(
        static function ($e) { return strtolower(trim((string)$e)); }, $failedEmails))));
    if (!$failedEmails) return;
    $key = $type . ':' . $id;
    // 补发间隔逐渐拉长：10 分钟 → 1 小时 → 6 小时
    $delays = [600, 3600, 21600];
    $nextTry = time() + $delays[min($attempts, count($delays) - 1)];
    try {
        feat_update(static function (array $d) use ($key, $type, $id, $failedEmails, $attempts, $nextTry) {
            $queue = array_values((array)($d['notify_retries'] ?? []));
            foreach ($queue as $i => $entry) {
                if (!is_array($entry) || (string)($entry['key'] ?? '') !== $key) continue;
                $queue[$i]['emails'] = array_values(array_unique(array_merge(
                    (array)($entry['emails'] ?? []), $failedEmails)));
                $queue[$i]['attempts'] = max((int)($entry['attempts'] ?? 0), $attempts);
                $queue[$i]['next_try'] = min((int)($entry['next_try'] ?? $nextTry), $nextTry);
                $d['notify_retries'] = $queue;
                return [$d, null];
            }
            $queue[] = ['key' => $key, 'type' => $type, 'id' => $id,
                        'emails' => $failedEmails, 'attempts' => $attempts,
                        'next_try' => $nextTry];
            // 队列封顶防无限涨：只留最近 50 条内容的补发
            $d['notify_retries'] = array_slice($queue, -50);
            return [$d, null];
        });
    } catch (Throwable $e) {
        error_log('[dsjie] notify retry queue failed: ' . $e->getMessage());
    }
}

/**
 * 处理到期的补发队列：只给当时失败的人补发，已收到的人不重复。
 * $forceKey 指定时无视到期时间立即补发那一条（站长重新保存同一条内容时）；
 * $excludeKey 跳过某条（首发前先处理别人的队列，不动自己的）。
 * 认领在锁内把队列条目摘下，并发触发只会有一边真正补发；补发仍失败且
 * 没试满 3 次的重新排队（间隔拉长），试满的汇报站长后放弃。
 * 内容已被删/改回草稿/改成定时未到的，直接丢弃队列不再补发；
 * 期间已退订的人也不再补发。返回最后一条处理结果的汇报（没处理返回 null）。
 */
function feat_notify_process_retries(?string $forceKey = null, int $maxEntries = 1, ?string $excludeKey = null): ?array {
    // 无锁预检：没有到期/指定队列就直接返回，前台每次访问不白加锁读文件；
    // 真正认领时锁内会再核对一遍，并发下不会重复补发。
    $hasCandidate = false;
    foreach ((array)(feat_load()['notify_retries'] ?? []) as $row) {
        if (!is_array($row)) continue;
        $rowKey = (string)($row['key'] ?? '');
        if ($excludeKey !== null && $rowKey === $excludeKey) continue;
        if ($forceKey !== null ? $rowKey === $forceKey
            : (int)($row['next_try'] ?? 0) <= time()) { $hasCandidate = true; break; }
    }
    if (!$hasCandidate) return null;
    $lastReport = null;
    for ($n = 0; $n < max(1, $maxEntries); $n++) {
        $entry = feat_update(static function (array $d) use ($forceKey, $excludeKey) {
            $queue = array_values((array)($d['notify_retries'] ?? []));
            foreach ($queue as $i => $row) {
                if (!is_array($row)) continue;
                $rowKey = (string)($row['key'] ?? '');
                if ($excludeKey !== null && $rowKey === $excludeKey) continue;
                if ($forceKey !== null ? $rowKey !== $forceKey
                    : (int)($row['next_try'] ?? 0) > time()) continue;
                array_splice($queue, $i, 1);
                $d['notify_retries'] = $queue;
                return [$d, $row];
            }
            return [null, null];
        });
        if (!is_array($entry)) break;
        $type = (string)($entry['type'] ?? '');
        $id = (string)($entry['id'] ?? '');
        if (!in_array($type, ['essays', 'updates'], true) || $id === '') continue;
        $item = null;
        foreach ((array)(load_data()[$type] ?? []) as $row) {
            if (is_array($row) && (string)($row['id'] ?? '') === $id) { $item = $row; break; }
        }
        if ($item === null || (string)($item['status'] ?? 'published') === 'draft') continue;
        $publishAt = trim((string)($item['publish_at'] ?? ''));
        if ($publishAt !== '' && strtotime($publishAt) !== false && strtotime($publishAt) > time()) continue;
        // 只补发仍在订阅的人
        $confirmed = [];
        foreach ((array)feat_load()['subscribers'] as $s) {
            if (($s['status'] ?? '') === 'confirmed') {
                $confirmed[strtolower(trim((string)($s['email'] ?? '')))] = true;
            }
        }
        $recipients = [];
        foreach ((array)($entry['emails'] ?? []) as $email) {
            $email = strtolower(trim((string)$email));
            if ($email !== '' && isset($confirmed[$email])) $recipients[] = $email;
        }
        $recipients = array_values(array_unique($recipients));
        if (!$recipients) continue;
        $report = feat_notify_send_to($type, $item, $recipients);
        $lastReport = $report;
        $attempts = (int)($entry['attempts'] ?? 0) + 1;
        $willRetry = $report['failed'] > 0 && $attempts < 3;
        if ($willRetry) {
            feat_notify_queue_retries($type, $id, $report['failed_all'], $attempts);
        }
        // 还会继续补发的只记日志，不每轮都给站长发汇报邮件；试满/不确定才汇报
        if (($report['failed'] > 0 && !$willRetry) || $report['uncertain'] > 0) {
            feat_notify_report_owner($type, $item, $report, $willRetry);
        } elseif ($report['failed'] > 0) {
            error_log('[dsjie] 订阅补发仍失败 ' . $type . ':' . $id . ' 第 ' . $attempts
                . ' 次，失败 ' . $report['failed'] . ' 人，已重新排队');
        }
    }
    return $lastReport;
}

/**
 * 新笔记/新动态发布后通知订阅者。同一条内容只首发一次（sent_notifications
 * 防重复）；首发失败的人进补发队列自动补发（前台访问/下次发布/重新保存
 * 同一条内容时触发，最多再试 3 次），已收到的人不重复收到。
 * 订阅者再多也全发：按 50 人一批分批发送（批间稍停，避免 SMTP 被限流），
 * 不再只发前 200 人。退订链接每封都带（令牌按批轮换，一批一次写盘）。
 * 返回汇报：[total, sent, failed, uncertain, failed_emails(最多列 20 个),
 *            failed_all, private_base]；有失败/不确定/内网地址时汇报站长。
 */
function feat_notify_subscribers(string $type, array $item): array {
    $report = ['total' => 0, 'sent' => 0, 'failed' => 0, 'uncertain' => 0,
               'failed_emails' => [], 'failed_all' => [], 'private_base' => false];
    if (!in_array($type, ['essays', 'updates'], true)) return $report;
    if ((string)($item['status'] ?? 'published') === 'draft') return $report;
    $publishAt = trim((string)($item['publish_at'] ?? ''));
    if ($publishAt !== '' && strtotime($publishAt) !== false && strtotime($publishAt) > time()) return $report;
    $id = (string)($item['id'] ?? '');
    if ($id === '') return $report;
    $key = $type . ':' . $id;

    // 顺手处理一条到期的别人的补发队列（不动自己的，下面单独处理）
    try { feat_notify_process_retries(null, 1, $key); } catch (Throwable $e) { /* 补发失败不影响本次发布 */ }

    // 先认领再发送：两个请求同时保存也只发一轮；顺手清过期 pending。
    // 已认领过（或已有补发队列）的返回 null，改走补发通道。
    $recipients = feat_update(static function (array $d) use ($key) {
        feat_sub_prune_pending($d);
        $hasRetry = false;
        foreach ((array)($d['notify_retries'] ?? []) as $entry) {
            if (is_array($entry) && (string)($entry['key'] ?? '') === $key) { $hasRetry = true; break; }
        }
        if ($hasRetry || in_array($key, (array)$d['sent_notifications'], true)) return [$d, null];
        $d['sent_notifications'][] = $key;
        $d['sent_notifications'] = array_slice($d['sent_notifications'], -200);
        $list = [];
        $seen = [];
        foreach ($d['subscribers'] as $s) {
            if (($s['status'] ?? '') !== 'confirmed') continue;
            $email = strtolower(trim((string)($s['email'] ?? '')));
            if ($email === '' || isset($seen[$email])) continue;
            $seen[$email] = true;
            $list[] = $email;
        }
        return [$d, $list];
    });
    if ($recipients === null) {
        // 已首发过：重新保存同一条内容 = 立即给失败者补发一次（无视间隔）
        try {
            $retryReport = feat_notify_process_retries($key, 1);
            if (is_array($retryReport)) return $retryReport;
        } catch (Throwable $e) { /* 补发失败不影响保存 */ }
        return $report;
    }
    if (!$recipients) return $report;

    $report = feat_notify_send_to($type, $item, $recipients);
    // 确定失败的人排队自动补发（包括一封都没发出去的情况：SMTP 修好后
    // 前台有人访问就会补上，不用站长记得重新保存）；结果不确定的人不
    // 补发，避免重复收到。认领保留，已收到的人不会被重复轰炸。
    $willRetry = $report['failed'] > 0;
    if ($willRetry) feat_notify_queue_retries($type, $id, $report['failed_all'], 0);
    if ($report['failed'] > 0 || $report['uncertain'] > 0 || $report['private_base']) {
        feat_notify_report_owner($type, $item, $report, $willRetry);
    }
    return $report;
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
            . (trim((string)($row['date'] ?? '')) !== '' ? "<span>" . e(content_date_display($row['date'])) . "</span>" : '')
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
    try {
        // 锁内重读合并账号等其它键；admin.json 损坏时拒绝覆盖，不清掉账号/密钥
        return DsjieStorage::withLock(ADMIN_FILE, static function () use ($updates) {
            $j = DsjieStorage::readJson(ADMIN_FILE, []);
            if (!is_array($j)) $j = [];
            foreach ($updates as $k => $v) {
                if ($v === null) unset($j[$k]);
                else $j[$k] = $v;
            }
            return DsjieStorage::writeJson(ADMIN_FILE, $j);
        });
    } catch (Throwable $e) {
        error_log('[dsjie] totp save refused: ' . $e->getMessage());
        return false;
    }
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
            // 消耗记录写不成功就不放行，避免同一恢复码可无限重复使用
            return feat_totp_save(['totp_recovery' => array_values($hashes)]);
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
