<?php
/** 首页板块模板：版权板块。改这个板块只开这一个文件；
 *  结构覆盖：复制到 custom/overrides/sections/copyright.php 后修改（升级不覆盖）。
 *  动态元素：.folded 折叠与「查看更多」按钮由 assets/js/home.js 处理。 */

/** 版权模块（将原页脚版权迁移到单独板块展示） */
function render_copyright(array $d): string {
    $footer = trim((string)($d['site']['footer'] ?? ''));
    $site = (array)($d['site'] ?? []);
    $privacyTitle = trim((string)($site['privacy_footer_title'] ?? '')) ?: '隐私说明与数据使用';
    $privacyDesc = array_key_exists('privacy_footer_desc', $site)
        ? trim((string)$site['privacy_footer_desc'])
        : (string)site_defaults()['privacy_footer_desc'];
    $boxes = '';
    if ($footer !== '') {
        $items = preg_split('/\R/u', $footer, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $items = array_values(array_filter(array_map('trim', $items), static function ($item) {
            return $item !== '';
        }));
        $items = array_reverse($items);
        foreach ($items as $item) {
            $item = sanitize_simple_html($item);
            $boxes .= "<div class='copybox brand-watermark'><p>" . $item . '</p></div>';
        }
    } else {
        // 页脚版权没填：走统一空状态；下面的隐私说明入口照常保留。
        // 注意 copyright 不进空板块自动隐藏名单（helpers.php），否则会把隐私入口一起藏掉。
        $boxes .= ui_section_empty('copyright');
    }
    // 隐私说明固定入口：写在版权板块里，站长改页脚也不会把它弄丢
    $boxes .= "<div class='copybox copylinks brand-watermark'><p><a href='privacy.php'>" . e($privacyTitle) . '</a>'
            . ($privacyDesc !== '' ? '<span> · ' . e($privacyDesc) . '</span>' : '') . '</p></div>';
    return "<section class='sect'>" . sect_head('版权', 'COPYRIGHT') . $boxes . '</section>';
}
