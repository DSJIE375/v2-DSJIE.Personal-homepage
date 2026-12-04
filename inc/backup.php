<?php
/**
 * 数据备份与恢复
 * ------------------------------------------------------------------
 * - 纯 PHP 实现 ZIP 打包与解包，不依赖 ZipArchive（虚拟主机常年没装）
 * - 备份文件存在 data/backups/，文件名带随机串，不通过 URL 直接暴露
 * - 恢复前自动做一次「恢复前快照」，误操作还能退回去
 * - 自带保留策略：只留最近 N 份，避免把空间塞满
 */
require_once __DIR__ . '/../lib.php';

/** 备份目录 */
function backup_dir(): string {
    return dirname(DATA_FILE) . '/backups';
}

function backup_ensure_dir(): bool {
    $d = backup_dir();
    if (!is_dir($d) && !@mkdir($d, 0755, true) && !is_dir($d)) return false;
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
    foreach (glob(dirname(DATA_FILE) . '/*.json') as $f) {
        if (is_file($f)) $files[] = 'data/' . basename($f);
    }
    foreach (glob(dirname(DATA_FILE) . '/*.php') as $f) {
        $b = basename($f);
        if (in_array($b, ['visits.php', 'visits_1.php', 'counter.php', 'counter_seeded.php', 'online.php', 'spamlog.php'], true)) continue;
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
function backup_create(bool $withUploads = false, string $note = ''): array {
    if (!backup_ensure_dir()) return ['ok' => false, 'msg' => '无法创建备份目录，请检查 data/ 权限'];
    $files = backup_manifest($withUploads);
    if (!$files) return ['ok' => false, 'msg' => '没有可备份的数据文件'];
    $stamp = date('Ymd_His');
    $rand = bin2hex(random_bytes(3));
    $name = 'backup_' . $stamp . '_' . ($withUploads ? 'full' : 'data') . '_' . $rand . '.zip';
    $path = backup_dir() . '/' . $name;
    $fh = @fopen($path, 'wb');
    if (!$fh) return ['ok' => false, 'msg' => '无法写入备份文件，请检查目录权限'];
    $entries = [];
    $root = dirname(DATA_FILE) . '/..';
    foreach ($files as $rel) {
        $abs = $root . '/' . $rel;
        if (!is_file($abs)) continue;
        backup_zip_add($fh, $rel, $abs, $entries);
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
    if (!is_file($path) || filesize($path) < 100) {
        @unlink($path);
        return ['ok' => false, 'msg' => '备份写入失败'];
    }
    backup_prune();
    return ['ok' => true, 'msg' => '备份完成（' . count($entries) . ' 个文件）', 'file' => $name, 'bytes' => (int)filesize($path), 'count' => count($entries)];
}

/** 列出备份（新 → 旧） */
function backup_list(): array {
    $dir = backup_dir();
    if (!is_dir($dir)) return [];
    $out = [];
    foreach ((array)glob($dir . '/backup_*.zip') as $f) {
        if (!is_file($f)) continue;
        $name = basename($f);
        $type = strpos($name, '_full_') !== false ? '含上传文件' : '仅数据';
        $out[] = [
            'name' => $name,
            'bytes' => (int)@filesize($f),
            'time' => (int)@filemtime($f),
            'type' => $type,
        ];
    }
    usort($out, static function ($a, $b) { return $b['time'] <=> $a['time']; });
    return $out;
}

/** 校验备份文件名合法且文件存在 */
function backup_resolve(string $name): ?string {
    if (!preg_match('/^backup_[0-9]{8}_[0-9]{6}_(data|full)_[a-f0-9]{6}\.zip$/', $name)) return null;
    $path = backup_dir() . '/' . $name;
    return is_file($path) ? $path : null;
}

/** 解包读取：返回 name => 内容（字符串），只读取备份里允许的文件 */
function backup_read_zip(string $zipPath, int $maxBytes = 300 * 1024 * 1024): array {
    $out = [];
    $fh = @fopen($zipPath, 'rb');
    if (!$fh) return $out;
    $total = 0;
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
        $data = '';
        $size = (int)$p['csize'];
        while ($size > 0) {
            $chunk = fread($fh, min(262144, $size));
            if ($chunk === false || $chunk === '') break;
            $data .= $chunk;
            $size -= strlen($chunk);
            $total += strlen($chunk);
            if ($total > $maxBytes) break 2;
        }
        if ($p['method'] === 8) {
            $inf = @gzinflate($data);
            if ($inf !== false) $data = $inf;
        }
        $name = str_replace('\\', '/', $name);
        if (strpos($name, '..') !== false || strpos($name, '/') === 0) continue;
        $out[$name] = $data;
    }
    fclose($fh);
    return $out;
}

/** 备份允许恢复的文件白名单 */
function backup_restorable(string $name): bool {
    if ($name === 'README.txt') return false;
    if (preg_match('#^data/[A-Za-z0-9_.\-]+\.(json|php|txt)$#', $name)) {
        $base = basename($name);
        if (in_array($base, ['visits.php', 'visits_1.php', 'counter.php', 'counter_seeded.php', 'online.php', 'spamlog.php'], true)) return false;
        if (strpos($base, 'events_') === 0) return false;
        if (strpos($base, 'ratelimit') === 0) return false;
        return true;
    }
    if (preg_match('#^(uploads|files)/[A-Za-z0-9_./\-]+$#', $name)) return true;
    return false;
}

/**
 * 从备份恢复
 * @return array{ok:bool,msg:string,restored:array<string,int>,snapshot:string}
 */
function backup_restore(string $name): array {
    $path = backup_resolve($name);
    if ($path === null) return ['ok' => false, 'msg' => '备份文件不存在或名称不合法', 'restored' => [], 'snapshot' => ''];
    $zip = backup_read_zip($path);
    if (!$zip || !isset($zip['data/content.json'])) {
        return ['ok' => false, 'msg' => '这个备份里没有找到内容数据，无法恢复', 'restored' => [], 'snapshot' => ''];
    }
    // 恢复前快照
    $snap = backup_create(false, '恢复前自动快照');
    $root = dirname(DATA_FILE) . '/..';
    $restored = [];
    foreach ($zip as $rel => $content) {
        if (!backup_restorable($rel)) continue;
        $abs = $root . '/' . $rel;
        $dir = dirname($abs);
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        if (!is_dir($dir)) continue;
        if (@file_put_contents($abs, $content, LOCK_EX) === false) {
            @chmod($dir, strpos($rel, 'data/') === 0 ? 0770 : 0775);
            if (@file_put_contents($abs, $content, LOCK_EX) === false) continue;
        }
        @chmod($abs, strpos($rel, 'data/') === 0 ? 0640 : 0644);
        $restored[$rel] = strlen($content);
    }
    return [
        'ok' => count($restored) > 0,
        'msg' => count($restored) > 0 ? '已恢复 ' . count($restored) . ' 个文件' : '恢复失败：没有可写入的文件（检查目录权限）',
        'restored' => $restored,
        'snapshot' => (string)($snap['file'] ?? ''),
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
