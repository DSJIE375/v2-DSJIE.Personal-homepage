<?php
/**
 * v3 新增后台模块视图
 * 回收站 / SEO / 邮件通知 / 数据导出 / 在线升级 / 友链申请 / 深度统计 / 后台入口
 * 由 layout.php 按 kind 分发调用
 */
require_once __DIR__ . '/../inc/trash.php';
require_once __DIR__ . '/../inc/seo.php';
require_once __DIR__ . '/../inc/export.php';
require_once __DIR__ . '/../inc/import_md.php';
require_once __DIR__ . '/../inc/linkcheck.php';
require_once __DIR__ . '/../inc/friendapps.php';
require_once __DIR__ . '/../inc/adminshell.php';
require_once __DIR__ . '/../inc/schedule.php';

/* ---------------- 回收站 ---------------- */
function view_trash(): void {
    $rows = trash_load();
    $labels = ['works' => '作品', 'essays' => '笔记', 'gallery' => '图库', 'downloads' => '下载',
        'updates' => '动态', 'friends' => '友链', 'messages' => '留言'];

    echo '<div class="panel"><div class="ptop"><h2>回收站 <span class="num">' . count($rows) . ' 条 · 保留 7 天</span></h2>'
        . ($rows ? '<form method="post" data-confirm="清空回收站后所有内容都无法恢复，确定？">'
            . '<input type="hidden" name="do" value="trash_empty"><input type="hidden" name="p" value="trash">'
            . '<button class="mini danger">清空回收站</button></form>' : '')
        . '</div>'
        . '<p class="hint">删除内容保留 7 天，可随时恢复；逾期自动清除。</p>';

    if (!$rows) {
        echo ui_empty_block('回收站是空的', '在内容管理里删除条目后，会先出现在这里，7 天内可恢复。', 'empty');
        echo '</div>';
        return;
    }
    echo '<table class="tbl"><tr><th>类型</th><th>内容</th><th>删除时间</th><th>剩余</th><th class="ops">操作</th></tr>';
    foreach ($rows as $row) {
        $type = (string)($row['type'] ?? '');
        $item = (array)($row['item'] ?? []);
        $left = trash_days_left($row);
        echo '<tr>'
            . '<td data-label="类型">' . e($labels[$type] ?? $type) . '</td>'
            . '<td data-label="内容">' . e((string)($row['label'] ?? trash_label($type, $item))) . '</td>'
            . '<td data-label="删除时间">' . e((string)($row['deleted_at'] ?? '')) . '</td>'
            . '<td data-label="剩余">' . ($left > 0 ? $left . ' 天' : '即将清理') . '</td>'
            . '<td class="ops">'
            . '<form method="post" class="sortaction"><input type="hidden" name="do" value="trash_restore">'
            . '<input type="hidden" name="p" value="trash"><input type="hidden" name="tid" value="' . e((string)($row['tid'] ?? '')) . '">'
            . '<button class="mini">恢复</button></form>'
            . '<form method="post" class="delf" data-confirm="彻底删除后无法恢复，确定？"><input type="hidden" name="do" value="trash_drop">'
            . '<input type="hidden" name="p" value="trash"><input type="hidden" name="tid" value="' . e((string)($row['tid'] ?? '')) . '">'
            . '<button class="mini danger">彻底删除</button></form>'
            . '</td></tr>';
    }
    echo '</table></div>';
}

/* ---------------- SEO ---------------- */
function view_seo(array $data): void {
    $site = (array)($data['site'] ?? []);
    $pages = (array)($site['seo_pages'] ?? []);
    $base = seo_base_url();
    $root = defined('DSJIE_ROOT') ? DSJIE_ROOT : dirname(__DIR__);
    $sm = is_file($root . '/sitemap.xml') ? (int)filemtime($root . '/sitemap.xml') : 0;
    $rb = is_file($root . '/robots.txt') ? (int)filemtime($root . '/robots.txt') : 0;
    $smCount = 0;
    if ($sm) {
        $xml = (string)@file_get_contents($root . '/sitemap.xml');
        $smCount = substr_count($xml, '<url>');
    }

    echo '<div class="panel"><div class="ptop"><h2>SEO 管理</h2>'
        . '<form method="post"><input type="hidden" name="do" value="seo_generate_now"><input type="hidden" name="p" value="seo">'
        . '<button class="mini">重新生成 sitemap / robots</button></form></div>';

    echo '<div class="v3stats">'
        . '<div class="v3card"><span>站点地址</span><b class="sm">' . ($base !== '' ? e($base) : '未识别') . '</b></div>'
        . '<div class="v3card"><span>sitemap.xml</span><b class="sm">' . ($sm ? date('m-d H:i', $sm) . ' · ' . $smCount . ' 条' : '还没生成') . '</b></div>'
        . '<div class="v3card"><span>robots.txt</span><b class="sm">' . ($rb ? date('m-d H:i', $rb) : '还没生成') . '</b></div>'
        . '</div>';

    echo '<form method="post" class="fbox"><input type="hidden" name="do" value="seo_save"><input type="hidden" name="p" value="seo">';
    echo '<div class="fldgroup">站点与静态文件</div>';
    echo '<label class="fld"><span class="fld-title">站点网址 <em class="fld-where">前台：sitemap/分享链接</em></span>'
        . '<input name="site_url" value="' . e((string)($site['site_url'] ?? '')) . '" placeholder="https://example.com"><small class="hint">用于生成 sitemap 与分享链接；换域名后请修改并重新生成。留空自动识别当前域名。</small></label>';

    echo '<div class="fldgroup">页面级 SEO（留空 = 用下面「全站默认」）</div>';
    foreach (seo_page_keys() as $key => $label) {
        $p = (array)($pages[$key] ?? []);
        echo '<div class="seo-block"><h3>' . e($label) . '</h3>'
            . '<label class="fld"><span class="fld-title">页面标题 <em class="fld-where">前台：搜索结果</em></span><input name="seo[' . $key . '][title]" value="' . e((string)($p['title'] ?? '')) . '"></label>'
            . '<label class="fld"><span class="fld-title">关键词 <em class="fld-where">前台：搜索结果</em></span><input name="seo[' . $key . '][keywords]" value="' . e((string)($p['keywords'] ?? '')) . '"></label>'
            . '<label class="fld"><span class="fld-title">页面描述 <em class="fld-where">前台：搜索结果</em></span><textarea name="seo[' . $key . '][desc]" rows="2">' . e((string)($p['desc'] ?? '')) . '</textarea></label>'
            . '</div>';
    }

    echo '<div class="fldgroup">全站默认（每页没单独填时用这套）</div>';
    echo '<label class="fld"><span class="fld-title">网站标题 <em class="fld-where">前台：搜索结果</em></span><input name="seo_title" value="' . e((string)($site['seo_title'] ?? '')) . '"><small class="hint">搜索引擎和分享卡片里显示的标题；留空用站点名。</small></label>';
    echo '<label class="fld"><span class="fld-title">关键词 <em class="fld-where">前台：搜索结果</em></span><input name="seo_keywords" value="' . e((string)($site['seo_keywords'] ?? '')) . '"><small class="hint">逗号分隔，例如「个人主页,作品,笔记」。</small></label>';
    echo '<label class="fld"><span class="fld-title">网站描述 <em class="fld-where">前台：搜索结果</em></span><textarea name="seo_desc" rows="2">' . e((string)($site['seo_desc'] ?? '')) . '</textarea><small class="hint">显示在搜索结果标题下方，请用一两句介绍本站。</small></label>';
    echo '<label class="fld"><span class="fld-title">百度站长验证码 <em class="fld-where">前台：页面源码</em></span><input name="baidu_verify" value="' . e((string)($site['baidu_verify'] ?? '')) . '"><small class="hint">百度站长平台给的验证码（meta 的 content 值）；留空不输出。</small></label>';

    echo '<div class="fldgroup">第三方统计（填了自动注入前台，不用改模板）</div>';
    echo '<label class="fld"><span class="fld-title">百度统计 ID <em class="fld-where">前台：统计代码</em></span><input name="stat_baidu" value="' . e((string)($site['stat_baidu'] ?? '')) . '"></label>';
    echo '<label class="fld"><span class="fld-title">Google Analytics ID <em class="fld-where">前台：统计代码</em></span><input name="stat_google" value="' . e((string)($site['stat_google'] ?? '')) . '"></label>';
    echo '<label class="fld"><span class="fld-title">Cloudflare 统计 Token <em class="fld-where">前台：统计代码</em></span><input name="stat_cf_analytics" value="' . e((string)($site['stat_cf_analytics'] ?? '')) . '"></label>';
    echo '<div class="fbtns"><button class="btn">保存 SEO 设置</button></div></form>';

    echo '<p class="hint">内容变更时自动更新 sitemap.xml，也可手动重新生成。</p>';
    echo '</div>';
}

/* ---------------- 邮件通知 ---------------- */
function view_mail(array $data): void {
    $site = (array)($data['site'] ?? []);
    $identity = identity_config();
    $status = smtp_notification_status();
    $to = (string)($identity['mail_notify_to'] ?? '');

    echo '<div class="panel"><div class="ptop"><h2>邮件通知</h2></div>';
    echo '<p class="hint">' . ($status === ''
        ? '发信邮箱已配置好，通知发到：' . e($to !== '' ? $to : '未填写')
        : '发信邮箱还没配好：' . e($status)) . '</p>';
    echo '<p class="hint">发信服务器、账号与授权码在「站点设置 → 邮件通知（高级）」中填写；本页仅控制提醒事项。</p>';
    $lastMail = smtp_last_result();
    if ($lastMail) {
        $catLabels = ['ok' => '成功', 'config' => '配置问题', 'connect' => '连不上服务器', 'tls' => '加密连接失败',
            'timeout' => '超时', 'auth' => '认证失败', 'sender' => '发件人被拒', 'recipient' => '收件人被拒',
            'rejected' => '内容被拒收', 'protocol' => '服务器回应异常'];
        echo '<p class="hint">最近一次发信：' . e((string)($lastMail['at'] ?? ''))
            . ' · ' . (!empty($lastMail['ok']) ? '✅ 成功' : '❌ 失败（' . e($catLabels[(string)($lastMail['category'] ?? '')] ?? '未知原因') . '）')
            . ' · 发给 ' . e((string)($lastMail['to'] ?? ''))
            . (!empty($lastMail['subject']) ? ' · 《' . e((string)$lastMail['subject']) . '》' : '')
            . (empty($lastMail['ok']) && !empty($lastMail['message']) ? '<br>诊断：' . e((string)$lastMail['message']) : '')
            . (!empty($lastMail['response']) ? '<br>服务器原话：' . e((string)$lastMail['response']) : '')
            . '</p>';
    }

    echo '<form method="post" class="fbox"><input type="hidden" name="do" value="mail_save"><input type="hidden" name="p" value="mail">';
    $events = [
        'mail_on_message' => ['新留言', '访客在留言板留言时提醒你'],
        'mail_on_friend' => ['友链申请', '有人提交友链申请时提醒你（带审核入口）'],
        'mail_on_reply' => ['留言回复', '有人回复留言时提醒你'],
        'mail_on_schedule' => ['定时上线', '定时内容到点自动上线时提醒你'],
        'mail_to_visitor' => ['回复告知访客', '你回复留言时给访客发一封邮件'],
    ];
    echo '<div class="fldgroup">提醒我这些事</div><div class="swrows">';
    foreach ($events as $key => $def) {
        $on = (string)($site[$key] ?? '1') === '1';
        echo '<div class="swrow"><input type="hidden" name="' . e($key) . '" value="0">'
            . '<label class="swtxt" for="sw_' . e($key) . '"><b>' . e($def[0]) . '</b><span>' . e($def[1]) . '</span></label>'
            . '<label class="sw" aria-label="' . e($def[0]) . '">'
            . '<input type="checkbox" id="sw_' . e($key) . '" name="' . e($key) . '" value="1"' . ($on ? ' checked' : '') . ' data-instant="site:' . e($key) . '">'
            . '<i aria-hidden="true"></i></label></div>';
    }
    echo '</div>';
    echo '<p class="hint">开关切换后自动保存。</p><div class="fbtns">' . '<button type="button" class="mini" data-admin-reset=\'' . e(json_encode([
        'title' => '恢复「邮件通知开关」默认？',
        'desc' => "将把以下 5 个提醒全部打开，并自动保存：\n· 新留言 → 开\n· 友链申请 → 开\n· 留言回复 → 开\n· 定时上线 → 开\n· 回复告知访客 → 开\n\n发信服务器、账号和授权码不受影响。",
        'set' => [
            ['[data-instant="site:mail_on_message"]', '1'],
            ['[data-instant="site:mail_on_friend"]', '1'],
            ['[data-instant="site:mail_on_reply"]', '1'],
            ['[data-instant="site:mail_on_schedule"]', '1'],
            ['[data-instant="site:mail_to_visitor"]', '1'],
        ],
    ], JSON_UNESCAPED_UNICODE)) . '\'>恢复默认</button>' . '</div></form>';

    echo '<form method="post" class="fbox narrow" style="margin-top:18px"><input type="hidden" name="do" value="mail_test"><input type="hidden" name="p" value="mail">'
        . '<div class="fldgroup">发一封测试邮件</div>'
        . '<label class="fld"><span class="fld-title">收件邮箱</span><input name="test_to" placeholder="you@example.com"></label>'
        . '<div class="fbtns"><button class="btn ghost">发送测试邮件</button></div></form>';

    echo '<p class="hint">发信失败请检查授权码、端口（465/587）及发件邮箱是否与 SMTP 账号一致。</p>';
    echo '</div>';
}

/* ---------------- 数据导入 / 导出 ---------------- */
function view_export(array $data): void {
    $counts = export_counts($data);
    echo '<div class="panel"><div class="ptop"><h2>数据导入 / 导出</h2></div>'
        . '<p class="hint">选择内容与格式后导出。留言中的邮箱将自动脱敏。</p>'
        . '<form method="get" action="index.php" class="fbox">'
        . '<input type="hidden" name="p" value="export"><input type="hidden" name="download" value="1">'
        . '<div class="fldgroup">选择内容</div><div class="exp-grid">';
    foreach (export_types() as $key => $label) {
        echo '<label class="exp-item"><input type="checkbox" name="types[]" value="' . $key . '"' . ($key === 'essays' ? ' checked' : '') . '>'
            . '<span>' . e($label) . '</span><b>' . (int)($counts[$key] ?? 0) . '</b></label>';
    }
    echo '</div><label class="fld"><span>格式</span><select name="fmt">';
    foreach (export_formats() as $k => $v) echo '<option value="' . $k . '">' . e($v) . '</option>';
    echo '</select></label><div class="fbtns"><button class="btn">导出并下载</button></div></form>';

    /* Markdown 导入：上传 .md 或粘贴文本，导入为草稿，检查后再发布 */
    echo '<div class="fldgroup">Markdown 导入</div>'
        . '<p class="hint">上传 .md（最多 ' . IMPORT_MD_MAX_FILES . ' 个、每个 ≤1MB）或粘贴文本，导入为草稿，同名同日期跳过。</p>'
        . '<form method="post" enctype="multipart/form-data" class="fbox">'
        . '<input type="hidden" name="do" value="import_md"><input type="hidden" name="p" value="export">'
        . '<label class="fld"><span>导入到</span><select name="import_target">'
        . '<option value="essays">笔记（推荐）</option><option value="updates">动态</option></select></label>'
        . '<label class="fld"><span>选择 .md 文件（可多选）</span>'
        . '<input type="file" name="md_files[]" accept=".md,.markdown,text/markdown" multiple></label>'
        . '<label class="fld"><span>或粘贴 Markdown 文本</span>'
        . '<textarea name="md_text" rows="6" style="min-height:120px" placeholder="# 文章标题&#10;&#10;正文写在这里，支持 **加粗**、- 列表、```代码``` 等 Markdown 写法。"></textarea></label>'
        . '<label class="fld"><span>粘贴文本的标题（可选）</span>'
        . '<input name="md_title" placeholder="文本里没有 # 标题时用这个"></label>'
        . '<div class="fbtns"><button class="btn">导入为草稿</button>'
        . '<span class="hint">文件与粘贴文本可同时提交；结果将提示导入与跳过数量。</span></div></form>';

    echo '<div class="fldgroup">整站数据都在哪</div>'
        . '<p class="hint">整站迁移打包整个目录即可，数据都在 data/、uploads/、files/。</p>';
    echo '</div>';
}

/* ---------------- 版本与升级：检查、说明与手动方案合并展示 ---------------- */
function upgrade_progress_panel(): string {
    return <<<'HTML'
<div class="upgrade-progress" data-upgrade-progress hidden role="status" aria-live="polite">
  <b data-upgrade-title>正在提交在线升级…</b>
  <p data-upgrade-message>升级阶段会实时刷新；下载时显示实际下载量和进度。</p>
  <div class="upgrade-progress-track is-indeterminate" data-upgrade-track role="progressbar" aria-label="在线升级进度" aria-valuemin="0" aria-valuemax="100"><span data-upgrade-fill></span></div>
  <button type="button" class="rel-btn" data-upgrade-retry hidden style="margin-top:10px">重新一键升级（从断点续传）</button>
</div>
<style>
.upgrade-progress{margin-top:14px;padding:13px 15px;border:1px solid var(--border);border-radius:12px;background:var(--tint)}
.upgrade-progress[hidden]{display:none!important}
.upgrade-progress b{font-size:13px;color:var(--t1)}
.upgrade-progress p{margin:5px 0 10px;color:var(--t3);font-size:12px;line-height:1.7}
.upgrade-progress-track{height:7px;overflow:hidden;border-radius:99px;background:var(--border)}
.upgrade-progress-track span{display:block;width:0;height:100%;border-radius:99px;background:var(--t1);transition:width .25s ease}
.upgrade-progress-track.is-indeterminate span{width:35%;animation:upgrade-progress-move 1.2s ease-in-out infinite alternate}
@keyframes upgrade-progress-move{from{transform:translateX(-5%)}to{transform:translateX(195%)}}
.upgrade-progress.is-error{border-color:var(--danger)}
.upgrade-progress.is-error b{color:var(--danger)}
</style>
<script>
(function(){
  var form=document.querySelector("[data-upgrade-form]");
  if(!form)return;
  var box=document.querySelector("[data-upgrade-progress]");
  var title=box.querySelector("[data-upgrade-title]");
  var message=box.querySelector("[data-upgrade-message]");
  var track=box.querySelector("[data-upgrade-track]");
  var fill=box.querySelector("[data-upgrade-fill]");
  var retry=box.querySelector("[data-upgrade-retry]");
  retry.addEventListener("click",function(){retry.hidden=true;box.classList.remove("is-error");form.requestSubmit();});

  form.addEventListener("submit",async function(event){
    event.preventDefault();
    var okUpgrade = window.adminConfirm
      ? await window.adminConfirm("会先自动备份 data/，再覆盖程序文件。确定现在升级？", {okText:"确定升级"})
      : true;
    if(!okUpgrade)return;

    var button=form.querySelector("button[type=submit]");
    var terminal=null;
    var pollFinished=false;
    box.hidden=false;
    button.disabled=true;
    button.textContent="升级处理中…";
    retry.hidden=true;
    var idInput=form.querySelector("input[name=upgrade_id]");
    if(idInput){var bytes=new Uint8Array(12);crypto.getRandomValues(bytes);idInput.value=Array.from(bytes,function(b){return b.toString(16).padStart(2,"0")}).join("");}
    box.scrollIntoView({behavior:"smooth",block:"center"});

    function applyState(state){
      if(!state||!state.stage)return;
      title.textContent=state.title||"升级处理中";
      message.textContent=state.message||"";
      var percent=Math.max(0,Math.min(100,Number(state.percent)||0));
      fill.style.width=percent+"%";
      track.setAttribute("aria-valuenow",String(percent));
      track.classList.toggle("is-indeterminate",state.stage==="download"&&percent<=15);
      if(state.active===false)terminal=state;
    }

    function showTerminal(state){
      if(state.stage==="complete"){
        window.location.reload();
        return;
      }
      box.classList.add("is-error");
      title.textContent=state.title||"升级未完成";
      message.textContent=state.message||"请检查升级记录后再操作。";
      button.disabled=false;button.textContent="一键升级到最新版";retry.hidden=false;
    }

    var formData=new FormData(form);
    var upgradeId=String(formData.get("upgrade_id")||"");
    var pollTask=(async function(){
      var deadline=Date.now()+1860000;
      while(!pollFinished&&Date.now()<deadline){
        try{
          var url=new URL(form.action||window.location.href,window.location.href);
          url.searchParams.set("upgrade_progress","1");
          url.searchParams.set("upgrade_id",upgradeId);
          url.searchParams.set("_",String(Date.now()));
          var statusResponse=await fetch(url.href,{credentials:"same-origin",cache:"no-store"});
          if(statusResponse.ok){
            applyState(await statusResponse.json());
            if(terminal)return terminal;
          }else if(statusResponse.status===403){
            message.textContent="后台登录已失效，请重新登录查看升级结果。";
            return null;
          }
        }catch(error){
          message.textContent="正在重连升级状态…";
        }
        await new Promise(function(resolve){setTimeout(resolve,900)});
      }
      return terminal;
    })();

    try{
      var response=await fetch(form.action||window.location.href,{
        method:"POST",
        body:formData,
        credentials:"same-origin",
        redirect:"follow",
        cache:"no-store"
      });
      if(response.ok){
        pollFinished=true;
        title.textContent="升级处理完成";
        message.textContent="正在载入服务器返回的结果…";
        window.location.assign(response.url);
        return;
      }
      if(response.status!==502)throw new Error("服务器返回 HTTP "+response.status);
      box.classList.add("is-error");
      title.textContent="网关连接中断，正在确认后台状态";
      message.textContent="服务器返回 HTTP 502；后台升级任务可能仍在继续，正在查询真实进度，请勿重复提交。";
      terminal=await pollTask;
      pollFinished=true;
      if(terminal){
        showTerminal(terminal);
        return;
      }
      message.textContent="暂时无法确认后台任务结果。请稍后刷新页面并检查升级记录，确认状态后再操作。";button.disabled=false;button.textContent="一键升级到最新版";retry.hidden=false;
    }catch(error){
      box.classList.add("is-error");
      title.textContent="升级连接异常，正在确认后台状态";
      message.textContent=error&&error.message
        ?error.message+"；正在查询后台任务状态，请勿重复提交。"
        :"连接中断；正在查询后台任务状态，请勿重复提交。";
      terminal=await pollTask;
      pollFinished=true;
      if(terminal){
        showTerminal(terminal);
        return;
      }
      message.textContent="暂时无法确认后台任务结果。请稍后刷新页面并检查升级记录，确认状态后再操作。";button.disabled=false;button.textContent="一键升级到最新版";retry.hidden=false;
    }
  });
})();
</script>
HTML;
}

function view_upgrade_block(): void {
    require_once __DIR__ . '/../inc/upgrade.php';
    $current = release_current_version();
    $state = upgrade_state();
    $points = upgrade_rollback_points();
    $meta = release_meta();
    $remote = release_version_display((string)$meta['remote_version']);
    $pending = release_pending();
    $repoUrl = 'https://github.com/' . release_repo();
    $releasesUrl = $repoUrl . '/releases';
    $latestUrl = $remote !== ''
        ? $releasesUrl . '/tag/' . rawurlencode($remote)
        : $releasesUrl . '/latest';
    $status = $remote === ''
        ? '尚未检查 GitHub'
        : ($pending ? '发现新版本 ' . $remote : (release_is_newer($current, $remote) ? '当前版本高于公开 Release' : '当前已是最新版本'));

    echo '<div class="rel-sec"><h3>版本检查与升级</h3>'
        . '<p class="rel-note">更新源：<strong>' . e(release_repo()) . '</strong>。检查版本、查看更新内容或选择手动方式，都在这里完成。</p>'
        . '<div class="rel-head">'
        . '<div class="rel-card"><span>当前版本</span><b>' . e($current) . '</b></div>'
        . '<div class="rel-card"><span>GitHub 最新版本</span><b>' . ($remote !== '' ? e($remote) : '尚未获取') . '</b></div>'
        . '<div class="rel-card"><span>检查状态</span><b class="sm">' . e($status) . '</b></div>'
        . '<div class="rel-card"><span>上次成功检查</span><b class="sm">' . ($meta['checked_at'] !== '' ? e($meta['checked_at']) : '尚未成功') . '</b></div>'
        . '</div>'
        . '<div class="rel-btns">'
        . '<form method="post"><input type="hidden" name="do" value="upgrade_check"><input type="hidden" name="p" value="release"><button class="rel-btn" type="submit">检查更新</button></form>'
        . ($pending
            ? '<form method="post" data-upgrade-form><input type="hidden" name="do" value="upgrade_run"><input type="hidden" name="p" value="release"><input type="hidden" name="upgrade_id" value="' . e(bin2hex(random_bytes(12))) . '"><button class="rel-btn primary" type="submit">一键升级到最新版</button></form>'
            : '<button class="rel-btn" type="button" disabled style="opacity:.55;cursor:default">' . ($remote === '' ? '先检查更新' : '已是最新版') . '</button>')
        . '<a class="rel-btn" href="' . e($releasesUrl) . '" target="_blank" rel="noopener noreferrer">手动下载 / 查看 Releases ↗</a>'
        . '</div>'
        . upgrade_progress_panel()
        . '<p class="rel-note">升级仅覆盖程序文件，不改动 data/、uploads/、files/ 与 config.php；升级前自动备份。</p>';

    if (!empty($meta['last_error'])) {
        echo '<div class="rel-alert"><b>最近检查失败' . (!empty($meta['attempted_at']) ? '（' . e((string)$meta['attempted_at']) . '）' : '') . '</b><p>'
            . e((string)$meta['last_error']) . ($remote !== '' ? ' 上次成功读取的版本信息仍保留。' : '') . '</p></div>';
    } elseif ($remote === '') {
        echo '<div class="rel-alert"><b>尚无版本信息</b><p>点击“检查更新”读取 GitHub Release；无法连接时可使用下方手动升级。</p></div>';
    } elseif ($pending) {
        echo '<div class="rel-alert"><b>发现新版本 ' . e($remote) . '</b><p>' . e((string)$meta['remote_title']) . '。建议先备份，再选择一键升级或下载升级包手动更新。</p></div>';
    }

    if ($remote !== '') {
        $notesText = trim((string)$meta['remote_notes']);
        if ($notesText !== '') {
            $notesText = preg_replace('/^#{1,6}\s*/m', '', $notesText);
            $notesText = preg_replace('/\[([^\]]+)\]\([^)]*\)/', '$1', $notesText);
            $notesText = str_replace(['**', '__', '`'], '', $notesText);
            if (mb_strlen($notesText, 'UTF-8') > 1200) $notesText = mb_substr($notesText, 0, 1200, 'UTF-8') . '…';
        }
        $dateTs = strtotime((string)$meta['remote_date']);
        $dateText = $dateTs ? date('Y-m-d H:i', $dateTs) : (string)$meta['remote_date'];
        echo '<h3>更新说明 · ' . e((string)$meta['remote_title']) . '</h3>'
            . '<p class="rel-note">发布时间：' . e($dateText) . '</p>'
            . '<div class="rel-notes">' . e($notesText !== '' ? $notesText : '开发者没有填写更新说明。') . '</div>'
            . '<div class="rel-btns"><a class="rel-btn" href="' . e($latestUrl) . '" target="_blank" rel="noopener noreferrer">查看当前 Release ↗</a>'
            . '<a class="rel-btn" href="' . e($repoUrl) . '" target="_blank" rel="noopener noreferrer">打开源码仓库 ↗</a></div>';
    }

    echo '<details class="rel-details"><summary>手动升级与上传升级包</summary>'
        . '<p class="rel-note">无法自动下载时，可从 Release 下载 ZIP 后在此上传，或手动解压覆盖程序文件。</p>'
        . '<form method="post" enctype="multipart/form-data" class="fbox narrow">'
        . '<input type="hidden" name="do" value="upgrade_upload"><input type="hidden" name="p" value="release">'
        . '<label class="fld"><span>选择升级包（.zip）</span><input type="file" name="pkg" accept=".zip" required></label>'
        . '<label class="fld"><span>SHA256（可选，填了就校验）</span><input name="sha256" placeholder="发布页 SHA256SUMS.txt 里的值"></label>'
        . '<div class="fbtns"><button class="btn">上传并升级</button></div></form>'
        . '<ol class="rel-steps"><li>先在后台「备份恢复」创建完整备份，并下载到电脑。</li>'
        . '<li>从 GitHub Release 下载通用 ZIP，解压后将程序文件覆盖到网站根目录。</li>'
        . '<li>不要覆盖 data/、uploads/、files/、config.php 或 .user.ini；version.txt 随新版更新。</li>'
        . '<li>刷新前台并登录后台检查页面和功能。</li></ol>'
        . '<div class="rel-code"><code>data/</code><code>uploads/</code><code>files/</code><code>config.php</code><code>.user.ini</code></div>'
        . '</details>';

    if (!empty($state['at'])) {
        echo '<details class="rel-subdetails"><summary>上次升级记录：' . e((string)$state['at']) . '</summary><p class="hint">'
            . '从 ' . e((string)$state['from']) . ' 到 ' . e((string)$state['to']) . ' · ' . e((string)$state['message']) . '</p></details>';
    }

    echo '<details class="rel-subdetails"><summary>回滚点（' . count($points) . '）</summary>';
    if (!$points) {
        echo '<p class="hint">尚无回滚点。每次升级前会自动备份被覆盖的程序文件。</p>';
    } else {
        echo '<div class="tblwrap"><table class="tbl"><thead><tr><th>时间</th><th>目录</th><th class="ops">操作</th></tr></thead><tbody>';
        foreach (array_slice($points, 0, 8) as $p) {
            echo '<tr><td data-label="时间">' . e($p['at']) . '</td><td data-label="目录">' . e($p['name']) . '</td>'
                . '<td class="ops"><form method="post" data-confirm="把这批程序文件还原成升级前的版本？数据不会被改动。">'
                . '<input type="hidden" name="do" value="upgrade_rollback"><input type="hidden" name="p" value="release">'
                . '<input type="hidden" name="dir" value="' . e($p['dir']) . '"><button class="mini danger">回滚到这一版</button></form></td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</details>'
        . '<p class="hint">命令行方式：<code>php tools/apply-update.php 升级包.zip --backup</code>。后台目录改名后，升级器会自动映射目录。</p>'
        . '</div>';
}

/* ---------------- 友链申请 ---------------- */
function view_friendapps(): void {
    $rows = fa_load();
    $pending = array_values(array_filter($rows, static function ($r) { return ($r['status'] ?? '') === 'pending'; }));
    $others = array_values(array_filter($rows, static function ($r) { return ($r['status'] ?? '') !== 'pending'; }));

    echo '<div class="panel"><div class="ptop"><h2>友链申请 <span class="num">待审核 ' . count($pending) . ' 条</span></h2></div>'
        . '<p class="hint">申请入口位于前台「友链」板块。审核通过后自动加入友链列表。</p>';

    if (!$pending) {
        echo ui_empty_block('没有待审核的申请', '有人提交申请后会出现在这里，同时（开启邮件通知时）会发一封邮件提醒你。', 'empty');
    } else {
        echo '<table class="tbl"><tr><th>站点</th><th>网址</th><th>简介</th><th>时间</th><th class="ops">审核</th></tr>';
        foreach ($pending as $r) {
            echo '<tr><td data-label="站点">' . e((string)$r['name']) . '</td>'
                . '<td data-label="网址"><a href="' . e((string)$r['url']) . '" target="_blank" rel="noopener">' . e(mb_substr((string)$r['url'], 0, 40, 'UTF-8')) . '</a></td>'
                . '<td data-label="简介">' . e((string)($r['desc'] ?? '')) . '</td>'
                . '<td data-label="时间">' . e((string)($r['time'] ?? '')) . '</td>'
                . '<td class="ops">'
                . '<form method="post" class="sortaction"><input type="hidden" name="do" value="fa_review">'
                . '<input type="hidden" name="p" value="friendapps"><input type="hidden" name="id" value="' . e((string)$r['id']) . '">'
                . '<input type="hidden" name="status" value="approved"><button class="mini">通过并展示</button></form>'
                . '<form method="post" class="sortaction"><input type="hidden" name="do" value="fa_review">'
                . '<input type="hidden" name="p" value="friendapps"><input type="hidden" name="id" value="' . e((string)$r['id']) . '">'
                . '<input type="hidden" name="status" value="rejected"><button class="mini ghost">拒绝</button></form>'
                . '<form method="post" class="delf" data-confirm="删除这条友链申请？删除后无法恢复。"><input type="hidden" name="do" value="fa_delete">'
                . '<input type="hidden" name="p" value="friendapps"><input type="hidden" name="id" value="' . e((string)$r['id']) . '">'
                . '<button class="mini danger">删除</button></form>'
                . '</td></tr>';
        }
        echo '</table>';
    }

    if ($others) {
        echo '<h3 class="sub" style="margin-top:24px">已处理</h3><table class="tbl"><tr><th>站点</th><th>网址</th><th>状态</th><th>时间</th><th class="ops">操作</th></tr>';
        foreach (array_slice($others, 0, 50) as $r) {
            $st = (string)($r['status'] ?? '');
            echo '<tr><td data-label="站点">' . e((string)$r['name']) . '</td>'
                . '<td data-label="网址">' . e(mb_substr((string)($r['url'] ?? ''), 0, 40, 'UTF-8')) . '</td>'
                . '<td data-label="状态">' . ($st === 'approved' ? '已通过' : '已拒绝') . '</td>'
                . '<td data-label="时间">' . e((string)($r['time'] ?? '')) . '</td>'
                . '<td class="ops"><form method="post" class="delf" data-confirm="删除这条友链申请？删除后无法恢复。"><input type="hidden" name="do" value="fa_delete">'
                . '<input type="hidden" name="p" value="friendapps"><input type="hidden" name="id" value="' . e((string)$r['id']) . '">'
                . '<button class="mini danger">删除</button></form></td></tr>';
        }
        echo '</table>';
    }
    echo '</div>';

    view_linkcheck_panel();
    feat_friendfeed_admin_html();
}

/* ---------------- 友链失效检测 ---------------- */
function view_linkcheck_panel(): void {
    $friends = array_values(array_filter(
        (array)($GLOBALS['data']['friends'] ?? []),
        static function ($r) { return is_array($r); }
    ));
    $counts = ['ok' => 0, 'down' => 0, 'none' => 0];
    $downVisible = 0;
    $downList = [];
    foreach ($friends as $fr) {
        $st = (string)($fr['link_status'] ?? '');
        $counts[isset($counts[$st]) ? $st : 'none']++;
        if ($st === 'down' && !linkcheck_is_hidden($fr)) {
            $downVisible++;
            $downList[] = '· ' . (string)($fr['name'] ?? '未命名') . '（' . (string)($fr['url'] ?? '') . '）'
                . (trim((string)($fr['link_error'] ?? '')) !== '' ? ' — ' . trim((string)$fr['link_error']) : '');
        }
    }
    // 批量隐藏二次确认必须列明将隐藏哪些（最多列 20 条，其余计数说明）
    $hideConfirm = '把下面 ' . $downVisible . " 条失效友链在前台隐藏？\n"
        . implode("\n", array_slice($downList, 0, 20))
        . ($downVisible > 20 ? "\n· …另外 " . ($downVisible - 20) . ' 条（见下方列表中标「失效」的）' : '')
        . "\n数据不删，随时可恢复。";

    echo '<style>.lc-down{background:#fee2e2;color:#991b1b;}'
        . 'html[data-theme="dark"] .lc-down{background:#7f1d1d;color:#fecaca;}</style>';
    echo '<div class="panel" style="margin-top:36px"><div class="ptop"><h2>友链检测 <span class="num">共 '
        . count($friends) . ' 条 · 正常 ' . $counts['ok'] . ' · 失效 ' . $counts['down']
        . ' · 未检测 ' . $counts['none'] . '</span></h2>'
        . '<span style="display:flex;gap:8px;flex-wrap:wrap">'
        . ($downVisible > 0
            ? '<form method="post" data-confirm="' . e($hideConfirm) . '" data-confirm-ok="确定隐藏">'
                . '<input type="hidden" name="do" value="linkcheck_hide_down"><input type="hidden" name="p" value="friendapps">'
                . '<button class="btn ghost">隐藏全部失效（' . $downVisible . '）</button></form>'
            : '')
        . ($friends
            ? '<form method="post" id="linkcheckAllForm"><input type="hidden" name="do" value="linkcheck_all">'
                . '<input type="hidden" name="p" value="friendapps">'
                . '<button class="btn" id="linkcheckAllBtn">检测全部</button></form>'
            : '')
        . '</span></div>'
        . '<div id="linkcheckProgress" hidden style="margin:10px 0">'
        . '<div style="height:8px;border-radius:99px;background:var(--tint);overflow:hidden">'
        . '<div id="linkcheckBar" style="height:100%;width:0;background:var(--t1);transition:width .3s"></div></div>'
        . '<p class="hint" id="linkcheckText" role="status" aria-live="polite" style="margin-top:6px"></p></div>'
        . '<p class="hint">失效友链可一键隐藏（数据保留）；增删在「内容 → 友链」。</p>';

    if (!$friends) {
        echo ui_empty_block('还没有友链', '先到「内容 → 友链」新增，或通过上面的申请审核，之后就能在这里检测了。', 'empty',
            '<a class="btn" href="index.php?p=friends&amp;act=new">＋ 新增友链</a>');
        echo '</div>';
        return;
    }

    echo '<div class="tblwrap"><table class="tbl"><thead><tr><th>站点</th><th>网址</th><th>状态</th>'
        . '<th>上次检测</th><th class="ops">操作</th></tr></thead><tbody>';
    foreach ($friends as $fr) {
        $id = (string)($fr['id'] ?? '');
        $url = (string)($fr['url'] ?? '');
        $hidden = linkcheck_is_hidden($fr);
        $err = trim((string)($fr['link_error'] ?? ''));
        echo '<tr data-linkcheck-id="' . e($id) . '" data-linkcheck-name="' . e((string)($fr['name'] ?? '未命名')) . '">'
            . '<td data-label="站点">' . e((string)($fr['name'] ?? '未命名'))
            . ($hidden ? ' <span class="status-badge st-draft">已隐藏</span>' : '') . '</td>'
            . '<td data-label="网址">' . (preg_match('#^https?://#i', $url)
                ? '<a href="' . e($url) . '" target="_blank" rel="noopener noreferrer">' . e(mb_substr($url, 0, 48, 'UTF-8')) . '</a>'
                : e(mb_substr($url, 0, 48, 'UTF-8'))) . '</td>'
            . '<td data-label="状态" data-linkcheck-status>' . linkcheck_badge($fr)
            . ($err !== '' ? '<div class="hint">' . e($err) . '</div>' : '') . '</td>'
            . '<td data-label="上次检测">' . e((string)($fr['last_checked'] ?? '') !== '' ? (string)$fr['last_checked'] : '—') . '</td>'
            . '<td class="ops">';
        if ($hidden) {
            echo '<form method="post" class="sortaction"><input type="hidden" name="do" value="linkcheck_unhide">'
                . '<input type="hidden" name="p" value="friendapps"><input type="hidden" name="id" value="' . e($id) . '">'
                . '<button class="mini">恢复显示</button></form>';
        } elseif ((string)($fr['link_status'] ?? '') === 'down') {
            echo '<form method="post" class="sortaction"><input type="hidden" name="do" value="linkcheck_hide">'
                . '<input type="hidden" name="p" value="friendapps"><input type="hidden" name="id" value="' . e($id) . '">'
                . '<button class="mini">一键隐藏</button></form>';
        }
        echo '<a class="mini" href="index.php?p=friends&amp;act=edit&amp;id=' . e($id) . '">编辑</a>'
            . '</td></tr>';
    }
    echo '</tbody></table></div>';
    // 逐条检测 + 进度（无 JS 时表单走 linkcheck_all 兜底）
    echo <<<'HTML'
<script>
(function(){
  var form=document.getElementById('linkcheckAllForm');
  if(!form||!window.fetch) return;
  form.addEventListener('submit',function(ev){
    ev.preventDefault();
    var rows=[].slice.call(document.querySelectorAll('[data-linkcheck-id]'));
    if(!rows.length) return;
    var btn=document.getElementById('linkcheckAllBtn');
    var box=document.getElementById('linkcheckProgress');
    var bar=document.getElementById('linkcheckBar');
    var text=document.getElementById('linkcheckText');
    var csrf=form.querySelector('input[name="csrf"]');
    btn.disabled=true; btn.textContent='检测中…';
    box.hidden=false;
    var done=0, ok=0, down=0, failed=0;
    function progress(name){
      bar.style.width=Math.round(done/rows.length*100)+'%';
      text.textContent='正在检测 '+done+' / '+rows.length+(name?'：'+name:'')+'（正常 '+ok+' · 失效 '+down+(failed?' · 请求失败 '+failed:'')+'）';
    }
    progress(rows[0].getAttribute('data-linkcheck-name'));
    function step(i){
      if(i>=rows.length){
        bar.style.width='100%';
        text.textContent='检测完成：共 '+rows.length+' 条，正常 '+ok+' 条，失效 '+down+' 条'+(failed?'，'+failed+' 条请求失败（结果未更新）':'')+'。正在刷新列表…';
        setTimeout(function(){ location.href='index.php?p=friendapps'; },900);
        return;
      }
      var row=rows[i];
      var fd=new FormData();
      fd.append('do','linkcheck_one'); fd.append('p','friendapps');
      fd.append('id',row.getAttribute('data-linkcheck-id'));
      if(csrf) fd.append('csrf',csrf.value);
      fetch('index.php',{method:'POST',body:fd,credentials:'same-origin'})
        .then(function(r){ return r.json(); })
        .then(function(j){
          done++;
          if(j&&j.ok){
            if(j.status==='ok') ok++; else down++;
            var cell=row.querySelector('[data-linkcheck-status]');
            if(cell){
              cell.innerHTML='<span class="status-badge '+(j.status==='ok'?'st-live':'lc-down')+'">'
                +(j.status==='ok'?'正常':'失效')+(j.code?' · '+j.code:'')+'</span>'
                +(j.error?'<div class="hint"></div>':'');
              if(j.error) cell.querySelector('.hint').textContent=j.error;
            }
          } else { failed++; }
          progress(i+1<rows.length?rows[i+1].getAttribute('data-linkcheck-name'):'');
          step(i+1);
        })
        .catch(function(){
          done++; failed++;
          progress(i+1<rows.length?rows[i+1].getAttribute('data-linkcheck-name'):'');
          step(i+1);
        });
    }
    step(0);
  });
})();
</script>
HTML;
    echo '</div>';
}

/* ---------------- 后台入口（2.8.2：并入「站点设置」，不再单开模块） ---------------- */
function view_admin_access_block(): void {
    $dir = admin_dir_name();
    $root = defined('DSJIE_ROOT') ? DSJIE_ROOT : dirname(__DIR__);
    $writable = is_writable($root);

    echo '<div class="fldgroup">后台入口（隐藏登录地址）</div>';
    echo '<div class="v3stats"><div class="v3card"><span>当前后台地址</span><b class="sm">' . e(admin_dir_url()) . '</b></div>'
        . '<div class="v3card"><span>站点根目录可写</span><b class="sm">' . ($writable ? '是' : '否（改名需要可写）') . '</b></div></div>';

    echo '<p class="hint">改名后 <code>/admin/</code> 将不存在。系统会移动目录并更新 config.php；写入失败时自动恢复原目录。忘记新地址时，请查看根目录 config.php 中的 <code>ADMIN_DIR</code>。</p>';

    echo '<form method="post" class="fbox narrow" data-confirm="修改后台地址？改完要用新地址登录。">'
        . '<input type="hidden" name="do" value="adminshell_change"><input type="hidden" name="p" value="site">'
        . '<label class="fld"><span>新的后台目录名（字母/数字/下划线/短横线，2-32 位）</span>'
        . '<input name="new_dir" value="" placeholder="例如 my-panel-2026" required pattern="[A-Za-z0-9_\\-]{2,32}"></label>'
        . '<div class="fbtns"><button class="btn">修改后台地址</button></div></form>';

    echo '<ul class="v3ul">'
        . '<li>后台密码建议 12 位以上，避免使用生日或 QQ 号。</li>'
        . '<li>config.php 与 data/ 请收紧权限（目录 755、文件 604），不要使用 777。</li>'
        . '<li>改名后请在「SEO 管理」重新生成 robots.txt。</li>'
        . '<li>可通过 CDN 或 WAF 限制后台路径访问频率，减少撞库尝试。</li>'
        . '</ul>';
}
