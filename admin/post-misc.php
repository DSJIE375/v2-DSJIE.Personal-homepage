<?php
/** 留言回复 / 删除 与 账号维护 类 POST 动作（由 post-router.php 分发调用） */
/** 删除撤销：记录最近一次删除，5 分钟内可撤销 */
function admin_remember_undo(array $p): void { $p['ts'] = time(); $_SESSION['admin_undo'] = $p; }
function admin_undo_valid() { $u = $_SESSION['admin_undo'] ?? null; if (!is_array($u) || time() - (int)($u['ts'] ?? 0) > 300) return null; return $u; }
function admin_undo_html(string $msg, string $pnow): string { if (admin_undo_valid() === null || strpos($msg, '删除') === false) return ''; return '<form method="post" class="undof"><input type="hidden" name="do" value="undo_delete"><input type="hidden" name="p" value="' . e($pnow) . '"><button class="mini undob" type="submit">撤销删除</button></form>'; }
function admin_misc_post(string $do, array &$data, string $m): string {
    if ($do === 'delete_msg') {
        $id = (string)($_POST['id'] ?? '');
        $mraw = array_values($data['messages']); foreach ($mraw as $mix => $mx) { if (($mx['id'] ?? '') === $id) { admin_remember_undo(['kind' => 'msg', 'index' => $mix, 'item' => $mx]); require_once __DIR__ . '/../inc/trash.php'; trash_add('messages', $mx, trash_label('messages', $mx)); break; } }
        $data['messages'] = array_values(array_filter($data['messages'], function ($x) use ($id) { return ($x['id'] ?? '') !== $id; }));
        $m = '留言已移入回收站，7 天内可恢复';
    } elseif ($do === 'save_reply') {
        $mid = (string)($_POST['msg_id'] ?? '');
        $txt = clean_text((string)($_POST['reply'] ?? ''), 200);
        $mq = trim((string)(identity_config()['master_qq'] ?? ''));
        $qv = $mq !== '' ? $mq : ('站长 ' . admin_creds()['user']);
        foreach ($data['messages'] as $k => $mm) {
            if (($mm['id'] ?? '') === $mid && $txt !== '') {
                $reply = [
                    'id' => nid(), 'qq' => $qv, 'role' => 'master',
                    'email' => '', 'text' => $txt, 'time' => now_str(),
                ];
                $data['messages'][$k]['replies'][] = set_guestbook_role($reply, 'master');
            }
        }
        $m = '回复已发布，访客刷新留言板即可看到';
    } elseif ($do === 'delete_reply') {
        $mid = (string)($_POST['msg_id'] ?? ''); $rid = (string)($_POST['rid'] ?? '');
        foreach ($data['messages'] as $k => $mm) {
            if (($mm['id'] ?? '') === $mid) {
                $rraw = array_values($mm['replies'] ?? []); foreach ($rraw as $rix => $rx) { if (($rx['id'] ?? '') === $rid) { admin_remember_undo(['kind' => 'reply', 'msg' => $mid, 'index' => $rix, 'item' => $rx]); break; } }
                $data['messages'][$k]['replies'] = array_values(array_filter($mm['replies'] ?? [], function ($x) use ($rid) { return ($x['id'] ?? '') !== $rid; }));
            }
        }
        $m = '回复已删除';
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
            $j = ['user' => $u];
            if ($p1 !== '') $j['pass_hash'] = password_hash($p1, PASSWORD_DEFAULT);
            else { $c = admin_creds(); if ($c['hash']) $j['pass_hash'] = $c['hash']; else $j['pass'] = $c['plain']; }
            $ok = write_auto(ADMIN_FILE, json_encode($j, JSON_PRETTY_PRINT));
            $m = $ok ? '账号已更新，下次登录用新账号密码' : '保存失败：data/ 目录不可写。请执行 sh fixperm.sh 后重试。';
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
