<?php
/** 首页板块模板：年度回顾。全部用现有 JSON 数据统计，不新增采集。
 *  结构覆盖：复制到 custom/overrides/sections/year.php 后修改（升级不覆盖）。
 *  生肖小动物由 assets/js/birthday.js 填进 [data-zodiac-slot]（与生日蛋糕同一套图）。 */

/** 条目日期是否属于某年（date 字段可能是 2026-10-16 / 2026.10.16 / 2026-10） */
function year_item_in_year(array $item, int $year): bool {
    $d = trim((string)($item['date'] ?? ''));
    return $d !== '' && (int)substr($d, 0, 4) === $year;
}

function render_year(array $d): string {
    $year = (int)date('Y');
    $site = (array)($d['site'] ?? []);
    $nick = site_nickname($site);

    $types = [
        'essays'  => '笔记',
        'works'   => '作品',
        'gallery' => '图库',
        'updates' => '动态',
    ];
    $counts = [];
    $monthly = array_fill(1, 12, 0);
    $total = 0;
    foreach ($types as $type => $label) {
        $n = 0;
        foreach ((array)($d[$type] ?? []) as $item) {
            if (!is_array($item) || !year_item_in_year($item, $year)) continue;
            $n++;
            $m = (int)substr(trim((string)$item['date']), 5, 2);
            if ($m >= 1 && $m <= 12) $monthly[$m]++;
        }
        $counts[$type] = $n;
        $total += $n;
    }

    $msgCount = 0;
    foreach ((array)($d['messages'] ?? []) as $msg) {
        if (is_array($msg) && (int)substr(trim((string)($msg['time'] ?? '')), 0, 4) === $year) $msgCount++;
    }

    // 访问：复用热力图的每日计数（现有 visits 日志聚合，不新增采集）
    $visits = 0;
    $busyDay = '';
    $busyN = 0;
    if (function_exists('heatmap_daily_counts')) {
        foreach (heatmap_daily_counts() as $day => $n) {
            if ((int)substr((string)$day, 0, 4) !== $year) continue;
            $visits += (int)$n;
            if ((int)$n > $busyN) { $busyN = (int)$n; $busyDay = (string)$day; }
        }
    }

    // 热门内容：本年度内容按点赞数排（点赞数据现有 likes.json）
    $hot = [];
    if (function_exists('likes_all')) {
        $likes = likes_all();
        foreach ($types as $type => $label) {
            $rows = (array)($likes[$type] ?? []);
            foreach ((array)($d[$type] ?? []) as $item) {
                if (!is_array($item) || !year_item_in_year($item, $year)) continue;
                $id = (string)($item['id'] ?? '');
                $n = $id !== '' ? (int)($rows[$id] ?? 0) : 0;
                if ($n <= 0) continue;
                $title = trim((string)($item['title'] ?? ($item['caption'] ?? '')));
                if ($title === '') continue;
                $hot[] = ['title' => $title, 'type' => $label, 'likes' => $n,
                          'date' => trim((string)($item['date'] ?? ''))];
            }
        }
        usort($hot, static function ($a, $b) { return $b['likes'] <=> $a['likes']; });
        $hot = array_slice($hot, 0, 5);
    }

    $h = "<section class='sect'>" . sect_head('年度回顾', 'YEAR IN REVIEW');
    $h .= "<div class='yr-hero'><span class='yr-zodiac' data-zodiac-slot aria-hidden='true'></span>"
        . "<div class='yr-hero-tx'><b>" . e($nick) . ' 的 ' . $year . "</b>"
        . "<span>这一年，一共留下了 " . $total . " 条内容</span></div></div>";

    $cards = [
        ['笔记', $counts['essays'], '篇'],
        ['作品', $counts['works'], '个'],
        ['图库', $counts['gallery'], '张'],
        ['动态', $counts['updates'], '条'],
        ['留言', $msgCount, '条'],
    ];
    if ($visits > 0) $cards[] = ['访问', $visits, '次'];
    $h .= "<div class='yr-cards'>";
    foreach ($cards as $c) {
        $h .= "<div class='yr-card'><b>" . (int)$c[1] . "</b><span>" . e($c[0]) . ' · ' . e($c[2]) . "</span></div>";
    }
    $h .= "</div>";

    if ($total > 0) {
        $max = max(1, max($monthly));
        $h .= "<div class='yr-block'><div class='yr-block-t'>每月更新</div><div class='yr-bars'>";
        for ($m = 1; $m <= 12; $m++) {
            $pct = (int)round($monthly[$m] / $max * 100);
            $h .= "<div class='yr-bar' title='" . $m . " 月 · " . $monthly[$m] . " 条'>"
                . "<i style='height:" . max(4, $pct) . "%'></i><span>" . $m . "</span></div>";
        }
        $h .= "</div></div>";
    }

    if ($hot) {
        $h .= "<div class='yr-block'><div class='yr-block-t'>热门内容</div><ol class='yr-hot'>";
        foreach ($hot as $i => $row) {
            $h .= "<li><em>" . ($i + 1) . "</em><span class='yr-hot-t'>" . e($row['title']) . "</span>"
                . "<span class='yr-hot-m'>" . e($row['type']) . ' · ' . $row['likes'] . " 赞</span></li>";
        }
        $h .= "</ol></div>";
    }

    if ($busyDay !== '' && $busyN > 0) {
        $h .= "<p class='yr-note'>最热闹的一天是 " . e($busyDay) . "，那天有 " . $busyN . " 次访问。</p>";
    }
    if ($total === 0 && $msgCount === 0) {
        $h .= "<p class='yr-note'>今年还没有新内容，回顾先空着——发第一篇之后这里就会热闹起来。</p>";
    }

    if (function_exists('render_heatmap_html')) {
        $h .= render_heatmap_html();
    }

    // 一键生成分享长图：数据随板块输出，绘制/下载在 assets/js/year-share.js
    $zodiacNames = ['鼠', '牛', '虎', '兔', '龙', '蛇', '马', '羊', '猴', '鸡', '狗', '猪'];
    $birthYear = (int)($site['birthday_year'] ?? 0);
    $zodiacYear = ($birthYear >= 1900 && $birthYear <= 2100) ? $birthYear : $year;
    $shareData = [
        'siteName' => trim((string)($site['name'] ?? '')),
        'nick' => $nick,
        'year' => $year,
        'total' => $total,
        'cards' => array_map(static function ($c) {
            return ['label' => (string)$c[0], 'value' => (int)$c[1], 'unit' => (string)$c[2]];
        }, $cards),
        'monthly' => array_values($monthly),
        'hot' => array_map(static function ($r) {
            return ['title' => (string)$r['title'], 'type' => (string)$r['type'], 'likes' => (int)$r['likes']];
        }, array_slice($hot, 0, 3)),
        'busyDay' => $busyDay,
        'busyN' => $busyN,
        'zodiac' => $zodiacNames[(($zodiacYear - 4) % 12 + 12) % 12],
        'zodiacLabel' => $zodiacYear === $birthYear ? '属' : '',
    ];
    $h .= "<div class='yr-share' style='margin-top:18px;text-align:center'>"
        . "<button type='button' data-year-share-btn style='min-height:44px;padding:0 26px;border:0;border-radius:999px;background:var(--btnbg,#111);color:var(--btntx,#fff);font-size:14px;font-weight:700;cursor:pointer'>生成分享长图</button>"
        . "<p style='margin:8px 0 0;color:var(--t3,#888);font-size:12px'>把这一年的回顾做成一张图，保存下来发给朋友看。</p>"
        . "<script type='application/json' data-year-share-data>"
        . json_encode($shareData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE)
        . "</script></div>"
        . "<script src='" . e(asset_url('assets/js/year-share.js')) . "' defer></script>";
    return $h . "</section>";
}
