<?php
/** 首页板块模板：年度回顾。全部用现有 JSON 数据统计，不新增采集。
 *  结构覆盖：复制到 custom/overrides/sections/year.php 后修改（升级不覆盖）。
 *  生肖小动物由 assets/js/birthday.js 填进 [data-zodiac-slot]（与生日蛋糕同一套图）。 */

/**
 * 解析条目日期，返回 [年, 月, 日]（月/日可为 0 = 未标注），无法解析返回 null。
 * 日期来源与前台排序同一口径（lib.php content_item_timestamp）：先 date，
 * date 为空或无法解析时用 created_at，避免前台可见、回顾却漏计。
 * 接受 2026 / 2026-10 / 2026.10.16 / 2026/10/16 / 2026年10月16日，
 * 后面可带时间。月份或日期不存在（如 2026-13-01）视为未标注日期。
 */
function year_item_date_parts(array $item): ?array {
    foreach (['date', 'created_at'] as $key) {
        $d = trim((string)($item[$key] ?? ''));
        if ($d === '') continue;
        $d = str_replace(['年', '月'], '-', $d);
        $d = str_replace('日', ' ', $d);
        $d = str_replace(['.', '/'], '-', $d);
        if (!preg_match('/^(\d{4})(?:-(\d{1,2})(?:-(\d{1,2}))?)?(?:[\sT]|$)/', $d, $m)) continue;
        $y = (int)$m[1];
        $month = isset($m[2]) && $m[2] !== '' ? (int)$m[2] : 0;
        $day = isset($m[3]) && $m[3] !== '' ? (int)$m[3] : 0;
        if ($month !== 0 && ($month < 1 || $month > 12)) continue;
        if ($day !== 0 && !checkdate($month, $day, $y)) continue;
        return [$y, $month, $day];
    }
    return null;
}

/**
 * 是不是示例内容：只认明确的 _sample 标记，不再凭 demo id + 示例标题推断，
 * 免得站长把示例条目改成自己的内容（id/标题未变、标记已摘）后仍被误排除。
 * 带标记但标题已改的，说明内容已被改过，同样按站长自己的内容计。
 */
function year_is_sample(string $type, array $item): bool {
    if (empty($item['_sample'])) return false;
    $known = [
        'works'   => ['demo-work-1' => 'DSJIE 个人主页开源项目'],
        'essays'  => ['demo-essay-1' => '示例笔记'],
        'gallery' => ['demo-gallery-1' => '示例图片'],
        'updates' => ['demo-update-1' => 'DSJIE 个人主页开源项目'],
    ];
    $id = (string)($item['id'] ?? '');
    if ($id !== '' && isset($known[$type][$id])) {
        $title = trim((string)($item['title'] ?? ($item['caption'] ?? '')));
        if ($title !== $known[$type][$id]) return false;
    }
    return true;
}

/**
 * 年度统计口径：日期属于本年、不是示例的内容。
 * 进入本函数的 $d 已由 setup.php 过滤掉草稿与定时未发布条目，
 * 即与前台可见集合一致；日期写到本年未来月份的已发布内容前台可见，
 * 回顾同样计入，不再单独排除。其他年份或未标注日期的不计入，
 * 由 render_year 统计条数并在页面上标注，便于与前台总数核对。
 */
function year_item_countable(string $type, array $item, int $year): bool {
    if (year_is_sample($type, $item)) return false;
    $parts = year_item_date_parts($item);
    return $parts !== null && $parts[0] === $year;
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
    /* 前台可见的每条内容只归入一类，便于核对：
       计入总数 / 示例内容未计入 / 其他年份或未标注日期未计入。
       三者相加 = 前台可见的笔记+作品+图库+动态+留言总数。
       只标注年份、未标注月份的计入总数，但无法归入每月柱状，
       单独记 $noMonth 并在页面上标注，使柱状合计可核对。 */
    $sampleExcluded = 0;
    $outsideScope = 0;
    $noMonth = 0;
    foreach ($types as $type => $label) {
        $n = 0;
        foreach ((array)($d[$type] ?? []) as $item) {
            if (!is_array($item)) continue;
            if (year_is_sample($type, $item)) { $sampleExcluded++; continue; }
            $parts = year_item_date_parts($item);
            if ($parts === null || $parts[0] !== $year) { $outsideScope++; continue; }
            $n++;
            if ($parts[1] >= 1 && $parts[1] <= 12) $monthly[$parts[1]]++;
            else $noMonth++;
        }
        $counts[$type] = $n;
        $contentTotal += $n;
    }

    $msgCount = 0;
    foreach ((array)($d['messages'] ?? []) as $msg) {
        // 待审核留言前台不可见，与 public_messages() 同一口径，不进入任何一类
        if (!is_array($msg) || (string)($msg['status'] ?? '') === 'pending') continue;
        if (!empty($msg['_sample'])) { $sampleExcluded++; continue; }
        $parts = year_item_date_parts(['date' => (string)($msg['time'] ?? '')]);
        if ($parts === null || $parts[0] !== $year) { $outsideScope++; continue; }
        $msgCount++;
        if ($parts[1] >= 1 && $parts[1] <= 12) $monthly[$parts[1]]++;
        else $noMonth++;
    }
    // 总数 = 笔记+作品+图库+动态+留言，与下面卡片分项相加对齐（访问不算内容，单独标注）
    // 每月柱状含留言，与总数同一口径；仅未标注月份的 $noMonth 条不在柱状内。
    $total = $contentTotal + $msgCount;
    $monthlyTotal = array_sum($monthly);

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
        if ($outsideScope > 0) {
            $desc .= '统计范围为 ' . $year . ' 年内容；其他年份或未标注日期的共 ' . $outsideScope . ' 条，未计入。';
        }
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
    // 访问不是内容，不进卡片分项，单独标注，避免卡片合计与总数对不上
    $h .= "<div class='yr-cards'>";
    foreach ($cards as $c) {
        $h .= "<div class='yr-card'><b>" . (int)$c[1] . "</b><span>" . e($c[0]) . ' · ' . e($c[2]) . "</span></div>";
    }
    $h .= "</div>";
    if ($outsideScope > 0) {
        $h .= "<p class='yr-note'>统计范围为 " . $year . " 年内容；其他年份或未标注日期的共 " . $outsideScope . " 条，未计入。</p>";
    }
    if ($sampleExcluded > 0) {
        $h .= "<p class='yr-note'>统计不含示例内容（共 " . $sampleExcluded . " 条）。</p>";
    }

    if ($monthlyTotal > 0) {
        $max = max(1, max($monthly));
        $h .= "<div class='yr-block'><div class='yr-block-t'>每月更新</div><div class='yr-bars'>";
        for ($m = 1; $m <= 12; $m++) {
            $pct = (int)round($monthly[$m] / $max * 100);
            $h .= "<div class='yr-bar' title='" . $m . " 月 · " . $monthly[$m] . " 条'>"
                . "<i style='height:" . max(4, $pct) . "%'></i><span>" . $m . "</span></div>";
        }
        $h .= "</div></div>";
        if ($noMonth > 0) {
            $h .= "<p class='yr-note'>另有 " . $noMonth . " 条未标注月份，未计入每月统计。</p>";
        }
    }

    if ($hot) {
        $h .= "<div class='yr-block'><div class='yr-block-t'>热门内容</div><ol class='yr-hot'>";
        foreach ($hot as $i => $row) {
            $h .= "<li><em>" . ($i + 1) . "</em><span class='yr-hot-t'>" . e($row['title']) . "</span>"
                . "<span class='yr-hot-m'>" . e($row['type']) . ' · ' . $row['likes'] . " 赞</span></li>";
        }
        $h .= "</ol></div>";
    }

    if ($visits > 0 && $busyDay !== '' && $busyN > 0) {
        $h .= "<p class='yr-note'>今年访问共 " . $visits . " 次；访问最多：" . e($busyDay) . "，共 " . $busyN . " 次。</p>";
    } elseif ($visits > 0) {
        $h .= "<p class='yr-note'>今年访问共 " . $visits . " 次。</p>";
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
