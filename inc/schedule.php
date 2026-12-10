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

/** 解析发布时间；空或非法返回 0 */
function sched_time($value): int {
    $v = trim((string)$value);
    if ($v === '') return 0;
    $v = str_replace(['/', '.'], '-', $v);
    $ts = strtotime($v);
    return $ts === false ? 0 : $ts;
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
