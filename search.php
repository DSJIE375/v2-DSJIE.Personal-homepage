<?php
require_once __DIR__ . '/boot.php';
/**
 * 全站内容搜索接口
 * ------------------------------------------------------------------
 * GET search.php?q=关键词[&limit=20]
 * 返回 JSON：{ ok, q, total, groups:[ {id,label,items:[{title,sub,sec,anchor,score}]} ] }
 * 说明：
 *   - 索引直接由 content.json 现场构建（个人站数据量小，无需额外索引文件）
 *   - 中文按整串匹配，空格分词后多词取「全部命中」（AND）
 *   - 只返回公开内容；留言仅返回正文与昵称，不含邮箱
 */
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/inc/security.php';

sec_headers(false);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$q = trim((string)($_GET['q'] ?? ''));
$limit = (int)($_GET['limit'] ?? 20);
$limit = max(5, min(40, $limit > 0 ? $limit : 20));

if (mb_strlen($q, 'UTF-8') > 50) $q = mb_substr($q, 0, 50, 'UTF-8');

// 简单频率限制：同一 IP 每分钟最多 120 次搜索
$rl = sec_rate_hit('search', sec_client_ip(), 120, 60);
if (!$rl['ok']) {
    http_response_code(429);
    echo json_encode(['ok' => false, 'msg' => '搜索太频繁了，稍等一下', 'groups' => [], 'total' => 0], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($q === '') {
    echo json_encode(['ok' => true, 'q' => '', 'total' => 0, 'groups' => []], JSON_UNESCAPED_UNICODE);
    exit;
}

/** 纯文本化：去标签、合并空白 */
function s_plain(string $s): string {
    $s = strip_tags($s);
    $s = html_entity_decode($s, ENT_QUOTES, 'UTF-8');
    return trim((string)preg_replace('/\s+/u', ' ', $s));
}

/** 截断并围绕命中位置取片段 */
function s_snippet(string $text, string $needle, int $len = 90): string {
    $text = s_plain($text);
    if ($text === '') return '';
    $pos = mb_strlen($text, 'UTF-8') > 0 ? mb_stripos($text, $needle, 0, 'UTF-8') : false;
    if ($pos === false || $pos === null) {
        return mb_substr($text, 0, $len, 'UTF-8') . (mb_strlen($text, 'UTF-8') > $len ? '…' : '');
    }
    $start = max(0, $pos - (int)($len / 3));
    $out = mb_substr($text, $start, $len, 'UTF-8');
    return ($start > 0 ? '…' : '') . $out . (mb_strlen($text, 'UTF-8') > $start + $len ? '…' : '');
}

/** 构造索引 */
function s_index(array $d): array {
    $out = [];
    $push = static function (string $sec, string $secLabel, string $id, string $title, string $sub, string $body) use (&$out) {
        $out[] = [
            'sec' => $sec,
            'secLabel' => $secLabel,
            'id' => $id,
            'title' => s_plain($title),
            'sub' => s_plain($sub),
            'body' => s_plain($body),
        ];
    };

    $site = (array)($d['site'] ?? []);
    $push('about', '关于', 'about-main',
        (string)($site['name'] ?? '关于我'),
        (string)($site['slogan1'] ?? '') . ' ' . (string)($site['welcome'] ?? ''),
        (string)($d['about']['intro'] ?? '') . ' ' . (string)($d['about']['skills'] ?? '') . ' ' . (string)($d['about']['radar'] ?? ''));

    foreach ((array)($d['works'] ?? []) as $w) {
        $push('works', '作品', (string)($w['id'] ?? ''), (string)($w['title'] ?? ''), (string)($w['tech'] ?? ''), (string)($w['desc'] ?? ''));
    }
    foreach ((array)($d['essays'] ?? []) as $e) {
        $push('essays', '笔记', (string)($e['id'] ?? ''), (string)($e['title'] ?? ''), (string)($e['date'] ?? ''), (string)($e['excerpt'] ?? '') . ' ' . (string)($e['content'] ?? ''));
    }
    foreach ((array)($d['gallery'] ?? []) as $g) {
        $push('gallery', '图库', (string)($g['id'] ?? ''), (string)($g['caption'] ?? '图片'), (string)($g['date'] ?? ''), '');
    }
    foreach ((array)($d['updates'] ?? []) as $u) {
        $push('updates', '动态', (string)($u['id'] ?? ''), (string)($u['title'] ?? ''), (string)($u['date'] ?? ''), (string)($u['text'] ?? ''));
    }
    foreach ((array)($d['friends'] ?? []) as $f) {
        $push('friends', '友链', (string)($f['id'] ?? ''), (string)($f['name'] ?? ''), (string)($f['url'] ?? ''), (string)($f['desc'] ?? ''));
    }
    foreach ((array)($d['downloads'] ?? []) as $f) {
        $push('downloads', '下载', (string)($f['id'] ?? ''), (string)($f['title'] ?? ''), (string)($f['note'] ?? ''), (string)($f['file'] ?? ''));
    }
    foreach ((array)($d['messages'] ?? []) as $m) {
        $body = (string)($m['text'] ?? '');
        foreach ((array)($m['replies'] ?? []) as $r) {
            $body .= ' ' . (string)($r['text'] ?? '');
        }
        // 前台留言板块 id 是 guestbook：这里必须用同一个 id，点结果才会跳过去
        $push('guestbook', '留言', (string)($m['id'] ?? ''), '留言 · ' . (string)($m['qq'] ?? '匿名'), (string)($m['time'] ?? ''), $body);
    }
    // App 模块
    if (trim((string)($site['app_title'] ?? '')) !== '') {
        $push('app', 'App', 'app-main', (string)$site['app_title'],
            'v' . (string)($site['app_version'] ?? ''),
            (string)($site['app_intro'] ?? '') . ' ' . (string)($site['app_use'] ?? ''));
    }
    return $out;
}

/** 板块快捷入口（输入「图库」「下载」这类词可直接跳板块） */
function s_section_jump(array $d, string $q): array {
    $labels = [
        'about' => ['关于', 'about', '简介', '我'],
        'works' => ['作品', 'works', '项目', '作品集'],
        'essays' => ['笔记', 'essays', '文章', '随笔', '博客'],
        'gallery' => ['图库', 'gallery', '相册', '照片', '图片'],
        'updates' => ['动态', 'updates', '更新'],
        'friends' => ['友链', 'friends', '链接'],
        'downloads' => ['下载', 'downloads', '文件'],
        'guestbook' => ['留言', 'guestbook', '留言板'],
        'app' => ['app', '应用', '安装包'],
        'year' => ['回顾', '年度回顾', 'year', '这一年'],
        'copyright' => ['版权', 'copyright', '声明'],
    ];
    $hits = [];
    foreach ($labels as $sec => $words) {
        foreach ($words as $w) {
            if (mb_stripos($q, $w, 0, 'UTF-8') !== false || mb_stripos($w, $q, 0, 'UTF-8') !== false) {
                $hits[] = ['sec' => $sec, 'label' => $words[0], 'word' => $w];
                break;
            }
        }
    }
    return $hits;
}

$data = load_data();
// 定时发布：还没到点的内容不进搜索结果
require_once __DIR__ . '/inc/schedule.php';
$data = sched_filter_data($data);
$index = s_index($data);
$words = array_values(array_filter(array_map('trim', preg_split('/\s+/u', $q) ?: []), static function ($x) { return $x !== ''; }));
if (!$words) $words = [$q];

$groups = [];

// 1) 板块快捷跳转
$jumps = s_section_jump($data, $q);
if ($jumps) {
    $items = [];
    foreach (array_slice($jumps, 0, 4) as $j) {
        $items[] = [
            'title' => '跳到「' . $j['label'] . '」板块',
            'sub' => '按回车直接切换',
            'sec' => $j['sec'],
            'id' => '',
            'score' => 999,
            'kind' => 'section',
        ];
    }
    $groups[] = ['id' => 'jump', 'label' => '板块', 'items' => $items];
}

// 2) 内容匹配
$matched = [];
foreach ($index as $item) {
    $hay = mb_strtolower($item['title'] . ' ' . $item['sub'] . ' ' . $item['body'], 'UTF-8');
    $all = true;
    $score = 0;
    foreach ($words as $w) {
        $lw = mb_strtolower($w, 'UTF-8');
        $inTitle = mb_strpos(mb_strtolower($item['title'], 'UTF-8'), $lw) !== false;
        $inSub = mb_strpos(mb_strtolower($item['sub'], 'UTF-8'), $lw) !== false;
        $inBody = mb_strpos($hay, $lw) !== false;
        if (!$inTitle && !$inSub && !$inBody) { $all = false; break; }
        if ($inTitle) $score += 12;
        if ($inSub) $score += 5;
        if ($inBody) $score += 2;
    }
    if (!$all) continue;
    $item['score'] = $score;
    $item['kind'] = 'content';
    $item['sub'] = s_snippet($item['sub'] !== '' ? $item['sub'] : $item['body'], $words[0], 80);
    unset($item['body']);
    $matched[] = $item;
}
usort($matched, static function ($a, $b) {
    if ($a['score'] === $b['score']) return strcmp($a['sec'], $b['sec']);
    return $b['score'] <=> $a['score'];
});

$bySection = [];
foreach ($matched as $m) {
    $bySection[$m['sec']][] = $m;
}
$total = count($matched);
$budget = $limit;
foreach ($bySection as $sec => $items) {
    if ($budget <= 0) break;
    $take = array_slice($items, 0, min(8, $budget));
    $budget -= count($take);
    $groups[] = [
        'id' => $sec,
        'label' => $take[0]['secLabel'] ?? $sec,
        'items' => array_map(static function ($it) {
            return [
                'title' => $it['title'],
                'sub' => $it['sub'],
                'sec' => $it['sec'],
                'id' => $it['id'],
                'score' => $it['score'],
                'kind' => $it['kind'],
            ];
        }, $take),
    ];
}

echo json_encode([
    'ok' => true,
    'q' => $q,
    'total' => $total,
    'groups' => $groups,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
