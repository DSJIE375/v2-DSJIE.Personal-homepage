<?php
/**
 * 轻量点赞（数据仍然存 JSON，不引数据库）
 * ------------------------------------------------------------------
 * data/likes.json     ：{"works":{"<id>":3},"essays":{...}}
 * data/like_votes.json：{"<访客指纹>":["works:<id>", ...]}
 * 防刷：一个访客对同一条内容只能点一次；同一 IP 每分钟最多 60 次调用（api.php 里限流）。
 * 访客指纹来自浏览器本地生成的随机 ID，不含任何个人信息。
 */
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
        $raw = json_decode((string)@file_get_contents(likes_file()), true);
        if (is_array($raw)) $out = $raw;
    }
    foreach (likes_types() as $t) {
        if (!isset($out[$t]) || !is_array($out[$t])) $out[$t] = [];
    }
    return $out;
}

function likes_save(array $all): bool {
    $json = json_encode($all, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return is_string($json) && write_auto(likes_file(), $json);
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
    $raw = json_decode((string)@file_get_contents(like_votes_file()), true);
    return is_array($raw) ? $raw : [];
}

function like_votes_save(array $v): bool {
    $json = json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return is_string($json) && write_auto(like_votes_file(), $json);
}

/** 该访客已经点过的条目 key 列表 */
function like_voted_keys(string $visitor): array {
    if ($visitor === '') return [];
    $votes = like_votes_load();
    return array_values((array)($votes[$visitor] ?? []));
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
    $all = likes_all();
    $votes = like_votes_load();
    $key = $type . ':' . $id;
    $mine = array_values((array)($votes[$visitor] ?? []));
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
    // 每个访客最多记 500 条投票，防止无限膨胀
    if (count($mine) > 500) $mine = array_slice($mine, -500);
    if ($mine) $votes[$visitor] = $mine;
    else unset($votes[$visitor]);
    // 防止恶意刷访客 ID：总记录上限 5000
    if (count($votes) > 5000) $votes = array_slice($votes, -5000, null, true);

    likes_save($all);
    like_votes_save($votes);
    return ['ok' => true, 'count' => $count, 'liked' => $liked];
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
