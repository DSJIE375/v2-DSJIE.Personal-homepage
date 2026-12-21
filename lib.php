<?php
/** 公共函数库（内部文件，直接访问返回 403） */
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath((string)$_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}
require_once __DIR__ . '/boot.php';
require_once __DIR__ . '/src/Storage.php';

/** 程序版本（单一来源 version.txt，由 boot.php 读入） */
function dsjie_version(): string {
    return defined('DSJIE_VERSION') ? (string)DSJIE_VERSION : '';
}

/**
 * 管理员密码策略（安装/重配/后台改密共用同一校验）。
 * 返回空串 = 通过；非空 = 给用户看的拒绝原因。
 */
function password_policy_error(string $pass, string $user = ''): string {
    $len = mb_strlen($pass, 'UTF-8');
    if ($len < 6) return '密码至少 6 位。正式使用建议设长一点的密码。';
    if ($len > 128) return '密码太长了，最多 128 位。';
    if ($user !== '' && strcasecmp($pass, $user) === 0) return '密码不能和账号相同。';
    if (preg_match('/^(.)\1+$/u', $pass)) return '密码不能是同一个字符重复。';
    return '';
}

/* mbstring 兼容层：主机未启用 mbstring 时，使用 iconv / UTF-8 字符数组兜底。 */
if (!function_exists('mb_substr')) {
    function mb_substr($string, $start, $length = null, $encoding = null) {
        $string = (string)$string;
        if (function_exists('iconv_substr')) {
            $result = $length === null ? @iconv_substr($string, (int)$start, iconv_strlen($string, 'UTF-8'), 'UTF-8') : @iconv_substr($string, (int)$start, (int)$length, 'UTF-8');
            if ($result !== false) return $result;
        }
        $chars = preg_split('//u', $string, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($chars)) return substr($string, (int)$start, $length === null ? null : (int)$length);
        return implode('', array_slice($chars, (int)$start, $length === null ? null : (int)$length));
    }
}
if (!function_exists('mb_strlen')) {
    function mb_strlen($string, $encoding = null) {
        if (function_exists('iconv_strlen')) { $n = @iconv_strlen((string)$string, 'UTF-8'); if ($n !== false) return $n; }
        $n = preg_match_all('/./us', (string)$string, $m);
        return $n === false ? strlen((string)$string) : $n;
    }
}
if (!function_exists('mb_strtolower')) {
    function mb_strtolower($string, $encoding = null) { return strtolower((string)$string); }
}
if (!function_exists('mb_strpos')) {
    function mb_strpos($haystack, $needle, $offset = 0, $encoding = null) {
        if (function_exists('iconv_strpos')) { $n = @iconv_strpos((string)$haystack, (string)$needle, (int)$offset, 'UTF-8'); if ($n !== false) return $n; }
        $pos = strpos((string)$haystack, (string)$needle, (int)$offset);
        return $pos === false ? false : mb_strlen(substr((string)$haystack, 0, $pos));
    }
}
if (!function_exists('mb_stripos')) {
    function mb_stripos($haystack, $needle, $offset = 0, $encoding = null) {
        $h = mb_strtolower((string)$haystack); $n = mb_strtolower((string)$needle);
        return mb_strpos($h, $n, $offset, 'UTF-8');
    }
}

/** 读取站点数据（损坏时抛错并保留原文件，绝不返回空数据供写回清空） */
function load_data(): array {
    return DsjieStorage::withLock(DATA_FILE, static function () {
        $d = DsjieStorage::readJson(DATA_FILE, []);
        if (!is_array($d)) $d = [];
        $defaults = ['site'=>[], 'about'=>[], 'works'=>[], 'essays'=>[],
                     'gallery'=>[], 'downloads'=>[], 'messages'=>[],
                     'updates'=>[], 'friends'=>[]];
        foreach ($defaults as $k => $v) if (!isset($d[$k]) || !is_array($d[$k])) $d[$k] = $v;
        if (!isset($d['_sort_modes']) || !is_array($d['_sort_modes'])) $d['_sort_modes'] = [];
        $identity = identity_config();
        $legacyCredentials = [];
        foreach (['master_qq', 'master_pwd'] as $key) {
            if (empty($identity[$key]) && !empty($d['site'][$key])) $legacyCredentials[$key] = (string)$d['site'][$key];
        }
        if ($legacyCredentials && save_identity_config($legacyCredentials)) $identity = identity_config();
        $changed = false;
        if (!empty($identity['role_key'])) {
            foreach (['master_qq', 'master_pwd'] as $key) {
                if (array_key_exists($key, $d['site'])) {
                    unset($d['site'][$key]);
                    $changed = true;
                }
                if (array_key_exists($key, $identity)) $d['site'][$key] = (string)$identity[$key];
            }
            // 开发者留言身份已内置在代码里（见 dev_identity），这里同步运行时状态，
            // 顺带清掉旧版本站长自设的 dev_* 数据，避免双轨。
            $dev = dev_identity();
            $d['site']['dev_enabled'] = $dev['enabled'] ? '1' : '0';
            $d['site']['dev_qq'] = $dev['qq'];
            $changed = migrate_guestbook_role_signatures($d, $identity) || $changed;
            if ($changed) save_data($d);
        }
        return $d;
    });
}

/** 称呼人的名字：昵称优先，留空回退站点名。$data 可传全量数据或 site 数组。 */
function site_nickname($data = null): string {
    if ($data === null) $data = load_data();
    $site = (isset($data['site']) && is_array($data['site'])) ? $data['site'] : (is_array($data) ? $data : []);
    $nick = trim((string)($site['nickname'] ?? ''));
    return $nick !== '' ? $nick : trim((string)($site['name'] ?? ''));
}

/** 写前做保守权限修复；不自动开放 777，属主应由站长在面板中设置为 PHP-FPM 用户。 */
function ensure_writable(string $file): void {
    if (is_file($file) && !is_writable($file)) @chmod($file, 0660);
    $dir = dirname($file);
    if (is_dir($dir) && !is_writable($dir)) @chmod($dir, 0770);
}

/**
 * 原子写入（临时文件 + fsync + rename，见 src/Storage.php）。
 * data/*.json 自动加 `<?php exit;//` 保护前缀，读取端统一剥前缀兼容旧数据。
 */
function write_auto(string $file, string $content, ?int $mode = null, bool $force = false): bool {
    ensure_writable($file);
    return DsjieStorage::withLock($file, static function () use ($file, $content, $mode, $force) {
        return DsjieStorage::writeAtomic($file, $content, $mode, $force);
    });
}

/** 保存站点数据（锁内原子写；身份凭据字段不落 content.json） */
function save_data(array $d): bool {
    if (isset($d['site']) && is_array($d['site'])) {
        unset($d['site']['master_qq'], $d['site']['master_pwd'],
              $d['site']['dev_enabled'], $d['site']['dev_qq'],
              $d['site']['dev_pwd'], $d['site']['dev_pwd_hash']);
    }
    $json = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    return is_string($json) && write_auto(DATA_FILE, $json);
}

/**
 * 锁内读-改-写站点数据（并发留言/后台保存的正确入口）。
 * $mutator 收到 load_data() 的结果，返回 [新数据, 业务返回值]；
 * 新数据为 null 表示不写。返回业务返回值。
 */
function update_data(callable $mutator) {
    return DsjieStorage::withLock(DATA_FILE, static function () use ($mutator) {
        $data = load_data();
        $pair = $mutator($data);
        if (is_array($pair) && array_key_exists(0, $pair)) {
            if (is_array($pair[0]) && !save_data($pair[0])) {
                throw new DsjieStorageException('站点数据保存失败，请检查 data/ 目录权限。');
            }
            return $pair[1] ?? null;
        }
        return $pair;
    });
}

/**
 * 三方合并：把「后台这次的改动」（$base → $admin）套到最新数据 $fresh 上。
 * 后台编辑期间前台新到的留言/回复、另一标签页的改动，只要后台没动同一处，
 * 就不会被旧快照盖掉；后台明确删掉的条目不会复活。
 * - 后台没改（admin === base）→ 原样用 fresh；
 * - 期间没人改（fresh === base）→ 原样用 admin；
 * - 关联数组逐键合并；带 id 的列表按 id 合并（新条目保留、删除生效、已有条目
 *   顺序以后台为准；期间新到的条目按它在最新列表里的相对位置插入——留言最新
 *   在前就回最前、回复最旧在前就回最后，不靠 time 字段重排：time 只有分钟
 *   精度且导入的旧条目可能没有，相对位置才是各列表自己的排序规则）；
 * - 删除只删「另一边没动过」的条目：另一标签页删掉、而本次列表原样带着的
 *   不复活；但删除撞上另一边的修改（或新回复）时保留修改版，宁可让站长
 *   看见新内容再删一次，也不把没见过的改动一起删掉；
 * - 无 id 的列表（社交账号等）按整行内容做多重集三方合并：期间新增的保留、
 *   期间删掉且本次没改的不复活、本次删掉的不被期间旧行顶回来；
 * - 同一标量两边都改了 → 以后台这次提交为准。
 */
function data_merge3($base, $admin, $fresh) {
    if ($admin === $base) return $fresh;
    if ($fresh === $base) return $admin;
    if (!is_array($admin) || !is_array($fresh)) return $admin;
    if (!is_array($base)) $base = [];
    $isList = static function (array $a): bool {
        $i = 0;
        foreach ($a as $k => $_) { if ($k !== $i++) return false; }
        return true;
    };
    if ($isList($admin) && $isList($fresh) && $isList($base)) {
        $byId = static function (array $rows): ?array {
            $map = [];
            foreach ($rows as $row) {
                if (!is_array($row) || !isset($row['id']) || (string)$row['id'] === '') return null;
                if (isset($map[(string)$row['id']])) return null;
                $map[(string)$row['id']] = $row;
            }
            return $map;
        };
        $baseMap = $byId($base);
        $adminMap = $byId($admin);
        $freshMap = $byId($fresh);
        if ($baseMap !== null && $adminMap !== null && $freshMap !== null) {
            $mergedAdmin = [];
            foreach ($admin as $row) {
                $id = (string)$row['id'];
                if (!isset($freshMap[$id])) {
                    // 期间被另一标签页删掉：本次原样带着（没改过）就不复活，
                    // 本次改过才保留后台版（删除撞修改，修改优先）；后台新增
                    // 的（base 里没有）照常保留。
                    if (isset($baseMap[$id]) && $row === $baseMap[$id]) continue;
                    $mergedAdmin[] = $row;
                    continue;
                }
                $mergedAdmin[] = data_merge3($baseMap[$id] ?? [], $row, $freshMap[$id]);
            }
            // 期间新到的（不在 base、也不在 admin）保留，并按它在 fresh 里的相对
            // 位置插入：锚点 = 它后面第一个后台还留着的条目，插到锚点之前；
            // 后面没有存活条目就追加末尾。base 里有、admin 里没且 fresh 没改的
            // 是后台明确删除的：不复活，也不当锚点（锚点跳过它找下一个存活
            // 条目）；fresh 改过（比如留言多了新回复）则保留修改版，同样按
            // 相对位置插入。锚点必须是真正存活在结果里的条目：被期间删除
            // 挡下的 admin 条目不当锚点。
            // 这样新留言（fresh 里在最前）回最前、新回复（fresh 里在最后）回
            // 最后，不再统一沉底；已有条目的后台顺序原样不动。
            $survivor = [];
            foreach ($mergedAdmin as $row) $survivor[(string)$row['id']] = true;
            $anchorOf = [];
            $nextAnchor = null;
            for ($i = count($fresh) - 1; $i >= 0; $i--) {
                $id = (string)$fresh[$i]['id'];
                if (isset($survivor[$id])) {
                    $nextAnchor = $id;
                } elseif (!isset($adminMap[$id])
                    && (!isset($baseMap[$id]) || $fresh[$i] !== $baseMap[$id])) {
                    $anchorOf[$id] = $nextAnchor;
                }
            }
            if (!$anchorOf) return $mergedAdmin;
            $before = [];
            $tail = [];
            foreach ($fresh as $row) {
                $id = (string)$row['id'];
                if (!array_key_exists($id, $anchorOf)) continue;
                if ($anchorOf[$id] === null) $tail[] = $row;
                else $before[$anchorOf[$id]][] = $row;
            }
            $out = [];
            foreach ($mergedAdmin as $row) {
                $id = (string)$row['id'];
                foreach ($before[$id] ?? [] as $newRow) $out[] = $newRow;
                $out[] = $row;
            }
            foreach ($tail as $newRow) $out[] = $newRow;
            return $out;
        }
        // 无 id 的列表（社交账号等）：按整行内容做多重集三方合并，不再整表
        // 以后台为准（期间在另一标签页新增的行会被盖掉）。口径与带 id 的
        // 一致：期间新增保留、期间删除且本次没改的不复活、本次删除不被
        // 期间的旧行顶回来；同一行两边改成不同内容时两版都留（宁可出现
        // 一行重复让站长删，也不丢没见过的改动）。顺序以本次列表为准，
        // 期间新增的行追加到末尾（社交账号在另一标签页新增本就在末尾）。
        $sig = static function ($row): string { return serialize($row); };
        $countOf = static function (array $rows) use ($sig): array {
            $counts = [];
            foreach ($rows as $row) {
                $s = $sig($row);
                $counts[$s] = ($counts[$s] ?? 0) + 1;
            }
            return $counts;
        };
        $baseCounts = $countOf($base);
        $adminCounts = $countOf($admin);
        $freshCounts = $countOf($fresh);
        $result = array_values($admin);
        // 期间删掉的行：本次列表里原样带着的对应份数一并去掉（本次已改掉
        // 或已删掉的，签名对不上，不受影响；本次新加的同内容行只去掉被删
        // 的那份，多的那份保留）。
        foreach ($baseCounts as $s => $baseN) {
            $deleted = $baseN - ($freshCounts[$s] ?? 0);
            for ($i = count($result) - 1; $i >= 0 && $deleted > 0; $i--) {
                if ($sig($result[$i]) === $s) {
                    array_splice($result, $i, 1);
                    $deleted--;
                }
            }
        }
        // 期间新增的行：扣除本次也新增了的同内容份数，其余追加末尾。
        $appended = [];
        foreach ($fresh as $row) {
            $s = $sig($row);
            $freshAdded = ($freshCounts[$s] ?? 0) - ($baseCounts[$s] ?? 0);
            $adminAdded = ($adminCounts[$s] ?? 0) - ($baseCounts[$s] ?? 0);
            $need = $freshAdded - max(0, $adminAdded) - ($appended[$s] ?? 0);
            if ($need > 0) {
                $result[] = $row;
                $appended[$s] = ($appended[$s] ?? 0) + 1;
            }
        }
        return $result;
    }
    $out = $fresh;
    $keys = array_unique(array_merge(array_keys($base), array_keys($admin), array_keys($fresh)));
    foreach ($keys as $k) {
        $inBase = array_key_exists($k, $base);
        $inAdmin = array_key_exists($k, $admin);
        $inFresh = array_key_exists($k, $fresh);
        if (!$inAdmin) {
            // 后台删了这个键：只有期间没人动过才真删
            if ($inBase && $inFresh && $fresh[$k] === $base[$k]) unset($out[$k]);
            continue;
        }
        if (!$inFresh) { $out[$k] = $admin[$k]; continue; }
        $out[$k] = data_merge3($inBase ? $base[$k] : null, $admin[$k], $fresh[$k]);
    }
    return $out;
}

/**
 * 后台保存入口：锁内重读最新数据，三方合并后再写回。
 * 返回 [是否保存成功, 合并后的数据]；主数据损坏/锁失败时抛 DsjieStorageException，
 * 绝不拿旧快照覆盖。
 */
function save_data_merged(array $base, array $admin): array {
    return DsjieStorage::withLock(DATA_FILE, static function () use ($base, $admin) {
        $fresh = load_data();
        $merged = data_merge3($base, $admin, $fresh);
        if (!is_array($merged)) $merged = $admin;
        if ($merged === $fresh) return [true, $merged];
        return [save_data($merged), $merged];
    });
}

function content_sort_types(): array {
    return ['works', 'essays', 'gallery', 'updates', 'friends', 'downloads'];
}

function content_item_timestamp(array $item): int {
    foreach (['date', 'created_at'] as $key) {
        $value = trim((string)($item[$key] ?? ''));
        if ($value === '') continue;
        $normalized = str_replace(['.', '/'], '-', $value);
        if (preg_match('/^(\d{4})-(\d{1,2})$/', $normalized, $parts)) {
            $normalized = $parts[1] . '-' . $parts[2] . '-01';
        }
        $timestamp = strtotime($normalized);
        if ($timestamp !== false) return $timestamp;
    }
    return 0;
}

function ordered_content_items(array $data, string $type, ?string $mode = null): array {
    if (!in_array($type, content_sort_types(), true)) return array_values($data[$type] ?? []);
    $items = array_values($data[$type] ?? []);
    $mode = $mode ?? (string)($data['_sort_modes'][$type] ?? 'date');
    $manual = $mode === 'manual';
    $decorated = [];
    foreach ($items as $index => $item) {
        if (!is_array($item)) continue;
        $decorated[] = ['item' => $item, 'index' => $index];
    }
    usort($decorated, static function ($a, $b) use ($manual) {
        // 排序优先级：置顶 > 精选 > 日期（手动模式下同级按手动顺序）
        $aPinned = !empty($a['item']['pinned']) ? 1 : 0;
        $bPinned = !empty($b['item']['pinned']) ? 1 : 0;
        if ($aPinned !== $bPinned) return $bPinned <=> $aPinned;
        $aFeatured = !empty($a['item']['featured']) ? 1 : 0;
        $bFeatured = !empty($b['item']['featured']) ? 1 : 0;
        if ($aFeatured !== $bFeatured) return $bFeatured <=> $aFeatured;
        if (!$manual) {
            $aDate = content_item_timestamp($a['item']);
            $bDate = content_item_timestamp($b['item']);
            if ($aDate !== $bDate) return $bDate <=> $aDate;
            if ($aDate === 0) return $b['index'] <=> $a['index'];
        }
        return $a['index'] <=> $b['index'];
    });
    return array_values(array_map(static function ($entry) { return $entry['item']; }, $decorated));
}

/** HTML 转义 */
function e($s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

/** 生成唯一 ID（密码学随机，不可预测；旧 ID 格式不受影响） */
function nid(): string {
    return 'n' . bin2hex(random_bytes(10));
}

/** 当前时间字符串 */
function now_str(): string {
    return date('Y-m-d H:i');
}

/** 参数必须是标量才转字符串；数组/对象返回 null（调用方据此拒绝，不存成 "Array"） */
function input_scalar_str($v): ?string {
    if (is_string($v)) return $v;
    if (is_int($v) || is_float($v)) return (string)$v;
    return null;
}

/** 按字素簇切分：emoji 的 ZWJ 组合、旗帜、肤色、组合音标不拆坏 */
function text_graphemes(string $s): array {
    if ($s === '') return [];
    if (preg_match_all('/\X/u', $s, $m) !== false && !empty($m[0])) return $m[0];
    $chars = preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY);
    return is_array($chars) ? $chars : str_split($s);
}

function text_grapheme_len(string $s): int {
    return count(text_graphemes($s));
}

/** 按字素簇截断（emoji 不拆坏）；$max<=0 返回空串 */
function text_truncate(string $s, int $max): string {
    if ($max <= 0) return '';
    $parts = text_graphemes($s);
    return count($parts) <= $max ? $s : implode('', array_slice($parts, 0, $max));
}

/**
 * 内容日期统一显示格式：YYYY-MM-DD（图库的 YYYY-MM 保持到月）。
 * 历史数据里笔记日期可能是 2026.01.01 / 2026/1/1（旧导入把横线换成了点），
 * 前台各处显示前都过这里，与动态、后台保存格式一致；认不出的原样返回，不吞数据。
 */
function content_date_display($v): string {
    $s = trim(str_replace(['.', '/'], '-', (string)$v));
    if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $s, $m)
        && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
        return sprintf('%04d-%02d-%02d', (int)$m[1], (int)$m[2], (int)$m[3]);
    }
    if (preg_match('/^(\d{4})-(\d{1,2})$/', $s, $m) && (int)$m[2] >= 1 && (int)$m[2] <= 12) {
        return sprintf('%04d-%02d', (int)$m[1], (int)$m[2]);
    }
    return trim((string)$v);
}

/**
 * 去掉真正的 HTML 标签，但保留「1 < 2 且 3 > 2」这类数学符号：
 * 只有 < 后紧跟字母（或 /字母、!--、?）才算标签，< 空格/数字不吃。
 */
function strip_text_tags(string $s): string {
    $s = preg_replace('/<!--.*?-->/s', '', $s) ?? $s;
    $s = preg_replace('/<\?.*?\?>/s', '', $s) ?? $s;
    $s = preg_replace('/<\/?[a-zA-Z][a-zA-Z0-9]*(?:\s[^>]*)?\/?>/', '', $s) ?? $s;
    return $s;
}

/** 清洗普通文本输入（数组等非标量直接返回空串，绝不变成 "Array"） */
function clean_text($s, int $max = 500): string {
    $str = input_scalar_str($s);
    if ($str === null) return '';
    return text_truncate(trim(strip_text_tags($str)), $max);
}

/**
 * 截断提示：pairs = [[标签, 原始输入, 上限], ...]，超限的拼成一句提醒，
 * 拼在保存成功消息后面，不再静默截断。没超限返回空串。
 */
function trunc_note_for(array $pairs): string {
    $cut = [];
    foreach ($pairs as $pair) {
        [$label, $raw, $limit] = $pair;
        $str = input_scalar_str($raw);
        if ($str !== null && text_grapheme_len(trim(strip_text_tags($str))) > (int)$limit) {
            $cut[] = $label . '（最多 ' . (int)$limit . ' 字）';
        }
    }
    return $cut ? '。注意：' . implode('、', $cut) . ' 太长，已截断保存' : '';
}

/**
 * 链接协议白名单：http(s) / 站内相对路径 / 锚点（可选 mailto/tel）。
 * javascript:/data:/vbscript: 等一律返回空串；协议相对 //host 归一为 https。
 */
function safe_link_url(string $url, bool $allowMailTel = false): string {
    $url = trim(html_entity_decode($url, ENT_QUOTES, 'UTF-8'));
    if ($url === '') return '';
    // 控制字符、空白、反斜杠、引号/尖括号都可能绕过协议判断或截断属性，直接拒
    if (preg_match('/[\x00-\x20\x7f\\\\<>"\']/', $url)) return '';
    if (substr($url, 0, 2) === '//') $url = 'https:' . $url;
    if (preg_match('#^https?://#i', $url)) {
        return filter_var($url, FILTER_VALIDATE_URL) !== false ? $url : '';
    }
    if ($allowMailTel && preg_match('/^mailto:[^@\s]+@[^@\s]+$/i', $url)) return $url;
    if ($allowMailTel && preg_match('/^tel:\+?[0-9\-()]+$/i', $url)) return $url;
    if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $url)) return '';
    // 站内相对：/path、./、../、#锚点、?查询、uploads/x、feed.php 这类无协议路径
    return $url;
}

/**
 * 简单 HTML 清洗（页脚/简介等 html 字段）：只留 strong/em/b/i/br/a/code，
 * 所有属性一律去掉，a 只保留白名单 href 与 target=_blank（自动补 rel）。
 * onclick、javascript: 等点击型 XSS 在保存时就被剥掉。
 */
function sanitize_simple_html(string $html): string {
    $allowed = ['strong' => 1, 'em' => 1, 'b' => 1, 'i' => 1, 'br' => 1, 'a' => 1, 'code' => 1];
    $out = preg_replace_callback(
        '/<!--.*?-->|<\/?([a-zA-Z][a-zA-Z0-9]*)\b([^>]*)>/s',
        static function (array $m) use ($allowed): string {
            if (!isset($m[1]) || $m[1] === '') return '';
            $tag = strtolower($m[1]);
            if (!isset($allowed[$tag])) return '';
            $isClose = substr($m[0], 1, 1) === '/';
            if ($tag === 'br') return '<br>';
            if ($isClose) return '</' . $tag . '>';
            if ($tag !== 'a') return '<' . $tag . '>';
            $attrs = (string)($m[2] ?? '');
            $href = '';
            if (preg_match('/\bhref\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $attrs, $am)) {
                $href = safe_link_url((string)($am[1] !== '' ? $am[1] : ($am[2] !== '' ? $am[2] : ($am[3] ?? ''))), true);
            }
            if ($href === '') return '<a>';
            $blank = preg_match('/\btarget\s*=\s*(?:"_blank"|\'_blank\'|_blank\b)/i', $attrs) === 1;
            return '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '"'
                . ($blank ? ' target="_blank" rel="noopener noreferrer"' : '') . '>';
        },
        $html
    );
    return trim(is_string($out) ? $out : '');
}

/**
 * 站点设置默认值统一表（老站升级的唯一口径）：
 * 前台、后台表单、装修中心都从这里取缺省值。老数据缺字段时按「升级前
 * 前台实际表现」补齐，保存一次设置不会顺手打开生日彩蛋、关掉备案入口
 * 或把首页标题变空白。新装示例里的显式值不受影响。
 */
function site_defaults(): array {
    return [
        'name' => '', 'nickname' => '', 'logo' => '', 'avatar' => '', 'avatar_img' => '',
        'slogan1' => '', 'slogan2' => '', 'welcome' => '', 'hero_now' => '', 'footer' => '',
        'privacy_footer_title' => '隐私说明与数据使用',
        'privacy_footer_desc' => '本站仅记录访问时间、页面、设备与来源等匿名统计信息，用于改进内容。不写入广告 Cookie，不出售、不共享给第三方。',
        'birthday_enabled' => '0', 'birthday_calendar' => 'solar',
        'birthday_year' => '', 'birthday_date' => '', 'birthday_message' => '',
        'contact_text' => '', 'contact_url' => '',
        'ct_phone' => '', 'ct_email' => '', 'ct_addr' => '',
        'blog_text' => '', 'blog_url' => '',
        'icp_text' => '', 'icp_url' => '', 'gp_text' => '', 'gp_url' => '',
        'theme_color' => '', 'bg_image' => '', 'bg_blur' => '0', 'bg_opacity' => '40',
        'bg_auto' => '0', 'bg_auto_interval' => '30',
        // 地图距离（装修中心「地图」区）：经纬度按高德坐标（GCJ-02）填写
        'map_enabled' => '0', 'map_name' => '', 'map_lat' => '', 'map_lng' => '',
        'map_amap_key' => '', 'map_amap_security' => '',
        'baidu_verify' => '', 'seo_title' => '', 'seo_desc' => '', 'seo_keywords' => '',
        'app_title' => '', 'app_version' => '', 'app_intro' => '', 'app_use' => '',
        'app_file' => '', 'app_size' => '', 'socials' => [],
        'ui_radius' => '20', 'ui_density' => 'cozy', 'ui_motion' => 'on',
        'anim_enter' => 'rise', 'anim_exit' => 'drop', 'anim_speed' => 'slow',
        'anim_section' => 'rise', 'anim_modal' => 'rise',
        'anim_theme' => 'fade', 'anim_bg' => 'fade', 'anim_loader' => 'breathe',
        'anim_reveal' => 'on', 'anim_press' => 'scale', 'anim_imgfade' => 'on',
        'ui_default_theme' => 'system', 'ui_font_scale' => '100', 'ui_hide' => '',
        'ui_sidebar' => 'online,socials,icp',
        'section_titles' => [], 'section_entitles' => [],
        'auto_hide_empty' => '1', 'festival_theme' => '1', 'year_review_enabled' => '1',
        'mail_on_message' => '1', 'mail_on_friend' => '1', 'mail_on_reply' => '1',
        'mail_on_schedule' => '1', 'mail_to_visitor' => '1',
        'guestbook_link_review' => '1',
        'fx_defaults' => '', 'stats_retention_days' => '365',
        'setup_checklist_hidden' => '',
        // 访客互动扩展（足迹只显示城市聚合 / 第 N 位访客提示）
        'footprints_enabled' => '1', 'milestone_enabled' => '1',
    ];
}

/** 缺字段按统一默认值补齐（已有值原样保留）；首页标题空时回退站点名 */
function site_with_defaults(array $site): array {
    $out = array_merge(site_defaults(), $site);
    if (trim((string)$out['seo_title']) === '') {
        $out['seo_title'] = trim((string)$out['name']) !== '' ? (string)$out['name'] : '我的主页';
    }
    return $out;
}

/**
 * 地图距离配置（装修中心「地图」区）：开关开启且经纬度合法才返回，
 * 否则 null（前台不显示入口）。经纬度按高德坐标（GCJ-02）存；
 * 前台用高德时直接用，用免费地图（OSM/WGS-84）时由 JS 换算。
 * 高德 Key/安全密钥是前端 JS API 凭据，本就随页面下发，不算私密。
 */
function site_map_config(array $site): ?array {
    if ((string)($site['map_enabled'] ?? '0') !== '1') return null;
    $lat = trim((string)($site['map_lat'] ?? ''));
    $lng = trim((string)($site['map_lng'] ?? ''));
    if (!is_numeric($lat) || !is_numeric($lng)) return null;
    $latF = (float)$lat;
    $lngF = (float)$lng;
    if ($latF < -90 || $latF > 90 || $lngF < -180 || $lngF > 180) return null;
    if ($latF === 0.0 && $lngF === 0.0) return null; // 0,0 多半是没填好
    $avatarImg = trim((string)($site['avatar_img'] ?? ''));
    $avatarText = trim((string)($site['avatar'] ?? ''));
    if ($avatarText !== '' && strpos($avatarImg, 'assets/brand/dsjie-logo') !== false) $avatarImg = '';
    if ($avatarImg !== '' && safe_link_url($avatarImg) === '') $avatarImg = '';
    if ($avatarImg !== '' && !preg_match('#^(https?:)?//|^/|^data:|^\.\./#i', $avatarImg)) {
        $avatarImg = preg_match('#^\./#', $avatarImg) || strpos($avatarImg, '/') !== false
            ? preg_replace('#^\./#', '', $avatarImg)
            : 'uploads/' . ltrim($avatarImg, '/');
    }
    return [
        'nickname' => site_nickname($site),
        'avatar' => $avatarImg,
        'avatar_text' => $avatarText !== '' ? $avatarText : mb_substr(site_nickname($site), 0, 1, 'UTF-8'),
        'name' => trim((string)($site['map_name'] ?? '')),
        'lat' => $latF,
        'lng' => $lngF,
        'amap_key' => trim((string)($site['map_amap_key'] ?? '')),
        'amap_security' => trim((string)($site['map_amap_security'] ?? '')),
    ];
}

/** 私有身份配置：身份密钥与站长凭据不进入公开内容 JSON */
function identity_config(): array {
    if (!defined('IDENTITY_FILE') || !is_file(IDENTITY_FILE)) return [];
    $identity = @include IDENTITY_FILE;
    return is_array($identity) ? $identity : [];
}

function save_identity_config(array $updates): bool {
    $identity = identity_config();
    foreach (['master_qq', 'master_pwd', 'mail_notify_to', 'mail_from', 'smtp_host', 'smtp_port', 'smtp_secure', 'smtp_username', 'smtp_password'] as $key) {
        if (array_key_exists($key, $updates)) $identity[$key] = trim((string)$updates[$key]);
    }
    // 开发者留言身份已内置在代码里（dev_identity），不再存 identity.php；
    // 旧版本站长自设的 dev_* 一并清掉，防止和内置身份双轨、被站长改口令冒充。
    unset($identity['dev_enabled'], $identity['dev_qq'], $identity['dev_pwd'], $identity['dev_pwd_hash']);
    foreach (['mail_notify_to', 'mail_from'] as $key) {
        if (!empty($identity[$key]) && !filter_var($identity[$key], FILTER_VALIDATE_EMAIL)) return false;
    }
    if (!empty($identity['smtp_host'])) {
        $port = (int)($identity['smtp_port'] ?? 0);
        if ($port < 1 || $port > 65535) return false;
        if (!in_array($identity['smtp_secure'] ?? '', ['tls', 'ssl', 'none'], true)) return false;
    }
    if (empty($identity['role_key'])) return false;
    $php = "<?php\nreturn " . var_export($identity, true) . ";\n";
    return write_auto(IDENTITY_FILE, $php, 0600);
}

function smtp_notification_status(): string {
    $identity = identity_config();
    $from = trim((string)($identity['mail_from'] ?? ''));
    if (empty($identity['smtp_host'])) return '尚未填写 SMTP 服务器地址。';
    if (!filter_var($from, FILTER_VALIDATE_EMAIL)) return '发件邮箱为空或格式无效。';
    if ((int)($identity['smtp_port'] ?? 0) < 1) return 'SMTP 端口无效。';
    if (!in_array($identity['smtp_secure'] ?? '', ['tls', 'ssl', 'none'], true)) return 'SMTP 加密方式无效。';
    if (in_array($identity['smtp_secure'], ['tls', 'ssl'], true) && !extension_loaded('openssl')) return 'PHP 未启用 OpenSSL，无法建立 TLS/SSL 连接。';
    if (!empty($identity['smtp_username']) && empty($identity['smtp_password'])) return 'SMTP 授权码未设置。';
    return '';
}

function notification_email_html(string $title, string $intro, array $details): string {
    $siteName = trim((string)(load_data()['site']['name'] ?? '网站通知'));
    $rows = '';
    foreach ($details as $label => $value) {
        $rows .= '<tr><td style="padding:0 0 14px;color:#777;font-size:12px;vertical-align:top;width:100px">' . e($label) . '</td>'
            . '<td style="padding:0 0 14px;color:#222;font-size:14px;line-height:1.7;word-break:break-word">'
            . nl2br(e((string)$value), false) . '</td></tr>';
    }
    return '<!doctype html><html lang="zh-CN"><body style="margin:0;padding:24px 12px;background:#f2f3f5;color:#222;font-family:Arial,\'Microsoft YaHei\',sans-serif">'
        . '<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="max-width:600px;margin:0 auto;background:#fff;border:1px solid #e5e7eb;border-radius:12px;overflow:hidden">'
        . '<tr><td style="padding:20px 24px;background:#111827;color:#fff"><div style="font-size:12px;opacity:.72">' . e($siteName) . '</div>'
        . '<div style="margin-top:6px;font-size:20px;font-weight:700">' . e($title) . '</div></td></tr>'
        . '<tr><td style="padding:24px"><p style="margin:0 0 20px;color:#555;font-size:14px;line-height:1.7">' . e($intro) . '</p>'
        . '<table role="presentation" cellpadding="0" cellspacing="0" width="100%">' . $rows . '</table></td></tr>'
        . '<tr><td style="padding:14px 24px;border-top:1px solid #eee;color:#999;font-size:11px">此邮件由 ' . e($siteName) . ' 自动发送，请勿直接回复。</td></tr>'
        . '</table></body></html>';
}

/** 最近一次发信结果存哪（后台「邮件通知」页可见；不含账号密码） */
function smtp_last_result_file(): string {
    return dirname(DATA_FILE) . '/smtp-last.json';
}

function smtp_last_result(): array {
    $file = smtp_last_result_file();
    if (!is_file($file)) return [];
    $raw = preg_replace('/^<\?php exit;\/\//', '', (string)@file_get_contents($file));
    $j = json_decode((string)$raw, true);
    return is_array($j) ? $j : [];
}

function smtp_record_result(bool $ok, string $to, string $subject, array $diag): void {
    try {
        $row = [
            'ok' => $ok,
            'at' => date('Y-m-d H:i:s'),
            'to' => function_exists('mask_mail') ? mask_mail($to) : $to,
            'subject' => text_truncate($subject, 80),
            'category' => (string)($diag['category'] ?? ''),
            'message' => (string)($diag['message'] ?? ''),
            'code' => (int)($diag['code'] ?? 0),
            'stage' => (string)($diag['stage'] ?? ''),
            'response' => text_truncate((string)($diag['response'] ?? ''), 200),
        ];
        $json = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        // 诊断记录是可丢弃的临时文件，旧记录损坏也直接覆盖，不影响发信
        if (is_string($json)) write_auto(smtp_last_result_file(), $json, 0640, true);
    } catch (Throwable $e) { /* 记录失败不影响发信本身 */ }
}

/** 最近一次失败的人话诊断（没有记录返回空串） */
function smtp_last_error_text(): string {
    $r = smtp_last_result();
    if (!$r || !empty($r['ok'])) return '';
    $msg = trim((string)($r['message'] ?? ''));
    return $msg !== '' ? $msg : '发送失败，原因未记录。';
}

/**
 * Send UTF-8 plain text and optional branded HTML through the configured SMTP server.
 * $timeoutSec 为整封总时限（默认 8 秒）；结果（成功/失败分类）记入 smtp-last.json 后台可见。
 */
function send_notification_email(string $to, string $subject, string $body, string $htmlBody = '', array $attachments = [], int $timeoutSec = 8): bool {
    return send_notification_email_result($to, $subject, $body, $htmlBody, $attachments, $timeoutSec)[0];
}

/**
 * 同 send_notification_email，但把本次发送的诊断一并返回 [是否成功, 诊断]。
 * 诊断在同一次请求内直接取，不读 smtp-last.json（并发发送会互相覆盖）。
 * 订阅确认/退订靠它区分「确定没发出去」和「正文已交给服务器、只是没等到
 * 确认回应」：后者邮件可能已经送达，回滚令牌会让已送达邮件里的链接失效。
 */
function send_notification_email_result(string $to, string $subject, string $body, string $htmlBody = '', array $attachments = [], int $timeoutSec = 8): array {
    $identity = identity_config();
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        $diag = ['category' => 'recipient', 'message' => '收件邮箱格式不对。', 'code' => 0, 'stage' => 'config'];
        smtp_record_result(false, $to, $subject, $diag);
        return [false, $diag];
    }
    $status = smtp_notification_status();
    if ($status !== '') {
        $diag = ['category' => 'config', 'message' => $status, 'code' => 0, 'stage' => 'config'];
        smtp_record_result(false, $to, $subject, $diag);
        return [false, $diag];
    }
    require_once __DIR__ . '/smtp_mailer.php';
    $siteName = trim((string)(load_data()['site']['name'] ?? '网站通知'));
    $identity['site_name'] = $siteName;
    $fullSubject = '[' . $siteName . '] ' . $subject;
    $body = '网站：' . $siteName . "\n\n" . $body;
    $ok = site_smtp_send($identity, $to, $fullSubject, $body, $htmlBody, $attachments, $timeoutSec);
    $diag = site_smtp_last_error();
    smtp_record_result($ok, $to, $subject, $diag);
    return [$ok, $diag];
}

/** 角色签名覆盖身份与留言正文，改动 content.json 任一字段都会使签名失效 */
function guestbook_role_signature(array $entry): string {
    $identity = identity_config();
    $key = (string)($identity['role_key'] ?? '');
    if ($key === '') return '';
    $fields = [];
    foreach (['id', 'qq', 'email', 'text', 'time', 'role'] as $field) {
        $fields[] = (string)($entry[$field] ?? '');
    }
    return hash_hmac('sha256', implode("\0", $fields), $key);
}

function set_guestbook_role(array $entry, string $role): array {
    if (!in_array($role, ['master', 'dev'], true)) {
        $entry['role'] = '';
        unset($entry['role_sig']);
        return $entry;
    }
    $entry['role'] = $role;
    $entry['role_sig'] = guestbook_role_signature($entry);
    return $entry;
}

function verified_guestbook_role(array $entry): string {
    $role = (string)($entry['role'] ?? '');
    $signature = (string)($entry['role_sig'] ?? '');
    if (!in_array($role, ['master', 'dev'], true) || $signature === '') return '';
    $expected = guestbook_role_signature($entry);
    return $expected !== '' && hash_equals($expected, $signature) ? $role : '';
}

function migrate_guestbook_role_entry(array &$entry, array $legacySignatures): bool {
    $role = (string)($entry['role'] ?? '');
    if (!in_array($role, ['master', 'dev'], true)) return false;
    $id = (string)($entry['id'] ?? '');
    if (empty($entry['role_sig']) && isset($legacySignatures[$id])) {
        $signature = guestbook_role_signature($entry);
        if ($signature !== '' && hash_equals((string)$legacySignatures[$id], $signature)) {
            $entry['role_sig'] = $signature;
        }
    }
    if (verified_guestbook_role($entry) !== '') return false;
    $entry['role'] = '';
    unset($entry['role_sig']);
    return true;
}

function migrate_guestbook_role_signatures(array &$data, array $identity): bool {
    $legacySignatures = $identity['legacy_role_signatures'] ?? [];
    $changed = false;
    foreach ($data['messages'] as &$message) {
        $changed = migrate_guestbook_role_entry($message, $legacySignatures) || $changed;
        if (isset($message['replies']) && is_array($message['replies'])) {
            foreach ($message['replies'] as &$reply) {
                $changed = migrate_guestbook_role_entry($reply, $legacySignatures) || $changed;
            }
            unset($reply);
        }
    }
    unset($message);
    return $changed;
}

/** 邮箱打码：a@b.com -> a***@b.com */
function mask_mail(string $m): string {
    $i = strpos($m, '@');
    if ($i === false || $i < 1) return $m;
    return mb_substr($m, 0, 1, 'UTF-8') . '***' . substr($m, $i);
}

/** 后台账号（优先读取 data/admin.json；自动兼容保护前缀与旧纯 JSON） */
function admin_creds(): array {
    $user = ADMIN_USER_DEFAULT;
    $hash = null; $plain = ADMIN_PASS_DEFAULT;
    if (is_file(ADMIN_FILE)) {
        try {
            $j = DsjieStorage::readJson(ADMIN_FILE, []);
        } catch (DsjieStorageException $e) {
            error_log('[dsjie] admin.json unreadable/corrupt, login disabled until restored.');
            $j = [];
            $plain = '';
        }
        if (is_array($j)) {
            if (!empty($j['user'])) $user = (string)$j['user'];
            if (!empty($j['pass_hash'])) $hash = (string)$j['pass_hash'];
            elseif (isset($j['pass'])) $plain = (string)$j['pass'];
        }
    }
    return ['user' => $user, 'hash' => $hash, 'plain' => $plain];
}

/** 保存后台账号（密码只存哈希；供安装向导与后台改密共用） */
function admin_save_creds(string $user, string $pass): bool {
    $err = password_policy_error($pass, $user);
    if ($user === '' || $err !== '') return false;
    try {
        // 锁内重读再合并：保留 admin.json 里的其它键（两步验证密钥/恢复码），
        // 改密不清掉；文件损坏时拒绝覆盖（返回 false），不把两步验证一并清掉。
        return DsjieStorage::withLock(ADMIN_FILE, static function () use ($user, $pass) {
            $existing = DsjieStorage::readJson(ADMIN_FILE, []);
            if (!is_array($existing)) $existing = [];
            $existing['user'] = $user;
            $existing['pass_hash'] = password_hash($pass, PASSWORD_DEFAULT);
            unset($existing['pass']);
            return DsjieStorage::writeJson(ADMIN_FILE, $existing);
        });
    } catch (Throwable $e) {
        error_log('[dsjie] admin_save_creds refused: ' . $e->getMessage());
        return false;
    }
}

/** 校验账号密码（空口令永不通过；未知账号也走一次哈希校验减小枚举时序差） */
function admin_check(string $user, string $pass): bool {
    if ($pass === '') return false;
    $c = admin_creds();
    if (!hash_equals((string)$c['user'], $user)) {
        // 固定成本的假校验，避免响应时间暴露账号是否存在
        password_verify($pass, '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG');
        return false;
    }
    if ($c['hash']) return password_verify($pass, $c['hash']);
    return $c['plain'] !== '' && hash_equals((string)$c['plain'], $pass);
}

/*
 * 开发者留言身份（内置，所有部署站点通用）：
 * 开发者受邀去任何一个部署了本程序的站点留言，填下面的 QQ + 开发者口令，
 * 就显示「开发者」标签，站长不用设置、也改不了。
 * 代码里只放 QQ 号和口令的哈希（password_hash 生成），不放口令原文：
 * 哈希公开也还原不出口令，别人填这个 QQ 没口令挂不上标签。
 * 哈希留空 = 内置身份暂未启用（不授予标签，也不会无口令冒充）。
 * 换口令时由开发者在代码侧用 password_hash 生成新哈希，
 * 把哈希填到下面 DSJIE_DEV_PASS_HASH 重新发布即可；后台不提供相关设置。
 */
const DSJIE_DEV_QQ = '2748859465';
const DSJIE_DEV_PASS_HASH = '$2y$12$d5wugKrnu9mqmfq8VdBDY.h7lpEt1dNQSWDB9PbkxKoF1bJZd1IDK'; // 开发者口令哈希（原文不入代码；换口令时在代码侧生成新哈希后替换）

/**
 * @return array{enabled:bool,qq:string,hash:string}
 */
function dev_identity(): array {
    return [
        'enabled' => DSJIE_DEV_PASS_HASH !== '',
        'qq' => DSJIE_DEV_QQ,
        'hash' => DSJIE_DEV_PASS_HASH,
    ];
}

/**
 * 新安装默认留言：开发者署名一条，带金色「开发者」标签。
 * 仅安装向导从模板初始化时写入（老站升级不塞入）；标签靠本站
 * role_key 签名（set_guestbook_role），模板 JSON 里写死 role 无效，
 * 会被 migrate_guestbook_role_signatures 当伪造清掉，故必须安装时生成。
 * 头像走 QQ 头像（前台 gAv 按 qq 取图），与开发者本人留言一致。
 */
function default_dev_message(): array {
    return set_guestbook_role([
        'id' => 'demo-dev-message',
        'qq' => DSJIE_DEV_QQ,
        'email' => 'dsjie375@qq.com',
        'text' => '🔥开源项目作者GitHub：(https://github.com/DSJIE375)',
        'time' => now_str(),
        'role' => 'dev',
        'replies' => [],
    ], 'dev');
}

/** 是否特权 QQ（站长 / 内置开发者）：这些 QQ 发言必须口令校验通过，否则拒绝 */
function is_priv_qq(array $data, string $qq): bool {
    if ($qq === '') return false;
    $dev = dev_identity();
    if ($dev['enabled'] && $dev['qq'] !== '' && $dev['hash'] !== '' && hash_equals($dev['qq'], $qq)) return true;
    $identity = identity_config();
    $mq = trim((string)($identity['master_qq'] ?? ''));
    $hasPwd = trim((string)($identity['master_pwd'] ?? '')) !== ''
        || trim((string)($identity['master_pwd_hash'] ?? '')) !== '';
    return $hasPwd && $mq !== '' && hash_equals($mq, $qq);
}

/**
 * 留言身份标签判定：'dev'=开发者 | 'master'=站长 | ''=普通用户
 * QQ 与口令必须同时匹配；任一字段为空不授予任何标签（防冒充）。
 */
function auth_role(array $data, string $qq, string $pass): string {
    if ($qq === '' || $pass === '') return '';
    $dev = dev_identity();
    if ($dev['enabled'] && $dev['qq'] !== '' && $dev['hash'] !== ''
        && hash_equals($dev['qq'], $qq) && password_verify($pass, $dev['hash'])) {
        return 'dev';
    }
    $identity = identity_config();
    $mq = trim((string)($identity['master_qq'] ?? ''));
    if ($mq === '' || !hash_equals($mq, $qq)) return '';
    $mpHash = (string)($identity['master_pwd_hash'] ?? '');
    if ($mpHash !== '') return password_verify($pass, $mpHash) ? 'master' : '';
    $mp = trim((string)($identity['master_pwd'] ?? ''));
    return ($mp !== '' && hash_equals($mp, $pass)) ? 'master' : '';
}

/** 仅允许 http(s) 外链或站内路径，拒绝其他协议。 */
function valid_resource_url(string $url): bool {
    $url = trim($url);
    if ($url === '' || preg_match('/[\x00-\x20\\\\]/', $url) || substr($url, 0, 2) === '//') return false;
    if (preg_match('#^https?://#i', $url)) return filter_var($url, FILTER_VALIDATE_URL) !== false;
    if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $url)) return false;
    return $url[0] === '/';
}

/**
 * 上传内容校验（扩展名之外再验文件头/MIME，防改名上传）。
 * svg 单独消毒；html 一律拒绝（同源脚本执行风险），需要展示网页请用外链。
 */
function upload_content_ok(string $path, string $ext, ?string &$reason = null): bool {
    $reason = '';
    $head = (string)@file_get_contents($path, false, null, 0, 8192);
    if ($head === '') { $reason = '文件是空的。'; return false; }
    $mime = '';
    if (function_exists('finfo_open')) {
        $fi = @finfo_open(FILEINFO_MIME_TYPE);
        if ($fi) { $mime = (string)@finfo_file($fi, $path); finfo_close($fi); }
    }
    $imageMimes = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
                   'gif' => 'image/gif', 'webp' => 'image/webp'];
    if (isset($imageMimes[$ext])) {
        $info = @getimagesize($path);
        if (!is_array($info) || ($info['mime'] ?? '') !== $imageMimes[$ext]) {
            $reason = '图片内容与扩展名不一致，已拒绝。';
            return false;
        }
        if ((int)$info[0] < 1 || (int)$info[1] < 1 || (int)$info[0] * (int)$info[1] > 60000000) {
            $reason = '图片尺寸异常（像素过大），已拒绝。';
            return false;
        }
        return true;
    }
    switch ($ext) {
        case 'svg':
            if (stripos($head, '<svg') === false) { $reason = 'SVG 内容无效，已拒绝。'; return false; }
            return true;
        case 'pdf':
            if (strncmp($head, '%PDF-', 5) !== 0) { $reason = 'PDF 文件头无效，已拒绝。'; return false; }
            return true;
        case 'zip': case 'apk': case 'ipa': case 'appx': case 'aab':
        case 'docx': case 'xlsx': case 'pptx': case 'odt': case 'ods': case 'odp': case 'epub':
            if (strncmp($head, "PK\x03\x04", 4) !== 0 && strncmp($head, "PK\x05\x06", 4) !== 0) {
                $reason = '压缩包/文档文件头无效，已拒绝。';
                return false;
            }
            return true;
        case 'exe': case 'msi':
            // PE / MSI(OLE) 文件头
            if (strncmp($head, 'MZ', 2) !== 0 && strncmp($head, "\xD0\xCF\x11\xE0", 4) !== 0) {
                $reason = '安装包文件头无效，已拒绝。';
                return false;
            }
            return true;
        case 'mp4':
            if (substr($head, 4, 4) !== 'ftyp') { $reason = 'MP4 文件头无效，已拒绝。'; return false; }
            return true;
        case 'mp3':
            if (strncmp($head, 'ID3', 3) !== 0 && !(ord($head[0]) === 0xFF && (ord($head[1] ?? "\0") & 0xE0) === 0xE0)) {
                $reason = 'MP3 文件头无效，已拒绝。';
                return false;
            }
            return true;
        case 'txt': case 'md': case 'csv':
            if (strpos($head, "\0") !== false
                || preg_match('/<\?php|<script\b|<!doctype\s+html|<html\b/i', $head)) {
                $reason = '文本文件里包含脚本/网页内容，已拒绝。';
                return false;
            }
            if ($mime !== '' && strpos($mime, 'text/') !== 0 && $mime !== 'application/csv'
                && $mime !== 'application/octet-stream') {
                $reason = '文本文件类型校验未通过，已拒绝。';
                return false;
            }
            return true;
        case 'json':
            $raw = (string)@file_get_contents($path);
            json_decode($raw, true);
            if (json_last_error() !== JSON_ERROR_NONE) { $reason = 'JSON 内容无效，已拒绝。'; return false; }
            return true;
        case 'doc': case 'xls': case 'ppt':
            if (strncmp($head, "\xD0\xCF\x11\xE0", 4) !== 0) { $reason = 'Office 文档文件头无效，已拒绝。'; return false; }
            return true;
        case 'rar':
            if (strncmp($head, "Rar!\x1A\x07", 7) !== 0) { $reason = 'RAR 文件头无效，已拒绝。'; return false; }
            return true;
        case '7z':
            if (strncmp($head, "7z\xBC\xAF\x27\x1C", 6) !== 0) { $reason = '7z 文件头无效，已拒绝。'; return false; }
            return true;
        case 'dmg':
            // DMG 无统一文件头，靠 MIME 兜底（octet-stream 也放行，下载区用途）
            return true;
    }
    $reason = '不支持 .' . $ext . ' 文件。';
    return false;
}

/** SVG 消毒：去掉脚本、事件属性、javascript: 链接与 foreignObject，原地重写 */
function sanitize_svg_file(string $path): bool {
    $svg = (string)@file_get_contents($path);
    if ($svg === '' || stripos($svg, '<svg') === false) return false;
    $svg = (string)preg_replace('#<script\b[^>]*>.*?</script\s*>#is', '', $svg);
    $svg = (string)preg_replace('#<foreignObject\b[^>]*>.*?</foreignObject\s*>#is', '', $svg);
    $svg = (string)preg_replace('#<iframe\b[^>]*>.*?</iframe\s*>#is', '', $svg);
    $svg = (string)preg_replace('/\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $svg);
    $svg = (string)preg_replace('/\b(?:href|xlink:href)\s*=\s*("|\')\s*(?:javascript|data:text\/html)[^"\']*\1/i', 'href="#"', $svg);
    $svg = (string)preg_replace('/url\(\s*["\']?\s*(?:javascript|data:text\/html)[^)]*\)/i', 'none', $svg);
    return @file_put_contents($path, $svg, LOCK_EX) !== false;
}

/**
 * 剥离图片元数据（EXIF/GPS 等）：jpg/png 用 GD 重编码。
 * GD 不可用时保留原图（后台应提示站长自行处理，见 docs/SECURITY.md）。
 */
function strip_image_metadata(string $path, string $ext): bool {
    if (!in_array($ext, ['jpg', 'jpeg', 'png'], true)) return false;
    if (!function_exists('imagecreatetruecolor')) return false;
    $im = $ext === 'png' ? @imagecreatefrompng($path) : @imagecreatefromjpeg($path);
    if (!$im) return false;
    $tmp = $path . '.strip-' . bin2hex(random_bytes(4));
    $ok = false;
    if ($ext === 'png') {
        @imagealphablending($im, false);
        @imagesavealpha($im, true);
        $ok = @imagepng($im, $tmp, 6);
    } else {
        $ok = @imagejpeg($im, $tmp, 90);
    }
    @imagedestroy($im);
    if (!$ok || !is_file($tmp) || @filesize($tmp) < 1) { @unlink($tmp); return false; }
    if (!@rename($tmp, $path)) { @unlink($tmp); return false; }
    @chmod($path, 0644);
    return true;
}

/** 处理上传文件，成功返回相对路径（相对站点根），失败通过 $reason 返回原因。 */
function handle_upload(array $file, string $subdir, ?string &$reason = null): ?string {
    $reason = '';
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $reason = '服务器未收到完整文件，请检查 PHP 上传大小限制和临时目录。';
        return null;
    }
    $size = (int)($file['size'] ?? 0);
    if ($size <= 0 || $size > MAX_UPLOAD_MB * 1024 * 1024) {
        $reason = $size <= 0 ? '文件是空的。' : '文件超过 ' . MAX_UPLOAD_MB . ' MB 限制。';
        return null;
    }
    $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
    // 按用途拆白名单：图库目录只收图片/媒体/文档，安装包只进下载区；html 全站拒绝
    $allowUploads = ['jpg','jpeg','png','gif','webp','svg','pdf','txt','md','csv','json','mp4','mp3'];
    $allowFiles = array_merge($allowUploads,
        ['zip','rar','7z','apk','exe','msi','dmg','ipa','appx','aab',
         'doc','docx','xls','xlsx','ppt','pptx','odt','ods','odp','epub']);
    $allow = $subdir === 'files' ? $allowFiles : $allowUploads;
    if (!in_array($ext, $allow, true)) {
        $reason = $ext === 'html' || $ext === 'htm'
            ? '出于安全原因不能上传 HTML 文件，请改用外链。'
            : ($ext !== '' ? '不支持 .' . $ext . ' 文件' . ($subdir !== 'files' ? '（安装包请传到下载区）' : '') . '。' : '文件没有扩展名。');
        return null;
    }
    $tmpName = (string)($file['tmp_name'] ?? '');
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        $reason = '服务器未收到完整文件，请重试。';
        return null;
    }
    if (!upload_content_ok($tmpName, $ext, $reason)) return null;
    $dir = $subdir === 'files' ? FILES_DIR : UPLOAD_DIR;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        $reason = '无法创建上传目录，请检查站点目录权限。';
        return null;
    }
    if (!is_writable($dir)) {
        $reason = '上传目录不可写：' . basename($dir) . '。请检查目录权限，或改用 URL。';
        return null;
    }
    $name = date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    $abs = $dir . '/' . $name;
    if (!move_uploaded_file($tmpName, $abs)) {
        $reason = '服务器无法保存文件，请检查 PHP 临时目录和上传目录权限，或改用 URL。';
        return null;
    }
    @chmod($abs, 0644);
    if ($ext === 'svg' && !sanitize_svg_file($abs)) {
        @unlink($abs);
        $reason = 'SVG 消毒失败，已拒绝该文件。';
        return null;
    }
    // 图片：先提取 EXIF 拍摄信息存档（不含 GPS），再剥元数据、压缩并预热缩略图
    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        require_once __DIR__ . '/inc/exif.php';
        exif_remember_upload($abs, $subdir . '/' . $name);
        strip_image_metadata($abs, $ext);
        require_once __DIR__ . '/inc/media.php';
        media_compress_upload($abs, 2000, 82);
        media_warm_thumb($abs, 720);
    }
    return $subdir . '/' . $name;
}

/** 导出给前端的公开留言（邮箱打码，带身份标签） */
function public_messages(array $data): array {
    $out = [];
    foreach ($data['messages'] as $m) {
        if (!is_array($m) || (string)($m['status'] ?? '') === 'pending') continue; // 待审核留言前台不可见
         $mm = ['id'=>$m['id']??'', 'qq'=>$m['qq']??'', 'email'=>mask_mail($m['email']??''),
             'text'=>$m['text']??'', 'time'=>$m['time']??'', 'role'=>verified_guestbook_role($m), 'replies'=>[]];
        foreach (($m['replies'] ?? []) as $r) {
            if (!is_array($r) || (string)($r['status'] ?? '') === 'pending') continue;
            $mm['replies'][] = ['id'=>$r['id']??'', 'qq'=>$r['qq']??'', 'email'=>mask_mail($r['email']??''),
                        'text'=>$r['text']??'', 'time'=>$r['time']??'', 'role'=>verified_guestbook_role($r)];
        }
        $out[] = $mm;
    }
    return $out;
}