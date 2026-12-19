<?php
require_once __DIR__ . '/boot.php';
/**
 * 全站内容搜索接口
 * ------------------------------------------------------------------
 * GET search.php?q=关键词[&limit=20]
 * 返回 JSON：{ ok, q, total, groups:[ {id,label,items:[{title,sub,sec,anchor,score}]} ] }
 * 说明：
 *   - 索引直接由 content.json 现场构建；每类最多索引最新 500 条、正文截 2000 字，
 *     数据涨再大搜索也不会全量建索引拖慢（超限时响应带 index_truncated 标记）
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

$GLOBALS['s_q_truncated'] = mb_strlen($q, 'UTF-8') > 50;
if ($GLOBALS['s_q_truncated']) $q = mb_substr($q, 0, 50, 'UTF-8');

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

/** 板块是否被站长隐藏（ui_hide 与装修中心同一口径；about 也可隐藏，与前台一致） */
function s_hidden_sections(array $d): array {
    $hide = array_values(array_filter(array_map('trim', explode(',', (string)($d['site']['ui_hide'] ?? '')))));
    if ((string)($d['site']['year_review_enabled'] ?? '1') === '0') $hide[] = 'year';
    return array_values(array_unique($hide));
}
/** 条目是否未发布：草稿 / 定时未到 / 留言待审核（与前台渲染同一口径） */
function s_unpublished(array $item): bool {
    $st = strtolower(trim((string)($item['status'] ?? '')));
    if ($st === 'draft' || $st === 'pending') return true;
    $at = trim((string)($item['publish_at'] ?? ''));
    if ($at !== '') {
        $ts = strtotime(str_replace(['/', '.'], '-', $at));
        if ($ts !== false && $ts > time()) return true;
    }
    return false;
}

/**
 * 因「空板块自动隐藏」不在前台导航里的板块（与 build_sections 同一口径）：
 * 内容型板块无已发布条目、about 简介/技能全空。year 全 0 还取决于访问数，
 * 服务端不猜，由前端按实际渲染的板块列表过滤（assets/js/search.js）。
 * 装修预览（?preview=1）不自动隐藏，空板块在预览里看得见，搜索也放行其快捷入口；
 * 但 preview 无鉴权，隐藏板块与草稿/定时在任何情况下都不进搜索，防泄露。
 */
function s_auto_hidden_sections(array $d, bool $preview): array {
    if ($preview) return [];
    if ((string)($d['site']['auto_hide_empty'] ?? '1') === '0') return [];
    $out = [];
    foreach (['works', 'essays', 'gallery', 'updates', 'downloads'] as $type) {
        $has = false;
        foreach ((array)($d[$type] ?? []) as $item) {
            if (is_array($item) && !s_unpublished($item)) { $has = true; break; }
        }
        if (!$has) $out[] = $type;
    }
    $intro = trim(str_replace("\xc2\xa0", ' ', strip_tags((string)($d['about']['intro'] ?? ''))));
    $hasSkill = false;
    foreach (preg_split('/\r?\n/', (string)($d['about']['radar'] ?? '')) ?: [] as $line) {
        $line = trim($line);
        if ($line !== '' && strpos($line, ':') !== false && trim(explode(':', $line, 2)[0]) !== '') {
            $hasSkill = true;
            break;
        }
    }
    if ($intro === '' && !$hasSkill) $out[] = 'about';
    // app 全空与前台同一口径自动隐藏；版权不自动隐藏（隐私说明入口在里面），与 build_sections 一致
    $site = (array)($d['site'] ?? []);
    $appEmpty = true;
    foreach (['app_title', 'app_version', 'app_intro', 'app_use', 'app_file'] as $f) {
        if (trim((string)($site[$f] ?? '')) !== '') { $appEmpty = false; break; }
    }
    if ($appEmpty) $out[] = 'app';
    return $out;
}

/** 搜索里不可见的板块 = 站长隐藏 + 空板块自动隐藏 */
function s_blocked_sections(array $d, bool $preview): array {
    return array_values(array_unique(array_merge(
        s_hidden_sections($d),
        s_auto_hidden_sections($d, $preview)
    )));
}

/** 构造索引（只索引前台真正看得见的内容：隐藏/自动隐藏板块、草稿、定时、待审核一律不进） */
function s_index(array $d, bool $preview = false): array {
    $hidden = s_blocked_sections($d, $preview);
    $out = [];
    $counts = [];
    $GLOBALS['s_index_truncated'] = false;
    // 限量：每类最多 500 条（数据按新到旧存，截掉的是最旧的），
    // 标题/摘要/正文都截长，索引体积有上限
    $push = static function (string $sec, string $secLabel, string $id, string $title, string $sub, string $body) use (&$out, &$counts) {
        $counts[$sec] = ($counts[$sec] ?? 0) + 1;
        if ($counts[$sec] > 500) { $GLOBALS['s_index_truncated'] = true; return; }
        $out[] = [
            'sec' => $sec,
            'secLabel' => $secLabel,
            'id' => $id,
            'title' => mb_substr(s_plain($title), 0, 200, 'UTF-8'),
            'sub' => mb_substr(s_plain($sub), 0, 200, 'UTF-8'),
            'body' => mb_substr(s_plain(mb_substr($body, 0, 4000, 'UTF-8')), 0, 2000, 'UTF-8'),
        ];
    };

    $site = (array)($d['site'] ?? []);
    if (!in_array('about', $hidden, true)) {
        $push('about', '关于', 'about-main',
            (string)($site['name'] ?? '关于我'),
            (string)($site['slogan1'] ?? '') . ' ' . (string)($site['welcome'] ?? ''),
            (string)($d['about']['intro'] ?? '') . ' ' . (string)($d['about']['skills'] ?? '') . ' ' . (string)($d['about']['radar'] ?? ''));
    }

    foreach ((array)($d['works'] ?? []) as $w) {
        if (in_array('works', $hidden, true) || !is_array($w) || s_unpublished($w)) continue;
        $push('works', '作品', (string)($w['id'] ?? ''), (string)($w['title'] ?? ''), (string)($w['tech'] ?? ''), (string)($w['desc'] ?? ''));
    }
    foreach ((array)($d['essays'] ?? []) as $e) {
        if (in_array('essays', $hidden, true) || !is_array($e) || s_unpublished($e)) continue;
        $push('essays', '笔记', (string)($e['id'] ?? ''), (string)($e['title'] ?? ''), content_date_display($e['date'] ?? ''), (string)($e['excerpt'] ?? '') . ' ' . (string)($e['content'] ?? ''));
    }
    foreach ((array)($d['gallery'] ?? []) as $g) {
        if (in_array('gallery', $hidden, true) || !is_array($g) || s_unpublished($g)) continue;
        $push('gallery', '图库', (string)($g['id'] ?? ''), (string)($g['caption'] ?? '图片'), content_date_display($g['date'] ?? ''), '');
    }
    foreach ((array)($d['updates'] ?? []) as $u) {
        if (in_array('updates', $hidden, true) || !is_array($u) || s_unpublished($u)) continue;
        $push('updates', '动态', (string)($u['id'] ?? ''), (string)($u['title'] ?? ''), content_date_display($u['date'] ?? ''), (string)($u['text'] ?? ''));
    }
    foreach ((array)($d['friends'] ?? []) as $f) {
        if (in_array('friends', $hidden, true) || !is_array($f) || s_unpublished($f)) continue;
        $push('friends', '友链', (string)($f['id'] ?? ''), (string)($f['name'] ?? ''), (string)($f['url'] ?? ''), (string)($f['desc'] ?? ''));
    }
    foreach ((array)($d['downloads'] ?? []) as $f) {
        if (in_array('downloads', $hidden, true) || !is_array($f) || s_unpublished($f)) continue;
        $push('downloads', '下载', (string)($f['id'] ?? ''), (string)($f['title'] ?? ''), (string)($f['note'] ?? ''), (string)($f['file'] ?? ''));
    }
    foreach ((array)($d['messages'] ?? []) as $m) {
        if (in_array('guestbook', $hidden, true) || !is_array($m) || s_unpublished($m)) continue;
        $body = (string)($m['text'] ?? '');
        foreach ((array)($m['replies'] ?? []) as $r) {
            if (!is_array($r) || s_unpublished($r)) continue;
            $body .= ' ' . (string)($r['text'] ?? '');
        }
        // 前台留言板块 id 是 guestbook：这里必须用同一个 id，点结果才会跳过去
        $push('guestbook', '留言', (string)($m['id'] ?? ''), '留言 · ' . (string)($m['qq'] ?? '匿名'), (string)($m['time'] ?? ''), $body);
    }
    // App 模块
    if (!in_array('app', $hidden, true) && trim((string)($site['app_title'] ?? '')) !== '') {
        $push('app', 'App', 'app-main', (string)$site['app_title'],
            'v' . (string)($site['app_version'] ?? ''),
            (string)($site['app_intro'] ?? '') . ' ' . (string)($site['app_use'] ?? ''));
    }
    return $out;
}

/** 板块快捷入口（输入「图库」「下载」这类词可直接跳板块；隐藏/自动隐藏的空板块不给入口，点了也跳不过去） */
function s_section_jump(array $d, string $q, bool $preview = false): array {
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
    $hidden = s_blocked_sections($d, $preview);
    $hits = [];
    foreach ($labels as $sec => $words) {
        if (in_array($sec, $hidden, true)) continue;
        foreach ($words as $w) {
            // 单字词（如「我」）只在整词就是它时才跳板块，长句里带个「我」不算想去关于页；
            // 多字词允许包含匹配（「我想看图库」也能跳）
            $hit = mb_strlen($w, 'UTF-8') <= 1
                ? mb_strtolower($q, 'UTF-8') === mb_strtolower($w, 'UTF-8')
                : (mb_stripos($q, $w, 0, 'UTF-8') !== false || mb_stripos($w, $q, 0, 'UTF-8') !== false);
            if ($hit) {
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
// 装修预览里搜索：空板块看得见，快捷入口与预览所见一致（隐藏/草稿仍不进，见 s_auto_hidden_sections）
$preview = !empty($_GET['preview']);
$index = s_index($data, $preview);
$words = array_values(array_filter(array_map('trim', preg_split('/\s+/u', $q) ?: []), static function ($x) { return $x !== ''; }));
if (!$words) $words = [$q];

$groups = [];

// 1) 板块快捷跳转
$jumps = s_section_jump($data, $q, $preview);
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

$shown = 0;
foreach ($groups as $g) {
    if (($g['id'] ?? '') === 'jump') continue;
    $shown += count((array)($g['items'] ?? []));
}
echo json_encode([
    'ok' => true,
    'q' => $q,
    'total' => $total,
    'shown' => $shown,
    'q_truncated' => !empty($GLOBALS['s_q_truncated']),
    'groups' => $groups,
    'index_truncated' => !empty($GLOBALS['s_index_truncated']),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
