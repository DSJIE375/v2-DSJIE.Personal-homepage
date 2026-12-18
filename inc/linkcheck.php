<?php
/**
 * 友链失效检测：逐个探测友链网址还活不活
 * ------------------------------------------------------------------
 * - 只允许 http / https；拒绝 localhost、内网 / 保留 IP、单标签内网名（SSRF 防护）
 * - 先解析域名并校验每一个 IP 都是公网地址，再直连校验过的 IP 发请求
 *   （HTTPS 用原域名做 SNI 与证书校验），域名解析结果和实际连接不会对不上
 * - 串行逐个检测（后台逐条请求、带进度、每条结果立即保存）；单次尝试最多 8 秒
 *   （含跳转），超时/连不上/5xx 自动重试一次（第二次 10 秒），慢站不误判失效；
 *   先 HEAD，被拒（403/405/501）再试 GET
 * - 结果写回友链条目：link_status(ok/down) / last_checked / http_code / link_error
 * - 失效的可一键隐藏：走后台草稿约定（status=draft + publish_at 远未来哨兵），
 *   前台定时过滤会把它挡住，数据不删，随时可恢复显示
 */
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath((string)$_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

const LINKCHECK_TIMEOUT = 8.0;      // 单次尝试总超时（秒，含跳转）
const LINKCHECK_RETRY_TIMEOUT = 10.0; // 重试一次的超时（秒）
const LINKCHECK_MAX_REDIRECTS = 3;  // 最多跟几次跳转

/** IP 是否为公网地址（内网 / 环回 / 链路本地 / 保留 / 组播一律不是） */
function linkcheck_ip_is_public(string $ip): bool {
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        $long = ip2long($ip);
        $blocked = [
            ['0.0.0.0', 8], ['10.0.0.0', 8], ['100.64.0.0', 10], ['127.0.0.0', 8],
            ['169.254.0.0', 16], ['172.16.0.0', 12], ['192.0.0.0', 24], ['192.0.2.0', 24],
            ['192.88.99.0', 24], ['192.168.0.0', 16], ['198.18.0.0', 15],
            ['198.51.100.0', 24], ['203.0.113.0', 24], ['224.0.0.0', 4], ['240.0.0.0', 4],
        ];
        foreach ($blocked as [$net, $bits]) {
            $mask = $bits === 0 ? 0 : (0xFFFFFFFF << (32 - $bits)) & 0xFFFFFFFF;
            if (($long & $mask) === (ip2long($net) & $mask)) return false;
        }
        return true;
    }
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        $bin = inet_pton(AF_INET6, $ip);
        if ($bin === false || strlen($bin) !== 16) return false;
        $b = array_values(unpack('C16', $bin));
        // ::ffff:a.b.c.d 映射地址按里面的 IPv4 判断
        if (array_slice($b, 0, 10) === array_fill(0, 10, 0) && $b[10] === 0xFF && $b[11] === 0xFF) {
            return linkcheck_ip_is_public($b[12] . '.' . $b[13] . '.' . $b[14] . '.' . $b[15]);
        }
        if ($b === array_fill(0, 16, 0)) return false;                       // ::
        if (array_slice($b, 0, 15) === array_fill(0, 15, 0) && $b[15] === 1) return false; // ::1
        if (($b[0] & 0xFE) === 0xFC) return false;                           // fc00::/7 唯一本地
        if ($b[0] === 0xFE && ($b[1] & 0xC0) === 0x80) return false;        // fe80::/10 链路本地
        if ($b[0] === 0xFF) return false;                                    // ff00::/8 组播
        if ($b[0] === 0x20 && $b[1] === 0x01 && $b[2] === 0x0D && $b[3] === 0xB8) return false; // 文档段
        if ($b[0] === 0x01 && $b[1] === 0 && $b[2] === 0 && $b[3] === 0) return false; // 100::/64 丢弃段
        if ($b[0] === 0x20 && $b[1] === 0x01 && $b[2] === 0 && $b[3] === 0) return false; // Teredo（内嵌 IPv4）
        if ($b[0] === 0x20 && $b[1] === 0x02) return false;                  // 6to4（内嵌 IPv4）
        return true;
    }
    return false;
}

/**
 * 校验网址并解析出可直连的公网 IP 列表
 * @return array{ok:bool,error:string,scheme:string,host:string,port:int,path:string,ips:array<int,string>}
 */
function linkcheck_validate(string $url): array {
    $bad = static function (string $err): array {
        return ['ok' => false, 'error' => $err, 'scheme' => '', 'host' => '', 'port' => 0, 'path' => '/', 'ips' => []];
    };
    $url = trim($url);
    if ($url === '') return $bad('没填网址');
    if (strlen($url) > 2048 || preg_match('/[\x00-\x20\\\\]/', $url)) return $bad('网址格式不对');
    $parts = parse_url($url);
    if (!is_array($parts)) return $bad('网址格式不对');
    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    if ($scheme !== 'http' && $scheme !== 'https') return $bad('只检测 http / https 网址');
    if (isset($parts['user']) || isset($parts['pass'])) return $bad('网址里不能带账号密码');
    $host = trim((string)($parts['host'] ?? ''), '[]');
    $host = rtrim(strtolower($host), '.');
    if ($host === '' || strpos($host, '%') !== false) return $bad('网址格式不对');
    // 中文域名转 punycode 再解析 / 发请求
    if (preg_match('/[^\x00-\x7F]/', $host)) {
        if (!function_exists('idn_to_ascii')) return $bad('服务器不支持中文域名检测');
        $ascii = defined('INTL_IDNA_VARIANT_UTS46')
            ? idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46)
            : idn_to_ascii($host);
        if (!is_string($ascii) || $ascii === '') return $bad('网址格式不对');
        $host = strtolower($ascii);
    }
    $port = isset($parts['port']) ? (int)$parts['port'] : ($scheme === 'https' ? 443 : 80);
    if ($port < 1 || $port > 65535) return $bad('网址端口不对');
    $path = (string)($parts['path'] ?? '/');
    if ($path === '') $path = '/';
    if (isset($parts['query']) && $parts['query'] !== '') $path .= '?' . $parts['query'];

    $isIp = filter_var($host, FILTER_VALIDATE_IP) !== false;
    if (!$isIp) {
        // 数字变体写法（2130706433、0x7f000001、127.1）一律拒绝，防绕过内网判断
        if (preg_match('/^[0-9.]+$/', $host) || preg_match('/^0x[0-9a-f]+$/i', $host)) {
            return $bad('网址格式不对');
        }
        if ($host === 'localhost' || substr($host, -10) === '.localhost'
            || preg_match('/\.(local|internal|lan|home|corp|intranet)$/', $host)) {
            return $bad('网址指向内网地址，已拒绝检测');
        }
        if (strpos($host, '.') === false) return $bad('不是公开网址，已拒绝检测');
        if (!preg_match('/^[a-z0-9._-]+$/', $host)) return $bad('网址格式不对');
    }

    $ips = [];
    if ($isIp) {
        $ips = [$host];
    } else {
        $v4 = @gethostbynamel($host);
        if (is_array($v4)) $ips = array_merge($ips, $v4);
        if (function_exists('dns_get_record')) {
            $aaaa = @dns_get_record($host, DNS_AAAA);
            if (is_array($aaaa)) {
                foreach ($aaaa as $rec) {
                    if (!empty($rec['ipv6'])) $ips[] = (string)$rec['ipv6'];
                }
            }
        }
        $ips = array_values(array_unique($ips));
    }
    if (!$ips) return $bad('域名解析不到，站点可能已经没了');
    foreach ($ips as $ip) {
        if (!linkcheck_ip_is_public($ip)) return $bad('网址指向内网地址，已拒绝检测');
    }
    return ['ok' => true, 'error' => '', 'scheme' => $scheme, 'host' => $host,
            'port' => $port, 'path' => $path, 'ips' => $ips];
}

/**
 * 直连校验过的 IP 发一次请求，只读响应头
 * @return array{code:int,location:string,error:string}
 */
function linkcheck_request_once(array $v, string $method, float $deadline): array {
    $lastErr = '连不上对方服务器';
    foreach (array_slice($v['ips'], 0, 3) as $ip) {
        $remain = $deadline - microtime(true);
        if ($remain <= 0.05) return ['code' => 0, 'location' => '', 'error' => '连接超时（等了很久没回应）'];
        $isV6 = strpos($ip, ':') !== false;
        $remote = ($v['scheme'] === 'https' ? 'ssl' : 'tcp') . '://'
            . ($isV6 ? '[' . $ip . ']' : $ip) . ':' . $v['port'];
        $ctx = stream_context_create([
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'peer_name' => $v['host'],
                'SNI_enabled' => true,
                'disable_compression' => true,
            ],
        ]);
        $errno = 0;
        $errstr = '';
        $sock = @stream_socket_client($remote, $errno, $errstr, max(0.2, $remain), STREAM_CLIENT_CONNECT, $ctx);
        if ($sock === false) {
            $lastErr = preg_match('/ssl|crypto|certificate/i', $errstr)
                ? 'HTTPS 证书或连接有问题'
                : '连不上对方服务器';
            continue;
        }
        $remain = max(0.1, $deadline - microtime(true));
        stream_set_timeout($sock, (int)$remain, (int)(($remain - (int)$remain) * 1000000));
        $hostHeader = (strpos($v['host'], ':') !== false ? '[' . $v['host'] . ']' : $v['host'])
            . ((($v['scheme'] === 'https' && $v['port'] !== 443) || ($v['scheme'] === 'http' && $v['port'] !== 80))
                ? ':' . $v['port'] : '');
        $req = $method . ' ' . $v['path'] . " HTTP/1.1\r\n"
            . 'Host: ' . $hostHeader . "\r\n"
            . "User-Agent: DSJIE-LinkCheck/1.0\r\n"
            . "Accept: */*\r\nConnection: close\r\n\r\n";
        @fwrite($sock, $req);
        $buf = '';
        while (strlen($buf) < 16384 && strpos($buf, "\r\n\r\n") === false && !feof($sock)) {
            if (microtime(true) >= $deadline) break;
            $chunk = @fread($sock, 4096);
            if ($chunk === false || $chunk === '') {
                $meta = stream_get_meta_data($sock);
                if (!empty($meta['timed_out'])) break;
                if (feof($sock)) break;
                usleep(20000);
                continue;
            }
            $buf .= $chunk;
        }
        fclose($sock);
        if (!preg_match('#^HTTP/\d(?:\.\d)?\s+(\d{3})#', $buf, $m)) {
            return ['code' => 0, 'location' => '',
                    'error' => microtime(true) >= $deadline ? '连接超时（等了很久没回应）' : '对方没有正常回应'];
        }
        $location = '';
        if (preg_match('/^Location:\s*(.+)$/im', $buf, $lm)) $location = trim($lm[1]);
        return ['code' => (int)$m[1], 'location' => $location, 'error' => ''];
    }
    return ['code' => 0, 'location' => '', 'error' => $lastErr];
}

/** 把跳转的 Location 拼成完整网址（相对路径 / 协议相对都认） */
function linkcheck_resolve_location(array $v, string $location): string {
    $location = trim($location);
    if (preg_match('#^https?://#i', $location)) return $location;
    $origin = $v['scheme'] . '://'
        . (strpos($v['host'], ':') !== false ? '[' . $v['host'] . ']' : $v['host'])
        . ((($v['scheme'] === 'https' && $v['port'] !== 443) || ($v['scheme'] === 'http' && $v['port'] !== 80))
            ? ':' . $v['port'] : '');
    if (substr($location, 0, 2) === '//') return $v['scheme'] . ':' . $location;
    if ($location === '') return $origin . $v['path'];
    if ($location[0] === '/') return $origin . $location;
    if ($location[0] === '?') return $origin . strtok($v['path'], '?') . $location;
    $dir = substr($v['path'], 0, (int)strrpos(strtok($v['path'], '?'), '/') + 1);
    return $origin . $dir . $location;
}

/**
 * 探测一个网址
 * 判定：2xx/3xx = 正常；401/403/429 = 服务器有回应（多半是拦截检测）也算正常；
 * 404/410/其它 4xx/5xx、解析失败、连不上、超时、内网地址 = 失效。
 * @return array{status:string,code:int,error:string}
 */
function linkcheck_probe_once(string $url, float $timeout): array {
    $deadline = microtime(true) + $timeout;
    $method = 'HEAD';
    $triedGet = false;
    for ($hop = 0; $hop <= LINKCHECK_MAX_REDIRECTS; $hop++) {
        $v = linkcheck_validate($url);
        if (!$v['ok']) return ['status' => 'down', 'code' => 0, 'error' => $v['error']];
        $r = linkcheck_request_once($v, $method, $deadline);
        if ($r['code'] === 0) return ['status' => 'down', 'code' => 0, 'error' => $r['error']];
        if (in_array($r['code'], [301, 302, 303, 307, 308], true) && $r['location'] !== '') {
            if ($hop === LINKCHECK_MAX_REDIRECTS) {
                return ['status' => 'down', 'code' => $r['code'], 'error' => '跳转次数太多'];
            }
            $url = linkcheck_resolve_location($v, $r['location']);
            continue;
        }
        // 有些站点不认 HEAD 或拦截检测，换 GET 再试一次
        if ($method === 'HEAD' && !$triedGet && in_array($r['code'], [403, 405, 501], true)
            && microtime(true) < $deadline - 0.2) {
            $method = 'GET';
            $triedGet = true;
            $hop--;
            continue;
        }
        $code = $r['code'];
        if (($code >= 200 && $code < 400) || in_array($code, [401, 403, 429], true)) {
            return ['status' => 'ok', 'code' => $code,
                    'error' => in_array($code, [401, 403, 429], true) ? '服务器有回应，可能拦截了检测' : ''];
        }
        return ['status' => 'down', 'code' => $code,
                'error' => $code === 404 || $code === 410 ? '页面不存在（' . $code . '）' : '服务器返回 ' . $code];
    }
    return ['status' => 'down', 'code' => 0, 'error' => '跳转次数太多'];
}

/**
 * 探测一个网址（带重试）：超时/连不上/5xx 这类「可能只是慢或抖一下」的
 * 失败自动再试一次（更长超时），两次都失败才判失效；404 这类明确结论不重试。
 * @return array{status:string,code:int,error:string,attempts:int}
 */
function linkcheck_probe(string $url): array {
    $r = linkcheck_probe_once($url, LINKCHECK_TIMEOUT);
    $r['attempts'] = 1;
    if ($r['status'] === 'ok') return $r;
    $retryable = $r['code'] === 0 || $r['code'] >= 500;
    // 地址本身不合法/内网/解析不到：重试也不会变，不浪费时间
    if (preg_match('/没填网址|格式不对|只检测|账号密码|内网|不是公开|中文域名|端口不对|域名解析不到/', $r['error'])) {
        $retryable = false;
    }
    if (!$retryable) return $r;
    $r2 = linkcheck_probe_once($url, LINKCHECK_RETRY_TIMEOUT);
    $r2['attempts'] = 2;
    if ($r2['status'] === 'down' && $r2['error'] !== '') {
        $r2['error'] .= '（已重试一次仍失败）';
    }
    return $r2;
}

/** 把一次检测结果写回友链条目 */
function linkcheck_apply_result(array &$data, $index, array $r): void {
    $data['friends'][$index]['link_status'] = $r['status'];
    $data['friends'][$index]['last_checked'] = date('Y-m-d H:i:s');
    $data['friends'][$index]['http_code'] = $r['code'];
    $data['friends'][$index]['link_error'] = $r['error'];
}

/** 检测单条友链（后台逐条进度请求用）；条目不存在返回 null */
function linkcheck_one(array &$data, string $id): ?array {
    if (!isset($data['friends']) || !is_array($data['friends'])) return null;
    foreach ($data['friends'] as $i => $row) {
        if (!is_array($row) || (string)($row['id'] ?? '') !== $id) continue;
        $r = linkcheck_probe((string)($row['url'] ?? ''));
        linkcheck_apply_result($data, $i, $r);
        return $r + ['id' => $id, 'name' => (string)($row['name'] ?? '')];
    }
    return null;
}

/**
 * 串行检测全部友链，结果写回 $data['friends'] 对应条目
 * （无 JS 时的兜底路径；正常后台走逐条 linkcheck_one 带进度）
 * @return array{total:int,ok:int,down:int}
 */
function linkcheck_all(array &$data): array {
    $summary = ['total' => 0, 'ok' => 0, 'down' => 0];
    if (!isset($data['friends']) || !is_array($data['friends'])) return $summary;
    foreach ($data['friends'] as $i => $row) {
        if (!is_array($row)) continue;
        $summary['total']++;
        $r = linkcheck_probe((string)($row['url'] ?? ''));
        linkcheck_apply_result($data, $i, $r);
        $summary[$r['status']]++;
    }
    return $summary;
}

/** 这条友链现在是不是隐藏状态（草稿约定：status=draft 或 publish_at 哨兵） */
function linkcheck_is_hidden(array $row): bool {
    if ((string)($row['status'] ?? '') === 'draft') return true;
    $sentinel = defined('ADMIN_DRAFT_PUBLISH_AT') ? ADMIN_DRAFT_PUBLISH_AT : '2099-01-01 00:00';
    return (string)($row['publish_at'] ?? '') === $sentinel;
}

/**
 * 一键隐藏 / 恢复显示一条友链（不删数据）
 * @return string 给后台看的提示；条目不存在返回空串
 */
function linkcheck_set_hidden(array &$data, string $id, bool $hide): string {
    if (!isset($data['friends']) || !is_array($data['friends'])) return '';
    foreach ($data['friends'] as $i => $row) {
        if (!is_array($row) || (string)($row['id'] ?? '') !== $id) continue;
        $name = (string)($row['name'] ?? '这条友链');
        if ($hide) {
            if (linkcheck_is_hidden($row)) return '「' . $name . '」已经是隐藏状态了';
            $data['friends'][$i]['status'] = 'draft';
            $data['friends'][$i]['publish_at'] = defined('ADMIN_DRAFT_PUBLISH_AT')
                ? ADMIN_DRAFT_PUBLISH_AT : '2099-01-01 00:00';
            $data['friends'][$i]['hidden'] = 1;
            $data['friends'][$i]['hidden_at'] = date('Y-m-d H:i:s');
            return '已隐藏「' . $name . '」，前台不再显示（数据没删，随时可恢复）';
        }
        if (!linkcheck_is_hidden($row)) return '「' . $name . '」本来就在前台显示';
        $data['friends'][$i]['status'] = 'published';
        $data['friends'][$i]['publish_at'] = '';
        unset($data['friends'][$i]['hidden'], $data['friends'][$i]['hidden_at'],
              $data['friends'][$i]['publish_at_plan']);
        return '已恢复显示「' . $name . '」，刷新前台即可看到';
    }
    return '';
}

/** 状态徽标：正常 / 失效 / 未检测（后台列表用） */
function linkcheck_badge(array $row): string {
    $status = (string)($row['link_status'] ?? '');
    $code = (int)($row['http_code'] ?? 0);
    if ($status === 'ok') {
        return '<span class="status-badge st-live">正常' . ($code ? ' · ' . $code : '') . '</span>';
    }
    if ($status === 'down') {
        return '<span class="status-badge lc-down">失效' . ($code ? ' · ' . $code : '') . '</span>';
    }
    return '<span class="status-badge st-draft">未检测</span>';
}
