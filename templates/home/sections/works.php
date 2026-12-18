<?php
/** 首页板块模板：作品板块。改这个板块只开这一个文件；
 *  结构覆盖：复制到 custom/overrides/sections/works.php 后修改（升级不覆盖）。
 *  动态元素：.folded 折叠与「查看更多」按钮由 assets/js/home.js 处理。 */

/** 作品（卡片可跳转；封面：图片链接显示图，未填时显示标题首字） */
function render_works(array $d): string {
    $h = "<section class='sect'>" . sect_head('作品', 'WORKS');
    $hasItems = false;
    foreach (ordered_content_items($d, 'works') as $w) {
        $hasItems = true;
        $link = safe_link_url((string)($w['link'] ?? ''), true);
        $tag = $link !== '' ? 'a' : 'div';
        $attr = $link !== '' ? " href='" . e($link) . "' target='_blank' rel='noopener'" : '';
        $title = (string)($w['title'] ?? '');
        $pic = trim((string)($w['pic'] ?? ''));
        if (is_img_url($pic)) {
            $thumb = "<img src='" . e(media_thumb($pic, 640)) . "' alt='" . e($title) . "'" . media_img_attrs() . ">";
        } else {
            $thumb = '<span>' . e(mb_substr($title, 0, 1, 'UTF-8')) . '</span>';
        }
        $pin = content_badges_html($w);
        $meta = meta_line_html($w, 'works', 'works');
        $h .= "<{$tag} class='wcard' data-id='" . e((string)($w['id'] ?? '')) . "'{$attr}><div class='wthumb'>" . $thumb . "</div>"
            . "<div class='winfo'><h3>" . $pin . e($title) . "</h3>"
            . "<p>" . e($w['desc'] ?? '') . "</p>"
            . "<span class='wtag'>" . e($w['tech'] ?? '') . "</span>" . $meta . "</div></{$tag}>";
    }
    if (!$hasItems) $h .= ui_section_empty('works');
    $h = fold_apply($h, 'wcard', 3);
    return $h . '</section>';
}
