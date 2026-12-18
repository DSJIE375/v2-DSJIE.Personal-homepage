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
        if ($size !== '') {
            $desc = $note;
            if ($note !== '' && mb_strpos($note, '·') !== false) {
                $desc = trim(mb_substr($note, mb_strpos($note, '·') + 1));
            }
            $dsize = $size . ($desc !== '' ? ' · ' . $desc : '');
        } else {
            $dsize = $note;
        }
        $pin = content_badges_html($f);
        $h .= "<div class='drow brand-watermark' data-id='" . e((string)($f['id'] ?? '')) . "'><div class='dinfo'>"
            . "<span class='dname'>" . $pin . e($f['title'] ?? '') . '</span>'
            . "<span class='dsize'>" . e($dsize) . '</span></div>'
            . ($file !== '' ? "<button class='dbtn' type='button' data-url='" . e($file) . "' data-name='" . e($f['title'] ?? '') . "'>下载</button>" : '<span class="dwait">敬请期待</span>') . '</div>';
    }
    if (!$hasItems) $h .= ui_section_empty('downloads');
    $h = fold_apply($h, 'drow', 5);
    return $h . '</section>';
}
