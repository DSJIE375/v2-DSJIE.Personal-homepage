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
require_once __DIR__ . '/../lib.php';

/** 统一安全响应头（页面类请求调用） */
function sec_headers(bool $html = true): void {
    if (headers_sent()) return;
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=(), interest-cohort=()');
    if ($html) {
        header('Cross-Origin-Opener-Policy: same-origin-allow-popups');
        header('X-Permitted-Cross-Domain-Policies: none');
    }
}

/** 客户端 IP：优先 REMOTE_ADDR，反向代理场景取 XFF 首个合法地址 */
function sec_client_ip(): string {
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $xff = trim((string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
    if ($xff !== '') {
        $first = trim(explode(',', $xff)[0]);
        if (filter_var($first, FILTER_VALIDATE_IP)) $ip = $first;
    }
    if (!filter_var($ip, FILTER_VALIDATE_IP)) $ip = '0.0.0.0';
    return $ip;
}

/** 频率限制数据文件 */
function sec_limit_file(): string {
    return dirname(DATA_FILE) . '/ratelimit.json';
}

/** 读取全部限流桶 */
function sec_limit_load(): array {
    $file = sec_limit_file();
    if (!is_file($file)) return [];
    $raw = (string)@file_get_contents($file);
    $raw = preg_replace('/^<\?php exit;\/\//', '', $raw);
    $j = json_decode($raw, true);
    return is_array($j) ? $j : [];
}

function sec_limit_save(array $buckets): void {
    if (count($buckets) > 400) {
        $buckets = array_slice($buckets, -400, 400, true);
    }
    $json = json_encode($buckets, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    write_auto(sec_limit_file(), '<?php exit;//' . $json);
}

/**
 * 记录一次请求并判定是否超限（滑动窗口）。
 * @return array{ok:bool,hits:int,limit:int,retry:int}
 */
function sec_rate_hit(string $bucket, string $identity, int $max, int $window): array {
    $max = max(1, $max);
    $window = max(1, $window);
    $now = time();
    $key = $bucket . '|' . $identity;
    $all = sec_limit_load();
    $hits = isset($all[$key]) && is_array($all[$key]) ? $all[$key] : [];
    // 丢弃窗口外的旧记录
    $hits = array_values(array_filter($hits, static function ($t) use ($now, $window) {
        return is_numeric($t) && ((int)$t) > ($now - $window);
    }));
    $count = count($hits);
    $ok = $count < $max;
    if ($ok) $hits[] = $now;
    $all[$key] = $hits;
    sec_limit_save($all);
    return [
        'ok' => $ok,
        'hits' => $ok ? $count + 1 : $count,
        'limit' => $max,
        'retry' => $ok ? 0 : max(1, $window - ($now - (int)($hits[0] ?? $now))),
    ];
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
    $all = sec_limit_load();
    if (isset($all[$key])) {
        unset($all[$key]);
        sec_limit_save($all);
    }
}

/** 过期限流记录清理（由后台维护中心调用） */
function sec_rate_prune(int $window = 3600): int {
    $all = sec_limit_load();
    $now = time();
    $removed = 0;
    foreach ($all as $key => $hits) {
        $keep = [];
        foreach ((array)$hits as $t) {
            if (is_numeric($t) && ((int)$t) > ($now - $window)) $keep[] = (int)$t;
            else $removed++;
        }
        if ($keep) $all[$key] = $keep;
        else unset($all[$key]);
    }
    sec_limit_save($all);
    return $removed;
}

/* ------------------------------------------------------------------
 * CSRF
 * ------------------------------------------------------------------ */

/** CSRF 令牌：存在会话里，同时下发一份同值 Cookie 作为兜底（双提交） */
function sec_csrf_token(): string {
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    $token = (string)$_SESSION['csrf_token'];
    $cookie = (string)($_COOKIE['csrf_token'] ?? '');
    if ($cookie !== $token && !headers_sent()) {
        $path = '/';
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        @setcookie('csrf_token', $token, [
            'expires'  => time() + 86400 * 7,
            'path'     => $path,
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE['csrf_token'] = $token;
    }
    return $token;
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
 * 同源校验（Referer / Origin 任一匹配即可）。
 * 注意 HTTP_HOST 可能带端口，而 parse_url 的 host 不带端口，
 * 所以要比对主机名，端口存在时再单独比对，不能直接字符串相等。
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
        if (!is_array($p) || empty($p['host'])) continue;
        if (strtolower((string)$p['host']) !== $hostName) continue;
        if ($hostPort) {
            $port = $p['port'] ?? ((($p['scheme'] ?? 'http') === 'https') ? 443 : 80);
            if ((int)$port !== (int)$hostPort) continue;
        }
        return true;
    }
    return false;
}

/**
 * 提交校验，按强度依次尝试：
 * 1) 会话令牌匹配；2) Cookie 双提交令牌匹配（会话丢失时兜底）；
 * 3) 同源请求（浏览器未发 Referer/Origin 时最后兜底，跨站提交拿不到同源头）。
 */
function sec_csrf_valid(): bool {
    $sent = trim((string)($_POST['csrf'] ?? ''));
    if ($sent !== '') {
        $token = (string)($_SESSION['csrf_token'] ?? '');
        if ($token !== '' && hash_equals($token, $sent)) return true;
        $cookie = (string)($_COOKIE['csrf_token'] ?? '');
        if ($cookie !== '' && hash_equals($cookie, $sent)) return true;
    }
    return sec_same_origin();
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

    // 3) 链接密度：超过 2 条链接，或链接字符占比过高
    $urls = preg_match_all('#(https?://|www\.)[^\s<>\'"]+#iu', $text, $mch);
    if ($urls > 2) return ['ok' => false, 'reason' => '链接太多了，最多允许 2 条', 'score' => 100];
    if ($urls > 0) {
        $urlLen = 0;
        foreach ($mch[0] as $u) $urlLen += mb_strlen($u, 'UTF-8');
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

    // 5) 内容指纹重复（同一段话反复发）
    $fp = spam_fingerprint($text);
    if ($fp !== '' && isset(spam_recent_fingerprints($data)[$fp])) {
        return ['ok' => false, 'reason' => '这段内容刚刚已经发过了', 'score' => 100];
    }

    // 6) 同一 IP 短时间灌水
    $ip = (string)($ctx['ip'] ?? sec_client_ip());
    $recent = sec_rate_peek('gb_post', $ip, 600);
    $maxPer10m = (int)($ctx['max_per_10min'] ?? 5);
    if ($recent >= $maxPer10m) return ['ok' => false, 'reason' => '同一网络提交太频繁，请稍后再试', 'score' => 100];

    // 7) 纯符号 / 纯表情 / 无意义英文串
    if (preg_match('/^[\p{P}\p{S}\s]+$/u', $text)) return ['ok' => false, 'reason' => '内容需要有实际文字', 'score' => 100];
    if ($chars > 20 && !preg_match('/[\x{4e00}-\x{9fa5}]/u', $text) && preg_match('/^[A-Za-z\s]+$/', $text)) {
        $score += 30;
    }

    // 8) 疑似隐藏联系方式（连续数字串 + 微信/手机字样已在黑名单覆盖，这里兜底 11 位手机号）
    if (preg_match('/(?<!\d)1[3-9]\d{9}(?!\d)/', $text) && mb_stripos($text, '电话', 0, 'UTF-8') !== false) $score += 25;

    return ['ok' => true, 'reason' => $reason, 'score' => $score];
}

/**
 * 蜜罐 + 时间戳校验（前端表单带 hp 隐藏域与 ts）。
 * 机器人会填隐藏域或瞬间提交，正常用户不会。
 */
function spam_honeypot_reject(array $in): string {
    $hp = trim((string)($in['hp'] ?? ''));
    if ($hp !== '') return '提交校验失败';
    $ts = (int)($in['ts'] ?? 0);
    if ($ts > 0) {
        $elapsed = time() - $ts;
        if ($elapsed >= 0 && $elapsed < 2) return '提交太快了，请稍后再试';
    }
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
        'notice_text' => '本站使用匿名统计了解访问情况：记录访问时间、页面、设备与来源，用于改进内容。不写入广告 Cookie，不出售、不共享给第三方。',
        'retention_days' => '180',
        'analytics_retention_days' => '90',
        'allow_optout' => '1',
    ];
    $file = dirname(DATA_FILE) . '/privacy.json';
    if (!is_file($file)) return $default;
    $raw = preg_replace('/^<\?php exit;\/\//', '', (string)@file_get_contents($file));
    $j = json_decode((string)$raw, true);
    return is_array($j) ? array_merge($default, $j) : $default;
}

function privacy_save(array $updates): bool {
    $cfg = array_merge(privacy_config(), $updates);
    return write_auto(dirname(DATA_FILE) . '/privacy.json', '<?php exit;//' . json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}

/**
 * 按保留期清理访问日志与统计事件。
 * @return array{visits:int,events:int}
 */
function privacy_prune(int $visitDays = 0, int $eventDays = 0): array {
    $cfg = privacy_config();
    if ($visitDays <= 0) $visitDays = max(1, (int)($cfg['retention_days'] ?? 180));
    if ($eventDays <= 0) $eventDays = max(1, (int)($cfg['analytics_retention_days'] ?? 90));
    $visitCut = strtotime('-' . $visitDays . ' days');
    $eventCut = time() - $eventDays * 86400;

    $removedVisits = 0;
    $dir = dirname(DATA_FILE);
    foreach ([$dir . '/visits.php', $dir . '/visits_1.php'] as $file) {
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
        write_auto($file, implode("\n", $keep) . ($keep ? "\n" : ''));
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
            write_auto($file, implode("\n", $keep) . ($keep ? "\n" : ''));
        }
    }
    return ['visits' => $removedVisits, 'events' => $removedEvents];
}

/** 访客主动退出统计（清掉匿名 ID 后由前端调用） */
function privacy_forget_visitor(string $visitor): int {
    $visitor = preg_replace('/[^a-f0-9]/', '', strtolower($visitor));
    if ($visitor === '') return 0;
    $removed = 0;
    foreach ((array)glob(dirname(DATA_FILE) . '/events_*.php') as $file) {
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
