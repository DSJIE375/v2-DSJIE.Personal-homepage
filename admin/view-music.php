<?php
/**
 * 后台 · 音乐播放器（kind = music）
 * ------------------------------------------------------------------
 * 曲目与播放器设置保存在 data/music.json，音频和 LRC 文件落在 uploads/music/。
 * 支持：添加时一次一首（音频或外部地址 + 可选歌词/封面同表提交）/ 排序 / 启停 / 编辑补传 / 删除，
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

    // 是否真的选了文件（没选 = 可选项空着，正常）
    $hasFile = static function (string $key): bool {
        $f = $_FILES[$key] ?? null;
        return is_array($f) && !is_array($f['name'] ?? null)
            && (int)($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
            && (string)($f['name'] ?? '') !== '';
    };
    // 回滚本次刚传上去的文件（整单失败时不留孤儿文件）
    $rollback = static function (array $paths): void {
        foreach ($paths as $path) {
            $path = (string)$path;
            if ($path === '') continue;
            if (strpos($path, 'uploads/music/') === 0) { music_delete_file($path); continue; }
            if (preg_match('#^uploads/[^/]+$#', $path)) {
                $abs = dirname(__DIR__) . '/' . $path;
                if (is_file($abs)) @unlink($abs);
            }
        }
    };
    // 封面：上传图片优先，其次链接/站内路径；都没填 = 空。失败返回 null 并给原因
    $resolveCover = static function (?string &$uploaded, ?string &$error) use ($hasFile): ?string {
        $uploaded = '';
        $error = '';
        if ($hasFile('cover_file')) {
            $file = $_FILES['cover_file'];
            $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'], true)) {
                $error = '封面只能传图片（jpg / png / gif / webp / svg）。';
                return null;
            }
            $reason = '';
            $path = handle_upload($file, 'uploads', $reason);
            if ($path === null) {
                $error = '上传封面失败：' . $reason;
                return null;
            }
            $uploaded = $path;
            return $path;
        }
        $raw = trim((string)($_POST['cover'] ?? ''));
        if ($raw === '') return '';
        return safe_link_url($raw) !== '' ? safe_link_url($raw) : music_src($raw);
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
        // 一次添加一首：音乐必填（文件或外部地址二选一），歌词/封面可选，
        // 有就同表一起传，没有空着；任何一步失败整首不添加、已传文件回滚。
        $title  = clean_text((string)($_POST['title'] ?? ''), 80);
        $artist = clean_text((string)($_POST['artist'] ?? ''), 60);
        $url    = trim((string)($_POST['url'] ?? ''));
        $hasAudio  = $hasFile('audio');
        $hasLyrics = $hasFile('lyrics_file');

        if (!$hasAudio && $url === '') return '先选音乐文件，或填外部音频地址（二选一），歌词和封面可以空着';
        if ($hasAudio && $url !== '') return '音乐文件和外部地址只能选一个：传文件就把外部地址清空，用外部地址就别选文件';
        if ($url !== '' && !preg_match('#^https?://#i', $url)) return '外部地址必须以 http:// 或 https:// 开头';
        if ($hasFile('cover_file') && trim((string)($_POST['cover'] ?? '')) !== '') {
            return '封面图片和封面链接只能选一个：传图片就把封面链接清空';
        }

        $uploaded = [];
        $file = $url;
        $size = 0;
        if ($hasAudio) {
            $reason = '';
            $path = music_handle_upload($_FILES['audio'], $reason);
            if ($path === null) return '上传音乐失败：' . $reason;
            $uploaded[] = $path;
            $file = $path;
            $size = (int)($_FILES['audio']['size'] ?? 0);
            if ($title === '') $title = (string)preg_replace('/\.[A-Za-z0-9]+$/', '', (string)$_FILES['audio']['name']);
        } elseif ($title === '') {
            $title = basename((string)parse_url($url, PHP_URL_PATH));
        }

        $lyrics = '';
        if ($hasLyrics) {
            $reason = '';
            $path = music_handle_lyrics_upload($_FILES['lyrics_file'], $reason);
            if ($path === null) {
                $rollback($uploaded);
                return '上传歌词失败：' . $reason . '（这首还没添加，改好歌词再提交一次）';
            }
            $uploaded[] = $path;
            $lyrics = $path;
        }

        $coverUpload = '';
        $coverError = '';
        $cover = $resolveCover($coverUpload, $coverError);
        if ($cover === null) {
            $rollback($uploaded);
            return $coverError . '（这首还没添加，改好封面再提交一次）';
        }
        if ($coverUpload !== '') $uploaded[] = $coverUpload;

        $music['tracks'][] = music_track_normalize([
            'title'  => $title,
            'artist' => $artist,
            'cover'  => $cover,
            'lyrics' => $lyrics,
            'file'   => $file,
            'size'   => $size,
        ]);
        if (!music_save($music)) {
            $rollback($uploaded);
            return '保存失败：data/ 目录不可写，请执行 sh fixperm.sh';
        }
        $note = $truncNote([['歌名', $_POST['title'] ?? '', 80], ['歌手', $_POST['artist'] ?? '', 60]]);
        return ($lyrics !== '' ? '已添加一首曲目，歌词也一起传好了' : '已添加一首曲目（没带歌词，之后可在“编辑这首”里补传）') . $note;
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
            $newCoverUpload = '';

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

            // 封面：选了新图片就用新图片（链接框不用管），没选就按链接框（清空=移除封面）
            $coverError = '';
            $newCover = $resolveCover($newCoverUpload, $coverError);
            if ($newCover === null) {
                $rollback([$newAudioUpload, $newLyricsUpload]);
                return $coverError;
            }

            $music['tracks'][$i]['title'] = clean_text((string)($_POST['title'] ?? ''), 80);
            $music['tracks'][$i]['artist'] = clean_text((string)($_POST['artist'] ?? ''), 60);
            $music['tracks'][$i]['cover'] = $newCover;
            $music['tracks'][$i]['file'] = $newFile;
            $music['tracks'][$i]['lyrics'] = $newLyrics;
            if ($newAudioUpload !== '') $music['tracks'][$i]['size'] = (int)$file['size'];
            elseif ($newFile !== $oldFile && preg_match('#^https?://#i', $newFile)) $music['tracks'][$i]['size'] = 0;
            if ((string)$music['tracks'][$i]['title'] === '') $music['tracks'][$i]['title'] = '未命名曲目';
            if (!music_save($music)) {
                $rollback([$newAudioUpload, $newLyricsUpload, $newCoverUpload]);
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
                ? '尚无曲目，前台暂不显示播放器。请在下方「添加曲目」上传音频或填写外部地址。'
                : '尚无曲目。请在下方「添加曲目」添加，并开启播放器开关。';
        } else {
            $note = '曲目已全部停用，前台暂不显示播放器。请在「曲目列表」中启用至少一首。';
        }
        echo '<p class="mz-note" role="status">' . e($note) . '</p>';
    }

    /* ---------- 播放器设置 ---------- */
    echo '<form method="post" class="fbox mz-settings-form"><input type="hidden" name="do" value="music_settings"><input type="hidden" name="p" value="music">'
       . '<div class="mz-panel"><div class="mz-grid">'
       . '<label class="fld"><span>播放器</span><select name="enabled" data-instant="music:enabled">'
       . '<option value="1"' . ((int)$s['enabled'] === 1 ? ' selected' : '') . '>启用（有曲目时前台显示）</option>'
       . '<option value="0"' . ((int)$s['enabled'] === 0 ? ' selected' : '') . '>关闭</option></select></label>'
       . '<label class="fld"><span>播放器名称（列表标题）</span><input name="title" value="' . e($s['title']) . '" maxlength="40" placeholder="站点音乐" data-instant="music:title"></label>'
       . '<label class="fld"><span>默认音量（0–100）</span><input name="volume" type="number" min="0" max="100" value="' . (int)$s['volume'] . '" data-instant="music:volume"></label>'
       . '<label class="fld"><span>默认播放模式</span><select name="mode" data-instant="music:mode">';
    foreach ($modeLabels as $k => $label) {
        echo '<option value="' . e($k) . '"' . ($s['mode'] === $k ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    echo '</select></label>'
       . '<label class="fld"><span>手机端</span><select name="show_mobile" data-instant="music:show_mobile">'
       . '<option value="1"' . ((int)$s['show_mobile'] === 1 ? ' selected' : '') . '>显示播放器</option>'
       . '<option value="0"' . ((int)$s['show_mobile'] === 0 ? ' selected' : '') . '>不显示</option></select></label>'
       . '<label class="fld"><span>记住访客上次听到哪里</span><select name="remember" data-instant="music:remember">'
       . '<option value="1"' . ((int)$s['remember'] === 1 ? ' selected' : '') . '>记住（仅本机浏览器）</option>'
       . '<option value="0"' . ((int)$s['remember'] === 0 ? ' selected' : '') . '>每次从头开始</option></select></label>'
       . '<label class="fld"><span>允许访客下载音频</span><select name="allow_download" data-instant="music:allow_download">'
       . '<option value="0"' . ((int)$s['allow_download'] === 0 ? ' selected' : '') . '>不提供下载</option>'
       . '<option value="1"' . ((int)$s['allow_download'] === 1 ? ' selected' : '') . '>显示下载按钮</option></select></label>'
       . '<label class="fld"><span>访客进入站点时尝试自动播放</span><select name="autoplay" data-instant="music:autoplay">'
       . '<option value="0"' . ((int)$s['autoplay'] === 0 ? ' selected' : '') . '>不自动播放（推荐）</option>'
       . '<option value="1"' . ((int)$s['autoplay'] === 1 ? ' selected' : '') . '>尝试自动播放</option></select></label>'
       . '</div>'
       . '<p class="mz-tip">自动播放可能被浏览器拦截；默认音量仅首次访问生效。</p></div>'
       . '<div class="fbtns">' . '<button type="button" class="mini" data-admin-reset=\'' . e(json_encode([
            'title' => '恢复「音乐播放器设置」默认？',
            'desc' => "将改动以下设置，并自动保存：\n· 播放器 → 启用\n· 播放器名称 → 站点音乐\n· 默认音量 → 55\n· 默认播放模式 → 列表循环\n· 手机端 → 显示播放器\n· 记住访客上次听到哪里 → 记住\n· 允许访客下载音频 → 不提供下载\n· 自动播放 → 不自动播放\n\n曲目列表不受影响。",
            'set' => [
                ['[data-instant="music:enabled"]', '1'],
                ['[data-instant="music:title"]', '站点音乐'],
                ['[data-instant="music:volume"]', '55'],
                ['[data-instant="music:mode"]', 'all'],
                ['[data-instant="music:show_mobile"]', '1'],
                ['[data-instant="music:remember"]', '1'],
                ['[data-instant="music:allow_download"]', '0'],
                ['[data-instant="music:autoplay"]', '0'],
            ],
        ], JSON_UNESCAPED_UNICODE)) . '\'>恢复默认</button>' . '<button class="btn">保存播放器设置</button></div></form>';

    /* ---------- 添加曲目：一次一首，音乐+歌词+封面同表一步到位 ---------- */
    echo '<h3 class="sub">添加曲目</h3>'
       . '<form method="post" enctype="multipart/form-data" class="fbox"><input type="hidden" name="do" value="music_add"><input type="hidden" name="p" value="music">'
       . '<div class="mz-grid">'
       . '<label class="fld"><span>音乐文件（必填，和外部地址二选一）</span><input type="file" name="audio" accept="audio/*,.mp3,.m4a,.aac,.ogg,.opus,.wav,.flac"></label>'
       . '<label class="fld"><span>或填外部音频地址（二选一）</span><input name="url" placeholder="https://example.com/song.mp3"></label>'
       . '<label class="fld"><span>歌词文件 .lrc（可选，有就一起传，没有空着）</span><input type="file" name="lyrics_file" accept=".lrc,text/plain"></label>'
       . '<label class="fld"><span>封面图片（可选，没有空着）</span><input type="file" name="cover_file" accept="image/*,.jpg,.jpeg,.png,.gif,.webp,.svg"></label>'
       . '<label class="fld"><span>或填封面链接（和封面图片二选一，可留空）</span><input name="cover" placeholder="uploads/xxx.jpg 或 https://…"></label>'
       . '<label class="fld"><span>歌名（可留空，默认用文件名）</span><input name="title" maxlength="80" placeholder="留空=音频文件名"></label>'
       . '<label class="fld"><span>歌手 / 作者（可留空）</span><input name="artist" maxlength="60" placeholder="可留空"></label>'
       . '</div>'
       . '<p class="mz-tip">每次添加一首。歌词可一并上传，也可稍后在「编辑这首」中补充。</p>'
       . '<p class="mz-tip">音频支持 ' . implode(' / ', music_exts()) . '，单曲最大 ' . music_max_mb() . ' MB（受服务器上传限制约束），歌词 .lrc 最大 1 MB。'
       . '建议码率 128–192kbps。</p>'
       . '<div class="fbtns"><button class="btn">添加这首</button></div></form>';

    /* ---------- 曲目列表 ---------- */
    echo '<h3 class="sub">曲目列表 <span class="hint">（列表顺序就是前台播放顺序）</span></h3>';
    if (!$tracks) {
        echo ui_empty_block('还没有曲目', '添加曲目后前台才会显示播放器。请使用上方表单上传音频或填写外部地址。', 'empty');
    } else {
        echo '<div class="mz-list">';
        foreach ($tracks as $i => $t) {
            $on = (int)$t['enabled'] === 1;
            $isRemote = (bool)preg_match('#^https?://#i', (string)$t['file']);
            echo '<div class="mz-row' . ($on ? '' : ' off') . '">'
               . '<span class="mz-idx">' . ($i + 1) . '</span>'
               . '<div class="mz-main"><div class="mz-name">' . e($t['title']) . ($on ? '' : '<span class="mz-badge">已停用</span>')
               . ($isRemote ? '<span class="mz-badge">外部</span>' : '')
               . ((string)($t['lyrics'] ?? '') !== '' ? '<span class="mz-badge">有歌词</span>' : '<span class="mz-badge">无歌词</span>') . '</div>'
               . '<div class="mz-meta">' . ($t['artist'] !== '' ? e($t['artist']) . ' · ' : '') . e($t['file']) . ' · ' . music_size_text((int)$t['size']) . '</div>'
               . '<audio class="mz-audio" controls preload="none" src="' . e('../' . ltrim((string)$t['file'], '/')) . '"></audio>'
               . '</div>'
               . '<div class="mz-acts">'
               . '<form method="post"><input type="hidden" name="do" value="music_move"><input type="hidden" name="p" value="music"><input type="hidden" name="id" value="' . e($t['id']) . '"><input type="hidden" name="dir" value="up"><button class="mini" title="上移"' . ($i === 0 ? ' disabled' : '') . '>↑</button></form>'
               . '<form method="post"><input type="hidden" name="do" value="music_move"><input type="hidden" name="p" value="music"><input type="hidden" name="id" value="' . e($t['id']) . '"><input type="hidden" name="dir" value="down"><button class="mini" title="下移"' . ($i === count($tracks) - 1 ? ' disabled' : '') . '>↓</button></form>'
               . '<form method="post"><input type="hidden" name="do" value="music_toggle"><input type="hidden" name="p" value="music"><input type="hidden" name="id" value="' . e($t['id']) . '"><button class="mini">' . ($on ? '停用' : '启用') . '</button></form>'
               . '<form method="post" data-confirm="删除这首？本站音频文件会一起删除，无法恢复。"><input type="hidden" name="do" value="music_delete"><input type="hidden" name="p" value="music"><input type="hidden" name="id" value="' . e($t['id']) . '"><button class="mini danger">删除</button></form>'
               . '</div>'
               . '<details class="mz-edit"><summary>编辑这首</summary>'
               . '<form method="post" enctype="multipart/form-data" class="fbox"><input type="hidden" name="do" value="music_update"><input type="hidden" name="p" value="music"><input type="hidden" name="id" value="' . e($t['id']) . '">'
               . '<div class="mz-grid">'
               . '<label class="fld"><span>曲名</span><input name="title" value="' . e($t['title']) . '" maxlength="80"></label>'
               . '<label class="fld"><span>歌手</span><input name="artist" value="' . e($t['artist']) . '" maxlength="60"></label>'
               . '<label class="fld"><span>补传 / 替换封面图片（选了就用新图）</span><input type="file" name="cover_file" accept="image/*,.jpg,.jpeg,.png,.gif,.webp,.svg"></label>'
               . '<label class="fld"><span>或填封面链接（清空=移除封面）</span><input name="cover" value="' . e($t['cover']) . '"></label>'
               . '<label class="fld"><span>换成外部地址（留空=不改）</span><input name="url" placeholder="https://…"></label>'
               . '<label class="fld"><span>替换音频文件</span><input type="file" name="audio_one" accept="audio/*,.mp3,.m4a,.aac,.ogg,.opus,.wav,.flac"></label>'
               . '<label class="fld"><span>' . ((string)($t['lyrics'] ?? '') !== '' ? '替换歌词文件 .lrc（留空=不改，最大 1 MB）' : '补传歌词文件 .lrc（可选，最大 1 MB）') . '</span><input type="file" name="lyrics_file" accept=".lrc,text/plain"></label>'
               . ($t['lyrics'] !== '' ? '<label class="fld"><span>当前歌词：' . e(basename((string)$t['lyrics'])) . '</span><span><input type="checkbox" name="remove_lyrics" value="1"> 移除歌词</span></label>' : '')
               . '</div><div class="fbtns"><button class="btn">保存这首</button></div></form></details>'
               . '</div>';
        }
        echo '</div>';
    }
    echo '<p class="mz-tip">快捷键：Alt+空格播放/暂停，Alt+←/→切歌，Esc收起列表。</p>';
    echo '</div>';
}
