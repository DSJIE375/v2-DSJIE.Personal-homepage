<?php
/** 首页板块模板：动态板块。改这个板块只开这一个文件；
 *  结构覆盖：复制到 custom/overrides/sections/updates.php 后修改（升级不覆盖）。
 *  动态元素：.folded 折叠与「查看更多」按钮由 assets/js/home.js 处理。 */

/** 动态 */
function render_updates(array $d): string {
    $items = '';
    foreach (ordered_content_items($d, 'updates') as $u) {
        $pin = content_badges_html($u);
        $items .= "<div class='tlitem' data-id='" . e((string)($u['id'] ?? '')) . "'><span class='tldate'>" . e(str_replace('.', '-', (string)($u['date'] ?? ''))) . '</span>'
            . '<div class="tlbody"><h4>' . $pin . e($u['title'] ?? '') . '</h4>'
            . '<p>' . e($u['text'] ?? '') . '</p></div></div>';
    }
    $h = "<section class='sect'>" . sect_head('动态', 'UPDATES');
    /* 空状态不进 .timeline：否则空盒挂在时间轴竖线旁，像一条假动态 */
    if ($items === '') return $h . ui_section_empty('updates') . '</section>';
    return $h . fold_apply("<div class='timeline'>" . $items . '</div>', 'tlitem', 5) . '</section>';
}
