<?php
/** 首页板块模板：图库板块。改这个板块只开这一个文件；
 *  结构覆盖：复制到 custom/overrides/sections/gallery.php 后修改（升级不覆盖）。
 *  动态元素：.folded 折叠与「查看更多」按钮由 assets/js/home.js 处理。 */

/** 图库 */
function render_gallery(array $d): string {
    require_once __DIR__ . '/../../../inc/exif.php';
    $cells = '';
    foreach (ordered_content_items($d, 'gallery') as $g) {
        $cap = (string)($g['caption'] ?? '');
        $img = trim((string)($g['img'] ?? ''));
        $inner = $img !== ''
            ? "<div class='gimg'><img src='" . e(media_thumb($img, 720)) . "' alt='" . e($cap) . "'" . media_img_attrs() . "></div>"
            : "<div class='gimg'><span>" . e(mb_substr((string)($d['site']['name'] ?? 'D'), 0, 1, 'UTF-8')) . "</span></div>";
        $pin = content_badges_html($g);
        $exif = $img !== '' ? exif_line_for_image($img) : '';
        $cells .= '<div class="gcell" data-id="' . e((string)($g['id'] ?? '')) . '"' . ($exif !== '' ? ' data-exif="' . e($exif) . '"' : '') . '>' . $inner . '<p>' . $pin . e($cap) . '</p>'
            . "<span class='gdate'>" . e($g['date'] ?? '') . '</span></div>';
    }
    $h = "<section class='sect'>" . sect_head('图库', 'GALLERY');
    /* 空状态不进 .ggrid（双列容器）：在里面会被压成左半宽，关自动隐藏时尤其明显 */
    if ($cells === '') return $h . ui_section_empty('gallery') . '</section>';
    return $h . fold_apply("<div class='ggrid'>" . $cells . '</div>', 'gcell', 4) . '</section>';
}
