<?php
/**
 * 数据备份与恢复
 * ------------------------------------------------------------------
 * - 纯 PHP 实现 ZIP 打包与解包，不依赖 ZipArchive（虚拟主机常年没装）
 * - 备份文件存在 data/backups/，文件名带随机串，不通过 URL 直接暴露
 * - 恢复前自动做一次「恢复前快照」，误操作还能退回去
 * - 自带保留策略：只留最近 N 份，避免把空间塞满
 */
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath((string)$_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}
require_once __DIR__ . '/../lib.php';

/** 备份目录 */
function backup_dir(): string {
    return dirname(DATA_FILE) . '/backups';
}

function backup_ensure_dir(): bool {
    $d = backup_dir();
    if (!is_dir($d) && !@mkdir($d, 0700, true) && !is_dir($d)) return false;
    @chmod($d, 0700);
    // 目录保护：Apache 用 .htaccess，PHP 内置服务器用 index.php 兜底
    if (!is_file($d . '/.htaccess')) {
        @file_put_contents($d . '/.htaccess', "Require all denied\nDeny from all\n");
    }
    if (!is_file($d . '/index.php')) {
        @file_put_contents($d . '/index.php', "<?php http_response_code(403); exit('Forbidden');\n");
    }
    return true;
}

/** 备份里要带上的文件（相对站点根） */
function backup_manifest(bool $withUploads = false): array {
    $files = [];
    $excludeJson = ['ratelimit.json', 'privacy_state.json', 'heatmap_cache.json', 'geo_cache.json'];
    foreach (glob(dirname(DATA_FILE) . '/*.json') as $f) {
        if (is_file($f) && !in_array(basename($f), $excludeJson, true)) $files[] = 'data/' . basename($f);
    }
    foreach (glob(dirname(DATA_FILE) . '/*.php') as $f) {
        $b = basename($f);
        if (in_array($b, ['visits.php', 'visits_1.php', 'visit_geo.php', 'visit_geo_1.php', 'counter.php', 'counter_seeded.php', 'online.php', 'spamlog.php'], true)) continue;
        if (strpos($b, 'events_') === 0) continue;
        $files[] = 'data/' . $b;
    }
    $files[] = 'data/spamwords.txt';
    $files[] = 'data/privacy.json';
    if ($withUploads) {
        foreach (['uploads', 'files'] as $dir) {
            $base = dirname(DATA_FILE) . '/../' . $dir;
            if (!is_dir($base)) continue;
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS | FilesystemIterator::CURRENT_AS_FILEINFO),
                RecursiveIteratorIterator::LEAVES_ONLY
            );
            $budget = 200 * 1024 * 1024;
            $size = 0;
            foreach ($it as $f) {
                if (!$f->isFile()) continue;
                if ($f->getFilename() === '.htaccess' || $f->getFilename() === 'index.php') continue;
                $size += $f->getSize();
                if ($size > $budget) break;
                $rel = $dir . '/' . ltrim(str_replace($base, '', $f->getPathname()), '/\\');
                $files[] = str_replace('\\', '/', $rel);
            }
        }
    }
    return array_values(array_unique(array_filter($files, static function ($rel) {
        return is_file(dirname(DATA_FILE) . '/../' . $rel);
    })));
}

/** 写入 ZIP 的单个文件（store 模式，流式，内存友好） */
function backup_zip_add($fh, string $localName, string $absPath, array &$entries): bool {
    $size = (int)@filesize($absPath);
    $crc = (int)@hexdec(hash_file('crc32b', $absPath));
    $offset = (int)@ftell($fh);
    $time = @filemtime($absPath) ?: time();
    $dt = getdate($time);
    $dosTime = (($dt['hours'] << 11) | ($dt['minutes'] << 5) | ((int)($dt['seconds'] / 2)));
    $dosDate = ((($dt['year'] - 1980) << 9) | ($dt['mon'] << 5) | $dt['mday']);
    $name = $localName;
    $nameLen = strlen($name);
    $header = pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, $dosTime, $dosDate, $crc, $size, $size, $nameLen, 0) . $name;
    if (@fwrite($fh, $header) === false) return false;
    $src = @fopen($absPath, 'rb');
    if (!$src) return false;
    while (!feof($src)) {
        $chunk = fread($src, 262144);
        if ($chunk === false) break;
        if ($chunk !== '' && @fwrite($fh, $chunk) === false) break;
    }
    fclose($src);
    $entries[] = [
        'name' => $name, 'crc' => $crc, 'size' => $size,
        'time' => $dosTime, 'date' => $dosDate, 'offset' => $offset,
    ];
    return true;
}

/** 收尾：写中央目录 + EOCD */
function backup_zip_finish($fh, array $entries): void {
    $cdStart = (int)ftell($fh);
    $cd = '';
    foreach ($entries as $e) {
        $cd .= pack('VvvvvvvVVVvvvvvVV',
            0x02014b50, 20, 20, 0, 0, $e['time'], $e['date'],
            $e['crc'], $e['size'], $e['size'],
            strlen($e['name']), 0, 0, 0, 0, 0, $e['offset']) . $e['name'];
    }
    fwrite($fh, $cd);
    $cdSize = strlen($cd);
    fwrite($fh, pack('VvvvvVVv', 0x06054b50, 0, 0, count($entries), count($entries), $cdSize, $cdStart, 0));
}

/**
 * 创建备份
 * @return array{ok:bool,msg:string,file?:string,bytes?:int,count?:int}
 */
/**
 * 备份加密（可选）：AES-256-GCM，口令经 PBKDF2-SHA256(20 万轮) 派生密钥。
 * 文件格式：魔数行 + JSON 头行（salt/nonce/tag 的 base64）+ 密文。
 * 忘记口令无法恢复，请站长离线保存；后台接线见接线说明。
 */
function backup_encrypt_bytes(string $plain, string $password): ?string {
    if (!function_exists('openssl_encrypt')) return null;
    $salt = random_bytes(16);
    $nonce = random_bytes(12);
    $key = hash_pbkdf2('sha256', $password, $salt, 200000, 32, true);
    $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);
    if ($cipher === false) return null;
    $header = json_encode([
        'v' => 1, 'kdf' => 'pbkdf2-sha256', 'iter' => 200000,
        'salt' => base64_encode($salt), 'nonce' => base64_encode($nonce),
        'tag' => base64_encode($tag),
    ]);
    return "DSJIEBK1\n" . $header . "\n" . $cipher;
}

function backup_decrypt_bytes(string $blob, string $password): ?string {
    if (!function_exists('openssl_decrypt')) return null;
    $parts = explode("\n", $blob, 3);
    if (count($parts) !== 3 || trim($parts[0]) !== 'DSJIEBK1') return null;
    $h = json_decode(trim($parts[1]), true);
    if (!is_array($h)) return null;
    $salt = base64_decode((string)($h['salt'] ?? ''), true);
    $nonce = base64_decode((string)($h['nonce'] ?? ''), true);
    $tag = base64_decode((string)($h['tag'] ?? ''), true);
    if ($salt === false || $nonce === false || $tag === false) return null;
    $key = hash_pbkdf2('sha256', $password, $salt, max(10000, (int)($h['iter'] ?? 200000)), 32, true);
    $plain = openssl_decrypt($parts[2], 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);
    return $plain === false ? null : $plain;
}

function backup_is_encrypted_name(string $name): bool {
    return substr($name, -8) === '.zip.enc';
}

function backup_create(bool $withUploads = false, string $note = '', string $password = ''): array {
    if (!backup_ensure_dir()) return ['ok' => false, 'msg' => '无法创建备份目录，请检查 data/ 权限'];
    $files = backup_manifest($withUploads);
    if (!$files) return ['ok' => false, 'msg' => '没有可备份的数据文件'];
    if ($password !== '' && strlen($password) < 10) {
        return ['ok' => false, 'msg' => '备份加密口令至少 10 位'];
    }
    $stamp = date('Ymd_His');
    $rand = bin2hex(random_bytes(16)); // 32 位十六进制，文件名不可猜测
    $encrypted = $password !== '';
    $name = 'backup_' . $stamp . '_' . ($withUploads ? 'full' : 'data') . '_' . $rand . '.zip' . ($encrypted ? '.enc' : '');
    $path = backup_dir() . '/' . $name;
    $tmpPath = $path . '.tmp-' . bin2hex(random_bytes(4));
    $fh = @fopen($tmpPath, 'wb');
    if (!$fh) return ['ok' => false, 'msg' => '无法写入备份文件，请检查目录权限'];
    $entries = [];
    $root = dirname(DATA_FILE) . '/..';
    foreach ($files as $rel) {
        $abs = $root . '/' . $rel;
        if (!is_file($abs)) continue;
        if (!backup_zip_add($fh, $rel, $abs, $entries)) {
            fclose($fh);
            @unlink($tmpPath);
            return ['ok' => false, 'msg' => '备份失败：文件 ' . $rel . ' 没能写进备份包，已中止（没有生成不完整备份）'];
        }
    }
    if (!$entries) {
        fclose($fh);
        @unlink($tmpPath);
        return ['ok' => false, 'msg' => '备份失败：没有可备份的数据文件'];
    }
    // 附一份说明
    $readme = "DSJIE 站点备份\n生成时间：" . date('Y-m-d H:i:s') . "\n类型：" . ($withUploads ? '含上传文件' : '仅数据')
        . "\n文件数：" . count($entries) . "\n备注：" . ($note !== '' ? $note : '—')
        . "\n\n恢复方式：后台 → 数据备份与恢复 → 选择本文件恢复。\n";
    $tmp = tempnam(sys_get_temp_dir(), 'bk');
    if ($tmp !== false) {
        @file_put_contents($tmp, $readme);
        backup_zip_add($fh, 'README.txt', $tmp, $entries);
        @unlink($tmp);
    }
    backup_zip_finish($fh, $entries);
    fclose($fh);
    if (!is_file($tmpPath) || filesize($tmpPath) < 100) {
        @unlink($tmpPath);
        return ['ok' => false, 'msg' => '备份写入失败'];
    }
    if ($encrypted) {
        $plain = (string)@file_get_contents($tmpPath);
        $blob = backup_encrypt_bytes($plain, $password);
        @unlink($tmpPath);
        if ($blob === null || !DsjieStorage::writeAtomic($path, $blob, 0600)) {
            return ['ok' => false, 'msg' => '备份加密失败（服务器可能未启用 OpenSSL）'];
        }
    } elseif (!@rename($tmpPath, $path)) {
        @unlink($tmpPath);
        return ['ok' => false, 'msg' => '备份写入失败'];
    }
    @chmod($path, 0600);
    backup_prune();
    return ['ok' => true, 'msg' => '备份完成（' . count($entries) . ' 个文件' . ($encrypted ? '，已加密' : '') . '）',
            'file' => $name, 'bytes' => (int)filesize($path), 'count' => count($entries), 'encrypted' => $encrypted];
}

/** 列出备份（新 → 旧） */
function backup_list(): array {
    $dir = backup_dir();
    if (!is_dir($dir)) return [];
    $out = [];
    foreach ((array)glob($dir . '/backup_*.zip*') as $f) {
        if (!is_file($f)) continue;
        $name = basename($f);
        if (!preg_match('/^backup_[0-9]{8}_[0-9]{6}_(data|full)_([a-f0-9]{6}|[a-f0-9]{32})\.zip(\.enc)?$/', $name)) continue;
        $type = strpos($name, '_full_') !== false ? '含上传文件' : '仅数据';
        $out[] = [
            'name' => $name,
            'bytes' => (int)@filesize($f),
            'time' => (int)@filemtime($f),
            'type' => $type,
            'encrypted' => backup_is_encrypted_name($name),
        ];
    }
    usort($out, static function ($a, $b) { return $b['time'] <=> $a['time']; });
    return $out;
}

/** 校验备份文件名合法且文件存在 */
function backup_resolve(string $name): ?string {
    if (!preg_match('/^backup_[0-9]{8}_[0-9]{6}_(data|full)_([a-f0-9]{6}|[a-f0-9]{32})\.zip(\.enc)?$/', $name)) return null;
    $path = backup_dir() . '/' . $name;
    return is_file($path) ? $path : null;
}

/** 解包读取：返回 name => 内容；展开后大小/条目数都有上限，防 zip 炸弹 */
function backup_read_zip(string $zipPath, int $maxBytes = 300 * 1024 * 1024): array {
    $out = [];
    $fh = @fopen($zipPath, 'rb');
    if (!$fh) return $out;
    $totalExpanded = 0;
    $entries = 0;
    while (!feof($fh)) {
        $sig = fread($fh, 4);
        if ($sig === false || strlen($sig) < 4) break;
        if ($sig !== "PK\x03\x04") {
            break;   // 到中央目录了
        }
        $h = fread($fh, 26);
        if ($h === false || strlen($h) < 26) break;
        $p = unpack('vver/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vsize/vnameLen/vextraLen', $h);
        $name = '';
        if ($p['nameLen'] > 0) $name = (string)fread($fh, $p['nameLen']);
        if ($p['extraLen'] > 0) fread($fh, $p['extraLen']);
        if (++$entries > 5000) break;
        $declared = (int)$p['size'];
        $size = (int)$p['csize'];
        if ($declared > 100 * 1024 * 1024 || $totalExpanded + $declared > $maxBytes) {
            fclose($fh);
            return [];
        }
        $data = '';
        while ($size > 0) {
            $chunk = fread($fh, min(262144, $size));
            if ($chunk === false || $chunk === '') break;
            $data .= $chunk;
            $size -= strlen($chunk);
            if (strlen($data) > $maxBytes) { fclose($fh); return []; }
        }
        if ($p['method'] === 8) {
            $inf = @gzinflate($data, $declared > 0 ? $declared + 1 : $maxBytes);
            if ($inf === false) continue;
            $data = $inf;
        } elseif ($p['method'] !== 0) {
            continue; // 不支持的压缩方式直接跳过
        }
        if (strlen($data) > 100 * 1024 * 1024) { fclose($fh); return []; }
        $totalExpanded += strlen($data);
        if ($totalExpanded > $maxBytes) { fclose($fh); return []; }
        if ((int)$p['crc'] !== 0 && (int)hexdec(hash('crc32b', $data)) !== (int)$p['crc']) continue;
        $name = str_replace('\\', '/', $name);
        if (strpos($name, '..') !== false || strpos($name, '/') === 0) continue;
        $out[$name] = $data;
    }
    fclose($fh);
    return $out;
}

/** 从内存中的 zip 字节读取（加密备份解密后用） */
function backup_read_zip_bytes(string $bytes): array {
    $tmp = tempnam(sys_get_temp_dir(), 'bkz');
    if ($tmp === false) return [];
    @file_put_contents($tmp, $bytes);
    $out = backup_read_zip($tmp);
    @unlink($tmp);
    return $out;
}

/** 备份允许恢复的文件白名单（已知数据文件 + 上传区安全扩展名） */
function backup_restorable(string $name): bool {
    if ($name === 'README.txt') return false;
    $knownData = [
        'content.json', 'admin.json', 'identity.php', 'music.json', 'trash.json',
        'likes.json', 'like_votes.json', 'friend_apps.json', 'i18n.json',
        'privacy.json', 'upgrade_state.json', 'update_meta.json', 'spamwords.txt',
        'features.json', 'versions.json', 'autobackup_state.json',
    ];
    if (preg_match('#^data/([A-Za-z0-9_.\-]+)$#', $name, $m)) {
        return in_array($m[1], $knownData, true);
    }
    if (preg_match('#^(uploads|files)/([A-Za-z0-9_./\-]+)$#', $name, $m)) {
        $base = basename($name);
        if ($base === '' || $base[0] === '.' || in_array($base, ['index.php', '.htaccess'], true)) return false;
        $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
        $allow = ['jpg','jpeg','png','gif','webp','pdf','txt','md','csv','json','mp4','mp3',
                  'zip','rar','7z','apk','exe','msi','dmg','ipa','appx','aab',
                  'doc','docx','xls','xlsx','ppt','pptx','odt','ods','odp','epub'];
        // svg/html/php 等可脚本类型不从备份恢复，防止不可信备份植入同源脚本
        return in_array($ext, $allow, true);
    }
    return false;
}

/**
 * 从备份恢复
 * @return array{ok:bool,msg:string,restored:array<string,int>,snapshot:string}
 */
function backup_restore(string $name, string $password = ''): array {
    $fail = static function (string $msg): array {
        return ['ok' => false, 'msg' => $msg, 'restored' => [], 'failed' => [], 'snapshot' => ''];
    };
    $path = backup_resolve($name);
    if ($path === null) return $fail('备份文件不存在或名称不合法');
    if (backup_is_encrypted_name($name)) {
        if ($password === '') return $fail('这是加密备份，请填写备份口令后再恢复');
        $plain = backup_decrypt_bytes((string)@file_get_contents($path), $password);
        if ($plain === null) return $fail('备份口令不正确或文件已损坏');
        $zip = backup_read_zip_bytes($plain);
    } else {
        $zip = backup_read_zip($path);
    }
    if (!$zip || !isset($zip['data/content.json'])) {
        return $fail('这个备份里没有找到内容数据，无法恢复');
    }
    // 恢复前先校验关键文件可解析，避免把站点恢复成打不开的状态
    $contentJson = trim(DsjieStorage::stripPrefix((string)$zip['data/content.json']));
    $contentData = json_decode($contentJson, true);
    if (!is_array($contentData)) {
        return $fail('备份中的 content.json 已损坏，已中止恢复');
    }
    // 空备份拒绝：内容为空壳（没站点名、各类内容全空）恢复只会把站点清成空站
    $hasContent = trim((string)($contentData['site']['name'] ?? '')) !== ''
        || trim((string)($contentData['about']['intro'] ?? '')) !== '';
    if (!$hasContent) {
        foreach (['works', 'essays', 'gallery', 'downloads', 'messages', 'updates', 'friends'] as $k) {
            if (!empty($contentData[$k]) && is_array($contentData[$k])) { $hasContent = true; break; }
        }
    }
    if (!$hasContent) {
        return $fail('这份备份的内容是空的（没有站点信息和任何内容），已拒绝恢复，以免把站点清成空站');
    }
    if (isset($zip['data/admin.json'])) {
        $adminJson = trim(DsjieStorage::stripPrefix((string)$zip['data/admin.json']));
        if (!is_array(json_decode($adminJson, true))) {
            return $fail('备份中的 admin.json 已损坏，已中止恢复');
        }
    }
    if (isset($zip['data/identity.php'])
        && strpos(ltrim((string)$zip['data/identity.php']), '<?php') !== 0) {
        return $fail('备份中的 identity.php 格式异常，已中止恢复');
    }
    // 其余数据 JSON 先逐个校验：损坏的列入失败名单跳过，不写坏文件进站点
    $invalid = [];
    foreach ($zip as $rel => $content) {
        if (!backup_restorable($rel)) continue;
        if (preg_match('#^data/[A-Za-z0-9_.\-]+\.json$#', $rel)) {
            $j = trim(DsjieStorage::stripPrefix((string)$content));
            if (!is_array(json_decode($j, true))) $invalid[$rel] = true;
        }
    }
    // 恢复前快照：快照做不出来就中止，没有退路不冒险覆盖
    $snap = backup_create(false, '恢复前自动快照');
    if (empty($snap['ok'])) {
        return $fail('恢复前快照没能生成（' . (string)($snap['msg'] ?? '未知原因') . '），已中止恢复，当前数据没有被改动');
    }
    $root = dirname(DATA_FILE) . '/..';
    // 写入顺序：上传文件 → 辅助数据 → 账号/身份 → 主内容最后，
    // 中途失败时站点仍是旧内容，不会出现新旧混杂的半恢复状态（失败会逐个列明）。
    $order = static function (string $rel): int {
        if ($rel === 'data/content.json') return 3;
        if ($rel === 'data/admin.json' || $rel === 'data/identity.php') return 2;
        if (strpos($rel, 'data/') === 0) return 1;
        return 0;
    };
    $rels = array_keys($zip);
    usort($rels, static function ($a, $b) use ($order) { return $order($a) <=> $order($b); });
    $restored = [];
    $failed = [];
    foreach ($rels as $rel) {
        if (!backup_restorable($rel)) continue;
        if (isset($invalid[$rel])) { $failed[] = $rel . '（备份内已损坏，未写入）'; continue; }
        $content = $zip[$rel];
        $abs = $root . '/' . $rel;
        $mode = strpos($rel, 'data/') === 0 ? 0640 : 0644;
        if ($rel === 'data/identity.php') $mode = 0600;
        // 逐文件加锁 + 原子写；恢复是明确替换，允许覆盖已损坏的现文件（force）
        try {
            $okWrite = DsjieStorage::withLock($abs, static function () use ($abs, $content, $mode) {
                return DsjieStorage::writeAtomic($abs, $content, $mode, true);
            });
        } catch (Throwable $e) {
            $okWrite = false;
        }
        if (!$okWrite) { $failed[] = $rel; continue; }
        $restored[$rel] = strlen($content);
    }
    $snapshotName = (string)($snap['file'] ?? '');
    if ($failed) {
        $shown = array_slice($failed, 0, 10);
        $msg = '恢复部分完成：已恢复 ' . count($restored) . ' 个文件，以下 ' . count($failed)
            . ' 个没恢复成功：' . implode('、', $shown)
            . (count($failed) > 10 ? ' 等' : '')
            . '。当前数据已部分更新；如需退回，用恢复前快照 ' . $snapshotName . ' 再恢复一次。';
        return ['ok' => false, 'msg' => $msg, 'restored' => $restored,
                'failed' => $failed, 'snapshot' => $snapshotName];
    }
    return [
        'ok' => count($restored) > 0,
        'msg' => count($restored) > 0 ? '已恢复 ' . count($restored) . ' 个文件' : '恢复失败：没有可写入的文件（检查目录权限）',
        'restored' => $restored,
        'failed' => [],
        'snapshot' => $snapshotName,
    ];
}

/** 删除备份 */
function backup_delete(string $name): bool {
    $path = backup_resolve($name);
    if ($path === null) return false;
    return @unlink($path);
}

/** 保留策略：默认留最近 10 份 */
function backup_prune(int $keep = 10): int {
    $list = backup_list();
    $removed = 0;
    foreach ($list as $i => $b) {
        if ($i < $keep) continue;
        if (@unlink(backup_dir() . '/' . $b['name'])) $removed++;
    }
    return $removed;
}

/** 备份目录占用 */
function backup_usage(): array {
    $list = backup_list();
    $bytes = 0;
    foreach ($list as $b) $bytes += (int)$b['bytes'];
    return ['count' => count($list), 'bytes' => $bytes];
}

/** 字节格式化 */
function backup_human(int $b): string {
    if ($b >= 1048576) return round($b / 1048576, 2) . ' MB';
    if ($b >= 1024) return round($b / 1024, 1) . ' KB';
    return $b . ' B';
}
