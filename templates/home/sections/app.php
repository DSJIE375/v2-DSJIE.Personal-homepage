<?php
/** 首页板块模板：App 下载板块。改这个板块只开这一个文件；
 *  结构覆盖：复制到 custom/overrides/sections/app.php 后修改（升级不覆盖）。
 *  动态元素：.folded 折叠与「查看更多」按钮由 assets/js/home.js 处理。 */

/** App 介绍和安装包下载 */
function render_app(array $d): string {
    $site = $d['site'] ?? [];
    $rawTitle = trim((string)($site['app_title'] ?? ''));
    $title = $rawTitle !== '' ? $rawTitle : '我的 App';
    $version = trim((string)($site['app_version'] ?? ''));
    $intro = trim((string)($site['app_intro'] ?? ''));
    $usage = preg_split('/\r\n|\r|\n/', trim((string)($site['app_use'] ?? '')));
    $file = safe_link_url(trim((string)($site['app_file'] ?? '')));
    $size = trim((string)($site['app_size'] ?? ''));

    if (preg_match('#^files/(?!.*(?:^|/)\.\.(?:/|$))[A-Za-z0-9._/-]+$#', $file)) {
        $filesRoot = realpath(__DIR__ . '/../../../files');
        $fullPath = realpath(__DIR__ . '/../../../' . str_replace('/', DIRECTORY_SEPARATOR, $file));
        if ($filesRoot !== false && $fullPath !== false
            && strpos($fullPath, $filesRoot . DIRECTORY_SEPARATOR) === 0 && is_file($fullPath)) {
            $bytes = filesize($fullPath);
            if ($bytes !== false) $size = format_file_size((int)$bytes);
        }
    }

    $usageItems = '';
    foreach ($usage as $item) {
        $item = trim($item);
        if ($item !== '') $usageItems .= '<li>' . e($item) . '</li>';
    }
    /* 名称/版本/介绍/用途/安装包全空 = 还没发布：走统一空状态并打
       data-dsjie-empty="app" 标记，build_sections 据此自动隐藏（与作品等同一口径）；
       关自动隐藏/装修预览时看到空状态盒。只填了名称也算有内容，照常出卡片。 */
    if ($rawTitle === '' && $version === '' && $intro === '' && $usageItems === '' && $file === '') {
        return "<section class='sect'>" . sect_head('App 下载', 'APP') . ui_section_empty('app') . '</section>';
    }
    $download = $file !== ''
        ? "<button class='dbtn app-download' type='button' data-url='" . e($file) . "' data-name='" . e($title) . " 安装包'>立即下载</button>"
        : "<button class='dbtn app-download' type='button' disabled>安装包暂未提供</button>";

    return "<section class='sect'>" . sect_head('App 下载', 'APP')
        . "<div class='app-card'><div class='app-head'><div class='app-icon' aria-hidden='true'>"
        . "<svg viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.7' stroke-linecap='round' stroke-linejoin='round'><rect x='5' y='2.5' width='14' height='19' rx='3'/><path d='M9 5.5h6M11 18.5h2'/></svg>"
        . "</div><div class='app-title-wrap'><span class='app-kicker'>PERSONAL APP</span><h3>" . e($title) . "</h3>"
        . ($version !== '' ? "<span class='app-version'>版本 " . e($version) . '</span>' : '')
        . "</div></div><div class='app-details'><article><h4>应用介绍</h4><p>"
        . ($intro !== '' ? nl2br(e($intro)) : '暂无介绍。')
        . "</p></article><article><h4>应用用途</h4>"
        . ($usageItems !== '' ? '<ul>' . $usageItems . '</ul>' : '<p>暂无说明。</p>')
        . "</article></div><div class='app-download-row'><div class='app-file-meta'><span>安装包大小</span><strong>"
        . ($size !== '' ? e($size) : '暂未提供')
        . "</strong></div>" . $download . '</div></div></section>';
}
