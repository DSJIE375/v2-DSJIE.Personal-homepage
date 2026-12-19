<?php
/** 访问热力图 v3 —— 生成 GitHub 风格年度访问矩阵（1月→12月）
 *  数据源：lib_visits.php 的按天聚合 data/visit_days.php（真人访问，爬虫不计），
 *  与侧栏「累计浏览」、年度回顾访问卡读同一份，三处数字天然对齐；
 *  原始日志归档覆盖/按保留期清理都不影响聚合，不再从日志重算。
 *  格子携带 data-d/data-n 供 assets/js/heatmap.js 交互（悬停浮层 / 点选读数）使用
 */
require_once __DIR__ . '/lib_visits.php';
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath((string)$_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

function heatmap_daily_counts(): array
{
    // 与侧栏「累计浏览」、年度回顾访问卡同一数据源（visit_days 按天聚合，
    // 只算真人）；聚合文件很小，直接读，不再扫日志也不用缓存，
    // 免得缓存/日志清理让三处数字各说各话。
    return visit_days_load();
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
