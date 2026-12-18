<?php
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath((string)$_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}
require_once __DIR__ . '/boot.php';
/** Minimal SMTP transport for guestbook notifications; supports SSL, STARTTLS and AUTH LOGIN. */
function site_smtp_write($socket, string $data): bool {
    while ($data !== '') {
        $written = @fwrite($socket, $data);
        if ($written === false || $written === 0) return false;
        $data = substr($data, $written);
    }
    return true;
}

function site_smtp_read($socket): ?array {
    $response = '';
    $code = 0;
    do {
        $line = @fgets($socket, 2048);
        if ($line === false || !preg_match('/^(\d{3})([ -])/', $line, $match)) {
            $meta = is_resource($socket) ? stream_get_meta_data($socket) : [];
            $GLOBALS['__smtp_timed_out'] = !empty($meta['timed_out']);
            return null;
        }
        $code = (int)$match[1];
        $response .= $line;
    } while ($match[2] === '-');
    $GLOBALS['__smtp_last_code'] = $code;
    $GLOBALS['__smtp_last_response'] = trim(preg_replace('/\s+/', ' ', $response) ?? '');
    return [$code, $response];
}

function site_smtp_command($socket, string $command, array $expectedCodes): bool {
    if (!site_smtp_write($socket, $command . "\r\n")) return false;
    $response = site_smtp_read($socket);
    return $response !== null && in_array($response[0], $expectedCodes, true);
}

/**
 * 最近一次发送的诊断（分类 + 人话 + 服务器原话摘要，不含账号密码）。
 * category: ok/config/connect/tls/timeout/auth/sender/recipient/rejected/protocol
 */
function site_smtp_last_error(): array {
    $d = $GLOBALS['__smtp_diag'] ?? null;
    return is_array($d) ? $d : ['category' => '', 'message' => '', 'code' => 0, 'stage' => ''];
}

function site_smtp_diag(string $category, string $message, string $stage = ''): bool {
    $GLOBALS['__smtp_diag'] = [
        'category' => $category,
        'message' => $message,
        'code' => (int)($GLOBALS['__smtp_last_code'] ?? 0),
        'stage' => $stage,
        'response' => mb_substr((string)($GLOBALS['__smtp_last_response'] ?? ''), 0, 200, 'UTF-8'),
    ];
    return false;
}

/** 按阶段 + 服务器返回码给失败分类（人话说明给站长看） */
function site_smtp_fail_at(string $stage): bool {
    $code = (int)($GLOBALS['__smtp_last_code'] ?? 0);
    if (!empty($GLOBALS['__smtp_timed_out'])) {
        return site_smtp_diag('timeout', '等服务器回应超时：对方太慢或端口被防火墙挡住，换个端口（465/587）再试。', $stage);
    }
    switch ($stage) {
        case 'auth':
            return site_smtp_diag('auth', '账号认证失败：多半是授权码填错/过期，或发信账号与授权码不配套。去邮箱服务商重新生成授权码。', $stage);
        case 'sender':
            return site_smtp_diag('sender', '发件人被拒：发件邮箱通常必须与 SMTP 登录账号一致，改成同一个再试。', $stage);
        case 'recipient':
            return site_smtp_diag('recipient', '收件人被拒：收件邮箱不存在或对方拒收，检查地址拼写。', $stage);
        case 'tls':
            return site_smtp_diag('tls', '加密连接失败：端口与加密方式不配套（465 配 SSL/TLS，587 配 STARTTLS），或服务器证书有问题。', $stage);
        case 'data':
            return site_smtp_diag('rejected', '邮件内容被服务器拒收' . ($code ? '（返回 ' . $code . '）' : '') . '：可能触发了反垃圾规则，稍后再试。', $stage);
        default:
            return site_smtp_diag('protocol', '服务器回应异常' . ($code ? '（返回 ' . $code . '）' : '（没有正常回应）') . '：检查服务器地址、端口与加密方式是否配套。', $stage);
    }
}

/**
 * 发送一封邮件。$timeoutSec 是整封的总时限（连接+各阶段合计），
 * 默认 8 秒封顶，慢 SMTP 不会把留言提交拖住几十秒。
 * 失败原因看 site_smtp_last_error()。
 */
function site_smtp_send(array $config, string $to, string $subject, string $body, string $htmlBody = '', array $attachments = [], int $timeoutSec = 8): bool {
    $GLOBALS['__smtp_diag'] = ['category' => '', 'message' => '', 'code' => 0, 'stage' => ''];
    $GLOBALS['__smtp_last_code'] = 0;
    $GLOBALS['__smtp_last_response'] = '';
    $GLOBALS['__smtp_timed_out'] = false;
    $timeoutSec = max(2, min(30, $timeoutSec));
    $deadline = microtime(true) + $timeoutSec;
    $host = trim((string)($config['smtp_host'] ?? ''));
    $port = (int)($config['smtp_port'] ?? 0);
    $secure = (string)($config['smtp_secure'] ?? 'tls');
    $username = (string)($config['smtp_username'] ?? '');
    $password = (string)($config['smtp_password'] ?? '');
    $from = trim((string)($config['mail_from'] ?? ''));
    if (!preg_match('/^[A-Za-z0-9.-]+$/', $host) || $port < 1 || $port > 65535 || !in_array($secure, ['tls', 'ssl', 'none'], true)) {
        return site_smtp_diag('config', 'SMTP 配置不完整：服务器地址、端口或加密方式填得不对。', 'config');
    }
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return site_smtp_diag('recipient', '收件邮箱格式不对。', 'config');
    }
    if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
        return site_smtp_diag('config', '发件邮箱为空或格式不对。', 'config');
    }
    // 明文连接不发送凭据（本机中继除外），防止 SMTP 授权码被窃听
    if ($secure === 'none' && $password !== ''
        && !in_array(strtolower($host), ['localhost', '127.0.0.1', '::1'], true)) {
        return site_smtp_diag('config', '加密方式选了「不加密」却填了授权码，已拒绝明文发送凭据；请改用 SSL/TLS 或 STARTTLS。', 'config');
    }

    $transport = $secure === 'ssl' ? 'ssl://' : 'tcp://';
    $context = stream_context_create(['ssl' => [
        'verify_peer' => true,
        'verify_peer_name' => true,
        'peer_name' => $host,
        'SNI_enabled' => true,
    ]]);
    $errno = 0;
    $errstr = '';
    $socket = @stream_socket_client($transport . $host . ':' . $port, $errno, $errstr, $timeoutSec, STREAM_CLIENT_CONNECT, $context);
    if (!$socket) {
        if (preg_match('/ssl|crypto|certificate/i', $errstr)) {
            return site_smtp_diag('tls', '加密连接失败：端口与加密方式不配套（465 配 SSL/TLS，587 配 STARTTLS），或服务器证书有问题。', 'connect');
        }
        if (preg_match('/timed out|timeout/i', $errstr)) {
            return site_smtp_diag('timeout', '连接超时：服务器太慢或端口被主机/防火墙封了，465 与 587 都试试。', 'connect');
        }
        return site_smtp_diag('connect', '连不上发信服务器：地址写错、域名解析不到，或端口被封。检查服务器地址与端口。', 'connect');
    }
    // 每一步的等待都不超过总时限的剩余时间
    $armTimeout = static function () use ($socket, $deadline): bool {
        $remain = $deadline - microtime(true);
        if ($remain <= 0.1) return false;
        stream_set_timeout($socket, (int)$remain, (int)(($remain - (int)$remain) * 1000000));
        return true;
    };

    try {
        if (!$armTimeout()) return site_smtp_diag('timeout', '发送超时，已放弃（不影响留言本身）。', 'greeting');
        $greeting = site_smtp_read($socket);
        if ($greeting === null || $greeting[0] !== 220) return site_smtp_fail_at('greeting');
        $clientName = preg_replace('/[^A-Za-z0-9.-]/', '', (string)(gethostname() ?: 'localhost')) ?: 'localhost';
        if (!$armTimeout() || !site_smtp_command($socket, 'EHLO ' . $clientName, [250])) return site_smtp_fail_at('ehlo');

        if ($secure === 'tls') {
            if (!$armTimeout() || !site_smtp_command($socket, 'STARTTLS', [220])) return site_smtp_fail_at('tls');
            $crypto = @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            if ($crypto !== true) return site_smtp_fail_at('tls');
            if (!$armTimeout() || !site_smtp_command($socket, 'EHLO ' . $clientName, [250])) return site_smtp_fail_at('tls');
        }

        if ($username !== '') {
            if (!$armTimeout() || !site_smtp_command($socket, 'AUTH LOGIN', [334])) return site_smtp_fail_at('auth');
            if (!$armTimeout() || !site_smtp_command($socket, base64_encode($username), [334])) return site_smtp_fail_at('auth');
            if (!$armTimeout() || !site_smtp_command($socket, base64_encode($password), [235])) return site_smtp_fail_at('auth');
        }

        if (!$armTimeout() || !site_smtp_command($socket, 'MAIL FROM:<' . $from . '>', [250])) return site_smtp_fail_at('sender');
        if (!$armTimeout() || !site_smtp_command($socket, 'RCPT TO:<' . $to . '>', [250, 251])) return site_smtp_fail_at('recipient');
        if (!$armTimeout() || !site_smtp_command($socket, 'DATA', [354])) return site_smtp_fail_at('data');

        $siteName = preg_replace('/[\r\n]+/', ' ', trim((string)($config['site_name'] ?? '网站通知')));
        $encodedName = '=?UTF-8?B?' . base64_encode($siteName) . '?=';
        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $message = 'From: ' . $encodedName . ' <' . $from . ">\r\n"
            . 'To: <' . $to . ">\r\n"
            . 'Subject: ' . $encodedSubject . "\r\n"
            . 'Date: ' . gmdate('D, d M Y H:i:s') . " +0000\r\n"
            . 'MIME-Version: 1.0' . "\r\n";
        // 正文部分（纯文本，或文本+HTML 二选一）
        if ($htmlBody !== '') {
            $alt = 'alt_' . bin2hex(random_bytes(12));
            $bodyPart = 'Content-Type: multipart/alternative; boundary="' . $alt . "\"\r\n\r\n"
                . '--' . $alt . "\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($body), 76, "\r\n") . "\r\n"
                . '--' . $alt . "\r\n"
                . "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($htmlBody), 76, "\r\n") . "\r\n"
                . '--' . $alt . "--\r\n";
        } else {
            $bodyPart = "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($body), 76, "\r\n");
        }
        // 附件（自动备份用）：multipart/mixed 包住正文 + 每个附件
        $validAttachments = [];
        foreach ($attachments as $att) {
            if (!is_array($att) || !isset($att['content']) || (string)$att['content'] === '') continue;
            if (strlen((string)$att['content']) > 15 * 1024 * 1024) continue;
            $validAttachments[] = $att;
        }
        if ($validAttachments) {
            $mix = 'mix_' . bin2hex(random_bytes(12));
            $message .= 'Content-Type: multipart/mixed; boundary="' . $mix . "\"\r\n\r\n"
                . '--' . $mix . "\r\n" . $bodyPart . "\r\n";
            foreach ($validAttachments as $att) {
                $name = preg_replace('/[^A-Za-z0-9._-]/', '_', basename((string)($att['name'] ?? 'attachment.bin')));
                $mime = preg_match('#^[a-z]+/[a-z0-9.+-]+$#i', (string)($att['mime'] ?? ''))
                    ? (string)$att['mime'] : 'application/octet-stream';
                $message .= '--' . $mix . "\r\n"
                    . 'Content-Type: ' . $mime . '; name="' . $name . "\"\r\n"
                    . "Content-Transfer-Encoding: base64\r\n"
                    . 'Content-Disposition: attachment; filename="' . $name . "\"\r\n\r\n"
                    . chunk_split(base64_encode((string)$att['content']), 76, "\r\n") . "\r\n";
            }
            $message .= '--' . $mix . "--\r\n";
        } else {
            $message .= $bodyPart;
        }
        $message = preg_replace('/^\./m', '..', $message);
        if (!$armTimeout() || !site_smtp_write($socket, $message . ".\r\n")) return site_smtp_fail_at('data');
        if (!$armTimeout()) return site_smtp_diag('timeout', '等服务器确认收下邮件时超时，邮件可能已送达也可能没有。', 'data');
        $accepted = site_smtp_read($socket);
        if ($accepted === null || $accepted[0] !== 250) return site_smtp_fail_at('data');
        $GLOBALS['__smtp_diag'] = ['category' => 'ok', 'message' => '发送成功', 'code' => 250, 'stage' => 'done', 'response' => ''];
        @site_smtp_write($socket, "QUIT\r\n");
        return true;
    } catch (\Throwable $e) {
        return site_smtp_diag('protocol', '发送过程异常：' . mb_substr($e->getMessage(), 0, 120, 'UTF-8'), 'exception');
    } finally {
        if (is_resource($socket)) fclose($socket);
    }
}