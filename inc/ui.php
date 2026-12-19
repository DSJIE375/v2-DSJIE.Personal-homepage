<?php
/**
 * 统一状态组件（前台 + 后台共用）
 * ------------------------------------------------------------------
 * 目标：加载中 / 空数据 / 出错 三种状态的文案、图标、间距、留白全站一致，
 * 不再各处手写「暂无内容」这类散装提示。
 * 用法：
 *   ui_empty_block('还没有作品', '站长还没往这里放作品，过段时间再来看看。');
 *   ui_error_block('500', '服务器出错', '请求处理失败，请稍后刷新重试。', ['href'=>'/','label'=>'回首页']);
 *   ui_skeleton('card', 3);
 */

/** 图标路径表（24×24 线性图标，stroke 由外层控制） */
function ui_icon(string $name): string {
    $map = [
        'empty'   => "<path d='M3 13h4l2 3h6l2-3h4'/><path d='M5 13V6a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v7'/><path d='M3 13v5a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-5'/>",
        'search'  => "<circle cx='11' cy='11' r='7'/><path d='M20 20l-3.6-3.6'/>",
        'error'   => "<circle cx='12' cy='12' r='9'/><path d='M12 7v6'/><circle cx='12' cy='16.6' r='.9' fill='currentColor' stroke='none'/>",
        'offline' => "<path d='M2 8.8a16 16 0 0 1 20 0'/><path d='M5.5 12.4a11 11 0 0 1 13 0'/><path d='M9 16a6 6 0 0 1 6 0'/><circle cx='12' cy='19.5' r='1.2' fill='currentColor' stroke='none'/><path d='M3 3l18 18'/>",
        'lock'    => "<rect x='4' y='10' width='16' height='11' rx='2'/><path d='M8 10V7a4 4 0 0 1 8 0v3'/>",
        'file'    => "<path d='M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z'/><path d='M14 3v5h5'/>",
        'refresh' => "<path d='M21 12a9 9 0 1 1-3-6.7'/><path d='M21 4v5h-5'/>",
    ];
    return $map[$name] ?? $map['empty'];
}

/** 图标 HTML */
function ui_icon_html(string $name, string $cls = 'st-ico'): string {
    return '<span class="' . $cls . '" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" '
        . 'stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">' . ui_icon($name) . '</svg></span>';
}

/**
 * 空状态
 * @param string $title 主文案
 * @param string $desc  补充说明（可空）
 * @param string $icon  图标名
 * @param string $action 追加操作按钮 HTML（可空）
 */
function ui_empty_block(string $title, string $desc = '', string $icon = 'empty', string $action = ''): string {
    return '<div class="stbox st-empty" role="status">'
        . ui_icon_html($icon)
        . '<p class="st-title">' . e($title) . '</p>'
        . ($desc !== '' ? '<p class="st-desc">' . e($desc) . '</p>' : '')
        . ($action !== '' ? '<div class="st-act">' . $action . '</div>' : '')
        . '</div>';
}

/**
 * 错误状态
 * @param array<int,array{href:string,label:string,primary?:bool}> $actions
 */
function ui_error_block(string $code, string $title, string $desc = '', array $actions = [], string $icon = 'error'): string {
    $btns = '';
    foreach ($actions as $a) {
        $cls = !empty($a['primary']) ? 'st-btn primary' : 'st-btn';
        $btns .= '<a class="' . $cls . '" href="' . e((string)($a['href'] ?? '#')) . '">' . e((string)($a['label'] ?? '返回')) . '</a>';
    }
    return '<div class="stbox st-error" role="alert">'
        . ui_icon_html($icon)
        . '<p class="st-code">' . e($code) . '</p>'
        . '<p class="st-title">' . e($title) . '</p>'
        . ($desc !== '' ? '<p class="st-desc">' . e($desc) . '</p>' : '')
        . ($btns !== '' ? '<div class="st-act">' . $btns . '</div>' : '')
        . '</div>';
}

/**
 * 骨架屏（加载状态）
 * @param string $kind list|card|text
 */
function ui_skeleton(string $kind = 'list', int $rows = 3): string {
    $rows = max(1, min(8, $rows));
    $out = '<div class="st-skel st-skel-' . e($kind) . '" aria-hidden="true">';
    for ($i = 0; $i < $rows; $i++) {
        if ($kind === 'card') {
            $out .= '<div class="sk-card"><span class="sk-line w40"></span><span class="sk-line w70"></span><span class="sk-line w55"></span></div>';
        } elseif ($kind === 'text') {
            $out .= '<span class="sk-line w' . (60 + ($i % 3) * 12) . '"></span>';
        } else {
            $out .= '<div class="sk-row"><span class="sk-dot"></span><span class="sk-line w60"></span></div>';
        }
    }
    return $out . '</div>';
}

/**
 * 前台板块空状态文案表（各板块空时统一走这里）
 * 口吻对访客说话，不写「后台发布/上传」这类站长操作提示——
 * 看到空状态的绝大多数是访客，站长自己知道去哪发。
 */
function ui_section_empty(string $section): string {
    $map = [
        'works'     => ['还没有作品', '站长还没往这里放作品，过段时间再来看看。'],
        'essays'    => ['还没有笔记', '这里暂时没有文字，之后会有新的记录。'],
        'gallery'   => ['图库里还空着', '暂时没有照片，有了会展示在这里。'],
        'updates'   => ['暂无动态', '最近没什么新动静，有更新会出现在这里。'],
        'friends'   => ['还没有友链', '暂时没有互加的站点。'],
        'downloads' => ['没有可下载的文件', '暂时没有提供下载的资源。'],
        'messages'  => ['还没有留言', '欢迎发表留言。'],
        'app'       => ['App 还没发布', '应用介绍和下载入口之后会出现在这里。'],
        'copyright' => ['暂无版权信息', '站点说明之后会补充在这里。'],
        'about'     => ['还没有介绍', '站长还没写自我介绍，先看看其它板块吧。'],
        'year'      => ['今年还没有记录', '发了内容之后，这里会自动统计这一年。'],
        'search'    => ['没有找到相关内容', '换个关键词试试，比如「作品」「笔记」里的标题；也可以清空关键词看全部。'],
    ];
    $m = $map[$section] ?? ['暂无内容', ''];
    $icon = $section === 'search' ? 'search' : 'empty';
    // 结构化空标记：空板块自动隐藏只认这个属性，不扫正文找词（笔记摘要里写了 st-empty 也不误伤）
    return str_replace('<div class="stbox st-empty"',
        '<div class="stbox st-empty" data-dsjie-empty="' . e($section) . '"',
        ui_empty_block($m[0], $m[1], $icon));
}

/** 前台骨架屏容器（供 JS 切换板块时短暂占位） */
function ui_loading_block(string $label = '正在加载', string $kind = 'card'): string {
    return '<div class="stbox st-loading" role="status" aria-live="polite">'
        . '<span class="st-spin" aria-hidden="true"></span>'
        . '<p class="st-title">' . e($label) . '…</p>'
        . ui_skeleton($kind, 3)
        . '</div>';
}

/** 内容状态徽标：draft 草稿 / scheduled 定时 / live 已发布（后台列表与概览共用） */
function ui_status_badge(string $state, string $extra = ''): string {
    $map = [
        'draft'     => ['草稿', 'st-draft'],
        'scheduled' => ['定时', 'st-sched'],
        'live'      => ['已发布', 'st-live'],
    ];
    [$label, $cls] = $map[$state] ?? $map['live'];
    $txt = $extra !== '' ? $label . ' · ' . $extra : $label;
    return '<span class="status-badge ' . $cls . '">' . e($txt) . '</span>';
}

/** 体检红绿灯一行：$level = ok|warn|bad|info */
function ui_health_row(string $level, string $title, string $desc, string $actionHtml = ''): string {
    $icons = ['ok' => '●', 'warn' => '●', 'bad' => '●', 'info' => '●'];
    $words = ['ok' => '正常', 'warn' => '注意', 'bad' => '需处理', 'info' => '提示'];
    $icon = $icons[$level] ?? '●';
    $word = $words[$level] ?? '';
    return '<div class="health-row health-' . e($level) . '">'
        . '<span class="health-dot" aria-hidden="true">' . $icon . '</span>'
        . '<div class="health-main"><b>' . e($title) . '</b> <span class="health-word">' . e($word) . '</span>'
        . '<p>' . e($desc) . '</p></div>'
        . ($actionHtml !== '' ? '<div class="health-act">' . $actionHtml . '</div>' : '')
        . '</div>';
}
