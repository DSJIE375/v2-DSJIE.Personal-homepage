<?php
/** 部署体检 + 站点体积（kind=perf）：先红绿灯查部署安全，再看目录体积/首屏资源 */
function view_perf(): void {
    $root = dirname(__DIR__);
    $fmt = static function ($b) {
        if ($b >= 1048576) return round($b / 1048576, 2) . ' MB';
        if ($b >= 1024) return round($b / 1024, 1) . ' KB';
        return $b . ' B';
    };

    $dirs = ['assets' => '前端资源', 'data' => '站点数据', 'files' => '附件文件', 'uploads' => '上传图片', 'admin' => '后台文件'];
    $rows = [];
    $grand = 0;
    $grandN = 0;
    foreach ($dirs as $d => $label) {
        $path = $root . '/' . $d;
        $size = 0;
        $cnt = 0;
        $newest = 0;
        if (is_dir($path)) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if (!$f->isFile()) continue;
                $cnt++;
                $size += (int)$f->getSize();
                $mt = (int)$f->getMTime();
                if ($mt > $newest) $newest = $mt;
            }
        }
        $grand += $size;
        $grandN += $cnt;
        $rows[] = [$label, $d, $size, $cnt, $newest];
    }

    $crit = ['assets/css/tokens.css', 'assets/css/base.css', 'assets/css/layout.css', 'assets/css/components.css', 'assets/js/home.js', 'assets/js/live.js', 'sw.js', 'manifest.json'];
    $critRows = [];
    $critSum = 0;
    foreach ($crit as $rel) {
        $p = $root . '/' . $rel;
        if (is_file($p)) {
            $s2 = (int)filesize($p);
            $critSum += $s2;
            $critRows[] = [$rel, $s2];
        } else {
            $critRows[] = [$rel, -1];
        }
    }

    $cjs = $root . '/data/content.json';
    $cmt = is_file($cjs) ? (int)filemtime($cjs) : 0;

    echo '<style>
.pfgrid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin:2px 0 14px;}
.pfcard{background:var(--tint);border:1px solid var(--border);border-radius:14px;padding:13px 15px;}
.pfcard span{font-size:12px;color:var(--t3);letter-spacing:1px;}
.pfcard b{display:block;font-size:21px;margin-top:4px;}
.pfcard em{font-style:normal;font-size:12px;color:var(--t2);}
.pftbl{width:100%;border-collapse:collapse;font-size:13px;}
.pftbl td{padding:7px 8px;border-top:1px solid var(--border);}
.pftbl td:last-child{text-align:right;color:var(--t2);font-variant-numeric:tabular-nums;}
.pfhint{margin-top:10px;font-size:12px;color:var(--t3);line-height:1.7;}
.vbtn{border:1px solid var(--border);background:var(--card);color:inherit;border-radius:10px;padding:7px 14px;font-size:13px;cursor:pointer;}
.vbtn:hover{background:var(--tint);}
</style>';

    echo '<div class="panel"><div class="ptop"><h2>部署体检 <span class="num">共 ' . $grandN . ' 个文件</span></h2>'
       . '<button class="vbtn" onclick="location.reload()">刷新</button></div>'
       . '<p class="hint form-lead">绿灯正常、黄灯注意、红灯需处理。能自动补的保护文件有按钮；涉及服务器配置（Nginx 规则、HTTPS 证书）的项目按说明去主机面板处理。</p>'
       . '<div class="ov-sec"><h3>部署安全</h3>';
    foreach (admin_health_checks() as $check) {
        [$level, $title, $desc, $action] = $check;
        $actionHtml = '';
        if ($action !== '') {
            $actionHtml = '<form method="post" data-confirm="将生成缺失的保护文件（已有文件不会被覆盖）。继续？">'
                . '<input type="hidden" name="do" value="health_fix"><input type="hidden" name="p" value="perf">'
                . '<input type="hidden" name="fix" value="' . e($action) . '"><button class="mini">一键补齐</button></form>';
        }
        echo ui_health_row($level, $title, $desc, $actionHtml);
    }
    echo '</div><div class="ov-sec"><h3>体积与新鲜度</h3>';

    echo '<div class="pfgrid">'
       . '<div class="pfcard"><span>全站体积</span><b>' . $fmt($grand) . '</b></div>'
       . '<div class="pfcard"><span>首屏关键资源</span><b>' . $fmt($critSum) . '</b><em>CSS + JS + SW</em></div>'
       . '<div class="pfcard"><span>内容最后更新</span><b>' . ($cmt ? date('m-d H:i', $cmt) : '—') . '</b><em>content.json</em></div>'
       . '</div>';

    echo '<table class="pftbl"><tr><td>目录</td><td>文件数 / 体积 / 最近改动</td></tr>';
    foreach ($rows as $r0) {
        echo '<tr><td>' . htmlspecialchars($r0[1], ENT_QUOTES, 'UTF-8') . '（' . htmlspecialchars($r0[0], ENT_QUOTES, 'UTF-8') . '）</td>'
           . '<td>' . $r0[3] . ' 个 · ' . $fmt($r0[2]) . ($r0[4] ? ' · ' . date('m-d H:i', $r0[4]) : '') . '</td></tr>';
    }
    echo '</table>';

    echo '<table class="pftbl" style="margin-top:12px"><tr><td>首屏资源明细</td><td>体积</td></tr>';
    foreach ($critRows as $c0) {
        $s3 = $c0[1];
        echo '<tr><td>' . htmlspecialchars($c0[0], ENT_QUOTES, 'UTF-8') . '</td><td>' . ($s3 < 0 ? '缺失' : $fmt($s3)) . '</td></tr>';
    }
    echo '</table>';


    echo '<p class="pfhint">体积集中在附件（APK / 图片）属正常；首屏关键资源合计超过 300 KB 就该压缩 CSS/JS 了。内容最后更新长期不动 = 该发新东西了。</p></div>';

    // 数据体积：data/ 各文件大小 + 访问日志归档提示（B10）
    $dataDir = $root . '/data';
    $dataRows = [];
    $visitBytes = 0;
    $eventBytes = 0;
    if (is_dir($dataDir)) {
        foreach ((array)scandir($dataDir) as $fn) {
            if ($fn === '.' || $fn === '..') continue;
            $fp = $dataDir . '/' . $fn;
            if (is_dir($fp)) {
                // 子目录（如 backups/）汇总成一行，不逐个展开
                $subSize = 0; $subN = 0;
                $it2 = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fp, FilesystemIterator::SKIP_DOTS));
                foreach ($it2 as $f2) { if ($f2->isFile()) { $subN++; $subSize += (int)$f2->getSize(); } }
                $dataRows[] = [$fn . '/', $subSize, $subN . ' 个文件'];
                continue;
            }
            if (!is_file($fp)) continue;
            $sz = (int)@filesize($fp);
            if ($fn === 'visits.php' || $fn === 'visits_1.php') $visitBytes += $sz;
            if (preg_match('/^events_.*\.php$/', $fn)) $eventBytes += $sz;
            $dataRows[] = [$fn, $sz, date('m-d H:i', (int)@filemtime($fp))];
        }
        usort($dataRows, static function ($a, $b) { return $b[1] <=> $a[1]; });
    }
    $logBytes = $visitBytes + $eventBytes;
    $logWarn = $logBytes >= 20 * 1048576 ? 'bad' : ($logBytes >= 5 * 1048576 ? 'warn' : '');

    echo '<div class="ov-sec"><h3>数据体积</h3>';
    if ($logWarn !== '') {
        echo ui_health_row($logWarn, '访问日志体积偏大，建议归档清理',
            '访问日志与统计事件合计 ' . $fmt($logBytes) . '（访问日志 ' . $fmt($visitBytes) . ' · 统计事件 ' . $fmt($eventBytes) . '），'
            . '超过 ' . ($logWarn === 'bad' ? '20' : '5') . ' MB 提示线。日志太大会拖慢数据中心打开速度。'
            . '建议：先到「备份恢复」做一份备份归档，再点那里的「立即清理过期数据」按保留天数清掉旧日志；内容、留言不受影响。',
            '<a class="mini" href="index.php?p=backup">去备份恢复页</a>');
    } else {
        echo '<p class="pfhint" style="margin:0 0 8px">访问日志与统计事件合计 ' . $fmt($logBytes)
            . '，在健康范围内（超过 5 MB 会在这里提示归档清理）。</p>';
    }
    if ($dataRows) {
        echo '<table class="pftbl"><tr><td>data/ 文件</td><td>大小 / 最近改动</td></tr>';
        foreach ($dataRows as $dr) {
            echo '<tr><td>' . htmlspecialchars($dr[0], ENT_QUOTES, 'UTF-8') . '</td>'
               . '<td>' . $fmt($dr[1]) . ' · ' . htmlspecialchars($dr[2], ENT_QUOTES, 'UTF-8') . '</td></tr>';
        }
        echo '</table>';
    } else {
        echo '<p class="pfhint">data/ 里还没有数据文件。</p>';
    }
    echo '</div>';

    echo '</div>';
}
