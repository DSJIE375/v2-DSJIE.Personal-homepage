<?php
require_once __DIR__ . '/boot.php';
/**
 * DSJIE 个人主页 - 安装向导 install.php
 * ------------------------------------------------------------------
 * 三种状态（见 boot.php 的 DSJIE_INSTALL_STATE）：
 *   fresh     账号与身份文件都不存在且无既有内容 → 首次安装向导
 *   installed 已安装 → 仅 ?rewrite=1 且验证当前管理员（限流+CSRF）后可重配，
 *             重配保留 SMTP/站长口令/签名密钥等已有 identity 配置
 *   partial   只缺一个身份文件（误删/恢复不完整）→ 不开放未授权向导，
 *             必须用一次性令牌文件或 config.php 的 RECOVERY_KEY 证明服务器控制权
 */
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/inc/security.php';

sec_headers(true);
sec_session_start();

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/**
 * 错误提示大白话化：返回 [人话说明, 技术详情]。
 * 原始错误文本不丢，折叠在「技术详情」里，找人帮忙时展开复制即可。
 */
function install_err_plain(string $err): array {
    $rules = [
        ['不可写|写入失败|权限', '程序无法写入网站目录，此步未完成。请在面板中放开网站目录权限（属主设为 PHP 运行用户）后重试。'],
        ['已损坏', '原有数据文件已损坏，向导不会覆盖，以免丢失内容。请先从备份恢复该文件，再继续。'],
        ['缺少站点数据模板|文件不完整', '源码包不完整，缺少文件。请重新下载完整源码包并上传后重试。'],
        ['页面已过期', '页面已过期，提交被拦截。请刷新页面后重新填写。'],
        ['次数过多', '尝试次数过多，请稍后再试。'],
        ['账号或密码不正确|恢复令牌不正确', '填写内容与服务器记录不一致。请检查拼写与大小写后重试。'],
        ['密码', '密码未通过校验，请按以下说明修改后重新提交。'],
        ['目录名|已经存在|冲突', '后台目录名不符合要求，请换一个未被占用、且不易猜到的名称。'],
        ['请填写', '有必填项未填写，请补全后提交。'],
        ['已安装', '本站已安装，无需重复安装。修改站点名或账号的方法见以下技术详情。'],
    ];
    foreach ($rules as [$pattern, $plain]) {
        if (preg_match('/' . $pattern . '/u', $err)) return [$plain, $err];
    }
    return ['此步未完成。请按以下技术详情处理，或将详情提供给服务器维护人员。', $err];
}

/** 渲染一条错误：大白话在前，技术详情折叠 */
function install_err_html(string $err): string {
    if ($err === '') return '';
    [$plain, $tech] = install_err_plain($err);
    return '<div class="err"><b>' . h($plain) . '</b>'
        . '<details><summary>技术详情</summary><p>' . h($tech) . '</p></details></div>';
}

function example_template_path(): string {
    // 模板是带 <?php exit;// 守卫的 .php 文件：被直接访问时只会空白退出，
    // 不会像 .json 那样被服务器当静态文件原样吐出。读取端 stripPrefix 剥守卫。
    // 后两个 .json 路径是老包兼容（老包模板无守卫，靠服务器 deny 规则保护）。
    foreach ([__DIR__ . '/install-data/content.example.php', __DIR__ . '/install-data/content.example.json', __DIR__ . '/data/content.example.json'] as $p) {
        if (is_file($p)) return $p;
    }
    return '';
}

/** 既有内容判断：content.json 里有真实内容时，即使身份文件全缺也按恢复处理 */
function install_has_existing_content(): bool {
    if (!is_file(DATA_FILE)) return false;
    try {
        $j = DsjieStorage::readJson(DATA_FILE, []);
    } catch (DsjieStorageException $e) {
        return true; // 损坏也算既有数据，不许向导覆盖
    }
    if (!is_array($j)) return false;
    if (!empty($j['messages']) && is_array($j['messages'])) return true;
    $total = 0;
    foreach (['works', 'essays', 'gallery', 'friends', 'downloads', 'updates'] as $k) {
        if (!empty($j[$k]) && is_array($j[$k])) $total += count($j[$k]);
    }
    if ($total === 0) return false;
    // 模板自带示例条目（每类 1 条、站点名是模板名）不算既有内容
    $name = trim((string)($j['site']['name'] ?? ''));
    $templateNames = ['', '我的主页', '我的个人主页', 'DSJIE.主页', 'DSJIE.的个人主页'];
    return !in_array($name, $templateNames, true) || $total > 6;
}

$state = DSJIE_INSTALL_STATE;
if ($state === 'fresh' && install_has_existing_content()) $state = 'partial';
$installed = $state === 'installed';
$rewrite = $installed && isset($_GET['rewrite']);
$recovery = $state === 'partial';
$err = '';
$ok = false;
$adminPath = '/' . (defined('ADMIN_DIR') ? ADMIN_DIR : 'admin') . '/';
$adminNote = '';
$exposureWarning = '';

$form = ['site_name' => '我的主页', 'nick' => '', 'contact' => '',
         'user' => '', 'pass' => '', 'pass2' => '',
         'qq' => '', 'master_pass' => '', 'cur_user' => '', 'cur_pass' => '',
         'admin_dir' => 'admin', 'token' => ''];

// 预填只取公开信息（站点名/联系方式）；管理员用户名、QQ 等绝不回显给未授权访客
if (is_file(DATA_FILE)) {
    try {
        $sj = DsjieStorage::readJson(DATA_FILE, []);
        if (is_array($sj) && isset($sj['site'])) {
            if (!empty($sj['site']['name'])) $form['site_name'] = (string)$sj['site']['name'];
            if (!empty($sj['site']['nickname'])) $form['nick'] = (string)$sj['site']['nickname'];
            if (!empty($sj['site']['contact_url'])) $form['contact'] = (string)$sj['site']['contact_url'];
        }
    } catch (DsjieStorageException $e) {
        $err = '现有 data/content.json 已损坏，向导不会覆盖它。请先从备份恢复该文件。';
    }
}

/** 一次性令牌文件路径（站长用 FTP/面板创建，内容为一串随机字符） */
function install_token_file(): string {
    return dirname(DATA_FILE) . '/install-token.txt';
}

/** 恢复授权校验：令牌文件内容或 RECOVERY_KEY 任一匹配（常量时间比较） */
function install_recovery_authorized(string $given): bool {
    if ($given === '') return false;
    $key = defined('RECOVERY_KEY') ? trim((string)RECOVERY_KEY) : '';
    if ($key !== '' && hash_equals($key, $given)) return true;
    $file = install_token_file();
    if (is_file($file)) {
        $token = trim((string)@file_get_contents($file));
        if (strlen($token) >= 16 && hash_equals($token, $given)) return true;
    }
    return false;
}

/**
 * data/ 可达性自检：放一个随机探针文件，自己请求一次看能不能读到。
 * 只在安装成功后跑（避免未授权访客触发对外请求）。返回警告文本，空=未发现暴露。
 */
function install_data_exposure_check(): string {
    $host = strtolower(trim((string)($_SERVER['SERVER_NAME'] ?? $_SERVER['HTTP_HOST'] ?? '')));
    if ($host === '' || !preg_match('/^[a-z0-9.\-]+(:\d+)?$/', $host)) return '';
    $dir = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/install.php'))), '/');
    $probe = 'probe-' . bin2hex(random_bytes(6)) . '.txt';
    $marker = 'dsjie-probe-' . bin2hex(random_bytes(6));
    $probePath = dirname(DATA_FILE) . '/' . $probe;
    if (@file_put_contents($probePath, $marker) === false) return '';
    $url = (sec_is_https() ? 'https://' : 'http://') . $host . $dir . '/data/' . $probe;
    $ctx = stream_context_create([
        'http' => ['timeout' => 2, 'ignore_errors' => true, 'follow_location' => 0],
        'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
    ]);
    $body = @file_get_contents($url, false, $ctx);
    @unlink($probePath);
    if (is_string($body) && strpos($body, $marker) !== false) {
        return '警告：data/ 目录可被 Web 直接访问。请立即按 docs/SECURITY.md 添加 '
            . 'Nginx 规则 location ^~ /data/ { deny all; }（Apache 检查 data/.htaccess 是否生效），'
            . '否则账号哈希、留言邮箱与备份可能被下载。';
    }
    return '';
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $err === '') {
    foreach ($form as $k => $v) if (isset($_POST[$k])) $form[$k] = trim((string)$_POST[$k]);

    if (!sec_csrf_valid()) {
        $err = '页面已过期，请刷新后重新提交。';
    } elseif ($installed && !$rewrite) {
        $err = '站点已安装。重新配置请访问 install.php?rewrite=1 并验证当前管理员。';
    } elseif ($installed) {
        $guard = sec_login_guard('install:' . $form['cur_user']);
        if (!$guard['ok']) {
            $err = '验证失败次数过多，请 ' . (int)ceil($guard['retry'] / 60) . ' 分钟后再试。';
        } elseif (!admin_check($form['cur_user'], $form['cur_pass'])) {
            sec_login_record_failure('install:' . $form['cur_user']);
            $err = '当前管理员账号或密码不正确。';
        } else {
            sec_login_record_success('install:' . $form['cur_user']);
        }
        if ($err === '' && $form['pass'] !== '') {
            $err = password_policy_error($form['pass'], $form['user'] !== '' ? $form['user'] : $form['cur_user']);
            if ($err === '' && $form['pass'] !== $form['pass2']) $err = '两次输入的密码不一致。';
        }
    } elseif ($recovery) {
        $guard = sec_login_guard('__install_recovery__');
        if (!$guard['ok']) {
            $err = '尝试次数过多，请 ' . (int)ceil($guard['retry'] / 60) . ' 分钟后再试。';
        } elseif (!install_recovery_authorized($form['token'])) {
            sec_login_record_failure('__install_recovery__');
            $err = '恢复令牌不正确。请按页面说明放置令牌文件或填写恢复密钥。';
        } else {
            sec_login_record_success('__install_recovery__');
        }
        if ($err === '') {
            if ($form['user'] === '') $err = '请填写管理员账号。';
            if ($err === '') $err = password_policy_error($form['pass'], $form['user']);
            if ($err === '' && $form['pass'] !== $form['pass2']) $err = '两次输入的密码不一致。';
        }
    } else { // fresh 首次安装
        if ($form['site_name'] === '') $err = '请填写站点名称。';
        if ($err === '' && $form['user'] === '') $err = '请填写管理员账号。';
        if ($err === '') $err = password_policy_error($form['pass'], $form['user']);
        if ($err === '' && $form['pass'] !== $form['pass2']) $err = '两次输入的密码不一致。';
    }

    if ($err === '' && !is_writable(dirname(DATA_FILE))) {
        $err = 'data/ 目录不可写，请按 README 修复目录权限（sh fixperm.sh）后重试。';
    }

    $wantedDir = trim((string)$form['admin_dir']);
    if ($err === '' && $wantedDir !== '' && $wantedDir !== 'admin') {
        if (!preg_match('/^[A-Za-z0-9_\-]{2,32}$/', $wantedDir)) {
            $err = '后台目录名只能用字母、数字、下划线和短横线，长度 2-32 位。';
        } elseif (in_array(strtolower($wantedDir), ['data', 'uploads', 'files', 'assets', 'inc', 'src', 'tools', 'install-data', 'introduce', 'docs', 'custom'], true)) {
            $err = '该目录名与已有目录冲突，请换一个。';
        } elseif (file_exists(__DIR__ . '/' . $wantedDir)) {
            $err = '目录 ' . $wantedDir . ' 已存在，请换一个名称。';
        }
    }

    if ($err === '') {
        // 1) 管理员账号（重配且新密码留空 = 保持原账号不变）
        if (!$installed || $form['pass'] !== '') {
            $newUser = $form['user'] !== '' ? $form['user'] : $form['cur_user'];
            if (!admin_save_creds($newUser, $form['pass'])) {
                $err = '管理员账号写入失败，请检查 data/ 目录权限。';
            }
        }
    }

    if ($err === '') {
        // 2) 站点身份：合并保留已有配置（SMTP、通知邮箱、站长口令、
        //    role_key 签名密钥），只改表单明确填写的项。绝不再整表重写清空。
        $identity = identity_config();
        if (empty($identity['role_key'])) $identity['role_key'] = bin2hex(random_bytes(32));
        if ($form['qq'] !== '') $identity['master_qq'] = $form['qq'];
        if (!isset($identity['master_qq'])) $identity['master_qq'] = '';
        if ($form['master_pass'] !== '') $identity['master_pwd'] = $form['master_pass'];
        if (!isset($identity['master_pwd'])) $identity['master_pwd'] = '';
        if (!isset($identity['legacy_role_signatures']) || !is_array($identity['legacy_role_signatures'])) {
            $identity['legacy_role_signatures'] = [];
        }
        // 开发者身份已内置代码（lib.php），identity.php 不再存 dev_*；旧键顺手清掉
        unset($identity['dev_enabled'], $identity['dev_qq'], $identity['dev_pwd'], $identity['dev_pwd_hash']);
        $php = "<?php\nreturn " . var_export($identity, true) . ";\n";
        if (!write_auto(IDENTITY_FILE, $php, 0600)) {
            $err = '站点身份写入失败，请检查 data/ 目录权限。';
        }
    }

    if ($err === '') {
        // Apache 错误页规则：.htaccess 不存在才生成，绝不覆盖站长已有规则
        // （升级包不带 .htaccess，老站自定义规则不会被冲掉）
        $ht = __DIR__ . '/.htaccess';
        if (!is_file($ht)) {
            @file_put_contents($ht, "# DSJIE 个人主页 — Apache 错误页规则（安装时生成，可自行合并修改）\n"
                . "ErrorDocument 403 /403.php\nErrorDocument 404 /404.php\nErrorDocument 500 /500.php\n");
        }
    }

    if ($err === '') {
        // 3) 内容数据：无则从模板初始化；有则只改站点名等表单项，不动既有内容
        $j = null;
        $fromTemplate = false;
        if (is_file(DATA_FILE)) {
            try {
                $j = DsjieStorage::readJson(DATA_FILE, []);
            } catch (DsjieStorageException $e) {
                $err = '现有 data/content.json 已损坏，向导不会覆盖它。请先从备份恢复该文件。';
            }
        } else {
            $tpl = example_template_path();
            if ($tpl === '') {
                $err = '缺少站点数据模板 install-data/content.example.php，源码包不完整，请重新下载上传。';
            } else {
                $raw = (string)@file_get_contents($tpl);
                $j = json_decode(DsjieStorage::stripPrefix($raw), true);
                if (!is_array($j)) $j = [];
                $fromTemplate = true;
            }
        }
        if ($err === '' && is_array($j)) {
            if (!isset($j['site']) || !is_array($j['site'])) $j['site'] = [];
            $prevName = (string)($j['site']['name'] ?? '');
            $j['site']['name'] = $form['site_name'];
            $oldSeo = (string)($j['site']['seo_title'] ?? '');
            if ($oldSeo === '' || $oldSeo === $prevName || $oldSeo === '我的个人主页' || $oldSeo === 'DSJIE.主页') {
                $j['site']['seo_title'] = $form['site_name'];
                if (trim((string)($j['site']['seo_desc'] ?? '')) === '' || strpos((string)$j['site']['seo_desc'], '个人主页') === 0) {
                    $j['site']['seo_desc'] = $form['site_name'] . ' · 作品、笔记、图库与留言板';
                }
            }
            if ($form['nick'] !== '') { $j['site']['nickname'] = $form['nick']; $j['site']['contact_text'] = '联系 ' . $form['nick'] . '.'; }
            if ($form['contact'] !== '') $j['site']['contact_url'] = $form['contact'];
            unset($j['site']['master_qq'], $j['site']['master_pwd']);
            // 新装默认留言：开发者署名一条（带金色开发者标签，安装时按本站
            // role_key 签名，时间为安装时间）。仅模板初始化时写入，老站
            // 升级/重配不塞入；站长可在后台留言页删除。
            if ($fromTemplate && empty($j['messages'])) {
                $j['messages'] = [default_dev_message()];
            }
            if (!DsjieStorage::writeJson(DATA_FILE, $j)) {
                $err = '站点数据写入失败，请检查 data/ 目录权限。';
            }
        }
    }

    if ($err === '') {
        foreach ([UPLOAD_DIR, FILES_DIR] as $d) if (!is_dir($d)) @mkdir($d, 0755, true);
        @chmod(ADMIN_FILE, 0640);
        @chmod(IDENTITY_FILE, 0600);
        @chmod(DATA_FILE, 0640);
        // 恢复成功后销毁一次性令牌文件，防止复用
        if ($recovery && is_file(install_token_file())) @unlink(install_token_file());
        session_regenerate_id(true);
        sec_csrf_rotate();

        if ($wantedDir !== '' && $wantedDir !== 'admin') {
            require_once __DIR__ . '/inc/adminshell.php';
            $ren = admin_dir_rename($wantedDir);
            $adminPath = '/' . $ren['dir'] . '/';
            if (!$ren['ok']) $adminNote = '后台目录未能改为 ' . $wantedDir . '：' . $ren['msg'] . '（现在仍是 ' . $adminPath . '）';
        }
        $ok = true;
        $exposureWarning = install_data_exposure_check();

        if (is_file(__DIR__ . '/inc/seo.php')) {
            require_once __DIR__ . '/inc/seo.php';
            try {
                $fresh = DsjieStorage::readJson(DATA_FILE, []);
                if (is_array($fresh)) @seo_generate($fresh);
            } catch (Throwable $e) {
                // SEO 生成失败不影响安装结果
            }
        }
    }
}

// 已部署站点再次访问（非重配）→ 回首页，不打开向导
if ($installed && !$rewrite && !$ok && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Location: ./');
    exit;
}
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex">
<title>安装 DSJIE 个人主页</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;background:#fafafa;color:#111;font-family:-apple-system,'SF Pro Display','PingFang SC',system-ui,sans-serif}
.card{width:100%;max-width:460px;background:#fff;border:1px solid #e7e7e7;border-radius:16px;padding:32px 28px}
h1{font-size:22px;letter-spacing:1px}
.sub{color:#888;font-size:13px;margin-top:8px;line-height:1.7}
label{display:block;font-size:13px;font-weight:600;margin:14px 0 6px}
input{width:100%;padding:10px 12px;border:1px solid #ddd;border-radius:8px;font-size:15px;background:#fff}
input:focus{outline:none;border-color:#111}
.btn{width:100%;margin-top:22px;padding:12px;border:none;border-radius:8px;background:#111;color:#fff;font-size:15px;cursor:pointer}
.err{margin-top:14px;padding:12px 14px;background:#fff1f0;border:1px solid #ffccc7;border-radius:10px;color:#cf1322;font-size:13px;line-height:1.7}
.err details{margin-top:8px}
.err summary{cursor:pointer;font-size:12px;color:#a8071a}
.err details p{margin-top:6px;font-size:12px;color:#7a271a;word-break:break-word}
.big{font-size:16px;font-weight:700;margin-top:16px}
.done-mark{width:64px;height:64px;margin:4px auto 16px;border-radius:50%;background:#e6f7ee;color:#07c160;display:flex;align-items:center;justify-content:center;font-size:34px;font-weight:800}
.done-title{font-size:30px;text-align:center;letter-spacing:1px}
.done-sub{text-align:center;color:#666;font-size:14px;margin-top:10px;line-height:1.7}
.acts{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:24px}
.acts a{display:flex;align-items:center;justify-content:center;min-height:56px;padding:12px;background:#111;color:#fff;border-radius:12px;text-decoration:none;font-size:16px;font-weight:700}
.acts a.ghost{background:#fff;color:#111;border:1.5px solid #111}
@media(max-width:420px){.acts{grid-template-columns:1fr}}
.next{margin-top:26px}
.next h2{font-size:15px;margin-bottom:10px}
.next ol{list-style:none;display:grid;gap:8px}
.next li{display:flex;gap:10px;align-items:flex-start;background:#fafafa;border:1px solid #eee;border-radius:10px;padding:11px 13px;font-size:13.5px;line-height:1.65;color:#333}
.next li b{flex:none;width:22px;height:22px;border-radius:50%;background:#111;color:#fff;font-size:12px;display:flex;align-items:center;justify-content:center;margin-top:1px}
.warn{margin-top:18px;padding:14px 16px;background:#fff7e6;border:1.5px solid #ffd591;border-radius:12px}
.warn h2{font-size:15px;color:#ad6800;margin-bottom:8px}
.warn li{margin:5px 0 5px 18px;font-size:13.5px;line-height:1.7;color:#7a4a00}
.more{margin-top:18px;border:1px solid #eee;border-radius:10px;padding:12px 14px}
.more summary{cursor:pointer;font-size:13px;font-weight:600;color:#555}
.more p{margin-top:8px;color:#888;font-size:12.5px;line-height:1.75}
.hr{border-top:1px dashed #ddd;margin:20px 0 2px}
.hint{font-size:12px;color:#999;margin-top:5px}
.t{font-size:12px;color:#aaa;text-align:center;margin-top:18px}
code{background:#f3f4f6;padding:1px 5px;border-radius:5px}
</style>
</head>
<body>
<div class="card">
<?php if ($ok) : ?>
<div class="done-mark" aria-hidden="true">✓</div>
<h1 class="done-title"><?= $recovery ? '恢复成功' : ($rewrite ? '重新配置成功' : '安装成功') ?></h1>
<p class="done-sub">站点「<b><?= h($form['site_name']) ?></b>」已可正常使用。</p>
<div class="acts"><a href="./">看前台</a><a href="<?= h($adminPath) ?>" class="ghost">进后台</a></div>
<?php if ($adminNote !== '') : ?><?= install_err_html($adminNote) ?><?php endif; ?>
<div class="warn">
<h2>⚠ 重要：请先完成以下两项</h2>
<ul>
<li><b>删掉安装文件 <code>install.php</code></b>：保留该文件存在安全风险。请通过面板或 FTP 删除网站根目录下的此文件。</li>
<li><b>设置强密码</b>：不要使用生日、123456 等简单密码。如当前密码较简单，请立即在后台改为更长、且未在其他网站使用过的密码。</li>
</ul>
</div>
<?php if ($exposureWarning !== '') : ?>
<div class="err"><b>安全问题：数据目录可被外部直接访问，账号与留言邮箱有被下载的风险。请尽快按技术详情添加拦截规则。</b>
<details><summary>技术详情</summary><p><?= h($exposureWarning) ?></p></details></div>
<?php endif; ?>
<div class="next">
<h2>后续设置</h2>
<ol>
<li><b>1</b><span>进入后台，将示例内容替换为自己的介绍、作品与笔记。</span></li>
<li><b>2</b><span>在「装修中心」设置主色、背景与显示板块。</span></li>
<li><b>3</b><span>分别用手机与电脑打开首页，检查排版。</span></li>
<li><b>4</b><span>创建备份并下载保存到网站目录之外。</span></li>
</ol>
</div>
<details class="more">
<summary>更多说明（服务器规则 / 忘记密码）</summary>
<p>Nginx 部署请确认已添加 <code>location ^~ /data/ { deny all; }</code> 与上传目录禁执行规则（见 docs/SECURITY.md）。建议在 config.php 设置 <code>RECOVERY_KEY</code> 并离线保存，用于忘记密码时恢复。</p>
<p>忘记密码时，仅删除单个身份文件不会开放向导，须先完成恢复授权：在 <code>data/</code> 新建 <code>install-token.txt</code> 并写入至少 16 位随机字符，访问 <code>install.php</code> 填入同一字符串重设管理员；或填写 config.php 预设的 <code>RECOVERY_KEY</code>。恢复后令牌文件自动删除。重新配置（站点名/账号）请访问 <code>install.php?rewrite=1</code> 并验证当前管理员，已有 SMTP 等配置将保留。</p>
<p>管理员账号存于 <code>data/admin.json</code>（密码哈希），站点身份与 SMTP 配置存于 <code>data/identity.php</code>。数据文件带保护前缀，上传目录禁止脚本执行。</p>
</details>
<?php else : ?>
<h1><?= $recovery ? '站点恢复' : ($rewrite ? '重新配置' : '安装向导') ?></h1>
<p class="sub"><?php
    if ($recovery) echo '检测到身份文件不完整（可能误删或恢复中断）。为防止他人接管，须先证明服务器控制权：在 <code>data/</code> 新建 <code>install-token.txt</code> 并写入至少 16 位随机字符，或使用 config.php 预设的恢复密钥，然后在下方填入。';
    elseif ($rewrite) echo '验证当前管理员后可修改站点信息与登录账号。已有 SMTP、站长口令等配置将保留；新密码留空则保持原账号不变。';
    else echo '填写站点信息与管理员账号即可完成安装，内容之后可在后台修改。安装后请立即删除 install.php。';
?></p>
<?= install_err_html($err) ?>
<form method="post" autocomplete="off">
<?= sec_csrf_field() ?>
<?php if ($rewrite) : ?>
<div class="hr"></div>
<label>当前管理员账号 *</label>
<input name="cur_user" value="" required autocomplete="username">
<label>当前管理员密码 *</label>
<input type="password" name="cur_pass" required autocomplete="current-password">
<div class="hr"></div>
<?php endif; ?>
<?php if ($recovery) : ?>
<label>恢复令牌 / 恢复密钥 *</label>
<input name="token" value="" required autocomplete="off" placeholder="与 data/install-token.txt 内容一致">
<p class="hint">令牌至少 16 位；恢复成功后自动删除该文件。</p>
<?php endif; ?>
<label>站点名称 *</label>
<input name="site_name" value="<?= h($form['site_name']) ?>" required placeholder="我的主页">
<label>站长昵称（可选）</label>
<input name="nick" value="<?= h($form['nick']) ?>" placeholder="显示于头像下方等处，留空使用站点名">
<label>联系方式链接（可选）</label>
<input name="contact" value="<?= h($form['contact']) ?>" placeholder="mailto:hello@example.com 或 https://your-blog">
<label>管理员账号<?= $rewrite ? '（改账号需同时填新密码）' : ' *' ?></label>
<input name="user" value="<?= h($form['user']) ?>" <?= $rewrite ? '' : 'required' ?> autocomplete="username">
<label>管理员密码<?= $rewrite ? '（留空 = 保持不变）' : ' *（至少 6 位，建议设置更长密码）' ?></label>
<input type="password" name="pass" <?= $rewrite ? '' : 'required' ?> autocomplete="new-password">
<label>确认密码<?= $rewrite ? '' : ' *' ?></label>
<input type="password" name="pass2" <?= $rewrite ? '' : 'required' ?> autocomplete="new-password">
<label>站长 QQ（可选）</label>
<input name="qq" value="<?= h($form['qq']) ?>" placeholder="用于留言区站长身份识别，留空保留现有设置">
<label>站长留言口令（可选）</label>
<input type="password" name="master_pass" value="" placeholder="与站长 QQ 同时匹配时显示站长标签，留空保留现有设置" autocomplete="new-password">
<label>后台目录名（可选）</label>
<input name="admin_dir" value="<?= h($form['admin_dir']) ?>" placeholder="留空 = admin">
<p class="hint">使用不易猜到的名称可减少扫描（如 my-panel-2026）。安装后可在后台「后台入口」中修改。</p>
<button class="btn"><?= $recovery ? '恢复并重设管理员' : ($rewrite ? '保存配置' : '完成安装') ?></button>
</form>
<p class="t">DSJIE 个人主页 · 无需数据库 · 解压即用</p>
<?php endif; ?>
</div>
</body>
</html>
