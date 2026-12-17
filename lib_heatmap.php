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
    $f     = __DIR__ . '/data/visits.php';
    $cache = __DIR__ . '/data/heatmap_cache.json';
    $vm    = is_file($f) ? filemtime($f) : 0;
    if (is_file($cache)) {
        $rawCache = preg_replace('/^<\?php exit;\/\//', '', (string)file_get_contents($cache));
        $c = json_decode((string)$rawCache, true);
        if (is_array($c) && (($c['gen'] ?? 0) > time() - 600) && (($c['vm'] ?? -1) === $vm)) {
            return $c['days'] ?? [];
        }
    }
    $days = [];
    if (is_file($f)) {
        foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $p = strpos($line, '{');
            if ($p === false) continue;
            $j = json_decode(substr($line, $p), true);
            $t = is_array($j) ? (string)($j['t'] ?? '') : '';
            if (strlen($t) >= 10) {
                $d        = substr($t, 0, 10);
                $days[$d] = ($days[$d] ?? 0) + 1;
            }
        }
        ksort($days);
    }
    $cacheJson = json_encode(['gen' => time(), 'vm' => $vm, 'days' => $days], JSON_UNESCAPED_UNICODE);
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
                $months .= '<span data-month="' . $colMonthKey . '">' . $colMonth . '&#26376;</span>';
                $lastMonth = $colMonth;
            } else {
                $months .= '<span></span>';
            }
        }

        // 跨年占位 / 未来日期：淡色空格，不带数据属性（不可点选）
        if (!$inYear || $fut) {
            $cells .= "<i class='hm-cell hm-fut'></i>";
            continue;
        }
        $cells .= "<i class='hm-cell hm-l{$lv}' data-d='{$key}' data-n='{$n}'></i>";
    }

    return "<div class='hm-wrap'>"
         . "<div class='hm-head'><b>浏览热力图</b><span>{$year} 年 · {$total} 次访问</span></div>"
         . "<div class='hm-scroll'>"
         . "<div class='hm-months'>" . $months . "</div>"
         . "<div class='hm-grid'>" . $cells . "</div>"
         . "</div>"
         . "<div class='hm-legend'><span>少</span>"
         . "<i class='hm-cell hm-l0'></i><i class='hm-cell hm-l1'></i><i class='hm-cell hm-l2'></i>"
         . "<i class='hm-cell hm-l3'></i><i class='hm-cell hm-l4'></i><span>多</span></div>"
         . "<div class='hm-read'></div>"
         . "</div>";
}
