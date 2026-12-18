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
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath((string)$_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}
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
        try {
            $rows = DsjieStorage::readJson($file, []);
        } catch (DsjieStorageException $e) {
            error_log('[dsjie] trash.json corrupt, treating as empty until restored.');
            $rows = [];
        }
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
    return DsjieStorage::writeJson(trash_file(), array_values($rows));
}

/** 放进回收站，成功返回 tid，失败返回 ''（调用方据此不删原条目、不报成功） */
function trash_add(string $type, array $item, string $label = ''): string {
    $tid = 't' . bin2hex(random_bytes(9));
    $row = [
        'tid' => $tid,
        'type' => $type,
        'label' => $label,
        'item' => $item,
        'deleted_at' => date('Y-m-d H:i:s'),
        'expire_at' => time() + trash_ttl_days() * 86400,
        'by' => 'admin',
    ];
    try {
        DsjieStorage::updateJson(trash_file(), static function ($rows) use ($row) {
            if (!is_array($rows)) $rows = [];
            array_unshift($rows, $row);
            return array_slice($rows, 0, 300);
        }, []);
    } catch (DsjieStorageException $e) {
        error_log('[dsjie] trash_add failed: ' . $e->getMessage());
        return '';
    }
    return $tid;
}

function trash_find(string $tid): ?array {
    foreach (trash_load() as $row) {
        if (($row['tid'] ?? '') === $tid) return $row;
    }
    return null;
}

function trash_drop(string $tid): bool {
    $found = false;
    try {
        DsjieStorage::updateJson(trash_file(), static function ($rows) use ($tid, &$found) {
            if (!is_array($rows)) return null;
            $kept = array_values(array_filter($rows, static function ($r) use ($tid) {
                return (string)($r['tid'] ?? '') !== $tid;
            }));
            $found = count($kept) !== count($rows);
            return $found ? $kept : null;
        }, []);
    } catch (DsjieStorageException $e) {
        return false;
    }
    return $found;
}

function trash_empty(): bool {
    // 文件已损坏时不清空覆盖（保留隔离副本供恢复），明确报失败
    try {
        DsjieStorage::readJson(trash_file(), []);
    } catch (DsjieStorageException $e) {
        error_log('[dsjie] trash_empty refused: ' . $e->getMessage());
        return false;
    }
    return trash_save([]);
}

/**
 * 恢复一条回收站记录（正确顺序：先把内容保存成功，再删回收站记录）。
 * - ID 与现有内容冲突时重新分配新 ID（留言含回复 ID 一并处理），绝不覆盖；
 * - 保存失败时 $data 保持原样、回收站记录保留，可重试，不丢条目。
 * 后台接线：$res = trash_restore_item($tid, $data); if ($res['ok']) ...
 * @return array{ok:bool,msg:string,type:string,id:string}
 */
function trash_restore_item(string $tid, array &$data): array {
    $row = trash_find($tid);
    if (!$row) return ['ok' => false, 'msg' => '这条记录已经不在回收站里了', 'type' => '', 'id' => ''];
    $type = (string)($row['type'] ?? '');
    $item = (array)($row['item'] ?? []);
    $allowed = ['works', 'essays', 'gallery', 'updates', 'friends', 'downloads', 'messages'];
    if (!in_array($type, $allowed, true) || !isset($data[$type]) || !is_array($data[$type])) {
        return ['ok' => false, 'msg' => '这条内容无法恢复（类型未知）', 'type' => $type, 'id' => ''];
    }
    $existingIds = [];
    foreach ($data[$type] as $it) {
        if (is_array($it) && isset($it['id'])) $existingIds[(string)$it['id']] = true;
        if ($type === 'messages' && is_array($it)) {
            foreach ((array)($it['replies'] ?? []) as $r) {
                if (is_array($r) && isset($r['id'])) $existingIds[(string)$r['id']] = true;
            }
        }
    }
    if (empty($item['id']) || isset($existingIds[(string)$item['id']])) {
        $item['id'] = nid();
    }
    if ($type === 'messages' && isset($item['replies']) && is_array($item['replies'])) {
        foreach ($item['replies'] as $i => $r) {
            if (!is_array($r)) continue;
            if (empty($r['id']) || isset($existingIds[(string)$r['id']])) {
                $item['replies'][$i]['id'] = nid();
            }
            $existingIds[(string)$item['replies'][$i]['id']] = true;
        }
    }
    $next = $data;
    if ($type === 'messages') {
        $next['messages'] = array_merge([$item], (array)$next['messages']);
    } else {
        $next[$type][] = $item;
    }
    // 与最新数据三方合并保存，期间新到的留言不被旧快照盖掉
    try {
        [$savedOk, $next] = save_data_merged($data, $next);
    } catch (DsjieStorageException $e) {
        $savedOk = false;
    }
    if (!$savedOk) {
        return ['ok' => false, 'msg' => '恢复保存失败，回收站记录已保留，请检查 data/ 权限后重试', 'type' => $type, 'id' => ''];
    }
    $data = $next;
    trash_drop($tid);
    return ['ok' => true, 'msg' => '已恢复，回到对应的内容列表里了', 'type' => $type, 'id' => (string)$item['id']];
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
