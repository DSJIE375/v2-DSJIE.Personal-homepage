<?php
/** 主题主色 → 整套色板派生：一个 HEX 派生浅色 + 暗色 + 系统暗色三套 CSS 变量 */

/** 两色混合：$a 占 $r，$b 占 1-$r */
function _mix(string $a, string $b, float $r): string {
    $ar = hexdec(substr($a, 1, 2)); $ag = hexdec(substr($a, 3, 2)); $ab = hexdec(substr($a, 5, 2));
    $br = hexdec(substr($b, 1, 2)); $bg = hexdec(substr($b, 3, 2)); $bb = hexdec(substr($b, 5, 2));
    return sprintf('#%02x%02x%02x',
        (int)round($ar * $r + $br * (1 - $r)),
        (int)round($ag * $r + $bg * (1 - $r)),
        (int)round($ab * $r + $bb * (1 - $r)));
}

/** 主色转 rgba（用于彩色阴影/雷达填充） */
function _rgba(string $hex, float $a): string {
    return 'rgba(' . hexdec(substr($hex, 1, 2)) . ',' . hexdec(substr($hex, 3, 2))
        . ',' . hexdec(substr($hex, 5, 2)) . ',' . $a . ')';
}

function _luminance(string $hex): float {
    $channels = [];
    for ($i = 1; $i <= 5; $i += 2) {
        $v = hexdec(substr($hex, $i, 2)) / 255;
        $channels[] = $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
    }
    return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
}

function _contrast_ratio(string $a, string $b): float {
    $la = _luminance($a);
    $lb = _luminance($b);
    return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
}

/** 把主色调到指定对比度，同时尽可能保留主色 */
function _contrast_tone(string $safe, string $other, string $background, float $minimum): string {
    if (_contrast_ratio($other, $background) >= $minimum) return $other;
    $low = 0.0;
    $high = 1.0;
    for ($i = 0; $i < 24; $i++) {
        $mid = ($low + $high) / 2;
        if (_contrast_ratio(_mix($safe, $other, $mid), $background) >= $minimum) {
            $high = $mid;
        } else {
            $low = $mid;
        }
    }
    return _mix($safe, $other, $high);
}

/** 按 WCAG 相对亮度，在黑白文字中选对比度更高的一种 */
function _contrast_text(string $hex): string {
    return _contrast_ratio($hex, '#111827') >= _contrast_ratio($hex, '#ffffff') ? '#111827' : '#ffffff';
}

/**
 * 生成整站色板 <style>：背景/卡片/三级文字/边框/彩色阴影/雷达填充全部随主色联动
 * 输出三段：浅色(:root) / 暗色(html[data-theme="dark"]) / 系统暗色(media，后台页面使用)
 * 按钮字色按主色亮度自动选黑/白
 */
function theme_palette_css(string $hex): string {
    $tx = _contrast_text($hex);
    $lightBg = _mix($hex, '#ffffff', 0.08);
    $lightTint = _mix($hex, '#ffffff', 0.16);
    $lightCard = _mix($hex, '#ffffff', 0.06);
    $darkBg = _mix($hex, '#0a0a0a', 0.16);
    $darkTint = _mix($hex, '#171717', 0.24);
    $darkCard = _mix($hex, '#171717', 0.13);
    $darkTextBg = $darkBg;
    foreach ([$darkTint, $darkCard] as $surface) {
        if (_luminance($surface) > _luminance($darkTextBg)) $darkTextBg = $surface;
    }
    $lightT1 = _contrast_tone('#000000', $hex, $lightTint, 7.0);
    $lightT2 = _contrast_tone($lightT1, $lightTint, $lightTint, 4.5);
    $lightT3 = _contrast_tone($lightT1, $lightTint, $lightTint, 4.5); // 三级文字也达 4.5:1
    $darkT1 = _contrast_tone('#ffffff', $hex, $darkTextBg, 7.0);
    $darkT2 = _contrast_tone($darkT1, $darkTextBg, $darkTextBg, 4.5);
    $darkT3 = _contrast_tone($darkT1, $darkTextBg, $darkTextBg, 4.5);
    $overlayT1 = _contrast_tone('#ffffff', $hex, '#404040', 7.0);
    $overlayT2 = _contrast_tone($overlayT1, '#404040', '#404040', 4.5);

    // 浅色主题：将品牌色明确带入页面底色、卡片、边框与按钮。
    $light = ':root{'
        . '--bg:' . $lightBg . ';'
        . '--tint:' . $lightTint . ';'
        . '--card:' . $lightCard . ';'
        . '--t1:' . $lightT1 . ';'
        . '--t2:' . $lightT2 . ';'
        . '--t3:' . $lightT3 . ';'
        . '--overlay-t1:' . $overlayT1 . ';--overlay-t2:' . $overlayT2 . ';'
        . '--border:' . _mix($hex, '#e5e7eb', 0.48) . ';'
        . '--btnbg:' . $hex . ';--btntx:' . $tx . ';'
        . '--navon:' . $hex . ';--navtx:' . $tx . ';'
        . '--winbord:' . _mix($hex, '#ececec', 0.5) . ';'
        . '--shadow:0 20px 50px ' . _rgba($hex, 0.12) . ';'
        . '--sh8:0 6px 18px ' . _rgba($hex, 0.10) . ';'
        . '--sh14:0 18px 40px ' . _rgba($hex, 0.16) . ';'
        . '--sh18:0 1px 3px ' . _rgba($hex, 0.20) . ';'
        . '--rdfill:' . _rgba($hex, 0.18) . ';'
        . '--hme:' . _mix($hex, '#ffffff', 0.05) . ';'
        . '--hml1:' . _mix($hex, '#ffffff', 0.18) . ';'
        . '--hml2:' . _mix($hex, '#ffffff', 0.36) . ';'
        . '--hml3:' . _mix($hex, '#ffffff', 0.60) . ';'
        . '--hml4:' . $hex . ';'
        . '}';

    // 暗色主题（同主色的暗调派生）
    $darkV = '--bg:' . $darkBg . ';'
        . '--tint:' . $darkTint . ';'
        . '--card:' . $darkCard . ';'
        . '--t1:' . $darkT1 . ';'
        . '--t2:' . $darkT2 . ';'
        . '--t3:' . $darkT3 . ';'
        . '--overlay-t1:' . $overlayT1 . ';--overlay-t2:' . $overlayT2 . ';'
        . '--border:' . _mix($hex, '#2a2a2a', 0.55) . ';'
        . '--btnbg:' . $hex . ';--btntx:' . $tx . ';'
        . '--navon:' . $hex . ';--navtx:' . $tx . ';'
        . '--winbord:' . _mix($hex, '#333333', 0.5) . ';'
        . '--shadow:0 20px 50px ' . _rgba($hex, 0.40) . ';'
        . '--sh8:0 6px 18px ' . _rgba($hex, 0.16) . ';'
        . '--sh14:0 18px 40px ' . _rgba($hex, 0.30) . ';'
        . '--sh18:0 1px 3px ' . _rgba($hex, 0.30) . ';'
        . '--rdfill:' . _rgba($hex, 0.30) . ';'
        . '--hme:' . _mix($hex, '#171717', 0.12) . ';'
        . '--hml1:' . _mix($hex, '#171717', 0.28) . ';'
        . '--hml2:' . _mix($hex, '#171717', 0.48) . ';'
        . '--hml3:' . _mix($hex, '#171717', 0.68) . ';'
        . '--hml4:' . _mix($hex, '#ffffff', 0.82) . ';';

    $dark  = 'html[data-theme="dark"]{' . $darkV . '}';
    $media = '@media (prefers-color-scheme: dark){html:not([data-theme="light"]){' . $darkV . '}}';

    return '<style id="themeColorCss">' . $light . $dark . $media . '</style>';
}

/**
 * 站点主色（归一化成 #rrggbb）
 * ------------------------------------------------------------
 * 站长没设主色、或设了不合法的值 → 回落到中性深灰蓝。
 * 这一步很关键：以前「没设主色」就不输出任何 CSS 变量，
 * 独立页（友链申请 / 隐私 / 独立内容页）上的按钮会 background 失效、白底白字看不见。
 */
function site_theme_hex(array $site): string {
    $tc  = trim((string)($site['theme_color'] ?? ''));
    $raw = ltrim($tc, '#');
    if (preg_match('/^#[0-9a-fA-F]{6}$/', $tc)) return $tc;
    if (preg_match('/^#[0-9a-fA-F]{3}$/', $tc)) {
        return '#' . $tc[1] . $tc[1] . $tc[2] . $tc[2] . $tc[3] . $tc[3];
    }
    if (preg_match('/^[0-9a-fA-F]{6}$/', $raw)) return '#' . $raw;
    if (preg_match('/^[0-9a-fA-F]{3}$/', $raw)) {
        return '#' . $raw[0] . $raw[0] . $raw[1] . $raw[1] . $raw[2] . $raw[2];
    }
    return '#111827';
}

/** 站长默认主题（装修中心 ui_default_theme）：dark / light / system */
function site_default_theme(array $site): string {
    $v = strtolower(trim((string)($site['ui_default_theme'] ?? 'system')));
    return in_array($v, ['dark', 'light', 'system'], true) ? $v : 'system';
}

/**
 * 独立页主题初始化脚本：访客自己的选择优先，没选过跟站长默认（再没设跟系统），
 * 同时把浏览器栏 theme-color 同步成实际明暗（手动切深色时浏览器栏不再是白的）。
 * 放在 <head> 里、样式之后同步执行，避免闪烁。
 */
function theme_init_script(array $site): string {
    $def = site_default_theme($site);
    return '<script>(function(){var m=null;try{m=localStorage.getItem("dsjie_theme")}catch(e){}'
        . 'var mode=(m==="dark"||m==="light")?m:' . json_encode($def) . ';'
        . 'var d=mode==="dark"||(mode==="system"&&window.matchMedia&&window.matchMedia("(prefers-color-scheme: dark)").matches);'
        . 'document.documentElement.setAttribute("data-theme",d?"dark":"light");'
        . 'var meta=document.querySelector("meta[name=\"theme-color\"]");'
        . 'if(!meta){meta=document.createElement("meta");meta.setAttribute("name","theme-color");document.head.appendChild(meta);}'
        . 'meta.removeAttribute("media");meta.setAttribute("content",d?"#0a0a0a":"#ffffff");})();</script>';
}

/** 站点整套色板 CSS（任何页面都该输出这一份，不要各页各写一遍） */
function site_theme_css(array $site): string {
    return theme_palette_css(site_theme_hex($site));
}

/**
 * 字体模式（site.font_mode）：'system' = 系统字体（不加载 MiSans）；其余/未设置 = 'misans'（现状默认）。
 * 后台开关只需写 site.font_mode 字段；前台 layout.php 据此决定是否加载 MiSans 并输出 data-font。
 * MiSans 字体与许可文件（assets/misans/）保留不删。
 */
function site_font_mode(array $site): string {
    return strtolower(trim((string)($site['font_mode'] ?? ''))) === 'system' ? 'system' : 'misans';
}
