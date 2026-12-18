<?php
/** 留言回复 / 删除 与 账号维护 类 POST 动作（由 post-router.php 分发调用） */
/** 删除撤销：记录最近一次删除，5 分钟内可撤销 */
function admin_remember_undo(array $p): void { $p['ts'] = time(); $_SESSION['admin_undo'] = $p; }
function admin_undo_valid() { $u = $_SESSION['admin_undo'] ?? null; if (!is_array($u) || time() - (int)($u['ts'] ?? 0) > 300) return null; return $u; }
function admin_undo_html(string $msg, string $pnow): string { if (admin_undo_valid() === null || strpos($msg, '删除') === false) return ''; return '<form method="post" class="undof"><input type="hidden" name="do" value="undo_delete"><input type="hidden" name="p" value="' . e($pnow) . '"><button class="mini undob" type="submit">撤销删除</button></form>'; }
function admin_misc_post(string $do, array &$data, string $m): string {
    if ($do === 'delete_msg') {
        $id = (string)($_POST['id'] ?? '');
        $found = null; $foundIdx = -1;
        foreach (array_values($data['messages']) as $mix => $mx) {
            if (($mx['id'] ?? '') === $id) { $found = $mx; $foundIdx = $mix; break; }
        }
        if (!is_array($found)) {
            $m = '留言不存在，可能已经被删除';
        } else {
            require_once __DIR__ . '/../inc/trash.php';
            // 先确认回收站写成功再删：写失败就保留留言，不报假成功
            if (trash_add('messages', $found, trash_label('messages', $found)) === '') {
                $m = '删除失败：回收站写入失败（data/trash.json 可能已损坏或目录不可写），留言已保留，没有删除。';
            } else {
                admin_remember_undo(['kind' => 'msg', 'index' => $foundIdx, 'item' => $found]);
                $data['messages'] = array_values(array_filter($data['messages'], function ($x) use ($id) { return ($x['id'] ?? '') !== $id; }));
                $m = '留言已移入回收站，7 天内可恢复';
            }
        }
    } elseif ($do === 'save_reply') {
        $mid = (string)($_POST['msg_id'] ?? '');
        $txt = clean_text((string)($_POST['reply'] ?? ''), 200);
        if ($txt === '') {
            $m = '回复内容不能为空，先写点什么再点回复。';
        } else {
            $mq = trim((string)(identity_config()['master_qq'] ?? ''));
            $qv = $mq !== '' ? $mq : ('站长 ' . admin_creds()['user']);
            $done = false; $dup = false;
            foreach ($data['messages'] as $k => $mm) {
                if (($mm['id'] ?? '') !== $mid) continue;
                // 防双击：同一条留言下 2 分钟内已有完全相同的站长回复就不再建第二条
                foreach ((array)($mm['replies'] ?? []) as $r) {
                    if ((string)($r['text'] ?? '') !== $txt || (string)($r['qq'] ?? '') !== $qv) continue;
                    $ts = strtotime((string)($r['time'] ?? ''));
                    if ($ts !== false && time() - $ts < 120) { $dup = true; break; }
                }
                if ($dup) break;
                $reply = [
                    'id' => nid(), 'qq' => $qv, 'role' => 'master',
                    'email' => '', 'text' => $txt, 'time' => now_str(),
                ];
                $data['messages'][$k]['replies'][] = set_guestbook_role($reply, 'master');
                $done = true;
                break;
            }
            $m = $dup ? '这条回复刚刚已经发布过了，重复提交已忽略，没有发第二条。'
                : ($done ? '回复已发布，访客刷新留言板即可看到'
                         : '回复失败：这条留言不存在，可能已经被删除。');
        }
    } elseif ($do === 'delete_reply') {
        $mid = (string)($_POST['msg_id'] ?? ''); $rid = (string)($_POST['rid'] ?? '');
        $done = false;
        foreach ($data['messages'] as $k => $mm) {
            if (($mm['id'] ?? '') === $mid) {
                $rraw = array_values($mm['replies'] ?? []); foreach ($rraw as $rix => $rx) { if (($rx['id'] ?? '') === $rid) { admin_remember_undo(['kind' => 'reply', 'msg' => $mid, 'index' => $rix, 'item' => $rx]); $done = true; break; } }
                if ($done) $data['messages'][$k]['replies'] = array_values(array_filter($mm['replies'] ?? [], function ($x) use ($rid) { return ($x['id'] ?? '') !== $rid; }));
            }
        }
        $m = $done ? '回复已删除' : '回复不存在，可能已经被删除';
    } elseif ($do === 'gb_link_review_save') {
        $data['site']['guestbook_link_review'] = (string)($_POST['guestbook_link_review'] ?? '0') === '1' ? '1' : '0';
        $m = $data['site']['guestbook_link_review'] === '1'
            ? '已开启：带链接的留言先审核再公开' : '已关闭：带链接的留言直接公开（垃圾评分拦截仍生效）';
    } elseif ($do === 'gb_review') {
        // 留言审核队列：通过 = 公开（回复通过后补发访客通知邮件）；拒绝 = 移入回收站/删回复
        $id = (string)($_POST['id'] ?? '');
        $rid = (string)($_POST['rid'] ?? '');
        $approve = (string)($_POST['status'] ?? '') === 'approved';
        $done = false;
        foreach ($data['messages'] as $k => $mm) {
            if (($mm['id'] ?? '') !== $id) continue;
            if ($rid === '') {
                if ($approve) {
                    $data['messages'][$k]['status'] = 'approved';
                    unset($data['messages'][$k]['review_reason'], $data['messages'][$k]['spam_score']);
                    $m = '留言已通过，前台已经能看到了';
                } else {
                    require_once __DIR__ . '/../inc/trash.php';
                    if (trash_add('messages', $mm, trash_label('messages', $mm)) === '') {
                        $m = '拒绝失败：回收站写入失败（data/trash.json 可能已损坏或目录不可写），留言已保留，没有删除。';
                    } else {
                        unset($data['messages'][$k]);
                        $data['messages'] = array_values($data['messages']);
                        $m = '留言已拒绝，移入回收站（7 天内可恢复）';
                    }
                }
                $done = true;
            } else {
                foreach ((array)($mm['replies'] ?? []) as $rk => $r) {
                    if (($r['id'] ?? '') !== $rid) continue;
                    if ($approve) {
                        $data['messages'][$k]['replies'][$rk]['status'] = 'approved';
                        unset($data['messages'][$k]['replies'][$rk]['review_reason'], $data['messages'][$k]['replies'][$rk]['spam_score']);
                        $GLOBALS['gb_approve_mail'] = ['to' => (string)($mm['email'] ?? ''),
                            'original' => (string)($mm['text'] ?? ''), 'reply' => (string)($r['text'] ?? '')];
                        $m = '回复已通过，前台已经能看到了';
                    } else {
                        unset($data['messages'][$k]['replies'][$rk]);
                        $data['messages'][$k]['replies'] = array_values($data['messages'][$k]['replies']);
                        $m = '回复已拒绝并删除';
                    }
                    $done = true;
                    break;
                }
            }
            break;
        }
        if (!$done) $m = '这条留言/回复不存在，可能已经被处理了';
    } elseif ($do === 'save_spamwords') {
        $words = preg_split('/\r?\n/', (string)($_POST['spamwords'] ?? ''));
        $m = spam_save_custom_words((array)$words) ? '垃圾词已保存，新留言会按新规则过滤' : '保存失败：data/ 目录不可写';
    } elseif ($do === 'save_account') {
        $u = clean_text((string)($_POST['user'] ?? ''), 30);
        $p1 = (string)($_POST['pass1'] ?? ''); $p2 = (string)($_POST['pass2'] ?? '');
        if ($u === '') $m = '用户名不能为空';
        elseif ($p1 !== '' && $p1 !== $p2) $m = '两次输入的新密码不一致，请重新输入';
        elseif ($p1 !== '' && mb_strlen($p1, 'UTF-8') < 6) $m = '新密码太短了，至少 6 位。正式使用建议设长一点';
        else {
            // 锁内重读合并：保留两步验证密钥/恢复码等其它键，改账号密码不清掉；
            // admin.json 损坏时拒绝覆盖，避免把两步验证一并清掉。
            try {
                $ok = DsjieStorage::withLock(ADMIN_FILE, static function () use ($u, $p1) {
                    $j = DsjieStorage::readJson(ADMIN_FILE, []);
                    if (!is_array($j)) $j = [];
                    $j['user'] = $u;
                    if ($p1 !== '') {
                        $j['pass_hash'] = password_hash($p1, PASSWORD_DEFAULT);
                        unset($j['pass']);
                    } elseif (empty($j['pass_hash']) && !isset($j['pass'])) {
                        $c = admin_creds();
                        if ($c['hash']) $j['pass_hash'] = $c['hash']; else $j['pass'] = $c['plain'];
                    }
                    return DsjieStorage::writeJson(ADMIN_FILE, $j);
                });
                $m = $ok ? '账号已更新，下次登录用新账号密码' : '保存失败：data/ 目录不可写。请执行 sh fixperm.sh 后重试。';
            } catch (DsjieStorageException $e) {
                $m = '保存失败：' . $e->getMessage() . '（账号文件已保留，没有覆盖）';
            }
        }
    }
    if ($do === 'undo_delete') {
        global $TYPES;
        $u = admin_undo_valid(); $ok = false;
        if ($u !== null) {
            if (($u['kind'] ?? '') === 'item' && isset($TYPES[$u['type']]) && $TYPES[$u['type']]['kind'] === 'list') {
                $a = array_values($data[$u['type']]); $i = max(0, min((int)$u['index'], count($a))); $data[$u['type']] = array_merge(array_slice($a, 0, $i), [$u['item']], array_slice($a, $i)); $ok = true;
            } elseif (($u['kind'] ?? '') === 'msg') {
                $a = array_values($data['messages']); $i = max(0, min((int)$u['index'], count($a))); $data['messages'] = array_merge(array_slice($a, 0, $i), [$u['item']], array_slice($a, $i)); $ok = true;
            } elseif (($u['kind'] ?? '') === 'reply') {
                foreach ($data['messages'] as $k => $mm) { if (($mm['id'] ?? '') !== (string)($u['msg'] ?? '')) continue; $a = array_values($mm['replies'] ?? []); $i = max(0, min((int)$u['index'], count($a))); $data['messages'][$k]['replies'] = array_merge(array_slice($a, 0, $i), [$u['item']], array_slice($a, $i)); $ok = true; break; }
            }
        }
        unset($_SESSION['admin_undo']);
        $m = $ok ? '已撤销删除，内容已恢复' : '撤销失败：删除记录不存在或已超过 5 分钟';
    }
    return $m;
}
