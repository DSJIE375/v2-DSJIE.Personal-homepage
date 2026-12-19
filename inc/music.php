<?php
/**
 * 音乐模块 · 数据层
 * ------------------------------------------------------------------
 * 数据文件：data/music.json
 * {
 *   settings: { enabled, title, volume, mode, remember, show_mobile, allow_download, autoplay, show_cover },
 *   tracks:   [ { id, title, artist, file, cover, lyrics, enabled, size, added } ]
 * }
 * file 可以是本站相对路径（uploads/music/xxx.mp3）或站外 http(s) 音频地址。
 * 音频与站点其他上传一样落在 uploads/ 下，备份时会一起打包。
 */
require_once __DIR__ . '/../lib.php';

/** 支持的音频扩展名（上传白名单，其它一律拒绝） */
function music_exts(): array {
    return ['mp3', 'm4a', 'aac', 'ogg', 'oga', 'opus', 'wav', 'flac', 'weba'];
}

/** 单曲体积上限（MB）：取配置与服务器实际限制中较小的一个，避免写成传不上去的数字 */
function music_max_mb(): int {
    $limit = 64;
    if (defined('MAX_UPLOAD_MB')) $limit = max(8, min($limit, (int)MAX_UPLOAD_MB));
    foreach (['upload_max_filesize', 'post_max_size'] as $key) {
        $raw = trim((string)ini_get($key));
        if ($raw === '') continue;
        $unit = strtoupper(substr($raw, -1));
        $num = (float)$raw;
        if ($unit === 'G') $num *= 1024;
        elseif ($unit === 'M') $num *= 1;
        elseif ($unit === 'K') $num /= 1024;
        else $num /= 1024 * 1024;
        if ($num > 0) $limit = min($limit, (int)$num);
    }
    return max(4, $limit);
}

/** 默认设置 */
function music_defaults(): array {
    return [
        'enabled'       => 1,
        'title'         => '站点音乐',
        'volume'        => 55,
        'mode'          => 'all',      // order 顺序播放 | all 列表循环 | one 单曲循环 | shuffle 随机
        'remember'      => 1,          // 记住访客上次听到哪首、听到哪
        'show_mobile'   => 1,
        'allow_download'=> 0,
        'autoplay'      => 0,          // 仅「尽力尝试」，浏览器策略可能拦截
    ];
}

function music_file(): string {
    return dirname(DATA_FILE) . '/music.json';
}

/** 读取并归一化；文件不存在时返回空列表 + 默认设置，不报错 */
function music_load(): array {
    $data = ['settings' => music_defaults(), 'tracks' => []];
    $file = music_file();
    if (!is_file($file)) return $data;
    $raw = (string)@file_get_contents($file);
    $raw = DsjieStorage::stripPrefix($raw); // 兼容保护前缀与 BOM
    $saved = json_decode((string)$raw, true);
    if (!is_array($saved)) return $data;
    if (isset($saved['settings']) && is_array($saved['settings'])) {
        foreach (music_defaults() as $key => $def) {
            if (!array_key_exists($key, $saved['settings'])) continue;
            $value = $saved['settings'][$key];
            if (is_int($def)) $data['settings'][$key] = max(0, min(100, (int)$value));
            else $data['settings'][$key] = (string)$value;
        }
        if (!in_array($data['settings']['mode'], ['order', 'all', 'one', 'shuffle'], true)) {
            $data['settings']['mode'] = 'all';
        }
        if ($data['settings']['volume'] < 0 || $data['settings']['volume'] > 100) $data['settings']['volume'] = 55;
    }
    if (isset($saved['tracks']) && is_array($saved['tracks'])) {
        foreach ($saved['tracks'] as $row) {
            if (!is_array($row)) continue;
            $data['tracks'][] = music_track_normalize($row);
        }
    }
    return $data;
}

/** 单曲字段归一化 */
function music_track_normalize(array $row): array {
    $str = static function ($v): string {
        $s = input_scalar_str($v);
        return $s === null ? '' : trim($s);
    };
    return [
        'id'      => $str($row['id'] ?? '') !== '' ? $str($row['id']) : music_new_id(),
        'title'   => text_truncate($str($row['title'] ?? ''), 80),
        'artist'  => text_truncate($str($row['artist'] ?? ''), 60),
        'file'    => $str($row['file'] ?? ''),
        'cover'   => $str($row['cover'] ?? ''),
        'lyrics'  => $str($row['lyrics'] ?? ''),
        'enabled' => is_scalar($row['enabled'] ?? 1) && (int)($row['enabled'] ?? 1) === 0 ? 0 : 1,
        'size'    => max(0, is_scalar($row['size'] ?? 0) ? (int)$row['size'] : 0),
        'added'   => $str($row['added'] ?? '') !== '' ? $str($row['added']) : now_str(),
    ];
}

function music_new_id(): string {
    return 'm' . date('ymd') . bin2hex(random_bytes(4));
}

/** 原子写入 data/music.json（与站点其它数据文件同一套权限处理） */
function music_save(array $data): bool {
    $out = ['settings' => music_defaults(), 'tracks' => []];
    if (isset($data['settings']) && is_array($data['settings'])) {
        foreach (music_defaults() as $key => $def) {
            if (isset($data['settings'][$key])) $out['settings'][$key] = is_int($def)
                ? (int)$data['settings'][$key]
                : (string)$data['settings'][$key];
        }
    }
    if (!in_array($out['settings']['mode'], ['order', 'all', 'one', 'shuffle'], true)) $out['settings']['mode'] = 'all';
    $out['settings']['volume'] = max(0, min(100, (int)$out['settings']['volume']));
    foreach (($data['tracks'] ?? []) as $row) {
        if (!is_array($row)) continue;
        $track = music_track_normalize($row);
        if ($track['file'] === '') continue;
        $out['tracks'][] = $track;
    }
    // 走存储层原子写：music.json 已损坏时拒绝覆盖（返回 false），不把歌单清空
    $file = music_file();
    ensure_writable($file);
    try {
        return DsjieStorage::writeJson($file, $out);
    } catch (DsjieStorageException $e) {
        error_log('[dsjie] music save refused: ' . $e->getMessage());
        return false;
    }
}

/** 音频地址归一化：站外地址原样，站内相对路径去掉多余前缀 */
function music_src(string $file): string {
    $file = trim($file);
    if ($file === '') return '';
    if (preg_match('#^https?://#i', $file)) return safe_link_url($file);
    if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $file)) return ''; // javascript:/data: 等拒绝
    if (strpos($file, '..') !== false) return '';
    return ltrim(str_replace('\\', '/', $file), '/');
}

/** 给前端的公开数据：只发启用曲目，不暴露体积与内部时间字段以外的信息 */
function music_public(): array {
    $data = music_load();
    $settings = $data['settings'];
    $tracks = [];
    foreach ($data['tracks'] as $track) {
        if ((int)$track['enabled'] !== 1) continue;
        $src = music_src((string)$track['file']);
        if ($src === '') continue;
        $tracks[] = [
            'id'     => (string)$track['id'],
            'title'  => (string)$track['title'] !== '' ? (string)$track['title'] : '未命名曲目',
            'artist' => (string)$track['artist'],
            'src'    => $src,
            'cover'  => (string)$track['cover'] !== '' ? music_src((string)$track['cover']) : '',
            'lyrics' => (string)$track['lyrics'] !== '' ? music_src((string)$track['lyrics']) : '',
            'kind'   => preg_match('#^https?://#i', $src) ? 'remote' : 'local',
        ];
    }
    return [
        'enabled'  => (int)$settings['enabled'] === 1 && count($tracks) > 0,
        // 开着但没歌：前台正常不显示，装修预览里给站长一个空状态提示
        'empty'    => (int)$settings['enabled'] === 1 && count($tracks) === 0,
        'title'    => (string)$settings['title'],
        'volume'   => (int)$settings['volume'],
        'mode'     => (string)$settings['mode'],
        'remember' => (int)$settings['remember'] === 1,
        'mobile'   => (int)$settings['show_mobile'] === 1,
        'download' => (int)$settings['allow_download'] === 1,
        'autoplay' => (int)$settings['autoplay'] === 1 && empty($_GET['preview']), // 装修预览不自动播放
        'tracks'   => $tracks,
    ];
}

/** 上传一首音频：白名单 + 体积校验 + 随机文件名，避免同名覆盖 */
function music_handle_upload(array $file, ?string &$reason = null): ?string {
    $reason = '';
    $status = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($status === UPLOAD_ERR_NO_FILE) {
        $reason = '没有选择文件。';
        return null;
    }
    if ($status !== UPLOAD_ERR_OK) {
        $reason = $status === UPLOAD_ERR_INI_SIZE || $status === UPLOAD_ERR_FORM_SIZE
            ? '文件超过服务器上传限制（当前单曲上限 ' . music_max_mb() . ' MB），请压缩后重传，或填外部音频地址。'
            : '服务器没有收到完整文件，请重试。';
        return null;
    }
    $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($ext, music_exts(), true)) {
        $reason = '只支持 ' . implode(' / ', music_exts()) . ' 格式。';
        return null;
    }
    $size = (int)($file['size'] ?? 0);
    if ($size <= 0) {
        $reason = '文件是空的。';
        return null;
    }
    if ($size > music_max_mb() * 1024 * 1024) {
        $reason = '单曲超过 ' . music_max_mb() . ' MB，请压缩码率后重传。';
        return null;
    }
    return music_store_uploaded_file($file, $ext, $reason);
}

/** 上传并关联一份 LRC 歌词文件 */
function music_handle_lyrics_upload(array $file, ?string &$reason = null): ?string {
    $reason = '';
    $status = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($status === UPLOAD_ERR_NO_FILE) {
        $reason = '没有选择 LRC 文件。';
        return null;
    }
    if ($status !== UPLOAD_ERR_OK) {
        $reason = $status === UPLOAD_ERR_INI_SIZE || $status === UPLOAD_ERR_FORM_SIZE
            ? 'LRC 文件超过服务器上传限制。'
            : '服务器没有收到完整的 LRC 文件，请重试。';
        return null;
    }
    $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
    if ($ext !== 'lrc') {
        $reason = '歌词文件必须是 .lrc 格式。';
        return null;
    }
    $size = (int)($file['size'] ?? 0);
    if ($size <= 0) {
        $reason = 'LRC 文件是空的。';
        return null;
    }
    if ($size > 1024 * 1024) {
        $reason = 'LRC 文件不能超过 1 MB。';
        return null;
    }
    return music_store_uploaded_file($file, $ext, $reason);
}

/** 将已校验的上传文件存入音乐目录 */
function music_store_uploaded_file(array $file, string $ext, ?string &$reason = null): ?string {
    $dir = UPLOAD_DIR . '/music';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        $reason = '无法创建 uploads/music 目录，请检查站点目录权限。';
        return null;
    }
    if (!is_writable($dir)) {
        $reason = 'uploads/music 目录不可写，请执行 fixperm.sh 或把目录权限改回 755。';
        return null;
    }
    $name = date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (!@move_uploaded_file((string)($file['tmp_name'] ?? ''), $dir . '/' . $name)) {
        $reason = '服务器无法保存文件，请检查上传目录权限或改用外部地址。';
        return null;
    }
    @chmod($dir . '/' . $name, 0644);
    return 'uploads/music/' . $name;
}

/** 删除本站音频文件（站外地址不处理） */
function music_delete_file(string $file): void {
    $file = music_src($file);
    if ($file === '' || preg_match('#^https?://#i', $file)) return;
    if (strpos($file, 'uploads/music/') !== 0) return;
    $abs = dirname(__DIR__) . '/' . $file;
    if (is_file($abs)) @unlink($abs);
}

/** 按体积给后台显示 */
function music_size_text(int $bytes): string {
    if ($bytes <= 0) return '—';
    if ($bytes >= 1024 * 1024) return round($bytes / 1024 / 1024, 1) . ' MB';
    return max(1, (int)round($bytes / 1024)) . ' KB';
}
