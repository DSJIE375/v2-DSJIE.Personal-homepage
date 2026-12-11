<?php
/** POST 路由（留言/账号类动作见 _a1c.php 的 admin_misc_post） */
require_once __DIR__ . '/_a1c.php';
require_once __DIR__ . '/_i18n.php';

$err = '';
if (isset($_GET['upgrade_progress'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    if (empty($_SESSION['admin'])) {
        http_response_code(403);
        echo json_encode(['active' => false, 'error' => '登录状态已失效']);
    } else {
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        $state = upgrade_progress_read();
        $requestedId = (string)($_GET['upgrade_id'] ?? '');
        if ($requestedId === '' || !hash_equals((string)($state['id'] ?? ''), $requestedId)) {
            $state = ['id' => $requestedId, 'stage' => 'queued', 'title' => '正在启动升级任务', 'percent' => 1, 'message' => '正在等待服务器开始检查版本。', 'active' => true];
        }
        echo json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if (empty($_POST) && empty($_FILES) && $contentLength > 0 && !empty($_SESSION['admin'])) {
        $postLimit = trim((string)ini_get('post_max_size'));
        $unit = strtoupper(substr($postLimit, -1));
        $limitBytes = (int)$postLimit;
        if ($unit === 'K') $limitBytes *= 1024;
        elseif ($unit === 'M') $limitBytes *= 1024 * 1024;
        elseif ($unit === 'G') $limitBytes *= 1024 * 1024 * 1024;
        if ($limitBytes > 0 && $contentLength > $limitBytes) {
            $p = preg_replace('/[^a-z]/', '', (string)($_GET['p'] ?? 'downloads'));
            $back = 'index.php?p=' . ($p !== '' ? $p : 'downloads');
            header('Location: ' . $back . '&msg=' . urlencode('上传请求超过服务器 post_max_size（' . $postLimit . '），请调高 PHP 上传限制或改用 URL。'));
            exit;
        }
    }
    $do = (string)($_POST['do'] ?? '');

    // CSRF：跨站伪造的后台操作一律拦下。
    // 登录 / 退出不拦：登录页可能刚建立会话、浏览器也可能不发 Referer，
    // 此时还没有可用的令牌；登录本身有密码校验，进后台后所有动作仍然验令牌。
    if ($do !== '' && $do !== 'logout' && $do !== 'login' && !sec_csrf_valid()) {
        $pback = preg_replace('/[^a-z]/', '', (string)($_POST['p'] ?? 'site'));
        if ($pback === '') $pback = 'site';
        header('Location: index.php?p=' . $pback . '&msg=' . urlencode('页面已过期，请刷新页面后重新提交'));
        exit;
    }

    if ($do === 'login') {
        if (admin_check((string)($_POST['user'] ?? ''), (string)($_POST['pass'] ?? ''))) {
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            header('Location: index.php'); exit;
        }
        $err = '账号或密码不正确';
    } elseif (!empty($_SESSION['admin'])) {
        $data = load_data();
        $p = preg_replace('/[^a-z]/', '', (string)($_POST['p'] ?? 'site'));
        $back = 'index.php?p=' . ($p !== '' ? $p : 'site');
        // 多语言页保存后要留在原来那一页 / 那个语言 / 那个搜索词上，别把人弹回语言列表
        if ($p === 'langs') {
            $keepQs = [];
            foreach (['tab', 'lang', 'q', 'pg', 'missing'] as $keepKey) {
                $keepVal = trim((string)($_POST['ret_' . $keepKey] ?? ''));
                if ($keepVal !== '') $keepQs[] = $keepKey . '=' . rawurlencode($keepVal);
            }
            if ($keepQs) $back .= '&' . implode('&', $keepQs);
        }
        $m = '';
        $uploadError = '';
        $replyCountBefore = null;
        $replyToId = (string)($_POST['msg_id'] ?? '');
        if ($do === 'save_reply') {
            foreach ($data['messages'] as $message) {
                if (($message['id'] ?? '') === $replyToId) {
                    $replyCountBefore = count($message['replies'] ?? []);
                    break;
                }
            }
        }
        if ($do === 'logout') { session_destroy(); header('Location: index.php'); exit; }

        if ($do === 'save_sort_mode') {
            $t = (string)($_POST['type'] ?? '');
            $mode = (string)($_POST['sort_mode'] ?? '');
            if (in_array($t, content_sort_types(), true) && in_array($mode, ['date', 'manual'], true)) {
                if ($mode === 'manual') $data[$t] = ordered_content_items($data, $t);
                $data['_sort_modes'][$t] = $mode;
                $m = $mode === 'manual' ? '已切换为手动排序' : '已切换为最新日期优先';
            } else {
                $m = '排序设置无效';
            }
        } elseif ($do === 'move_item') {
            $t = (string)($_POST['type'] ?? '');
            $id = (string)($_POST['id'] ?? '');
            $direction = (string)($_POST['direction'] ?? '');
            if (in_array($t, content_sort_types(), true)
                && ($data['_sort_modes'][$t] ?? 'date') === 'manual'
                && in_array($direction, ['up', 'down'], true)) {
                $rows = ordered_content_items($data, $t, 'manual');
                $index = null;
                foreach ($rows as $i => $row) {
                    if (($row['id'] ?? '') === $id) { $index = $i; break; }
                }
                $next = $index === null ? null : $index + ($direction === 'up' ? -1 : 1);
                if ($index !== null && isset($rows[$next])
                    && !empty($rows[$index]['pinned']) === !empty($rows[$next]['pinned'])) {
                    $swap = $rows[$index];
                    $rows[$index] = $rows[$next];
                    $rows[$next] = $swap;
                    $data[$t] = $rows;
                    $m = '显示顺序已调整';
                } else {
                    $m = '该条内容无法继续移动';
                }
            } else {
                $m = '请先切换到手动排序';
            }
        } elseif ($do === 'toggle_pin') {
            $t = (string)($_POST['type'] ?? '');
            $id = (string)($_POST['id'] ?? '');
            if (in_array($t, content_sort_types(), true)) {
                $found = false;
                $wasPinned = false;
                foreach ($data[$t] as $i => $row) {
                    if (($row['id'] ?? '') !== $id) continue;
                    $wasPinned = !empty($row['pinned']);
                    $data[$t][$i]['pinned'] = $wasPinned ? 0 : 1;
                    $found = true;
                    break;
                }
                if ($found) {
                    $data[$t] = ordered_content_items($data, $t);
                    $m = $wasPinned ? '已取消置顶' : '已置顶';
                } else {
                    $m = '条目不存在';
                }
            } else {
                $m = '置顶设置无效';
            }
        } elseif ($do === 'save_settings') {
            $sec = ($p === 'about') ? 'about' : 'site';
            $identityUpdates = [];
            foreach ($TYPES[$sec]['fields'] as $f) {
                if ($f['type'] === 'heading') continue;   // 分组标题不入库
                if ($sec === 'site' && in_array($f['key'], ['master_qq', 'master_pwd', 'mail_notify_to', 'mail_from', 'smtp_host', 'smtp_port', 'smtp_secure', 'smtp_username', 'smtp_password'], true)) {
                    $value = fld_post($f);
                    if ($f['key'] !== 'smtp_password' || $value !== '') $identityUpdates[$f['key']] = $value;
                    continue;
                }
                if ($f['type'] === 'upload') {
                    $file = $_FILES['up'] ?? null;
                    $uploadStatus = is_array($file) ? (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
                    if ($uploadStatus !== UPLOAD_ERR_NO_FILE) {
                        if ($uploadStatus !== UPLOAD_ERR_OK) {
                            $uploadError = '安装包上传失败，请检查服务器上传大小限制和临时目录。';
                            $m = $uploadError;
                            break;
                        }
                        $reason = '';
                        $uploadedPath = handle_upload($file, $f['dir'], $reason);
                        if ($uploadedPath === null) {
                            $uploadError = '安装包上传失败：' . $reason;
                            $m = $uploadError;
                            break;
                        }
                        $data[$sec][$f['key']] = $uploadedPath;
                    } elseif (!empty($f['allow_url'])) {
                        $url = trim((string)($_POST['resource_url'] ?? ''));
                        if ($url !== '') {
                            if (!valid_resource_url($url)) {
                                $uploadError = '安装包 URL 无效，请使用 http://、https:// 或站内绝对路径。';
                                $m = $uploadError;
                                break;
                            }
                            $data[$sec][$f['key']] = $url;
                        } else {
                            $data[$sec][$f['key']] = (string)($_POST['cur'] ?? ($data[$sec][$f['key']] ?? ''));
                        }
                    } else {
                        $data[$sec][$f['key']] = (string)($_POST['cur'] ?? ($data[$sec][$f['key']] ?? ''));
                    }
                } else {
                    $data[$sec][$f['key']] = fld_post($f);
                }
            }
            if ($sec === 'site') {                $tmpsocials = [];
                foreach ((array)($_POST['social_label'] ?? []) as $i => $lv) {
                    $lv = trim((string)$lv);
                    $ur = trim((string)($_POST['social_url'][$i] ?? ''));
                    if ($lv === '') continue;
                    $tmpsocials[] = ['label' => clean_text($lv, 20), 'url' => clean_text($ur, 200)];
                }
                $data['site']['socials'] = $tmpsocials;
                if (!save_identity_config($identityUpdates)) {
                    $m = '身份或 SMTP 配置无效，或 data/identity.php 写入失败';
                }
            }
            if ($m === '') $m = '已保存';
        } elseif ($do === 'save_item') {
            $t = (string)($_POST['type'] ?? '');
            if (isset($TYPES[$t]) && $TYPES[$t]['kind'] === 'list') {
                $id = (string)($_POST['id'] ?? '');
                $item = null; $idx = -1;
                foreach ($data[$t] as $k => $it) if (($it['id'] ?? '') === $id) { $item = $it; $idx = $k; break; }
                if ($item === null) $item = ['id' => nid(), 'created_at' => date('Y-m-d H:i:s')];
                foreach ($TYPES[$t]['fields'] as $f) {
                    if ($f['type'] === 'heading') continue;   // 分组标题不入库
                    if ($f['type'] === 'upload') {
                        $file = $_FILES['up'] ?? null;
                        $uploadStatus = is_array($file) ? (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
                        if ($uploadStatus !== UPLOAD_ERR_NO_FILE) {
                            if ($uploadStatus !== UPLOAD_ERR_OK) {
                                switch ($uploadStatus) {
                                    case UPLOAD_ERR_INI_SIZE:
                                    case UPLOAD_ERR_FORM_SIZE:
                                        $uploadError = '上传失败：文件超过服务器允许的大小。';
                                        break;
                                    case UPLOAD_ERR_PARTIAL:
                                        $uploadError = '上传失败：文件未完整上传，请重试。';
                                        break;
                                    case UPLOAD_ERR_NO_TMP_DIR:
                                        $uploadError = '上传失败：服务器临时目录不可用。';
                                        break;
                                    case UPLOAD_ERR_CANT_WRITE:
                                        $uploadError = '上传失败：服务器无法写入文件，请检查目录权限。';
                                        break;
                                    case UPLOAD_ERR_EXTENSION:
                                        $uploadError = '上传失败：服务器扩展中止了文件上传。';
                                        break;
                                    default:
                                        $uploadError = '上传失败：请重试或检查服务器上传配置。';
                                        break;
                                }
                                break;
                            }
                            $uploadReason = '';
                            $np = handle_upload($file, $f['dir'], $uploadReason);
                            if ($np !== null) {
                                $item[$f['key']] = $np;
                            } else {
                                $uploadError = '上传失败：' . $uploadReason;
                                break;
                            }
                        } elseif (!empty($f['allow_url'])) {
                            $url = trim((string)($_POST['resource_url'] ?? ''));
                            if ($url !== '') {
                                if (!valid_resource_url($url)) {
                                    $uploadError = 'URL 无效：请使用 http://、https:// 或站内路径（/开头）。';
                                    break;
                                }
                                $item[$f['key']] = $url;
                            } elseif (!isset($item[$f['key']])) {
                                $item[$f['key']] = (string)($_POST['cur'] ?? '');
                            }
                        } elseif (!isset($item[$f['key']])) {
                            $item[$f['key']] = (string)($_POST['cur'] ?? '');
                        }
                    } else {
                        $item[$f['key']] = fld_post($f);
                    }
                }
                if ($uploadError === '' && $t === 'downloads') {
                    if (trim((string)($item['title'] ?? '')) === '') {
                        $uploadError = '请填写文件名。';
                    } elseif (trim((string)($item['file'] ?? '')) === '') {
                        $uploadError = '请上传文件或填写文件 URL。';
                    }
                } elseif ($uploadError === '' && $t === 'gallery' && trim((string)($item['img'] ?? '')) === '') {
                    $uploadError = '请上传图片或填写图片 URL。';
                }
                if ($uploadError !== '') {
                    $m = $uploadError;
                } elseif ($idx >= 0) {
                    $data[$t][$idx] = $item;
                } else {
                    $data[$t][] = $item;
                    /* 新发布作品/随笔/图库/下载 → 自动生成一条动态（编辑不重复记） */
                    $autoMap = ['works' => '作品', 'essays' => '笔记', 'gallery' => '图库', 'downloads' => '下载'];
                    if (isset($autoMap[$t])) {
                        $nm = trim((string)($item['title'] ?? ''));
                        if ($nm === '') $nm = trim((string)($item['caption'] ?? ''));
                        if ($nm === '') $nm = trim((string)($item['file'] ?? ''));
                        if ($nm === '') $nm = '未命名';
                        $verb = $t === 'gallery' ? '上传了图库图片'
                              : ($t === 'downloads' ? '新增了下载资源' : '发布了' . $autoMap[$t]);
                        $txt = trim((string)($item['desc'] ?? ''));
                        if ($txt === '') $txt = trim((string)($item['excerpt'] ?? ''));
                        if ($txt === '') $txt = trim((string)($item['note'] ?? ''));
                        $data['updates'] = array_merge([[
                            'id'    => nid(),
                            'date'  => date('Y-m-d'),
                            'title' => $verb . '《' . $nm . '》',
                            'text'  => mb_substr($txt !== '' ? $txt : '内容已发布，欢迎查看。', 0, 100, 'UTF-8'),
                            // 定时内容的动态也跟着定时，别提前把惊喜抖出来
                            'publish_at' => (string)($item['publish_at'] ?? ''),
                        ]], $data['updates']);
                    }
                }
                if ($uploadError === '') $m = '已保存';
            }
        } elseif ($do === 'delete_item') {
            $t = (string)($_POST['type'] ?? ''); $id = (string)($_POST['id'] ?? '');
            if (isset($TYPES[$t]) && $TYPES[$t]['kind'] === 'list') {
                $removed = null;
                foreach ($data[$t] as $dix => $dx) {
                    if (($dx["id"] ?? "") === $id) {
                        admin_remember_undo(["kind" => "item", "type" => $t, "index" => $dix, "item" => $dx]);
                        $removed = $dx;
                        break;
                    }
                }
                $data[$t] = array_values(array_filter($data[$t], function ($x) use ($id) { return ($x['id'] ?? '') !== $id; }));
                if (is_array($removed)) {
                    require_once __DIR__ . '/../inc/trash.php';
                    trash_add($t, $removed, trash_label($t, $removed));
                    $m = '已移入回收站，7 天内可在「回收站」里恢复';
                } else {
                    $m = '条目不存在，可能已经被删除';
                }
            }
        } else {
            // 新模块（分析 / 装修 / 版本 / 备份）各自的 POST 处理
            $moduleResult = null;
            foreach (['admin_post_insight', 'admin_post_studio', 'admin_post_release', 'admin_post_backup', 'admin_post_music', 'admin_post_v3', 'admin_post_i18n'] as $fn) {
                if (!function_exists($fn)) continue;
                $handled = $fn($do, $data, $m);
                if ($handled !== null) { $moduleResult = $handled; break; }
            }
            $m = $moduleResult !== null ? $moduleResult : admin_misc_post($do, $data, $m);
        }
        $dataSaved = ($uploadError !== '' || $do === 'upgrade_run') ? true : save_data($data);
        if (!$dataSaved) {
            $m = '保存失败：data/ 目录不可写（文件级问题已自动绕过）。请在站点目录执行 sh fixperm.sh；若仍失败，在宝塔把 data/ 目录属主设为 www、权限 755 后重试。';
        }
        if ($dataSaved && in_array($do, ['save_item', 'save_settings'], true)) {
            // 内容或站点信息变了 → 顺手重写 sitemap.xml（生成失败不影响保存）
            if (is_file(__DIR__ . '/../inc/seo.php')) {
                require_once __DIR__ . '/../inc/seo.php';
                if (seo_base_url() !== '') @seo_generate($data);
            }
        }
        if ($dataSaved && $do === 'save_reply' && $replyCountBefore !== null) {
            foreach ($data['messages'] as $message) {
                if (($message['id'] ?? '') !== $replyToId || empty($message['email'])) continue;
                $replies = $message['replies'] ?? [];
            $reply = count($replies) > $replyCountBefore ? $replies[count($replies) - 1] : null;
            if (is_array($reply) && (string)($data['site']['mail_to_visitor'] ?? '1') === '1') {
                    $subject = '你的留言收到回复';
                    $body = "你的留言已收到站长回复。\n\n原留言：\n" . (string)($message['text'] ?? '') . "\n\n站长回复：\n" . (string)($reply['text'] ?? '') . "\n";
                    $html = notification_email_html($subject, '站长已经回复了你的留言。', [
                        '原留言' => (string)($message['text'] ?? ''),
                        '站长回复' => (string)($reply['text'] ?? ''),
                    ]);
                    if (!send_notification_email((string)$message['email'], $subject, $body, $html)) {
                        $mailStatus = smtp_notification_status();
                        $m = '回复已发布，但邮件通知发送失败：' . ($mailStatus !== '' ? $mailStatus : '请检查 SMTP 参数和服务器连接。');
                    }
                }
                break;
            }
        }
        header('Location: ' . $back . ($m !== '' ? '&msg=' . urlencode($m) : ''));
        exit;
    } else {
        require_once __DIR__ . '/../error.php';
        error_page(403, '登录状态已失效', '请回后台首页重新登录后再操作。', [
            ['href' => 'index.php', 'label' => '重新登录', 'primary' => true],
        ]);
        exit;
    }
}