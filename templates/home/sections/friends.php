<?php
/** 首页板块模板：友情链接板块。改这个板块只开这一个文件；
 *  结构覆盖：复制到 custom/overrides/sections/friends.php 后修改（升级不覆盖）。
 *  动态元素：.folded 折叠与「查看更多」按钮由 assets/js/home.js 处理。 */

/** 友情链接（头像字段填图片链接 → 显示图片；留单字 → 显示文字；空 → 取首字） */
function render_friends(array $d): string {
    $h = "<section class='sect'>" . sect_head('友情链接', 'FRIENDS') . "<div class='friends'>";
    $hasItems = false;
    foreach (ordered_content_items($d, 'friends') as $fr) {
        $hasItems = true;
        $name = (string)($fr['name'] ?? '');
        $av = trim((string)($fr['avatar'] ?? ''));
        $url = safe_link_url((string)($fr['url'] ?? ''), true);
        if ($url === '') $url = '#';
        if ($av === '') {
            $avh = e(mb_substr($name, 0, 1, 'UTF-8'));
        } elseif (preg_match('#^(https?:)?//|^/|^\./|\.(png|jpe?g|gif|webp|svg)$#i', $av)) {
            $avh = "<img src='" . e(media_thumb($av, 96)) . "' alt='" . e($name) . "'" . media_img_attrs() . ">";
        } else {
            $avh = e($av);
        }
        $h .= "<a class='fcard brand-watermark' data-id='" . e((string)($fr['id'] ?? '')) . "' href='" . e($url) . "' target='_blank' rel='noopener'>"
            . "<span class='favatar'>" . $avh . '</span>'
            . '<div class="finfo"><h4>' . content_badges_html($fr) . e($name) . '</h4>'
            . '<p>' . e($fr['desc'] ?? '') . '</p></div></a>';
    }
    if (!$hasItems) $h .= ui_section_empty('friends');
    $h = fold_apply($h, 'fcard', 6);
    $h .= feat_friend_feed_html(ordered_content_items($d, 'friends'));
    $h .= "<div class='apply-cta'><a href='friend-apply.php'><span class='plus'>＋</span> 申请友链</a><small>填站点名和网址，站长审核通过后会自动出现在这里</small></div>";
    return $h . '</div></section>';
}
