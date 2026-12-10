<?php
/** 板块 HTML 渲染器：把 data/content.json 还原成 v25 页面结构 */
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/inc/ui.php';
require_once __DIR__ . '/inc/media.php';
require_once __DIR__ . '/inc/likes.php';
require_once __DIR__ . '/inc/markdown.php';

/** 解析雷达数据 "PHP:85" 每行一条 -> [["PHP",0.85],...] */
function parse_radar(string $s): array {
    $out = [];
    foreach (preg_split('/\r?\n/', $s) as $line) {
        $line = trim($line);
        if ($line === '' || strpos($line, ':') === false) continue;
        [$k, $v] = explode(':', $line, 2);
        $v = is_numeric($v) ? (float)$v : 0;
        if ($v > 1) $v = $v / 100;
        $out[] = [trim($k), max(0, min(1, $v))];
    }
    return $out;
}

/** 是否图片链接（http(s)://、//、/、./ 或图片后缀） */
function is_img_url(string $u): bool {
    return $u !== '' && (bool)preg_match('#^(https?:)?//|^/|^\./|\.(png|jpe?g|gif|webp|svg)$#i', $u);
}

/** 顶部 Logo：图片链接显示图片；未填 → 站点名首字 */
function logo_markup(array $s): string {
    $lg = trim((string)($s['logo'] ?? ''));
    if (is_img_url($lg)) {
        return "<img src='" . e(media_thumb($lg, 96)) . "' alt='logo'" . media_img_attrs_eager() . ">";
    }
    return e(mb_substr((string)($s['name'] ?? ''), 0, 1, 'UTF-8'));
}

/** 头像：图片链接优先（http/相对路径/文件名兼容 uploads/ 前缀），未填 → 头像文字，再未填 → 站点名首字 */
function avatar_markup(array $s): string {
    $im = trim((string)($s['avatar_img'] ?? ''));
    if ($im !== '') {
        if (preg_match('#^(https?:)?//|^/|^\./#i', $im)) {
            $src = $im;
        } else {
            $src = 'uploads/' . ltrim($im, '/');
        }
        return "<img src='" . e(media_thumb($src, 160)) . "' alt='avatar'" . media_img_attrs_eager() . ">";
    }
    $tx = trim((string)($s['avatar'] ?? ''));
    if ($tx !== '') return e($tx);
    return e(mb_substr((string)($s['name'] ?? ''), 0, 1, 'UTF-8'));
}

/** 板块标题头（支持后台「装修中心」里的自定义中英文标题） */
function sect_head(string $cn, string $en): string {
    $ui = (array)($GLOBALS['__dsjie_ui'] ?? []);
    $map = ['作品' => 'works', '笔记' => 'essays', '图库' => 'gallery', '动态' => 'updates',
            '友链' => 'friends', '友情链接' => 'friends', '下载' => 'downloads', '留言板' => 'guestbook',
            'App' => 'app', '版权' => 'copyright', '关于我' => 'about'];
    $key = $map[$cn] ?? '';
    if ($key !== '') {
        if (!empty($ui['titles'][$key])) $cn = (string)$ui['titles'][$key];
        if (!empty($ui['entitles'][$key])) $en = (string)$ui['entitles'][$key];
    }
    return "<div class='shead'><h2>" . e($cn) . "</h2><span>" . e($en) . "</span></div>";
}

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

/** 卡片底部一行：分类 / 标签 + 点赞（作品与笔记共用） */
function meta_line_html(array $item, string $type, string $likeType): string {
    $id = (string)($item['id'] ?? '');
    $cat = trim((string)($item['cat'] ?? ''));
    $tags = array_filter(array_map('trim', preg_split('/[,，]/u', (string)($item['tags'] ?? '')) ?: []));
    $out = '';
    if ($cat !== '') $out .= "<span class='mtag cat'>" . e($cat) . "</span>";
    foreach (array_slice($tags, 0, 3) as $t) $out .= "<span class='mtag'>" . e($t) . "</span>";
    if ($id !== '' && function_exists('like_button_html')) {
        $counts = like_counts($likeType);
        $out .= like_button_html($likeType, $id, (int)($counts[$id] ?? 0));
    }
    return $out !== '' ? "<div class='cardfoot'>" . $out . "</div>" : '';
}

/** 作品（卡片可跳转；封面：图片链接显示图，未填时显示标题首字） */
function render_works(array $d): string {
    $h = "<section class='sect'>" . sect_head('作品', 'WORKS');
    foreach (ordered_content_items($d, 'works') as $w) {
        $link = trim((string)($w['link'] ?? ''));
        $tag = $link !== '' ? 'a' : 'div';
        $attr = $link !== '' ? " href='" . e($link) . "' target='_blank' rel='noopener'" : '';
        $title = (string)($w['title'] ?? '');
        $pic = trim((string)($w['pic'] ?? ''));
        if (is_img_url($pic)) {
            $thumb = "<img src='" . e(media_thumb($pic, 640)) . "' alt='" . e($title) . "'" . media_img_attrs() . ">";
        } else {
            $thumb = '<span>' . e(mb_substr($title, 0, 1, 'UTF-8')) . '</span>';
        }
        $pin = !empty($w['pinned']) ? "<span class='pin-tag'>置顶</span>" : '';
        $meta = meta_line_html($w, 'works', 'works');
        $h .= "<{$tag} class='wcard'{$attr}><div class='wthumb'>" . $thumb . "</div>"
            . "<div class='winfo'><h3>" . $pin . e($title) . "</h3>"
            . "<p>" . e($w['desc'] ?? '') . "</p>"
            . "<span class='wtag'>" . e($w['tech'] ?? '') . "</span>" . $meta . "</div></{$tag}>";
    }
    if (strpos($h, "class='wcard'") === false) $h .= ui_section_empty('works');
    $h = fold_apply($h, 'wcard', 3);
    return $h . '</section>';
}

/** 随笔（整文随卡片隐藏携带，点击弹阅读器） */
function render_essays(array $d): string {
    $h = "<section class='sect'>" . sect_head('笔记', 'NOTES');
    $hasItems = false;
    foreach (ordered_content_items($d, 'essays') as $es) {
        $hasItems = true;
        $full = trim((string)($es['content'] ?? ''));
        $eid = (string)($es['id'] ?? '');
        $pin = !empty($es['pinned']) ? "<span class='pin-tag'>置顶</span>" : '';
        $solo = $eid !== ''
            ? "<a class='esolo' href='item.php?type=essays&amp;id=" . e($eid) . "' onclick='event.stopPropagation()' title='独立页面（可分享、能被搜索引擎单独收录）'>↗ 独立页</a>"
            : '';
        $h .= "<div class='ecard brand-watermark'>" . $solo . "<h3>" . $pin . e($es['title'] ?? '') . "</h3>"
            . "<p>" . e($es['excerpt'] ?? '') . "</p>"
            . "<span class='edate'>" . e($es['date'] ?? '') . "</span>"
            . "<span class='emore'>阅读全文 ›</span>"
            . ($full !== '' ? "<div class='efull md-body' hidden>" . md_render($full) . '</div>' : '')
            . meta_line_html($es, 'essays', 'essays')
            . '</div>';
    }
    if (!$hasItems) $h .= ui_section_empty('essays');
    $h = fold_apply($h, 'ecard', 3);
    return $h . '</section>';
}

/** 图库 */
function render_gallery(array $d): string {
    $h = "<section class='sect'>" . sect_head('图库', 'GALLERY') . "<div class='ggrid'>";
    foreach (ordered_content_items($d, 'gallery') as $g) {
        $cap = (string)($g['caption'] ?? '');
        $img = trim((string)($g['img'] ?? ''));
        $inner = $img !== ''
            ? "<div class='gimg'><img src='" . e(media_thumb($img, 720)) . "' alt='" . e($cap) . "'" . media_img_attrs() . "></div>"
            : "<div class='gimg'><span>" . e(mb_substr((string)($d['site']['name'] ?? 'D'), 0, 1, 'UTF-8')) . "</span></div>";
        $pin = !empty($g['pinned']) ? "<span class='pin-tag'>置顶</span>" : '';
        $h .= '<div class="gcell">' . $inner . '<p>' . $pin . e($cap) . '</p>'
            . "<span class='gdate'>" . e($g['date'] ?? '') . '</span></div>';
    }
    if (strpos($h, 'class="gcell"') === false) $h .= ui_section_empty('gallery');
    $h = fold_apply($h, 'gcell', 4);
    return $h . '</div></section>';
}