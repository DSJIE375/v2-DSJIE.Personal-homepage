<?php
/** 访问热力图 v3 —— 聚合 data/visits.php 生成 GitHub 风格年度访问矩阵（1月→12月）
 *  数据源：lib_visits.php 落盘的每行记录 {"t":"Y-m-d H:i:s",...}
 *  缓存：data/heatmap_cache.json（10 分钟 TTL + visits.php mtime 双失效）
 *  格子携带 data-d/data-n 供 assets/patch.js 交互（PC 悬停浮层 / 手机点选数值）使用
 */
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath((string)$_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

function heatmap_daily_counts(): array
{
    // 与侧栏「累计浏览」同一口径：只算真人访问（爬虫不计，见 lib_visits.php
    // visit_counter_bump），归档日志 visits_1.php 一并算，免得两边数字对不上。
    $files = [__DIR__ . '/data/visits_1.php', __DIR__ . '/data/visits.php'];
    $cache = __DIR__ . '/data/heatmap_cache.json';
    // 缓存签名带文件大小：同一秒内新增访问 mtime 不变，只看 mtime 会读到旧数
    $sig = '';
    foreach ($files as $f) {
        $sig .= is_file($f) ? filemtime($f) . ':' . filesize($f) . ';' : '0:0;';
    }
    if (is_file($cache)) {
        $rawCache = preg_replace('/^<\?php exit;\/\//', '', (string)file_get_contents($cache));
        $c = json_decode((string)$rawCache, true);
        if (is_array($c) && (($c['gen'] ?? 0) > time() - 600) && (($c['sig'] ?? '') === $sig)) {
            return $c['days'] ?? [];
        }
    }
    $days = [];
    foreach ($files as $f) {
        if (!is_file($f)) continue;
        foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $p = strpos($line, '{');
            if ($p === false) continue;
            $j = json_decode(substr($line, $p), true);
            if (!is_array($j) || !empty($j['bot'])) continue; // 爬虫不计，与累计浏览一致
            $t = (string)($j['t'] ?? '');
            if (strlen($t) >= 10) {
                $d        = substr($t, 0, 10);
                $days[$d] = ($days[$d] ?? 0) + 1;
            }
        }
    }
    ksort($days);
    $cacheJson = json_encode(['gen' => time(), 'sig' => $sig, 'days' => $days], JSON_UNESCAPED_UNICODE);
    if (class_exists('DsjieStorage')) {
        DsjieStorage::writeAtomic($cache, (string)$cacheJson);
    } else {
        @file_put_contents($cache, '<?php exit;//' . $cacheJson, LOCK_EX);
    }
    return $days;
}

/** 渲染热力图 HTML；无数据时返回空串（板块内静默不出现） */
function render_heatmap_html(): string
{
    $days = heatmap_daily_counts();
    if (!$days) return '';

    // 年度窗口：1月1日 → 12月31日，按周对齐（列首周一），跨年残留日渲染为占位空格
    $year  = (int)date('Y');
    $jan1  = new DateTimeImmutable("$year-01-01");
    $dec31 = new DateTimeImmutable("$year-12-31");
    $start = $jan1->modify('-' . (((int)$jan1->format('N')) - 1) . ' days');   // 1月1日所在周的周一
    $end   = $dec31->modify('+' . (7 - ((int)$dec31->format('N'))) . ' days'); // 12月31日所在周的周日
    $span  = (int)$start->diff($end)->days + 1;

    $max = 0;
    for ($i = 0; $i < $span; $i++) {
        $day = $start->modify("+{$i} days");
        if ((int)$day->format('Y') !== $year) continue;
        $n = $days[$day->format('Y-m-d')] ?? 0;
        if ($n > $max) $max = $n;
    }
    if ($max <= 0) $max = 1;

    $cells = '';
    $months = '';
    $total = 0;
    $lastMonth = -1;
    $nowTs = time();
    for ($i = 0; $i < $span; $i++) {
        $day    = $start->modify("+{$i} days");
        $key    = $day->format('Y-m-d');
        $inYear = (int)$day->format('Y') === $year;
        $n      = $inYear ? (int)($days[$key] ?? 0) : 0;
        $fut    = $day->getTimestamp() > $nowTs;
        if ($inYear) $total += $n;

        if ($n <= 0)            $lv = 0;
        elseif ($n * 4 <= $max) $lv = 1;
        elseif ($n * 2 <= $max) $lv = 2;
        elseif ($n * 3 <= $max) $lv = 3;
        else                    $lv = 4;

        // 月份标签：按列（周一起列）判定，取本列首个本年度日期的月份，保证 1→12 月顺序
        if ($i % 7 === 0) {
            $colMonth = 0;
            $colMonthKey = '';
            for ($k = 0; $k < 7; $k++) {
                $dd = $start->modify('+' . ($i + $k) . ' days');
                if ((int)$dd->format('Y') === $year) {
                    $colMonth = (int)$dd->format('n');
                    $colMonthKey = $dd->format('Y-m');
                    break;
                }
            }
            if ($colMonth > 0 && $colMonth !== $lastMonth) {
                // 偶数月打标记：卡片窄时 CSS 隔月隐藏标签，免得挤成一团
                $even = ($colMonth % 2 === 0) ? ' data-m-even="1"' : '';
                $months .= '<span data-month="' . $colMonthKey . '"' . $even . '>' . $colMonth . '&#26376;</span>';
                $lastMonth = $colMonth;
            } else {
                $months .= '<span></span>';
            }
        }

        // 跨年占位：几乎透明，只为补齐周列
        if (!$inYear) {
            $cells .= "<i class='hm-cell hm-out' aria-hidden='true'></i>";
            continue;
        }
        // 本年还没到的日子（12 月下旬等）：浅色描边空格补齐整年，悬停能看到日期，
        // 不带 data-d 所以不可点选，免得右侧留一大片空白像没画完
        if ($fut) {
            $cells .= "<i class='hm-cell hm-fut' title='{$key} · 还没到' aria-hidden='true'></i>";
            continue;
        }
        // title/aria-label 兜底：JS 浮层没起来时悬停也能看到日期+次数，读屏也能念
        $label = "{$key} · {$n} 次访问";
        $cells .= "<i class='hm-cell hm-l{$lv}' data-d='{$key}' data-n='{$n}'"
                . " title='{$label}' role='img' aria-label='{$label}'></i>";
    }

    // 整年一屏：53 周全部摊进卡片宽度（CSS 用 1fr 自适应），不横滑；
    // 月份行与格子行共用同一套列宽所以永远对齐。--hm-cols 供 JS 就近判定参考。
    $cols = (int)ceil($span / 7);
    return "<div class='hm-wrap' style='--hm-cols:{$cols}'>"
         . "<div class='hm-head'><b>浏览热力图</b><span>{$year} 年 · {$total} 次访问</span></div>"
         . "<div class='hm-months' aria-hidden='true'>" . $months . "</div>"
         . "<div class='hm-grid'>" . $cells . "</div>"
         . "<div class='hm-legend'><span>少</span>"
         . "<i class='hm-cell hm-l0' aria-hidden='true'></i><i class='hm-cell hm-l1' aria-hidden='true'></i><i class='hm-cell hm-l2' aria-hidden='true'></i>"
         . "<i class='hm-cell hm-l3' aria-hidden='true'></i><i class='hm-cell hm-l4' aria-hidden='true'></i><span>多</span></div>"
         . "<div class='hm-read' aria-live='polite'>点一个格子看那天的访问次数</div>"
         . "</div>";
}
