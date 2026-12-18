<?php
/**
 * 相册 EXIF（纯 PHP 解析，不依赖 exif 扩展）
 * ------------------------------------------------------------------
 * 只读展示用的拍摄信息：拍摄时间 / 相机 / 镜头 / 焦距 / 光圈 / 快门 / ISO。
 * 永不解析 GPS IFD，位置信息不进站、不展示。
 *
 * 为什么要存档：上传流程会先剥掉图片元数据再压缩（lib.php handle_upload），
 * 原图里的 EXIF 上传后就没了。所以上传时先提取、存到 data/exif/<hash>.json，
 * 前台展示时按图片路径读存档；老图片（FTP 手传等、文件里还有 EXIF 的）
 * 展示时现读并补存档，之后走缓存。外链图片不读。
 */
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath((string)$_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

/** EXIF 存档目录（data/ 下，与 thumbs 同级，整站备份自动带上） */
function exif_store_dir(): string {
    $base = defined('DATA_FILE') ? dirname(DATA_FILE) : __DIR__ . '/../data';
    return rtrim($base, '/') . '/exif';
}

/** 归一化站内图片相对路径；外链/穿越/非图片返回空串 */
function exif_norm_rel(string $src): string {
    $src = trim($src);
    if ($src === '' || strpos($src, '..') !== false || strpos($src, '://') !== false) return '';
    if (preg_match('#^(data:|//)#i', $src)) return '';
    $src = ltrim((string)preg_replace('#^\./#', '', $src), '/');
    if (!preg_match('#^[A-Za-z0-9_\-./]+\.(jpe?g|webp)$#i', $src)) return '';
    return $src;
}

function exif_store_path(string $rel): string {
    return exif_store_dir() . '/' . sha1($rel) . '.json';
}

/** 写存档（带 exit 前缀防直读，与 visits/counter 同一约定） */
function exif_store_write(string $rel, array $info, int $mtime, int $size): void {
    $dir = exif_store_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) return;
    $json = json_encode(['rel' => $rel, 'mtime' => $mtime, 'size' => $size, 'info' => $info],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) return;
    $path = exif_store_path($rel);
    $tmp = $path . '.tmp' . bin2hex(random_bytes(3));
    if (@file_put_contents($tmp, '<?php exit;//' . $json, LOCK_EX) === false) return;
    @chmod($tmp, 0640);
    if (!@rename($tmp, $path)) @unlink($tmp);
}

/** 读存档；文件 mtime/size 对不上视为失效返回 null */
function exif_store_read(string $rel, int $mtime, int $size): ?array {
    $path = exif_store_path($rel);
    if (!is_file($path)) return null;
    $raw = preg_replace('/^<\?php exit;\/\//', '', (string)@file_get_contents($path));
    $j = json_decode((string)$raw, true);
    if (!is_array($j) || !isset($j['info']) || !is_array($j['info'])) return null;
    // 上传存档时记的是剥元数据前的 mtime/size，展示时文件已变样，不能拿来比对；
    // 只有「展示时现读」补的存档（src=live）才校验，文件被换掉就重读。
    if (($j['src'] ?? '') === 'live'
        && ((int)($j['mtime'] ?? 0) !== $mtime || (int)($j['size'] ?? 0) !== $size)) {
        return null;
    }
    return $j['info'];
}

/**
 * 上传时调用（剥元数据之前）：提取 EXIF 存档。
 * $absFile 绝对路径，$rel 站内相对路径（如 uploads/2026....jpg）。
 */
function exif_remember_upload(string $absFile, string $rel): void {
    $rel = exif_norm_rel($rel);
    if ($rel === '' || !is_file($absFile)) return;
    $info = exif_extract_file($absFile);
    exif_store_write($rel, $info, (int)@filemtime($absFile), (int)@filesize($absFile));
}

/**
 * 前台展示用：返回格式化好的一行拍摄信息，无 EXIF 返回空串。
 * 先读存档；没有存档就现读文件（老图片）并补存档（含「无 EXIF」标记，避免反复解析）。
 */
function exif_line_for_image(string $src): string {
    $rel = exif_norm_rel($src);
    if ($rel === '') return '';
    $abs = dirname(__DIR__) . '/' . $rel;
    $mtime = is_file($abs) ? (int)@filemtime($abs) : 0;
    $size = is_file($abs) ? (int)@filesize($abs) : 0;
    $info = exif_store_read($rel, $mtime, $size);
    if ($info === null) {
        if (!is_file($abs)) return '';
        $info = exif_extract_file($abs);
        $dir = exif_store_dir();
        if (is_dir($dir) || @mkdir($dir, 0755, true)) {
            $json = json_encode(['rel' => $rel, 'mtime' => $mtime, 'size' => $size,
                'src' => 'live', 'info' => $info], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($json !== false) {
                $path = exif_store_path($rel);
                $tmp = $path . '.tmp' . bin2hex(random_bytes(3));
                if (@file_put_contents($tmp, '<?php exit;//' . $json, LOCK_EX) !== false) {
                    @chmod($tmp, 0640);
                    if (!@rename($tmp, $path)) @unlink($tmp);
                }
            }
        }
    }
    return exif_format_line($info);
}

/** 把结构化 EXIF 拼成一行小字：时间 · 相机 · 镜头 · 焦距 · 光圈 · 快门 · ISO */
function exif_format_line(array $info): string {
    $parts = [];
    if (!empty($info['taken'])) $parts[] = (string)$info['taken'];
    $cam = trim((string)($info['make'] ?? '') . ' ' . (string)($info['model'] ?? ''));
    // 品牌已含在型号里（如 "Canon Canon EOS R6"）就别重复
    $make = trim((string)($info['make'] ?? ''));
    $model = trim((string)($info['model'] ?? ''));
    if ($make !== '' && $model !== '' && stripos($model, $make) === 0) $cam = $model;
    if ($cam !== '') $parts[] = $cam;
    if (!empty($info['lens'])) $parts[] = (string)$info['lens'];
    if (!empty($info['focal'])) $parts[] = (string)$info['focal'];
    if (!empty($info['fnumber'])) $parts[] = (string)$info['fnumber'];
    if (!empty($info['exposure'])) $parts[] = (string)$info['exposure'];
    if (!empty($info['iso'])) $parts[] = 'ISO ' . (int)$info['iso'];
    return implode(' · ', $parts);
}

/* ------------------------------------------------------------------ */
/* 纯 PHP TIFF/EXIF 解析（JPEG APP1 / WebP EXIF chunk 共用 TIFF 段）   */
/* ------------------------------------------------------------------ */

/** 从文件提取 EXIF 结构化信息；读不到返回 []。只读文件头 256KB，够装 APP1。 */
function exif_extract_file(string $absFile): array {
    $fh = @fopen($absFile, 'rb');
    if (!$fh) return [];
    $head = (string)@fread($fh, 262144);
    fclose($fh);
    if (strlen($head) < 16) return [];
    $tiff = null;
    if (substr($head, 0, 2) === "\xFF\xD8") {
        $tiff = exif_jpeg_tiff($head);
    } elseif (substr($head, 0, 4) === 'RIFF' && substr($head, 8, 4) === 'WEBP') {
        $tiff = exif_webp_tiff($head);
    }
    if ($tiff === null || strlen($tiff) < 8) return [];
    return exif_parse_tiff($tiff);
}

/** JPEG：扫 APP1 段找 "Exif\0\0" */
function exif_jpeg_tiff(string $buf): ?string {
    $len = strlen($buf);
    $pos = 2;
    while ($pos + 4 <= $len) {
        if ($buf[$pos] !== "\xFF") return null;
        $marker = ord($buf[$pos + 1]);
        if ($marker === 0xDA || $marker === 0xD9) return null; // SOS/EOI，后面没元数据了
        $segLen = (ord($buf[$pos + 2]) << 8) | ord($buf[$pos + 3]);
        if ($segLen < 2) return null;
        if ($marker === 0xE1 && $pos + 4 + 6 <= $len
            && substr($buf, $pos + 4, 6) === "Exif\0\0") {
            return substr($buf, $pos + 10, $segLen - 8);
        }
        $pos += 2 + $segLen;
    }
    return null;
}

/** WebP：扫 RIFF chunk 找 EXIF */
function exif_webp_tiff(string $buf): ?string {
    $len = strlen($buf);
    $pos = 12;
    while ($pos + 8 <= $len) {
        $id = substr($buf, $pos, 4);
        $size = ord($buf[$pos + 4]) | (ord($buf[$pos + 5]) << 8)
            | (ord($buf[$pos + 6]) << 16) | (ord($buf[$pos + 7]) << 24);
        if ($id === 'EXIF') {
            return substr($buf, $pos + 8, min($size, $len - $pos - 8));
        }
        if ($size < 0) return null;
        $pos += 8 + $size + ($size % 2);
    }
    return null;
}

/** TIFF 解析：IFD0 + Exif 子 IFD；不碰 GPS IFD（0x8825 直接忽略） */
function exif_parse_tiff(string $t): array {
    $len = strlen($t);
    $order = substr($t, 0, 2);
    if ($order === 'II') $le = true;
    elseif ($order === 'MM') $le = false;
    else return [];

    $u16 = static function (int $o) use ($t, $le, $len): ?int {
        if ($o < 0 || $o + 2 > $len) return null;
        return $le ? (ord($t[$o]) | (ord($t[$o + 1]) << 8))
                   : ((ord($t[$o]) << 8) | ord($t[$o + 1]));
    };
    $u32 = static function (int $o) use ($t, $le, $len): ?int {
        if ($o < 0 || $o + 4 > $len) return null;
        return $le
            ? (ord($t[$o]) | (ord($t[$o + 1]) << 8) | (ord($t[$o + 2]) << 16) | (ord($t[$o + 3]) << 24))
            : ((ord($t[$o]) << 24) | (ord($t[$o + 1]) << 16) | (ord($t[$o + 2]) << 8) | ord($t[$o + 3]));
    };
    if ($u16(2) !== 42) return [];
    $ifd0 = $u32(4);
    if ($ifd0 === null) return [];

    $typeSize = [1 => 1, 2 => 1, 3 => 2, 4 => 4, 5 => 8, 7 => 1, 9 => 4, 10 => 8];
    // 读一个 IFD，返回 tag => 原始值（ASCII 字符串 / 数值 / 有理数 float / 子IFD偏移）
    $readIfd = static function (int $off) use ($t, $len, $u16, $u32, $typeSize, $le): array {
        $out = [];
        $count = $u16($off);
        if ($count === null || $count > 512) return $out;
        for ($i = 0; $i < $count; $i++) {
            $e = $off + 2 + $i * 12;
            if ($e + 12 > $len) break;
            $tag = $u16($e);
            $type = $u16($e + 2);
            $num = $u32($e + 4);
            if ($tag === null || $type === null || $num === null || !isset($typeSize[$type])) continue;
            $bytes = $num * $typeSize[$type];
            if ($bytes < 0 || $bytes > 1048576) continue;
            $valOff = $bytes <= 4 ? $e + 8 : $u32($e + 8);
            if ($valOff === null || $valOff < 0 || $valOff + $bytes > $len) continue;
            $raw = substr($t, $valOff, $bytes);
            if ($type === 2) {           // ASCII
                $out[$tag] = trim(str_replace("\0", '', $raw));
            } elseif ($type === 3 && $num >= 1) {  // SHORT
                $out[$tag] = $le ? (ord($raw[0]) | (ord($raw[1]) << 8))
                                 : ((ord($raw[0]) << 8) | ord($raw[1]));
            } elseif (($type === 4 || $type === 9) && $num >= 1) { // LONG / SLONG
                $v = $u32($valOff);
                if ($v !== null) $out[$tag] = $v;
            } elseif (($type === 5 || $type === 10) && $num >= 1) { // RATIONAL / SRATIONAL
                $n = $u32($valOff);
                $d = $u32($valOff + 4);
                if ($n !== null && $d !== null && $d !== 0) $out[$tag] = $n / $d;
            }
        }
        return $out;
    };

    $ifd = $readIfd($ifd0);
    $ex = [];
    if (isset($ifd[0x8769]) && is_int($ifd[0x8769])) {
        $ex = $readIfd($ifd[0x8769]);
    }

    $info = [];
    $clean = static function ($v, int $max = 60): string {
        $s = trim(preg_replace('/\s+/', ' ', (string)$v));
        return mb_substr($s, 0, $max, 'UTF-8');
    };
    if (!empty($ifd[0x010F])) $info['make'] = $clean($ifd[0x010F], 30);
    if (!empty($ifd[0x0110])) $info['model'] = $clean($ifd[0x0110], 40);
    if (!empty($ex[0xA434])) $info['lens'] = $clean($ex[0xA434], 40);

    $taken = (string)($ex[0x9003] ?? ($ex[0x9004] ?? ($ifd[0x0132] ?? '')));
    if (preg_match('/^(\d{4}):(\d{2}):(\d{2})[ ](\d{2}):(\d{2})/', trim($taken), $m)
        && (int)$m[1] > 1990) {
        $info['taken'] = $m[1] . '-' . $m[2] . '-' . $m[3] . ' ' . $m[4] . ':' . $m[5];
    }
    if (isset($ex[0x829D]) && is_numeric($ex[0x829D]) && $ex[0x829D] > 0) {
        $f = (float)$ex[0x829D];
        $info['fnumber'] = 'f/' . rtrim(rtrim(number_format($f, 1, '.', ''), '0'), '.');
    }
    if (isset($ex[0x829A]) && is_numeric($ex[0x829A]) && $ex[0x829A] > 0) {
        $s = (float)$ex[0x829A];
        $info['exposure'] = $s >= 1
            ? rtrim(rtrim(number_format($s, 1, '.', ''), '0'), '.') . 's'
            : '1/' . (int)round(1 / $s) . 's';
    }
    $iso = $ex[0x8827] ?? ($ex[0x8833] ?? null);
    if (is_numeric($iso) && (int)$iso > 0) $info['iso'] = (int)$iso;
    $focal = $ex[0xA405] ?? ($ex[0x920A] ?? null); // 优先 35mm 等效焦距
    if (is_numeric($focal) && $focal > 0) {
        $info['focal'] = (int)round((float)$focal) . 'mm';
    }
    return $info;
}
