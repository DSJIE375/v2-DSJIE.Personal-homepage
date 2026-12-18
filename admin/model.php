<?php
/** DSJIE 个人主页 - 后台模型（内容类型与字段定义 + 认证状态；POST 路由见 post-router.php） */
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../theme.php';
require_once __DIR__ . '/../setup.php';
require_once __DIR__ . '/../inc/security.php';
/* 会话加固走安全层（HttpOnly/SameSite/HTTPS 时 Secure）；旧版无此函数时退回原生 */
if (function_exists('sec_session_start')) sec_session_start();
elseif (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../inc/media.php';
require_once __DIR__ . '/../inc/adminshell.php';
require_once __DIR__ . '/helpers.php';

/* 极端输入：后台 GET 参数一律标量，?p[]=x 这类数组直接当空，不强转 "Array" */
foreach ($_GET as $gk => $gv) {
    if (!is_scalar($gv)) $_GET[$gk] = '';
}

/* 未部署 → 自动跳转安装向导（部署过的站点不会触碰 install.php） */
if (!is_file(ADMIN_FILE) || !is_file(IDENTITY_FILE)) {
  header('Location: ../install.php');
  exit;
}

/*
 * 内容模型：字段即后台表单项。
 * 说明写法统一为人话四件套：短标题 label + 一句说明 help（含例子与「留空会怎样」）
 * + 前台位置 where。adv=true 的字段/分组默认折叠进「高级选项」。
 * 字段 key 与旧版完全一致，数据格式零迁移。
 */
$TYPES = [
  'overview' => ['label' => '概览', 'kind' => 'overview', 'fields' => []],
  'site' => ['label' => '站点设置', 'kind' => 'settings', 'fields' => [
    ['key'=>'grp_basics','label'=>'基本信息','type'=>'heading'],
    ['key'=>'name','label'=>'站点名','type'=>'text','help'=>'显示在页头和浏览器标题里，例如「张三的个人主页」。','where'=>'页头 · 浏览器标题'],
    ['key'=>'nickname','label'=>'昵称','type'=>'text','help'=>'称呼你本人的名字，显示在头像下方、生日祝福、分享卡片等地方，例如「张三」。留空则用站点名。','where'=>'头像下方 · 生日祝福'],
    ['key'=>'logo','label'=>'Logo 图片','type'=>'text','help'=>'贴图片链接；留空就显示站点名的第一个字。','where'=>'页头'],
    ['key'=>'avatar','label'=>'头像文字','type'=>'text','help'=>'没上传头像图时显示的文字，例如名字首字「张」。','where'=>'侧栏头像'],
    ['key'=>'avatar_img','label'=>'头像图片','type'=>'text','help'=>'贴图片链接，或点「从媒体库选图」；留空显示头像文字。','where'=>'侧栏头像'],
    ['key'=>'slogan1','label'=>'口号第一句','type'=>'text','help'=>'首屏打字机先显示这句，例如「你好，我是张三」。','where'=>'首屏'],
    ['key'=>'slogan2','label'=>'口号第二句','type'=>'text','help'=>'第一句退回后显示这句，两句循环。','where'=>'首屏'],
    ['key'=>'welcome','label'=>'欢迎语','type'=>'text','help'=>'口号下方的一行小字，例如「欢迎来到我的个人主页」；留空不显示。','where'=>'首屏'],
    ['key'=>'hero_now','label'=>'最近在做','type'=>'text','help'=>'首屏状态行，例如「新 App 开发中」；留空不显示。','where'=>'首屏'],
    ['key'=>'footer','label'=>'页脚版权','type'=>'html','help'=>'每行一条，例如「© 2026 张三」。支持加粗等简单标签。','where'=>'页脚'],
    ['key'=>'grp_privacy_footer','label'=>'版权区隐私入口','type'=>'heading'],
    ['key'=>'privacy_footer_title','label'=>'隐私入口标题','type'=>'text','help'=>'版权板块里隐私说明的标题。','where'=>'首页版权区'],
    ['key'=>'privacy_footer_desc','label'=>'隐私入口说明','type'=>'text','help'=>'标题下的一句说明；留空不显示说明文字。','where'=>'首页版权区'],
    ['key'=>'grp_birthday','label'=>'生日彩蛋','type'=>'heading'],
    ['key'=>'birthday_enabled','label'=>'生日彩蛋','type'=>'select','options'=>[['value'=>'1','label'=>'启用'],['value'=>'0','label'=>'关闭']],'help'=>'开启后首页显示距下次生日的天数，生日当天有祝福彩蛋。','where'=>'首页'],
    ['key'=>'birthday_calendar','label'=>'日期历法','type'=>'select','options'=>[['value'=>'solar','label'=>'公历'],['value'=>'lunar','label'=>'农历']],'help'=>'生日按公历还是农历算。','where'=>'首页'],
    ['key'=>'birthday_year','label'=>'出生年份','type'=>'year','help'=>'例如 2003。填了生日蛋糕上会出现你的生肖小动物，倒计时卡片也会带上；留空不显示。按农历过生日就填农历年份。','where'=>'首页生日彩蛋'],
    ['key'=>'birthday_date','label'=>'生日日期','type'=>'birthdaydate','help'=>'只填月-日。','where'=>'首页'],
    ['key'=>'birthday_message','label'=>'生日祝福语','type'=>'textarea','help'=>'生日当天显示的祝福，例如「生日快乐！」。','where'=>'首页'],
    ['key'=>'grp_contact','label'=>'联系方式','type'=>'heading'],
    ['key'=>'contact_text','label'=>'联系按钮文字','type'=>'text','help'=>'侧栏联系按钮上的字，例如「联系我」。','where'=>'侧栏按钮'],
    ['key'=>'contact_url','label'=>'联系按钮链接','type'=>'text','help'=>'点按钮去哪，例如 mailto:hi@example.com 或 https://…。','where'=>'侧栏按钮'],
    ['key'=>'ct_phone','label'=>'联系手机','type'=>'text','help'=>'多个用、分隔；前台自动打码如 138****5678；留空隐藏。','where'=>'首页联系区'],
    ['key'=>'ct_email','label'=>'联系邮箱','type'=>'text','help'=>'多个用、分隔；这是展示给访客看的邮箱，留空隐藏。','where'=>'首页联系区'],
    ['key'=>'ct_addr','label'=>'地址','type'=>'text','help'=>'建议只写到市级，例如「广东 · 深圳」；留空隐藏。','where'=>'首页联系区'],
    ['key'=>'blog_text','label'=>'博客按钮文字','type'=>'text','help'=>'例如「我的博客」；留空不显示这个按钮。','where'=>'侧栏按钮'],
    ['key'=>'blog_url','label'=>'博客链接','type'=>'text','help'=>'博客地址，https:// 开头。','where'=>'侧栏按钮'],
    ['key'=>'grp_beian','label'=>'备案信息','type'=>'heading'],
    ['key'=>'icp_text','label'=>'ICP 备案号','type'=>'text','help'=>'例如「粤ICP备12345678号」；留空不显示。','where'=>'页脚'],
    ['key'=>'icp_url','label'=>'ICP 备案链接','type'=>'text','help'=>'点备案号去哪；留空用工信部官网。','where'=>'页脚'],
    ['key'=>'gp_text','label'=>'公安备案号','type'=>'text','help'=>'例如「粤公网安备 44030000000000号」；留空不显示。','where'=>'页脚'],
    ['key'=>'gp_url','label'=>'公安备案链接','type'=>'text','help'=>'点公安备案号去哪；留空用公安部官网。','where'=>'页脚'],
    ['key'=>'grp_mail','label'=>'邮件通知（高级）','type'=>'heading','adv'=>true],
    ['key'=>'smtp_host','label'=>'发信服务器','type'=>'text','help'=>'SMTP 服务器地址，邮箱服务商会提供，例如 smtp.qq.com。不填就不发留言通知邮件。','where'=>'通知邮件','adv'=>true],
    ['key'=>'smtp_port','label'=>'发信端口','type'=>'text','help'=>'常用 465（SSL）或 587（STARTTLS），和加密方式配套填。','where'=>'通知邮件','adv'=>true],
    ['key'=>'smtp_secure','label'=>'加密方式','type'=>'select','options'=>[['value'=>'tls','label'=>'STARTTLS'],['value'=>'ssl','label'=>'SSL/TLS'],['value'=>'none','label'=>'不加密']],'help'=>'465 端口选 SSL/TLS，587 选 STARTTLS。','where'=>'通知邮件','adv'=>true],
    ['key'=>'smtp_username','label'=>'发信邮箱账号','type'=>'text','help'=>'登录发信服务器的账号，通常就是邮箱地址。','where'=>'通知邮件','adv'=>true],
    ['key'=>'smtp_password','label'=>'发信密码/授权码','type'=>'secret','help'=>'多数邮箱要用「授权码」而不是登录密码。留空保持原值不变。','where'=>'通知邮件','adv'=>true],
    ['key'=>'mail_notify_to','label'=>'通知收件邮箱','type'=>'text','help'=>'新留言提醒发到这个邮箱；留空关闭新留言通知。','where'=>'你的收件箱','adv'=>true],
    ['key'=>'mail_from','label'=>'通知发件邮箱','type'=>'text','help'=>'通知邮件显示的发件人，通常与发信账号相同。','where'=>'通知邮件','adv'=>true],
    ['key'=>'grp_master','label'=>'留言身份（高级）','type'=>'heading','adv'=>true],
    ['key'=>'master_qq','label'=>'站长 QQ 号','type'=>'text','help'=>'用这个 QQ + 下面的口令留言/回复时，会显示「站长」标签。5-12 位数字。QQ 和口令都要填，标签才会出现。','where'=>'留言板','adv'=>true],
    ['key'=>'master_pwd','label'=>'站长身份口令','type'=>'text','help'=>'留言时填的校验口令，QQ 与口令同时对上才显示站长标签；留空不显示标签。别用后台登录密码。','where'=>'留言板','adv'=>true],
    ['key'=>'grp_app','label'=>'App 下载（高级）','type'=>'heading','adv'=>true],
    ['key'=>'app_title','label'=>'应用名称','type'=>'text','help'=>'App 下载板块的标题。','where'=>'首页 App 区','adv'=>true],
    ['key'=>'app_version','label'=>'应用版本','type'=>'text','help'=>'例如 v2.0.0。','where'=>'首页 App 区','adv'=>true],
    ['key'=>'app_intro','label'=>'应用介绍','type'=>'textarea','help'=>'一两句介绍这个 App 是做什么的。','where'=>'首页 App 区','adv'=>true],
    ['key'=>'app_use','label'=>'应用用途','type'=>'textarea','help'=>'每行一项，例如「离线阅读」。','where'=>'首页 App 区','adv'=>true],
    ['key'=>'app_file','label'=>'安装包','type'=>'upload','dir'=>'files','accept'=>'.apk,.exe,.msi,.dmg,.ipa,.appx,.aab,.zip','allow_url'=>true,'help'=>'上传安装包，或填下载链接，二选一。','where'=>'首页 App 区','adv'=>true],
    ['key'=>'app_size','label'=>'安装包大小','type'=>'text','help'=>'本站上传会自动读取；外链可手动填，例如 12 MB。','where'=>'首页 App 区','adv'=>true],
  ]],
  'about' => ['label' => '关于我', 'kind' => 'settings', 'fields' => [
    ['key'=>'intro','label'=>'简介','type'=>'html','help'=>'介绍你自己，支持 <strong> 加粗。','where'=>'首页关于区'],
    ['key'=>'radar','label'=>'技能评分','type'=>'textarea','help'=>'每行写一个技能和分数（0–100），例如 PHP:85。雷达图和技能标签会自动生成。','where'=>'首页关于区'],
  ]],
  'works' => ['label' => '作品', 'kind' => 'list', 'fields' => [
    ['key'=>'title','label'=>'标题','type'=>'text','help'=>'作品名，必填。','where'=>'首页作品区'],
    ['key'=>'desc','label'=>'简介','type'=>'textarea','list'=>false,'help'=>'一两句说清这个作品是做什么的。','where'=>'首页作品区'],
    ['key'=>'pic','label'=>'展示图','type'=>'text','help'=>'贴图片链接、拖图片进来，或点「从媒体库选图」；留空显示标题首字。','where'=>'首页作品区'],
    ['key'=>'date','label'=>'日期','type'=>'text','help'=>'默认今天，格式 2026-10-16。','where'=>'首页作品区'],
    ['key'=>'cat','label'=>'分类','type'=>'text','help'=>'点下面的常用分类，或自己写，例如「开源项目」。','where'=>'首页作品区'],
    ['key'=>'tags','label'=>'标签','type'=>'text','help'=>'逗号分隔，可点选常用标签，例如 PHP,前端。','where'=>'首页作品区'],
    ['key'=>'tech','label'=>'技术栈','type'=>'text','list'=>false,'help'=>'例如 PHP / MySQL / Vue。','where'=>'作品详情'],
    ['key'=>'link','label'=>'链接','type'=>'text','list'=>false,'help'=>'作品地址；留空不跳转。','where'=>'首页作品区'],
    ['key'=>'grp_sched','label'=>'发布与 SEO（高级）','type'=>'heading','adv'=>true],
    ['key'=>'publish_at','label'=>'定时发布','type'=>'datetime','list'=>false,'help'=>'留空立即发布；填未来时间则到点自动上线。','where'=>'前台可见时间','adv'=>true],
    ['key'=>'seo_title','label'=>'SEO 标题','type'=>'text','list'=>false,'help'=>'留空用标题。','where'=>'搜索结果','adv'=>true],
    ['key'=>'seo_keywords','label'=>'SEO 关键词','type'=>'text','list'=>false,'help'=>'逗号分隔。','where'=>'搜索结果','adv'=>true],
    ['key'=>'seo_desc','label'=>'SEO 描述','type'=>'textarea','list'=>false,'help'=>'留空自动取简介。','where'=>'搜索结果','adv'=>true],
  ]],
  'essays' => ['label' => '笔记', 'kind' => 'list', 'fields' => [
    ['key'=>'title','label'=>'标题','type'=>'text','help'=>'必填。','where'=>'首页笔记区'],
    ['key'=>'content','label'=>'正文','type'=>'md','list'=>false,'help'=>'支持 Markdown，右边实时预览；图片可直接拖进来或粘贴。','where'=>'笔记详情'],
    ['key'=>'excerpt','label'=>'摘要','type'=>'textarea','help'=>'列表里显示的一小段；留空自动取正文开头。','where'=>'首页笔记区'],
    ['key'=>'date','label'=>'日期','type'=>'text','help'=>'默认今天，格式 2026-10-16。','where'=>'首页笔记区'],
    ['key'=>'cat','label'=>'分类','type'=>'text','help'=>'点下面的常用分类，或自己写，例如「技术笔记」。','where'=>'首页笔记区'],
    ['key'=>'tags','label'=>'标签','type'=>'text','help'=>'逗号分隔，可点选常用标签。','where'=>'首页笔记区'],
    ['key'=>'grp_sched','label'=>'发布与 SEO（高级）','type'=>'heading','adv'=>true],
    ['key'=>'publish_at','label'=>'定时发布','type'=>'datetime','list'=>false,'help'=>'留空立即发布；填未来时间则到点自动上线。','where'=>'前台可见时间','adv'=>true],
    ['key'=>'seo_title','label'=>'SEO 标题','type'=>'text','list'=>false,'help'=>'留空用标题。','where'=>'搜索结果','adv'=>true],
    ['key'=>'seo_keywords','label'=>'SEO 关键词','type'=>'text','list'=>false,'help'=>'逗号分隔。','where'=>'搜索结果','adv'=>true],
    ['key'=>'seo_desc','label'=>'SEO 描述','type'=>'textarea','list'=>false,'help'=>'留空自动取正文前 150 字。','where'=>'搜索结果','adv'=>true],
  ]],
  'gallery' => ['label' => '图库', 'kind' => 'list', 'fields' => [
    ['key'=>'caption','label'=>'图片说明','type'=>'text','help'=>'这张图叫什么，必填。','where'=>'首页图库区'],
    ['key'=>'img','label'=>'图片','type'=>'upload','dir'=>'uploads','accept'=>'image/*','allow_url'=>true,'help'=>'上传图片、填图片链接，或在媒体库里选一张已有的。','where'=>'首页图库区'],
    ['key'=>'date','label'=>'日期','type'=>'text','help'=>'默认本月，格式 2026-10。','where'=>'首页图库区'],
    ['key'=>'tags','label'=>'标签','type'=>'text','help'=>'逗号分隔，可点选常用标签。','where'=>'首页图库区'],
    ['key'=>'grp_sched','label'=>'发布（高级）','type'=>'heading','adv'=>true],
    ['key'=>'publish_at','label'=>'定时发布','type'=>'datetime','list'=>false,'help'=>'留空立即发布；填未来时间则到点自动上线。','where'=>'前台可见时间','adv'=>true],
  ]],
  'music' => ['label' => '音乐播放器', 'kind' => 'music', 'fields' => []],
  'downloads' => ['label' => '下载', 'kind' => 'list', 'fields' => [
    ['key'=>'title','label'=>'文件名','type'=>'text','help'=>'必填，例如「我的简历.pdf」。','where'=>'首页下载区'],
    ['key'=>'file','label'=>'文件','type'=>'upload','dir'=>'files','accept'=>'*/*','allow_url'=>true,'help'=>'上传文件，或填文件链接，二选一。','where'=>'首页下载区'],
    ['key'=>'note','label'=>'说明','type'=>'text','help'=>'例如「128 KB · 简历」。','where'=>'首页下载区'],
    ['key'=>'date','label'=>'日期','type'=>'text','help'=>'默认今天，格式 2026-10-16。','where'=>'首页下载区'],
    ['key'=>'tags','label'=>'标签','type'=>'text','help'=>'逗号分隔，可点选常用标签。','where'=>'首页下载区'],
    ['key'=>'grp_sched','label'=>'发布（高级）','type'=>'heading','adv'=>true],
    ['key'=>'publish_at','label'=>'定时发布','type'=>'datetime','list'=>false,'help'=>'留空立即发布；填未来时间则到点自动上线。','where'=>'前台可见时间','adv'=>true],
  ]],
  'updates' => ['label' => '动态', 'kind' => 'list', 'fields' => [
    ['key'=>'title','label'=>'标题','type'=>'text','help'=>'必填，一句话说清发生了什么。','where'=>'首页动态区'],
    ['key'=>'text','label'=>'内容','type'=>'textarea','list'=>false,'help'=>'补充说明，可留空。','where'=>'首页动态区'],
    ['key'=>'date','label'=>'日期','type'=>'text','help'=>'默认今天，格式 2026-10-16。','where'=>'首页动态区'],
    ['key'=>'tags','label'=>'标签','type'=>'text','help'=>'逗号分隔，可点选常用标签。','where'=>'首页动态区'],
    ['key'=>'grp_sched','label'=>'发布（高级）','type'=>'heading','adv'=>true],
    ['key'=>'publish_at','label'=>'定时发布','type'=>'datetime','list'=>false,'help'=>'留空立即发布；填未来时间则到点自动上线。','where'=>'前台可见时间','adv'=>true],
  ]],
  'friends' => ['label' => '友链', 'kind' => 'list', 'fields' => [
    ['key'=>'name','label'=>'名称','type'=>'text','help'=>'对方站点名，必填。','where'=>'首页友链区'],
    ['key'=>'url','label'=>'网址','type'=>'text','help'=>'对方站点地址，https:// 开头。','where'=>'首页友链区'],
    ['key'=>'desc','label'=>'简介','type'=>'text','help'=>'一句话介绍对方站点。','where'=>'首页友链区'],
    ['key'=>'avatar','label'=>'头像','type'=>'text','help'=>'贴图片链接显示图片，填单字显示文字，留空取名称首字。','where'=>'首页友链区'],
    ['key'=>'date','label'=>'日期','type'=>'text','help'=>'默认今天，格式 2026-10-16。','where'=>'后台列表'],
  ]],
  'media' => ['label' => '媒体库', 'kind' => 'media', 'fields' => []],
  'messages' => ['label' => '留言管理', 'kind' => 'messages', 'fields' => []],
  'friendapps' => ['label' => '友链申请', 'kind' => 'friendapps', 'fields' => []],
  'data' => ['label' => '数据中心', 'kind' => 'data', 'fields' => []],
  'seo' => ['label' => 'SEO 管理', 'kind' => 'seo', 'fields' => []],
  'mail' => ['label' => '邮件通知', 'kind' => 'mail', 'fields' => []],
  'langs' => ['label' => '多语言', 'kind' => 'i18n', 'fields' => []],
  'studio' => ['label' => '装修中心', 'kind' => 'studio', 'fields' => []],
  'backup' => ['label' => '备份恢复', 'kind' => 'backup', 'fields' => []],
  'trash' => ['label' => '回收站', 'kind' => 'trash', 'fields' => []],
  'export' => ['label' => '数据导出', 'kind' => 'export', 'fields' => []],
  'release' => ['label' => '版本升级', 'kind' => 'release', 'fields' => []],
  'perf' => ['label' => '部署体检', 'kind' => 'perf', 'fields' => []],
  'loginlog' => ['label' => '登录日志', 'kind' => 'loginlog', 'fields' => []],
  'account' => ['label' => '账号管理', 'kind' => 'account', 'fields' => []],
  'subscribers' => ['label' => '订阅名单', 'kind' => 'subscribers', 'fields' => []],
];

/* 页面顺序 = 7 组导航顺序（概览/内容/页面与外观/站点设置/互动/数据/系统） */
$__order = ['overview',
            'works', 'essays', 'gallery', 'updates', 'downloads', 'friends', 'music', 'media',
            'about', 'studio',
            'site', 'seo', 'mail', 'langs',
            'messages', 'friendapps', 'subscribers',
            'data',
            'backup', 'trash', 'export', 'release', 'perf', 'loginlog', 'account'];
$__ordered = [];
foreach ($__order as $__k) if (isset($TYPES[$__k])) $__ordered[$__k] = $TYPES[$__k];
foreach ($TYPES as $__k => $__v) if (!isset($__ordered[$__k])) $__ordered[$__k] = $__v;
$TYPES = $__ordered;
unset($__order, $__ordered, $__k, $__v);

/* ---------- 字段读写 ----------
 * 截断不再静默：超长字段记进 $GLOBALS['fld_truncated']，保存后提示站长；
 * 日期/定时/链接填错记进 $GLOBALS['fld_errors']，路由据此拒绝保存（不丢输入）；
 * 数组型参数直接报错，不存成 "Array"。 */
function fld_limit(array $f): int {
    switch ((string)($f['type'] ?? 'text')) {
        case 'big': case 'md': return 60000;
        case 'html': return 20000;
        case 'textarea': return 2000;
        default: return 300;
    }
}

function fld_note_truncated(array $f, string $before, string $after): void {
    if (text_grapheme_len($before) > text_grapheme_len($after)) {
        $GLOBALS['fld_truncated'][] = ($f['label'] ?? $f['key']) . '（最多 ' . fld_limit($f) . ' 字）';
    }
}

function fld_note_error(string $msg): void {
    $GLOBALS['fld_errors'][] = $msg;
}

/** 保存后给站长的截断提示（没有截断返回空串） */
function fld_truncated_note(): string {
    $rows = array_values(array_unique((array)($GLOBALS['fld_truncated'] ?? [])));
    return $rows ? '注意：以下字段太长，已截断保存：' . implode('、', $rows) . '。' : '';
}

function fld_post(array $f): string {
    $key = (string)$f['key'];
    $raw = $_POST[$key] ?? '';
    $v = input_scalar_str($raw);
    if ($v === null) {
        fld_note_error('「' . ($f['label'] ?? $key) . '」参数格式不对，已拒绝保存。');
        return '';
    }
    $type = (string)($f['type'] ?? 'text');

    if ($type === 'datetime') {
        $norm = sched_normalize($v);
        if ($norm === null) {
            fld_note_error('「' . ($f['label'] ?? '定时发布') . '」时间不对：请填真实存在的日期时间（例如 2026-01-01 09:00），已拒绝保存，没有变成立即发布。');
            return trim(str_replace('T', ' ', $v));
        }
        return $norm;
    }
    if ($type === 'birthdaydate') {
        $v = trim($v);
        if ($v === '') return '';
        if (preg_match('/^\d{4}-(\d{2})-(\d{2})$/', $v, $m)) $v = $m[1] . '-' . $m[2];
        if (!preg_match('/^(\d{1,2})-(\d{1,2})$/', $v, $m) || !checkdate((int)$m[1], (int)$m[2], 2024)) {
            fld_note_error('「' . ($f['label'] ?? '生日日期') . '」不是真实日期（例如 02-30 不存在），已拒绝保存。');
            return $v;
        }
        return sprintf('%02d-%02d', (int)$m[1], (int)$m[2]);
    }
    if ($type === 'year') {
        $v = trim($v);
        if ($v === '') return '';
        if (!preg_match('/^\d{4}$/', $v) || (int)$v < 1900 || (int)$v > 2100) {
            fld_note_error('「' . ($f['label'] ?? '年份') . '」请填 1900-2100 的四位年份，已拒绝保存。');
            return $v;
        }
        return $v;
    }
    // 日期字段（作品/笔记/图库/下载/动态/友链的 date）：YYYY-MM-DD 或 YYYY-MM，非法拒绝
    if ($key === 'date') {
        $v = trim(str_replace(['/', '.'], '-', $v));
        if ($v === '') return '';
        $ok = false;
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $v, $m)) {
            $ok = checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
            if ($ok) $v = sprintf('%04d-%02d-%02d', (int)$m[1], (int)$m[2], (int)$m[3]);
        } elseif (preg_match('/^(\d{4})-(\d{1,2})$/', $v, $m)) {
            $ok = (int)$m[2] >= 1 && (int)$m[2] <= 12;
            if ($ok) $v = sprintf('%04d-%02d', (int)$m[1], (int)$m[2]);
        }
        if (!$ok) {
            fld_note_error('「日期」不是真实日期（例如 2026-02-30 不存在），已拒绝保存。');
            return $v;
        }
        return $v;
    }
    if ($type === 'select') {
        $vals = array_map(static function ($o) { return (string)($o['value'] ?? ''); }, (array)($f['options'] ?? []));
        if ($vals && !in_array($v, $vals, true)) {
            // 老站缺字段/非法值：回退到统一默认值表（没有则第一项），不乱改设置
            $defs = site_defaults();
            return array_key_exists($key, $defs) && in_array((string)$defs[$key], $vals, true)
                ? (string)$defs[$key] : $vals[0];
        }
        return $v;
    }
    if ($type === 'html') {
        $clean = sanitize_simple_html($v);
        $out = text_truncate($clean, fld_limit($f));
        fld_note_truncated($f, $clean, $out);
        return $out;
    }
    if ($type === 'big' || $type === 'md') {
        $clean = trim($v);
        $out = text_truncate($clean, fld_limit($f));
        fld_note_truncated($f, $clean, $out);
        return $out;
    }
    if ($type === 'textarea') {
        $clean = trim(strip_text_tags($v));
        $out = text_truncate($clean, fld_limit($f));
        fld_note_truncated($f, $clean, $out);
        return $out;
    }
    // 链接类字段：协议白名单，javascript: 等直接拒绝保存
    $linkKeys = ['link', 'url', 'contact_url', 'blog_url', 'icp_url', 'gp_url'];
    $imgKeys = ['logo', 'avatar_img', 'pic'];
    if (in_array($key, $linkKeys, true) || in_array($key, $imgKeys, true)) {
        $url = trim($v);
        if ($url === '') return '';
        // 头像字段允许填单字文字（非链接），其余图片字段必须是安全地址
        if ($key === 'avatar_img' && text_grapheme_len($url) <= 2 && !preg_match('#[/.:]#', $url)) {
            return clean_text($url, fld_limit($f));
        }
        $safe = safe_link_url($url, in_array($key, $linkKeys, true));
        if ($safe === '') {
            fld_note_error('「' . ($f['label'] ?? $key) . '」链接不安全或格式不对：只允许 https://、http://' . (in_array($key, $linkKeys, true) ? '、mailto:、tel:' : '') . ' 或站内路径，已拒绝保存。');
            return $url;
        }
        $out = text_truncate($safe, fld_limit($f));
        fld_note_truncated($f, $safe, $out);
        return $out;
    }
    $clean = trim(strip_text_tags($v));
    $out = text_truncate($clean, fld_limit($f));
    fld_note_truncated($f, $clean, $out);
    return $out;
}

require __DIR__ . '/view-insight.php';
require __DIR__ . '/view-studio.php';
require __DIR__ . '/view-release.php';
require __DIR__ . '/view-backup.php';
require __DIR__ . '/view-music.php';
require __DIR__ . '/views-modules.php';
require __DIR__ . '/view-features.php';
require __DIR__ . '/post-modules.php';
require __DIR__ . '/post-router.php';

/* ---------- GET 状态 ---------- */
$logged = !empty($_SESSION['admin']);
$pnow = preg_replace('/[^a-z]/', '', (string)($_GET['p'] ?? 'overview'));
/* 旧链接兼容：数据三入口合并为数据中心页签；旧 p 值仍可达 */
$__legacyData = ['visits' => 'visits', 'analytics' => 'analytics', 'insight' => 'insight'];
if (isset($__legacyData[$pnow]) && !isset($_GET['export'])) {
    $_GET['tab'] = $_GET['tab'] ?? $__legacyData[$pnow];
    $pnow = 'data';
}
unset($__legacyData);
if ($pnow === '' || !isset($TYPES[$pnow])) $pnow = 'overview';
$act = (string)($_GET['act'] ?? '');
$msg = (string)($_GET['msg'] ?? '');
?>
