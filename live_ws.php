<?php
// CLI 守卫：守护进程只能从命令行启动，HTTP 请求直接 403，
// 防止访客占用 PHP-FPM worker 并抢占监听端口。
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}
require_once __DIR__ . '/boot.php';
/**
 * DSJIE 实时更新 WebSocket 守护进程（零依赖：原生 socket + stream_select，单进程）
 *
 * 作用：监听后台写入的两个内容文件 mtime —
 *   data/content.json  （后台「站点设置/内容管理」保存）
 *   data/identity.php  （后台身份配置保存）
 * 一有变化就向所有已连接前台广播 {"t":"reload"}，前台即时无刷新换内容。
 * 前台产生的 visits/events/online/counter 等访问统计文件【刻意不监听】，避免自激刷新。
 *
 * 启动：nohup php live_ws.php >> live_ws.log 2>&1 &
 * 停止：kill $(cat /tmp/dsjie_live_ws.pid)
 * 公网接入方式（二选一）见 修改说明-实时更新.md：nginx 反代 /live-ws，或改 WS_BIND=0.0.0.0 放行端口
 */
define('WS_BIND', getenv('DSJIE_WS_BIND') ?: '127.0.0.1');
define('WS_PORT', (int)(getenv('DSJIE_WS_PORT') ?: 8787));
define('WS_ROOT', __DIR__);
$watchFiles = [WS_ROOT . '/data/content.json', WS_ROOT . '/data/identity.php'];

$server = @stream_socket_server('tcp://' . WS_BIND . ':' . WS_PORT, $errno, $errstr);
if (!$server) { fwrite(STDERR, "[live_ws] listen failed: $errstr\n"); exit(1); }
stream_set_blocking($server, false);
@file_put_contents('/tmp/dsjie_live_ws.pid', (string)getmypid());
fwrite(STDOUT, "[live_ws] listening on " . WS_BIND . ':' . WS_PORT . "\n");

/* ---------- 帧编码：服务端→客户端，不带掩码 ---------- */
function ws_frame(string $data, int $op = 0x1): string {
    $len = strlen($data);
    $head = chr(0x80 | $op);
    if ($len < 126)            $head .= chr($len);
    elseif ($len < 65536)       $head .= chr(126) . pack('n', $len);
    else                        $head .= chr(127) . pack('NN', 0, $len);
    return $head . $data;
}
function ws_ping(): string { return chr(0x80 | 0x9) . chr(0); }

/* ---------- 握手：只认 Sec-WebSocket-Key，不校验路径（兼容 nginx 反代前缀） ---------- */
function ws_handshake(string $req) {
    // 可选 Origin 白名单：DSJIE_WS_ORIGINS=example.com,www.example.com
    $allowedOrigins = array_filter(array_map('trim', explode(',', (string)(getenv('DSJIE_WS_ORIGINS') ?: ''))));
    if ($allowedOrigins) {
        if (!preg_match('#^Origin:[ ]*(\S+)#im', $req, $om)) return false;
        $originHost = strtolower((string)parse_url(trim($om[1]), PHP_URL_HOST));
        if (!in_array($originHost, array_map('strtolower', $allowedOrigins), true)) return false;
    }
    if (!preg_match('#Sec-WebSocket-Key:[ ]*([A-Za-z0-9+/=]+)#i', $req, $m)) return false;
    $accept = base64_encode(sha1($m[1] . '258EAFA5-E914-47DA-95CA-C5AB0DC85B11', true));
    return "HTTP/1.1 101 Switching Protocols\r\nUpgrade: websocket\r\nConnection: Upgrade\r\n"
         . "Sec-WebSocket-Accept: $accept\r\n\r\n";
}

/* ---------- 初始化基线：启动瞬间的 mtime 不触发广播 ---------- */
$base = [];
foreach ($watchFiles as $f) { $base[$f] = @filemtime($f) ?: 0; }
$nextWatch = time() + 1;
$nextPing  = time() + 25;

$clients = [];   // fd => ['sock'=>resource,'buf'=>string,'hs'=>bool]
$running = true;

while ($running) {
    $read = [$server];
    foreach ($clients as $c) $read[] = $c['sock'];
    $w = null; $e = null;
    $n = @stream_select($read, $w, $e, 1);   // 1 秒节拍：既收消息又当定时器
    if ($n === false) continue;

    /* 新连接 */
    if (in_array($server, $read, true)) {
        $sock = @stream_socket_accept($server, 0);
        if ($sock) {
            if (count($clients) >= 200) { @fclose($sock); }
            else {
                stream_set_blocking($sock, false);
                $clients[(int)$sock] = ['sock' => $sock, 'buf' => '', 'hs' => false, 'at' => time()];
            }
        }
    }

    /* 已连接读取 */
    foreach ($clients as $id => &$c) {
        if (!in_array($c['sock'], $read, true)) continue;
        $chunk = @fread($c['sock'], 8192);
        if ($chunk === '' || $chunk === false) { @fclose($c['sock']); unset($clients[$id]); continue; }
        $c['buf'] .= $chunk;

        if (!$c['hs']) {
            if (strpos($c['buf'], "\r\n\r\n") === false) {
                if (strlen($c['buf']) > 16384) { @fclose($c['sock']); unset($clients[$id]); }
                continue;
            }
            $resp = ws_handshake($c['buf']);
            if ($resp === false) { @fclose($c['sock']); unset($clients[$id]); continue; }
            @fwrite($c['sock'], $resp);
            $c['hs'] = true;
            $c['buf'] = (string)substr($c['buf'], strpos($c['buf'], "\r\n\r\n") + 4);
        }

        /* 解析客户端帧：只处理 close/ping，业务方向是单向推送 */
        while (strlen($c['buf']) >= 2) {
            $b0 = ord($c['buf'][0]); $b1 = ord($c['buf'][1]);
            $op = $b0 & 0x0f; $masked = ($b1 & 0x80) !== 0;
            $len = $b1 & 0x7f; $off = 2;
            if ($len === 126) { if (strlen($c['buf']) < 4) break; $len = unpack('n', substr($c['buf'], 2, 2))[1]; $off = 4; }
            elseif ($len === 127) { if (strlen($c['buf']) < 10) break; $p = unpack('N2', substr($c['buf'], 2, 8)); $len = $p[1] * 4294967296 + $p[2]; $off = 10; }
            if (!$masked) { @fclose($c['sock']); unset($clients[$id]); break; }          // 客户端帧必须带掩码（RFC6455）
            if ($len > 1048576) { @fclose($c['sock']); unset($clients[$id]); break; }   // 防异常客户端
            $total = $off + ($masked ? 4 : 0) + $len;
            if (strlen($c['buf']) < $total) break;
            if ($op === 0x8) { @fclose($c['sock']); unset($clients[$id]); break; }
            if ($op === 0x9) @fwrite($c['sock'], ws_frame('', 0xA));                    // ping → pong
            $c['buf'] = (string)substr($c['buf'], $total);
        }
    }
    unset($c);
    if (!isset($clients)) $clients = [];

    $now = time();

    /* 握手超时：10 秒内没完成握手的连接直接断开 */
    foreach ($clients as $id => $c) {
        if (!$c['hs'] && $now - (int)($c['at'] ?? $now) > 10) {
            @fclose($c['sock']);
            unset($clients[$id]);
        }
    }

    /* mtime 监视：1 秒粒度 */
    if ($now >= $nextWatch) {
        $nextWatch = $now + 1;
        $changed = false;
        foreach ($watchFiles as $f) {
            clearstatcache(true, $f);
            $m = @filemtime($f);
            if ($m === false) continue;
            if (!isset($base[$f])) { $base[$f] = $m; continue; }      // 文件新出现：记基线
            if ($m > $base[$f]) { $base[$f] = $m; $changed = true; }
        }
        if ($changed) {
            $msg = ws_frame('{"t":"reload"}');
            foreach ($clients as $id => $c) {
                if (!$c['hs']) continue;
                if (@fwrite($c['sock'], $msg) === false) { @fclose($c['sock']); unset($clients[$id]); }
            }
            fwrite(STDOUT, '[' . date('H:i:s') . "] broadcast reload (" . count($clients) . " clients)\n");
        }
    }

    /* 25 秒心跳，穿透 nginx/NAT 空闲超时 */
    if ($now >= $nextPing) {
        $nextPing = $now + 25;
        foreach ($clients as $id => $c) {
            if (!$c['hs']) continue;
            if (@fwrite($c['sock'], ws_ping()) === false) { @fclose($c['sock']); unset($clients[$id]); }
        }
    }
}
foreach ($clients as $c) @fclose($c['sock']);
fclose($server);