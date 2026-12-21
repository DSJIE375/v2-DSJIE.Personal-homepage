<?php
/** POST 路由（留言/账号类动作见 post-misc.php 的 admin_misc_post） */
require_once __DIR__ . '/post-misc.php';
require_once __DIR__ . '/instant-save.php';
require_once __DIR__ . '/view-i18n.php';

$err = '';
if (isset($_GET['totp_cancel'])) {
    unset($_SESSION['totp_pending_user'], $_SESSION['totp_pending_at']);
    header('Location: index.php');
    exit;
}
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
    // 数组型参数拒绝：除已知多值字段外，任何字段传数组都直接拒，
    // 避免 (string) 强转把 "Array" 存进数据或触发警告变 500。
    $arrayOkKeys = ['ids', 'keys', 'tr', 'social_label', 'social_url', 'show_module', 'types', 'seo'];
    foreach ($_POST as $__k => $__v) {
        if (!is_array($__v)) continue;
        $badArray = !in_array($__k, $arrayOkKeys, true);
        if (!$badArray) {
            foreach ($__v as $__vv) {
                if (is_array($__vv)) {
                    if ($__k !== 'seo') { $badArray = true; break; }
                    foreach ($__vv as $__vvv) if (is_array($__vvv)) { $badArray = true; break 2; }
                }
            }
        }
        if ($badArray) {
            header('Location: index.php?p=overview&msg=' . urlencode('参数格式不对（字段「' . $__k . '」不接受数组），已拒绝保存。'));
            exit;
        }
    }
    unset($__k, $__v, $__vv, $__vvv);
    $do = (string)($_POST['do'] ?? '');

    // CSRF：跨站伪造的后台操作一律拦下。
    // 登录 / 退出不拦：登录页可能刚建立会话、浏览器也可能不发 Referer，
    // 此时还没有可用的令牌；登录本身有密码校验，进后台后所有动作仍然验令牌。
    if ($do !== '' && $do !== 'logout' && $do !== 'login' && !sec_csrf_valid()) {
        // 开关即时保存走 AJAX：回 JSON 让前端回滚开关，不整页跳转
        if ((string)($_POST['ajax'] ?? '') === '1') {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, private');
            http_response_code(403);
            echo json_encode(['ok' => false, 'msg' => '页面已过期，请刷新页面后重试'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $pback = preg_replace('/[^a-z]/', '', (string)($_POST['p'] ?? 'site'));
        if ($pback === '') $pback = 'site';
        header('Location: index.php?p=' . $pback . '&msg=' . urlencode('页面已过期，请刷新页面后重新提交'));
        exit;
    }

    if ($do === 'login_totp') {
        $pendingUser = (string)($_SESSION['totp_pending_user'] ?? '');
        $pendingAt = (int)($_SESSION['totp_pending_at'] ?? 0);
        $loginIp = function_exists('sec_client_ip') ? sec_client_ip() : (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $fails = function_exists('sec_rate_peek') ? sec_rate_peek('admin_login', $loginIp, 900) : 0;
        if ($pendingUser === '' || time() - $pendingAt > 300) {
            unset($_SESSION['totp_pending_user'], $_SESSION['totp_pending_at']);
            $err = '验证超时了，请重新登录。';
        } elseif ($fails >= 5) {
            admin_login_log_add(false, $pendingUser, '两步验证失败次数过多，已暂时锁定');
            $err = '失败次数太多了，这个 IP 已被暂时锁定，请 15 分钟后再试。';
        } else {
            $code = (string)($_POST['totp_code'] ?? '');
            $okCode = feat_totp_verify(feat_totp_secret(), $code) || feat_totp_use_recovery($code);
            if ($okCode) {
                if (function_exists('sec_rate_reset')) sec_rate_reset('admin_login', $loginIp);
                admin_login_log_add(true, $pendingUser, '两步验证通过');
                unset($_SESSION['totp_pending_user'], $_SESSION['totp_pending_at']);
                session_regenerate_id(true);
                $_SESSION['admin'] = true;
                header('Location: index.php?p=overview'); exit;
            }
            if (function_exists('sec_rate_hit')) sec_rate_hit('admin_login', $loginIp, 5, 900);
            admin_login_log_add(false, $pendingUser, '两步验证动态码不正确');
            $err = '动态码不正确。请填写 App 当前显示的 6 位码，或使用恢复码。';
        }
    } elseif ($do === 'login') {
        $loginUser = (string)($_POST['user'] ?? '');
        // 失败限流：同一 IP 15 分钟失败 5 次后暂时锁定（安全层 sec_rate_*；
        // IP 由 sec_client_ip 判定，只在可信代理后才采信转发头，不无条件信任 XFF）
        $loginIp = function_exists('sec_client_ip') ? sec_client_ip() : (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $fails = function_exists('sec_rate_peek') ? sec_rate_peek('admin_login', $loginIp, 900) : 0;
        if ($fails >= 5) {
            admin_login_log_add(false, $loginUser, '失败次数过多，已暂时锁定');
            $err = '登录失败次数太多了，这个 IP 已被暂时锁定，请 15 分钟后再试。';
        } elseif ((string)($_POST['login_mode'] ?? '') === 'code'
            && function_exists('feat_totp_enabled') && feat_totp_enabled()
            && hash_equals((string)admin_creds()['user'], $loginUser)
            && (feat_totp_verify(feat_totp_secret(), (string)($_POST['totp_code'] ?? ''))
                || feat_totp_use_recovery((string)($_POST['totp_code'] ?? '')))) {
            // 动态码登录：账号 + 6 位动态码（或恢复码），与密码登录二选一
            if (function_exists('sec_rate_reset')) sec_rate_reset('admin_login', $loginIp);
            admin_login_log_add(true, $loginUser, '动态码登录');
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            header('Location: index.php?p=overview'); exit;
        } elseif ((string)($_POST['login_mode'] ?? '') !== 'code'
            && admin_check($loginUser, (string)($_POST['pass'] ?? ''))) {
            // 密码登录：账号 + 密码直接进，不再叠加动态码
            if (function_exists('sec_rate_reset')) sec_rate_reset('admin_login', $loginIp);
            admin_login_log_add(true, $loginUser);
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            header('Location: index.php?p=overview'); exit;
        } else {
            if (function_exists('sec_rate_hit')) sec_rate_hit('admin_login', $loginIp, 5, 900);
            admin_login_log_add(false, $loginUser, '账号或密码不正确');
            $left = max(0, 5 - $fails - 1);
            $err = ((string)($_POST['login_mode'] ?? '') === 'code' ? '账号或动态码不正确' : '账号或密码不正确') . ($left > 0 ? '（再错 ' . $left . ' 次将暂时锁定 15 分钟）' : '（已达到上限，接下来 15 分钟无法登录）');
        }
    } elseif (!empty($_SESSION['admin']) && $do === 'upload_image') {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');
        $file = $_FILES['up'] ?? null;
        if (!is_array($file) || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            echo json_encode(['ok' => false, 'msg' => '图片没传上来，请重试或检查文件大小'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $reason = '';
        $path = handle_upload($file, 'uploads', $reason);
        if ($path === null) {
            echo json_encode(['ok' => false, 'msg' => '上传失败：' . $reason], JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo json_encode(['ok' => true, 'path' => $path], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    } elseif (!empty($_SESSION['admin'])) {
        // 主数据损坏时只放行恢复类动作（恢复备份/删备份/退出），其余一律拦下，
        // 避免拿空数据保存把站点清空；GET 侧 layout.php 会显示恢复页。
        $dataCorrupt = '';
        try {
            $data = load_data();
        } catch (DsjieStorageException $e) {
            $dataCorrupt = $e->getMessage();
            $data = ['site' => [], 'about' => [], 'works' => [], 'essays' => [],
                     'gallery' => [], 'downloads' => [], 'messages' => [],
                     'updates' => [], 'friends' => [], '_sort_modes' => []];
            if (!in_array($do, ['backup_restore', 'backup_delete', 'logout'], true)) {
                if ((string)($_POST['ajax'] ?? '') === '1') {
                    header('Content-Type: application/json; charset=utf-8');
                    header('Cache-Control: no-store, private');
                    http_response_code(500);
                    echo json_encode(['ok' => false, 'msg' => '保存失败：站点数据文件已损坏，未覆盖数据，已恢复原设置。'], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                header('Location: index.php?p=backup&msg=' . urlencode('站点数据文件已损坏，本次操作已中止且未覆盖数据。请在恢复页从备份恢复。'));
                exit;
            }
        }
        // 本次编辑的基准快照：保存时与最新数据三方合并，期间新到的留言不被盖掉
        $dataBase = $data;
        $GLOBALS['admin_data_base'] = $dataBase;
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

        if ($do === 'instant_save') {
            // 开关/单选/下拉即时保存：只存被切换的一项（见 instant-save.php）
            $m = admin_instant_save($data);
        } elseif ($do === 'quick_update') {
            // 概览页快速发动态：一句话直接生成一条已发布动态
            $quickText = clean_text((string)($_POST['quick_text'] ?? ''), 300);
            // 防双击/重复提交：2 分钟内已有完全相同的一条，就当重复提交忽略
            $quickDup = false;
            if ($quickText !== '') {
                foreach ((array)($data['updates'] ?? []) as $row) {
                    if (!is_array($row) || (string)($row['title'] ?? '') !== $quickText) continue;
                    $ts = strtotime((string)($row['created_at'] ?? ''));
                    if ($ts !== false && time() - $ts < 120) { $quickDup = true; break; }
                }
            }
            if ($quickText === '') {
                $m = '先写一句话，再点发布';
            } elseif ($quickDup) {
                $m = '该动态已发布，重复提交已忽略。';
            } else {
                $quickItem = [
                    'id' => nid(),
                    'date' => date('Y-m-d'),
                    'title' => $quickText,
                    'text' => '',
                    'tags' => '',
                    'publish_at' => '',
                    'status' => 'published',
                    'created_at' => date('Y-m-d H:i:s'),
                ];
                $data['updates'] = array_merge([$quickItem], (array)($data['updates'] ?? []));
                $GLOBALS['feat_notify_queue'][] = ['updates', $quickItem];
                $m = '动态已发布，刷新前台即可看到' . trunc_note_for([['动态内容', $_POST['quick_text'] ?? '', 300]]);
            }
        } elseif ($do === 'save_sort_mode') {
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
                $rank = static function (array $row): int {
                    return !empty($row['pinned']) ? 2 : (!empty($row['featured']) ? 1 : 0);
                };
                if ($index !== null && isset($rows[$next])
                    && $rank($rows[$index]) === $rank($rows[$next])) {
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
        } elseif ($do === 'toggle_featured') {
            $t = (string)($_POST['type'] ?? '');
            $id = (string)($_POST['id'] ?? '');
            if (in_array($t, content_sort_types(), true)) {
                $found = false;
                $wasFeatured = false;
                foreach ($data[$t] as $i => $row) {
                    if (($row['id'] ?? '') !== $id) continue;
                    $wasFeatured = !empty($row['featured']);
                    $data[$t][$i]['featured'] = $wasFeatured ? 0 : 1;
                    $found = true;
                    break;
                }
                if ($found) {
                    $data[$t] = ordered_content_items($data, $t);
                    $m = $wasFeatured ? '已取消精选' : '已设置精选';
                } else {
                    $m = '条目不存在';
                }
            } else {
                $m = '精选设置无效';
            }
        } elseif ($do === 'save_settings') {
            $sec = ($p === 'about') ? 'about' : 'site';
            $dataBeforeSettings = $data;
            $GLOBALS['fld_errors'] = [];
            $GLOBALS['fld_truncated'] = [];
            $identityUpdates = [];
            $skipApp = $sec === 'site' && admin_module_hidden($data, 'app');
            foreach ($TYPES[$sec]['fields'] as $f) {
                if (in_array($f['type'], ['heading', 'static'], true)) continue;   // 分组标题/只读展示不入库
                // App 模块被隐藏时表单里没有这些字段，跳过以免把已有设置清空
                if ($skipApp && in_array($f['key'], ['app_title', 'app_version', 'app_intro', 'app_use', 'app_file', 'app_size'], true)) continue;
                if ($sec === 'site' && in_array($f['key'], ['master_qq', 'master_pwd', 'mail_notify_to', 'mail_from', 'smtp_host', 'smtp_port', 'smtp_secure', 'smtp_username', 'smtp_password'], true)) {
                    $value = fld_post($f);
                    // 密码类字段留空 = 保持原值不变（表单不回显）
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
            if ($sec === 'site' && empty($GLOBALS['fld_errors'])) {                $tmpsocials = [];
                foreach ((array)($_POST['social_label'] ?? []) as $i => $lv) {
                    $lv = trim((string)$lv);
                    $ur = trim((string)($_POST['social_url'][$i] ?? ''));
                    if ($lv === '') continue;
                    if ($ur !== '' && safe_link_url($ur, true) === '') {
                        $GLOBALS['fld_errors'][] = '社交账号「' . clean_text($lv, 20) . '」的链接不安全或格式不对：只允许 https://、http://、mailto: 或站内路径，已拒绝保存。';
                        continue;
                    }
                    $tmpsocials[] = ['label' => clean_text($lv, 20), 'url' => $ur === '' ? '' : safe_link_url($ur, true)];
                }
                $data['site']['socials'] = $tmpsocials;
                // 身份配置只保存站长相关字段；内置身份不经后台保存（校验没过不落盘）
                $identityBefore = identity_config();
                if (!empty($GLOBALS['fld_errors'])) {
                    // 下面统一回滚并报错
                } elseif (!save_identity_config($identityUpdates)) {
                    $m = '身份或 SMTP 配置无效，或 data/identity.php 写入失败';
                } else {
                    // QQ 与口令缺一不可，缺了明确提示，避免「填了 QQ 却没标签」摸不着头脑
                    $warn = [];
                    if (trim((string)($identityUpdates['master_qq'] ?? '')) !== ''
                        && trim((string)($identityUpdates['master_pwd'] ?? '')) === ''
                        && trim((string)($identityBefore['master_pwd_hash'] ?? '')) === '') {
                        $warn[] = '站长口令还没填，「站长」标签暂时不会显示';
                    }
                    if ($warn) $m = '已保存，但' . implode('；', $warn) . '，在「留言身份（高级）」里补上口令再保存即可';
                }
            }
            if (!empty($GLOBALS['fld_errors'])) {
                $data = $dataBeforeSettings;
                $m = implode(' ', array_values(array_unique((array)$GLOBALS['fld_errors'])));
            } elseif ($m === '') {
                $m = '已保存，刷新前台即可看到新内容';
            }
            if (empty($GLOBALS['fld_errors']) && fld_truncated_note() !== '') {
                $m .= ' ' . fld_truncated_note();
            }
        } elseif ($do === 'save_item') {
            $t = (string)($_POST['type'] ?? '');
            if (isset($TYPES[$t]) && $TYPES[$t]['kind'] === 'list') {
                $id = (string)($_POST['id'] ?? '');
                $item = null; $idx = -1; $oldItem = null;
                foreach ($data[$t] as $k => $it) if (($it['id'] ?? '') === $id) { $item = $it; $oldItem = $it; $idx = $k; break; }
                if ($item === null) $item = ['id' => nid(), 'created_at' => date('Y-m-d H:i:s')];
                $GLOBALS['fld_errors'] = [];
                $GLOBALS['fld_truncated'] = [];
                foreach ($TYPES[$t]['fields'] as $f) {
                    if (in_array($f['type'], ['heading', 'static'], true)) continue;   // 分组标题/只读展示不入库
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
                // 字段校验（日期/定时/链接/数组）没过：拒绝保存，输入原样保留在表单
                if ($uploadError === '' && !empty($GLOBALS['fld_errors'])) {
                    $uploadError = implode(' ', array_values(array_unique((array)$GLOBALS['fld_errors'])));
                }
                // 友链改了网址：旧检测状态作废，回到「未检测」，避免新地址背旧结论
                if ($t === 'friends' && is_array($oldItem)
                    && trim((string)($oldItem['url'] ?? '')) !== trim((string)($item['url'] ?? ''))) {
                    unset($item['link_status'], $item['last_checked'], $item['http_code'], $item['link_error']);
                }
                // 站长编辑保存过 = 不再是原样示例，摘掉示例标记，一键清空不会误伤
                if ($idx >= 0) unset($item['_sample']);
                /* 存草稿 / 发布：草稿写 status=draft + publish_at 远未来哨兵，
                   前台已有的定时过滤会把草稿挡在前台/搜索/RSS 之外 */
                $saveMode = (string)($_POST['save_mode'] ?? 'publish');
                $isDraft = $saveMode === 'draft';
                $titleKey = ['gallery' => 'caption', 'friends' => 'name'][$t] ?? 'title';
                if ($uploadError === '' && !$isDraft && trim((string)($item[$titleKey] ?? '')) === '') {
                    $uploadError = '还差一步：请先填写' . ($t === 'gallery' ? '图片说明' : ($t === 'friends' ? '名称' : ($t === 'downloads' ? '文件名' : '标题'))) . '，再点发布（也可以先存草稿）。';
                }
                if ($uploadError === '' && !$isDraft && $t === 'downloads' && trim((string)($item['file'] ?? '')) === '') {
                    $uploadError = '请上传文件或填写文件链接后再发布，也可以先存为草稿。';
                }
                if ($uploadError === '' && !$isDraft && $t === 'gallery' && trim((string)($item['img'] ?? '')) === '') {
                    $uploadError = '请上传图片、填写图片链接或从媒体库选择图片后再发布。';
                }
                if ($uploadError === '' && $t === 'essays' && trim((string)($item['excerpt'] ?? '')) === '' && trim((string)($item['content'] ?? '')) !== '') {
                    $item['excerpt'] = admin_auto_excerpt((string)$item['content']);
                }
                if ($uploadError === '') {
                    if ($isDraft) {
                        $plan = trim((string)($item['publish_at'] ?? ''));
                        if ($plan !== '' && $plan !== ADMIN_DRAFT_PUBLISH_AT) $item['publish_at_plan'] = $plan;
                        $item['status'] = 'draft';
                        $item['publish_at'] = ADMIN_DRAFT_PUBLISH_AT;
                    } else {
                        $item['status'] = 'published';
                        if ((string)($item['publish_at'] ?? '') === ADMIN_DRAFT_PUBLISH_AT) {
                            $item['publish_at'] = (string)($item['publish_at_plan'] ?? '');
                        }
                        unset($item['publish_at_plan']);
                    }
                }
                // 防双击/重复提交：新建时 2 分钟内已有标题+正文完全相同的一条，
                // 当重复提交忽略（不建第二条、不重复发订阅邮件）
                $dupItem = null;
                if ($uploadError === '' && $idx < 0) {
                    $fp = static function (array $row): string {
                        $parts = [];
                        foreach (['title', 'caption', 'name', 'content', 'desc', 'text', 'excerpt', 'img', 'file', 'url'] as $k) {
                            $parts[] = trim((string)($row[$k] ?? ''));
                        }
                        return implode("\0", $parts);
                    };
                    $myFp = $fp($item);
                    if (trim(str_replace("\0", '', $myFp)) !== '') {
                        foreach ((array)$data[$t] as $row) {
                            if (!is_array($row) || $fp($row) !== $myFp) continue;
                            $ts = strtotime((string)($row['created_at'] ?? ''));
                            if ($ts !== false && time() - $ts < 120) { $dupItem = $row; break; }
                        }
                    }
                }
                if ($uploadError !== '') {
                    $m = $uploadError;
                    // 校验没过：把刚填的内容暂存，回到表单时原样填回，不用重打
                    $_SESSION['admin_old'] = ['type' => $t, 'id' => $id, 'item' => $item];
                    $back = 'index.php?p=' . $t . '&act=' . ($id !== '' ? 'edit&id=' . rawurlencode($id) : 'new');
                } elseif ($dupItem !== null) {
                    $item = $dupItem;
                    $m = '该内容已保存，重复提交已忽略。';
                    $back .= '&saved=' . $t . ':' . rawurlencode((string)$item['id']);
                } elseif ($idx >= 0) {
                    if (is_array($oldItem)) feat_version_record($t, $oldItem);
                    $data[$t][$idx] = $item;
                    // 草稿转发布也通知订阅者（同一条只通知一次，内部防重复）
                    if (!$isDraft && (string)($oldItem['status'] ?? '') === 'draft') {
                        $GLOBALS['feat_notify_queue'][] = [$t, $item];
                    }
                } else {
                    $data[$t][] = $item;
                    /* 新发布作品/笔记/图库/下载 → 自动生成一条动态（草稿不生成，编辑不重复记） */
                    $autoMap = ['works' => '作品', 'essays' => '笔记', 'gallery' => '图库', 'downloads' => '下载'];
                    if (!$isDraft && isset($autoMap[$t])) {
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
                            'status' => 'published',
                        ]], $data['updates']);
                    }
                }
                if ($uploadError === '' && $idx < 0 && !$isDraft && $dupItem === null) {
                    $GLOBALS['feat_notify_queue'][] = [$t, $item];
                }
                if ($uploadError === '' && $dupItem === null) {
                    $stateNow = admin_item_state($item);
                    $m = $isDraft
                        ? '已存草稿，只有后台能看到，前台不会显示'
                        : ($stateNow === 'scheduled'
                            ? '已保存，将于 ' . (string)($item['publish_at'] ?? '') . ' 自动在前台上线'
                            : '已发布，刷新前台即可看到');
                    if (fld_truncated_note() !== '') $m .= ' ' . fld_truncated_note();
                    $back .= '&saved=' . $t . ':' . rawurlencode((string)$item['id']);
                }
            }
        } elseif ($do === 'delete_item') {
            $t = (string)($_POST['type'] ?? ''); $id = (string)($_POST['id'] ?? '');
            if (isset($TYPES[$t]) && $TYPES[$t]['kind'] === 'list') {
                $removed = null;
                $removedIdx = -1;
                foreach ($data[$t] as $dix => $dx) {
                    if (($dx["id"] ?? "") === $id) { $removed = $dx; $removedIdx = $dix; break; }
                }
                if (is_array($removed)) {
                    require_once __DIR__ . '/../inc/trash.php';
                    // 先确认回收站写成功再删：写失败就保留条目，不报假成功
                    if (trash_add($t, $removed, trash_label($t, $removed)) === '') {
                        $m = '删除失败：回收站写入失败（data/trash.json 可能已损坏或目录不可写），条目已保留，没有删除。';
                    } else {
                        admin_remember_undo(["kind" => "item", "type" => $t, "index" => $removedIdx, "item" => $removed]);
                        $data[$t] = array_values(array_filter($data[$t], function ($x) use ($id) { return ($x['id'] ?? '') !== $id; }));
                        $m = '已移入回收站，7 天内可在「回收站」里恢复';
                    }
                } else {
                    $m = '条目不存在，可能已经被删除';
                }
            }
        } elseif ($do === 'copy_item') {
            $t = (string)($_POST['type'] ?? ''); $id = (string)($_POST['id'] ?? '');
            $m = '条目不存在，可能已经被删除';
            if (isset($TYPES[$t]) && $TYPES[$t]['kind'] === 'list') {
                foreach ((array)$data[$t] as $row) {
                    if (($row['id'] ?? '') !== $id) continue;
                    $copy = $row;
                    $copy['id'] = nid();
                    $copy['created_at'] = date('Y-m-d H:i:s');
                    foreach (['title', 'caption', 'name'] as $tk) {
                        if (!empty($copy[$tk])) { $copy[$tk] = mb_substr((string)$copy[$tk], 0, 90, 'UTF-8') . '（副本）'; break; }
                    }
                    unset($copy['_sample']);
                    $copy['status'] = 'draft';
                    $copy['publish_at'] = ADMIN_DRAFT_PUBLISH_AT;
                    unset($copy['pinned'], $copy['featured']);
                    $data[$t][] = $copy;
                    $m = '已复制一份为草稿，改好后点发布即可上线';
                    break;
                }
            }
        } elseif ($do === 'media_upload') {
            $files = $_FILES['media_files'] ?? null;
            $okN = 0; $failMsgs = [];
            if (is_array($files) && isset($files['name']) && is_array($files['name'])) {
                foreach ($files['name'] as $i => $nm) {
                    if ((int)($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
                    $one = ['name' => $nm, 'type' => $files['type'][$i] ?? '', 'tmp_name' => $files['tmp_name'][$i] ?? '',
                            'error' => $files['error'][$i] ?? UPLOAD_ERR_NO_FILE, 'size' => $files['size'][$i] ?? 0];
                    $reason = '';
                    $path = handle_upload($one, 'uploads', $reason);
                    if ($path !== null) $okN++; else $failMsgs[] = basename((string)$nm) . '：' . $reason;
                }
            }
            $m = $okN > 0 ? '已上传 ' . $okN . ' 个文件到媒体库' : '没有文件上传成功';
            if ($failMsgs) $m .= '；失败：' . implode('；', array_slice($failMsgs, 0, 3));
        } elseif ($do === 'media_delete') {
            $m = admin_media_delete($data, (string)($_POST['rel'] ?? ''));
        } elseif ($do === 'media_clean_unused') {
            $n = 0;
            foreach (admin_media_list($data) as $row) {
                if ($row['used'] || empty($row['deletable'])) continue; // 旧目录补录只显示不删
                if (strpos(admin_media_delete($data, $row['rel']), '已删除') === 0) $n++;
            }
            $m = $n > 0 ? '已清理 ' . $n . ' 个未引用文件' : '没有可清理的未引用文件';
        } elseif ($do === 'save_modules') {
            $show = array_map('strval', (array)($_POST['show_module'] ?? []));
            $hidden = array_values(array_diff(array_keys(admin_hideable_modules()), $show));
            $data['site']['admin_hidden_modules'] = implode(',', $hidden);
            $m = '已保存模块显示设置，导航已更新（数据未删除，随时可重新打开）';
        } elseif ($do === 'setup_checklist_hide') {
            $data['site']['setup_checklist_hidden'] = '1';
            $m = '开站清单已关闭，概览页底部可重新打开';
        } elseif ($do === 'setup_checklist_show') {
            $data['site']['setup_checklist_hidden'] = '0';
            $m = '开站清单已重新打开';
        } elseif ($do === 'clear_samples') {
            // 一键清空示例：只删 admin_is_sample_item 命中的原样示例，逐条进回收站可恢复
            require_once __DIR__ . '/../inc/trash.php';
            $cleared = 0;
            $trashFailed = 0;
            foreach (admin_sample_items($data) as $type => $rows) {
                $ids = [];
                foreach ($rows as $row) {
                    // 回收站写成功才删：写失败的示例原样保留，不报假成功
                    if (trash_add($type, $row, trash_label($type, $row)) === '') {
                        $trashFailed++;
                        continue;
                    }
                    $ids[(string)($row['id'] ?? '')] = true;
                    $cleared++;
                }
                $data[$type] = array_values(array_filter((array)$data[$type], static function ($x) use ($ids, $type) {
                    return !is_array($x) || !isset($ids[(string)($x['id'] ?? '')]) || !admin_is_sample_item($type, $x);
                }));
            }
            if ($trashFailed > 0) {
                $m = ($cleared > 0 ? '已清空 ' . $cleared . ' 条示例并移入回收站；' : '')
                    . '另有 ' . $trashFailed . ' 条回收站写入失败，已保留未删（data/trash.json 可能已损坏或目录不可写），修好后再点一次清空。';
            } else {
                $m = $cleared > 0
                    ? '已清空 ' . $cleared . ' 条示例内容，已移入回收站，7 天内可在「回收站」里恢复'
                    : '没有找到示例内容，可能已经清过了';
            }
        } elseif ($do === 'loginlog_clear') {
            $f = admin_login_log_file();
            $m = (!is_file($f) || @unlink($f)) ? '已清空登录日志' : '清空失败：data/ 目录不可写';
        } elseif ($do === 'health_fix') {
            $m = admin_health_fix((string)($_POST['fix'] ?? ''));
        } else {
            // 新模块（分析 / 装修 / 版本 / 备份）各自的 POST 处理
            // 辅助数据文件损坏/锁失败时明确报错停手，不拿空数据写回清空
            try {
                $moduleResult = null;
                foreach (['admin_post_insight', 'admin_post_studio', 'admin_post_release', 'admin_post_backup', 'admin_post_music', 'admin_post_v3', 'admin_post_i18n', 'admin_post_features'] as $fn) {
                    if (!function_exists($fn)) continue;
                    $handled = $fn($do, $data, $m);
                    if ($handled !== null) { $moduleResult = $handled; break; }
                }
                $m = $moduleResult !== null ? $moduleResult : admin_misc_post($do, $data, $m);
            } catch (DsjieStorageException $e) {
                $data = $dataBase; // 本次改动整体放弃，避免半成品落盘
                $GLOBALS['feat_notify_queue'] = [];
                $uploadError = 'storage';
                $m = '操作失败：' . $e->getMessage() . '（原数据已保留，没有被清空，请从备份恢复该文件后再试）';
            }
        }
        // 锁内重读 + 三方合并保存：编辑期间新到的留言/回复、另一标签页改动不被旧快照覆盖。
        // backup_restore 已直接写回数据文件，这里不能再拿旧快照保存盖掉恢复结果。
        $dataSaved = true;
        if ($uploadError === '' && !in_array($do, ['upgrade_run', 'backup_restore'], true)) {
            try {
                [$dataSaved, $data] = save_data_merged($dataBase, $data);
            } catch (DsjieStorageException $e) {
                $dataSaved = false;
                $m = '保存失败：' . $e->getMessage() . '（没有覆盖现有数据）';
            }
        }
        if (!$dataSaved && strpos($m, '保存失败') !== 0) {
            $m = '保存失败：data/ 目录不可写。请在站点目录执行 sh fixperm.sh；仍失败时，请将 data/ 属主设为 www、权限设为 755 后重试。';
        }
        // 回收站恢复：内容保存成功后才删回收站记录，保存失败记录保留可重试
        if ($dataSaved && !empty($GLOBALS['trash_pending_drop'])) {
            require_once __DIR__ . '/../inc/trash.php';
            trash_drop((string)$GLOBALS['trash_pending_drop']);
            unset($GLOBALS['trash_pending_drop']);
        }
        if ($dataSaved && !empty($GLOBALS['feat_notify_queue'])) {
            foreach ($GLOBALS['feat_notify_queue'] as $nq) {
                try { feat_notify_subscribers((string)$nq[0], (array)$nq[1]); } catch (Throwable $e) { /* 通知失败不影响保存 */ }
            }
            $GLOBALS['feat_notify_queue'] = [];
        }
        if ($dataSaved && in_array($do, ['save_item', 'save_settings'], true)) {
            // 内容或站点信息变了 → 顺手重写 sitemap.xml（生成失败不影响保存）
            if (is_file(__DIR__ . '/../inc/seo.php')) {
                require_once __DIR__ . '/../inc/seo.php';
                if (seo_base_url() !== '') @seo_generate($data);
            }
        }
        if ($dataSaved && $do === 'gb_review' && !empty($GLOBALS['gb_approve_mail'])
            && (string)($data['site']['mail_to_visitor'] ?? '1') === '1') {
            $am = (array)$GLOBALS['gb_approve_mail'];
            if (filter_var((string)($am['to'] ?? ''), FILTER_VALIDATE_EMAIL)) {
                $subject = '留言回复通知';
                $body = "您的留言收到一条新回复。\n\n原留言：\n" . (string)$am['original'] . "\n\n回复内容：\n" . (string)$am['reply'] . "\n";
                $html = notification_email_html($subject, '您的留言收到一条新回复。', [
                    '原留言' => (string)$am['original'], '回复内容' => (string)$am['reply'],
                ]);
                if (!send_notification_email((string)$am['to'], $subject, $body, $html)) {
                    $m .= '（但通知邮件没发出去，去「邮件通知」页看诊断）';
                }
            }
            $GLOBALS['gb_approve_mail'] = null;
        }
        if ($dataSaved && $do === 'save_reply' && $replyCountBefore !== null) {
            foreach ($data['messages'] as $message) {
                if (($message['id'] ?? '') !== $replyToId || empty($message['email'])) continue;
                $replies = $message['replies'] ?? [];
            $reply = count($replies) > $replyCountBefore ? $replies[count($replies) - 1] : null;
            if (is_array($reply) && (string)($data['site']['mail_to_visitor'] ?? '1') === '1') {
                    $subject = '留言回复通知';
                    $body = "站长已回复您的留言。\n\n原留言：\n" . (string)($message['text'] ?? '') . "\n\n站长回复：\n" . (string)($reply['text'] ?? '') . "\n";
                    $html = notification_email_html($subject, '站长已回复您的留言。', [
                        '原留言' => (string)($message['text'] ?? ''),
                        '站长回复' => (string)($reply['text'] ?? ''),
                    ]);
                    if (!send_notification_email((string)$message['email'], $subject, $body, $html)) {
                        $mailDiag = smtp_last_error_text();
                        $m = '回复已发布，但邮件通知发送失败：' . ($mailDiag !== '' ? $mailDiag : '请到「邮件通知」页看最近一次发信诊断。');
                    }
                }
                break;
            }
        }
        // 开关即时保存：回 JSON（ok 决定前端保留还是回滚开关状态），不整页跳转
        if ((string)($_POST['ajax'] ?? '') === '1') {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, private');
            $ok = $dataSaved && admin_flash_type($m) !== 'err';
            if (!$ok) http_response_code(422);
            echo json_encode(['ok' => $ok, 'msg' => $m !== '' ? $m : '已保存'], JSON_UNESCAPED_UNICODE);
            exit;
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