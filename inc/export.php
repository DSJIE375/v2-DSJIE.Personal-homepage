<?php
/**
 * 数据导出：把作品 / 笔记 / 图库 / 下载 / 动态 / 友链 / 留言 单独导出
 * ------------------------------------------------------------------
 * 支持 JSON（完整字段，换站直接导入）、CSV（Excel 打开不亂码）、Markdown（笔记/作品打包成文）
 * 不导出任何账号、密钥、SMTP 等敏感数据。
 */
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath((string)$_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

function export_types(): array {
    return [
        'works' => '作品',
        'essays' => '笔记',
        'gallery' => '图库',
        'downloads' => '下载',
        'updates' => '动态',
        'friends' => '友链',
        'messages' => '留言',
    ];
}

function export_formats(): array {
    return ['json' => 'JSON（完整字段）', 'csv' => 'CSV（Excel 可直接打开）', 'md' => 'Markdown（文章打包）'];
}

/** 递归打码任意层级的 email 字段并去掉角色签名（回复里的邮箱同样处理） */
function export_mask_emails($value) {
    if (!is_array($value)) return $value;
    $out = [];
    foreach ($value as $k => $v) {
        if ($k === 'role_sig') continue;
        if ($k === 'email' && is_string($v)) {
            $out[$k] = function_exists('mask_mail') ? mask_mail($v) : '***';
        } elseif (is_array($v)) {
            $out[$k] = export_mask_emails($v);
        } else {
            $out[$k] = $v;
        }
    }
    return $out;
}

/** 导出时去掉留言里的敏感字段 */
function export_sanitize(string $type, array $rows): array {
    $out = [];
    foreach ($rows as $row) {
        if (!is_array($row)) continue;
        if ($type === 'messages') $row = export_mask_emails($row);
        $out[] = $row;
    }
    return $out;
}

/**
 * CSV 公式注入防护：以 = + - @ 或制表/回车开头的单元格，
 * Excel/WPS 打开时可能当公式执行，前置单引号使其按文本处理。
 */
function export_csv_cell(string $v): string {
    if ($v !== '' && preg_match('/^[\s]*[=+\-@\t\r]/', $v)) {
        return "'" . $v;
    }
    return $v;
}

function export_csv(array $rows): string {
    if (!$rows) return "\xEF\xBB\xBF暂无数据\r\n";
    $keys = [];
    foreach ($rows as $row) {
        if (is_array($row)) foreach (array_keys($row) as $k) $keys[$k] = true;
    }
    $cols = array_keys($keys);
    $fh = fopen('php://temp', 'r+');
    fwrite($fh, "\xEF\xBB\xBF");
    fputcsv($fh, array_map('export_csv_cell', $cols));
    foreach ($rows as $row) {
        $line = [];
        foreach ($cols as $c) {
            $v = $row[$c] ?? '';
            if (is_array($v)) $v = json_encode($v, JSON_UNESCAPED_UNICODE);
            $line[] = export_csv_cell((string)$v);
        }
        fputcsv($fh, $line);
    }
    rewind($fh);
    $csv = stream_get_contents($fh);
    fclose($fh);
    return (string)$csv;
}

function export_markdown(string $type, array $rows): string {
    $label = export_types()[$type] ?? $type;
    $out = "# " . $label . "导出\n\n> 导出时间：" . date('Y-m-d H:i') . "，共 " . count($rows) . " 条\n\n---\n\n";
    foreach ($rows as $row) {
        $title = (string)($row['title'] ?? $row['caption'] ?? $row['name'] ?? $row['text'] ?? '未命名');
        $out .= '## ' . $title . "\n\n";
        if (!empty($row['date'])) $out .= '- 日期：' . content_date_display($row['date']) . "\n";
        if (!empty($row['tech'])) $out .= '- 技术栈：' . $row['tech'] . "\n";
        if (!empty($row['url'])) $out .= '- 链接：' . $row['url'] . "\n";
        if (!empty($row['tags'])) $out .= '- 标签：' . (is_array($row['tags']) ? implode(' / ', $row['tags']) : $row['tags']) . "\n";
        $out .= "\n";
        $body = trim((string)($row['content'] ?? $row['desc'] ?? $row['excerpt'] ?? $row['text'] ?? $row['note'] ?? ''));
        if ($body !== '') $out .= $body . "\n\n";
        $out .= "---\n\n";
    }
    return $out;
}

/**
 * 生成导出的文件
 * @param array $types 要导出的类型
 * @param string $fmt  json|csv|md
 * @return array{name:string,mime:string,body:string}|null
 */
function export_build(array $data, array $types, string $fmt): ?array {
    $types = array_values(array_intersect(array_keys(export_types()), $types));
    if (!$types) return null;
    $fmt = in_array($fmt, ['json', 'csv', 'md'], true) ? $fmt : 'json';
    $stamp = date('Ymd-His');

    if (count($types) === 1) {
        $type = $types[0];
        $rows = export_sanitize($type, (array)($data[$type] ?? []));
        $base = 'dsjie-' . $type . '-' . $stamp;
        if ($fmt === 'json') {
            return ['name' => $base . '.json', 'mime' => 'application/json; charset=utf-8',
                'body' => (string)json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)];
        }
        if ($fmt === 'csv') return ['name' => $base . '.csv', 'mime' => 'text/csv; charset=utf-8', 'body' => export_csv($rows)];
        return ['name' => $base . '.md', 'mime' => 'text/markdown; charset=utf-8', 'body' => export_markdown($type, $rows)];
    }

    // 多类型：统一打包成 JSON（结构清晰，方便迁移）；CSV 只适合单表，多类型合并成 md 分段
    $bundle = ['exported_at' => date('c'), 'site' => (string)($data['site']['name'] ?? ''), 'data' => []];
    foreach ($types as $type) {
        $bundle['data'][$type] = export_sanitize($type, (array)($data[$type] ?? []));
    }
    $base = 'dsjie-export-' . $stamp;
    if ($fmt === 'md') {
        $body = '';
        foreach ($types as $type) $body .= export_markdown($type, $bundle['data'][$type]) . "\n\n";
        return ['name' => $base . '.md', 'mime' => 'text/markdown; charset=utf-8', 'body' => $body];
    }
    return ['name' => $base . '.json', 'mime' => 'application/json; charset=utf-8',
        'body' => (string)json_encode($bundle, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)];
}

/** 输入数据量预览 */
function export_counts(array $data): array {
    $out = [];
    foreach (array_keys(export_types()) as $t) $out[$t] = count((array)($data[$t] ?? []));
    return $out;
}
