<?php
/**
 * Markdown 导入：把 .md 文件 / 粘贴的 Markdown 文本导入为笔记或动态
 * ------------------------------------------------------------------
 * - 标题：一级标题（# xxx）优先，其次 front-matter 的 title，最后文件名
 * - 日期 / 标签 / 分类 / 摘要：认 front-matter（--- 包裹的简单键值），没有就用默认值
 * - 导入一律存草稿（status=draft + publish_at 远未来哨兵，与后台「存草稿」同一约定），
 *   前台不会直接出现，检查后再发布，防误发
 * - 文件只读进内存解析，绝不落盘、不拼路径，文件名只取 basename 当标题来源，
 *   天然没有路径穿越问题；数量 / 大小 / 正文长度都有上限
 * 数据仍是 content.json 里的 essays / updates，字段与手工新建完全一致。
 */
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath((string)$_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

const IMPORT_MD_MAX_FILES = 20;          // 一次最多导入几个文件
const IMPORT_MD_MAX_BYTES = 1048576;     // 单个文件 / 粘贴文本上限 1 MB
const IMPORT_MD_MAX_CONTENT = 60000;     // 正文字符上限（与后台编辑器一致）

/** 草稿哨兵值：与 admin/helpers.php 的 ADMIN_DRAFT_PUBLISH_AT 保持一致 */
function import_md_draft_at(): string {
    return defined('ADMIN_DRAFT_PUBLISH_AT') ? ADMIN_DRAFT_PUBLISH_AT : '2099-01-01 00:00';
}

/** 清洗一行短文本（标题 / 标签 / 分类），不依赖 lib.php 是否已加载 */
function import_md_clean(string $s, int $max): string {
    $s = trim(strip_tags($s));
    $s = preg_replace('/\s+/u', ' ', $s) ?? $s;
    return function_exists('mb_substr') ? mb_substr($s, 0, $max, 'UTF-8') : substr($s, 0, $max);
}

/** front-matter 值去引号 */
function import_md_unquote(string $v): string {
    $v = trim($v);
    if (strlen($v) >= 2 && (($v[0] === '"' && substr($v, -1) === '"') || ($v[0] === "'" && substr($v, -1) === "'"))) {
        $v = substr($v, 1, -1);
    }
    return trim($v);
}

/**
 * 解析 front-matter（只认简单的 key: value 与 tags 下的「- 项」列表，
 * 不引入 YAML 库；解析不了的就当普通正文，不报错）
 * @return array{0:array,1:string} [键值表, 去掉 front-matter 后的正文]
 */
function import_md_front_matter(string $raw): array {
    if (!preg_match('/\A---[ \t]*\n(?:(.*?)\n)?---[ \t]*(?:\n|\z)/s', $raw, $m)) return [[], $raw];
    $meta = [];
    $listKey = '';
    foreach (preg_split('/\n/', (string)($m[1] ?? '')) ?: [] as $line) {
        if (preg_match('/^\s*-\s+(.+)$/', $line, $lm) && $listKey !== '') {
            $meta[$listKey][] = import_md_unquote($lm[1]);
            continue;
        }
        if (!preg_match('/^([A-Za-z_][A-Za-z0-9_-]*)\s*:\s*(.*)$/', trim($line), $km)) { $listKey = ''; continue; }
        $key = strtolower(str_replace('-', '_', $km[1]));
        $val = trim($km[2]);
        if ($val === '') { $meta[$key] = []; $listKey = $key; continue; }
        $listKey = '';
        if ($val[0] === '[' && substr($val, -1) === ']') {
            $meta[$key] = array_values(array_filter(array_map(
                static function ($v) { return import_md_unquote((string)$v); },
                explode(',', substr($val, 1, -1))
            )));
        } else {
            $meta[$key] = import_md_unquote($val);
        }
    }
    return [$meta, substr($raw, strlen($m[0]))];
}

/** 把各种写法的日期归一成 Y-m-d；认不出返回空串 */
function import_md_date($v): string {
    $s = trim((string)$v);
    if ($s === '') return '';
    if (preg_match('/(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})/', $s, $m)
        && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
        return sprintf('%04d-%02d-%02d', (int)$m[1], (int)$m[2], (int)$m[3]);
    }
    return '';
}

/** 标签归一：数组或逗号分隔字符串 → 去重后逗号拼接（与后台 tags 字段格式一致） */
function import_md_tags($v): string {
    $list = is_array($v) ? $v : (preg_split('/[,，、\/;；]/u', (string)$v) ?: []);
    $out = [];
    foreach ($list as $t) {
        $t = import_md_clean(ltrim(trim((string)$t), '#'), 30);
        if ($t !== '' && !in_array($t, $out, true)) $out[] = $t;
        if (count($out) >= 10) break;
    }
    return implode(',', $out);
}

/** Markdown 转纯文本（导入为动态时用，动态正文是纯文本字段） */
function import_md_plain(string $md): string {
    $t = preg_replace('/```[^\n]*\n(.*?)```/s', '$1', $md) ?? $md;
    $t = preg_replace('/!\[[^\]]*\]\([^)]*\)/', ' ', $t) ?? $t;
    $t = preg_replace('/\[([^\]]*)\]\([^)]*\)/', '$1', $t) ?? $t;
    $t = preg_replace('/^\s{0,3}#{1,6}\s+/m', '', $t) ?? $t;
    $t = preg_replace('/^\s*>\s?/m', '', $t) ?? $t;
    $t = str_replace(['**', '__', '`', '~~'], '', $t);
    $t = preg_replace('/\n{3,}/', "\n\n", strip_tags($t)) ?? $t;
    return trim($t);
}

/** 摘要自动生成：去掉 Markdown 记号取开头（与后台 admin_auto_excerpt 同口径） */
function import_md_excerpt(string $md): string {
    if (function_exists('admin_auto_excerpt')) return admin_auto_excerpt($md);
    $t = preg_replace('/\s+/u', ' ', import_md_plain($md)) ?? '';
    return import_md_clean($t, 120);
}

/**
 * 解析一篇 Markdown
 * @param string $raw      原文
 * @param string $filename 来源文件名（只用来兜底标题/日期，可空）
 * @param string $titleHint 粘贴导入时手填的标题（可空，优先于文件名）
 * @return array{ok:bool,error:string,title:string,date:string,tags:string,cat:string,excerpt:string,body:string}
 */
function import_md_parse(string $raw, string $filename = '', string $titleHint = ''): array {
    $fail = static function (string $err): array {
        return ['ok' => false, 'error' => $err, 'title' => '', 'date' => '', 'tags' => '',
                'cat' => '', 'excerpt' => '', 'body' => ''];
    };
    if (strpos($raw, "\0") !== false) return $fail('不是文本文件');
    // 去 BOM、统一换行
    $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
    $raw = str_replace(["\r\n", "\r"], "\n", $raw);
    if (trim($raw) === '') return $fail('内容是空的');

    [$meta, $body] = import_md_front_matter($raw);

    // 文件名兜底：只取 basename，去扩展名；2024-01-02-标题 这类顺手拆出日期
    $base = preg_replace('/\.(md|markdown|txt)$/i', '', basename(str_replace('\\', '/', $filename))) ?? '';
    $fileDate = '';
    if (preg_match('/^(\d{4})[-_.](\d{1,2})[-_.](\d{1,2})[-_ ]+(.+)$/', $base, $fm)
        && checkdate((int)$fm[2], (int)$fm[3], (int)$fm[1])) {
        $fileDate = sprintf('%04d-%02d-%02d', (int)$fm[1], (int)$fm[2], (int)$fm[3]);
        $base = $fm[4];
    }
    $base = trim(str_replace(['-', '_'], ' ', $base));

    // 标题：一级标题 > front-matter title > 手填标题 > 文件名
    $title = '';
    if (preg_match('/^\s{0,3}#\s+(.+?)\s*#*\s*$/m', $body, $hm)) {
        $title = import_md_clean($hm[1], 120);
        // 标题已单独存，正文里去掉这一行免得重复显示
        $body = preg_replace('/^\s{0,3}#\s+.+?\s*#*\s*$/m', '', $body, 1) ?? $body;
    }
    if ($title === '' && !empty($meta['title']) && is_string($meta['title'])) {
        $title = import_md_clean($meta['title'], 120);
    }
    if ($title === '') $title = import_md_clean($titleHint, 120);
    if ($title === '') $title = import_md_clean($base, 120);
    if ($title === '') $title = '未命名（导入）';

    $date = import_md_date($meta['date'] ?? '');
    if ($date === '') $date = $fileDate !== '' ? $fileDate : date('Y-m-d');

    $tags = import_md_tags($meta['tags'] ?? ($meta['tag'] ?? ''));
    $cat = '';
    foreach (['category', 'categories', 'cat'] as $k) {
        if (!empty($meta[$k])) {
            $cat = import_md_clean(is_array($meta[$k]) ? (string)($meta[$k][0] ?? '') : (string)$meta[$k], 60);
            if ($cat !== '') break;
        }
    }
    $excerpt = '';
    foreach (['excerpt', 'description', 'desc', 'summary'] as $k) {
        if (!empty($meta[$k]) && is_string($meta[$k])) { $excerpt = import_md_clean($meta[$k], 300); break; }
    }

    $body = trim($body);
    $len = function_exists('mb_strlen') ? mb_strlen($body, 'UTF-8') : strlen($body);
    if ($len > IMPORT_MD_MAX_CONTENT) {
        return $fail('正文太长（超过 ' . IMPORT_MD_MAX_CONTENT . ' 字），请拆开再导入');
    }
    if ($excerpt === '' && $body !== '') $excerpt = import_md_excerpt($body);

    return ['ok' => true, 'error' => '', 'title' => $title, 'date' => $date,
            'tags' => $tags, 'cat' => $cat, 'excerpt' => $excerpt, 'body' => $body];
}

/**
 * 收集上传的 .md 文件（$_FILES 的一个字段，支持多选）
 * 只读临时文件内容，不落盘；文件名只留 basename。
 * @return array{sources:array<int,array{name:string,raw:string}>,skipped:array<int,string>}
 */
function import_md_collect_uploads($field): array {
    $sources = [];
    $skipped = [];
    if (!is_array($field) || !isset($field['name'])) return ['sources' => [], 'skipped' => []];
    // 统一成列表：单文件字段与多文件字段两种形状都认
    $names = is_array($field['name']) ? array_values($field['name']) : [$field['name']];
    $tmps  = is_array($field['tmp_name'] ?? null) ? array_values($field['tmp_name']) : [($field['tmp_name'] ?? '')];
    $errs  = is_array($field['error'] ?? null) ? array_values($field['error']) : [($field['error'] ?? UPLOAD_ERR_NO_FILE)];
    $sizes = is_array($field['size'] ?? null) ? array_values($field['size']) : [($field['size'] ?? 0)];

    $seen = 0;
    foreach ($names as $i => $name) {
        $name = basename(str_replace('\\', '/', (string)$name));
        $err = (int)($errs[$i] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_NO_FILE || $name === '') continue;
        $seen++;
        if ($seen > IMPORT_MD_MAX_FILES) {
            $skipped[] = $name . '（一次最多导入 ' . IMPORT_MD_MAX_FILES . ' 个文件）';
            continue;
        }
        if ($err !== UPLOAD_ERR_OK) {
            $skipped[] = $name . '（上传失败，可能是文件太大）';
            continue;
        }
        if (!preg_match('/\.(md|markdown)$/i', $name)) {
            $skipped[] = $name . '（只支持 .md 文件）';
            continue;
        }
        $size = (int)($sizes[$i] ?? 0);
        if ($size <= 0) { $skipped[] = $name . '（文件是空的）'; continue; }
        if ($size > IMPORT_MD_MAX_BYTES) {
            $skipped[] = $name . '（超过 ' . round(IMPORT_MD_MAX_BYTES / 1048576, 1) . ' MB）';
            continue;
        }
        $tmp = (string)($tmps[$i] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            $skipped[] = $name . '（服务器没收到文件）';
            continue;
        }
        $raw = (string)@file_get_contents($tmp, false, null, 0, IMPORT_MD_MAX_BYTES + 1);
        if (strlen($raw) > IMPORT_MD_MAX_BYTES) {
            $skipped[] = $name . '（超过 ' . round(IMPORT_MD_MAX_BYTES / 1048576, 1) . ' MB）';
            continue;
        }
        // 非 UTF-8（常见于 Windows 记事本存的 GBK）尝试转码，转不了就跳过
        if (function_exists('mb_check_encoding') && !mb_check_encoding($raw, 'UTF-8')) {
            $conv = function_exists('mb_convert_encoding')
                ? @mb_convert_encoding($raw, 'UTF-8', 'GB18030,GBK,BIG5')
                : false;
            if (!is_string($conv) || $conv === '' || !mb_check_encoding($conv, 'UTF-8')) {
                $skipped[] = $name . '（编码不是 UTF-8，请另存为 UTF-8 再导入）';
                continue;
            }
            $raw = $conv;
        }
        $sources[] = ['name' => $name, 'raw' => $raw];
    }
    return ['sources' => $sources, 'skipped' => $skipped];
}

/**
 * 把解析好的来源导入 $data（essays 笔记 / updates 动态），全部存草稿
 * 同名同日期的已有条目跳过，防重复导入堆积。
 * @param array $sources [['name'=>文件名或'', 'raw'=>原文, 'title_hint'=>可选], ...]
 * @return array{ok:int,skip:int,details:array<int,string>} details 只记跳过原因
 */
function import_md_run(array &$data, string $target, array $sources, array $preSkipped = []): array {
    $target = $target === 'updates' ? 'updates' : 'essays';
    if (!isset($data[$target]) || !is_array($data[$target])) $data[$target] = [];

    $lower = static function (string $s): string {
        return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
    };
    $exists = [];
    foreach ($data[$target] as $row) {
        if (!is_array($row)) continue;
        $d = import_md_date($row['date'] ?? '');
        $exists[$lower(trim((string)($row['title'] ?? ''))) . '|' . $d] = true;
    }

    $ok = 0;
    $details = array_values($preSkipped);
    foreach ($sources as $src) {
        $name = (string)($src['name'] ?? '');
        $label = $name !== '' ? $name : '粘贴的文本';
        $p = import_md_parse((string)($src['raw'] ?? ''), $name, (string)($src['title_hint'] ?? ''));
        if (!$p['ok']) { $details[] = $label . '（' . $p['error'] . '）'; continue; }
        $key = $lower($p['title']) . '|' . $p['date'];
        if (isset($exists[$key])) { $details[] = $label . '（已有同名同日期的条目）'; continue; }
        $exists[$key] = true;

        $item = [
            'id' => function_exists('nid') ? nid() : 'n' . bin2hex(random_bytes(10)),
            'created_at' => date('Y-m-d H:i:s'),
            'title' => $p['title'],
            // 日期统一存 YYYY-MM-DD（与后台保存、动态一致）；旧版导入的点分日期靠显示层 content_date_display() 兜底
            'date' => $p['date'],
            'tags' => $p['tags'],
            'status' => 'draft',
            'publish_at' => import_md_draft_at(),
        ];
        if ($target === 'essays') {
            $item['content'] = $p['body'];
            $item['excerpt'] = $p['excerpt'];
            $item['cat'] = $p['cat'];
        } else {
            $text = import_md_plain($p['body']);
            if ($text === '') $text = $p['excerpt'];
            $item['text'] = function_exists('mb_substr') ? mb_substr($text, 0, 2000, 'UTF-8') : substr($text, 0, 2000);
        }
        $data[$target][] = $item;
        $ok++;
    }
    return ['ok' => $ok, 'skip' => count($details), 'details' => $details];
}

/** 导入结果一句话报告（给后台 flash 提示用，长度封顶免得 URL 太长） */
function import_md_report_msg(array $report, string $target): string {
    $label = $target === 'updates' ? '动态' : '笔记';
    $msg = '导入完成：成功 ' . (int)$report['ok'] . ' 篇，已存为' . $label . '草稿（前台不会显示，检查后到「'
        . $label . '」列表发布）；跳过 ' . (int)$report['skip'] . ' 篇';
    $details = (array)($report['details'] ?? []);
    if ($details) {
        $show = array_map(static function ($d) {
            $d = (string)$d;
            return function_exists('mb_substr') ? mb_substr($d, 0, 80, 'UTF-8') : substr($d, 0, 80);
        }, array_slice($details, 0, 5));
        $msg .= '。跳过：' . implode('；', $show);
        if (count($details) > count($show)) $msg .= '；等共 ' . count($details) . ' 个';
    }
    return $msg;
}
