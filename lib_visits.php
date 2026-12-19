<?php
/** 访问日志库：UA 解析 / 记录前台访问 / 读取日志（由前台 part1 与后台 _a4 加载） */
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath((string)$_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}
require_once __DIR__ . '/boot.php';

/** UA 解析 → [设备, 浏览器, 系统, 是否爬虫] */
function ua_info(string $ua): array {
    $isbot = (bool) preg_match('/bot\/|spider|crawler|crawl|slurp|headless|python-requests|curl\/|wget\/|okhttp|axios|feedfetcher|monitor|scanner|facebookexternalhit|Twitterbot|TelegramBot|WhatsApp|preview/i', $ua);
    $br = '其他';
    if (stripos($ua, 'MicroMessenger') !== false)      $br = '微信内置';
    elseif (preg_match('/MQQBrowser|QQBrowser|QQ\//i', $ua)) $br = 'QQ浏览器';
    elseif (preg_match('/Baiduboxapp|baidubox/i', $ua)) $br = '百度App';
    elseif (preg_match('/Edg\//i', $ua) || stripos($ua, 'Edge/') !== false) $br = 'Edge';
    elseif (preg_match('/OPR\/|Opera/i', $ua))         $br = 'Opera';
    elseif (preg_match('/Firefox\//i', $ua))           $br = 'Firefox';
    elseif (preg_match('/SamsungBrowser/i', $ua))      $br = '三星浏览器';
    elseif (preg_match('/UCBrowser|UBrowser/i', $ua))  $br = 'UC浏览器';
    elseif (preg_match('/Chrome\/|CriOS\//i', $ua))    $br = 'Chrome';
    elseif (preg_match('/Safari\//i', $ua))            $br = 'Safari';
    elseif (preg_match('/MSIE |Trident\//i', $ua))     $br = 'IE';

    $os = '其他';
    if (preg_match('/HarmonyOS|Harmony/i', $ua))           $os = '鸿蒙';
    elseif (preg_match('/Windows Phone/i', $ua))           $os = 'Windows Phone';
    elseif (stripos($ua, 'Windows') !== false)             $os = 'Windows';
    elseif (preg_match('/iPhone|iPad|iPod|CPU OS/i', $ua)) $os = 'iOS';
    elseif (preg_match('/Mac OS X|Macintosh/i', $ua))      $os = 'macOS';
    elseif (preg_match('/Android/i', $ua))                 $os = 'Android';
    elseif (preg_match('/Linux|X11/i', $ua))               $os = 'Linux';

    $dev = '其他';
    if ($isbot)                                                    $dev = '爬虫';
    elseif (preg_match('/iPad|Tablet|PlayBook|SM-P|MiPad/i', $ua)) $dev = '平板';
    elseif (preg_match('/iPhone|iPod/i', $ua))                     $dev = 'iPhone';
    elseif (preg_match('/Android|HarmonyOS/i', $ua))               $dev = '安卓手机';
    elseif (preg_match('/Windows|Macintosh|Linux|X11/i', $ua))     $dev = '电脑';
    return [$dev, $br, $os, $isbot];
}

/** 前台每次页面加载调用；任何异常静默忽略，绝不影响页面输出 */
function visit_log(): void {
    try {
        $ua  = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        // 只用可信代理模型解析 IP（默认 REMOTE_ADDR，不采信可伪造的 XFF）
        $ip = function_exists('sec_client_ip')
            ? sec_client_ip()
            : (string)($_SERVER['REMOTE_ADDR'] ?? '-');
        list($dev, $br, $os, $isbot) = ua_info($ua);
        $row = [
            't'   => date('Y-m-d H:i:s'),
            'ip'  => mb_substr($ip, 0, 45, 'UTF-8'),
            'dev' => $dev, 'br' => $br, 'os' => $os, 'bot' => $isbot ? 1 : 0,
            'p'   => mb_substr((string)($_SERVER['REQUEST_URI'] ?? '/'), 0, 200),
            'r'   => mb_substr((string)($_SERVER['HTTP_REFERER'] ?? ''), 0, 200),
            'ua'  => mb_substr($ua, 0, 300, 'UTF-8'),
        ];
        $dir  = dirname(DATA_FILE);
        $file = $dir . '/visits.php';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        visit_counter_bump($isbot); // 累计浏览次数：在写入本次日志行之前计数，避免首次回填时把本次重复算入
        if (is_file($file) && @filesize($file) > 800000) @rename($file, $dir . '/visits_1.php');
        $json = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        // 每行前缀 <?php exit;// ：被直接请求也只会执行 exit，不会泄露内容
        @file_put_contents($file, "<?php exit;//" . $json . "\n", FILE_APPEND | LOCK_EX);
    } catch (\Throwable $e) {}
}

/**
 * 访客主动定位记录：仅访客在地图弹窗同意浏览器定位后由 analytics.php 写入。
 * 单独存 data/visit_geo.php（归档 visit_geo_1.php），不混入 visits.php，
 * 避免定位上报被算作一次新的页面访问、把 PV/热力图口径算重；
 * 后台访问日志与数据洞察读取后与设备/IP 信息一并展示。
 * 经纬度为高德坐标（GCJ-02），与站长位置同口径，可直接拼高德地图链接。
 */
function visit_geo_log(array $row): bool {
    try {
        $dir = dirname(DATA_FILE);
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $file = $dir . '/visit_geo.php';
        if (is_file($file) && @filesize($file) > 800000) @rename($file, $dir . '/visit_geo_1.php');
        $json = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) return false;
        return @file_put_contents($file, "<?php exit;//" . $json . "\n", FILE_APPEND | LOCK_EX) !== false;
    } catch (\Throwable $e) {
        return false;
    }
}

/** 读取定位记录（新 → 旧；归档一并读入，经纬度不合法的行丢弃） */
function visit_geo_read(): array {
    $out = [];
    $dir = dirname(DATA_FILE);
    foreach ([$dir . '/visit_geo_1.php', $dir . '/visit_geo.php'] as $file) {
        if (!is_file($file)) continue;
        $raw = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($raw)) continue;
        foreach (array_reverse($raw) as $ln) {
            $ln = preg_replace('/^<\?php exit;\/\//', '', (string)$ln);
            $j = json_decode($ln, true);
            if (!is_array($j) || !isset($j['t'], $j['lat'], $j['lng'])) continue;
            if (!is_numeric($j['lat']) || !is_numeric($j['lng'])) continue;
            $lat = (float)$j['lat'];
            $lng = (float)$j['lng'];
            if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) continue;
            if ($lat === 0.0 && $lng === 0.0) continue;
            $j['lat'] = $lat;
            $j['lng'] = $lng;
            $out[] = $j;
        }
    }
    return $out;
}

/** 读取全部日志（新 → 旧；归档 visits_1.php 一并读入） */
function visit_read(): array {
    $out = [];
    $dir = dirname(DATA_FILE);
    foreach ([$dir . '/visits_1.php', $dir . '/visits.php'] as $file) {
        if (!is_file($file)) continue;
        $raw = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($raw)) continue;
        foreach (array_reverse($raw) as $ln) {
            $ln = preg_replace('/^<\?php exit;\/\//', '', (string)$ln);
            $j = json_decode($ln, true);
            if (is_array($j) && isset($j['t'])) $out[] = $j;
        }
    }
    return $out;
}

/**
 * 访问次数的唯一数据源：data/visit_days.php，按天聚合的真人访问数 {"2026-12-19": 12, ...}。
 * 侧栏「累计浏览」= 全部天数之和；热力图 / 年度回顾 = 本年天数之和。三处读同一份，
 * 口径天然一致（只算真人，爬虫不计）。
 *
 * 为什么不用旧的 counter.php 单整数：它早期回填时把爬虫行也算进了基数，之后
 * counter_seeded 标记挡住了重算，基数永远偏大、和热力图对不上；而且原始日志
 * 归档覆盖（visits_1.php 被新归档顶掉）或按保留期清理后，热力图从日志重算会
 * 掉数，单整数却不掉，两边越差越多。按天聚合独立落盘，日志怎么清理都不影响。
 *
 * 首次生成 visit_days.php 时按现有日志的真人行回填，并把 counter.php 同步为
 * 聚合总和——这一步就是对旧基数（含爬虫）的自动校准，以日志真人数为准。
 * 注意：若升级前日志已被归档覆盖/清理掉一部分，回填只能算现存日志，
 * 累计会比旧 counter.php 小；这是校准到真实口径的必然结果。
 */
function visit_days_path(): string {
    return dirname(DATA_FILE) . '/visit_days.php';
}

/** 读按天聚合；文件不存在/损坏返回 null（调用方决定回填） */
function visit_days_read(): ?array {
    $path = visit_days_path();
    if (!is_file($path)) return null;
    $raw = preg_replace('/^<\?php exit;\/\//', '', (string)@file_get_contents($path));
    $j = json_decode(trim((string)$raw), true);
    if (!is_array($j)) return null;
    $days = [];
    foreach ($j as $d => $n) {
        if (is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && (int)$n > 0) $days[$d] = (int)$n;
    }
    ksort($days);
    return $days;
}

/** 按现有日志真人行回填按天聚合（不落盘，落盘由调用方在锁内做） */
function visit_days_backfill(): array {
    $days = [];
    try {
        foreach (visit_read() as $r) {
            if (!empty($r['bot'])) continue; // 爬虫不计，与三处展示一致
            $d = substr((string)($r['t'] ?? ''), 0, 10);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) $days[$d] = ($days[$d] ?? 0) + 1;
        }
    } catch (\Throwable $e) {}
    ksort($days);
    return $days;
}

/**
 * 请求内快照：同一请求里第一次读到的聚合定格，后续读都用它。
 * 保证同页侧栏累计 / 热力图 / 回顾卡读的是同一份（含或不含本次访问都一致），
 * 不会因渲染先后、并发访客恰好在渲染中途 +1 而差 1。
 * visit_counter_bump 只在快照未定时写入（正常路径计数在渲染前，快照含本次访问；
 * 若某模板先渲染后计数，快照是不含本次的旧值，三处仍一致）。
 */
function visit_days_snapshot(?array $set = null): ?array {
    if ($set !== null && !isset($GLOBALS['__dsjie_visit_days_snapshot'])) {
        $GLOBALS['__dsjie_visit_days_snapshot'] = $set;
    }
    return $GLOBALS['__dsjie_visit_days_snapshot'] ?? null;
}

/** 取按天聚合；还没有就回填并落盘（含对旧 counter 基数的自动校准） */
function visit_days_load(): array {
    $snap = visit_days_snapshot();
    if ($snap !== null) return $snap;
    $days = visit_days_read();
    if ($days !== null) { visit_days_snapshot($days); return $days; }
    $dir = dirname(DATA_FILE);
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    // 独占创建：并发首访时只有一个回填落盘，其余等它写完再读，避免互相覆盖丢数
    $handle = @fopen(visit_days_path(), 'x');
    if (!$handle) {
        for ($i = 0; $i < 20; $i++) {
            $days = visit_days_read();
            if ($days !== null) { visit_days_snapshot($days); return $days; }
            usleep(50000);
        }
        $days = visit_days_backfill();
        visit_days_snapshot($days);
        return $days;
    }
    flock($handle, LOCK_EX);
    $days = visit_days_backfill();
    fwrite($handle, '<?php exit;//' . json_encode($days, JSON_UNESCAPED_UNICODE));
    fflush($handle);
    flock($handle, LOCK_UN);
    fclose($handle);
    @file_put_contents($dir . '/counter.php', '<?php exit;//' . array_sum($days), LOCK_EX);
    visit_days_snapshot($days);
    return $days;
}

/** 累计浏览 +1（爬虫不计）：在按天聚合的今天 +1，文件锁保证并发不丢数；返回总次数 */
function visit_counter_bump(bool $isBot): int {
    $dir = dirname(DATA_FILE);
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $handle = @fopen(visit_days_path(), 'c+');
    if (!$handle || !@flock($handle, LOCK_EX)) {
        if ($handle) fclose($handle);
        return visit_counter_total();
    }
    rewind($handle);
    $raw = preg_replace('/^<\?php exit;\/\//', '', (string)stream_get_contents($handle));
    $j = json_decode(trim((string)$raw), true);
    if (is_array($j)) {
        $days = [];
        foreach ($j as $d => $n) {
            if (is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && (int)$n > 0) $days[$d] = (int)$n;
        }
    } else {
        // 首次：按日志真人行回填（本次访问的行还没写入日志，不会重复算），
        // 顺带把含爬虫的旧 counter 基数校准掉
        $days = visit_days_backfill();
    }
    if (!$isBot) {
        $today = date('Y-m-d');
        $days[$today] = ($days[$today] ?? 0) + 1;
    }
    ksort($days);
    rewind($handle);
    ftruncate($handle, 0);
    fwrite($handle, '<?php exit;//' . json_encode($days, JSON_UNESCAPED_UNICODE));
    fflush($handle);
    flock($handle, LOCK_UN);
    fclose($handle);
    $total = array_sum($days);
    @file_put_contents($dir . '/counter.php', '<?php exit;//' . $total, LOCK_EX);
    visit_days_snapshot($days); // 快照未定时定格为含本次访问的聚合，后续渲染三处一致
    return $total;
}

/** 读取累计浏览次数：按天聚合总和，与热力图/回顾同一数据源 */
function visit_counter_total(): int {
    return array_sum(visit_days_load());
}

/** 回填标记（counter_seeded.php 存在则历史回填已完成） */
function visit_counter_seeded(bool $set = false): bool {
    $path = dirname(DATA_FILE) . '/counter_seeded.php';
    if ($set) { @file_put_contents($path, '<?php exit;//1'); return true; }
    return is_file($path);
}
