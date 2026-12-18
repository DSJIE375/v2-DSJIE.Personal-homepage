<?php
/** 首页板块模板：笔记板块。改这个板块只开这一个文件；
 *  结构覆盖：复制到 custom/overrides/sections/essays.php 后修改（升级不覆盖）。
 *  动态元素：.folded 折叠与「查看更多」按钮由 assets/js/home.js 处理。 */

/** 随笔（整文随卡片隐藏携带，点击弹阅读器） */
function render_essays(array $d): string {
    $h = "<section class='sect'>" . sect_head('笔记', 'NOTES');
    $hasItems = false;
    foreach (ordered_content_items($d, 'essays') as $es) {
        $hasItems = true;
        $full = trim((string)($es['content'] ?? ''));
        $eid = (string)($es['id'] ?? '');
        $pin = content_badges_html($es);
        $solo = $eid !== ''
            ? "<a class='esolo' href='item.php?type=essays&amp;id=" . e($eid) . "' onclick='event.stopPropagation()' title='独立页面（可分享、能被搜索引擎单独收录）'>↗ 独立页</a>"
            : '';
        $h .= "<div class='ecard brand-watermark' data-id='" . e($eid) . "'>" . $solo . "<h3>" . $pin . e($es['title'] ?? '') . "</h3>"
            . "<p>" . e($es['excerpt'] ?? '') . "</p>"
            . "<span class='edate'>" . e($es['date'] ?? '') . "</span>"
            . "<span class='emore'>阅读全文 ›</span>"
            . ($full !== '' ? "<div class='efull md-body' hidden>" . feat_essay_body_html($d, $es) . '</div>' : '')
            . meta_line_html($es, 'essays', 'essays')
            . '</div>';
    }
    if (!$hasItems) $h .= ui_section_empty('essays');
    $h = fold_apply($h, 'ecard', 3);
    return $h . '</section>';
}
