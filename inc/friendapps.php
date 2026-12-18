<?php
/**
 * 友链自助申请
 * ------------------------------------------------------------------
 * 前台 /friend-apply.php 提交 → data/friend_apps.json（pending）
 * 后台「友链申请」审核：通过 → 自动写入 data/content.json 的 friends，并生成一条动态
 * 数据不引数据库，仍走 JSON。
 */
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath((string)$_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}
require_once __DIR__ . '/../lib.php';

function fa_file(): string {
    return dirname(DATA_FILE) . '/friend_apps.json';
}

function fa_load(): array {
    if (!is_file(fa_file())) return [];
    try {
        $raw = DsjieStorage::readJson(fa_file(), []);
    } catch (DsjieStorageException $e) {
        error_log('[dsjie] friend_apps.json corrupt, treating as empty until restored.');
        return [];
    }
    return is_array($raw) ? $raw : [];
}

function fa_save(array $rows): bool {
    return DsjieStorage::writeJson(fa_file(), array_values($rows));
}

/** 校验并新增一条申请；返回 [ok, message, id] */
function fa_add(array $in): array {
    $name = clean_text((string)($in['name'] ?? ''), 40);
    $url  = mb_substr(trim((string)($in['url'] ?? '')), 0, 500, 'UTF-8');
    $desc = clean_text((string)($in['desc'] ?? ''), 120);
    $avatar = mb_substr(trim((string)($in['avatar'] ?? '')), 0, 500, 'UTF-8');
    $email = mb_substr(trim((string)($in['email'] ?? '')), 0, 254, 'UTF-8');

    if ($name === '') return [false, '请填写站点名称', ''];
    if ($url === '' || !preg_match('#^https?://#i', $url) || !filter_var($url, FILTER_VALIDATE_URL)
        || parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_PASS) !== null) {
        return [false, '请填写正确的网址（以 http:// 或 https:// 开头）', ''];
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) return [false, '邮箱格式不正确', ''];
    if ($avatar !== '' && !valid_resource_url($avatar)) return [false, '头像地址无效', ''];

    // 锁内读-改-写：并发申请不互相覆盖；文件损坏报错停手，不把空名单写回
    try {
        return DsjieStorage::withLock(fa_file(), static function () use ($name, $url, $desc, $avatar, $email) {
            $rows = DsjieStorage::readJson(fa_file(), []);
            if (!is_array($rows)) $rows = [];
            // 同一网址重复提交：更新而不是堆积
            foreach ($rows as $i => $row) {
                if (rtrim((string)($row['url'] ?? ''), '/') === rtrim($url, '/')) {
                    if (($row['status'] ?? '') === 'pending') {
                        $rows[$i]['name'] = $name;
                        $rows[$i]['desc'] = $desc;
                        $rows[$i]['avatar'] = $avatar;
                        $rows[$i]['email'] = $email;
                        $rows[$i]['time'] = now_str();
                        return fa_save($rows)
                            ? [true, '已更新你的申请，请等待站长审核', (string)($row['id'] ?? '')]
                            : [false, '提交失败：服务器无法保存申请，请稍后再试。', ''];
                    }
                    if (($row['status'] ?? '') === 'approved') {
                        return [false, '这个网址已经在友链里了', (string)($row['id'] ?? '')];
                    }
                }
            }
            $id = 'fa' . bin2hex(random_bytes(9));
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
            return fa_save($rows)
                ? [true, '提交成功，站长审核通过后会显示在友链里', $id]
                : [false, '提交失败：服务器无法保存申请，请稍后再试。', ''];
        });
    } catch (DsjieStorageException $e) {
        error_log('[dsjie] friend app add refused: ' . $e->getMessage());
        return [false, '提交失败：站点数据出了点问题，请稍后再试，或联系站长。', ''];
    }
}
function fa_pending_count(): int {
    $n = 0;
    foreach (fa_load() as $row) {
        if (($row['status'] ?? '') === 'pending') $n++;
    }
    return $n;
}

/**
 * 审核结果邮件（通过/拒绝时发给申请者，与申请表单「用于接收审核结果」文案对齐）。
 * 无邮箱、SMTP 未配置或发送失败都返回 false，不影响审核本身。
 */
function fa_notify_review(array $row, string $status, string $note = ''): bool {
    $email = trim((string)($row['email'] ?? ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return false;
    if (!in_array($status, ['approved', 'rejected'], true)) return false;
    $name = (string)($row['name'] ?? '');
    $url = (string)($row['url'] ?? '');
    $approved = $status === 'approved';
    $subject = $approved ? '友链申请已通过' : '友链申请审核结果';
    $intro = $approved
        ? '你的友链申请已通过审核，站点已经出现在友链列表里。'
        : '很抱歉，你的友链申请这次没有通过审核。';
    $details = ['站点名称' => $name, '网址' => $url, '审核结果' => $approved ? '已通过' : '未通过'];
    if (trim($note) !== '') $details['站长留言'] = trim($note);
    $body = $intro . "\n\n站点：{$name}\n网址：{$url}"
        . (trim($note) !== '' ? "\n站长留言：" . trim($note) : '') . "\n";
    $html = function_exists('notification_email_html')
        ? notification_email_html($subject, $intro, $details)
        : '';
    return function_exists('send_notification_email')
        && send_notification_email($email, $subject, $body, $html);
}

function fa_update(string $id, string $status, string $note = ''): bool {
    if (!in_array($status, ['pending', 'approved', 'rejected'], true)) return false;
    $changedRow = null;
    try {
        $ok = DsjieStorage::withLock(fa_file(), static function () use ($id, $status, $note, &$changedRow) {
            $rows = DsjieStorage::readJson(fa_file(), []);
            if (!is_array($rows)) $rows = [];
            $found = false;
            foreach ($rows as $i => $row) {
                if ((string)($row['id'] ?? '') !== $id) continue;
                $found = true;
                $prev = (string)($row['status'] ?? 'pending');
                $rows[$i]['status'] = $status;
                $rows[$i]['note'] = clean_text($note, 200);
                $rows[$i]['reviewed_at'] = now_str();
                if ($prev !== $status) $changedRow = $rows[$i];
                break;
            }
            if (!$found) return false;
            return fa_save($rows);
        });
    } catch (DsjieStorageException $e) {
        error_log('[dsjie] friend app update refused: ' . $e->getMessage());
        return false;
    }
    if (!$ok) return false;
    // 状态真正变化时才发审核邮件，避免重复点击重复发信
    if ($changedRow !== null) {
        try {
            fa_notify_review($changedRow, $status, $note);
        } catch (Throwable $e) {
            error_log('[dsjie] friend app review mail failed: ' . $e->getMessage());
        }
    }
    return true;
}

function fa_find(string $id): ?array {
    foreach (fa_load() as $row) {
        if ((string)($row['id'] ?? '') === $id) return $row;
    }
    return null;
}

function fa_delete(string $id): bool {
    try {
        return DsjieStorage::withLock(fa_file(), static function () use ($id) {
            $rows = DsjieStorage::readJson(fa_file(), []);
            if (!is_array($rows)) $rows = [];
            $kept = array_values(array_filter($rows, static function ($r) use ($id) {
                return (string)($r['id'] ?? '') !== $id;
            }));
            if (count($kept) === count($rows)) return false;
            return fa_save($kept);
        });
    } catch (DsjieStorageException $e) {
        error_log('[dsjie] friend app delete refused: ' . $e->getMessage());
        return false;
    }
}
