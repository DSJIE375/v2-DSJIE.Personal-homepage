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
    $current = release_current_version();
    if (release_is_newer($r['version'], $current)) return '发现开发者发布的新版本 ' . $r['version'] . '，请查看更新说明并前往 GitHub 下载。';
    return '已连接 GitHub。远端最新版本为 ' . $r['version'] . '，当前站点版本为 ' . $current . '。';
}

function view_release(): void {
    $meta = release_meta();
    $current = release_current_version();
    $remote = $meta['remote_version'];
    $lastError = (string)($meta['last_error'] ?? '');
    $lastAttempt = (string)($meta['attempted_at'] ?? '');
    $pending = release_pending();
    $repoUrl = 'https://github.com/' . release_repo();
    $releasesUrl = $repoUrl . '/releases';
    $latestUrl = $meta['remote_url'] !== '' ? $meta['remote_url'] : $releasesUrl;

    if ($remote === '') $status = '尚未检查 GitHub';
    elseif ($pending) $status = '发现新版本 ' . $remote;
    elseif (release_is_newer($current, $remote)) $status = '当前版本高于最新公开 Release';
    else $status = '当前已是最新公开版本';

    echo '<style>
.rel-head{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin-bottom:16px}.rel-card{background:var(--tint);border:1px solid var(--border);border-radius:14px;padding:13px 15px}.rel-card span{font-size:12px;color:var(--t3)}.rel-card b{display:block;font-size:18px;color:var(--t1);margin-top:5px;line-height:1.4;word-break:break-word}.rel-card b.sm{font-size:13px}.rel-sec{border:1px solid var(--border);border-radius:16px;padding:16px 18px;margin-bottom:15px;background:var(--card)}.rel-sec h3{font-size:14px;color:var(--t1);margin:0 0 10px}.rel-note{font-size:12px;color:var(--t3);line-height:1.8}.rel-btns{display:flex;gap:9px;flex-wrap:wrap;align-items:center;margin-top:12px}.rel-btn{display:inline-flex;align-items:center;justify-content:center;padding:8px 13px;border:1px solid var(--border);border-radius:9px;background:var(--card);color:var(--t1);text-decoration:none;font-size:12.5px;cursor:pointer}.rel-btn.primary{background:var(--t1);color:var(--btntx);border-color:transparent}.rel-list{margin:9px 0 0;padding-left:20px;color:var(--t2);font-size:12.5px;line-height:1.85;overflow-wrap:anywhere}.rel-steps{margin:8px 0 0;padding-left:22px;color:var(--t2);font-size:12.5px;line-height:1.9}.rel-code{display:flex;gap:7px;flex-wrap:wrap;margin-top:9px}.rel-code code{font-size:11.5px;padding:4px 7px;border-radius:6px;background:var(--tint);border:1px solid var(--border);color:var(--t1)}.rel-alert{border:1px solid var(--border);border-radius:13px;background:var(--tint);padding:13px 15px;margin-bottom:15px}.rel-alert b{display:block;margin-bottom:5px;color:var(--t1)}.rel-alert p{margin:0;color:var(--t2);font-size:12.5px;line-height:1.8}.rel-notes{white-space:pre-wrap;overflow-wrap:anywhere;max-height:360px;overflow:auto;border:1px solid var(--border);border-radius:10px;padding:12px;background:var(--tint);font-size:12.5px;line-height:1.8;color:var(--t2)}
</style>';

    echo '<div class="panel"><div class="ptop"><h2>版本与升级 <span class="num">当前 ' . e($current) . '</span></h2></div>';

    // 2.8.2：升级动作和版本信息合到一个页面 —— 以前「在线升级」和「版本更新」两个模块，
    // 站长得来回切；现在上面直接一键升级，下面看更新说明和手动下载步骤。
    view_upgrade_block();
    echo '<div class="fldgroup">更新说明与手动下载</div>';
    echo '<div class="rel-head">'
        . '<div class="rel-card"><span>当前站点版本</span><b>' . e($current) . '</b></div>'
        . '<div class="rel-card"><span>GitHub 最新正式版本</span><b>' . ($remote !== '' ? e($remote) : '尚未获取') . '</b></div>'
        . '<div class="rel-card"><span>更新状态</span><b class="sm">' . e($status) . '</b></div>'
        . '<div class="rel-card"><span>上次成功检查</span><b class="sm">' . ($meta['checked_at'] !== '' ? e($meta['checked_at']) : '尚未成功') . '</b></div>'
        . '</div>';

    if ($lastError !== '') {
        echo '<div class="rel-alert"><b>最近一次检查未成功' . ($lastAttempt !== '' ? '（' . e($lastAttempt) . '）' : '') . '</b><p>' . e($lastError) . ($remote !== '' ? ' 上次成功读取的版本信息仍保留，不会因本次失败而清空。' : '') . '</p></div>';
    }

    if ($pending) {
        echo '<div class="rel-alert"><b>发现开发者发布的新版本：' . e($pending['version']) . '</b>'
            . '<p>' . e($pending['title']) . '。建议先备份网站，再下载源码包。更新包不会包含你的站点数据。</p>'
            . '<div class="rel-btns"><a class="rel-btn primary" href="' . e($latestUrl) . '" target="_blank" rel="noopener noreferrer">前往 GitHub 查看并下载 ↗</a></div></div>';
    } elseif ($remote === '') {
        echo '<div class="rel-alert"><b>还没有读取到 GitHub 版本</b><p>点击下面的「检查更新」。如果仓库尚未发布正式 Release，或服务器无法连接 GitHub，这里会如实显示检查失败。不会在本站自动创建版本记录。</p></div>';
    }

    echo '<div class="rel-sec"><h3>检查开发者发布</h3>'
        . '<p class="rel-note">更新源固定为 <strong>' . e(release_repo()) . '</strong>。只有仓库维护者在 GitHub 创建正式 Release 并发布后，这里才会出现新版本。站长只能检查和下载，不能在自己的网站里创建公共版本记录。</p>'
        . '<form method="post" class="rel-btns"><input type="hidden" name="do" value="release_check"><input type="hidden" name="p" value="release"><button class="rel-btn primary" type="submit">立即检查 GitHub 更新</button>'
        . '<a class="rel-btn" href="' . e($repoUrl) . '" target="_blank" rel="noopener noreferrer">打开源码仓库 ↗</a>'
        . '<a class="rel-btn" href="' . e($releasesUrl) . '" target="_blank" rel="noopener noreferrer">查看全部 Releases ↗</a></form>'
        . '</div>';

    if ($remote !== '') {
        echo '<div class="rel-sec"><h3>最新 Release 内容</h3>'
            . '<p class="rel-note">' . e($meta['remote_title']) . ' · ' . e($meta['remote_date']) . '</p>'
            . '<div class="rel-notes">' . e($meta['remote_notes'] !== '' ? $meta['remote_notes'] : '开发者没有填写更新说明。') . '</div>'
            . '<div class="rel-btns"><a class="rel-btn primary" href="' . e($latestUrl) . '" target="_blank" rel="noopener noreferrer">查看此版本 / 下载源码 ↗</a></div>'
            . '</div>';
    }

    echo '<div class="rel-sec"><h3>站长如何安全升级</h3><ol class="rel-steps">'
        . '<li>先在后台「备份恢复」创建完整备份，并下载到自己的电脑。</li>'
        . '<li>点击 GitHub Release 页面中的 Source code (zip) 下载源码，解压到电脑。</li>'
        . '<li>将新版程序文件上传到网站根目录并覆盖同名程序文件；不要覆盖运行数据目录和站点配置。</li>'
        . '<li>确认文件上传完整后，按 README 的权限说明检查 data、uploads、files 的 PHP 写入权限。</li>'
        . '<li>刷新前台、登录后台并检查功能。更新完成后，当前版本号会随源码中的 config.php 更新。</li>'
        . '</ol><div class="rel-code"><code>data/</code><code>uploads/</code><code>files/</code><code>config.php</code><code>.user.ini</code><code>version.txt（需更新）</code></div>'
        . '<p class="rel-note">重要：GitHub 开源包里的 data/ 仅含示例模板。升级时不要整目录覆盖 data/，也不要替换你自己的 config.php、.user.ini；version.txt 是程序版本号文件，需要随新版替换。当前系统的站点内容、管理员账号、身份密钥、统计数据和上传文件都在运行数据中。程序版本号由 version.txt 管理，升级时随新版源码更新。</p>'
        . '</div>';

    echo '</div>';
}
