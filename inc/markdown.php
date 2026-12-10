<?php
/**
 * 轻量 Markdown 渲染器（零依赖，站点自带，不引外链 CDN）
 * ------------------------------------------------------------------
 * 支持：标题 / 段落 / 粗体 / 斜体 / 删除线 / 行内代码 / 代码块（围栏）
 *       引用 / 有序无序列表 / 表格 / 分割线 / 链接 / 图片 / 自动链接
 * 安全：先把正文整体 HTML 转义，再解析 Markdown —— 原始 HTML 一律不当标签执行，
 *       链接只允许 http(s) 与站内相对地址，脚本类协议直接丢弃。
 */

/** 行内解析 */
function md_inline(string $text): string {
    // 行内代码先抠出来，避免内部的 * _ 被当成语法
    $codes = [];
    $text = preg_replace_callback('/`([^`\n]+)`/', static function ($m) use (&$codes) {
        $codes[] = '<code>' . $m[1] . '</code>';
        return "\x02MDC" . (count($codes) - 1) . "\x03";
    }, $text);

    // 图片
    $text = preg_replace_callback('/!\[([^\]]*)\]\(([^)\s]+)(?:\s+&quot;([^&]*)&quot;)?\)/', static function ($m) {
        $src = html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');
        if (!md_safe_url($src)) return $m[1];
        $alt = trim($m[1]);
        $title = isset($m[3]) ? ' title="' . $m[3] . '"' : '';
        return '<img src="' . e($src) . '" alt="' . e($alt) . '"' . $title . ' loading="lazy" decoding="async">';
    }, $text);

    // 链接
    $text = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)(?:\s+&quot;([^&]*)&quot;)?\)/', static function ($m) {
        $href = html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');
        if (!md_safe_url($href)) return $m[1];
        $title = isset($m[3]) ? ' title="' . $m[3] . '"' : '';
        $blank = preg_match('#^https?://#i', $href) ? ' target="_blank" rel="noopener nofollow"' : '';
        return '<a href="' . e($href) . '"' . $title . $blank . '>' . $m[1] . '</a>';
    }, $text);

    // 裸露的网址自动转链接
    $text = preg_replace_callback('#(^|[\s(])(https?://[^\s<)]+)#i', static function ($m) {
        return $m[1] . '<a href="' . e($m[2]) . '" target="_blank" rel="noopener nofollow">' . e($m[2]) . '</a>';
    }, $text);

    $text = preg_replace('/\*\*([^*\n]+)\*\*/u', '<strong>$1</strong>', $text);
    $text = preg_replace('/(?<!\*)\*([^*\n]+)\*(?!\*)/u', '<em>$1</em>', $text);
    $text = preg_replace('/__([^_\n]+)__/u', '<strong>$1</strong>', $text);
    $text = preg_replace('/~~([^~\n]+)~~/u', '<del>$1</del>', $text);

    // 还原行内代码
    $text = preg_replace_callback('/\x02MDC(\d+)\x03/', static function ($m) use ($codes) {
        return $codes[(int)$m[1]] ?? '';
    }, $text);

    return $text;
}

/** 链接白名单：http(s) 或站内相对地址；javascript:/data: 一律丢弃 */
function md_safe_url(string $url): bool {
    $url = trim($url);
    if ($url === '' || preg_match('/[\x00-\x20]/', $url)) return false;
    if (preg_match('#^https?://#i', $url)) return true;
    if (preg_match('#^(javascript|data|vbscript|file):#i', $url)) return false;
    if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $url)) return false;
    return true;
}

/**
 * 渲染整段 Markdown
 * @param string $src 原始文本（允许有 HTML，渲染前统一转义）
 */
function md_render(string $src): string {
    $src = str_replace(["\r\n", "\r"], "\n", trim($src));
    if ($src === '') return '';

    // 围栏代码块先整段拿走
    $blocks = [];
    $src = preg_replace_callback('/^```([A-Za-z0-9_+-]*)\n(.*?)(?:\n```|$)/ms', static function ($m) use (&$blocks) {
        $lang = trim($m[1]);
        $body = rtrim($m[2], "\n");
        $cls = $lang !== '' ? ' class="language-' . preg_replace('/[^A-Za-z0-9_+-]/', '', $lang) . '"' : '';
        $blocks[] = '<pre class="md-code"><code' . $cls . '>' . e($body) . '</code></pre>';
        return "\x02MDB" . (count($blocks) - 1) . "\x03\n\n";
    }, $src);

    $src = e($src);
    $lines = explode("\n", $src);
    $out = [];
    $i = 0;
    $n = count($lines);

    while ($i < $n) {
        $line = $lines[$i];
        $trim = rtrim($line);

        // 空行
        if (trim($trim) === '') { $i++; continue; }

        // 代码块占位
        if (preg_match('/^\x02MDB(\d+)\x03$/', trim($trim), $m)) {
            $out[] = $blocks[(int)$m[1]] ?? '';
            $i++;
            continue;
        }

        // 分割线
        if (preg_match('/^\s*(\*\s*){3,}$/', $trim) || preg_match('/^\s*(-\s*){3,}$/', $trim) || preg_match('/^\s*(_\s*){3,}$/', $trim)) {
            $out[] = '<hr>';
            $i++;
            continue;
        }

        // 标题
        if (preg_match('/^(#{1,6})\s+(.*)$/', $trim, $m)) {
            $level = strlen($m[1]);
            $out[] = '<h' . $level . ' class="md-h">' . md_inline($m[2]) . '</h' . $level . '>';
            $i++;
            continue;
        }

        // 引用
        if (preg_match('/^&gt;\s?(.*)$/', $trim, $m)) {
            $buf = [];
            while ($i < $n && preg_match('/^&gt;\s?(.*)$/', rtrim($lines[$i]), $mm)) {
                $buf[] = $mm[1];
                $i++;
            }
            $out[] = '<blockquote class="md-quote">' . md_render(implode("\n", $buf)) . '</blockquote>';
            continue;
        }

        // 表格：| a | b |
        if (strpos($trim, '|') === 0 && isset($lines[$i + 1]) && preg_match('/^\s*\|?[\s:-]*\|[\s:|-]*$/', $lines[$i + 1])) {
            $head = md_table_cells($trim);
            $align = md_table_cells($lines[$i + 1]);
            $i += 2;
            $bodyRows = [];
            while ($i < $n && strpos(trim($lines[$i]), '|') !== false) {
                $bodyRows[] = md_table_cells($lines[$i]);
                $i++;
            }
            $html = '<div class="md-tablewrap"><table class="md-table"><thead><tr>';
            foreach ($head as $k => $cell) {
                $a = $align[$k] ?? '';
                $style = strpos($a, ':') !== false ? (substr($a, -1) === ':' && substr($a, 0, 1) === ':' ? 'center' : (substr($a, -1) === ':' ? 'right' : 'left')) : '';
                $html .= '<th' . ($style !== '' ? ' style="text-align:' . $style . '"' : '') . '>' . md_inline($cell) . '</th>';
            }
            $html .= '</tr></thead><tbody>';
            foreach ($bodyRows as $row) {
                $html .= '<tr>';
                foreach ($head as $k => $_) {
                    $html .= '<td>' . md_inline($row[$k] ?? '') . '</td>';
                }
                $html .= '</tr>';
            }
            $out[] = $html . '</tbody></table></div>';
            continue;
        }

        // 无序列表
        if (preg_match('/^\s*[-*+]\s+(.*)$/', $trim, $m)) {
            $items = [];
            while ($i < $n && preg_match('/^\s*[-*+]\s+(.*)$/', rtrim($lines[$i]), $mm)) {
                $items[] = '<li>' . md_inline($mm[1]) . '</li>';
                $i++;
            }
            $out[] = '<ul class="md-list">' . implode('', $items) . '</ul>';
            continue;
        }

        // 有序列表
        if (preg_match('/^\s*\d+[.)]\s+(.*)$/', $trim, $m)) {
            $items = [];
            while ($i < $n && preg_match('/^\s*\d+[.)]\s+(.*)$/', rtrim($lines[$i]), $mm)) {
                $items[] = '<li>' . md_inline($mm[1]) . '</li>';
                $i++;
            }
            $out[] = '<ol class="md-list">' . implode('', $items) . '</ol>';
            continue;
        }

        // 段落（连续行，单个换行保留为换行，符合中文笔记习惯）
        $buf = [];
        while ($i < $n) {
            $cur = rtrim($lines[$i]);
            if (trim($cur) === '') break;
            if (preg_match('/^(#{1,6}\s|&gt;\s|\s*[-*+]\s|\s*\d+[.)]\s)/', $cur)) break;
            if (preg_match('/^\x02MDB\d+\x03$/', trim($cur))) break;
            if (strpos($cur, '|') === 0) break;
            $buf[] = $cur;
            $i++;
        }
        if ($buf) {
            $out[] = '<p class="md-p">' . implode('<br>', array_map('md_inline', $buf)) . '</p>';
        } else {
            $i++;
        }
    }

    return implode("\n", $out);
}

/** 表格单元格拆分 */
function md_table_cells(string $line): array {
    $line = trim($line);
    $line = trim($line, '|');
    $cells = explode('|', $line);
    return array_map('trim', $cells);
}

/** Markdown → 纯文本摘要（用于 SEO 描述、搜索、卡片简介） */
function md_plain(string $src, int $limit = 160): string {
    $src = preg_replace('/```.*?```/ms', ' ', $src);
    $src = preg_replace('/!\[([^\]]*)\]\([^)]*\)/', '$1', $src);
    $src = preg_replace('/\[([^\]]+)\]\([^)]*\)/', '$1', $src);
    $src = preg_replace('/[#>*_`~\-]+/', ' ', $src);
    $src = preg_replace('/\s+/', ' ', $src);
    $src = trim($src);
    return mb_substr($src, 0, $limit, 'UTF-8');
}

/** 正文是否含 Markdown 语法（用于列表里给个角标） */
function md_looks_like_markdown(string $s): bool {
    return (bool)preg_match('/^#{1,6}\s|\*\*|```|^\s*[-*+]\s|\|.*\|/m', $s);
}
