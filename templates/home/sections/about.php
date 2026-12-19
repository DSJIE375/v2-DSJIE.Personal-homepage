<?php
/** 首页板块模板：关于我板块。改这个板块只开这一个文件；
 *  结构覆盖：复制到 custom/overrides/sections/about.php 后修改（升级不覆盖）。
 *  动态元素：.folded 折叠与「查看更多」按钮由 assets/js/home.js 处理。
 *  地图距离入口在左侧资料栏按钮组（templates/home/sidebar.php），不在本板块。 */

/** 关于我 */
function render_about(array $d): string {
    $a = $d['about'];
    $intro = trim((string)($a['intro'] ?? ''));
    $intro = sanitize_simple_html($intro);
    $skills = '';
    $skillNames = [];
    foreach (parse_radar((string)($a['radar'] ?? '')) as $point) {
        $sk = trim((string)($point[0] ?? ''));
        if ($sk !== '' && !in_array($sk, $skillNames, true)) $skillNames[] = $sk;
    }
    foreach ($skillNames as $sk) {
        $skills .= '<span class="sk">' . e($sk) . '</span>';
    }
    /* 简介和技能都空 = 空板块：输出统一空状态并打 data-dsjie-empty="about" 标记，
       build_sections 据此自动隐藏（与作品/笔记等同一口径）；关自动隐藏/装修预览时
       看到的是空状态盒而不是一片空白。热力图不算「关于」内容，照常跟在后面。 */
    $introText = trim(str_replace("\xc2\xa0", ' ', strip_tags($intro)));
    if ($introText === '' && $skillNames === []) {
        $empty = ui_empty_block('还没有自我介绍', '简介和技能添加后会显示在这里。');
        $empty = str_replace('<div class="stbox st-empty"',
            '<div class="stbox st-empty" data-dsjie-empty="about"', $empty);
        return "<section class='sect'>" . sect_head('关于我', 'INTRO')
             . $empty . render_heatmap_html() . "</section>";
    }
    return "<section class='sect'>" . sect_head('关于我', 'INTRO')
         . "<p class='para'>" . $intro . "</p>"
         . "<div class='skwrap'>" . $skills . "</div><div class='radar'></div>"
         . render_heatmap_html() . "</section>";
}
