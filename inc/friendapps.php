<?php
/**
 * 友链自助申请
 * ------------------------------------------------------------------
 * 前台 /friend-apply.php 提交 → data/friend_apps.json（pending）
 * 后台「友链申请」审核：通过 → 自动写入 data/content.json 的 friends，并生成一条动态
 * 数据不引数据库，仍走 JSON。
 */
require_once __DIR__ . '/../lib.php';

function fa_file(): string {
    return dirname(DATA_FILE) . '/friend_apps.json';
}

function fa_load(): array {
    if (!is_file(fa_file())) return [];
    $raw = json_decode((string)@file_get_contents(fa_file()), true);
    return is_array($raw) ? $raw : [];
}

function fa_save(array $rows): bool {
    $json = json_encode(array_values($rows), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    return is_string($json) && write_auto(fa_file(), $json);
}

/** 校验并新增一条申请；返回 [ok, message, id] */
function fa_add(array $in): array {
    $name = clean_text((string)($in['name'] ?? ''), 40);
    $url  = trim((string)($in['url'] ?? ''));
    $desc = clean_text((string)($in['desc'] ?? ''), 120);
    $avatar = trim((string)($in['avatar'] ?? ''));
    $email = trim((string)($in['email'] ?? ''));

    if ($name === '') return [false, '请填写站点名称', ''];
    if ($url === '' || !preg_match('#^https?://#i', $url) || !filter_var($url, FILTER_VALIDATE_URL)) {
        return [false, '请填写正确的网址（以 http:// 或 https:// 开头）', ''];
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) return [false, '邮箱格式不正确', ''];
    if ($avatar !== '' && !valid_resource_url($avatar)) return [false, '头像地址无效', ''];

    $rows = fa_load();
    // 同一网址重复提交：更新而不是堆积
    foreach ($rows as $i => $row) {
        if (rtrim((string)($row['url'] ?? ''), '/') === rtrim($url, '/')) {
            if (($row['status'] ?? '') === 'pending') {
                $rows[$i]['name'] = $name;
                $rows[$i]['desc'] = $desc;
                $rows[$i]['avatar'] = $avatar;
                $rows[$i]['email'] = $email;
                $rows[$i]['time'] = now_str();
                fa_save($rows);
                return [true, '已更新你的申请，请等待站长审核', (string)($row['id'] ?? '')];
            }
            if (($row['status'] ?? '') === 'approved') {
                return [false, '这个网址已经在友链里了', (string)($row['id'] ?? '')];
            }
        }
    }
    $id = 'fa' . date('YmdHis') . bin2hex(random_bytes(3));
    array_unshift($rows, [
        'id' => $id,
        'name' => $name,
        'url' => $url,
        'desc' => $desc,
        'avatar' => $avatar,
        'email' => $email,
        'time' => now_str(),
        'status' => 'pending',
        'note' => '',
        'ip' => function_exists('sec_client_ip') ? sec_client_ip() : '',
    ]);
    if (count($rows) > 500) $rows = array_slice($rows, 0, 500);
    fa_save($rows);
    return [true, '提交成功，站长审核通过后会显示在友链里', $id];
}

function fa_pending_count(): int {
    $n = 0;
    foreach (fa_load() as $row) {
        if (($row['status'] ?? '') === 'pending') $n++;
    }
    return $n;
}

function fa_update(string $id, string $status, string $note = ''): bool {
    if (!in_array($status, ['pending', 'approved', 'rejected'], true)) return false;
    $rows = fa_load();
    $ok = false;
    foreach ($rows as $i => $row) {
        if ((string)($row['id'] ?? '') !== $id) continue;
        $rows[$i]['status'] = $status;
        $rows[$i]['note'] = clean_text($note, 200);
        $rows[$i]['reviewed_at'] = now_str();
        $ok = true;
        break;
    }
    return $ok && fa_save($rows);
}

function fa_find(string $id): ?array {
    foreach (fa_load() as $row) {
        if ((string)($row['id'] ?? '') === $id) return $row;
    }
    return null;
}

function fa_delete(string $id): bool {
    $rows = fa_load();
    $kept = array_values(array_filter($rows, static function ($r) use ($id) {
        return (string)($r['id'] ?? '') !== $id;
    }));
    if (count($kept) === count($rows)) return false;
    return fa_save($kept);
}
