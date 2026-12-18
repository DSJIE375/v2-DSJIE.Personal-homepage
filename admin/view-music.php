<?php
/**
 * 后台 · 音乐播放器（kind = music）
 * ------------------------------------------------------------------
 * 曲目与播放器设置保存在 data/music.json，音频和 LRC 文件落在 uploads/music/。
 * 支持：上传音频（可多选）/ 外部音频地址 / 曲目排序 / 启停 / 编辑 / 删除，
 * 以及默认音量、播放模式、手机端是否显示、是否记住上次播放位置等设置。
 */
require_once __DIR__ . '/../inc/music.php';

/** POST：音乐模块的全部动作；返回 null 表示不是本模块的动作 */
function admin_post_music(string $do, array &$data, string $m): ?string {
    if (strpos($do, 'music_') !== 0) return null;

    $music = music_load();
    $back = 'index.php?p=music';

    $truncNote = static function (array $pairs): string {
        $cut = [];
        foreach ($pairs as [$label, $raw, $limit]) {
            if (text_grapheme_len(trim(strip_text_tags((string)$raw))) > $limit) $cut[] = $label . '（最多 ' . $limit . ' 字）';
        }
        return $cut ? '。注意：' . implode('、', $cut) . ' 太长，已截断保存' : '';
    };

    if ($do === 'music_settings') {
        $music['settings']['enabled']       = !empty($_POST['enabled']) ? 1 : 0;
        $music['settings']['title']         = clean_text((string)($_POST['title'] ?? ''), 40);
        $music['settings']['volume']        = max(0, min(100, (int)($_POST['volume'] ?? 55)));
        $mode = (string)($_POST['mode'] ?? 'all');
        $music['settings']['mode']          = in_array($mode, ['order', 'all', 'one', 'shuffle'], true) ? $mode : 'all';
        $music['settings']['remember']      = !empty($_POST['remember']) ? 1 : 0;
        $music['settings']['show_mobile']   = !empty($_POST['show_mobile']) ? 1 : 0;
        $music['settings']['allow_download']= !empty($_POST['allow_download']) ? 1 : 0;
        $music['settings']['autoplay']      = !empty($_POST['autoplay']) ? 1 : 0;
        if ($music['settings']['title'] === '') $music['settings']['title'] = '站点音乐';
        return music_save($music) ? '播放器设置已保存' . $truncNote([['播放器标题', $_POST['title'] ?? '', 40]]) : '保存失败：data/ 目录不可写，请执行 sh fixperm.sh';
    }

    if ($do === 'music_add') {
        $title   = clean_text((string)($_POST['title'] ?? ''), 80);
        $artist  = clean_text((string)($_POST['artist'] ?? ''), 60);
        $coverRaw = trim((string)($_POST['cover'] ?? ''));
        $cover   = $coverRaw === '' ? '' : (safe_link_url($coverRaw) !== '' ? safe_link_url($coverRaw) : music_src($coverRaw));
        $url     = trim((string)($_POST['url'] ?? ''));
        $added   = 0;
        $errors  = [];

        // 1) 外部地址
        if ($url !== '') {
            if (!preg_match('#^https?://#i', $url)) {
                $errors[] = '外部地址必须以 http:// 或 https:// 开头';
            } else {
                $music['tracks'][] = music_track_normalize([
                    'title'  => $title !== '' ? $title : basename((string)parse_url($url, PHP_URL_PATH)),
                    'artist' => $artist,
                    'cover'  => $cover,
                    'file'   => $url,
                ]);
                $added++;
            }
        }

        // 2) 上传文件（支持一次多选）
        $files = $_FILES['audio'] ?? null;
        if (is_array($files) && isset($files['name'])) {
            $names = (array)$files['name'];
            $total = count($names);
            for ($i = 0; $i < $total; $i++) {
                $one = [
                    'name'     => (string)$names[$i],
                    'type'     => (string)($files['type'][$i] ?? ''),
                    'tmp_name' => (string)($files['tmp_name'][$i] ?? ''),
                    'error'    => (int)($files['error'][$i] ?? UPLOAD_ERR_NO_FILE),
                    'size'     => (int)($files['size'][$i] ?? 0),
                ];
                if ($one['error'] === UPLOAD_ERR_NO_FILE || $one['name'] === '') continue;
                $reason = '';
                $path = music_handle_upload($one, $reason);
                if ($path === null) {
                    $errors[] = $one['name'] . '：' . $reason;
                    continue;
                }
                $auto = preg_replace('/\.[A-Za-z0-9]+$/', '', (string)$one['name']);
                $music['tracks'][] = music_track_normalize([
                    'title'  => ($added === 0 && $title !== '') ? $title : $auto,
                    'artist' => $artist,
                    'cover'  => $cover,
                    'file'   => $path,
                    'size'   => $one['size'],
                ]);
                $added++;
            }
        }

        if ($added === 0 && !$errors) return '没有选择音频文件，也没有填外部地址';
        if (!music_save($music)) return '保存失败：data/ 目录不可写，请执行 sh fixperm.sh';
        $note = $truncNote([['歌名', $_POST['title'] ?? '', 80], ['歌手', $_POST['artist'] ?? '', 60]]);
        if ($errors) return '已添加 ' . $added . ' 首；有 ' . count($errors) . ' 个失败：' . implode('；', array_slice($errors, 0, 2)) . $note;
        return '已添加 ' . $added . ' 首曲目' . $note;
    }

    if ($do === 'music_update') {
        $id = (string)($_POST['id'] ?? '');
        $url = trim((string)($_POST['url'] ?? ''));
        foreach ($music['tracks'] as $i => $track) {
            if ((string)$track['id'] !== $id) continue;
            $oldFile = (string)$track['file'];
            $oldLyrics = (string)($track['lyrics'] ?? '');
            $newFile = $oldFile;
            $newLyrics = $oldLyrics;
            $newAudioUpload = '';
            $newLyricsUpload = '';

            if ($url !== '' && preg_match('#^https?://#i', $url)) $newFile = $url;

            $file = $_FILES['audio_one'] ?? null;
            if (is_array($file) && (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $reason = '';
                $path = music_handle_upload($file, $reason);
                if ($path === null) return '替换音频失败：' . $reason;
                $newAudioUpload = $path;
                $newFile = $path;
            }

            $lyricsFile = $_FILES['lyrics_file'] ?? null;
            if (is_array($lyricsFile) && (int)($lyricsFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $reason = '';
                $path = music_handle_lyrics_upload($lyricsFile, $reason);
                if ($path === null) {
                    if ($newAudioUpload !== '') music_delete_file($newAudioUpload);
                    return '上传歌词失败：' . $reason;
                }
                $newLyricsUpload = $path;
                $newLyrics = $path;
            } elseif (!empty($_POST['remove_lyrics'])) {
                $newLyrics = '';
            }

            $music['tracks'][$i]['title'] = clean_text((string)($_POST['title'] ?? ''), 80);
            $music['tracks'][$i]['artist'] = clean_text((string)($_POST['artist'] ?? ''), 60);
            $coverRaw = trim((string)($_POST['cover'] ?? ''));
            $music['tracks'][$i]['cover'] = $coverRaw === '' ? '' : (safe_link_url($coverRaw) !== '' ? safe_link_url($coverRaw) : music_src($coverRaw));
            $music['tracks'][$i]['file'] = $newFile;
            $music['tracks'][$i]['lyrics'] = $newLyrics;
            if ($newAudioUpload !== '') $music['tracks'][$i]['size'] = (int)$file['size'];
            elseif ($newFile !== $oldFile && preg_match('#^https?://#i', $newFile)) $music['tracks'][$i]['size'] = 0;
            if ((string)$music['tracks'][$i]['title'] === '') $music['tracks'][$i]['title'] = '未命名曲目';
            if (!music_save($music)) {
                if ($newAudioUpload !== '') music_delete_file($newAudioUpload);
                if ($newLyricsUpload !== '') music_delete_file($newLyricsUpload);
                return '保存失败：data/ 目录不可写';
            }
            if ($newFile !== $oldFile) music_delete_file($oldFile);
            if ($newLyrics !== $oldLyrics) music_delete_file($oldLyrics);
            return '曲目已更新' . $truncNote([['歌名', $_POST['title'] ?? '', 80], ['歌手', $_POST['artist'] ?? '', 60]]);
        }
        return '曲目不存在';
    }

    if ($do === 'music_toggle') {
        $id = (string)($_POST['id'] ?? '');
        foreach ($music['tracks'] as $i => $track) {
            if ((string)$track['id'] !== $id) continue;
            $music['tracks'][$i]['enabled'] = (int)$track['enabled'] === 1 ? 0 : 1;
            return music_save($music) ? ((int)$music['tracks'][$i]['enabled'] === 1 ? '已启用' : '已停用') : '保存失败';
        }
        return '曲目不存在';
    }

    if ($do === 'music_move') {
        $id = (string)($_POST['id'] ?? '');
        $dir = (string)($_POST['dir'] ?? 'up');
        $index = -1;
        foreach ($music['tracks'] as $i => $track) {
            if ((string)$track['id'] === $id) { $index = $i; break; }
        }
        if ($index < 0) return '曲目不存在';
        $target = $dir === 'up' ? $index - 1 : $index + 1;
        if ($target < 0 || $target >= count($music['tracks'])) return '已经是' . ($dir === 'up' ? '第一首' : '最后一首');
        $tmp = $music['tracks'][$index];
        $music['tracks'][$index] = $music['tracks'][$target];
        $music['tracks'][$target] = $tmp;
        return music_save($music) ? '顺序已调整' : '保存失败';
    }

    if ($do === 'music_delete') {
        $id = (string)($_POST['id'] ?? '');
        $keep = [];
        $removed = false;
        foreach ($music['tracks'] as $track) {
            if ((string)$track['id'] === $id) {
                music_delete_file((string)$track['file']);
                music_delete_file((string)($track['lyrics'] ?? ''));
                $removed = true;
                continue;
            }
            $keep[] = $track;
        }
        if (!$removed) return '曲目不存在';
        $music['tracks'] = $keep;
        return music_save($music) ? '已删除曲目（本站音频文件同时删除）' : '保存失败';
    }

    return null;
}

/** 后台视图 */
function view_music(): void {
    $music = music_load();
    $s = $music['settings'];
    $tracks = $music['tracks'];
    $modeLabels = ['order' => '顺序播放', 'all' => '列表循环', 'one' => '单曲循环', 'shuffle' => '随机播放'];

    echo '<style>
.mz-panel{background:var(--tint);border:1px solid var(--border);border-radius:16px;padding:16px 18px;margin-bottom:22px;}
.mz-settings-form>.mz-panel{grid-column:1/-1;}
.mz-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px;}
.mz-tip{font-size:12px;color:var(--t3);line-height:1.75;margin:10px 0 0;}
.mz-note{font-size:13px;color:var(--t1);line-height:1.75;background:var(--tint);border:1px solid var(--border);border-radius:14px;padding:12px 16px;margin-bottom:22px;}
.mz-list{display:flex;flex-direction:column;gap:10px;}
.mz-row{display:flex;gap:12px;align-items:center;padding:12px 14px;border:1px solid var(--border);border-radius:14px;background:var(--card);flex-wrap:wrap;}
.mz-row.off{opacity:.55;}
.mz-idx{flex:none;width:26px;height:26px;border-radius:8px;background:var(--tint);color:var(--t3);font:600 11.5px/26px ui-monospace,Consolas,monospace;text-align:center;}
.mz-main{flex:1;min-width:180px;}
.mz-name{font-size:13.5px;font-weight:700;color:var(--t1);overflow-wrap:anywhere;}
.mz-meta{font-size:11.5px;color:var(--t3);margin-top:3px;overflow-wrap:anywhere;}
.mz-acts{display:flex;gap:6px;align-items:center;flex-wrap:wrap;}
.mz-acts form{display:inline-flex;}
.mz-badge{font-size:10.5px;color:var(--t3);border:1px solid var(--border);border-radius:5px;padding:1px 5px;margin-left:6px;vertical-align:1px;}
.mz-edit{margin-top:8px;width:100%;}
.mz-edit summary{cursor:pointer;font-size:12px;color:var(--t3);}
.mz-edit .fbox{margin-top:12px;}
.mz-audio{width:100%;height:34px;margin-top:8px;}
@media(max-width:640px){.mz-acts .mini{padding:7px 10px;}}
</style>';

    $frontCount = count(array_filter($tracks, function ($t) { return (int)$t['enabled'] === 1; }));
    echo '<div class="panel"><div class="ptop"><h2>音乐播放器 <span class="num">' . count($tracks) . ' 首 · 前台显示 ' . $frontCount . ' 首</span></h2>'
       . '<a class="mini" href="../index.php" target="_blank" rel="noopener">前台预览 ↗</a></div>';

    /* 前台没曲目可播时把原因说在最上面，免得开关开着却找不到入口，以为坏了 */
    if ($frontCount === 0) {
        if (!$tracks) {
            $note = (int)$s['enabled'] === 1
                ? '还没有曲目，所以前台暂时不会显示播放器——开关开着也没用，这是正常的。在下面「添加曲目」上传音频或填外部地址，添加后前台才会显示播放器。'
                : '还没有曲目。在下面「添加曲目」上传音频或填外部地址，并把播放器开关打开，前台才会显示播放器。';
        } else {
            $note = '曲目都停用了，所以前台暂时不会显示播放器。在下面「曲目列表」里启用任意一首，前台就会显示播放器。';
        }
        echo '<p class="mz-note" role="status">' . e($note) . '</p>';
    }

    /* ---------- 播放器设置 ---------- */
    echo '<form method="post" class="fbox mz-settings-form"><input type="hidden" name="do" value="music_settings"><input type="hidden" name="p" value="music">'
       . '<div class="mz-panel"><div class="mz-grid">'
       . '<label class="fld"><span>播放器</span><select name="enabled">'
       . '<option value="1"' . ((int)$s['enabled'] === 1 ? ' selected' : '') . '>启用（有曲目时前台显示）</option>'
       . '<option value="0"' . ((int)$s['enabled'] === 0 ? ' selected' : '') . '>关闭</option></select></label>'
       . '<label class="fld"><span>播放器名称（列表标题）</span><input name="title" value="' . e($s['title']) . '" maxlength="40" placeholder="站点音乐"></label>'
       . '<label class="fld"><span>默认音量（0–100）</span><input name="volume" type="number" min="0" max="100" value="' . (int)$s['volume'] . '"></label>'
       . '<label class="fld"><span>默认播放模式</span><select name="mode">';
    foreach ($modeLabels as $k => $label) {
        echo '<option value="' . e($k) . '"' . ($s['mode'] === $k ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    echo '</select></label>'
       . '<label class="fld"><span>手机端</span><select name="show_mobile">'
       . '<option value="1"' . ((int)$s['show_mobile'] === 1 ? ' selected' : '') . '>显示播放器</option>'
       . '<option value="0"' . ((int)$s['show_mobile'] === 0 ? ' selected' : '') . '>不显示</option></select></label>'
       . '<label class="fld"><span>记住访客上次听到哪里</span><select name="remember">'
       . '<option value="1"' . ((int)$s['remember'] === 1 ? ' selected' : '') . '>记住（仅本机浏览器）</option>'
       . '<option value="0"' . ((int)$s['remember'] === 0 ? ' selected' : '') . '>每次从头开始</option></select></label>'
       . '<label class="fld"><span>允许访客下载音频</span><select name="allow_download">'
       . '<option value="0"' . ((int)$s['allow_download'] === 0 ? ' selected' : '') . '>不提供下载</option>'
       . '<option value="1"' . ((int)$s['allow_download'] === 1 ? ' selected' : '') . '>显示下载按钮</option></select></label>'
       . '<label class="fld"><span>访客进入站点时尝试自动播放</span><select name="autoplay">'
       . '<option value="0"' . ((int)$s['autoplay'] === 0 ? ' selected' : '') . '>不自动播放（推荐）</option>'
       . '<option value="1"' . ((int)$s['autoplay'] === 1 ? ' selected' : '') . '>尝试自动播放</option></select></label>'
       . '</div>'
       . '<p class="mz-tip">浏览器普遍禁止“有声自动播放”，选了自动播放也会先静音播放或被拦下，访客点一下才出声，这是正常现象。'
       . '默认音量只影响第一次访问，访客自己调过的音量会记在自己浏览器里。</p></div>'
       . '<div class="fbtns"><button class="btn">保存播放器设置</button></div></form>';

    /* ---------- 添加曲目 ---------- */
    echo '<h3 class="sub">添加曲目</h3>'
       . '<form method="post" enctype="multipart/form-data" class="fbox"><input type="hidden" name="do" value="music_add"><input type="hidden" name="p" value="music">'
       . '<div class="mz-grid">'
       . '<label class="fld"><span>音频文件（可多选）</span><input type="file" name="audio[]" accept="audio/*,.mp3,.m4a,.aac,.ogg,.opus,.wav,.flac" multiple></label>'
       . '<label class="fld"><span>或填外部音频地址</span><input name="url" placeholder="https://example.com/song.mp3"></label>'
       . '<label class="fld"><span>曲名（单个文件时生效，多选时用文件名）</span><input name="title" maxlength="80" placeholder="留空=音频文件名"></label>'
       . '<label class="fld"><span>歌手 / 作者</span><input name="artist" maxlength="60" placeholder="可留空"></label>'
       . '<label class="fld"><span>封面图链接（可留空）</span><input name="cover" placeholder="uploads/xxx.jpg 或 https://…"></label>'
       . '</div>'
       . '<p class="mz-tip">支持 ' . implode(' / ', music_exts()) . '，单曲最大 ' . music_max_mb() . ' MB（受服务器上传限制约束）。'
       . '曲子太大就把码率压到 128–192kbps 再传，音质够用、加载也快。</p>'
       . '<div class="fbtns"><button class="btn">上传 / 添加</button></div></form>';

    /* ---------- 曲目列表 ---------- */
    echo '<h3 class="sub">曲目列表 <span class="hint">（列表顺序就是前台播放顺序）</span></h3>';
    if (!$tracks) {
        echo ui_empty_block('还没有曲目', '添加曲目后前台才会显示播放器；现在前台不会出现播放器入口，这是正常的。用上面的表单上传音频，或填外部音频地址。', 'empty');
    } else {
        echo '<div class="mz-list">';
        foreach ($tracks as $i => $t) {
            $on = (int)$t['enabled'] === 1;
            $isRemote = (bool)preg_match('#^https?://#i', (string)$t['file']);
            echo '<div class="mz-row' . ($on ? '' : ' off') . '">'
               . '<span class="mz-idx">' . ($i + 1) . '</span>'
               . '<div class="mz-main"><div class="mz-name">' . e($t['title']) . ($on ? '' : '<span class="mz-badge">已停用</span>')
               . ($isRemote ? '<span class="mz-badge">外部</span>' : '') . '</div>'
               . '<div class="mz-meta">' . ($t['artist'] !== '' ? e($t['artist']) . ' · ' : '') . e($t['file']) . ' · ' . music_size_text((int)$t['size']) . '</div>'
               . '<audio class="mz-audio" controls preload="none" src="' . e('../' . ltrim((string)$t['file'], '/')) . '"></audio>'
               . '</div>'
               . '<div class="mz-acts">'
               . '<form method="post"><input type="hidden" name="do" value="music_move"><input type="hidden" name="p" value="music"><input type="hidden" name="id" value="' . e($t['id']) . '"><input type="hidden" name="dir" value="up"><button class="mini" title="上移"' . ($i === 0 ? ' disabled' : '') . '>↑</button></form>'
               . '<form method="post"><input type="hidden" name="do" value="music_move"><input type="hidden" name="p" value="music"><input type="hidden" name="id" value="' . e($t['id']) . '"><input type="hidden" name="dir" value="down"><button class="mini" title="下移"' . ($i === count($tracks) - 1 ? ' disabled' : '') . '>↓</button></form>'
               . '<form method="post"><input type="hidden" name="do" value="music_toggle"><input type="hidden" name="p" value="music"><input type="hidden" name="id" value="' . e($t['id']) . '"><button class="mini">' . ($on ? '停用' : '启用') . '</button></form>'
               . '<form method="post" data-confirm="删除这首？本站音频文件会一起删除。"><input type="hidden" name="do" value="music_delete"><input type="hidden" name="p" value="music"><input type="hidden" name="id" value="' . e($t['id']) . '"><button class="mini danger">删除</button></form>'
               . '</div>'
               . '<details class="mz-edit"><summary>编辑这首</summary>'
               . '<form method="post" enctype="multipart/form-data" class="fbox"><input type="hidden" name="do" value="music_update"><input type="hidden" name="p" value="music"><input type="hidden" name="id" value="' . e($t['id']) . '">'
               . '<div class="mz-grid">'
               . '<label class="fld"><span>曲名</span><input name="title" value="' . e($t['title']) . '" maxlength="80"></label>'
               . '<label class="fld"><span>歌手</span><input name="artist" value="' . e($t['artist']) . '" maxlength="60"></label>'
               . '<label class="fld"><span>封面链接</span><input name="cover" value="' . e($t['cover']) . '"></label>'
               . '<label class="fld"><span>换成外部地址（留空=不改）</span><input name="url" placeholder="https://…"></label>'
               . '<label class="fld"><span>替换音频文件</span><input type="file" name="audio_one" accept="audio/*,.mp3,.m4a,.aac,.ogg,.opus,.wav,.flac"></label>'
               . '<label class="fld"><span>LRC 歌词文件（留空=不改，最大 1 MB）</span><input type="file" name="lyrics_file" accept=".lrc,text/plain"></label>'
               . ($t['lyrics'] !== '' ? '<label class="fld"><span>当前歌词：' . e(basename((string)$t['lyrics'])) . '</span><span><input type="checkbox" name="remove_lyrics" value="1"> 移除歌词</span></label>' : '')
               . '</div><div class="fbtns"><button class="btn">保存这首</button></div></form></details>'
               . '</div>';
        }
        echo '</div>';
    }
    echo '<p class="mz-tip">前台功能：播放 / 暂停、上一首 / 下一首、进度拖动、音量、静音、播放列表、顺序 / 循环 / 单曲 / 随机、'
       . 'LRC 同步歌词、手机锁屏与耳机控制、记住进度。每首歌可在“编辑这首”里上传 LRC 文件。'
       . '快捷键：Alt + 空格 播放暂停，Alt + ← / → 切换曲目，Esc 收起列表。</p>';
    echo '</div>';
}
