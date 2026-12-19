<?php
/**
 * 首页模板公共助手（templates/home/helpers.php）
 * 原 render.php / render2.php 的公共函数搬到这里；旧文件保留薄包装，
 * 函数名不变，admin/inc 等域外引用无需改动。
 */
require_once __DIR__ . '/../../lib.php';
require_once __DIR__ . '/../../inc/ui.php';
require_once __DIR__ . '/../../inc/media.php';
require_once __DIR__ . '/../../inc/likes.php';
require_once __DIR__ . '/../../inc/markdown.php';

/**
 * 模板覆盖解析：custom/overrides/<name>.php 存在则优先（升级永不覆盖 custom/），
 * 否则用 templates/home/<name>.php。$name 如 'layout'、'sidebar'、'sections/works'。
 * 覆盖板块模板时必须定义与默认模板同名的 render_* 函数，见 custom/overrides/README.md。
 */
function home_template_path(string $name): string {
    $override = __DIR__ . '/../../custom/overrides/' . $name . '.php';
    if (is_file($override)) return $override;
    return __DIR__ . '/' . $name . '.php';
}

/**
 * 草稿/定时过滤（前台渲染层）：status=draft 或 publish_at 在未来的条目不出现在首页。
 * setup.php 在 sched_filter_data() 之后再调用本函数兜底（覆盖 friends 等全部内容类型）。
 * 注意：RSS(feed.php)/搜索(search.php)/sitemap 在本文件域外，需同样过滤，见交付报告衔接点。
 */
function home_filter_unpublished(array $data): array {
    $types = ['works', 'essays', 'gallery', 'updates', 'downloads', 'friends'];
    foreach ($types as $type) {
        if (empty($data[$type]) || !is_array($data[$type])) continue;
        $data[$type] = array_values(array_filter($data[$type], static function ($item) {
            if (!is_array($item)) return false;
            if (strtolower(trim((string)($item['status'] ?? ''))) === 'draft') return false;
            $at = trim((string)($item['publish_at'] ?? ''));
            if ($at !== '') {
                $ts = strtotime(str_replace(['/', '.'], '-', $at));
                if ($ts !== false && $ts > time()) return false;
            }
            return true;
        }));
    }
    return $data;
}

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

/**
 * 给站内相对地址补路径前缀（后台在 admin/ 子目录里传 '../'，前台传 ''）。
 * 外链 / 协议相对 / 根绝对路径 / data: / 已带 ../ 的地址原样返回；
 * media_thumb 生成的 thumb.php?… 与 uploads/… 这类相对地址才补前缀。
 */
function markup_src_prefix(string $src, string $prefix): string {
    if ($prefix === '' || $src === '') return $src;
    if (preg_match('#^(https?:)?//|^/|^data:|^\.\./#i', $src)) return $src;
    return $prefix . preg_replace('#^\./#', '', $src);
}

/** 顶部 Logo：图片链接显示图片；未填 → 站点名首字。$prefix 为所在目录相对站点根的前缀（后台 '../'） */
function logo_markup(array $s, string $prefix = ''): string {
    $lg = trim((string)($s['logo'] ?? ''));
    if (is_img_url($lg)) {
        // 字母兜底默认隐藏（内联样式，不依赖外部 CSS 缓存），仅图片加载失败时显示
        $initial = '<span class="logo-initial" style="display:none">' . e(mb_substr((string)($s['name'] ?? ''), 0, 1, 'UTF-8')) . '</span>';
        return $initial . "<img src='" . e(markup_src_prefix(media_thumb($lg, 96), $prefix)) . "' alt='' onerror=\"var p=this.previousElementSibling;if(p)p.style.setProperty('display','inline','important');this.remove()\"" . media_img_attrs_eager() . ">";
    }
    return e(mb_substr((string)($s['name'] ?? ''), 0, 1, 'UTF-8'));
}

/** 头像：图片链接优先（http/相对路径/文件名兼容 uploads/ 前缀），未填 → 头像文字，再未填 → 站点名首字。$prefix 同 logo_markup */
function avatar_markup(array $s, string $prefix = ''): string {
    $im = trim((string)($s['avatar_img'] ?? ''));
    $tx = trim((string)($s['avatar'] ?? ''));
    // 示例默认 logo + 文字头像：文字优先（与 setup.php 一致）
    if ($tx !== '' && strpos($im, 'assets/brand/dsjie-logo') !== false) $im = '';
    if ($im !== '' && safe_link_url($im) === '') $im = '';
    if ($im !== '') {
        if (preg_match('#^(https?:)?//|^/|^data:|^\.\./#i', $im)) {
            $src = $im;
        } elseif (preg_match('#^\./#', $im) || strpos($im, '/') !== false) {
            // 已带目录的相对路径（./uploads/x.jpg、uploads/x.jpg）按站点根相对处理
            $src = preg_replace('#^\./#', '', $im);
        } else {
            $src = 'uploads/' . ltrim($im, '/');
        }
        // 字母兜底默认隐藏（内联样式，不依赖外部 CSS 缓存），仅图片加载失败时显示
        $fallback = $tx !== '' ? $tx : mb_substr((string)($s['name'] ?? ''), 0, 1, 'UTF-8');
        $initial = '<span class="avatar-initial" style="display:none">' . e($fallback) . '</span>';
        return $initial . "<img src='" . e(markup_src_prefix(media_thumb($src, 160), $prefix)) . "' alt='" . e((string)($s['name'] ?? '')) . "' onerror=\"var p=this.previousElementSibling;if(p)p.style.setProperty('display','inline','important');this.remove()\"" . media_img_attrs_eager() . ">";
    }
    if ($tx !== '') return e($tx);
    return e(mb_substr((string)($s['name'] ?? ''), 0, 1, 'UTF-8'));
}

/** 地图距离入口（侧栏按钮组内，与联系/博客按钮同宽同风格；
 *  装修中心「地图」区开启且经纬度合法才显示；点击由 assets/js/map.js 处理） */
function render_map_button(array $site): string {
    $map = function_exists('site_map_config') ? site_map_config($site) : null;
    if ($map === null) return '';
    $label = '看看我们相距多远';
    return "<button type='button' class='contact map-open-btn' data-map-open title='" . e($label) . "'>"
        . "<svg viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.7' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'>"
        . "<path d='M12 21s-7-5.6-7-11a7 7 0 0 1 14 0c0 5.4-7 11-7 11z'/><circle cx='12' cy='10' r='2.6'/></svg>"
        . "<span class='map-open-label'>" . e($label) . "</span></button>";
}

/** 板块标题头（支持后台「装修中心」里的自定义中英文标题） */
function sect_head(string $cn, string $en): string {
    $ui = (array)($GLOBALS['__dsjie_ui'] ?? []);
    $map = ['作品' => 'works', '笔记' => 'essays', '图库' => 'gallery', '动态' => 'updates',
            '友链' => 'friends', '友情链接' => 'friends', '下载' => 'downloads', '留言板' => 'guestbook',
            'App' => 'app', 'App 下载' => 'app', '版权' => 'copyright', '关于我' => 'about', '年度回顾' => 'year', '回顾' => 'year'];
    $key = $map[$cn] ?? '';
    if ($key !== '') {
        if (!empty($ui['titles'][$key])) $cn = (string)$ui['titles'][$key];
        if (!empty($ui['entitles'][$key])) $en = (string)$ui['entitles'][$key];
    }
    return "<div class='shead'><h2>" . e($cn) . "</h2><span>" . e($en) . "</span></div>";
}

/** 标题前角标：置顶 / 精选（各板块共用，样式在 components.css 末尾） */
function content_badges_html(array $item): string {
    $out = '';
    if (!empty($item['pinned'])) $out .= "<span class='pin-tag'>置顶</span>";
    if (!empty($item['featured'])) $out .= "<span class='featured-tag'>精选</span>";
    return $out;
}

/**
 * 内容显示标题：角标已单独显示，标题里重复写的「置顶 / 精选 + 分隔符」
 * 不再重复出现；历史数据标题以「·」等分隔符开头时也去掉，
 * 避免看起来像标题前半截被置顶角标吃掉。分享卡与卡片共用同一口径。
 */
function content_display_title(array $item): string {
    $title = trim((string)($item['title'] ?? ($item['caption'] ?? '')));
    if (!empty($item['pinned'])) {
        $title = (string)preg_replace('/^置顶\s*[·•|｜:：\-–—]\s*/u', '', $title);
    }
    if (!empty($item['featured'])) {
        $title = (string)preg_replace('/^精选\s*[·•|｜:：\-–—]\s*/u', '', $title);
    }
    return trim((string)preg_replace('/^[·•|｜:：\-–—]+\s*/u', '', $title));
}

/** 角标 + 标题：标题独立成 span，换行时不与角标挤成一团 */
function content_title_html(array $item): string {
    return content_badges_html($item)
        . "<span class='content-title-text'>" . e(content_display_title($item)) . '</span>';
}

/** 卡片底部一行：分类 / 标签 + 点赞 + 分享（作品与笔记共用） */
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
    if ($id !== '') {
        // 分享按钮：用 span 是为了能嵌在作品卡片的链接里；点击由 assets/js/share.js 接管
        $desc = trim((string)($item['excerpt'] ?? ($item['desc'] ?? '')));
        $out .= "<span class='sharebtn' role='button' tabindex='0' aria-label='分享'"
            . " data-share-type='" . e($type) . "' data-share-id='" . e($id) . "'"
            . " data-share-title='" . e(content_display_title($item)) . "'"
            . " data-share-desc='" . e(mb_substr($desc, 0, 120, 'UTF-8') . (mb_strlen($desc, 'UTF-8') > 120 ? '…' : '')) . "'"
            . " data-share-date='" . e(content_date_display($item['date'] ?? '')) . "'>"
            . "<svg viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.7' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'>"
            . "<circle cx='6' cy='12' r='2.6'/><circle cx='17.5' cy='5.5' r='2.6'/><circle cx='17.5' cy='18.5' r='2.6'/>"
            . "<path d='M8.3 10.8 15.2 6.7M8.3 13.2l6.9 4.1'/></svg>分享</span>";
    }
    return $out !== '' ? "<div class='cardfoot'>" . $out . "</div>" : '';
}

/** 板块渲染器（下）：下载 / 留言板 / 动态 / 友链 + 板块总装 */

function fold_apply(string $h, string $tag, int $limit): string {
    $total = substr_count($h, $tag);
    if ($total <= $limit) return $h;

    // 低配主机没装 dom 扩展时的兜底：按 class 属性计数，给超出的条目补 folded
    if (!class_exists('DOMDocument')) {
        $idx = 0;
        return (string)preg_replace_callback('/class=(["\'])([^"\']*)\1/', static function ($m) use ($tag, $limit, &$idx) {
            $classes = preg_split('/\s+/', trim($m[2])) ?: [];
            if (in_array($tag, $classes, true)) {
                if ($idx >= $limit) {
                    $classes[] = 'folded';
                    return 'class=' . $m[1] . trim(implode(' ', $classes)) . $m[1];
                }
                $idx++;
            }
            return $m[0];
        }, $h);
    }

    $dom = new DOMDocument();
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="UTF-8">' . $h, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);

    $nodes = $dom->getElementsByTagName('*');
    $idx = 0;
    foreach ($nodes as $node) {
        if (!$node->hasAttribute('class')) continue;
        $classes = preg_split('/\s+/', trim($node->getAttribute('class')));
        if (!in_array($tag, $classes, true)) continue;
        if ($idx >= $limit) {
            $classes[] = 'folded';
            $node->setAttribute('class', trim(implode(' ', $classes)));
        }
        $idx++;
    }

    $body = $dom->getElementsByTagName('body')->item(0);
    if (!$body) return $dom->saveHTML();
    $inner = '';
    foreach ($body->childNodes as $child) {
        $inner .= $dom->saveHTML($child);
    }
    return $inner;
}

/** 格式化文件大小 */
function format_file_size(int $bytes): string {
    return $bytes >= 1048576
        ? round($bytes / 1048576, 1) . ' MB'
        : ($bytes >= 1024 ? (int)ceil($bytes / 1024) . ' KB' : $bytes . ' B');
}

/** 全部板块（顺序固定，与导航 data-i 一一对应；后台装修中心可隐藏任意板块，含「关于」） */
function build_sections(array $d): array {
    $ui = (array)($GLOBALS['__dsjie_ui'] ?? []);
    $hide = (array)($ui['hide'] ?? []);
    $all = [
        'about'     => 'render_about',
        'works'     => 'render_works',
        'essays'    => 'render_essays',
        'gallery'   => 'render_gallery',
        'updates'   => 'render_updates',
        'friends'   => 'render_friends',
        'downloads' => 'render_downloads',
        'guestbook' => 'render_guestbook',
        'app'       => 'render_app',
        'year'      => 'render_year',
        'copyright' => 'render_copyright',
    ];
    $yearOn = (string)($d['site']['year_review_enabled'] ?? '1') !== '0';
    /* B9 空板块自动隐藏（默认开，site.auto_hide_empty=0 关闭；装修中心有提示）：
       内容型板块渲染出空状态时整板块不进导航，避免新站一排空板块 */
    $autoHideEmpty = (string)($d['site']['auto_hide_empty'] ?? '1') !== '0';
    // 装修预览里不自动隐藏：只有草稿的板块站长也要能看见、能点进去检查
    $isPreview = !empty($_GET['preview']);
    if ($isPreview) $autoHideEmpty = false;
    /* 友链不进自动隐藏：空友链时「申请友链」入口必须留着，不然新站永远收不到第一条。
       版权也不进：版权板块里有固定的隐私说明入口，自动隐藏会把隐私入口一起藏掉，
       页脚没填时只显示空状态盒（手动勾选隐藏版权仍可，站长自己的选择）。
       about（简介/技能全空）、app（名称/版本/介绍/用途/安装包全空）、year（全 0）
       与内容型板块同一口径自动隐藏。 */
    $emptyable = ['about','works','essays','gallery','updates','downloads','app','year'];
    /* 预览草稿提示：草稿/定时条目装配阶段已被 setup.php 过滤，预览里只剩空壳，
       站长容易误以为内容丢了。setup.php 提前数好未发布条数放全局，预览时在板块
       末尾标注（只报条数不露标题；公开页不输出）。 */
    $unpub = $isPreview ? (array)($GLOBALS['__dsjie_unpublished_counts'] ?? []) : [];
    $out = [];
    foreach ($all as $id => $fn) {
        if ($id === 'year' && !$yearOn) continue;
        if (in_array($id, $hide, true)) continue;
        $html = $fn($d);
        $isEmpty = strpos($html, 'data-dsjie-empty="' . $id . '"') !== false;
        if ($autoHideEmpty && in_array($id, $emptyable, true) && $isEmpty) continue;
        $n = (int)($unpub[$id] ?? 0);
        if ($n > 0) {
            $note = $isEmpty
                ? '预览提示：有 ' . $n . ' 条草稿/定时内容未发布，访客暂时看不到。'
                : '预览提示：另有 ' . $n . ' 条草稿/定时内容未发布。';
            $noteHtml = "<p style='margin:14px 0 0;text-align:center;font-size:13px;line-height:1.7;color:var(--t3)'>" . e($note) . '</p>';
            $pos = strrpos($html, '</section>');
            $html = $pos === false ? $html . $noteHtml
                : substr($html, 0, $pos) . $noteHtml . substr($html, $pos);
        }
        $out[] = ['id' => $id, 'html' => $html];
    }
    /* 兜底：板块全被隐藏/空隐藏时首页不能只剩空壳（导航与首屏都按至少一个板块写），
       此时把「关于」放回来，哪怕它被勾了隐藏或简介为空。 */
    if ($out === []) $out[] = ['id' => 'about', 'html' => render_about($d)];
    return $out;
}
