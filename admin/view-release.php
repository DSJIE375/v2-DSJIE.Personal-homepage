<?php
/** 后台 · 版本更新中心：只读 GitHub Releases，只有项目开发者能发布版本。 */
require_once __DIR__ . '/../inc/release.php';
require_once __DIR__ . '/../inc/ui.php';

function admin_post_release(string $do, array &$data, string $m): ?string {
    if ($do !== 'release_check') {
        if (in_array($do, ['release_save', 'release_delete', 'release_push', 'release_add_remote', 'release_meta_save'], true)) {
            return '版本由项目开发者统一在 GitHub Releases 发布，站长端没有新增、编辑或删除版本的权限。';
        }
        return null;
    }
    $r = release_remote_check(true);
    if (empty($r['ok'])) {
        $msg = (string)($r['msg'] ?? '检查失败');
        if (!empty($r['cached'])) $msg .= ' 当前仍保留上次成功读取的版本信息。';
        return $msg;
    }
    $current = release_version_display(release_current_version());
    if (release_is_newer(release_version_display((string)$r['version']), $current)) return '发现开发者发布的新版本 ' . release_version_display((string)$r['version']) . '，请查看更新说明并前往 GitHub 下载。';
    return '已连接 GitHub。远端最新版本为 ' . release_version_display((string)$r['version']) . '，当前站点版本为 ' . $current . '。';
}

function view_release(): void {
    echo '<style>
.rel-head{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin:12px 0 16px}.rel-card{background:var(--tint);border:1px solid var(--border);border-radius:14px;padding:13px 15px}.rel-card span{font-size:12px;color:var(--t3)}.rel-card b{display:block;font-size:18px;color:var(--t1);margin-top:5px;line-height:1.4;word-break:break-word}.rel-card b.sm{font-size:13px}.rel-sec{border:1px solid var(--border);border-radius:16px;padding:16px 18px;margin-bottom:15px;background:var(--card)}.rel-sec h3{font-size:14px;color:var(--t1);margin:0 0 10px}.rel-note{font-size:12px;color:var(--t3);line-height:1.8}.rel-btns{display:flex;gap:9px;flex-wrap:wrap;align-items:center;margin-top:12px}.rel-btn{display:inline-flex;align-items:center;justify-content:center;padding:8px 13px;border:1px solid var(--border);border-radius:9px;background:var(--card);color:var(--t1);text-decoration:none;font-size:12.5px;cursor:pointer}.rel-btn.primary{background:var(--t1);color:var(--btntx);border-color:transparent}.rel-steps{margin:8px 0 0;padding-left:22px;color:var(--t2);font-size:12.5px;line-height:1.9}.rel-code{display:flex;gap:7px;flex-wrap:wrap;margin-top:9px}.rel-code code{font-size:11.5px;padding:4px 7px;border-radius:6px;background:var(--tint);border:1px solid var(--border);color:var(--t1)}.rel-alert{border:1px solid var(--border);border-radius:13px;background:var(--tint);padding:13px 15px;margin:12px 0}.rel-alert b{display:block;margin-bottom:5px;color:var(--t1)}.rel-alert p{margin:0;color:var(--t2);font-size:12.5px;line-height:1.8}.rel-notes{white-space:pre-wrap;overflow-wrap:anywhere;max-height:360px;overflow:auto;border:1px solid var(--border);border-radius:10px;padding:12px;background:var(--tint);font-size:12.5px;line-height:1.8;color:var(--t2)}.rel-details{margin-top:13px;border-top:1px solid var(--border);padding-top:12px}.rel-details summary{cursor:pointer;color:var(--t1);font-size:13px;font-weight:650}.rel-details[open] summary{margin-bottom:10px}.rel-subdetails{margin-top:13px;padding:12px;border:1px solid var(--border);border-radius:12px;background:var(--tint)}.rel-subdetails summary{cursor:pointer;color:var(--t1);font-size:12px;font-weight:650}.rel-subdetails[open] summary{margin-bottom:10px}
</style>';

    echo '<div class="panel"><div class="ptop"><h2>版本与升级</h2></div>';
    view_upgrade_block();
    echo '</div>';
}
