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
        $title = content_display_title($w);
        $pic = trim((string)($w['pic'] ?? ''));
        if (is_img_url($pic)) {
            $thumb = "<img src='" . e(media_thumb($pic, 640)) . "' alt='" . e($title) . "'" . media_img_attrs() . ">";
        } else {
            $thumb = '<span>' . e(mb_substr($title, 0, 1, 'UTF-8')) . '</span>';
        }
        $meta = meta_line_html($w, 'works', 'works');
        // 技术栈与分类/标签去重（如 tech=PHP 且标签也有 PHP 时只显示一次）；为空不输出空框
        $seen = [];
        foreach (array_merge([(string)($w['cat'] ?? '')], preg_split('/[,，]/u', (string)($w['tags'] ?? '')) ?: []) as $s) {
            $s = mb_strtolower(trim($s), 'UTF-8');
            if ($s !== '') $seen[$s] = true;
        }
        $techParts = [];
        foreach (preg_split('/[·・,，\/、|]+/u', (string)($w['tech'] ?? '')) ?: [] as $p) {
            $p = trim($p);
            if ($p === '' || isset($seen[mb_strtolower($p, 'UTF-8')])) continue;
            $seen[mb_strtolower($p, 'UTF-8')] = true;
            $techParts[] = $p;
        }
        $techHtml = $techParts ? "<span class='wtag'>" . e(implode(' · ', $techParts)) . "</span>" : '';
        $h .= "<{$tag} class='wcard' data-id='" . e((string)($w['id'] ?? '')) . "'{$attr}><div class='wthumb'>" . $thumb . "</div>"
            . "<div class='winfo'><h3>" . content_title_html($w) . "</h3>"
            . "<p>" . e($w['desc'] ?? '') . "</p>"
            . $techHtml . $meta . "</div></{$tag}>";
    }
    if (!$hasItems) $h .= ui_section_empty('works');
    $h = fold_apply($h, 'wcard', 3);
    return $h . '</section>';
}
