<?php
/** 首页板块模板：年度回顾。全部用现有 JSON 数据统计，不新增采集。
 *  结构覆盖：复制到 custom/overrides/sections/year.php 后修改（升级不覆盖）。
 *  生肖小动物由 assets/js/birthday.js 填进 [data-zodiac-slot]（与生日蛋糕同一套图）。 */

/** 条目日期是否属于某年（date 字段可能是 2026-10-16 / 2026.10.16 / 2026-10） */
function year_item_in_year(array $item, int $year): bool {
    $d = trim((string)($item['date'] ?? ''));
    return $d !== '' && (int)substr($d, 0, 4) === $year;
}

/** 是不是未被改动的示例内容（与后台一键清示例同一口径：_sample 标记或已知 demo 条目） */
function year_is_sample(string $type, array $item): bool {
    if (!empty($item['_sample'])) return true;
    $known = [
        'works'   => ['demo-work-1' => 'DSJIE 个人主页开源项目'],
        'essays'  => ['demo-essay-1' => '示例笔记'],
        'gallery' => ['demo-gallery-1' => '示例图片'],
        'updates' => ['demo-update-1' => 'DSJIE 个人主页开源项目'],
    ];
    $id = (string)($item['id'] ?? '');
    if ($id === '' || !isset($known[$type][$id])) return false;
    $title = trim((string)($item['title'] ?? ($item['caption'] ?? '')));
    return $title === $known[$type][$id];
}

/**
 * 年度统计口径：只算本年、已到日期、不是示例的内容。
 * 日期写到未来（还没到的月份/日子）不算，免得回顾里出现「未来内容」；
 * 只写到年-月的，本月及以前算、未来月份不算。
 */
function year_item_countable(string $type, array $item, int $year, bool $includeSample = false): bool {
    if (!year_item_in_year($item, $year)) return false;
    if (!$includeSample && year_is_sample($type, $item)) return false;
    $d = str_replace(['.', '/'], '-', trim((string)($item['date'] ?? '')));
    if (!preg_match('/^(\d{4})-(\d{1,2})(?:-(\d{1,2}))?/', $d, $m)) {
        return (int)substr($d, 0, 4) === $year; // 只有年份：本年就算
    }
    $month = (int)$m[2];
    if ($month < 1 || $month > 12) return false;
    $day = isset($m[3]) && $m[3] !== '' ? (int)$m[3] : 1;
    if (!checkdate($month, $day, $year)) return false;
    return sprintf('%04d-%02d-%02d', $year, $month, $day) <= date('Y-m-d');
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
    $contentTotal = 0;
    // 示例内容前台照常展示，但回顾统计不算它（免得分享长图里全是示例）；
    // 被排除的条数记下来在页面上标注，免得和前台数对不上时一头雾水。
    $sampleExcluded = 0;
    foreach ($types as $type => $label) {
        $n = 0;
        foreach ((array)($d[$type] ?? []) as $item) {
            if (!is_array($item)) continue;
            if (!year_item_countable($type, $item, $year)) {
                if (year_is_sample($type, $item) && year_item_countable($type, $item, $year, true)) $sampleExcluded++;
                continue;
            }
            $n++;
            $m = (int)substr(trim((string)$item['date']), 5, 2);
            if ($m >= 1 && $m <= 12) $monthly[$m]++;
        }
        $counts[$type] = $n;
        $contentTotal += $n;
    }

    $msgCount = 0;
    foreach ((array)($d['messages'] ?? []) as $msg) {
        if (!is_array($msg) || (string)($msg['status'] ?? '') === 'pending') continue;
        $t = trim((string)($msg['time'] ?? ''));
        if ((int)substr($t, 0, 4) !== $year) continue;
        $ts = strtotime($t);
        if ($ts !== false && $ts > time()) continue; // 未来时间的留言不算
        if (!empty($msg['_sample'])) { $sampleExcluded++; continue; }
        $msgCount++;
    }
    // 总数 = 笔记+作品+图库+动态+留言，与下面卡片分项相加对齐（访问不算内容）
    $total = $contentTotal + $msgCount;

    // 访问：复用热力图的每日计数（现有 visits 日志聚合，不新增采集）
    $visits = 0;
    $busyDay = '';
    $busyN = 0;
    if (function_exists('heatmap_daily_counts')) {
        foreach (heatmap_daily_counts() as $day => $n) {
            if ((int)substr((string)$day, 0, 4) !== $year) continue;
            if ((string)$day > date('Y-m-d')) continue; // 未来日期的访问不算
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
                if (!is_array($item) || !year_item_countable($type, $item, $year)) continue;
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

    /* 全 0（今年没内容也没访问）：只给空状态，不再摆 5 张 0 值卡和生成长图按钮，
       免得新站生成一张全 0 分享图；data-dsjie-empty="year" 让 build_sections
       按空板块自动隐藏口径处理（关自动隐藏/预览时看到空状态盒）。 */
    if ($total === 0 && $visits === 0) {
        $desc = '今年暂无新内容。';
        if ($sampleExcluded > 0) {
            $desc .= '统计不含示例内容（共 ' . $sampleExcluded . ' 条）。';
        }
        $empty = str_replace('<div class="stbox st-empty"',
            '<div class="stbox st-empty" data-dsjie-empty="year"',
            ui_empty_block('暂无内容', $desc));
        $h = "<section class='sect'>" . sect_head('年度回顾', 'YEAR IN REVIEW') . $empty;
        if (function_exists('render_heatmap_html')) $h .= render_heatmap_html();
        return $h . "</section>";
    }

    $h = "<section class='sect'>" . sect_head('年度回顾', 'YEAR IN REVIEW');
    $h .= "<div class='yr-hero'><span class='yr-zodiac' data-zodiac-slot aria-hidden='true'></span>"
        . "<div class='yr-hero-tx'><b>" . e($nick) . ' 的 ' . $year . "</b>"
        . "<span>今年共 " . $total . " 条内容</span></div></div>";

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
    if ($sampleExcluded > 0) {
        $h .= "<p class='yr-note'>统计不含示例内容（共 " . $sampleExcluded . " 条）。</p>";
    }

    if ($contentTotal > 0) {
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
        $h .= "<p class='yr-note'>访问最多：" . e($busyDay) . "，共 " . $busyN . " 次访问。</p>";
    }
    if ($total === 0) {
        $h .= "<p class='yr-note'>今年暂无新内容。</p>";
    }

    if (function_exists('render_heatmap_html')) {
        $h .= render_heatmap_html();
    }

    // 一键生成分享长图：数据随板块输出，绘制/下载在 assets/js/year-share.js。
    // 注意脚本不能写在这里：板块 HTML 是经 innerHTML 注入的，里面的 <script> 不会执行，
    // 按钮就会点了没反应。脚本统一在 templates/home/layout.php 里加载一次。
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
        . "<p data-year-share-status aria-live='polite' style='margin:8px 0 0;color:var(--t3,#888);font-size:12px'>生成年度回顾图片，可保存分享。</p>"
        . "<script type='application/json' data-year-share-data>"
        . json_encode($shareData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE)
        . "</script></div>";
    return $h . "</section>";
}
