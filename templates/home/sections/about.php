<?php
/** 首页板块模板：关于我板块。改这个板块只开这一个文件；
 *  结构覆盖：复制到 custom/overrides/sections/about.php 后修改（升级不覆盖）。
 *  动态元素：.folded 折叠与「查看更多」按钮由 assets/js/home.js 处理。 */

/** 关于我 */
function render_about(array $d): string {
    $a = $d['about'];
    $intro = trim((string)($a['intro'] ?? ''));
    $intro = strip_tags($intro, '<strong><em><br><a><code>');
    $skills = '';
    $skillNames = [];
    foreach (parse_radar((string)($a['radar'] ?? '')) as $point) {
        $sk = trim((string)($point[0] ?? ''));
        if ($sk !== '' && !in_array($sk, $skillNames, true)) $skillNames[] = $sk;
    }
    foreach ($skillNames as $sk) {
        $skills .= '<span class="sk">' . e($sk) . '</span>';
    }
    return "<section class='sect'>" . sect_head('关于我', 'INTRO')
         . "<p class='para'>" . $intro . "</p>"
         . "<div class='skwrap'>" . $skills . "</div><div class='radar'></div>". render_heatmap_html() ."</section>";
}
