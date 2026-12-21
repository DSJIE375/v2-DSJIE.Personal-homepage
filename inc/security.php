<?php
/**
 * 安全与防护层
 * ------------------------------------------------------------------
 * 提供四类能力，供前台入口、留言 API、后台共同调用：
 *   1. 响应头加固（点击劫持 / MIME 嗅探 / 来源策略）
 *   2. 基于文件的滑动窗口频率限制（无需数据库、无需 Redis）
 *   3. 后台表单 CSRF 令牌（输出注入 + 提交校验，同源 Referer 兜底）
 *   4. 留言反垃圾判定（关键词、链接密度、重复率、灌水频率、内容指纹）
 * 所有函数在异常情况下都不得影响页面主流程：写入失败一律静默降级。
 */
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath((string)$_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}
require_once __DIR__ . '/../lib.php';

/** 统一安全响应头（页面与 API 都应调用；首页/后台由各自入口接入） */
function sec_headers(bool $html = true): void {
    if (headers_sent()) return;
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(self), microphone=(), camera=(), interest-cohort=()');
    // 渐进式 CSP：先锁死点击劫持/插件/表单外发/基址劫持，不限制现有内联脚本样式
    header("Content-Security-Policy: frame-ancestors 'self'; base-uri 'self'; object-src 'none'; form-action 'self'");
    if (sec_is_https()) {
        header('Strict-Transport-Security: max-age=31536000');
    }
    if ($html) {
        header('Cross-Origin-Opener-Policy: same-origin-allow-popups');
        header('X-Permitted-Cross-Domain-Policies: none');
    }
}

/** 配置的可信代理网段（config.php 的 TRUSTED_PROXIES，逗号分隔 CIDR；默认空） */
function sec_trusted_proxies(): array {
    if (!defined('TRUSTED_PROXIES')) return [];
    $v = TRUSTED_PROXIES;
    $list = is_array($v) ? $v : preg_split('/[\s,]+/', (string)$v);
    return array_values(array_filter(array_map('trim', (array)$list), static function ($x) {
        return $x !== '';
    }));
}

/** IP 是否落在 CIDR 内（支持 IPv4/IPv6；无 / 时按主机地址） */
function sec_ip_in_cidr(string $ip, string $cidr): bool {
    $ipBin = @inet_pton($ip);
    if ($ipBin === false) return false;
    $parts = explode('/', trim($cidr), 2);
    $netBin = @inet_pton(trim($parts[0]));
    if ($netBin === false || strlen($netBin) !== strlen($ipBin)) return false;
    $bits = isset($parts[1]) ? (int)$parts[1] : strlen($ipBin) * 8;
    if ($bits < 0 || $bits > strlen($ipBin) * 8) return false;
    $fullBytes = intdiv($bits, 8);
    if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($netBin, 0, $fullBytes)) return false;
    $remain = $bits % 8;
    if ($remain === 0) return true;
    $mask = (0xFF << (8 - $remain)) & 0xFF;
    return (ord($ipBin[$fullBytes]) & $mask) === (ord($netBin[$fullBytes]) & $mask);
}

function sec_ip_is_trusted_proxy(string $ip, ?array $trusted = null): bool {
    foreach (($trusted ?? sec_trusted_proxies()) as $cidr) {
        if (sec_ip_in_cidr($ip, (string)$cidr)) return true;
    }
    return false;
}

/**
 * 客户端 IP 解析（纯函数，便于测试）：
 * - REMOTE_ADDR 不是可信代理 → 直接用它，完全忽略 X-Forwarded-For（防伪造）；
 * - 是可信代理 → 沿 XFF 链从右往左找第一个非可信地址，那就是真实访客；
 * - 链上全是可信代理 → 取最左端。
 */
function sec_client_ip_from(string $remote, string $xff, array $trusted): string {
    $remote = trim($remote);
    if (!filter_var($remote, FILTER_VALIDATE_IP)) return '0.0.0.0';
    if (!$trusted || !sec_ip_is_trusted_proxy($remote, $trusted)) return $remote;
    $chain = [];
    foreach (explode(',', $xff) as $hop) {
        $hop = trim($hop);
        if ($hop === '') continue;
        if (!filter_var($hop, FILTER_VALIDATE_IP)) break; // 链中出现非法值，后面的不可信
        $chain[] = $hop;
    }
    if (!$chain) return $remote;
    for ($i = count($chain) - 1; $i >= 0; $i--) {
        if (!sec_ip_is_trusted_proxy($chain[$i], $trusted)) return $chain[$i];
    }
    return $chain[0];
}

/** 客户端 IP：默认只用 REMOTE_ADDR；配置可信代理后才采信 X-Forwarded-For */
function sec_client_ip(): string {
    return sec_client_ip_from(
        (string)($_SERVER['REMOTE_ADDR'] ?? ''),
        (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''),
        sec_trusted_proxies()
    );
}

/** 当前请求是否 HTTPS（转发协议头同样只在可信代理后采信） */
function sec_is_https(): bool {
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return true;
    if ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443) return true;
    $remote = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    if ($remote !== '' && sec_ip_is_trusted_proxy($remote)
        && strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
        return true;
    }
    return false;
}

/**
 * 安全会话启动（入口在任何输出前调用，替代裸 session_start()）：
 * HttpOnly + SameSite=Lax + HTTPS 时 Secure + 严格模式；
 * 可选空闲/绝对超时（后台建议 idle=7200, absolute=43200）。
 * 登录成功后调用方还应 session_regenerate_id(true) 并 sec_csrf_rotate()。
 */
function sec_session_start(array $opts = []): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => sec_is_https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    @ini_set('session.use_strict_mode', '1');
    session_start();
    $now = time();
    $idle = (int)($opts['idle'] ?? 0);
    $absolute = (int)($opts['absolute'] ?? 0);
    $created = (int)($_SESSION['_sec_created'] ?? 0);
    $seen = (int)($_SESSION['_sec_seen'] ?? 0);
    if (($absolute > 0 && $created > 0 && $now - $created > $absolute)
        || ($idle > 0 && $seen > 0 && $now - $seen > $idle)) {
        $_SESSION = [];
        session_regenerate_id(true);
        $created = 0;
    }
    if ($created <= 0) $_SESSION['_sec_created'] = $now;
    $_SESSION['_sec_seen'] = $now;
}

/** 频率限制数据文件 */
function sec_limit_file(): string {
    return dirname(DATA_FILE) . '/ratelimit.json';
}

/** 读取全部限流桶（兼容保护前缀与旧纯 JSON；损坏时按空处理，不拖挂页面） */
function sec_limit_load(): array {
    $file = sec_limit_file();
    if (!is_file($file)) return [];
    try {
        $j = DsjieStorage::readJson($file, []);
    } catch (DsjieStorageException $e) {
        return [];
    }
    return is_array($j) ? $j : [];
}

function sec_limit_save(array $buckets): void {
    $buckets = sec_limit_trim($buckets);
    DsjieStorage::writeJson(sec_limit_file(), $buckets,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/** 桶数上限：先清过期，再按最近活动淘汰最旧，避免伪造身份挤掉正常桶 */
function sec_limit_trim(array $buckets, int $now = 0): array {
    $now = $now > 0 ? $now : time();
    foreach ($buckets as $key => $hits) {
        $keep = [];
        foreach ((array)$hits as $t) {
            if (is_numeric($t) && (int)$t > $now - 86400) $keep[] = (int)$t;
        }
        if ($keep) $buckets[$key] = $keep;
        else unset($buckets[$key]);
    }
    if (count($buckets) > 2000) {
        uasort($buckets, static function ($a, $b) {
            return (int)max((array)$a ?: [0]) <=> (int)max((array)$b ?: [0]);
        });
        $buckets = array_slice($buckets, -2000, 2000, true);
    }
    return $buckets;
}

/**
 * 记录一次请求并判定是否超限（滑动窗口，锁内读-改-写，并发不超限）。
 * @return array{ok:bool,hits:int,limit:int,retry:int}
 */
function sec_rate_hit(string $bucket, string $identity, int $max, int $window): array {
    $max = max(1, $max);
    $window = max(1, $window);
    $now = time();
    $key = $bucket . '|' . $identity;
    $result = ['ok' => true, 'hits' => 1, 'limit' => $max, 'retry' => 0];
    try {
        DsjieStorage::updateJson(sec_limit_file(), static function ($all) use ($key, $max, $window, $now, &$result) {
            if (!is_array($all)) $all = [];
            $hits = isset($all[$key]) && is_array($all[$key]) ? $all[$key] : [];
            $hits = array_values(array_filter($hits, static function ($t) use ($now, $window) {
                return is_numeric($t) && ((int)$t) > ($now - $window);
            }));
            $count = count($hits);
            $ok = $count < $max;
            if ($ok) $hits[] = $now;
            $all[$key] = $hits;
            $result = [
                'ok' => $ok,
                'hits' => $ok ? $count + 1 : $count,
                'limit' => $max,
                'retry' => $ok ? 0 : max(1, $window - ($now - (int)($hits[0] ?? $now))),
            ];
            return sec_limit_trim($all, $now);
        }, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (DsjieStorageException $e) {
        // 限流文件损坏：隔离副本已留存，本次放行但不写回（避免清空全部桶）
        error_log('[dsjie] ratelimit storage error: ' . $e->getMessage());
    }
    return $result;
}

/** 只读查询当前窗口内计数（不新增） */
function sec_rate_peek(string $bucket, string $identity, int $window): int {
    $now = time();
    $key = $bucket . '|' . $identity;
    $all = sec_limit_load();
    $hits = isset($all[$key]) && is_array($all[$key]) ? $all[$key] : [];
    $n = 0;
    foreach ($hits as $t) if (is_numeric($t) && ((int)$t) > ($now - $window)) $n++;
    return $n;
}

/** 清空某一桶（登录成功后调用） */
function sec_rate_reset(string $bucket, string $identity): void {
    $key = $bucket . '|' . $identity;
    try {
        DsjieStorage::updateJson(sec_limit_file(), static function ($all) use ($key) {
            if (!is_array($all) || !isset($all[$key])) return null;
            unset($all[$key]);
            return $all;
        }, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (DsjieStorageException $e) {
        error_log('[dsjie] ratelimit storage error: ' . $e->getMessage());
    }
}

/**
 * 退还最近一次计数（锁内移除最新一条）。
 * 订阅邮件确定没发出去时用：这次提交不该占用 IP/邮箱限流额度，访客修好
 * 问题后能立即重发；只退一格，不像 sec_rate_reset 那样把同一 IP 之前成功
 * 提交的计数也一并清掉（共享网络下别人/自己先前的额度不受影响）。
 */
function sec_rate_refund(string $bucket, string $identity): void {
    $key = $bucket . '|' . $identity;
    try {
        DsjieStorage::updateJson(sec_limit_file(), static function ($all) use ($key) {
            if (!is_array($all) || empty($all[$key]) || !is_array($all[$key])) return null;
            array_pop($all[$key]);
            if (!$all[$key]) unset($all[$key]);
            return $all;
        }, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (DsjieStorageException $e) {
        error_log('[dsjie] ratelimit storage error: ' . $e->getMessage());
    }
}

/** 过期限流记录清理（由后台维护中心调用） */
function sec_rate_prune(int $window = 3600): int {
    $now = time();
    $removed = 0;
    try {
        DsjieStorage::updateJson(sec_limit_file(), static function ($all) use ($window, $now, &$removed) {
            if (!is_array($all)) return null;
            foreach ($all as $key => $hits) {
                $keep = [];
                foreach ((array)$hits as $t) {
                    if (is_numeric($t) && ((int)$t) > ($now - $window)) $keep[] = (int)$t;
                    else $removed++;
                }
                if ($keep) $all[$key] = $keep;
                else unset($all[$key]);
            }
            return $all;
        }, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (DsjieStorageException $e) {
        error_log('[dsjie] ratelimit storage error: ' . $e->getMessage());
    }
    return $removed;
}

/* ------------------------------------------------------------------
 * 登录 / 重配限流（供后台登录与安装重配接线）
 * 用法：
 *   $g = sec_login_guard($user);
 *   if (!$g['ok']) { 拒绝并提示 $g['retry'] 秒后再试 }
 *   if (admin_check(...)) { sec_login_record_success($user); ... }
 *   else { sec_login_record_failure($user); }
 * 规则：同一 IP+账号 15 分钟内失败 5 次锁定；同一 IP 15 分钟内失败 30 次锁定。
 * IP 取 sec_client_ip()（默认不信 XFF，伪造转发头绕不过）。
 * ------------------------------------------------------------------ */
function sec_login_identity(string $user): string {
    return sec_client_ip() . '|' . hash('sha256', strtolower(trim($user)));
}

/** @return array{ok:bool,retry:int,failures:int} */
function sec_login_guard(string $user): array {
    $window = 900;
    $acct = sec_rate_peek('login_fail', sec_login_identity($user), $window);
    $ip = sec_rate_peek('login_fail_ip', sec_client_ip(), $window);
    if ($acct >= 5 || $ip >= 30) {
        return ['ok' => false, 'retry' => $window, 'failures' => max($acct, $ip)];
    }
    return ['ok' => true, 'retry' => 0, 'failures' => $acct];
}

function sec_login_record_failure(string $user): void {
    sec_rate_hit('login_fail', sec_login_identity($user), 1000, 900);
    sec_rate_hit('login_fail_ip', sec_client_ip(), 1000, 900);
}

function sec_login_record_success(string $user): void {
    sec_rate_reset('login_fail', sec_login_identity($user));
}

/* ------------------------------------------------------------------
 * CSRF
 * ------------------------------------------------------------------ */

/** CSRF 令牌：只存会话（不再下发同值 Cookie，避免子域写 cookie 伪造双提交） */
function sec_csrf_token(): string {
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['csrf_token'];
}

/** 轮换 CSRF 令牌（登录成功/改密后调用） */
function sec_csrf_rotate(): string {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}

function sec_csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . e(sec_csrf_token()) . '">';
}

/**
 * 给整页所有 POST 表单注入 CSRF 隐藏域。
 * 后台视图大量直接 echo 表单，统一在输出缓冲里处理，避免逐处改动。
 * 若页面里已经手写了 csrf 字段，先剥掉再统一注入，保证一表一枚。
 */
function sec_inject_csrf(string $html): string {
    if ($html === '' || stripos($html, '<form') === false) return $html;
    $token = e(sec_csrf_token());
    $field = '<input type="hidden" name="csrf" value="' . $token . '">';
    // 清掉已有同名隐藏域，避免重复提交同一个字段
    $clean = preg_replace('/<input\b[^>]*\bname\s*=\s*["\']csrf["\'][^>]*>/i', '', $html);
    if (is_string($clean) && $clean !== '') $html = $clean;
    $out = preg_replace(
        '/<form\b([^>]*\bmethod\s*=\s*["\']?post["\']?[^>]*)>/i',
        '<form$1>' . $field,
        $html
    );
    // 页面过大或正则出错时原样返回，绝不能把整页变成空白
    return is_string($out) && $out !== '' ? $out : $html;
}

/**
 * 同源校验：Origin 存在时必须同源（不匹配直接判负，不再退到 Referer）；
 * 无 Origin 时看 Referer；两者都没有判负。
 * 注意 HTTP_HOST 可能带端口，parse_url 的 host 不带端口，需分开比对。
 */
function sec_same_origin(): bool {
    $host = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? '')));
    if ($host === '') return false;
    $hostName = strtolower((string)parse_url('http://' . $host, PHP_URL_HOST));
    if ($hostName === '') $hostName = $host;
    $hostPort = parse_url('http://' . $host, PHP_URL_PORT);
    foreach (['HTTP_ORIGIN', 'HTTP_REFERER'] as $key) {
        $v = trim((string)($_SERVER[$key] ?? ''));
        if ($v === '') continue;
        $p = parse_url($v);
        if (!is_array($p) || empty($p['host'])) return false;
        if (strtolower((string)$p['host']) !== $hostName) return false;
        if ($hostPort) {
            $port = $p['port'] ?? ((($p['scheme'] ?? 'http') === 'https') ? 443 : 80);
            if ((int)$port !== (int)$hostPort) return false;
        }
        return true;
    }
    return false;
}

/**
 * API 同源校验（留言等跨站可触发的接口用）：
 * Sec-Fetch-Site=same-origin 或 Origin/Referer 同源才放行；
 * 完全没有来源头的请求视为跨站/脚本直刷，拒绝。
 */
function sec_request_same_origin(): bool {
    $fetchSite = strtolower(trim((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '')));
    if ($fetchSite === 'same-origin') return true;
    if ($fetchSite !== '' && $fetchSite !== 'none') return false;
    return sec_same_origin();
}

/**
 * CSRF 提交校验：只认会话令牌（POST 字段 csrf 或 X-CSRF-Token 头）。
 * 已移除同源 Referer 兜底与未签名双提交 cookie 兜底。
 * 登录、退出同样必须带令牌（表单用 sec_csrf_field() 注入）。
 */
function sec_csrf_valid(): bool {
    $sent = trim((string)($_POST['csrf'] ?? ''));
    if ($sent === '') $sent = trim((string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    $token = (string)($_SESSION['csrf_token'] ?? '');
    return $sent !== '' && $token !== '' && hash_equals($token, $sent);
}

/* ------------------------------------------------------------------
 * 留言反垃圾
 * ------------------------------------------------------------------ */

/** 垃圾词库：命中任一词即拒绝（可在后台「留言管理 → 过滤规则」里补充自定义词） */
function spam_blocklist(): array {
    $base = [
        // 引流 / 联系方式
        '加微信', '加我微信', '加威信', '加vx', '加VX', '加薇信', '加qq', '加我qq', '私聊我', '添加qq',
        '扫码加', '扫我', '联系方式见', '点击主页', '点我头像', '进群', '加群', '拉你进', '群里见',
        '微信同号', '威信同号', 'qq同号',
        // 灰产 / 交易
        '代开发票', '办证', '办假证', '刷单', '刷信誉', '兼职日结', '日赚', '躺赚', '包过', '内部渠道',
        '一手货源', '低价充值', '代充', '账号出售', '出售账号', '买卖账号',
        '贷款', '下款', '秒批', '无抵押', '信用贷', '套现', '洗白', '跑分', 'usdt', 'USDT', '泰达币',
        '博彩', '赌博', '棋牌', '彩票', '稳赚', '包赢', '带赚', '导师带', '跟单', '返水', '娱乐城',
        '色情', '约炮', '裸聊', '一夜情', '上门服务', '小姐上门', '看片神器', '成人视频', '成人网站',
        // 典型 SEO 灌水
        '代做seo', '外链代发', '快速排名', '百度首页', '权重提升', '蜘蛛池', '泛目录',
        // 诈骗话术
        '免费领取', '中奖', '退款专员', '客服qq', '安全账户', '解冻费', '保证金', '验证码发我',
    ];
    $custom = [];
    $f = dirname(DATA_FILE) . '/spamwords.txt';
    if (is_file($f)) {
        $lines = @file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (is_array($lines)) {
            foreach ($lines as $ln) {
                $ln = trim(preg_replace('/^<\?php exit;\/\//', '', $ln));
                if ($ln !== '' && mb_strlen($ln, 'UTF-8') >= 2) $custom[] = $ln;
            }
        }
    }
    return array_values(array_unique(array_merge($base, array_slice($custom, 0, 500))));
}

/** 读取自定义垃圾词（后台维护用） */
function spam_custom_words(): array {
    $f = dirname(DATA_FILE) . '/spamwords.txt';
    if (!is_file($f)) return [];
    $lines = @file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($lines)) return [];
    $out = [];
    foreach ($lines as $ln) {
        $ln = trim(preg_replace('/^<\?php exit;\/\//', '', $ln));
        if ($ln !== '') $out[] = $ln;
    }
    return $out;
}

function spam_save_custom_words(array $words): bool {
    $clean = [];
    foreach ($words as $w) {
        $w = trim(strip_tags((string)$w));
        if ($w === '' || mb_strlen($w, 'UTF-8') < 2 || mb_strlen($w, 'UTF-8') > 30) continue;
        $clean[] = $w;
        if (count($clean) >= 500) break;
    }
    $body = '';
    foreach (array_values(array_unique($clean)) as $w) $body .= $w . "\n";
    return write_auto(dirname(DATA_FILE) . '/spamwords.txt', '<?php exit;//' . "\n" . $body);
}

/** 内容指纹：归一化后取哈希，用于拦截复制粘贴式重复留言 */
function spam_fingerprint(string $text): string {
    $t = mb_strtolower(trim(strip_tags($text)), 'UTF-8');
    $t = (string)preg_replace('/[\s\p{P}\p{S}]+/u', '', $t);
    return $t === '' ? '' : sha1($t);
}

/** 最近留言的指纹集合 */
function spam_recent_fingerprints(array $data, int $limit = 300): array {
    $out = [];
    $n = 0;
    foreach ($data['messages'] as $m) {
        if (!is_array($m)) continue;
        $fp = spam_fingerprint((string)($m['text'] ?? ''));
        if ($fp !== '') $out[$fp] = true;
        foreach ((array)($m['replies'] ?? []) as $r) {
            $fp2 = spam_fingerprint((string)($r['text'] ?? ''));
            if ($fp2 !== '') $out[$fp2] = true;
        }
        if (++$n >= $limit) break;
    }
    return $out;
}

/**
 * 留言内容判定。
 * @return array{ok:bool,reason:string,score:int}
 */
function spam_check(string $text, array $data, array $ctx = []): array {
    $text = trim($text);
    $score = 0;
    $reason = '';

    // 1) 长度：过短视为灌水
    $chars = mb_strlen((string)preg_replace('/\s+/u', '', $text), 'UTF-8');
    if ($chars < 2) return ['ok' => false, 'reason' => '内容太短了，说两句再发吧', 'score' => 100];

    // 2) 黑名单词
    $hitWord = '';
    foreach (spam_blocklist() as $word) {
        if ($word !== '' && mb_stripos($text, $word, 0, 'UTF-8') !== false) {
            $hitWord = $word;
            break;
        }
    }
    if ($hitWord !== '') return ['ok' => false, 'reason' => '内容包含疑似广告或推广信息，已拦截', 'score' => 100];

    // 3) 链接密度：超过 2 条链接，或链接字符占比过高。
    //    裸域名（example.com、foo.xyz/path）也算链接：以前只认 http(s)://
    //    和 www.，写裸域名就能绕过「带链接进审核」。裸域名只认常见后缀，
    //    避免把 photo.jpg、index.php、版本号这类正常文本误判成链接；
    //    邮箱里的域名部分不算（前面紧跟 @ 的排除），完整链接里的域名
    //    先遮掉再找裸域名，不重复计数。
    $urls = (int)preg_match_all('#(https?://|www\.)[^\s<>\'"]+#iu', $text, $mch);
    $linkTexts = $urls > 0 ? $mch[0] : [];
    $masked = $text;
    foreach ($linkTexts as $u) $masked = str_replace($u, str_repeat(' ', mb_strlen($u, 'UTF-8')), $masked);
    $tlds = 'com|cn|net|org|io|co|me|tv|cc|xyz|top|site|online|shop|vip|club|info|biz|app|dev|ai|gg|link|click|store|tech|blog|news|live|fun|work|world|today|life|pro|mobi|name|wang|ren|xin|icu|buzz|monster|quest|sbs|cfd|bond|cyou|hair|makeup|skin|beauty|fit|guru|expert|agency|company|group|media|network|systems|solutions|services|support|email|host|website|space|press|wiki|zone|city|land|house|school|college|university|academy|institute|center|centre|global|international|asia|eu|uk|us|jp|kr|tw|hk|sg|my|id|vn|th|ph|in|au|ca|de|fr|it|es|nl|ru|br|mx|za|ae|sa|tr|pl|se|no|dk|fi|ch|at|be|nz|ie|pt|gr|cz|hu|ro|bg|hr|sk|si|lt|lv|ee|is|lu|mt|cy';
    $bare = (int)preg_match_all(
        '#(?<![\w@.\-])(?:[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?\.)+(?:' . $tlds . ')(?::\d{1,5})?(?:/[^\s<>\'"]*)?(?![a-z0-9\-])#iu',
        $masked, $bmch);
    if ($bare > 0) {
        // 路径尾巴上粘着的中文标点不算链接的一部分，不影响计数，只影响占比
        foreach ($bmch[0] as $u) $linkTexts[] = rtrim($u, '，。！？；：、）】》');
        $urls += $bare;
    }
    if ($urls > 2) return ['ok' => false, 'reason' => '链接太多了，最多允许 2 条', 'score' => 100, 'links' => $urls];
    $urlLen = 0;
    if ($urls > 0) {
        foreach ($linkTexts as $u) $urlLen += mb_strlen($u, 'UTF-8');
        if ($chars > 0 && ($urlLen / $chars) > 0.6) $score += 40;
    }

    // 4) 重复字符灌水（同一字符连续超 6 个，或高频重复）
    if (preg_match('/(.)\1{6,}/u', $text)) return ['ok' => false, 'reason' => '请不要重复刷屏', 'score' => 100];
    $compact = (string)preg_replace('/\s+/u', '', $text);
    $len = mb_strlen($compact, 'UTF-8');
    if ($len >= 8) {
        $counts = [];
        foreach (preg_split('//u', $compact, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
            $counts[$ch] = ($counts[$ch] ?? 0) + 1;
        }
        $top = $counts ? max($counts) : 0;
        if ($top / max(1, $len) > 0.55) $score += 50;
    }

    // 5) 内容指纹重复：只拦「同一个人反复发同一句」或「同一句被刷屏」，
    //    常用短句（写得真好）第二个人发不再误拒（旧版查 300 条全站只能发一次）
    $fp = spam_fingerprint($text);
    if ($fp !== '') {
        $qq = trim((string)($ctx['qq'] ?? ''));
        $email = strtolower(trim((string)($ctx['email'] ?? '')));
        $sameText = 0; $samePerson = false; $seen = 0;
        foreach ((array)($data['messages'] ?? []) as $m) {
            if (!is_array($m)) continue;
            $rows = array_merge([$m], (array)($m['replies'] ?? []));
            foreach ($rows as $row) {
                if (!is_array($row) || spam_fingerprint((string)($row['text'] ?? '')) !== $fp) continue;
                $sameText++;
                if (($qq !== '' && (string)($row['qq'] ?? '') === $qq)
                    || ($email !== '' && strtolower((string)($row['email'] ?? '')) === $email)) {
                    $samePerson = true;
                }
            }
            if (++$seen >= 300) break;
        }
        if ($samePerson) {
            return ['ok' => false, 'reason' => '这段内容你刚刚已经发过了', 'score' => 100, 'links' => (int)$urls];
        }
        if ($sameText >= 3) {
            return ['ok' => false, 'reason' => '这段内容已经发过很多次了，换一句吧', 'score' => 100, 'links' => (int)$urls];
        }
    }

    // 6) 同一 IP 短时间灌水
    $ip = (string)($ctx['ip'] ?? sec_client_ip());
    $recent = sec_rate_peek('gb_post', $ip, 600);
    $maxPer10m = (int)($ctx['max_per_10min'] ?? 5);
    if ($recent >= $maxPer10m) return ['ok' => false, 'reason' => '同一网络提交太频繁，请稍后再试', 'score' => 100];

    // 7) 纯符号 / 纯表情 / 纯英文长句
    if (preg_match('/^[\p{P}\p{S}\s]+$/u', $text)) return ['ok' => false, 'reason' => '内容需要有实际文字', 'score' => 100];
    // 纯英文长句单独出现也进待审核（40 分，见 api.php 的审核线），不再直接
    // 公开：SEO 灌水留言大多是整段英文。旧版只认「字母+空格」且只给 30 分，
    // 带标点的正常英文长句直接放行。短英文（Nice site!）不误伤：要够长
    // （≥60 个英文字母或 ≥12 个英文词）且中文占比很低才算。
    $enLetters = (int)preg_match_all('/[A-Za-z]/', $text);
    $enWords = (int)preg_match_all("/[A-Za-z]{2,}(?:'[A-Za-z]+)?/", $text);
    $cjk = (int)preg_match_all('/[\x{4e00}-\x{9fff}]/u', $text);
    if (($enLetters >= 60 || $enWords >= 12) && $cjk * 4 < $enLetters) {
        $score += 40;
    } elseif ($chars > 20 && $cjk === 0 && preg_match('/^[A-Za-z\s]+$/', $text)) {
        $score += 30;
    }

    // 8) 疑似隐藏联系方式：手机号/座机单独出现也进待审核（40 分），不再
    //    要求同时出现「电话」二字才计分。认带 +86、空格/横线分隔的写法；
    //    QQ 号、日期、订单号的位数和开头对不上，不误伤。
    $phoneText = (string)preg_replace('/(?<=\d)[\s\-](?=\d)/', '', $text);
    if (preg_match('/(?<!\d)(?:\+?86)?1[3-9]\d{9}(?!\d)/', $phoneText)
        || preg_match('/(?<!\d)0\d{2,3}[- ]\d{7,8}(?!\d)/', $text)) {
        $score += 40;
    }

    // 9) 垃圾评分真正接线：组合特征分够高直接拦截（单项特征只进待审核，见 api.php）
    //    链接占比40 + 重复字符50 + 纯英文长句40 + 电话40，任意两项叠加基本都是广告
    if ($score >= 70) {
        return ['ok' => false, 'reason' => '内容疑似广告或灌水，已拦截', 'score' => $score, 'links' => (int)$urls];
    }
    // score_no_link：不含「链接占比」那 40 分，关掉带链接审核时不被它误送进队列
    $linkScore = ($urls > 0 && $chars > 0 && isset($urlLen) && ($urlLen / $chars) > 0.6) ? 40 : 0;
    return ['ok' => true, 'reason' => $reason, 'score' => $score,
            'score_no_link' => $score - $linkScore, 'links' => (int)$urls];
}

/**
 * 蜜罐 + 时间戳校验（前端表单带 hp 隐藏域与 ts）。
 * 机器人会填隐藏域或瞬间提交，正常用户不会。
 */
function spam_honeypot_reject(array $in): string {
    $hp = trim((string)($in['hp'] ?? $in['site_hp'] ?? ''));
    if ($hp !== '') return '提交校验失败';
    $ts = (int)($in['ts'] ?? 0);
    if ($ts <= 0) return '提交校验失败，请刷新页面后重试';
    $elapsed = time() - $ts;
    if ($elapsed < -60) return '提交校验失败，请刷新页面后重试'; // 未来时间戳
    if ($elapsed < 2) return '提交太快了，请稍后再试';
    if ($elapsed > 86400) return '页面停留太久了，请刷新后重新提交'; // 放宽到 1 天：缓存页/久开页面不误拒
    return '';
}

/** 记录一次被拦截（用于后台查看防护效果） */
function spam_log_block(string $kind, string $detail): void {
    $file = dirname(DATA_FILE) . '/spamlog.php';
    $row = ['t' => date('Y-m-d H:i:s'), 'ip' => sec_client_ip(), 'k' => $kind, 'd' => mb_substr($detail, 0, 80, 'UTF-8')];
    if (is_file($file) && @filesize($file) > 200000) @unlink($file);
    @file_put_contents($file, '<?php exit;//' . json_encode($row, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
}

/** 读取被拦截记录（新 → 旧） */
function spam_read_log(int $limit = 200): array {
    $file = dirname(DATA_FILE) . '/spamlog.php';
    if (!is_file($file)) return [];
    $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($lines)) return [];
    $out = [];
    foreach (array_reverse($lines) as $ln) {
        $ln = preg_replace('/^<\?php exit;\/\//', '', (string)$ln);
        $j = json_decode($ln, true);
        if (is_array($j)) $out[] = $j;
        if (count($out) >= $limit) break;
    }
    return $out;
}

/* ------------------------------------------------------------------
 * 访客隐私：数据保留与清理
 * ------------------------------------------------------------------ */

/** 隐私与数据保留配置（后台可改，存 data/privacy.json） */
function privacy_config(): array {
    $default = [
        'notice_enabled' => '1',
        'notice_text' => '本站仅记录访问时间、页面、设备与来源等匿名统计信息，用于改进内容。不写入广告 Cookie，不出售、不共享给第三方。',
        'retention_days' => '180',
        'analytics_retention_days' => '90',
        'allow_optout' => '1',
    ];
    $file = dirname(DATA_FILE) . '/privacy.json';
    if (!is_file($file)) return $default;
    try {
        $j = DsjieStorage::readJson($file, []);
    } catch (DsjieStorageException $e) {
        return $default;
    }
    return is_array($j) ? array_merge($default, $j) : $default;
}

function privacy_save(array $updates): bool {
    $cfg = array_merge(privacy_config(), $updates);
    return DsjieStorage::writeJson(dirname(DATA_FILE) . '/privacy.json', $cfg);
}

/**
 * 按保留期清理访问日志与统计事件。
 * @return array{visits:int,events:int}
 */
function privacy_prune(int $visitDays = 0, int $eventDays = 0): array {
    $cfg = privacy_config();
    /* B14 站长在备份页设的统计保留天数优先（0=永久，跳过清理） */
    $siteDays = null;
    try { $d0 = load_data(); if (isset($d0['site']['stats_retention_days'])) $siteDays = (int)$d0['site']['stats_retention_days']; } catch (Throwable $e) {}
    if ($siteDays !== null && $visitDays <= 0 && $eventDays <= 0) {
        if ($siteDays <= 0) return ['visits' => 0, 'events' => 0];
        $visitDays = $eventDays = max(1, $siteDays);
    }
    if ($visitDays <= 0) $visitDays = max(1, (int)($cfg['retention_days'] ?? 180));
    if ($eventDays <= 0) $eventDays = max(1, (int)($cfg['analytics_retention_days'] ?? 90));
    $visitCut = strtotime('-' . $visitDays . ' days');
    $eventCut = time() - $eventDays * 86400;

    $removedVisits = 0;
    $dir = dirname(DATA_FILE);
    foreach ([$dir . '/visits.php', $dir . '/visits_1.php', $dir . '/visit_geo.php', $dir . '/visit_geo_1.php'] as $file) {
        if (!is_file($file)) continue;
        $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) continue;
        $keep = [];
        foreach ($lines as $ln) {
            $raw = preg_replace('/^<\?php exit;\/\//', '', (string)$ln);
            $j = json_decode($raw, true);
            $t = is_array($j) ? strtotime((string)($j['t'] ?? '')) : false;
            if ($t !== false && $t < $visitCut) { $removedVisits++; continue; }
            $keep[] = '<?php exit;//' . $raw;
        }
        if (count($keep) !== count($lines)) {
            write_auto($file, implode("\n", $keep) . ($keep ? "\n" : ''));
        }
    }

    $removedEvents = 0;
    $events = glob($dir . '/events_*.php');
    if (is_array($events)) {
        foreach ($events as $file) {
            $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if (!is_array($lines)) continue;
            $keep = [];
            foreach ($lines as $ln) {
                $raw = preg_replace('/^<\?php exit;\/\//', '', (string)$ln);
                $j = json_decode($raw, true);
                $t = is_array($j) ? (int)($j['ts'] ?? 0) : 0;
                if ($t > 0 && $t < $eventCut) { $removedEvents++; continue; }
                $keep[] = '<?php exit;//' . $raw;
            }
            if (count($keep) !== count($lines)) {
                write_auto($file, implode("\n", $keep) . ($keep ? "\n" : ''));
            }
        }
    }
    return ['visits' => $removedVisits, 'events' => $removedEvents];
}

/** 访客主动退出统计（清掉匿名 ID 后由前端调用） */
function privacy_forget_visitor(string $visitor): int {
    $visitor = preg_replace('/[^a-f0-9]/', '', strtolower($visitor));
    if ($visitor === '') return 0;
    $removed = 0;
    $forgetFiles = (array)glob(dirname(DATA_FILE) . '/events_*.php');
    // 退出统计一并删除该匿名 ID 的定位记录
    foreach ([dirname(DATA_FILE) . '/visit_geo.php', dirname(DATA_FILE) . '/visit_geo_1.php'] as $geoFile) {
        if (is_file($geoFile)) $forgetFiles[] = $geoFile;
    }
    foreach ($forgetFiles as $file) {
        $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) continue;
        $keep = [];
        foreach ($lines as $ln) {
            $raw = preg_replace('/^<\?php exit;\/\//', '', (string)$ln);
            $j = json_decode($raw, true);
            if (is_array($j) && (string)($j['visitor'] ?? '') === $visitor) { $removed++; continue; }
            $keep[] = '<?php exit;//' . $raw;
        }
        write_auto($file, implode("\n", $keep) . ($keep ? "\n" : ''));
    }
    return $removed;
}

/**
 * 保留期自动清理：距上次清理超过 24 小时才真正执行（标记文件带锁，
 * 并发请求只有一个会跑）。在 analytics/api 等高频入口调用即可，
 * 不再依赖站长手动点「清理」才兑现隐私页的保留期承诺。
 */
function privacy_prune_maybe(): void {
    $marker = dirname(DATA_FILE) . '/privacy_state.json';
    try {
        $due = false;
        DsjieStorage::updateJson($marker, static function ($state) use (&$due) {
            $last = is_array($state) ? (int)($state['last_prune'] ?? 0) : 0;
            if (time() - $last < 86400) return null;
            $due = true;
            return ['last_prune' => time()];
        }, []);
        if ($due) privacy_prune();
    } catch (Throwable $e) {
        error_log('[dsjie] privacy auto-prune failed: ' . $e->getMessage());
    }
}
