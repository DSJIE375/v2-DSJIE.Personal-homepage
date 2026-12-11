<?php
/** DSJIE 个人主页 - 后台管理（模型 + 认证 + GET 状态；POST 路由见 _a1b.php） */
session_start();
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../theme.php';
require_once __DIR__ . '/../setup.php';
require_once __DIR__ . '/../inc/security.php';
require_once __DIR__ . '/../inc/media.php';

/* 未部署 → 自动跳转安装向导（部署过的站点不会触碰 install.php） */
if (!is_file(ADMIN_FILE) || !is_file(IDENTITY_FILE)) {
  header('Location: ../install.php');
  exit;
}

/* ---------- 内容模型：字段即后台表单项 ---------- */
$TYPES = [
  'site' => ['label' => '站点设置', 'kind' => 'settings', 'fields' => [
    ['key'=>'grp_basics','label'=>'基本信息','type'=>'heading'],
    ['key'=>'name','label'=>'站点名（Logo/页头）','type'=>'text'],
    ['key'=>'logo','label'=>'Logo 图片链接（空=显示站点名首字）','type'=>'text'],
    ['key'=>'avatar','label'=>'头像文字（未上传头像图时显示）','type'=>'text'],
    ['key'=>'avatar_img','label'=>'头像图片链接（http 图片地址，空=显示头像文字）','type'=>'text'],
    ['key'=>'slogan1','label'=>'口号第一句（打字机先显示）','type'=>'text'],
    ['key'=>'slogan2','label'=>'口号第二句（第一句退回后显示，循环）','type'=>'text'],
    ['key'=>'welcome','label'=>'欢迎语（口号下方，如：欢迎进入我的个人主页）','type'=>'text'],
    ['key'=>'hero_now','label'=>'首屏「最近在做」状态行（如：DSJIE App v2 开发中；留空不显示）','type'=>'text'],
    ['key'=>'footer','label'=>'页脚版权（每行一条，支持 strong/em/br/a/code 标签）','type'=>'html'],
    ['key'=>'grp_privacy_footer','label'=>'版权区隐私入口','type'=>'heading'],
    ['key'=>'privacy_footer_title','label'=>'隐私入口标题（前台版权板块显示）','type'=>'text'],
    ['key'=>'privacy_footer_desc','label'=>'隐私入口说明（留空不显示说明文字）','type'=>'text'],
    ['key'=>'grp_birthday','label'=>'生日彩蛋','type'=>'heading'],
    ['key'=>'birthday_enabled','label'=>'生日彩蛋','type'=>'select','options'=>[['value'=>'1','label'=>'启用'],['value'=>'0','label'=>'关闭']]],
    ['key'=>'birthday_calendar','label'=>'日期历法','type'=>'select','options'=>[['value'=>'solar','label'=>'公历'],['value'=>'lunar','label'=>'农历']]],
    ['key'=>'birthday_date','label'=>'生日日期（MM-DD）','type'=>'birthdaydate'],
    ['key'=>'birthday_message','label'=>'生日祝福语','type'=>'textarea'],
    ['key'=>'grp_contact','label'=>'联系与按钮','type'=>'heading'],
    ['key'=>'contact_text','label'=>'联系按钮文字','type'=>'text'],
    ['key'=>'contact_url','label'=>'联系方式链接（mailto: 或 https:）','type'=>'text'],
    ['key'=>'ct_phone','label'=>'联系手机（多个用、分隔；前台自动打码如 138****5678；留空隐藏）','type'=>'text'],
    ['key'=>'ct_email','label'=>'联系邮箱（多个用、分隔；前台展示；留空隐藏）','type'=>'text'],
    ['key'=>'ct_addr','label'=>'地址信息（前台展示，建议写到市级；留空隐藏）','type'=>'text'],
    ['key'=>'blog_text','label'=>'博客按钮文字（留空则不显示）','type'=>'text'],
    ['key'=>'blog_url','label'=>'博客链接（https://…）','type'=>'text'],
    ['key'=>'grp_mail','label'=>'邮件通知','type'=>'heading'],
    ['key'=>'smtp_host','label'=>'SMTP 服务器地址','type'=>'text'],
    ['key'=>'smtp_port','label'=>'SMTP 端口（常用 SSL 465 / STARTTLS 587）','type'=>'text'],
    ['key'=>'smtp_secure','label'=>'SMTP 加密方式','type'=>'select','options'=>[['value'=>'tls','label'=>'STARTTLS'],['value'=>'ssl','label'=>'SSL/TLS'],['value'=>'none','label'=>'不加密']]],
    ['key'=>'smtp_username','label'=>'SMTP 登录账号','type'=>'text'],
    ['key'=>'smtp_password','label'=>'SMTP 密码/授权码（留空保持原值）','type'=>'secret'],
    ['key'=>'mail_notify_to','label'=>'新留言通知收件邮箱（留空关闭新留言通知）','type'=>'text'],
    ['key'=>'mail_from','label'=>'通知发件邮箱（通常与 SMTP 账号相同）','type'=>'text'],
    ['key'=>'grp_master','label'=>'留言身份（站长标签）','type'=>'heading'],
    ['key'=>'master_qq','label'=>'站长 QQ 号（该 QQ+口令提交的留言/回复显示站长标签，5-12 位数字）','type'=>'text'],
    ['key'=>'master_pwd','label'=>'站长身份口令（QQ 与口令同时匹配才生效，留空不启用）','type'=>'text'],
    ['key'=>'grp_theme','label'=>'背景设置','type'=>'heading'],
    ['key'=>'bg_image','label'=>'全站背景图片链接（贴图片 URL 或 /uploads/xx.jpg 路径，铺满整页自动加明暗遮罩保证可读；留空 = 不显示背景图）','type'=>'text'],
    ['key'=>'grp_beian','label'=>'备案信息','type'=>'heading'],
    ['key'=>'icp_text','label'=>'ICP 备案号（留空则不显示）','type'=>'text'],
    ['key'=>'icp_url','label'=>'ICP 备案链接（默认工信部官网）','type'=>'text'],
    ['key'=>'gp_text','label'=>'公安备案号（留空则不显示）','type'=>'text'],
    ['key'=>'gp_url','label'=>'公安备案链接（默认公安部官网）','type'=>'text'],
    ['key'=>'grp_seo','label'=>'SEO 设置','type'=>'heading'],
    ['key'=>'seo_title','label'=>'网站标题','type'=>'text'],
    ['key'=>'seo_desc','label'=>'SEO 描述','type'=>'textarea'],
    ['key'=>'seo_keywords','label'=>'SEO 关键词','type'=>'text'],
    ['key'=>'baidu_verify','label'=>'百度站长验证码（meta 的 content 值，留空不输出）','type'=>'text'],
    ['key'=>'grp_app','label'=>'App 下载模块','type'=>'heading'],
    ['key'=>'app_title','label'=>'应用名称','type'=>'text'],
    ['key'=>'app_version','label'=>'应用版本','type'=>'text'],
    ['key'=>'app_intro','label'=>'应用介绍','type'=>'textarea'],
    ['key'=>'app_use','label'=>'应用用途（每行一项）','type'=>'textarea'],
    ['key'=>'app_file','label'=>'安装包（可上传或填写 URL）','type'=>'upload','dir'=>'files','accept'=>'.apk,.exe,.msi,.dmg,.ipa,.appx,.aab,.zip','allow_url'=>true],
    ['key'=>'app_size','label'=>'安装包大小（外链可手动填写；本站上传自动读取）','type'=>'text'],
  ]],
  'about' => ['label' => '关于我', 'kind' => 'settings', 'fields' => [
    ['key'=>'intro','label'=>'简介（支持 <strong> 加粗）','type'=>'html'],
    ['key'=>'radar','label'=>'雷达图与技能标签（每行一条：名称:0-100；上方标签会从名称自动生成）','type'=>'textarea'],
  ]],
  'works' => ['label' => '作品管理', 'kind' => 'list', 'fields' => [
    ['key'=>'title','label'=>'标题','type'=>'text'],
    ['key'=>'date','label'=>'日期（YYYY-MM-DD，留空=创建时间）','type'=>'text'],
    ['key'=>'desc','label'=>'简介','type'=>'textarea','list'=>false],
    ['key'=>'tech','label'=>'技术栈','type'=>'text','list'=>false],
    ['key'=>'pic','label'=>'展示图（图片链接，空=标题首字）','type'=>'text'],
    ['key'=>'link','label'=>'链接（空=不跳转）','type'=>'text','list'=>false],
    ['key'=>'cat','label'=>'分类（如：开源项目 / 客户端）','type'=>'text'],
    ['key'=>'tags','label'=>'标签（逗号分隔，如：PHP,前端）','type'=>'text'],
    ['key'=>'grp_sched','label'=>'发布与 SEO','type'=>'heading'],
    ['key'=>'publish_at','label'=>'定时发布（YYYY-MM-DD HH:MM，留空=立即发布）','type'=>'datetime','list'=>false],
    ['key'=>'seo_title','label'=>'SEO 标题（留空=用标题）','type'=>'text','list'=>false],
    ['key'=>'seo_keywords','label'=>'SEO 关键词（逗号分隔）','type'=>'text','list'=>false],
    ['key'=>'seo_desc','label'=>'SEO 描述（留空自动取简介）','type'=>'textarea','list'=>false],
  ]],
  'essays' => ['label' => '笔记管理', 'kind' => 'list', 'fields' => [
    ['key'=>'title','label'=>'标题','type'=>'text'],
    ['key'=>'date','label'=>'日期（2026.10.16）','type'=>'text'],
    ['key'=>'excerpt','label'=>'摘要','type'=>'textarea'],
    ['key'=>'content','label'=>'正文（支持 Markdown，带实时预览）','type'=>'md','list'=>false],
    ['key'=>'cat','label'=>'分类（如：技术笔记 / 随手记）','type'=>'text'],
    ['key'=>'tags','label'=>'标签（逗号分隔）','type'=>'text'],
    ['key'=>'grp_sched','label'=>'发布与 SEO','type'=>'heading'],
    ['key'=>'publish_at','label'=>'定时发布（YYYY-MM-DD HH:MM，留空=立即发布）','type'=>'datetime','list'=>false],
    ['key'=>'seo_title','label'=>'SEO 标题（留空=用标题）','type'=>'text','list'=>false],
    ['key'=>'seo_keywords','label'=>'SEO 关键词（逗号分隔）','type'=>'text','list'=>false],
    ['key'=>'seo_desc','label'=>'SEO 描述（留空自动取正文前 150 字）','type'=>'textarea','list'=>false],
  ]],
  'gallery' => ['label' => '图库管理', 'kind' => 'list', 'fields' => [
    ['key'=>'caption','label'=>'图片说明','type'=>'text'],
    ['key'=>'date','label'=>'日期（2026.10）','type'=>'text'],
    ['key'=>'img','label'=>'图片','type'=>'upload','dir'=>'uploads','accept'=>'image/*','allow_url'=>true],
    ['key'=>'tags','label'=>'标签（逗号分隔）','type'=>'text'],
    ['key'=>'publish_at','label'=>'定时发布（留空=立即发布）','type'=>'datetime','list'=>false],
  ]],
  'music' => ['label' => '音乐播放器', 'kind' => 'music', 'fields' => []],
  'downloads' => ['label' => '下载管理', 'kind' => 'list', 'fields' => [
    ['key'=>'title','label'=>'文件名','type'=>'text'],
    ['key'=>'date','label'=>'日期（YYYY-MM-DD，留空=创建时间）','type'=>'text'],
    ['key'=>'note','label'=>'说明（128 KB · 简历）','type'=>'text'],
    ['key'=>'file','label'=>'文件','type'=>'upload','dir'=>'files','accept'=>'*/*','allow_url'=>true],
    ['key'=>'tags','label'=>'标签（逗号分隔）','type'=>'text'],
    ['key'=>'publish_at','label'=>'定时发布（留空=立即发布）','type'=>'datetime','list'=>false],
  ]],
  'updates' => ['label' => '动态管理', 'kind' => 'list', 'fields' => [
    ['key'=>'date','label'=>'日期','type'=>'text'],
    ['key'=>'title','label'=>'标题','type'=>'text'],
    ['key'=>'text','label'=>'内容','type'=>'textarea','list'=>false],
    ['key'=>'tags','label'=>'标签（逗号分隔）','type'=>'text'],
    ['key'=>'publish_at','label'=>'定时发布（留空=立即发布）','type'=>'datetime','list'=>false],
  ]],
  'friends' => ['label' => '友链管理', 'kind' => 'list', 'fields' => [
    ['key'=>'name','label'=>'名称','type'=>'text'],
    ['key'=>'date','label'=>'日期（YYYY-MM-DD，留空=创建时间）','type'=>'text'],
    ['key'=>'url','label'=>'网址','type'=>'text'],
    ['key'=>'desc','label'=>'简介','type'=>'text'],
    ['key'=>'avatar','label'=>'头像（填图片链接显示图片，留单字显示文字，空=取首字）','type'=>'text'],
  ]],
  'visits' => ['label' => '访问日志', 'kind' => 'visits', 'fields' => []],
  'analytics' => ['label' => '点击统计', 'kind' => 'analytics', 'fields' => []],
  'messages' => ['label' => '留言管理', 'kind' => 'messages', 'fields' => []],
  'account' => ['label' => '账号管理', 'kind' => 'account', 'fields' => []],
'perf' => ['label' => '站点体检', 'kind' => 'perf', 'fields' => []],
  'insight' => ['label' => '数据分析', 'kind' => 'insight', 'fields' => []],
  'studio' => ['label' => '装修中心', 'kind' => 'studio', 'fields' => []],
  'release' => ['label' => '版本与升级', 'kind' => 'release', 'fields' => []],
  'backup' => ['label' => '备份恢复', 'kind' => 'backup', 'fields' => []],
  'trash' => ['label' => '回收站', 'kind' => 'trash', 'fields' => []],
  'seo' => ['label' => 'SEO 管理', 'kind' => 'seo', 'fields' => []],
  'langs' => ['label' => '多语言', 'kind' => 'i18n', 'fields' => []],
  'mail' => ['label' => '邮件通知', 'kind' => 'mail', 'fields' => []],
  'export' => ['label' => '数据导出', 'kind' => 'export', 'fields' => []],
  'friendapps' => ['label' => '友链申请', 'kind' => 'friendapps', 'fields' => []],

];

$TYPES = array_replace(
    array_fill_keys(['site', 'about', 'works', 'essays', 'gallery', 'updates', 'friends', 'downloads', 'music', 'messages', 'visits', 'analytics', 'perf', 'insight', 'studio', 'release', 'backup', 'trash', 'seo', 'langs', 'mail', 'export', 'friendapps', 'account'], []),
    $TYPES
);

/* 导航按用途分组，便于快速找到对应模块 */
$__order = ['site', 'about', 'studio',
            'works', 'essays', 'gallery', 'updates', 'friends', 'downloads', 'music',
            'messages', 'friendapps', 'visits', 'analytics', 'insight',
            'seo', 'langs', 'mail', 'export',
            'release', 'backup', 'trash',
            'perf', 'account'];
$__ordered = [];
foreach ($__order as $__k) if (isset($TYPES[$__k])) $__ordered[$__k] = $TYPES[$__k];
foreach ($TYPES as $__k => $__v) if (!isset($__ordered[$__k])) $__ordered[$__k] = $__v;
$TYPES = $__ordered;
unset($__order, $__ordered, $__k, $__v);

/* ---------- 字段读写 ---------- */
function fld_post(array $f): string {
    $v = (string)($_POST[$f['key']] ?? '');
    if (($f['type'] ?? '') === 'datetime') {
        $v = str_replace('T', ' ', trim($v));
        if ($v === '') return '';
        $ts = strtotime($v);
        return $ts === false ? '' : date('Y-m-d H:i', $ts);
    }
    if ($f['type'] === 'html')     return trim(strip_tags($v, '<strong><em><br><a><code>'));
    if ($f['type'] === 'big' || $f['type'] === 'md') return mb_substr(trim($v), 0, 60000, 'UTF-8');
    if ($f['type'] === 'textarea') return mb_substr(trim(strip_tags($v)), 0, 2000, 'UTF-8');
    return clean_text($v, 300);
}

require __DIR__ . '/_b1.php';
require __DIR__ . '/_b2.php';
require __DIR__ . '/_b3.php';
require __DIR__ . '/_b4.php';
require __DIR__ . '/_b5.php';
require __DIR__ . '/_c1.php';
require __DIR__ . '/_c2.php';
require __DIR__ . '/_a1b.php';

/* ---------- GET 状态 ---------- */
$logged = !empty($_SESSION['admin']);
$pnow = preg_replace('/[^a-z]/', '', (string)($_GET['p'] ?? 'site'));
if ($pnow === '' || !isset($TYPES[$pnow])) $pnow = 'site';
$act = (string)($_GET['act'] ?? '');
$msg = (string)($_GET['msg'] ?? '');
?>
