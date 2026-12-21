<?php
/**
 * v3 新增后台 POST 处理
 * 批量操作 / 回收站 / SEO / 邮件 / 友链审核 / 后台目录 / 在线升级
 * 由 post-router.php 的模块分发循环调用，返回提示文字（null = 没处理）
 */
require_once __DIR__ . '/../inc/trash.php';
require_once __DIR__ . '/../inc/seo.php';
require_once __DIR__ . '/../inc/friendapps.php';
require_once __DIR__ . '/../inc/import_md.php';
require_once __DIR__ . '/../inc/linkcheck.php';
require_once __DIR__ . '/../inc/adminshell.php';
require_once __DIR__ . '/../inc/upgrade.php';
require_once __DIR__ . '/../inc/schedule.php';
require_once __DIR__ . '/../inc/i18n.php';

function admin_post_v3(string $do, array &$data, string $m): ?string {
    global $TYPES;

    /* ---------- 批量操作 ---------- */
    if ($do === 'batch_action') {
        $type = (string)($_POST['type'] ?? '');
        $act = (string)($_POST['batch'] ?? '');
        $ids = array_values(array_filter(array_map('strval', (array)($_POST['ids'] ?? []))));
        if (!isset($TYPES[$type]) || $TYPES[$type]['kind'] !== 'list') return '批量操作的类型无效';
        if (!$ids) return '没有选中任何条目';
        if (!in_array($act, ['delete', 'cat', 'tags', 'pin', 'unpin', 'publish'], true)) return '批量操作无效';

        $rows = array_values((array)$data[$type]);
        $hit = 0;
        if ($act === 'delete') {
            $trashedIds = [];
            $trashFailed = 0;
            foreach ($rows as $row) {
                if (!in_array((string)($row['id'] ?? ''), $ids, true)) continue;
                // 回收站写成功才删：写失败的条目保留，不报假成功
                if (trash_add($type, $row, trash_label($type, $row)) === '') {
                    $trashFailed++;
                    continue;
                }
                $trashedIds[(string)($row['id'] ?? '')] = true;
                $hit++;
            }
            $data[$type] = array_values(array_filter($rows, static function ($row) use ($trashedIds) {
                return !isset($trashedIds[(string)($row['id'] ?? '')]);
            }));
            if ($trashFailed > 0) {
                return ($hit > 0 ? '已把 ' . $hit . ' 条移入回收站；' : '')
                    . '另有 ' . $trashFailed . ' 条回收站写入失败，已保留未删（data/trash.json 可能已损坏或目录不可写）。';
            }
            return '已把 ' . $hit . ' 条移入回收站（7 天内可恢复）';
        }
        if ($act === 'cat' || $act === 'tags') {
            $value = clean_text((string)($_POST['value'] ?? ''), 120);
            $mode = (string)($_POST['mode'] ?? 'set');   // set=覆盖 add=追加 remove=移除
            foreach ($rows as $i => $row) {
                if (!in_array((string)($row['id'] ?? ''), $ids, true)) continue;
                if ($act === 'cat') {
                    $rows[$i]['cat'] = $value;
                } else {
                    $cur = trim((string)($row['tags'] ?? ''));
                    $list = array_values(array_filter(array_map('trim', preg_split('/[,，]/u', $cur) ?: [])));
                    $add = array_values(array_filter(array_map('trim', preg_split('/[,，]/u', $value) ?: [])));
                    if ($mode === 'add') $list = array_values(array_unique(array_merge($list, $add)));
                    elseif ($mode === 'remove') $list = array_values(array_diff($list, $add));
                    else $list = $add;
                    $rows[$i]['tags'] = implode(',', $list);
                }
                $hit++;
            }
            $data[$type] = $rows;
            $what = $act === 'cat' ? '分类' : '标签';
            return '已更新 ' . $hit . ' 条的' . $what;
        }
        if ($act === 'pin' || $act === 'unpin') {
            foreach ($rows as $i => $row) {
                if (!in_array((string)($row['id'] ?? ''), $ids, true)) continue;
                $rows[$i]['pinned'] = $act === 'pin' ? 1 : 0;
                $hit++;
            }
            $data[$type] = $rows;
            return ($act === 'pin' ? '已置顶 ' : '已取消置顶 ') . $hit . ' 条';
        }
        if ($act === 'publish') {
            $when = sched_normalize((string)($_POST['publish_at'] ?? ''));
            if ($when === null) return '定时发布时间无效：请填写真实存在的日期时间（例如 2026-01-01 09:00）。未改动任何条目。';
            foreach ($rows as $i => $row) {
                if (!in_array((string)($row['id'] ?? ''), $ids, true)) continue;
                $rows[$i]['publish_at'] = $when;
                // 批量定时/取消定时 = 明确要发布，草稿状态一并解除
                $rows[$i]['status'] = 'published';
                unset($rows[$i]['publish_at_plan']);
                $hit++;
            }
            $data[$type] = $rows;
            return $when === '' ? '已发布 ' . $hit . ' 条（取消定时，立即在前台显示）' : '已设置 ' . $hit . ' 条在 ' . $when . ' 自动上线';
        }
        return '批量操作无效';
    }

    /* ---------- 回收站 ---------- */
    if ($do === 'trash_restore') {
        $tid = (string)($_POST['tid'] ?? '');
        $row = trash_find($tid);
        if (!$row) return '这条记录已经不在回收站里了';
        $type = (string)($row['type'] ?? '');
        $item = (array)($row['item'] ?? []);
        if ($type === 'messages') {
            // 原 id 还在（撤销删除后又恢复等）→ 换新 id，留言与回复都不与现有串条
            $existingIds = [];
            foreach ((array)$data['messages'] as $it) {
                if (!is_array($it)) continue;
                if (isset($it['id'])) $existingIds[(string)$it['id']] = true;
                foreach ((array)($it['replies'] ?? []) as $r) {
                    if (is_array($r) && isset($r['id'])) $existingIds[(string)$r['id']] = true;
                }
            }
            if (empty($item['id']) || isset($existingIds[(string)$item['id']])) $item['id'] = nid();
            if (isset($item['replies']) && is_array($item['replies'])) {
                foreach ($item['replies'] as $ri => $r) {
                    if (!is_array($r)) continue;
                    if (empty($r['id']) || isset($existingIds[(string)$r['id']])) {
                        $item['replies'][$ri]['id'] = nid();
                    }
                    $existingIds[(string)$item['replies'][$ri]['id']] = true;
                }
            }
            $data['messages'] = array_merge([$item], (array)$data['messages']);
        } elseif (isset($TYPES[$type]) && $TYPES[$type]['kind'] === 'list') {
            // 原 id 还在 → 换个新 id 追加，不覆盖现有内容
            $exists = false;
            foreach ((array)$data[$type] as $it) {
                if ((string)($it['id'] ?? '') === (string)($item['id'] ?? '')) { $exists = true; break; }
            }
            if ($exists) $item['id'] = nid();
            $data[$type][] = $item;
        } else {
            return '这条内容无法恢复（类型未知）';
        }
        // 内容保存成功后才删回收站记录（post-router 保存后处理），
        // 保存失败时记录保留、可重试，不会两头都丢。
        $GLOBALS['trash_pending_drop'] = $tid;
        return '已恢复，回到对应的内容列表里了' . (isset($item['id']) ? '' : '');
    }
    if ($do === 'trash_drop') {
        $tid = (string)($_POST['tid'] ?? '');
        return trash_drop($tid) ? '已彻底删除' : '删除失败：记录不存在';
    }
    if ($do === 'trash_empty') {
        return trash_empty() ? '回收站已清空' : '清空失败：data/ 目录不可写';
    }

    /* ---------- SEO ---------- */
    if ($do === 'seo_save') {
        $site = (array)($data['site'] ?? []);
        $site['site_url'] = clean_text((string)($_POST['site_url'] ?? ''), 200);
        $site['stat_baidu'] = clean_text((string)($_POST['stat_baidu'] ?? ''), 40);
        $site['stat_google'] = clean_text((string)($_POST['stat_google'] ?? ''), 40);
        $site['stat_cf_analytics'] = clean_text((string)($_POST['stat_cf_analytics'] ?? ''), 60);
        // 全站 SEO 默认（原在站点设置，现统一只在 SEO 页改，字段不变）
        $site['seo_title'] = clean_text((string)($_POST['seo_title'] ?? ''), 120);
        $site['seo_keywords'] = clean_text((string)($_POST['seo_keywords'] ?? ''), 200);
        $site['seo_desc'] = clean_text((string)($_POST['seo_desc'] ?? ''), 300);
        $site['baidu_verify'] = clean_text((string)($_POST['baidu_verify'] ?? ''), 80);

        $pages = [];
        foreach (seo_page_keys() as $key => $label) {
            $in = (array)($_POST['seo'][$key] ?? []);
            $title = clean_text((string)($in['title'] ?? ''), 120);
            $kw = clean_text((string)($in['keywords'] ?? ''), 200);
            $desc = clean_text((string)($in['desc'] ?? ''), 300);
            if ($title !== '' || $kw !== '' || $desc !== '') {
                $pages[$key] = ['title' => $title, 'keywords' => $kw, 'desc' => $desc];
            }
        }
        $site['seo_pages'] = $pages;
        $data['site'] = $site;
        $gen = seo_generate($data);
        $note = trunc_note_for([
            ['站点地址', $_POST['site_url'] ?? '', 200], ['首页标题', $_POST['seo_title'] ?? '', 120],
            ['首页关键词', $_POST['seo_keywords'] ?? '', 200], ['首页描述', $_POST['seo_desc'] ?? '', 300],
        ]);
        return ($gen['error'] !== '' ? '设置已保存，但静态文件生成失败：' . $gen['error'] : 'SEO 设置已保存，已生成 ' . $gen['urls'] . ' 条 sitemap 链接') . $note;
    }
    if ($do === 'seo_generate_now') {
        $gen = seo_generate($data);
        return $gen['error'] !== '' ? $gen['error'] : '已重新生成：sitemap ' . $gen['urls'] . ' 条 + robots.txt';
    }

    /* ---------- 邮件通知 ---------- */
    if ($do === 'mail_save') {
        $site = (array)($data['site'] ?? []);
        foreach (['mail_on_message', 'mail_on_friend', 'mail_on_reply', 'mail_on_schedule', 'mail_to_visitor'] as $key) {
            $site[$key] = (string)($_POST[$key] ?? '0') === '1' ? '1' : '0';
        }
        $data['site'] = $site;
        return '邮件通知设置已保存';
    }
    if ($do === 'mail_test') {
        $to = trim((string)($_POST['test_to'] ?? ''));
        if ($to === '') $to = trim((string)(identity_config()['mail_notify_to'] ?? ''));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return '请填写一个有效的收件邮箱';
        $status = smtp_notification_status();
        if ($status !== '') return 'SMTP 还没配好：' . $status;
        $html = notification_email_html('测试邮件', '收到此邮件，说明邮件发送设置正常。', [
            '站点' => (string)($data['site']['name'] ?? ''),
            '时间' => now_str(),
        ]);
        $ok = send_notification_email($to, '测试邮件', "这是一封测试邮件。收到此邮件，说明邮件发送设置正常。\n时间：" . now_str(), $html);
        if ($ok) return '测试邮件已发送到 ' . $to . '，去收件箱看看（也翻一下垃圾箱）';
        $diag = smtp_last_error_text();
        return '发送失败：' . ($diag !== '' ? $diag : '请检查授权码、端口和发件邮箱是否与 SMTP 账号一致') . '（诊断也记在「邮件通知」页顶部）';
    }

    /* ---------- 友链审核 ---------- */
    if ($do === 'fa_review') {
        $id = (string)($_POST['id'] ?? '');
        $status = (string)($_POST['status'] ?? '');
        $app = fa_find($id);
        if (!$app) return '申请不存在';
        if ($status === 'approved') {
            $exists = false;
            foreach ((array)($data['friends'] ?? []) as $fr) {
                if (rtrim((string)($fr['url'] ?? ''), '/') === rtrim((string)($app['url'] ?? ''), '/')) { $exists = true; break; }
            }
            if (!$exists) {
                $data['friends'][] = [
                    'id' => nid(),
                    'name' => (string)$app['name'],
                    'date' => date('Y-m-d'),
                    'url' => (string)$app['url'],
                    'desc' => (string)($app['desc'] ?? ''),
                    'avatar' => (string)($app['avatar'] ?? ''),
                ];
                $data['updates'] = array_merge([[
                    'id' => nid(),
                    'date' => date('Y-m-d'),
                    'title' => '新增友链《' . (string)$app['name'] . '》',
                    'text' => '通过了新的友链申请，欢迎互访。',
                ]], (array)($data['updates'] ?? []));
            }
            if (!fa_update($id, 'approved')) {
                // 申请记录没写成功就整体放弃，友链也不要先加进去报假成功
                $data = $GLOBALS['admin_data_base'] ?? $data;
                return '审核失败：友链申请数据写入失败（请检查 data/ 权限）。未作改动。';
            }
            return $exists ? '这个网址已经在友链里了，已标记为通过' : '已通过，友链列表里已经能看到它了';
        }
        if (!fa_update($id, $status === 'rejected' ? 'rejected' : 'pending')) {
            return '审核失败：友链申请数据写入失败（请检查 data/ 权限）。未作改动。';
        }
        return $status === 'rejected' ? '已拒绝这条申请' : '已重置为待审核';
    }
    if ($do === 'fa_delete') {
        $id = (string)($_POST['id'] ?? '');
        return fa_delete($id) ? '申请记录已删除' : '删除失败：记录不存在';
    }

    /* ---------- Markdown 导入（数据导入 / 导出页） ---------- */
    if ($do === 'import_md') {
        $target = (string)($_POST['import_target'] ?? 'essays') === 'updates' ? 'updates' : 'essays';
        $collected = import_md_collect_uploads($_FILES['md_files'] ?? null);
        $sources = $collected['sources'];
        $skipped = $collected['skipped'];
        $paste = (string)($_POST['md_text'] ?? '');
        if (trim($paste) !== '') {
            if (strlen($paste) > IMPORT_MD_MAX_BYTES) {
                $skipped[] = '粘贴的文本（超过 1 MB，请拆开再导入）';
            } else {
                $sources[] = ['name' => '', 'raw' => $paste,
                              'title_hint' => (string)($_POST['md_title'] ?? '')];
            }
        }
        if (!$sources && !$skipped) return '请先选择 .md 文件，或粘贴 Markdown 文本再导入';
        $report = import_md_run($data, $target, $sources, $skipped);
        return import_md_report_msg($report, $target);
    }

    /* ---------- 友链失效检测（友链申请页下方「友链检测」） ---------- */
    if ($do === 'linkcheck_one') {
        // 逐条检测：前端一条一条发请求显示进度，每条结果立即保存，
        // 中途超时/关页面，已测完的不丢。返回 JSON 后直接结束。
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');
        @set_time_limit(60);
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        $r = linkcheck_one($data, (string)($_POST['id'] ?? ''));
        if ($r === null) {
            echo json_encode(['ok' => false, 'msg' => '这条友链不存在，可能已经被删除'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        // 探测期间新到的留言不能被旧快照盖掉：与最新数据三方合并保存
        try {
            [$saved, $data] = save_data_merged((array)($GLOBALS['admin_data_base'] ?? $data), $data);
        } catch (DsjieStorageException $e) {
            $saved = false;
        }
        echo json_encode([
            'ok' => $saved,
            'id' => $r['id'], 'name' => $r['name'],
            'status' => $r['status'], 'code' => $r['code'],
            'error' => $r['error'], 'attempts' => (int)($r['attempts'] ?? 1),
            'msg' => $saved ? '' : '检测完成但保存失败：data/ 目录不可写',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    if ($do === 'linkcheck_all') {
        $total = count(array_filter((array)($data['friends'] ?? []), 'is_array'));
        if ($total === 0) return '还没有友链，先新增一条再检测';
        // 无 JS 兜底：串行逐个探测（单条含重试最长约 18 秒），放宽时限并释放会话锁
        @set_time_limit(min(1800, 60 + $total * 20));
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        $s = linkcheck_all($data);
        return '友链检测完成：共 ' . $s['total'] . ' 条，正常 ' . $s['ok'] . ' 条，失效 ' . $s['down'] . ' 条'
            . ($s['down'] > 0 ? '。失效的在「友链检测」列表里可以一键隐藏。' : '，都还活着。');
    }
    if ($do === 'linkcheck_hide' || $do === 'linkcheck_unhide') {
        $msg = linkcheck_set_hidden($data, (string)($_POST['id'] ?? ''), $do === 'linkcheck_hide');
        return $msg !== '' ? $msg : '这条友链不存在，可能已经被删除';
    }
    if ($do === 'linkcheck_hide_down') {
        $names = [];
        foreach ((array)($data['friends'] ?? []) as $fr) {
            if (!is_array($fr) || (string)($fr['link_status'] ?? '') !== 'down'
                || linkcheck_is_hidden($fr)) continue;
            if (linkcheck_set_hidden($data, (string)($fr['id'] ?? ''), true) !== '') {
                $names[] = '「' . (string)($fr['name'] ?? '未命名') . '」';
            }
        }
        return $names
            ? '已隐藏 ' . count($names) . ' 条失效友链：' . implode('、', $names) . '。前台不再显示（数据没删，随时可恢复）'
            : '没有需要隐藏的失效友链';
    }

    /* ---------- 后台目录 ---------- */
    if ($do === 'adminshell_change') {
        $new = (string)($_POST['new_dir'] ?? '');
        $res = admin_dir_rename($new);
        return $res['msg'];
    }

    /* ---------- 在线升级 ---------- */
    if ($do === 'upgrade_check') {
        $err = '';
        $info = upgrade_check($err);
        if ($info === null) {
            release_record_failure($err);
            return '检查更新失败：' . $err;
        }
        release_meta_save([
            'checked_at' => date('Y-m-d H:i:s'),
            'attempted_at' => date('Y-m-d H:i:s'),
            'last_error' => '',
            'remote_version' => $info['version'],
            'remote_url' => $info['zip'],
            'remote_title' => '最新版本 ' . $info['version'],
            'remote_date' => $info['published'],
            'remote_notes' => mb_substr(strip_tags((string)$info['notes']), 0, 2000, 'UTF-8'),
            'remote_zip' => $info['zip'],
        ]);
        return $info['newer']
            ? '发现新版本 ' . $info['version'] . '（当前 ' . $info['current'] . '），点「一键升级」即可'
            : '已经是最新版了（' . $info['current'] . '）';
    }
    if ($do === 'upgrade_run') {
        @set_time_limit(1800);
        @ignore_user_abort(true);
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        $progressId = (string)($_POST['upgrade_id'] ?? '');
        $GLOBALS['upgrade_progress_id'] = preg_match('/^[a-f0-9]{24}$/', $progressId) ? $progressId : '';
        upgrade_progress_update('check', '正在检查 GitHub 版本', 5, '正在查询最新正式 Release。');
        $err = '';
        $info = upgrade_check($err);
        if ($info === null) {
            upgrade_progress_update('failed', '版本检查失败', 100, $err, false);
            return '检查更新失败：' . $err . '（可以改用下面的「上传升级包」）';
        }
        if (!$info['newer'] && empty($_POST['force'])) {
            $message = '已经是最新版 ' . $info['current'] . '，不需要升级';
            upgrade_progress_update('complete', '无需升级', 100, $message, false);
            return $message;
        }
        if (empty($info['zip'])) {
            $message = '发布页里没找到升级包地址，请改用上传方式';
            upgrade_progress_update('failed', '没有可用的升级包', 100, $message, false);
            return $message;
        }
        upgrade_progress_update('download', '正在下载升级包', 15, '正在连接 GitHub 下载 ' . $info['version'] . '。');
        $sha = (string)($info['sha256'] ?? '');
        $pkg = upgrade_download($info['zip'], $err, $sha, (int)($info['zip_size'] ?? 0));
        if ($pkg === null && !empty($info['zip_fallback']) && $info['zip_fallback'] !== $info['zip']) {
            // 主地址多次重试仍失败：换 GitHub 官方 API 入口下同一附件（SHA256 不变，断点共用）
            upgrade_progress_update('download', '正在换官方入口继续下载', 15, '主下载地址连接不畅，改用 GitHub 官方备选入口从断点继续。');
            $pkg = upgrade_download((string)$info['zip_fallback'], $err, $sha, (int)($info['zip_size'] ?? 0));
        }
        if ($pkg === null) {
            upgrade_progress_update('failed', '下载失败，可重试续传', 100, $err, false);
            return '下载失败：' . $err;
        }
        $preparedDir = upgrade_prepare_package($pkg, $sha, $err);
        if ($preparedDir === null) {
            // 校验失败时 upgrade_prepare_package 已删包；其他失败保留完整包，下次直接复用不重下
            upgrade_progress_update('failed', '升级包校验失败', 100, $err, false);
            return '升级包校验失败：' . $err;
        }
        upgrade_progress_update('backup', '正在备份站点数据', 78, '下载包已完整解压并通过文件检查，正在备份用户数据。');
        $backup = upgrade_backup_data();
        $res = upgrade_apply($pkg, $sha, false, $err, $preparedDir);
        @unlink($pkg);
        upgrade_state_save([
            'at' => date('Y-m-d H:i:s'),
            'from' => $info['current'],
            'to' => $info['version'],
            'result' => $res['ok'] ? 'ok' : 'partial',
            'message' => $err !== '' ? $err : $res['message'],
            'written' => $res['written'],
            'skipped' => $res['skipped'],
            'failed' => $res['failed'],
            'rollback_dir' => $res['rollback_dir'],
        ]);
        if ($err !== '') {
            upgrade_progress_update('failed', '升级中止', 100, $err, false);
            return '升级中止：' . $err;
        }
        upgrade_progress_update(
            $res['ok'] ? 'complete' : 'failed',
            $res['ok'] ? '升级完成' : '升级部分失败',
            100,
            $res['message'],
            false
        );
        return $res['message'] . ' 数据已备份到 ' . basename($backup) . '。刷新页面并重新登录一次后台。';
    }
    if ($do === 'upgrade_upload') {
        @set_time_limit(600);
        $file = $_FILES['pkg'] ?? null;
        if (!is_array($file) || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return '没收到升级包，可能是文件超过服务器上传限制（当前 post_max_size=' . ini_get('post_max_size') . '）';
        }
        $name = (string)($file['name'] ?? '');
        if (strtolower(substr($name, -4)) !== '.zip') return '只支持 .zip 升级包';
        $tmp = upgrade_work_dir() . '/upload-' . date('YmdHis') . '.zip';
        @mkdir(upgrade_work_dir(), 0755, true);
        if (!@move_uploaded_file((string)$file['tmp_name'], $tmp)) return '服务器无法保存上传的文件，请检查 data/ 目录权限';
        $sha = trim((string)($_POST['sha256'] ?? ''));
        $backup = upgrade_backup_data();
        $err = '';
        $res = upgrade_apply($tmp, $sha, false, $err);
        @unlink($tmp);
        upgrade_state_save([
            'at' => date('Y-m-d H:i:s'),
            'from' => release_current_version(),
            'to' => '手动上传包',
            'result' => $res['ok'] ? 'ok' : 'partial',
            'message' => $err !== '' ? $err : $res['message'],
            'written' => $res['written'],
            'skipped' => $res['skipped'],
            'failed' => $res['failed'],
            'rollback_dir' => $res['rollback_dir'],
        ]);
        if ($err !== '') return '升级中止：' . $err;
        return $res['message'] . ' 数据已备份到 ' . basename($backup) . '。';
    }
    if ($do === 'upgrade_rollback') {
        @set_time_limit(300);
        $dir = (string)($_POST['dir'] ?? '');
        $base = realpath(dirname(DATA_FILE) . '/backups');
        $real = realpath($dir);
        if ($base === false || $real === false || strpos($real, $base) !== 0) return '回滚目录无效';
        $err = '';
        if (!upgrade_rollback($real, $err)) return '回滚失败：' . $err;
        return '已回滚到升级前的程序文件。数据目录没有被改动。';
    }

    return null;
}
