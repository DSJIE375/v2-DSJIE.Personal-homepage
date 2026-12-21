<?php
/**
 * 访客互动扩展：访客足迹（高德地图上按市填色，累计浏览口径）/ 第 N 位访客提示。
 * 设置存 site 字段（默认值见 lib.php site_defaults，老数据缺字段自动补）：
 *   footprints_enabled  足迹开关（默认开，只显示城市级浏览次数聚合）
 *   milestone_enabled   第 N 位访客提示开关（默认开，沿用旧字段名）
 */
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath((string)$_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../lib_visits.php';

/** 开关汇总（$site 传 site 数组；缺字段按默认开） */
function visitor_extras_config(array $site): array {
    $on = static function (string $key) use ($site): bool {
        return (string)($site[$key] ?? '1') !== '0';
    };
    return [
        'footprints' => $on('footprints_enabled'),
        'visitor_no' => $on('milestone_enabled'),
    ];
}

/**
 * 本次访客是第几位：累计访问计数（含本次，与侧栏/热力图同一数据源
 * visit_counter_total）。关开关/爬虫/退出统计/装修预览返回 0 不提示。
 */
function visitor_number(array $site): int {
    if (!visitor_extras_config($site)['visitor_no']) return 0;
    if (!empty($_GET['preview'])) return 0;
    if (isset($_COOKIE['dsjie_optout']) && (string)$_COOKIE['dsjie_optout'] === '1') return 0;
    list(, , , $isBot) = ua_info((string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
    if ($isBot) return 0;
    return max(0, visit_counter_total());
}

/* ------------------------------------------------------------------
 * 访客足迹：按首页累计浏览口径统计——访问日志（data/visits.php）真人行
 * 按 IP 归属地聚合到城市，浏览次数越多地图上颜色越红。
 * 只展示城市级聚合次数，不展示 IP/个人；内网/本地、海外、未知单独计数，
 * 与累计浏览总数对账（差额归未知）。IP→城市结果缓存到
 * data/footprint_ip_cache.json（键为 IP 的 sha256，不存明文 IP）；
 * 未解析的新 IP 在响应结束后后台补解析，不拖首屏。
 * ------------------------------------------------------------------ */

/** 城市名清洗：只留中英文/数字/空格/·-，最长 24 字 */
function footprint_city_clean($raw): string {
    $city = trim((string)$raw);
    $city = preg_replace('/[^\p{L}\p{N}\s·\-]/u', '', $city) ?? '';
    $city = trim(preg_replace('/\s+/u', ' ', $city) ?? '');
    if (mb_strlen($city, 'UTF-8') > 24) $city = mb_substr($city, 0, 24, 'UTF-8');
    return trim($city);
}

/** 旧记录没有 city 字段时的城市缓存（坐标取 1 位小数约 11km 网格 → 城市名） */
/** 省份简称表（足迹热力图按市填色，省份用于同名城市消歧） */
function footprint_provinces(): array {
    return ['北京','天津','河北','山西','内蒙古','辽宁','吉林','黑龙江','上海','江苏','浙江','安徽','福建','江西','山东','河南','湖北','湖南','广东','广西','海南','重庆','四川','贵州','云南','西藏','陕西','甘肃','青海','宁夏','新疆','台湾','香港','澳门'];
}

/** 国家代码→中文名（足迹国家级排行/标签；未收录的用代码本身显示） */
function footprint_country_names(): array {
    return [
        'CN' => '中国', 'US' => '美国', 'JP' => '日本', 'RU' => '俄罗斯',
        'NL' => '荷兰', 'DE' => '德国', 'SG' => '新加坡', 'FR' => '法国',
        'PH' => '菲律宾', 'GB' => '英国', 'IN' => '印度', 'FI' => '芬兰',
        'CZ' => '捷克', 'BR' => '巴西', 'BE' => '比利时', 'AE' => '阿联酋',
        'SE' => '瑞典', 'CH' => '瑞士', 'AD' => '安道尔', 'KR' => '韩国',
        'RO' => '罗马尼亚', 'PL' => '波兰', 'IE' => '爱尔兰', 'SI' => '斯洛文尼亚',
        'CA' => '加拿大', 'MX' => '墨西哥', 'IS' => '冰岛', 'KZ' => '哈萨克斯坦',
        'CO' => '哥伦比亚', 'TH' => '泰国', 'IR' => '伊朗', 'EE' => '爱沙尼亚',
        'TR' => '土耳其', 'AU' => '澳大利亚', 'NZ' => '新西兰', 'IT' => '意大利',
        'ES' => '西班牙', 'PT' => '葡萄牙', 'AT' => '奥地利', 'DK' => '丹麦',
        'NO' => '挪威', 'UA' => '乌克兰', 'VN' => '越南', 'MY' => '马来西亚',
        'ID' => '印度尼西亚', 'PK' => '巴基斯坦', 'BD' => '孟加拉国', 'LK' => '斯里兰卡',
        'NP' => '尼泊尔', 'MM' => '缅甸', 'KH' => '柬埔寨', 'LA' => '老挝',
        'MN' => '蒙古', 'KP' => '朝鲜', 'SA' => '沙特阿拉伯', 'IL' => '以色列',
        'EG' => '埃及', 'ZA' => '南非', 'NG' => '尼日利亚', 'KE' => '肯尼亚',
        'AR' => '阿根廷', 'CL' => '智利', 'PE' => '秘鲁', 'VE' => '委内瑞拉',
        'GR' => '希腊', 'HU' => '匈牙利', 'SK' => '斯洛伐克', 'HR' => '克罗地亚',
        'BG' => '保加利亚', 'LT' => '立陶宛', 'LV' => '拉脱维亚', 'LU' => '卢森堡',
        'MT' => '马耳他', 'CY' => '塞浦路斯', 'QA' => '卡塔尔', 'KW' => '科威特',
        'IQ' => '伊拉克', 'AF' => '阿富汗', 'UZ' => '乌兹别克斯坦', 'GE' => '格鲁吉亚',
        'AM' => '亚美尼亚', 'AZ' => '阿塞拜疆', 'BY' => '白俄罗斯', 'MD' => '摩尔多瓦',
        'RS' => '塞尔维亚', 'BA' => '波黑', 'AL' => '阿尔巴尼亚', 'MK' => '北马其顿',
        'ME' => '黑山', 'XK' => '科索沃', 'FO' => '法罗群岛', 'GL' => '格陵兰',
        'PR' => '波多黎各', 'CU' => '古巴', 'JM' => '牙买加', 'DO' => '多米尼加',
        'PA' => '巴拿马', 'CR' => '哥斯达黎加', 'GT' => '危地马拉', 'EC' => '厄瓜多尔',
        'BO' => '玻利维亚', 'PY' => '巴拉圭', 'UY' => '乌拉圭', 'MA' => '摩洛哥',
        'DZ' => '阿尔及利亚', 'TN' => '突尼斯', 'LY' => '利比亚', 'GH' => '加纳',
        'ET' => '埃塞俄比亚', 'TZ' => '坦桑尼亚', 'UG' => '乌干达', 'AO' => '安哥拉',
        'MZ' => '莫桑比克', 'ZM' => '赞比亚', 'ZW' => '津巴布韦', 'CM' => '喀麦隆',
        'SN' => '塞内加尔', 'CI' => '科特迪瓦', 'MU' => '毛里求斯', 'SC' => '塞舌尔',
        'FJ' => '斐济', 'PG' => '巴布亚新几内亚', 'GU' => '关岛', 'BN' => '文莱',
        'MV' => '马尔代夫', 'BT' => '不丹', 'KG' => '吉尔吉斯斯坦', 'TJ' => '塔吉克斯坦',
        'TM' => '土库曼斯坦', 'LB' => '黎巴嫩', 'JO' => '约旦', 'SY' => '叙利亚',
        'YE' => '也门', 'OM' => '阿曼', 'BH' => '巴林', 'PS' => '巴勒斯坦',
        'HK' => '香港', 'MO' => '澳门', 'TW' => '台湾',
    ];
}

/** 省份名统一成简称：广西壮族自治区→广西、广东省→广东；不在表内返回空串 */
function footprint_province_normalize($raw): string {
    $name = footprint_city_clean($raw);
    if ($name === '') return '';
    $aliases = [
        '内蒙古自治区' => '内蒙古', '广西壮族自治区' => '广西', '西藏自治区' => '西藏',
        '宁夏回族自治区' => '宁夏', '新疆维吾尔自治区' => '新疆',
        '香港特别行政区' => '香港', '澳门特别行政区' => '澳门',
    ];
    if (isset($aliases[$name])) return $aliases[$name];
    $short = preg_replace('/(省|市)$/u', '', $name) ?? $name;
    return in_array($short, footprint_provinces(), true) ? $short : '';
}

function footprint_ip_cache_file(): string {
    return dirname(DATA_FILE) . '/footprint_ip_cache.json';
}

function footprint_ip_cache_load(): array {
    $file = footprint_ip_cache_file();
    if (!is_file($file)) return [];
    try {
        $j = DsjieStorage::readJson($file, []);
    } catch (DsjieStorageException $e) {
        return [];
    }
    return is_array($j) ? $j : [];
}

function footprint_ip_cache_save(array $cache): void {
    if (count($cache) > 20000) $cache = array_slice($cache, -20000, null, true);
    try {
        DsjieStorage::writeJson(footprint_ip_cache_file(), $cache,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES, true);
    } catch (DsjieStorageException $e) { /* 缓存写失败不影响展示 */ }
}

/** 城市显示名统一：柳州→柳州市；直辖市/港澳台整市；自治州/地区/盟原样 */
function footprint_city_display(string $city, string $province): string {
    $city = footprint_city_clean($city);
    if ($city === '') return $province;
    if (in_array($province, ['北京', '天津', '上海', '重庆'], true)) return $province . '市';
    if (in_array($province, ['香港', '澳门', '台湾'], true)) return $province;
    if (preg_match('/(市|自治州|地区|盟|林区)$/u', $city)) return $city;
    return $city . '市';
}

/**
 * 解析已有地区字符串（geo_cache / 纯真库的「广西 柳州」「广东 广州市」
 * 「北京市 北京」「美国 艾奥瓦州 …」）→ {city,province,country} 或海外标记。
 */
function footprint_region_parse(string $region): ?array {
    $region = trim(preg_replace('/\s+/u', ' ', $region) ?? '');
    if ($region === '' || $region === '未知' || $region === '内网/本地') return null;
    $parts = explode(' ', $region);
    $province = footprint_province_normalize($parts[0]);
    if ($province === '') {
        // 首段不是国内省份 → 海外；首段是中文国家名时反查代码供国家排行
        $code = array_search($parts[0], footprint_country_names(), true);
        // 海外地区串形如「美国 弗吉尼亚州 Ashburn」：第三段起为城市
        $ocity = footprint_city_clean(implode(' ', array_slice($parts, 2)));
        return ['city' => $ocity, 'province' => '', 'country' => $code === false ? '' : $code];
    }
    $city = footprint_city_clean($parts[1] ?? '');
    return ['city' => footprint_city_display($city, $province),
        'province' => $province, 'country' => 'CN', 'lat' => $lat, 'lng' => $lng];
}

/**
 * 单 IP → 城市（在线接口 ipwho.is，与 inc/geoip.php 同一服务）。
 * 只在响应结束后的后台补解析里调用，不拖首屏；失败返回 null。
 * @return ?array{city:string,province:string,country:string}
 */
function footprint_ip_lookup(string $ip): ?array {
    $url = 'https://ipwho.is/' . rawurlencode($ip) . '?lang=zh-CN';
    $body = false;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 3,
            CURLOPT_USERAGENT => 'DSJIE-Personal-Homepage',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $body = curl_exec($ch);
        curl_close($ch);
    }
    if (!is_string($body) && filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
        $ctx = stream_context_create([
            'http' => ['timeout' => 3, 'ignore_errors' => true],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $body = @file_get_contents($url, false, $ctx);
    }
    if (!is_string($body) || $body === '') return null;
    $j = json_decode($body, true);
    if (!is_array($j) || ($j['success'] ?? false) !== true) return null;
    $country = strtoupper(substr(trim((string)($j['country_code'] ?? '')), 0, 2));
    $province = footprint_province_normalize($j['region'] ?? '');
    $lat = is_numeric($j['latitude'] ?? null) ? round((float)$j['latitude'], 3) : null;
    $lng = is_numeric($j['longitude'] ?? null) ? round((float)$j['longitude'], 3) : null;
    if ($country !== 'CN' && $province === '') {
        // 海外保留城市与坐标，放大到该国时标城市标签
        return ['city' => footprint_city_clean($j['city'] ?? ''), 'province' => '',
            'country' => $country, 'lat' => $lat, 'lng' => $lng];
    }
    $city = footprint_city_clean($j['city'] ?? '');
    if ($city === '' && $province === '') return null;
    return ['city' => footprint_city_display($city, $province),
        'province' => $province, 'country' => 'CN'];
}

/** 未解析 IP 后台补解析：响应发完后执行，每次最多 20 个（按浏览量优先） */
function footprint_schedule_resolve(array $ips): void {
    if ($ips === [] || PHP_SAPI === 'cli') return;
    static $scheduled = false;
    if ($scheduled) return;
    $scheduled = true;
    $ips = array_slice($ips, 0, 20);
    register_shutdown_function(static function () use ($ips) {
        if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
        $cache = footprint_ip_cache_load();
        $dirty = false;
        foreach ($ips as $ip) {
            $key = hash('sha256', $ip);
            if (isset($cache[$key]) && !empty($cache[$key]['unknown'])) continue;
            if (isset($cache[$key]) && isset($cache[$key]['lat'])) continue;
            $found = footprint_ip_lookup($ip);
            $cache[$key] = $found !== null
                ? $found + ['t' => time()]
                : ['unknown' => 1, 't' => time()]; // 失败也缓存，7 天后再试
            $dirty = true;
        }
        if ($dirty) footprint_ip_cache_save($cache);
    });
}

/**
 * 足迹聚合：累计浏览按城市统计次数。
 * 数据源与首页累计浏览同一口径（访问日志真人行，爬虫不计）；
 * total 取 visit_counter_total()，城市+海外+内网/本地+未知 与之对账，
 * 日志归档/清理造成的差额归入未知。
 * @return array{total:int, overseas:int, local:int, unknown:int,
 *               cities:array<int,array{city:string,province:string,count:int}>,
 *               countries:array<int,array{code:string,name:string,count:int}>}
 *               countries 为海外按国家拆分（不含中国，港澳台归国内城市）
 */
function footprints_aggregate(): array {
    require_once __DIR__ . '/geoip.php';
    $ipViews = [];
    foreach (visit_read() as $row) {
        if (!empty($row['bot'])) continue;
        $ip = trim((string)($row['ip'] ?? ''));
        if ($ip === '') $ip = '-';
        $ipViews[$ip] = ($ipViews[$ip] ?? 0) + 1;
    }
    $cache = footprint_ip_cache_load();
    $geoCache = geo_cache_load();
    $qqwry = geo_qqwry_path();
    $byCity = [];
    $byCountry = [];
    $byWorldCity = [];
    $overseas = 0;
    $local = 0;
    $unknown = 0;
    $unresolved = []; // ip => views，后台补解析按量优先
    foreach ($ipViews as $ip => $views) {
        if ($ip === '-' || geo_is_private($ip)) { $local += $views; continue; }
        $entry = $cache[hash('sha256', $ip)] ?? null;
        if (!is_array($entry)) {
            $geo = $geoCache[$ip] ?? null;
            if (is_array($geo) && ($geo['r'] ?? '') !== '') {
                $entry = footprint_region_parse((string)$geo['r']);
            }
            if (!is_array($entry) && $qqwry !== '') {
                $region = qqwry_lookup($qqwry, $ip);
                if (is_string($region) && $region !== '') $entry = footprint_region_parse($region);
            }
        }
        if (!is_array($entry)) {
            $unknown += $views;
            $unresolved[$ip] = $views;
            continue;
        }
        if (!empty($entry['unknown'])) {
            $unknown += $views;
            if ((int)($entry['t'] ?? 0) + 7 * 86400 < time()) $unresolved[$ip] = $views;
            continue;
        }
        $province = footprint_province_normalize($entry['province'] ?? ($entry['province_raw'] ?? ''));
        $country = strtoupper(substr(trim((string)($entry['country'] ?? '')), 0, 2));
        if ($province === '' && isset(['HK' => '香港', 'MO' => '澳门', 'TW' => '台湾'][$country])) {
            $province = ['HK' => '香港', 'MO' => '澳门', 'TW' => '台湾'][$country];
            $country = 'CN';
        }
        if ($province === '' && $country !== 'CN') {
            $overseas += $views;
            $code = preg_match('/^[A-Z]{2}$/', $country) ? $country : '??';
            $byCountry[$code] = ($byCountry[$code] ?? 0) + $views;
            $ocity = footprint_city_clean($entry['city'] ?? '');
            if ($ocity !== '') {
                $wk = $code . '|' . $ocity;
                if (!isset($byWorldCity[$wk])) {
                    $byWorldCity[$wk] = ['city' => $ocity, 'country' => $code,
                        'count' => 0, 'lat' => null, 'lng' => null];
                }
                $byWorldCity[$wk]['count'] += $views;
                if (is_numeric($entry['lat'] ?? null) && is_numeric($entry['lng'] ?? null)
                    && $byWorldCity[$wk]['lat'] === null) {
                    $byWorldCity[$wk]['lat'] = (float)$entry['lat'];
                    $byWorldCity[$wk]['lng'] = (float)$entry['lng'];
                }
            }
            if (!isset($entry['lat'])) $unresolved[$ip] = $views; // 老缓存补坐标
            continue;
        }
        $city = footprint_city_display((string)($entry['city'] ?? ''), $province);
        if ($city === '') { $unknown += $views; continue; }
        $k = $province . '|' . $city;
        if (!isset($byCity[$k])) $byCity[$k] = ['city' => $city, 'province' => $province, 'count' => 0];
        $byCity[$k]['count'] += $views;
    }
    if ($unresolved !== []) {
        arsort($unresolved);
        footprint_schedule_resolve(array_keys($unresolved));
    }
    $cities = array_values($byCity);
    usort($cities, static function ($a, $b) {
        if ($a['count'] !== $b['count']) return $b['count'] <=> $a['count'];
        return strcmp($a['city'], $b['city']);
    });
    $accounted = $overseas + $local + $unknown;
    foreach ($cities as $c) $accounted += $c['count'];
    $total = visit_counter_total();
    if ($total > $accounted) $unknown += $total - $accounted;
    else $total = $accounted;
    $names = footprint_country_names();
    $countries = [];
    foreach ($byCountry as $code => $count) {
        $countries[] = ['code' => $code,
            'name' => $code === '??' ? '其他国家' : ($names[$code] ?? $code),
            'count' => $count];
    }
    usort($countries, static function ($a, $b) {
        if ($a['count'] !== $b['count']) return $b['count'] <=> $a['count'];
        return strcmp($a['code'], $b['code']);
    });
    $worldCities = array_values($byWorldCity);
    usort($worldCities, static function ($a, $b) {
        if ($a['count'] !== $b['count']) return $b['count'] <=> $a['count'];
        return strcmp($a['city'], $b['city']);
    });
    return ['total' => $total, 'overseas' => $overseas, 'local' => $local,
        'unknown' => $unknown, 'cities' => $cities, 'countries' => $countries,
        'world_cities' => array_slice($worldCities, 0, 200)];
}

/** 前台地图弹窗足迹数据；关开关返回 null（地图里不显示切换按钮） */
function footprints_public_data(array $site): ?array {
    if (!visitor_extras_config($site)['footprints']) return null;
    return footprints_aggregate();
}
