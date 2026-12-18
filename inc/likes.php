<?php
/**
 * 轻量点赞（数据仍然存 JSON，不引数据库）
 * ------------------------------------------------------------------
 * data/likes.json     ：{"works":{"<id>":3},"essays":{...}}
 * data/like_votes.json：{"<访客指纹>":["works:<id>", ...]}
 * 防刷：一个访客对同一条内容只能点一次；同一 IP 每分钟最多 60 次调用（api.php 里限流）。
 * 访客指纹来自浏览器本地生成的随机 ID，不含任何个人信息。
 */
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath((string)$_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}
require_once __DIR__ . '/../lib.php';

function likes_types(): array {
    return ['works', 'essays', 'gallery', 'updates'];
}

function likes_file(): string {
    return dirname(DATA_FILE) . '/likes.json';
}

function like_votes_file(): string {
    return dirname(DATA_FILE) . '/like_votes.json';
}

function likes_all(): array {
    $out = [];
    if (is_file(likes_file())) {
        try {
            $raw = DsjieStorage::readJson(likes_file(), []);
        } catch (DsjieStorageException $e) {
            $raw = [];
        }
        if (is_array($raw)) $out = $raw;
    }
    foreach (likes_types() as $t) {
        if (!isset($out[$t]) || !is_array($out[$t])) $out[$t] = [];
    }
    return $out;
}

function likes_save(array $all): bool {
    return DsjieStorage::writeJson(likes_file(), $all,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/**
 * 投票去重键：客户端 IP + UA 哈希（不信任浏览器自报的访客 ID）。
 * 只轮换访客 ID 无法重复点赞；同一出口 IP 下不同浏览器/设备仍可分别点。
 * 原始 IP/UA/访客 ID 都不落盘，只存哈希。
 */
function like_voter_key(string $visitor): string {
    $ip = function_exists('sec_client_ip') ? sec_client_ip() : (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $ua = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200, 'UTF-8');
    return hash('sha256', $ip . '|' . $ua);
}

/** 某类内容的点赞数表：[id => count] */
function like_counts(string $type): array {
    $all = likes_all();
    $rows = (array)($all[$type] ?? []);
    $out = [];
    foreach ($rows as $id => $n) $out[(string)$id] = (int)$n;
    return $out;
}

function like_count(string $type, string $id): int {
    $counts = like_counts($type);
    return (int)($counts[$id] ?? 0);
}

function like_votes_load(): array {
    if (!is_file(like_votes_file())) return [];
    try {
        $raw = DsjieStorage::readJson(like_votes_file(), []);
    } catch (DsjieStorageException $e) {
        return [];
    }
    return is_array($raw) ? $raw : [];
}

function like_votes_save(array $v): bool {
    return DsjieStorage::writeJson(like_votes_file(), $v,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/** 该访客已经点过的条目 key 列表 */
function like_voted_keys(string $visitor): array {
    if ($visitor === '') return [];
    $votes = like_votes_load();
    $key = like_voter_key($visitor);
    // 兼容旧数据：旧版以原始访客 ID 为键
    return array_values(array_unique(array_merge(
        (array)($votes[$key] ?? []),
        (array)($votes[$visitor] ?? [])
    )));
}

function like_has_voted(string $visitor, string $type, string $id): bool {
    return in_array($type . ':' . $id, like_voted_keys($visitor), true);
}

/**
 * 点赞 / 取消点赞（同一访客再点一次 = 取消）
 * @return array{ok:bool,count:int,liked:bool}
 */
function like_toggle(string $type, string $id, string $visitor): array {
    if (!in_array($type, likes_types(), true) || $id === '' || $visitor === '') {
        return ['ok' => false, 'count' => 0, 'liked' => false];
    }
    $result = ['ok' => false, 'count' => 0, 'liked' => false];
    // 两份文件在同一把锁内读-改-写，并发点赞不丢数、不重复。
    // 写路径严格读：任一文件损坏就报错停手，不把空数据写回清空点赞数。
    try {
    DsjieStorage::withLock(likes_file(), static function () use ($type, $id, $visitor, &$result) {
        $all = DsjieStorage::readJson(likes_file(), []);
        if (!is_array($all)) $all = [];
        foreach (likes_types() as $t) {
            if (!isset($all[$t]) || !is_array($all[$t])) $all[$t] = [];
        }
        $votes = DsjieStorage::readJson(like_votes_file(), []);
        if (!is_array($votes)) $votes = [];
        $voter = like_voter_key($visitor);
        $key = $type . ':' . $id;
        $mine = array_values(array_unique(array_merge(
            (array)($votes[$voter] ?? []),
            (array)($votes[$visitor] ?? []) // 旧版原始键兼容
        )));
        $liked = in_array($key, $mine, true);
        $count = (int)($all[$type][$id] ?? 0);

        if ($liked) {
            $mine = array_values(array_diff($mine, [$key]));
            $count = max(0, $count - 1);
            if ($count === 0) unset($all[$type][$id]);
            else $all[$type][$id] = $count;
            $liked = false;
        } else {
            $mine[] = $key;
            $count++;
            $all[$type][$id] = $count;
            $liked = true;
        }
        if (count($mine) > 500) $mine = array_slice($mine, -500);
        unset($votes[$visitor]); // 旧键迁移到哈希键
        if ($mine) $votes[$voter] = $mine;
        else unset($votes[$voter]);
        // 总量保护：只在极端膨胀时淘汰最旧记录（个人站正常量级不会触发）
        if (count($votes) > 20000) $votes = array_slice($votes, -20000, null, true);

        $ok = likes_save($all) && like_votes_save($votes);
        $result = ['ok' => $ok, 'count' => $count, 'liked' => $liked];
    });
    } catch (DsjieStorageException $e) {
        error_log('[dsjie] like toggle refused: ' . $e->getMessage());
        return ['ok' => false, 'count' => like_count($type, $id), 'liked' => false];
    }
    return $result;
}

/** 后台统计用：总点赞数 + 排行 */
function like_summary(): array {
    $all = likes_all();
    $total = 0;
    $flat = [];
    foreach ($all as $type => $rows) {
        if (!is_array($rows)) continue;
        foreach ($rows as $id => $n) {
            $n = (int)$n;
            if ($n <= 0) continue;
            $total += $n;
            $flat[] = ['type' => $type, 'id' => (string)$id, 'count' => $n];
        }
    }
    usort($flat, static function ($a, $b) { return $b['count'] <=> $a['count']; });
    return ['total' => $total, 'top' => array_slice($flat, 0, 20)];
}

/** 渲染一个点赞按钮（前台用，JS 接管点击；用 span 是为了能嵌在卡片链接里） */
function like_button_html(string $type, string $id, int $count, bool $liked = false): string {
    return '<span class="likebtn' . ($liked ? ' on' : '') . '" role="button" tabindex="0" data-like-type="' . e($type) . '"'
        . ' data-like-id="' . e($id) . '" aria-pressed="' . ($liked ? 'true' : 'false') . '" aria-label="点赞">'
        . '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">'
        . '<path d="M12 20.5S3.5 15.2 3.5 9.6A4.6 4.6 0 0 1 12 7a4.6 4.6 0 0 1 8.5 2.6c0 5.6-8.5 10.9-8.5 10.9z"/></svg>'
        . '<span class="like-n">' . (int)$count . '</span></span>';
}
