<?php
/** 首页板块模板：下载板块。改这个板块只开这一个文件；
 *  结构覆盖：复制到 custom/overrides/sections/downloads.php 后修改（升级不覆盖）。
 *  动态元素：.folded 折叠与「查看更多」按钮由 assets/js/home.js 处理。 */

/** 下载（文件大小对 files/ 下真实文件自动读取 filesize，文件不存在时回退手填 note） */
function render_downloads(array $d): string {
    $h = "<section class='sect'>" . sect_head('下载', 'FILES');
    $hasItems = false;
    foreach (ordered_content_items($d, 'downloads') as $f) {
        $hasItems = true;
        $file = safe_link_url(trim((string)($f['file'] ?? ''))); // 老数据里的 javascript: 等不进 data-url
        $note = trim((string)($f['note'] ?? ''));
        $size = '';
        if ($file !== '') {
            $full = __DIR__ . '/../../../' . $file;
            if (is_file($full)) {
                $bytes = (int)@filesize($full);
                $size = format_file_size($bytes);
            }
        }
        $note = trim((string)preg_replace('/^[·•|｜:：\-–—]+\s*/u', '', $note));
        if ($size !== '') {
            $desc = $note;
            /* 说明里手写了大小（如「10.4 MB · 开源项目」）才剥掉大小段，
               避免与自动读取的真实大小重复；普通说明含「·」时整句保留，
               不能把「开源项目 · GitHub」的前半截吃掉。 */
            if (preg_match('/^[\d.]+\s*(?:B|KB|MB|GB|TB)\s*[·•]\s*(.+)$/iu', $note, $m)) {
                $desc = trim($m[1]);
            }
            $dsize = $size . ($desc !== '' ? ' · ' . $desc : '');
        } else {
            $dsize = $note;
        }
        $h .= "<div class='drow brand-watermark' data-id='" . e((string)($f['id'] ?? '')) . "'><div class='dinfo'>"
            . "<span class='dname'>" . content_title_html($f) . '</span>'
            . "<span class='dsize'>" . e($dsize) . '</span></div>'
            . ($file !== '' ? "<button class='dbtn' type='button' data-url='" . e($file) . "' data-name='" . e(content_display_title($f)) . "'>下载</button>" : '<span class="dwait">敬请期待</span>') . '</div>';
    }
    if (!$hasItems) $h .= ui_section_empty('downloads');
    $h = fold_apply($h, 'drow', 5);
    return $h . '</section>';
}
