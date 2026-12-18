<?php
/** 首页板块模板：动态板块。改这个板块只开这一个文件；
 *  结构覆盖：复制到 custom/overrides/sections/updates.php 后修改（升级不覆盖）。
 *  动态元素：.folded 折叠与「查看更多」按钮由 assets/js/home.js 处理。 */

/** 动态 */
function render_updates(array $d): string {
    $h = "<section class='sect'>" . sect_head('动态', 'UPDATES') . "<div class='timeline'>";
    $hasItems = false;
    foreach (ordered_content_items($d, 'updates') as $u) {
        $hasItems = true;
        $pin = content_badges_html($u);
        $h .= "<div class='tlitem' data-id='" . e((string)($u['id'] ?? '')) . "'><span class='tldate'>" . e(str_replace('.', '-', (string)($u['date'] ?? ''))) . '</span>'
            . '<div class="tlbody"><h4>' . $pin . e($u['title'] ?? '') . '</h4>'
            . '<p>' . e($u['text'] ?? '') . '</p></div></div>';
    }
    if (!$hasItems) $h .= ui_section_empty('updates');
    $h = fold_apply($h, 'tlitem', 5);
    return $h . '</div></section>';
}
