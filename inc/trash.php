<?php
/**
 * 回收站：删除的内容先进回收站，保留 7 天，可随时恢复
 * ------------------------------------------------------------------
 * 数据文件：data/trash.json（不进 content.json，避免污染前台数据）
 * 结构：[{ tid, type, item, deleted_at, expire_at, by }]
 * 规则：
 *   - 只收内容型条目（作品/笔记/图库/动态/友链/下载/留言），带完整原始字段
 *   - 超过 7 天自动清理；单个回收站最多保留 300 条（超了丢最旧的）
 *   - 恢复时若原 id 已存在 → 生成新 id 追加，绝不覆盖现有内容
 */
require_once __DIR__ . '/../lib.php';

function trash_ttl_days(): int {
    return 7;
}

function trash_file(): string {
    return dirname(DATA_FILE) . '/trash.json';
}

function trash_load(): array {
    $file = trash_file();
    $rows = [];
    if (is_file($file)) {
        $raw = (string)@file_get_contents($file);
        $rows = json_decode($raw, true);
        if (!is_array($rows)) $rows = [];
    }
    // 过期清理
    $now = time();
    $kept = [];
    $changed = false;
    foreach ($rows as $row) {
        if (!is_array($row)) { $changed = true; continue; }
        $expire = (int)($row['expire_at'] ?? 0);
        if ($expire > 0 && $expire < $now) { $changed = true; continue; }
        $kept[] = $row;
    }
    if (count($kept) > 300) { $kept = array_slice($kept, 0, 300); $changed = true; }
    if ($changed) trash_save($kept);
    return $kept;
}

function trash_save(array $rows): bool {
    $json = json_encode(array_values($rows), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    return is_string($json) && write_auto(trash_file(), $json);
}

/** 放进回收站，返回 tid */
function trash_add(string $type, array $item, string $label = ''): string {
    $rows = trash_load();
    $tid = 't' . date('YmdHis') . bin2hex(random_bytes(3));
    array_unshift($rows, [
        'tid' => $tid,
        'type' => $type,
        'label' => $label,
        'item' => $item,
        'deleted_at' => date('Y-m-d H:i:s'),
        'expire_at' => time() + trash_ttl_days() * 86400,
        'by' => 'admin',
    ]);
    trash_save($rows);
    return $tid;
}

function trash_find(string $tid): ?array {
    foreach (trash_load() as $row) {
        if (($row['tid'] ?? '') === $tid) return $row;
    }
    return null;
}

function trash_drop(string $tid): bool {
    $rows = trash_load();
    $kept = array_values(array_filter($rows, static function ($r) use ($tid) {
        return (string)($r['tid'] ?? '') !== $tid;
    }));
    if (count($kept) === count($rows)) return false;
    return trash_save($kept);
}

function trash_empty(): bool {
    return trash_save([]);
}

/** 剩余可恢复天数（向上取整，最少 0） */
function trash_days_left(array $row): int {
    $left = (int)($row['expire_at'] ?? 0) - time();
    return $left > 0 ? (int)ceil($left / 86400) : 0;
}

/** 条目显示名：不同内容类型的标题字段不一样 */
function trash_label(string $type, array $item): string {
    foreach (['title', 'caption', 'name', 'text', 'file'] as $key) {
        $v = trim((string)($item[$key] ?? ''));
        if ($v !== '') return mb_substr(strip_tags($v), 0, 40, 'UTF-8');
    }
    return '未命名';
}
