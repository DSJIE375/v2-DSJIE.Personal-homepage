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
        if ($line === false || !preg_match('/^(\d{3})([ -])/', $line, $match)) return null;
        $code = (int)$match[1];
        $response .= $line;
    } while ($match[2] === '-');
    return [$code, $response];
}

function site_smtp_command($socket, string $command, array $expectedCodes): bool {
    if (!site_smtp_write($socket, $command . "\r\n")) return false;
    $response = site_smtp_read($socket);
    return $response !== null && in_array($response[0], $expectedCodes, true);
}

function site_smtp_send(array $config, string $to, string $subject, string $body, string $htmlBody = '', array $attachments = []): bool {
    $host = trim((string)($config['smtp_host'] ?? ''));
    $port = (int)($config['smtp_port'] ?? 0);
    $secure = (string)($config['smtp_secure'] ?? 'tls');
    $username = (string)($config['smtp_username'] ?? '');
    $password = (string)($config['smtp_password'] ?? '');
    $from = trim((string)($config['mail_from'] ?? ''));
    if (!preg_match('/^[A-Za-z0-9.-]+$/', $host) || $port < 1 || $port > 65535 || !in_array($secure, ['tls', 'ssl', 'none'], true)) return false;
    if (!filter_var($to, FILTER_VALIDATE_EMAIL) || !filter_var($from, FILTER_VALIDATE_EMAIL)) return false;
    // 明文连接不发送凭据（本机中继除外），防止 SMTP 授权码被窃听
    if ($secure === 'none' && $password !== ''
        && !in_array(strtolower($host), ['localhost', '127.0.0.1', '::1'], true)) {
        return false;
    }

    $transport = $secure === 'ssl' ? 'ssl://' : 'tcp://';
    $context = stream_context_create(['ssl' => [
        'verify_peer' => true,
        'verify_peer_name' => true,
        'peer_name' => $host,
        'SNI_enabled' => true,
    ]]);
    $socket = @stream_socket_client($transport . $host . ':' . $port, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $context);
    if (!$socket) return false;
    stream_set_timeout($socket, 15);

    try {
        $greeting = site_smtp_read($socket);
        if ($greeting === null || $greeting[0] !== 220) return false;
        $clientName = preg_replace('/[^A-Za-z0-9.-]/', '', (string)(gethostname() ?: 'localhost')) ?: 'localhost';
        if (!site_smtp_command($socket, 'EHLO ' . $clientName, [250])) return false;

        if ($secure === 'tls') {
            if (!site_smtp_command($socket, 'STARTTLS', [220])) return false;
            $crypto = @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            if ($crypto !== true || !site_smtp_command($socket, 'EHLO ' . $clientName, [250])) return false;
        }

        if ($username !== '') {
            if (!site_smtp_command($socket, 'AUTH LOGIN', [334])
                || !site_smtp_command($socket, base64_encode($username), [334])
                || !site_smtp_command($socket, base64_encode($password), [235])) return false;
        }

        if (!site_smtp_command($socket, 'MAIL FROM:<' . $from . '>', [250])) return false;
        if (!site_smtp_command($socket, 'RCPT TO:<' . $to . '>', [250, 251])) return false;
        if (!site_smtp_command($socket, 'DATA', [354])) return false;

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
        if (!site_smtp_write($socket, $message . ".\r\n")) return false;
        $accepted = site_smtp_read($socket);
        if ($accepted === null || $accepted[0] !== 250) return false;
        site_smtp_command($socket, 'QUIT', [221]);
        return true;
    } catch (\Throwable $e) {
        return false;
    } finally {
        if (is_resource($socket)) fclose($socket);
    }
}