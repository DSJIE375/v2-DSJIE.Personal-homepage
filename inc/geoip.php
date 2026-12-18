<?php
/**
 * IP 归属地解析（地区统计用）
 * ------------------------------------------------------------------
 * 两条路，按优先级自动选：
 *   1) 本地纯真库 data/qqwry.dat（或 data/ipdb/qqwry.dat）—— 零外网请求、无条数限制
 *   2) 没有本地库时默认返回「未知」；站长在 config.php 开启 GEOIP_REMOTE_ENABLED 后
 *      才用 HTTPS 在线接口查询（会外发访客 IP），结果缓存 30 天
 * 解析不出来就如实返回「未知」，绝不编造地区。
 * 统计页每次最多解析 GEO_BATCH 个新 IP，剩下的点「继续解析」慢慢补，不会把页面卡死。
 */
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath((string)$_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}
require_once __DIR__ . '/../lib.php';

define('GEO_BATCH', 25);

function geo_cache_file(): string {
    return dirname(DATA_FILE) . '/geo_cache.json';
}

function geo_qqwry_path(): string {
    foreach ([dirname(DATA_FILE) . '/qqwry.dat', dirname(DATA_FILE) . '/ipdb/qqwry.dat', dirname(DATA_FILE) . '/ip.dat'] as $p) {
        if (is_file($p) && filesize($p) > 10240) return $p;
    }
    return '';
}

function geo_is_private(string $ip): bool {
    if (!filter_var($ip, FILTER_VALIDATE_IP)) return true;
    return !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
}

function geo_cache_load(): array {
    if (!is_file(geo_cache_file())) return [];
    try {
        $raw = DsjieStorage::readJson(geo_cache_file(), []);
    } catch (DsjieStorageException $e) {
        return [];
    }
    return is_array($raw) ? $raw : [];
}

function geo_cache_save(array $cache): void {
    if (count($cache) > 20000) $cache = array_slice($cache, -20000, null, true);
    // 地区缓存可丢弃重建，旧缓存损坏直接覆盖
    try {
        DsjieStorage::writeJson(geo_cache_file(), $cache,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES, true);
    } catch (DsjieStorageException $e) { /* 缓存写失败不影响页面 */ }
}

/** 在线地区解析是否启用（默认关闭，config.php 的 GEOIP_REMOTE_ENABLED） */
function geo_remote_enabled(): bool {
    return defined('GEOIP_REMOTE_ENABLED') && GEOIP_REMOTE_ENABLED === true;
}

/* ---------- 纯真 IP 库解析（经典 7 字节索引格式） ---------- */
function qqwry_lookup(string $path, string $ip): ?string {
    $ipn = ip2long($ip);
    if ($ipn === false) return null;
    $ipn = (float)sprintf('%u', $ipn);
    static $buf = [];
    if (!isset($buf[$path])) {
        $buf[$path] = @file_get_contents($path);
        if (!is_string($buf[$path]) || strlen($buf[$path]) < 16) return null;
    }
    $d = $buf[$path];
    $u8 = static function ($o) use ($d) { return ord($d[$o] ?? "\0"); };
    $u24 = static function ($o) use ($d) { return $u8($o) | ($u8($o + 1) << 8) | ($u8($o + 2) << 16); };
    $u32 = static function ($o) use ($d) {
        $a = unpack('V', substr($d, $o, 4));
        return $a ? (float)sprintf('%u', $a[1]) : 0.0;
    };
    $str = static function ($o) use ($d) {
        $end = strpos($d, "\0", $o);
        if ($end === false) return '';
        return substr($d, $o, $end - $o);
    };

    $start = (int)$u32(0);
    $end = (int)$u32(4);
    if ($start <= 0 || $end <= $start) return null;
    $low = 0;
    $high = intdiv($end - $start, 7);

    while ($low <= $high) {
        $mid = intdiv($low + $high, 2);
        $off = $start + $mid * 7;
        $ipLow = $u32($off);
        $ipHigh = $u32($u24($off + 4));
        if ($ipn < $ipLow) { $high = $mid - 1; continue; }
        if ($ipn > $ipHigh) { $low = $mid + 1; continue; }

        $record = $u24($off + 4);
        $mode = $u8($record + 4);
        if ($mode === 1) {
            $record = $u24($record + 5);
            $mode = $u8($record + 4);
        }
        if ($mode === 2) {
            $countryOff = $u24($record + 5);
            $country = $str($countryOff);
            $area = $str($countryOff + strlen($country) + 1);
        } else {
            $country = $str($record + 4);
            $area = $str($record + 4 + strlen($country) + 1);
        }
        $country = geo_normalize(geo_fix_encoding($country));
        $area = geo_normalize(geo_fix_encoding($area));
        if (strpos($area, 'CZ88') !== false || strpos($country, 'CZ88') !== false) {
            // 纯真库的保留条目，忽略
            return null;
        }
        $text = trim($country . ' ' . $area);
        $text = str_replace(['CZ88.NET', '纯真网络'], '', $text);
        return trim(preg_replace('/\s+/u', ' ', $text));
    }
    return null;
}

/** 老版纯真库多为 GBK 编码，转成 UTF-8 */
function geo_fix_encoding(string $s): string {
    if ($s === '') return '';
    if (function_exists('mb_check_encoding') && mb_check_encoding($s, 'UTF-8')) return $s;
    if (function_exists('iconv')) {
        $out = @iconv('GB18030', 'UTF-8//IGNORE', $s);
        if (is_string($out) && $out !== '') return $out;
    }
    return $s;
}

/** 中文地区名去掉冗长的「省/市/自治区」尾巴，让图表标签好看一点 */
function geo_normalize(string $s): string {
    $s = trim($s);
    $s = str_replace(['中华人民共和国', '中国'], '', $s);
    $s = preg_replace('/省(?=.)/u', '', $s);
    $s = preg_replace('/(壮族|回族|维吾尔)自治区/u', '', $s);
    $s = preg_replace('/自治区/u', '', $s);
    $s = preg_replace('/特别行政区/u', '', $s);
    return trim($s);
}

/**
 * 在线查询（仅当站长在 config.php 显式开启 GEOIP_REMOTE_ENABLED 时才走）：
 * 以 HTTPS 把访客 IP 发给 ipwho.is 换地区名，结果缓存 30 天。
 * 默认关闭：无本地库时如实返回「未知」，不外发访客 IP。
 */
function geo_lookup_remote(string $ip): ?string {
    if (!geo_remote_enabled()) return null;
    $url = 'https://ipwho.is/' . rawurlencode($ip) . '?lang=zh-CN';
    $body = false;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_USERAGENT => 'DSJIE-Personal-Homepage',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $body = curl_exec($ch);
        curl_close($ch);
    }
    if (!is_string($body) && filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
        $ctx = stream_context_create([
            'http' => ['timeout' => 5, 'ignore_errors' => true],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $body = @file_get_contents($url, false, $ctx);
    }
    if (!is_string($body) || $body === '') return null;
    $j = json_decode($body, true);
    if (!is_array($j) || ($j['success'] ?? false) !== true) return null;
    $parts = array_filter([(string)($j['country'] ?? ''), (string)($j['region'] ?? ''), (string)($j['city'] ?? '')]);
    if (!$parts) return null;
    $label = implode(' ', array_unique($parts));
    return geo_normalize($label);
}

/**
 * 单 IP → 地区（带缓存）
 * @param bool $allowRemote 是否允许发起在线请求
 */
function geo_region(string $ip, bool $allowRemote = true): array {
    if ($ip === '' || geo_is_private($ip)) return ['region' => '内网/本地', 'cached' => true, 'resolved' => true];
    $cache = $GLOBALS['__geo_cache'] ?? null;
    if ($cache === null) $cache = $GLOBALS['__geo_cache'] = geo_cache_load();
    if (isset($cache[$ip]) && is_array($cache[$ip])) {
        $row = $cache[$ip];
        if ((int)($row['t'] ?? 0) + 30 * 86400 > time()) {
            return ['region' => (string)($row['r'] ?? '未知'), 'cached' => true, 'resolved' => true];
        }
    }

    $local = geo_qqwry_path();
    $region = null;
    if ($local !== '') $region = qqwry_lookup($local, $ip);
    if (($region === null || $region === '') && $allowRemote) $region = geo_lookup_remote($ip);
    if ($region === null || $region === '') {
        return ['region' => '未知', 'cached' => false, 'resolved' => false];
    }
    $cache[$ip] = ['r' => $region, 't' => time()];
    $GLOBALS['__geo_cache'] = $cache;
    geo_cache_save($cache);
    return ['region' => $region, 'cached' => false, 'resolved' => true];
}

/**
 * 批量解析：本次最多处理 GEO_BATCH 个未缓存的 IP
 * @return array{map:array<string,string>, pending:int, resolved:int}
 */
function geo_resolve_many(array $ips, bool $allowRemote = true): array {
    $map = [];
    $pending = 0;
    $resolved = 0;
    $budget = GEO_BATCH;
    foreach (array_values(array_unique($ips)) as $ip) {
        $ip = trim((string)$ip);
        if ($ip === '') continue;
        if (geo_is_private($ip)) { $map[$ip] = '内网/本地'; continue; }
        $cacheHas = isset(($GLOBALS['__geo_cache'] ?? [])[$ip]);
        $needRemote = $allowRemote && !$cacheHas && $budget > 0;
        if (!$cacheHas && !$needRemote && geo_qqwry_path() === '') {
            $map[$ip] = '未知';
            $pending++;
            continue;
        }
        if (!$cacheHas && $needRemote) $budget--;
        $r = geo_region($ip, $needRemote);
        $map[$ip] = $r['region'];
        if ($r['resolved']) $resolved++;
        else $pending++;
    }
    return ['map' => $map, 'pending' => $pending, 'resolved' => $resolved];
}
