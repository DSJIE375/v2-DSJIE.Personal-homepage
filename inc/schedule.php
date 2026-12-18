<?php
/**
 * 定时发布
 * ------------------------------------------------------------------
 * 每条内容可填 publish_at（YYYY-MM-DD HH:MM）。到点之前：
 *   - 前台不显示（列表、搜索、RSS、sitemap 都跳过）
 *   - 后台照常能看到，列表里标「待发布 · 还有 x」
 * 时间到了自动上线，不需要 cron：前台每次读取时按当前时间过滤。
 */

function sched_types(): array {
    return ['works', 'essays', 'gallery', 'updates', 'downloads', 'friends'];
}

/**
 * 解析发布时间；空或非法返回 0。
 * 严格校验：2026-02-30、2026-13-01、25:00 这类不存在的日期/时间直接判非法，
 * 不再被 strtotime 悄悄滚到下个月（填错就该报错，而不是变成立即/错时发布）。
 * 接受 YYYY-MM-DD[ HH:MM[:SS]]（分隔符 - / . 与 T 都认）。
 */
function sched_time($value): int {
    if (!is_string($value) && !is_int($value)) return 0;
    $v = trim((string)$value);
    if ($v === '') return 0;
    $v = str_replace(['/', '.', 'T'], ['-', '-', ' '], $v);
    if (!preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})(?:\s+(\d{1,2}):(\d{2})(?::(\d{2}))?)?$/', $v, $m)) return 0;
    $y = (int)$m[1]; $mo = (int)$m[2]; $d = (int)$m[3];
    $h = isset($m[4]) && $m[4] !== '' ? (int)$m[4] : 0;
    $mi = isset($m[5]) && $m[5] !== '' ? (int)$m[5] : 0;
    $se = isset($m[6]) && $m[6] !== '' ? (int)$m[6] : 0;
    if (!checkdate($mo, $d, $y) || $h > 23 || $mi > 59 || $se > 59) return 0;
    $ts = mktime($h, $mi, $se, $mo, $d, $y);
    return $ts === false ? 0 : $ts;
}

/** 归一化发布时间字符串；非法返回 null（空串返回空串 = 立即发布） */
function sched_normalize($value): ?string {
    if (!is_string($value) && !is_int($value)) return null;
    if (trim((string)$value) === '') return '';
    $ts = sched_time($value);
    return $ts > 0 ? date('Y-m-d H:i', $ts) : null;
}

/** live=已发布 / scheduled=待发布 */
function sched_state(array $item): string {
    $ts = sched_time($item['publish_at'] ?? '');
    if ($ts > 0 && $ts > time()) return 'scheduled';
    return 'live';
}

function sched_is_future(array $item): bool {
    return sched_state($item) === 'scheduled';
}

/** 距离发布还有多久（人话） */
function sched_left(array $item): string {
    $ts = sched_time($item['publish_at'] ?? '');
    $left = $ts - time();
    if ($left <= 0) return '';
    if ($left < 3600) return '还有 ' . max(1, (int)round($left / 60)) . ' 分钟';
    if ($left < 86400) return '还有 ' . (int)round($left / 3600) . ' 小时';
    return '还有 ' . (int)round($left / 86400) . ' 天';
}

/**
 * 前台数据过滤：把「还没到点」的条目从各内容列表里拿掉
 * 只影响前台读取，不改动 content.json；后台依旧全部可见可编辑。
 */
function sched_filter_data(array $data): array {
    // 访问触发：前台 / 后台每次读数据都顺手检查有没有刚到点上线的内容，
    // 有就提醒站长一次（标记防重复）。检查失败绝不影响页面打开。
    if (PHP_SAPI !== 'cli') {
        try { sched_check_due_notifications($data); } catch (Throwable $e) { /* 静默 */ }
    }
    foreach (sched_types() as $type) {
        if (empty($data[$type]) || !is_array($data[$type])) continue;
        $data[$type] = array_values(array_filter($data[$type], static function ($item) {
            return is_array($item) ? !sched_is_future($item) : false;
        }));
    }
    return $data;
}

/** 后台提示：接下来 7 天要自动上线的条目 */
function sched_upcoming(array $data, int $limit = 5): array {
    $rows = [];
    foreach (sched_types() as $type) {
        foreach ((array)($data[$type] ?? []) as $item) {
            if (!is_array($item) || !sched_is_future($item)) continue;
            $rows[] = [
                'type' => $type,
                'title' => (string)($item['title'] ?? $item['caption'] ?? $item['name'] ?? '未命名'),
                'at' => (string)($item['publish_at'] ?? ''),
                'ts' => sched_time($item['publish_at'] ?? ''),
            ];
        }
    }
    usort($rows, static function ($a, $b) { return $a['ts'] <=> $b['ts']; });
    return array_slice($rows, 0, $limit);
}

/** 内容类型中文名（提醒邮件 / 概览「刚上线」共用） */
function sched_type_label(string $type): string {
    $labels = ['works' => '作品', 'essays' => '笔记', 'gallery' => '图库',
               'updates' => '动态', 'downloads' => '下载', 'friends' => '友链'];
    return $labels[$type] ?? $type;
}

/**
 * 近 $days 天内刚到点上线的内容（publish_at 已过、不是草稿），新在前。
 * 只看近几天：老站升级后，历史上早就上线的定时内容不会被当成「刚上线」刷屏。
 */
function sched_just_live(array $data, int $days = 7): array {
    $now = time();
    $since = $now - max(1, $days) * 86400;
    $rows = [];
    foreach (sched_types() as $type) {
        foreach ((array)($data[$type] ?? []) as $item) {
            if (!is_array($item)) continue;
            if ((string)($item['status'] ?? '') === 'draft') continue;
            $at = trim((string)($item['publish_at'] ?? ''));
            $ts = sched_time($at);
            if ($ts <= $since || $ts > $now) continue;
            $rows[] = [
                'type' => $type,
                'label' => sched_type_label($type),
                'id' => (string)($item['id'] ?? ''),
                'title' => (string)($item['title'] ?? $item['caption'] ?? $item['name'] ?? '未命名'),
                'at' => $at,
                'ts' => $ts,
                // 已提醒过「这一次的发布时间」才算提醒过；改了 publish_at 会重新提醒
                'notified' => (string)($item['sched_notified_for'] ?? '') === $at,
            ];
        }
    }
    usort($rows, static function ($a, $b) { return $b['ts'] <=> $a['ts']; });
    return $rows;
}

/**
 * 到点提醒：刚上线且还没提醒过的内容，汇总发一封邮件给站长，并标记已提醒。
 * - 开关 site.mail_on_schedule，默认开（邮件通知页可关）。
 * - 无论开关关 / 没配邮箱 / 发信失败都照样标记，避免每次访问重复尝试；
 *   概览页「刚上线」仍能看到。发信失败只记日志，不影响访客打开页面。
 * - 标记在锁内读-改-写（update_data），两个访客同时打开也只发一封。
 * 返回本次新提醒的条目（没有则空数组）。
 */
function sched_check_due_notifications(array $data): array {
    static $done = false;
    if ($done) return [];
    $done = true;
    $due = array_values(array_filter(sched_just_live($data), static function ($r) {
        return empty($r['notified']);
    }));
    if (!$due) return [];
    if (!function_exists('update_data')) return [];

    $result = update_data(static function (array $fresh) {
        // 锁内按最新数据再查一遍：别人可能已经提醒并标记过了
        $rows = array_values(array_filter(sched_just_live($fresh), static function ($r) {
            return empty($r['notified']);
        }));
        if (!$rows) return [null, ['rows' => [], 'mail_on' => false]];
        $keys = [];
        foreach ($rows as $r) $keys[$r['type'] . '|' . $r['id'] . '|' . $r['at']] = true;
        foreach (sched_types() as $type) {
            foreach ((array)($fresh[$type] ?? []) as $i => $item) {
                if (!is_array($item)) continue;
                $key = $type . '|' . (string)($item['id'] ?? '') . '|' . trim((string)($item['publish_at'] ?? ''));
                if (!isset($keys[$key])) continue;
                $fresh[$type][$i]['sched_notified_for'] = trim((string)($item['publish_at'] ?? ''));
                $fresh[$type][$i]['sched_notified_at'] = date('Y-m-d H:i');
            }
        }
        $mailOn = (string)($fresh['site']['mail_on_schedule'] ?? '1') === '1';
        return [$fresh, ['rows' => $rows, 'mail_on' => $mailOn]];
    });
    $rows = (array)($result['rows'] ?? []);
    if (!$rows) return $rows;
    // 定时上线的新笔记/新动态也通知订阅者（内部防重复）
    if (function_exists('feat_notify_scheduled')) {
        try { feat_notify_scheduled($rows, $data); } catch (Throwable $e) { /* 静默 */ }
    }
    if (empty($result['mail_on'])) return $rows;

    $to = function_exists('identity_config')
        ? trim((string)(identity_config()['mail_notify_to'] ?? '')) : '';
    if ($to === '' || !function_exists('send_notification_email')) return $rows;

    $lines = [];
    $details = [];
    foreach ($rows as $r) {
        $lines[] = '· [' . $r['label'] . '] ' . $r['title'] . '（' . $r['at'] . ' 上线）';
        $details[$r['label'] . ' · ' . $r['at']] = $r['title'];
    }
    $subject = count($rows) === 1
        ? '定时内容已上线：' . $rows[0]['title']
        : count($rows) . ' 条定时内容已上线';
    $body = "你定时发布的内容已经到点上线，访客现在能看到了。\n\n"
        . implode("\n", $lines) . "\n\n想关掉这类提醒，去后台「邮件通知」里关「定时上线」。\n";
    $html = function_exists('notification_email_html')
        ? notification_email_html($subject, '你定时发布的内容已经到点上线，访客现在能看到了。', $details)
        : '';
    try {
        if (!send_notification_email($to, $subject, $body, $html)) {
            error_log('[dsjie] 定时上线提醒邮件发送失败（已标记，不重复发送）。');
        }
    } catch (Throwable $e) {
        error_log('[dsjie] 定时上线提醒邮件异常：' . $e->getMessage());
    }
    return $rows;
}
