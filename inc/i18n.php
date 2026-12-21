<?php
/**
 * 多语言（站内 UI 文案）
 * ------------------------------------------------------------------
 * 覆盖：导航、板块标题、按钮、表单提示、状态提示、隐私页主要段落。
 * 说明：站长自己写的内容（作品标题、笔记正文…）默认不会机器翻译，保持原文 —— 这是有意的，
 *       乱翻作者原文比不翻更糟。要翻译，可在后台「多语言 → 词条」里把原文加进来并填译文。
 * 用法：前台注入 window.__I18N，assets/v3.js 负责替换；选择存在访客浏览器里。
 *
 * 语言包（v2.8.5 起）：
 *   · 内置 zh / en / ja / ko，开箱即用
 *   · 后台可新增任意语言，存在 data/i18n.json（备份时自动一起打包）
 *   · 缺译时按 语言 → 基准语言 → English → 中文 依次回退，不会出现“切了没反应”
 */

/** 内置语言（顺序即菜单顺序） */
function i18n_builtin_langs(): array {
    return [
        'zh' => ['label' => '中文', 'html' => 'zh-CN', 'name' => '简体中文'],
        'en' => ['label' => 'English', 'html' => 'en', 'name' => 'English'],
        'ja' => ['label' => '日本語', 'html' => 'ja', 'name' => '日本語'],
        'ko' => ['label' => '한국어', 'html' => 'ko', 'name' => '한국어'],
    ];
}

/** 语言包文件：跟 DATA_FILE 同目录，整站备份时会一起打包 */
function i18n_store_file(): string {
    $dir = defined('DATA_FILE') ? dirname(DATA_FILE) : __DIR__ . '/../data';
    return rtrim($dir, '/') . '/i18n.json';
}

function i18n_store_default(): array {
    return ['version' => 1, 'langs' => [], 'dict' => [], 'custom_keys' => []];
}

/** 读语言包（带请求内缓存；写盘时同步更新缓存） */
function i18n_store(): array {
    if (isset($GLOBALS['__i18n_store']) && is_array($GLOBALS['__i18n_store'])) return $GLOBALS['__i18n_store'];
    $out = i18n_store_default();
    $file = i18n_store_file();
    if (is_file($file)) {
        $raw = (string)@file_get_contents($file);
        // 兼容保护前缀与 BOM（手工编辑另存常见）
        if (!class_exists('DsjieStorage')) require_once __DIR__ . '/../src/Storage.php';
        $raw = DsjieStorage::stripPrefix($raw);
        $j = json_decode((string)$raw, true);
        if (is_array($j)) {
            if (!empty($j['langs']) && is_array($j['langs'])) $out['langs'] = $j['langs'];
            if (!empty($j['dict']) && is_array($j['dict'])) $out['dict'] = $j['dict'];
            if (!empty($j['custom_keys']) && is_array($j['custom_keys'])) $out['custom_keys'] = array_values(array_filter($j['custom_keys'], 'is_string'));
        }
    }
    $GLOBALS['__i18n_store'] = $out;
    return $out;
}

/** 写语言包（存储层原子写；已有文件损坏时拒绝覆盖，失败返回 false，不破坏原文件） */
function i18n_store_write(array $store): bool {
    $store['version'] = 1;
    $file = i18n_store_file();
    if (!class_exists('DsjieStorage')) require_once __DIR__ . '/../src/Storage.php';
    try {
        $ok = DsjieStorage::writeJson($file, $store);
    } catch (Throwable $e) {
        error_log('[dsjie] i18n store write refused: ' . $e->getMessage());
        return false;
    }
    if ($ok) $GLOBALS['__i18n_store'] = $store;
    return $ok;
}

/** 语言代码：en、fr、pt-BR、zh_TW 这种都行，别塞奇怪字符 */
function i18n_lang_code_ok(string $code): bool {
    return (bool)preg_match('/^[A-Za-z]{2,12}(?:[_-][A-Za-z0-9]{2,8})?$/', $code);
}

/**
 * 全部语言：内置 4 种 + 后台自建的语言
 * 返回 code => [label, html, name, enabled, builtin, base]
 */
function i18n_langs(): array {
    $store = i18n_store();
    $out = [];
    foreach (i18n_builtin_langs() as $code => $meta) {
        $meta['enabled'] = true;
        $meta['builtin'] = true;
        $meta['base'] = $code === 'zh' ? '' : 'en';
        if (isset($store['langs'][$code]) && is_array($store['langs'][$code])) {
            $s = $store['langs'][$code];
            if (!empty($s['label'])) $meta['label'] = (string)$s['label'];
            if (!empty($s['html'])) $meta['html'] = (string)$s['html'];
            if (isset($s['enabled'])) $meta['enabled'] = (bool)$s['enabled'];
        }
        $out[$code] = $meta;
    }
    foreach ((array)$store['langs'] as $code => $meta) {
        if (isset($out[$code]) || !is_array($meta) || !i18n_lang_code_ok((string)$code)) continue;
        $label = trim((string)($meta['label'] ?? $code));
        $out[$code] = [
            'label'   => $label !== '' ? $label : (string)$code,
            'html'    => trim((string)($meta['html'] ?? $code)) ?: (string)$code,
            'name'    => trim((string)($meta['name'] ?? $label)) ?: (string)$code,
            'enabled' => !isset($meta['enabled']) || (bool)$meta['enabled'],
            'builtin' => false,
            'base'    => trim((string)($meta['base'] ?? 'en')) ?: 'en',
        ];
    }
    // 中文是原文语言，永远保留且不能停用
    $out['zh']['enabled'] = true;
    return $out;
}

/** 中文原文 => 各语言译文（核心词条；长文案在 i18n-pack.php） */
function i18n_core_dict(): array {
    return [
        // 导航与板块
        '关于' => ['en' => 'About', 'ja' => 'について', 'ko' => '소개'],
        '关于我' => ['en' => 'About', 'ja' => '自己紹介', 'ko' => '소개'],
        '作品' => ['en' => 'Works', 'ja' => '作品', 'ko' => '작품'],
        '笔记' => ['en' => 'Notes', 'ja' => 'ノート', 'ko' => '노트'],
        '图库' => ['en' => 'Gallery', 'ja' => 'ギャラリー', 'ko' => '갤러리'],
        '动态' => ['en' => 'Updates', 'ja' => '更新', 'ko' => '소식'],
        '友链' => ['en' => 'Links', 'ja' => 'リンク', 'ko' => '링크'],
        '友情链接' => ['en' => 'Friends', 'ja' => 'リンク', 'ko' => '친구 링크'],
        '下载' => ['en' => 'Files', 'ja' => 'ダウンロード', 'ko' => '다운로드'],
        '留言' => ['en' => 'Guestbook', 'ja' => '掲示板', 'ko' => '방명록'],
        '留言板' => ['en' => 'Guestbook', 'ja' => '掲示板', 'ko' => '방명록'],
        '版权' => ['en' => 'Copyright', 'ja' => 'コピーライト', 'ko' => '저작권'],
        '回顾' => ['en' => 'Review', 'ja' => '振り返り', 'ko' => '회고'],
        '年度回顾' => ['en' => 'Year in review', 'ja' => '年間レビュー', 'ko' => '연간 회고'],
        '每月更新' => ['en'=>'Monthly updates','ja'=>'月ごとの更新','ko'=>'월별 업데이트'],
        '热门内容' => ['en'=>'Most liked','ja'=>'人気コンテンツ','ko'=>'인기 콘텐츠'],
        '笔记 · 篇' => ['en'=>'Notes','ja'=>'ノート','ko'=>'노트'],
        '作品 · 个' => ['en'=>'Works','ja'=>'作品','ko'=>'작품'],
        '图库 · 张' => ['en'=>'Photos','ja'=>'写真','ko'=>'사진'],
        '动态 · 条' => ['en'=>'Updates','ja'=>'更新','ko'=>'소식'],
        '留言 · 条' => ['en'=>'Messages','ja'=>'メッセージ','ko'=>'메시지'],
        '访问 · 次' => ['en'=>'Visits','ja'=>'アクセス','ko'=>'방문'],
        '今年暂无新内容。' => ['en'=>'No new content this year.','ja'=>'今年の新しい投稿はまだありません。','ko'=>'올해 새 콘텐츠가 없습니다.'],
        '安装到桌面' => ['en'=>'Install app','ja'=>'アプリをインストール','ko'=>'앱 설치'],
        '不再提示安装' => ['en'=>'Dismiss install prompt','ja'=>'インストール案内を閉じる','ko'=>'설치 안내 닫기'],
        '点「分享」→「添加到主屏幕」即可安装' => ['en'=>'Tap Share, then Add to Home Screen to install.','ja'=>'「共有」→「ホーム画面に追加」でインストールできます。','ko'=>'공유 → 홈 화면에 추가로 설치할 수 있습니다.'],
        '统计不含示例内容（共 {0} 条）。' => ['en'=>'Sample content is not counted ({0} items).','ja'=>'サンプル{0}件は集計に含まれません。','ko'=>'샘플 {0}개는 집계에서 제외됩니다.'],
        '{0} · 还没到' => ['en'=>'{0} · not yet','ja'=>'{0}・まだ先','ko'=>'{0} · 아직 오지 않음'],
        '今年共 {0} 条内容' => ['en'=>'{0} items this year','ja'=>'今年は{0}件','ko'=>'올해 총 {0}개'],
        '{0} 的 {1}' => ['en'=>'{0} in {1}','ja'=>'{0}の{1}年','ko'=>'{0}의 {1}년'],
        '今年访问共 {0} 次；访问最多：{1}，共 {2} 次。' => ['en'=>'{0} visits this year; busiest day: {1} ({2} visits).','ja'=>'今年のアクセスは{0}回、最多は{1}の{2}回です。','ko'=>'올해 방문 {0}회, 최다 방문일은 {1}({2}회)입니다.'],
        '今年访问共 {0} 次。' => ['en'=>'{0} visits this year.','ja'=>'今年のアクセスは{0}回です。','ko'=>'올해 방문 {0}회입니다.'],
        '统计范围为 {0} 年内容；其他年份或未标注日期的共 {1} 条，未计入。' => ['en'=>'Counts cover {0} only; {1} item(s) from other years or without a date are not included.','ja'=>'集計は{0}年の内容のみです。他の年・日付なしの{1}件は含まれません。','ko'=>'{0}년 콘텐츠만 집계합니다. 다른 연도이거나 날짜가 없는 {1}개는 포함되지 않습니다.'],
        '另有 {0} 条未标注月份，未计入每月统计。' => ['en'=>'Another {0} item(s) have no month and are not in the monthly chart.','ja'=>'月が未記入の{0}件は月別集計に含まれません。','ko'=>'월이 표시되지 않은 {0}개는 월별 통계에 포함되지 않습니다.'],
        '{0} · {1} 赞' => ['en'=>'{0} · {1} likes','ja'=>'{0} · いいね{1}','ko'=>'{0} · 좋아요 {1}'],
        '最近在做' => ['en' => 'Currently', 'ja' => '最近の活動', 'ko' => '최근 활동'],
        '跳到主要内容' => ['en' => 'Skip to content', 'ja' => '本文へスキップ', 'ko' => '본문으로 건너뛰기'],

        // 2026-12-18 拍板批新文案
        '清除本地记录' => ['en'=>'Clear local records','ja'=>'ローカル記録を消去','ko'=>'로컬 기록 지우기'],
        '确认清除' => ['en'=>'Clear now','ja'=>'消去する','ko'=>'지우기'],
        '已清除，正在刷新…' => ['en'=>'Cleared. Refreshing…','ja'=>'消去しました。再読み込み中…','ko'=>'지웠습니다. 새로고침 중…'],
        '清除后页面将自动刷新。' => ['en'=>'The page will refresh after clearing.','ja'=>'消去後、ページが再読み込みされます。','ko'=>'지운 뒤 페이지가 새로고침됩니다.'],
        // 2026-12-18 第二轮前台体验批新文案
        '留言已提交，审核通过后显示' => ['en'=>'Message submitted. It will appear after approval.','ja'=>'投稿しました。承認後に表示されます。','ko'=>'제출했습니다. 승인 후 표시됩니다.'],
        '回复已提交，审核通过后显示' => ['en'=>'Reply submitted. It will appear after approval.','ja'=>'返信を投稿しました。承認後に表示されます。','ko'=>'답글을 제출했습니다. 승인 후 표시됩니다.'],
        '有新版本可用' => ['en'=>'A new version is available.','ja'=>'新しいバージョンがあります。','ko'=>'새 버전을 사용할 수 있습니다.'],
        '刷新看看' => ['en'=>'Refresh','ja'=>'再読み込み','ko'=>'새로고침'],
        '稍后再说' => ['en'=>'Later','ja'=>'後で','ko'=>'나중에'],
        '图片加载失败' => ['en'=>'Image failed to load','ja'=>'画像を読み込めませんでした','ko'=>'이미지를 불러오지 못했습니다'],
        '关键词过长，仅搜索前 50 个字' => ['en'=>'Keyword too long. Only the first 50 characters were searched.','ja'=>'キーワードが長すぎるため、最初の50文字のみ検索しました。','ko'=>'검색어가 너무 길어 앞 50자만 검색했습니다.'],
        '共 {0} 条，仅显示前 {1} 条' => ['en'=>'{0} results, showing the first {1}.','ja'=>'全{0}件中、最初の{1}件を表示しています。','ko'=>'총 {0}개 중 앞 {1}개를 표시합니다.'],
        '较早的内容不在搜索范围内' => ['en'=>'Older content is outside the search range.','ja'=>'古いコンテンツは検索範囲外です。','ko'=>'오래된 콘텐츠는 검색 범위에서 제외됩니다.'],
        '数值越低，面板越透明（建议最低 35%，不影响观看）' => ['en'=>'Lower values make panels more transparent (35% or above is recommended for readability).','ja'=>'数値が低いほどパネルが透明になります（見やすさのため35%以上がおすすめです）。','ko'=>'값이 낮을수록 패널이 투명해집니다(보기 편하게 35% 이상을 권장합니다).'],
        '将清除本机保存的引导、隐私同意、外观与特效、语言与音乐偏好、点赞、草稿、收藏和离线缓存，后台外观也会恢复默认。' => ['en'=>'This clears locally saved guide, privacy consent, appearance and effects, language and music preferences, likes, drafts, favorites and offline cache. Admin appearance also resets.','ja'=>'端末内のガイド、プライバシー同意、表示・エフェクト、言語・音楽設定、いいね、下書き、お気に入り、オフラインキャッシュを消去します。管理画面の表示も初期化されます。','ko'=>'기기에 저장된 안내, 개인정보 동의, 화면·효과, 언어·음악 설정, 좋아요, 임시저장, 즐겨찾기, 오프라인 캐시를 지웁니다. 관리자 화면도 초기화됩니다.'],
        '登录状态和隐私统计选择不会清除。' => ['en'=>'Login status and analytics choice are kept.','ja'=>'ログイン状態と統計の選択は保持されます。','ko'=>'로그인 상태와 통계 선택은 유지됩니다.'],
        '生成分享长图' => ['en'=>'Create share image','ja'=>'シェア画像を作成','ko'=>'공유 이미지 만들기'],
        '生成年度回顾图片，可保存分享。' => ['en'=>'Create a year-in-review image to save or share.','ja'=>'年間レビュー画像を作成して保存・共有できます。','ko'=>'연간 회고 이미지를 만들어 저장하거나 공유할 수 있습니다.'],
        '正在生成…' => ['en'=>'Generating…','ja'=>'生成中…','ko'=>'생성 중…'],
        '已保存，去相册/下载里看看' => ['en'=>'Saved — check your photos/downloads','ja'=>'保存しました。写真/ダウンロードを確認してください','ko'=>'저장했습니다. 사진/다운로드를 확인하세요'],
        '生成失败，请重试' => ['en'=>'Generation failed. Please retry.','ja'=>'生成に失敗しました。再試行してください。','ko'=>'생성에 실패했습니다. 다시 시도하세요.'],
        '长按图片可保存到相册' => ['en'=>'Long-press the image to save it.','ja'=>'画像を長押しして保存できます。','ko'=>'이미지를 길게 눌러 저장할 수 있습니다.'],
        '点「保存图片」即可保存' => ['en'=>'Tap Save image to save it.','ja'=>'「画像を保存」を押して保存してください。','ko'=>'이미지 저장을 눌러 저장하세요.'],
        '保存图片' => ['en'=>'Save image','ja'=>'画像を保存','ko'=>'이미지 저장'],
        '未找到回顾数据，请刷新后重试' => ['en'=>'Review data not found. Refresh and retry.','ja'=>'振り返りデータが見つかりません。再読み込みして再試行してください。','ko'=>'회고 데이터를 찾지 못했습니다. 새로고침 후 다시 시도하세요.'],
        '左右滑动查看全年' => ['en'=>'Swipe sideways to see the whole year','ja'=>'左右にスクロールして1年分を表示','ko'=>'좌우로 밀어 한 해 전체 보기'],
        '点一个格子看那天的访问次数' => ['en'=>'Tap a square to see that day’s visits','ja'=>'マスを押すとその日のアクセス数が見られます','ko'=>'칸을 누르면 그날의 방문 수를 볼 수 있습니다'],
        '已开始下载，去下载里看看' => ['en'=>'Download started — check your downloads','ja'=>'ダウンロードを開始しました。ダウンロードフォルダを確認してください','ko'=>'다운로드를 시작했습니다. 다운로드 폴더를 확인하세요'],
        '保存分享长图' => ['en'=>'Save share image','ja'=>'シェア画像を保存','ko'=>'공유 이미지 저장'],
        '正在加载…' => ['en'=>'Loading…','ja'=>'読み込み中…','ko'=>'불러오는 중…'],
        '加载失败，请重试' => ['en'=>'Failed to load. Please retry.','ja'=>'読み込みに失敗しました。再試行してください。','ko'=>'불러오지 못했습니다. 다시 시도하세요.'],
        '查看内容' => ['en'=>'View content','ja'=>'内容を見る','ko'=>'내용 보기'],
        '用 DSJIE 搭建' => ['en'=>'Built with DSJIE','ja'=>'DSJIEで構築','ko'=>'DSJIE로 제작'],
        '本站用 DSJIE 搭建' => ['en'=>'This site is built with DSJIE','ja'=>'このサイトはDSJIEで構築されています','ko'=>'이 사이트는 DSJIE로 만들었습니다'],
        '开站清单' => ['en'=>'Launch checklist','ja'=>'開設チェックリスト','ko'=>'개설 체크리스트'],
        '主题包一键换装' => ['en'=>'Theme packs','ja'=>'テーマパック','ko'=>'테마 팩'],
        '樱花季' => ['en'=>'Sakura season','ja'=>'桜の季節','ko'=>'벚꽃 시즌'],
        '深夜萤火虫' => ['en'=>'Midnight fireflies','ja'=>'深夜の蛍','ko'=>'한밤의 반딧불이'],
        '小米橙' => ['en'=>'Xiaomi orange','ja'=>'シャオミオレンジ','ko'=>'샤오미 오렌지'],
        '简约白' => ['en'=>'Minimal white','ja'=>'ミニマルホワイト','ko'=>'미니멀 화이트'],
        '预览效果' => ['en'=>'Preview','ja'=>'プレビュー','ko'=>'미리보기'],
        '当前使用' => ['en'=>'In use','ja'=>'使用中','ko'=>'사용 중'],
        // 2026-12-18 第三轮主题包双撤销新文案
        '撤销回上一套外观' => ['en'=>'Undo to previous look','ja'=>'前の見た目に戻す','ko'=>'이전 모습으로 되돌리기'],
        '撤销到最初外观' => ['en'=>'Undo to original look','ja'=>'最初の見た目に戻す','ko'=>'처음 모습으로 되돌리기'],
        '撤销回上一套' => ['en'=>'Undo to previous','ja'=>'前に戻す','ko'=>'이전으로 되돌리기'],
        '撤销到最初' => ['en'=>'Undo to original','ja'=>'最初に戻す','ko'=>'처음으로 되돌리기'],
        '空板块自动隐藏（没内容的作品/笔记/图库/动态/下载先不占导航，有内容自动出现；友链不隐藏，申请入口一直留着）' => ['en'=>'Auto-hide empty sections','ja'=>'空のセクションを自動で隠す','ko'=>'빈 섹션 자동 숨기기'],

        // 侧栏
        '隐私说明' => ['en' => 'Privacy', 'ja' => 'プライバシー', 'ko' => '개인정보'],
        '项目介绍' => ['en' => 'About this project', 'ja' => 'プロジェクト紹介', 'ko' => '프로젝트 소개'],
        '联系我' => ['en' => 'Contact', 'ja' => 'お問い合わせ', 'ko' => '연락하기'],
        '外观设置' => ['en' => 'Appearance', 'ja' => '表示設定', 'ko' => '화면 설정'],
        '切换主题' => ['en' => 'Toggle theme', 'ja' => 'テーマ切替', 'ko' => '테마 변경'],
        '切换语言' => ['en' => 'Language', 'ja' => '言語', 'ko' => '언어'],
        '菜单' => ['en' => 'Menu', 'ja' => 'メニュー', 'ko' => '메뉴'],

        // 按钮
        '查看更多' => ['en' => 'Load more', 'ja' => 'もっと見る', 'ko' => '더 보기'],
        '展开' => ['en' => 'Expand', 'ja' => '展開', 'ko' => '펼치기'],
        '收起' => ['en' => 'Collapse', 'ja' => '閉じる', 'ko' => '접기'],
        '阅读全文' => ['en' => 'Read more', 'ja' => '全文を読む', 'ko' => '전문 보기'],
        '即刻下载' => ['en' => 'Download', 'ja' => 'ダウンロード', 'ko' => '다운로드'],
        '立即下载' => ['en' => 'Download now', 'ja' => '今すぐダウンロード', 'ko' => '지금 다운로드'],
        '敬请期待' => ['en' => 'Coming soon', 'ja' => 'お楽しみに', 'ko' => '준비 중'],
        '安装包暂未提供' => ['en' => 'Package not available yet', 'ja' => 'パッケージ未提供', 'ko' => '설치 파일 준비 중'],
        '发表留言' => ['en' => 'Post', 'ja' => '投稿する', 'ko' => '등록'],
        '订阅更新' => ['en' => 'Subscribe for updates', 'ja' => '更新を購読', 'ko' => '업데이트 구독'],
        '留个邮箱，有新笔记、新动态时邮件提醒你。先发确认邮件，不会乱订；每封都能一键退订。' => [
            'en' => 'Leave your email and get notified about new notes and updates. A confirmation email comes first; unsubscribe anytime.',
            'ja' => 'メールアドレスを登録すると、新しい記事や更新をお知らせします。まず確認メールが届き、いつでも解除できます。',
            'ko' => '이메일을 남기면 새 글과 업데이트를 알려드립니다. 먼저 확인 메일이 오고, 언제든 해지할 수 있습니다.',
        ],
        '订阅' => ['en' => 'Subscribe', 'ja' => '購読する', 'ko' => '구독'],
        '已订阅，想退订？' => ['en' => 'Already subscribed? Unsubscribe', 'ja' => '購読中ですか？解除はこちら', 'ko' => '이미 구독 중인가요? 해지하기'],
        '返回首页' => ['en' => 'Back to home', 'ja' => 'ホームへ戻る', 'ko' => '홈으로'],

        // 表单
        'QQ 号（5-12 位数字）' => ['en' => 'QQ (5-12 digits)', 'ja' => 'QQ番号（5〜12桁）', 'ko' => 'QQ 번호 (5~12자리)'],
        '邮箱（必填）' => ['en' => 'Email (required)', 'ja' => 'メール（必須）', 'ko' => '이메일 (필수)'],
        '留言内容（必填，200 字内）' => ['en'=>'Message (required, up to 200 characters)','ja'=>'メッセージ（必須・200文字以内）','ko'=>'메시지 (필수, 200자 이내)'],
        '站长/开发者身份校验码' => ['en' => 'Owner verification code', 'ja' => '管理者認証コード', 'ko' => '관리자 인증 코드'],

        // 状态
        '正在加载' => ['en' => 'Loading', 'ja' => '読み込み中', 'ko' => '불러오는 중'],
        '暂无内容' => ['en' => 'Nothing here yet', 'ja' => 'まだ何もありません', 'ko' => '아직 내용이 없습니다'],
        '还没有作品' => ['en' => 'No works yet', 'ja' => '作品はまだありません', 'ko' => '작품이 없습니다'],
        '还没有笔记' => ['en' => 'No notes yet', 'ja' => 'ノートはまだありません', 'ko' => '노트가 없습니다'],
        '图库里还空着' => ['en' => 'Gallery is empty', 'ja' => 'ギャラリーは空です', 'ko' => '갤러리가 비어 있습니다'],
        '暂无动态' => ['en' => 'No updates yet', 'ja' => '更新はありません', 'ko' => '소식이 없습니다'],
        '还没有友链' => ['en' => 'No links yet', 'ja' => 'リンクはまだありません', 'ko' => '링크가 없습니다'],
        '没有可下载的文件' => ['en' => 'No files to download', 'ja' => 'ダウンロードできるファイルがありません', 'ko' => '다운로드할 파일이 없습니다'],
        '还没有留言' => ['en' => 'No messages yet', 'ja' => 'まだメッセージはありません', 'ko' => '메시지가 없습니다'],
        '没有找到相关内容' => ['en' => 'Nothing found', 'ja' => '見つかりませんでした', 'ko' => '검색 결과가 없습니다'],
        '正在搜索' => ['en' => 'Searching', 'ja' => '検索中', 'ko' => '검색 중'],
        '搜索' => ['en' => 'Search', 'ja' => '検索', 'ko' => '검색'],
        '搜索全站内容' => ['en' => 'Search this site', 'ja' => 'サイト内検索', 'ko' => '사이트 검색'],
        '关闭' => ['en' => 'Close', 'ja' => '閉じる', 'ko' => '닫기'],
        '上一张' => ['en' => 'Previous', 'ja' => '前へ', 'ko' => '이전'],
        '下一张' => ['en' => 'Next', 'ja' => '次へ', 'ko' => '다음'],
        '点赞' => ['en' => 'Like', 'ja' => 'いいね', 'ko' => '좋아요'],

        // App
        '应用介绍' => ['en' => 'Introduction', 'ja' => 'アプリ紹介', 'ko' => '앱 소개'],
        '应用用途' => ['en' => 'Features', 'ja' => '主な用途', 'ko' => '주요 기능'],
        '安装包大小' => ['en' => 'Package size', 'ja' => 'パッケージサイズ', 'ko' => '설치 파일 크기'],
        '版本' => ['en' => 'Version', 'ja' => 'バージョン', 'ko' => '버전'],
        '暂无介绍。' => ['en'=>'No introduction yet.','ja'=>'紹介はまだありません。','ko'=>'아직 소개가 없습니다.'],
        '暂无说明。' => ['en'=>'No details yet.','ja'=>'説明はまだありません。','ko'=>'아직 설명이 없습니다.'],
        '暂未提供' => ['en' => 'Not available', 'ja' => '未提供', 'ko' => '미제공'],

        // 隐私 / 版权
        '隐私说明与数据使用' => ['en' => 'Privacy & data', 'ja' => 'プライバシーとデータ', 'ko' => '개인정보 및 데이터'],
        '可查看本站记录了哪些匿名数据、保存多久、如何退出统计' => [
            'en' => 'See what anonymous data is stored, for how long, and how to opt out',
            'ja' => '記録される匿名データ・保存期間・オプトアウト方法',
            'ko' => '수집되는 익명 데이터와 보관 기간, 거부 방법',
        ],
        '暂无版权信息' => ['en' => 'No copyright info', 'ja' => '著作権情報はありません', 'ko' => '저작권 정보가 없습니다'],

        // 友链申请
        '申请友链' => ['en' => 'Apply for a link', 'ja' => 'リンク申請', 'ko' => '링크 신청'],
        '站点名称' => ['en' => 'Site name', 'ja' => 'サイト名', 'ko' => '사이트 이름'],
        '站点网址' => ['en' => 'Site URL', 'ja' => 'サイトURL', 'ko' => '사이트 주소'],
        '一句话简介' => ['en' => 'Short description', 'ja' => '一言紹介', 'ko' => '한 줄 소개'],
        '头像地址（可选）' => ['en' => 'Avatar URL (optional)', 'ja' => 'アバターURL（任意）', 'ko' => '아바타 주소 (선택)'],
        '邮箱（可选，用于接收审核结果）' => [
            'en' => 'Email (optional, for the result)',
            'ja' => 'メール（任意・結果通知用）',
            'ko' => '이메일 (선택, 결과 통보용)',
        ],
        '提交申请' => ['en' => 'Submit', 'ja' => '申請する', 'ko' => '신청하기'],

        // 2.8.2：补全前台各处的界面文案（语言切换覆盖到搜索/播放器/外观/留言/空状态/隐私）
        '生日倒计时' => ['en'=>'Birthday countdown','ja'=>'誕生日カウントダウン','ko'=>'생일 카운트다운'],
        '属鼠' => ['en'=>'Year of the Rat','ja'=>'ねずみ年','ko'=>'쥐띠'],
        '属牛' => ['en'=>'Year of the Ox','ja'=>'うし年','ko'=>'소띠'],
        '属虎' => ['en'=>'Year of the Tiger','ja'=>'とら年','ko'=>'호랑이띠'],
        '属兔' => ['en'=>'Year of the Rabbit','ja'=>'うさぎ年','ko'=>'토끼띠'],
        '属龙' => ['en'=>'Year of the Dragon','ja'=>'たつ年','ko'=>'용띠'],
        '属蛇' => ['en'=>'Year of the Snake','ja'=>'へび年','ko'=>'뱀띠'],
        '属马' => ['en'=>'Year of the Horse','ja'=>'うま年','ko'=>'말띠'],
        '属羊' => ['en'=>'Year of the Goat','ja'=>'ひつじ年','ko'=>'양띠'],
        '属猴' => ['en'=>'Year of the Monkey','ja'=>'さる年','ko'=>'원숭이띠'],
        '属鸡' => ['en'=>'Year of the Rooster','ja'=>'とり年','ko'=>'닭띠'],
        '属狗' => ['en'=>'Year of the Dog','ja'=>'いぬ年','ko'=>'개띠'],
        '属猪' => ['en'=>'Year of the Pig','ja'=>'いのしし年','ko'=>'돼지띠'],
        '天' => ['en'=>'days','ja'=>'日','ko'=>'일'],
        '邮箱' => ['en'=>'Email','ja'=>'メール','ko'=>'이메일'],
        '博客' => ['en'=>'Blog','ja'=>'ブログ','ko'=>'블로그'],
        '微信' => ['en'=>'WeChat','ja'=>'WeChat','ko'=>'위챗'],
        '抖音' => ['en'=>'Douyin','ja'=>'Douyin','ko'=>'더우인'],
        '微博' => ['en'=>'Weibo','ja'=>'Weibo','ko'=>'웨이보'],
        '哔哩哔哩' => ['en'=>'Bilibili','ja'=>'Bilibili','ko'=>'빌리빌리'],
        '设计' => ['en'=>'Design','ja'=>'デザイン','ko'=>'디자인'],
        '浏览热力图' => ['en'=>'View heatmap','ja'=>'アクセスヒートマップ','ko'=>'방문 히트맵'],
        '次访问' => ['en'=>'visits','ja'=>'回のアクセス','ko'=>'회 방문'],
        '{0} 周{1} · {2} 次访问' => ['en'=>'{0} · {2} visits','ja'=>'{0}・アクセス{2}回','ko'=>'{0} · {2}회 방문'],
        '{0} · {1} 次访问' => ['en'=>'{0} · {1} visits','ja'=>'{0}・アクセス{1}回','ko'=>'{0} · {1}회 방문'],
        '少' => ['en'=>'Less','ja'=>'少ない','ko'=>'적음'],
        '多' => ['en'=>'More','ja'=>'多い','ko'=>'많음'],
        '1月' => ['en'=>'Jan','ja'=>'1月','ko'=>'1월'],
        '2月' => ['en'=>'Feb','ja'=>'2月','ko'=>'2월'],
        '3月' => ['en'=>'Mar','ja'=>'3月','ko'=>'3월'],
        '4月' => ['en'=>'Apr','ja'=>'4月','ko'=>'4월'],
        '5月' => ['en'=>'May','ja'=>'5月','ko'=>'5월'],
        '6月' => ['en'=>'Jun','ja'=>'6月','ko'=>'6월'],
        '7月' => ['en'=>'Jul','ja'=>'7月','ko'=>'7월'],
        '8月' => ['en'=>'Aug','ja'=>'8月','ko'=>'8월'],
        '9月' => ['en'=>'Sep','ja'=>'9月','ko'=>'9월'],
        '10月' => ['en'=>'Oct','ja'=>'10月','ko'=>'10월'],
        '11月' => ['en'=>'Nov','ja'=>'11月','ko'=>'11월'],
        '12月' => ['en'=>'Dec','ja'=>'12月','ko'=>'12월'],
        '滚到底后继续滚动，可切换板块' => ['en'=>'Keep scrolling at the bottom to switch sections.','ja'=>'最後までスクロールしてさらにスクロールするとセクションが切り替わります。','ko'=>'끝까지 스크롤한 뒤 계속 스크롤하면 섹션이 전환됩니다.'],
        '跳过' => ['en'=>'Skip','ja'=>'スキップ','ko'=>'건너뛰기'],
        '上一步' => ['en'=>'Back','ja'=>'戻る','ko'=>'이전'],
        '不参与统计' => ['en'=>'Opt out of analytics','ja'=>'統計に参加しない','ko'=>'통계 참여 안 함'],
        '已退出匿名统计' => ['en'=>'Opted out of anonymous analytics','ja'=>'匿名統計を拒否しました','ko'=>'익명 통계에서 제외되었습니다'],
        '跟随站点配色' => ['en'=>'Follow site color','ja'=>'サイトの配色に合わせる','ko'=>'사이트 색상 따르기'],
        '知道了' => ['en'=>'Got it','ja'=>'わかりました','ko'=>'확인'],
        // 每页细分
        '全站搜索' => ['en'=>'Site search','ja'=>'サイト内検索','ko'=>'사이트 검색'],
        '主要内容' => ['en'=>'Main content','ja'=>'メイン内容','ko'=>'주요 내용'],
        '板块导航' => ['en'=>'Sections','ja'=>'セクション','ko'=>'섹션'],
        '板块菜单' => ['en'=>'Menu','ja'=>'メニュー','ko'=>'메뉴'],
        '板块' => ['en'=>'Section','ja'=>'セクション','ko'=>'섹션'],
        '跳转到这个板块' => ['en'=>'Jump to this section','ja'=>'このセクションへ移動','ko'=>'이 섹션으로 이동'],
        '快捷跳转' => ['en'=>'Quick jump','ja'=>'クイック移動','ko'=>'빠른 이동'],
        '回到顶部' => ['en'=>'Back to top','ja'=>'トップへ戻る','ko'=>'맨 위로'],
        '置顶' => ['en'=>'Pinned','ja'=>'固定','ko'=>'고정'],
        '日期' => ['en'=>'Date','ja'=>'日付','ko'=>'날짜'],
        '简介' => ['en'=>'Description','ja'=>'概要','ko'=>'소개'],
        '文件' => ['en'=>'File','ja'=>'ファイル','ko'=>'파일'],
        '完成' => ['en'=>'Done','ja'=>'完了','ko'=>'완료'],
        '下一步' => ['en'=>'Next','ja'=>'次へ','ko'=>'다음'],
        '开始使用' => ['en'=>'Get started','ja'=>'はじめる','ko'=>'시작하기'],
        '欢迎使用' => ['en'=>'Welcome','ja'=>'ようこそ','ko'=>'환영합니다'],
        '切换板块' => ['en'=>'Switch section','ja'=>'セクション切替','ko'=>'섹션 전환'],
        '浏览统计' => ['en'=>'Visit stats','ja'=>'アクセス統計','ko'=>'방문 통계'],
        '主题与字号' => ['en'=>'Theme & text size','ja'=>'テーマと文字サイズ','ko'=>'테마와 글자 크기'],
        '搜索作品、笔记、图库、动态…' => ['en'=>'Search works, notes, gallery, updates…','ja'=>'作品・ノート・ギャラリー・更新を検索…','ko'=>'작품·노트·갤러리·소식을 검색…'],
        '搜索关键词' => ['en'=>'Search keywords','ja'=>'検索キーワード','ko'=>'검색어'],
        '搜索结果' => ['en'=>'Results','ja'=>'検索結果','ko'=>'검색 결과'],
        '没有结果' => ['en'=>'No results','ja'=>'結果なし','ko'=>'결과 없음'],
        '搜索失败' => ['en'=>'Search failed','ja'=>'検索に失敗しました','ko'=>'검색 실패'],
        '搜索暂时不可用' => ['en'=>'Search is temporarily unavailable','ja'=>'検索は一時的に利用できません','ko'=>'검색을 일시적으로 사용할 수 없습니다'],
        '没有找到「' => ['en'=>'No match for “','ja'=>'「 が見つかりません','ko'=>'「  결과 없음'],
        '请更换关键词，或输入板块名称。' => ['en'=>'Try another keyword, or enter a section name.','ja'=>'別のキーワードか、セクション名を入力してください。','ko'=>'다른 검색어나 섹션 이름을 입력하세요.'],
        '换个关键词试试，比如「作品」「笔记」里的标题。' => ['en'=>'Try another keyword, e.g. a title from Works or Notes.','ja'=>'別のキーワードをお試しください（例：作品やノートのタイトル）。','ko'=>'다른 검색어를 시도해 보세요(예: 작품이나 노트 제목).'],
        '网络连接失败，请检查后重试。' => ['en'=>'Network connection failed. Check it and retry.','ja'=>'ネットワーク接続に失敗しました。確認して再試行してください。','ko'=>'네트워크 연결에 실패했습니다. 확인 후 다시 시도하세요.'],
        '重试' => ['en'=>'Retry','ja'=>'再試行','ko'=>'다시 시도'],
        '条结果' => ['en'=>'results','ja'=>'件の結果','ko'=>'개 결과'],
        '个板块' => ['en'=>'sections','ja'=>'セクション','ko'=>'개 섹션'],
        '找到' => ['en'=>'Found','ja'=>'見つかりました','ko'=>'찾음'],
        '搜索太频繁了，稍等一下' => ['en'=>'Too many searches. Please wait a moment.','ja'=>'検索が多すぎます。少しお待ちください。','ko'=>'검색이 너무 잦습니다. 잠시 기다려 주세요.'],
        '按回车直接切换' => ['en'=>'Press Enter to jump','ja'=>'Enter で移動','ko'=>'Enter로 이동'],
        '跳到「' => ['en'=>'Jump to “','ja'=>'「 へ移動','ko'=>'「  로 이동'],
        '」板块' => ['en'=>'” section','ja'=>'」セクション','ko'=>'」 섹션'],
        '音乐播放器' => ['en'=>'Music player','ja'=>'音楽プレーヤー','ko'=>'음악 플레이어'],
        '播放' => ['en'=>'Play','ja'=>'再生','ko'=>'재생'],
        '暂停' => ['en'=>'Pause','ja'=>'一時停止','ko'=>'일시정지'],
        '上一首' => ['en'=>'Previous track','ja'=>'前の曲','ko'=>'이전 곡'],
        '下一首' => ['en'=>'Next track','ja'=>'次の曲','ko'=>'다음 곡'],
        '播放列表' => ['en'=>'Playlist','ja'=>'プレイリスト','ko'=>'재생목록'],
        '播放列表与歌词' => ['en'=>'Playlist & lyrics','ja'=>'プレイリストと歌詞','ko'=>'재생목록과 가사'],
        '播放模式' => ['en'=>'Play mode','ja'=>'再生モード','ko'=>'재생 모드'],
        '列表循环' => ['en'=>'Repeat all','ja'=>'リストループ','ko'=>'전체 반복'],
        '顺序播放（播完最后一首停止）' => ['en'=>'Play in order (stop after the last one)','ja'=>'順番に再生（最後で停止）','ko'=>'순서 재생(마지막 곡에서 정지)'],
        '顺序播放' => ['en'=>'Play in order','ja'=>'順番に再生','ko'=>'순서 재생'],
        '单曲循环' => ['en'=>'Repeat one','ja'=>'1曲ループ','ko'=>'한 곡 반복'],
        '随机播放' => ['en'=>'Shuffle','ja'=>'シャッフル','ko'=>'셔플'],
        '静音' => ['en'=>'Mute','ja'=>'ミュート','ko'=>'음소거'],
        '取消静音' => ['en'=>'Unmute','ja'=>'ミュート解除','ko'=>'음소거 해제'],
        '显示歌词' => ['en'=>'Show lyrics','ja'=>'歌詞を表示','ko'=>'가사 보기'],
        '关闭播放列表' => ['en'=>'Close playlist','ja'=>'プレイリストを閉じる','ko'=>'재생목록 닫기'],
        '收起播放器' => ['en'=>'Collapse player','ja'=>'プレーヤーを閉じる','ko'=>'플레이어 접기'],
        '展开音乐播放器' => ['en'=>'Open music player','ja'=>'音楽プレーヤーを開く','ko'=>'음악 플레이어 열기'],
        '搜索曲目' => ['en'=>'Search tracks','ja'=>'曲を検索','ko'=>'곡 검색'],
        '在列表中搜索…' => ['en'=>'Search in playlist…','ja'=>'リスト内を検索…','ko'=>'목록에서 검색…'],
        '暂无歌词' => ['en'=>'No lyrics','ja'=>'歌詞なし','ko'=>'가사 없음'],
        '未命名曲目' => ['en'=>'Untitled track','ja'=>'無題の曲','ko'=>'제목 없는 곡'],
        '该歌曲无法播放' => ['en'=>'This track cannot be played.','ja'=>'この曲は再生できません。','ko'=>'이 곡은 재생할 수 없습니다.'],
        '点击封面查看歌词' => ['en'=>'Tap the cover for lyrics','ja'=>'ジャケットをタップで歌詞','ko'=>'커버를 눌러 가사 보기'],
        '返回歌单' => ['en'=>'Back to playlist','ja'=>'プレイリストへ戻る','ko'=>'재생목록으로'],
        '配色' => ['en'=>'Color','ja'=>'配色','ko'=>'색상'],
        '跟随站点' => ['en'=>'Follow site','ja'=>'サイトに合わせる','ko'=>'사이트 따르기'],
        '自定义颜色' => ['en'=>'Custom color','ja'=>'カスタムカラー','ko'=>'사용자 색상'],
        '字号' => ['en'=>'Text size','ja'=>'文字サイズ','ko'=>'글자 크기'],
        '粗细' => ['en'=>'Weight','ja'=>'太さ','ko'=>'굵기'],
        '行距' => ['en'=>'Line height','ja'=>'行間','ko'=>'줄 간격'],
        '自动更换背景' => ['en'=>'Auto-change background','ja'=>'背景を自動で切り替え','ko'=>'배경 자동 교체'],
        '更换间隔（秒）' => ['en'=>'Change interval (seconds)','ja'=>'切り替え間隔（秒）','ko'=>'교체 간격(초)'],
        '开启后，前台按间隔自动更换背景图，无需刷新，适用于随机图链接。关闭后，刷新页面时更换。' => ['en'=>'When enabled, the background changes automatically at the set interval without refreshing. Best with random-image URLs. When disabled, it changes on page refresh.','ja'=>'有効にすると、設定した間隔で背景が自動で切り替わります（再読み込み不要）。ランダム画像URLに適しています。無効の場合はページ更新時に切り替わります。','ko'=>'켜면 설정한 간격으로 배경이 자동 교체됩니다(새로고침 불필요). 랜덤 이미지 링크에 적합합니다. 끄면 페이지 새로고침 시 교체됩니다.'],
        '地图' => ['en'=>'Map','ja'=>'地図','ko'=>'지도'],
        '显示距离入口' => ['en'=>'Show distance entry','ja'=>'距離の入口を表示','ko'=>'거리 입구 표시'],
        '位置名称' => ['en'=>'Location name','ja'=>'場所の名前','ko'=>'위치 이름'],
        '纬度' => ['en'=>'Latitude','ja'=>'緯度','ko'=>'위도'],
        '经度' => ['en'=>'Longitude','ja'=>'経度','ko'=>'경도'],
        '高德地图 Key' => ['en'=>'AMap Key','ja'=>'高徳地図 Key','ko'=>'고덕지도 Key'],
        '高德安全密钥' => ['en'=>'AMap security code','ja'=>'高徳セキュリティキー','ko'=>'고덕 보안 키'],
        '如：广州' => ['en'=>'e.g. Guangzhou','ja'=>'例：広州','ko'=>'예: 광저우'],
        '如：23.129110' => ['en'=>'e.g. 23.129110','ja'=>'例：23.129110','ko'=>'예: 23.129110'],
        '如：113.264385' => ['en'=>'e.g. 113.264385','ja'=>'例：113.264385','ko'=>'예: 113.264385'],
        '留空用免费地图' => ['en'=>'Leave blank for the free map','ja'=>'空欄で無料地図を使用','ko'=>'비우면 무료 지도 사용'],
        '与 Key 一同申请' => ['en'=>'Issued with the Key','ja'=>'Key と一緒に発行','ko'=>'Key와 함께 발급'],
        '看看我们相距多远' => ['en'=>'See how far apart we are','ja'=>'私たちの距離を見る','ko'=>'우리 사이 거리 보기'],
        '站长位置' => ['en'=>'Site owner','ja'=>'管理者の場所','ko'=>'운영자 위치'],
        '你的位置' => ['en'=>'Your location','ja'=>'あなたの場所','ko'=>'내 위치'],
        '当前访客' => ['en'=>'Current visitor','ja'=>'現在の訪問者','ko'=>'현재 방문자'],
        '当前位置' => ['en'=>'Current location','ja'=>'現在地','ko'=>'현재 위치'],
        '未定位' => ['en'=>'Not located','ja'=>'未測位','ko'=>'위치 미확인'],
        '直线距离' => ['en'=>'Straight-line distance','ja'=>'直線距離','ko'=>'직선 거리'],
        '晴' => ['en'=>'Clear','ja'=>'晴れ','ko'=>'맑음'],
        '多云' => ['en'=>'Cloudy','ja'=>'曇り','ko'=>'흐림'],
        '阴' => ['en'=>'Overcast','ja'=>'曇天','ko'=>'흐림'],
        '雾' => ['en'=>'Fog','ja'=>'霧','ko'=>'안개'],
        '毛毛雨' => ['en'=>'Drizzle','ja'=>'霧雨','ko'=>'이슬비'],
        '雨' => ['en'=>'Rain','ja'=>'雨','ko'=>'비'],
        '雪' => ['en'=>'Snow','ja'=>'雪','ko'=>'눈'],
        '雷阵雨' => ['en'=>'Thunderstorms','ja'=>'雷雨','ko'=>'뇌우'],
        '重新定位' => ['en'=>'Locate again','ja'=>'再測位','ko'=>'다시 위치 확인'],
        '查看站长位置' => ['en'=>'View site owner location','ja'=>'管理者の場所を見る','ko'=>'운영자 위치 보기'],
        '查看你的位置' => ['en'=>'View your location','ja'=>'あなたの場所を見る','ko'=>'내 위치 보기'],
        '查看两地全景' => ['en'=>'View both locations','ja'=>'両方の場所を表示','ko'=>'두 위치 모두 보기'],
        '请先定位，再查看你的位置。' => ['en'=>'Locate first, then view your location.','ja'=>'先に測位してから、あなたの場所を確認してください。','ko'=>'먼저 위치를 확인한 뒤 내 위치를 보세요.'],
        '正在定位…' => ['en'=>'Locating…','ja'=>'測位中…','ko'=>'위치 확인 중…'],
        '就在身边' => ['en'=>'Right nearby','ja'=>'すぐ近くです','ko'=>'바로 근처입니다'],
        '{d} 米' => ['en'=>'{d} m','ja'=>'{d} m','ko'=>'{d}m'],
        '{d} 公里' => ['en'=>'{d} km','ja'=>'{d} km','ko'=>'{d}km'],
        '你们就在身边' => ['en'=>'You are right nearby','ja'=>'すぐ近くにいます','ko'=>'바로 근처에 있습니다'],
        '你们相距约 {d}' => ['en'=>'You are about {d} apart','ja'=>'距離は約 {d} です','ko'=>'약 {d} 떨어져 있습니다'],
        '未获得定位，仅显示站长位置。' => ['en'=>'Location not granted. Showing the site owner only.','ja'=>'位置情報が許可されませんでした。管理者の場所のみ表示します。','ko'=>'위치 권한이 없습니다. 운영자 위치만 표시합니다.'],
        '定位失败，仅显示站长位置。' => ['en'=>'Location failed. Showing the site owner only.','ja'=>'測位に失敗しました。管理者の場所のみ表示します。','ko'=>'위치 확인에 실패했습니다. 운영자 위치만 표시합니다.'],
        '当前浏览器不支持定位，仅显示站长位置。' => ['en'=>'This browser does not support location. Showing the site owner only.','ja'=>'このブラウザは位置情報に対応していません。管理者の場所のみ表示します。','ko'=>'이 브라우저는 위치를 지원하지 않습니다. 운영자 위치만 표시합니다.'],
        '地图加载失败，请检查网络后重试。' => ['en'=>'Map failed to load. Check your network and try again.','ja'=>'地図の読み込みに失敗しました。ネットワークを確認して再試行してください。','ko'=>'지도를 불러오지 못했습니다. 네트워크를 확인하고 다시 시도하세요.'],
        '你们就在身边，位置已记录。' => ['en'=>'You are right nearby. Location recorded.','ja'=>'すぐ近くにいます。位置を記録しました。','ko'=>'바로 근처에 있습니다. 위치가 기록되었습니다.'],
        '你们相距约 {d}，位置已记录。' => ['en'=>'You are about {d} apart. Location recorded.','ja'=>'距離は約 {d} です。位置を記録しました。','ko'=>'약 {d} 떨어져 있습니다. 위치가 기록되었습니다.'],
        '定位记录' => ['en'=>'Location records','ja'=>'位置記録','ko'=>'위치 기록'],
        '访客定位' => ['en'=>'Visitor locations','ja'=>'訪問者の位置','ko'=>'방문자 위치'],
        '最近经纬度' => ['en'=>'Latest coordinates','ja'=>'最新の緯度経度','ko'=>'최근 좌표'],
        '经纬度（GCJ-02）' => ['en'=>'Coordinates (GCJ-02)','ja'=>'緯度経度（GCJ-02）','ko'=>'좌표(GCJ-02)'],
        '定位精度' => ['en'=>'Accuracy','ja'=>'測位精度','ko'=>'위치 정확도'],
        '距站长' => ['en'=>'From owner','ja'=>'管理者からの距離','ko'=>'운영자와의 거리'],
        '查看地图' => ['en'=>'View map','ja'=>'地図を見る','ko'=>'지도 보기'],
        '访客位置' => ['en'=>'Visitor location','ja'=>'訪問者の場所','ko'=>'방문자 위치'],
        '未设置站长位置，仅显示访客位置。' => ['en'=>'Site owner location is not set. Showing the visitor only.','ja'=>'管理者の場所が未設定のため、訪問者の場所のみ表示します。','ko'=>'운영자 위치가 설정되지 않아 방문자 위치만 표시합니다.'],
        '暂无定位记录。访客在前台地图弹窗同意定位后，经纬度将记录在此处。' => ['en'=>'No location records yet. Coordinates are recorded here after a visitor allows location in the map dialog.','ja'=>'位置記録はまだありません。訪問者が地図で位置情報を許可すると、緯度経度がここに記録されます。','ko'=>'위치 기록이 없습니다. 방문자가 지도에서 위치를 허용하면 좌표가 여기에 기록됩니다.'],
        '获取当前位置' => ['en'=>'Get current location','ja'=>'現在地を取得','ko'=>'현재 위치 가져오기'],
        '地图选点' => ['en'=>'Pick on map','ja'=>'地図で選択','ko'=>'지도에서 선택'],
        '收起地图' => ['en'=>'Hide map','ja'=>'地図を閉じる','ko'=>'지도 접기'],
        '已填入经纬度，确认后点击「保存装修」。' => ['en'=>'Coordinates filled in. Click "Save" to apply.','ja'=>'座標を入力しました。確認後「保存」をクリックしてください。','ko'=>'좌표가 입력되었습니다. 확인 후 저장을 클릭하세요.'],
        '已获取当前位置并填入经纬度，确认后点击「保存装修」。' => ['en'=>'Current location filled in. Click "Save" to apply.','ja'=>'現在地を取得して座標を入力しました。確認後「保存」をクリックしてください。','ko'=>'현재 위치를 가져와 좌표를 입력했습니다. 확인 후 저장을 클릭하세요.'],
        '当前浏览器不支持定位，请手动填写或使用地图选点。' => ['en'=>'This browser does not support location. Enter coordinates manually or pick on the map.','ja'=>'このブラウザは位置情報に対応していません。手動入力または地図で選択してください。','ko'=>'이 브라우저는 위치를 지원하지 않습니다. 직접 입력하거나 지도에서 선택하세요.'],
        '未获得定位权限，请手动填写或使用地图选点。' => ['en'=>'Location permission denied. Enter coordinates manually or pick on the map.','ja'=>'位置情報の許可がありません。手動入力または地図で選択してください。','ko'=>'위치 권한이 없습니다. 직접 입력하거나 지도에서 선택하세요.'],
        '定位失败，请手动填写或使用地图选点。' => ['en'=>'Location failed. Enter coordinates manually or pick on the map.','ja'=>'測位に失敗しました。手動入力または地図で選択してください。','ko'=>'위치 확인에 실패했습니다. 직접 입력하거나 지도에서 선택하세요.'],
        '地图加载失败，请检查网络后重试，或手动填写经纬度。' => ['en'=>'Map failed to load. Check your network and try again, or enter coordinates manually.','ja'=>'地図の読み込みに失敗しました。ネットワークを確認して再試行するか、手動で座標を入力してください。','ko'=>'지도를 불러오지 못했습니다. 네트워크를 확인하고 다시 시도하거나 좌표를 직접 입력하세요.'],
        '点击地图或拖动标记选择位置，确认后点击「保存装修」。' => ['en'=>'Click the map or drag the marker to choose a location, then click "Save".','ja'=>'地図をクリックまたはマーカーをドラッグして場所を選び、確認後「保存」をクリックしてください。','ko'=>'지도를 클릭하거나 마커를 드래그해 위치를 선택한 뒤 저장을 클릭하세요.'],
        '搜索地点' => ['en'=>'Search places','ja'=>'場所を検索','ko'=>'장소 검색'],
        '输入地名搜索，如：北流市' => ['en'=>'Search by place name, e.g. Guangzhou','ja'=>'地名で検索（例：広州）','ko'=>'지명으로 검색(예: 광저우)'],
        '请输入地名。' => ['en'=>'Enter a place name.','ja'=>'地名を入力してください。','ko'=>'지명을 입력하세요.'],
        '正在搜索…' => ['en'=>'Searching…','ja'=>'検索中…','ko'=>'검색 중…'],
        '请选择搜索结果。' => ['en'=>'Select a search result.','ja'=>'検索結果を選択してください。','ko'=>'검색 결과를 선택하세요.'],
        '未找到相关地点，请更换关键词。' => ['en'=>'No matching place found. Try another keyword.','ja'=>'該当する場所が見つかりません。別のキーワードをお試しください。','ko'=>'일치하는 장소를 찾지 못했습니다. 다른 키워드를 입력하세요.'],
        '搜索失败，请稍后重试或手动选点。' => ['en'=>'Search failed. Try again later or pick on the map.','ja'=>'検索に失敗しました。後でもう一度試すか、地図で選択してください。','ko'=>'검색에 실패했습니다. 나중에 다시 시도하거나 지도에서 선택하세요.'],
        '已选择地点并填入经纬度，确认后点击「保存装修」。' => ['en'=>'Place selected and coordinates filled in. Click "Save" to apply.','ja'=>'場所を選択して座標を入力しました。確認後「保存」をクリックしてください。','ko'=>'장소를 선택하고 좌표를 입력했습니다. 확인 후 저장을 클릭하세요.'],
        '可搜索地名，或点击地图、拖动标记选择位置；确认后点击「保存装修」。' => ['en'=>'Search by place name, click the map, or drag the marker, then click "Save".','ja'=>'地名で検索するか、地図をクリックまたはマーカーをドラッグして場所を選び、「保存」をクリックしてください。','ko'=>'지명으로 검색하거나 지도를 클릭하거나 마커를 드래그해 위치를 선택한 뒤 저장을 클릭하세요.'],
        '背景模糊' => ['en'=>'Background blur','ja'=>'背景のぼかし','ko'=>'배경 흐림'],
        '面板实底' => ['en'=>'Panel opacity','ja'=>'パネルの濃さ','ko'=>'패널 불투명도'],
        '面板实底程度' => ['en'=>'Panel opacity','ja'=>'パネルの濃さ','ko'=>'패널 불투명도'],
        '面板越透，壁纸透出越多' => ['en'=>'Lower opacity lets more wallpaper show through','ja'=>'薄くするほど壁紙が見えます','ko'=>'낮출수록 배경이 더 비칩니다'],
        '视觉特效' => ['en'=>'Visual effects','ja'=>'ビジュアル効果','ko'=>'시각 효과'],
        '樱花飘落' => ['en'=>'Falling sakura','ja'=>'桜の花びら','ko'=>'벚꽃 흩날림'],
        '枫叶跟随' => ['en'=>'Maple trail','ja'=>'もみじの軌跡','ko'=>'단풍잎 따라오기'],
        '点击气泡' => ['en'=>'Click bubbles','ja'=>'クリックバブル','ko'=>'클릭 버블'],
        '雪花飘落' => ['en'=>'Falling snow','ja'=>'雪の結晶','ko'=>'눈 내리기'],
        '萤火虫' => ['en'=>'Fireflies','ja'=>'蛍','ko'=>'반딧불이'],
        '点击爱心' => ['en'=>'Click hearts','ja'=>'クリックハート','ko'=>'클릭 하트'],
        '星光拖尾' => ['en'=>'Sparkle trail','ja'=>'星の軌跡','ko'=>'별빛 궤적'],
        '雨滴' => ['en'=>'Rain','ja'=>'雨','ko'=>'비'],
        '气泡上升' => ['en'=>'Rising bubbles','ja'=>'泡の上昇','ko'=>'거품 오르기'],
        '生日纸屑' => ['en'=>'Birthday confetti','ja'=>'誕生日コンフェッティ','ko'=>'생일 색종이'],
        '季节自动' => ['en'=>'Seasonal auto','ja'=>'季節オート','ko'=>'계절 자동'],
        '开启后，飘落效果随季节变化' => ['en'=>'When on, falling effects change with the season.','ja'=>'オンにすると、降る効果が季節で変わります。','ko'=>'켜면 내리는 효과가 계절에 따라 바뀝니다.'],
        '动画' => ['en'=>'Animation','ja'=>'アニメーション','ko'=>'애니메이션'],
        '入场效果' => ['en'=>'Entrance effect','ja'=>'登場効果','ko'=>'등장 효과'],
        '退场效果' => ['en'=>'Exit effect','ja'=>'退場効果','ko'=>'퇴장 효과'],
        '动画速度' => ['en'=>'Animation speed','ja'=>'アニメーション速度','ko'=>'애니메이션 속도'],
        '板块切换' => ['en'=>'Section transition','ja'=>'セクション切替','ko'=>'섹션 전환'],
        '弹窗动画' => ['en'=>'Dialog animation','ja'=>'ポップアップのアニメーション','ko'=>'팝업 애니메이션'],
        '淡入上浮' => ['en'=>'Fade up','ja'=>'フェードアップ','ko'=>'페이드 업'],
        '淡入' => ['en'=>'Fade in','ja'=>'フェードイン','ko'=>'페이드 인'],
        '缩放' => ['en'=>'Zoom','ja'=>'ズーム','ko'=>'크기 조절'],
        '滑入' => ['en'=>'Slide in','ja'=>'スライドイン','ko'=>'슬라이드 인'],
        '下沉' => ['en'=>'Fade down','ja'=>'フェードダウン','ko'=>'페이드 다운'],
        '无动画' => ['en'=>'No animation','ja'=>'アニメーションなし','ko'=>'애니메이션 없음'],
        '慢' => ['en'=>'Slow','ja'=>'遅い','ko'=>'느림'],
        '标准' => ['en'=>'Standard','ja'=>'標準','ko'=>'표준'],
        '快' => ['en'=>'Fast','ja'=>'速い','ko'=>'빠름'],
        '跟随站长' => ['en'=>'Follow owner','ja'=>'管理者に合わせる','ko'=>'운영자 따르기'],
        '自选' => ['en'=>'Custom','ja'=>'カスタム','ko'=>'사용자 지정'],
        '关闭动画' => ['en'=>'Turn off animations','ja'=>'アニメーションをオフ','ko'=>'애니메이션 끄기'],
        '动画设置' => ['en'=>'Animation settings','ja'=>'アニメーション設定','ko'=>'애니메이션 설정'],
        '开启' => ['en'=>'On','ja'=>'オン','ko'=>'켜기'],
        '减少' => ['en'=>'Reduce','ja'=>'減らす','ko'=>'줄이기'],
        '恢复默认外观' => ['en'=>'Reset appearance','ja'=>'表示をリセット','ko'=>'기본 모양으로'],
        '已恢复默认' => ['en'=>'Defaults restored.','ja'=>'初期設定に戻しました。','ko'=>'기본값으로 복원했습니다.'],
        '浅色' => ['en'=>'Light','ja'=>'ライト','ko'=>'라이트'],
        '深色' => ['en'=>'Dark','ja'=>'ダーク','ko'=>'다크'],
        '仅此浏览器可见' => ['en'=>'Only in this browser','ja'=>'このブラウザのみ','ko'=>'이 브라우저에만'],
        '修改仅保存在此浏览器' => ['en'=>'Changes are saved in this browser only.','ja'=>'変更はこのブラウザにのみ保存されます。','ko'=>'변경 사항은 이 브라우저에만 저장됩니다.'],
        '提交回复' => ['en'=>'Post reply','ja'=>'返信する','ko'=>'답글 등록'],
        '收起回复' => ['en'=>'Hide replies','ja'=>'返信を閉じる','ko'=>'답글 접기'],
        '留言已发布' => ['en'=>'Message posted.','ja'=>'メッセージを投稿しました。','ko'=>'메시지를 게시했습니다.'],
        '留言内容不能为空' => ['en'=>'Message can\'t be empty','ja'=>'メッセージを入力してください','ko'=>'메시지를 입력하세요'],
        '回复内容不能为空' => ['en'=>'Reply can\'t be empty','ja'=>'返信を入力してください','ko'=>'답글을 입력하세요'],
        '回复已发布' => ['en'=>'Reply posted.','ja'=>'返信を投稿しました。','ko'=>'답글을 게시했습니다.'],
        '网络异常，请重试' => ['en'=>'Network error. Please retry.','ja'=>'通信エラーです。再試行してください。','ko'=>'네트워크 오류입니다. 다시 시도하세요.'],
        '操作失败' => ['en'=>'Action failed','ja'=>'操作に失敗しました','ko'=>'작업 실패'],
        '正在发送' => ['en'=>'Sending','ja'=>'送信中','ko'=>'전송 중'],
        '你的 QQ 号' => ['en'=>'Your QQ','ja'=>'あなたのQQ','ko'=>'QQ 번호'],
        '你的邮箱' => ['en'=>'Your email','ja'=>'メールアドレス','ko'=>'이메일'],
        '身份校验码（可选）' => ['en'=>'Verification code (optional)','ja'=>'認証コード（任意）','ko'=>'인증 코드(선택)'],
        '邮箱格式不正确' => ['en'=>'Invalid email address','ja'=>'メール形式が正しくありません','ko'=>'이메일 형식이 올바르지 않습니다'],
        'QQ 号需为 5-12 位数字' => ['en'=>'QQ must be 5–12 digits','ja'=>'QQは5〜12桁の数字で入力してください','ko'=>'QQ는 5~12자리 숫자여야 합니다'],
        '站长' => ['en'=>'Owner','ja'=>'管理者','ko'=>'운영자'],
        '开发者' => ['en'=>'Developer','ja'=>'開発者','ko'=>'개발자'],
        '提交太快了，确认一下内容再点提交。' => ['en'=>'Submitted too fast. Please review and submit again.','ja'=>'送信が早すぎます。内容を確認して再度送信してください。','ko'=>'너무 빨리 제출했습니다. 내용을 확인 후 다시 제출하세요.'],
        '这个小时提交得有点多，过一会儿再试。' => ['en'=>'Too many submissions this hour. Try again later.','ja'=>'この1時間で送信が多すぎます。しばらくしてから再試行してください。','ko'=>'이번 시간에 너무 많이 제출했습니다. 잠시 후 다시 시도하세요.'],
        '页面已过期，请刷新后重新提交。' => ['en'=>'Page expired. Please refresh and submit again.','ja'=>'ページの有効期限が切れました。再読み込みして送信してください。','ko'=>'페이지가 만료되었습니다. 새로고침 후 다시 제출하세요.'],
        '内容没通过校验：' => ['en'=>'Rejected: ','ja'=>'検証に失敗しました：','ko'=>'검증 실패: '],
        '提交失败，请刷新页面后重试。' => ['en'=>'Submission failed. Refresh and try again.','ja'=>'送信に失敗しました。再読み込みして再試行してください。','ko'=>'제출 실패. 새로고침 후 다시 시도하세요.'],
        '请检查后重试' => ['en'=>'Check it and try again','ja'=>'確認して再試行してください','ko'=>'확인 후 다시 시도하세요'],
        '不要填这一项' => ['en'=>'Leave this empty','ja'=>'ここは空欄にしてください','ko'=>'이 항목은 비워두세요'],
        '内容不存在' => ['en'=>'Content not found','ja'=>'コンテンツが見つかりません','ko'=>'콘텐츠를 찾을 수 없습니다'],
        '没找到这个页面' => ['en'=>'Page not found','ja'=>'ページが見つかりません','ko'=>'페이지를 찾을 수 없습니다'],
        '服务器出错' => ['en'=>'Something went wrong on the server','ja'=>'サーバーでエラーが発生しました','ko'=>'서버에 문제가 발생했습니다'],
        '服务器开小差了' => ['en'=>'Something went wrong on the server','ja'=>'サーバーでエラーが発生しました','ko'=>'서버에 문제가 발생했습니다'],
        '稍后刷新试试' => ['en'=>'Try refreshing in a moment','ja'=>'後で再読み込みしてください','ko'=>'잠시 후 새로고침하세요'],
        '上传照片后会以网格形式展示。' => ['en'=>'Photos appear here as a grid once uploaded.','ja'=>'写真をアップロードするとグリッドで表示されます。','ko'=>'사진을 업로드하면 격자로 표시됩니다.'],
        '上传文件后这里会出现下载按钮。' => ['en'=>'Download buttons appear here after files are uploaded.','ja'=>'ファイルをアップロードするとダウンロードボタンが表示されます。','ko'=>'파일을 업로드하면 다운로드 버튼이 표시됩니다.'],
        '发布作品、笔记、图库或下载时会自动生成一条动态。' => ['en'=>'Publishing works, notes, gallery items or files creates an update automatically.','ja'=>'作品・ノート・ギャラリー・ファイルを公開すると自動で更新が作られます。','ko'=>'작품, 노트, 갤러리, 파일을 게시하면 자동으로 소식이 생성됩니다.'],
        '发布后会在首页「作品」里按日期排列。' => ['en'=>'It will appear under Works on the home page, sorted by date.','ja'=>'公開後はホームの「作品」に日付順で並びます。','ko'=>'게시 후 홈의 \'작품\'에 날짜순으로 표시됩니다.'],
        '后台发布第一条作品后会显示在这里' => ['en'=>'Your first published work will appear here.','ja'=>'最初の作品を公開するとここに表示されます。','ko'=>'첫 작품을 게시하면 여기에 표시됩니다.'],
        '写下的第一段文字会出现在这里。' => ['en'=>'Your first note will appear here.','ja'=>'最初のノートがここに表示されます。','ko'=>'첫 노트가 여기에 표시됩니다.'],
        '互相加个链接吧。' => ['en'=>'Let\'s link to each other.','ja'=>'相互リンクしましょう。','ko'=>'서로 링크해요.'],
        '欢迎发表留言。' => ['en'=>'Leave a message.','ja'=>'メッセージをどうぞ。','ko'=>'메시지를 남겨 주세요.'],
        '文件暂未上传' => ['en'=>'File not uploaded yet.','ja'=>'ファイルはまだアップロードされていません。','ko'=>'파일이 아직 업로드되지 않았습니다.'],
        '链接暂未设置' => ['en'=>'Link not set yet.','ja'=>'リンクはまだ設定されていません。','ko'=>'링크가 아직 설정되지 않았습니다.'],
        '联系本站' => ['en'=>'Contact','ja'=>'お問い合わせ','ko'=>'문의'],
        '联系站长' => ['en'=>'Contact the owner','ja'=>'管理者に連絡','ko'=>'운영자에게 연락'],
        '本站使用匿名统计，不用于广告。' => ['en'=>'This site uses anonymous analytics, never for ads.','ja'=>'当サイトは匿名統計を使用し、広告には使いません。','ko'=>'이 사이트는 익명 통계를 사용하며 광고에는 사용하지 않습니다.'],
        '了解详情' => ['en'=>'Learn more','ja'=>'詳細を見る','ko'=>'자세히 보기'],
        '主题偏好（浅色/深色）' => ['en'=>'Theme preference (light / dark)','ja'=>'テーマ設定（ライト／ダーク）','ko'=>'테마 설정(라이트/다크)'],
        '自选主色（留空则跟随站点）' => ['en'=>'Appearance: your accent color (empty = follow the site)','ja'=>'表示：選択したアクセントカラー（空＝サイトに従う）','ko'=>'모양: 선택한 강조 색(비우면 사이트 따름)'],
        '字重、字号、行距' => ['en'=>'Appearance: weight, size, line height','ja'=>'表示：太さ・文字サイズ・行間','ko'=>'모양: 굵기, 크기, 줄 간격'],
        '外观设置：配色 / 字号 / 粗细 / 行距' => ['en'=>'Appearance: color / size / weight / line height','ja'=>'表示設定：配色／文字サイズ／太さ／行間','ko'=>'모양 설정: 색상/크기/굵기/줄 간격'],
        '匿名统计 ID（随机生成，不对应个人身份）' => ['en'=>'Anonymous ID (random, cannot identify you)','ja'=>'匿名ID（ランダム生成・個人特定不可）','ko'=>'익명 ID(무작위 생성, 개인 식별 불가)'],
        '是否确认过隐私说明' => ['en'=>'Privacy notice acknowledged','ja'=>'プライバシー確認済み','ko'=>'개인정보 안내 확인 여부'],
        '位置' => ['en'=>'Location','ja'=>'位置','ko'=>'위치'],
        '作用' => ['en'=>'Purpose','ja'=>'用途','ko'=>'용도'],
        '保留' => ['en'=>'Kept for','ja'=>'保存期間','ko'=>'보관'],
        '时间' => ['en'=>'Time','ja'=>'時刻','ko'=>'시간'],
        '网址' => ['en'=>'URL','ja'=>'URL','ko'=>'URL'],
        '联系邮箱' => ['en'=>'Contact email','ja'=>'連絡先メール','ko'=>'연락 이메일'],
        '新的友链申请' => ['en'=>'New link request','ja'=>'新しいリンク申請','ko'=>'새 링크 신청'],
        '收到一条新的友链申请，请在后台审核。' => ['en'=>'A new link request has been received. Please review it in the admin.','ja'=>'新しいリンク申請を受け付けました。管理画面で確認してください。','ko'=>'새 링크 신청을 받았습니다. 관리자에서 확인해 주세요.'],
        '已经在这里的朋友' => ['en'=>'Friends already here','ja'=>'すでに参加しているサイト','ko'=>'이미 등록된 친구'],
        '例如：某某的博客' => ['en'=>'e.g. Someone\'s blog','ja'=>'例：〇〇のブログ','ko'=>'예: 누군가의 블로그'],
        '例如：写前端和摄影' => ['en'=>'e.g. frontend and photography','ja'=>'例：フロントエンドと写真','ko'=>'예: 프론트엔드와 사진'],
        '项目' => ['en'=>'Project','ja'=>'プロジェクト','ko'=>'프로젝트'],
        '随笔' => ['en'=>'Essay','ja'=>'エッセイ','ko'=>'에세이'],
        '相册' => ['en'=>'Album','ja'=>'アルバム','ko'=>'앨범'],
        '照片' => ['en'=>'Photo','ja'=>'写真','ko'=>'사진'],
        '图片' => ['en'=>'Image','ja'=>'画像','ko'=>'이미지'],
        '文章' => ['en'=>'Article','ja'=>'記事','ko'=>'글'],
        '更新动态' => ['en'=>'Updates','ja'=>'更新情報','ko'=>'소식'],
        '声明' => ['en'=>'Statement','ja'=>'声明','ko'=>'성명'],
        '应用' => ['en'=>'App','ja'=>'アプリ','ko'=>'앱'],
        '安装包' => ['en'=>'Package','ja'=>'パッケージ','ko'=>'설치 파일'],
        '链接' => ['en'=>'Link','ja'=>'リンク','ko'=>'링크'],
        '话题' => ['en'=>'Topic','ja'=>'トピック','ko'=>'주제'],

        // ===== v2.8.5 补充：前台细节文案 =====
        '独立页' => ['en'=>'Standalone page','ja'=>'単独ページ','ko'=>'독립 페이지'],
        'App 下载' => ['en'=>'App download','ja'=>'アプリ','ko'=>'앱 다운로드'],
        '访问项目' => ['en'=>'Visit project','ja'=>'プロジェクトを見る','ko'=>'프로젝트 방문'],
        '下载文件' => ['en'=>'Download file','ja'=>'ファイルをダウンロード','ko'=>'파일 다운로드'],
        '这条内容还没有正文。' => ['en'=>'This entry has no content yet.','ja'=>'この記事にはまだ本文がありません。','ko'=>'아직 본문이 없습니다.'],
        '回主站' => ['en'=>'Back to site','ja'=>'サイトへ戻る','ko'=>'사이트로 돌아가기'],
        '首页' => ['en'=>'Home','ja'=>'ホーム','ko'=>'홈'],
        '联系方式' => ['en'=>'Contact','ja'=>'連絡先','ko'=>'연락처'],
        '手机' => ['en'=>'Phone','ja'=>'携帯','ko'=>'휴대폰'],
        '地址' => ['en'=>'Address','ja'=>'住所','ko'=>'주소'],
        '审核通过后显示在这里' => ['en'=>'It will appear here after approval.','ja'=>'承認後にここに表示されます。','ko'=>'승인 후 여기에 표시됩니다.'],
        '网站访问' => ['en'=>'Site visit','ja'=>'サイト訪問','ko'=>'사이트 방문'],
        '内容更新响应无效' => ['en'=>'Invalid update response','ja'=>'更新情報の応答が不正です','ko'=>'업데이트 응답이 올바르지 않습니다'],
        '内容更新检查失败' => ['en'=>'Update check failed','ja'=>'更新確認に失敗しました','ko'=>'업데이트 확인 실패'],
        '开始下载' => ['en'=>'Starting download','ja'=>'ダウンロードを開始','ko'=>'다운로드 시작'],
        '作者' => ['en'=>'Author','ja'=>'作者','ko'=>'작성자'],
        '网页字体' => ['en'=>'Web font','ja'=>'Webフォント','ko'=>'웹 폰트'],
        '歌词' => ['en'=>'Lyrics','ja'=>'歌詞','ko'=>'가사'],
        '音量' => ['en'=>'Volume','ja'=>'音量','ko'=>'볼륨'],
        '播放进度' => ['en'=>'Progress','ja'=>'再生位置','ko'=>'재생 위치'],
        '加载中' => ['en'=>'Loading','ja'=>'読み込み中','ko'=>'불러오는 중'],
        '全部' => ['en'=>'All','ja'=>'すべて','ko'=>'전체'],
        '清空' => ['en'=>'Clear','ja'=>'クリア','ko'=>'지우기'],
        '复制' => ['en'=>'Copy','ja'=>'コピー','ko'=>'복사'],
        '已复制' => ['en'=>'Copied','ja'=>'コピーしました','ko'=>'복사됨'],
        '查看更多回复' => ['en'=>'More replies','ja'=>'返信をもっと見る','ko'=>'답글 더 보기'],
        '没有更多了' => ['en'=>'No more items','ja'=>'これ以上ありません','ko'=>'더 이상 없습니다'],
        '上一页' => ['en'=>'Previous','ja'=>'前へ','ko'=>'이전'],
        '下一页' => ['en'=>'Next','ja'=>'次へ','ko'=>'다음'],
        '已发布' => ['en'=>'Published','ja'=>'公開済み','ko'=>'게시됨'],
        '待发布' => ['en'=>'Scheduled','ja'=>'公開予定','ko'=>'예약됨'],
        '下载次数' => ['en'=>'Downloads','ja'=>'ダウンロード数','ko'=>'다운로드 수'],
        '浏览次数' => ['en'=>'Views','ja'=>'閲覧数','ko'=>'조회수'],
        '当前还有' => ['en'=>'Online','ja'=>'現在','ko'=>'현재'],
        '人在浏览 · 累计浏览' => ['en'=>'viewing · total','ja'=>'人が閲覧中 · 累計','ko'=>'명 접속 중 · 누적'],
        '次' => ['en'=>'views','ja'=>'回','ko'=>'회'],
        '在线 {0} 人 · 累计浏览 {1} 次' => ['en'=>'{0} online · {1} total views','ja'=>'オンライン{0}人 · 累計{1}回','ko'=>'접속 중 {0}명 · 누적 {1}회'],
        '还有 {0} 条' => ['en'=>'{0} more','ja'=>'残り{0}件','ko'=>'{0}개 더'],
        '查看更多（还有 {0} 条）' => ['en'=>'Load more ({0})','ja'=>'もっと見る（残り{0}件）','ko'=>'더 보기 ({0})'],
        '查看更多回复（还有 {0} 条）' => ['en'=>'More replies ({0})','ja'=>'返信をもっと見る（残り{0}件）','ko'=>'답글 더 보기 ({0})'],
        '生日倒计时 / {0} 天' => ['en'=>'Birthday in {0} days','ja'=>'誕生日まで {0} 日','ko'=>'생일까지 {0}일'],
        '{0} 年 · {1} 次访问' => ['en'=>'{1} visits in {0}','ja'=>'{0}年 · {1}回のアクセス','ko'=>'{0}년 · {1}회 방문'],
        '版本 {0}' => ['en'=>'Version {0}','ja'=>'バージョン {0}','ko'=>'버전 {0}'],
        '共 {0} 条' => ['en'=>'{0} total','ja'=>'全{0}件','ko'=>'총 {0}개'],
        '第 {0} 页 / 共 {1} 页' => ['en'=>'Page {0} of {1}','ja'=>'{0} / {1} ページ','ko'=>'{0} / {1} 페이지'],

        // 整合收尾新文案（空状态/确认框/收藏退出）+ 抽查补漏
        '还没有自我介绍' => ['en'=>'No introduction yet','ja'=>'自己紹介はまだありません','ko'=>'아직 자기소개가 없습니다'],
        '简介和技能添加后会显示在这里。' => ['en'=>'Bio and skills will appear here once added.','ja'=>'紹介とスキルを追加するとここに表示されます。','ko'=>'소개와 스킬을 추가하면 여기에 표시됩니다.'],
        '预览提示：有 {0} 条草稿/定时内容未发布，访客暂时看不到。' => ['en'=>'Preview: {0} draft/scheduled item(s) are unpublished and not visible to visitors.','ja'=>'プレビュー：下書き／予約投稿{0}件は未公開で、訪問者には表示されません。','ko'=>'미리보기: 임시저장/예약 콘텐츠 {0}개가 게시되지 않아 방문자에게 보이지 않습니다.'],
        '预览提示：另有 {0} 条草稿/定时内容未发布。' => ['en'=>'Preview: {0} more draft/scheduled item(s) are unpublished.','ja'=>'プレビュー：ほかに下書き／予約投稿{0}件が未公開です。','ko'=>'미리보기: 임시저장/예약 콘텐츠 {0}개가 더 게시되지 않았습니다.'],
        '确定退出登录吗？' => ['en'=>'Log out now?','ja'=>'ログアウトしますか？','ko'=>'로그아웃할까요?'],
        '有未保存的修改，确定退出登录吗？' => ['en'=>'You have unsaved changes. Log out anyway?','ja'=>'未保存の変更があります。ログアウトしますか？','ko'=>'저장하지 않은 변경이 있습니다. 로그아웃할까요?'],
        '确定退出' => ['en'=>'Log out','ja'=>'ログアウトする','ko'=>'로그아웃'],
        '修改已自动保存为本机草稿，重新登录后可恢复。' => ['en'=>'Changes were auto-saved as a local draft and can be restored after signing in again.','ja'=>'変更はこの端末の下書きに自動保存され、再ログイン後に復元できます。','ko'=>'변경 사항이 이 기기의 임시저장으로 자동 저장되어 다시 로그인한 뒤 복원할 수 있습니다.'],
        '已取消收藏：' => ['en'=>'Removed from favorites: ','ja'=>'お気に入りから外しました：','ko'=>'즐겨찾기에서 제거했습니다: '],
        '取消收藏' => ['en'=>'Remove favorite','ja'=>'お気に入りを外す','ko'=>'즐겨찾기 해제'],
        '在搜索结果旁点 ☆ 收藏；点每条右边的 × 取消收藏。' => ['en'=>'Tap ☆ next to a search result to favorite it; tap × on the right of an item to remove it.','ja'=>'検索結果の横の☆でお気に入り登録、各項目右側の×で解除できます。','ko'=>'검색 결과 옆 ☆를 눌러 즐겨찾기에 추가하고, 항목 오른쪽 ×를 눌러 해제하세요.'],
        '确定拒绝' => ['en'=>'Reject','ja'=>'却下する','ko'=>'거부'],
        '确定彻底删除' => ['en'=>'Delete permanently','ja'=>'完全に削除する','ko'=>'영구 삭제'],
        '确定清空' => ['en'=>'Clear all','ja'=>'すべて消去する','ko'=>'모두 비우기'],
        '确定移入回收站' => ['en'=>'Move to trash','ja'=>'ゴミ箱へ移動する','ko'=>'휴지통으로 이동'],
        '确定清理' => ['en'=>'Clean up','ja'=>'クリーンアップする','ko'=>'정리'],
        '确定回滚' => ['en'=>'Roll back','ja'=>'ロールバックする','ko'=>'롤백'],
        '确定还原' => ['en'=>'Restore','ja'=>'復元する','ko'=>'복원'],
        '确定隐藏' => ['en'=>'Hide','ja'=>'非表示にする','ko'=>'숨기기'],
        '确定删除' => ['en'=>'Delete','ja'=>'削除する','ko'=>'삭제'],
        '确定移除' => ['en'=>'Remove','ja'=>'取り除く','ko'=>'제거'],
        '确定恢复' => ['en'=>'Restore','ja'=>'復元する','ko'=>'복원'],
        '确定撤销' => ['en'=>'Undo','ja'=>'取り消す','ko'=>'실행 취소'],
        '确定修改' => ['en'=>'Apply change','ja'=>'変更する','ko'=>'수정'],
        '确定生成' => ['en'=>'Generate','ja'=>'生成する','ko'=>'생성'],
        '确定应用' => ['en'=>'Apply','ja'=>'適用する','ko'=>'적용'],
        '确定继续' => ['en'=>'Continue','ja'=>'続行する','ko'=>'계속'],
        '确定备份' => ['en'=>'Back up','ja'=>'バックアップする','ko'=>'백업'],
        '添加语言' => ['en'=>'Add language','ja'=>'言語を追加','ko'=>'언어 추가'],
        '添加自定义词条' => ['en'=>'Add custom entry','ja'=>'カスタム項目を追加','ko'=>'사용자 지정 항목 추가'],
        '恢复这份备份' => ['en'=>'Restore this backup','ja'=>'このバックアップを復元','ko'=>'이 백업 복원'],
        '保存排序' => ['en'=>'Save order','ja'=>'並び順を保存','ko'=>'정렬 저장'],
        '站长还没往这里放作品，过段时间再来看看。' => ['en'=>'The owner has not added any works here yet. Check back later.','ja'=>'まだ作品が登録されていません。また後で見に来てください。','ko'=>'아직 작품이 없습니다. 나중에 다시 확인해 보세요.'],
        '这里暂时没有文字，之后会有新的记录。' => ['en'=>'No writing here yet — new notes will appear here.','ja'=>'まだ文章がありません。新しい記録がここに表示されます。','ko'=>'아직 글이 없습니다. 새 기록이 여기에 표시됩니다.'],
        '暂时没有照片，有了会展示在这里。' => ['en'=>'No photos yet — they will be shown here once added.','ja'=>'まだ写真がありません。追加されるとここに表示されます。','ko'=>'아직 사진이 없습니다. 추가되면 여기에 표시됩니다.'],
        '最近没什么新动静，有更新会出现在这里。' => ['en'=>'Nothing new lately — updates will appear here.','ja'=>'最近の更新はありません。新しい動きがあればここに表示されます。','ko'=>'최근 소식이 없습니다. 업데이트가 있으면 여기에 표시됩니다.'],
        '暂时没有互加的站点。' => ['en'=>'No linked sites yet.','ja'=>'相互リンクのサイトはまだありません。','ko'=>'아직 서로 링크한 사이트가 없습니다.'],
        '暂时没有提供下载的资源。' => ['en'=>'No downloadable resources yet.','ja'=>'ダウンロードできるものはまだありません。','ko'=>'아직 다운로드할 자료가 없습니다.'],
        'App 还没发布' => ['en'=>'App not released yet','ja'=>'アプリはまだ公開されていません','ko'=>'앱이 아직 출시되지 않았습니다'],
        '应用介绍和下载入口之后会出现在这里。' => ['en'=>'The app intro and download link will appear here later.','ja'=>'アプリ紹介とダウンロード入口は後でここに表示されます。','ko'=>'앱 소개와 다운로드 링크가 나중에 여기에 표시됩니다.'],
        '站点说明之后会补充在这里。' => ['en'=>'Site information will be added here later.','ja'=>'サイトの説明は後でここに追加されます。','ko'=>'사이트 설명이 나중에 여기에 추가됩니다.'],
        '还没有介绍' => ['en'=>'No introduction yet','ja'=>'紹介はまだありません','ko'=>'아직 소개가 없습니다'],
        '站长还没写自我介绍，先看看其它板块吧。' => ['en'=>'The owner has not written an introduction yet — take a look at the other sections first.','ja'=>'自己紹介はまだ書かれていません。ほかのセクションをご覧ください。','ko'=>'아직 자기소개가 없습니다. 다른 섹션을 먼저 둘러보세요.'],
        '今年还没有记录' => ['en'=>'No records this year yet','ja'=>'今年の記録はまだありません','ko'=>'올해 기록이 아직 없습니다'],
        '发了内容之后，这里会自动统计这一年。' => ['en'=>'Once something is posted, this year will be tallied here automatically.','ja'=>'投稿すると、今年の分がここに自動集計されます。','ko'=>'콘텐츠를 게시하면 올해 기록이 여기에 자동 집계됩니다.'],
        '换个关键词试试，比如「作品」「笔记」里的标题；也可以清空关键词看全部。' => ['en'=>'Try another keyword, like a title from Works or Notes — or clear the keyword to see everything.','ja'=>'「作品」や「ノート」のタイトルなど、別のキーワードを試すか、キーワードを消してすべて表示してください。','ko'=>'「작품」이나 「노트」의 제목 같은 다른 검색어를 시도하거나, 검색어를 지워 전체를 보세요.'],
        '确定切换' => ['en'=>'Switch anyway','ja'=>'切り替える','ko'=>'전환'],
        '确定升级' => ['en'=>'Upgrade now','ja'=>'アップグレードする','ko'=>'업그레이드'],
        '清空示例' => ['en'=>'Clear samples','ja'=>'サンプルを消去','ko'=>'샘플 비우기'],
        '应用主题包' => ['en'=>'Apply theme pack','ja'=>'テーマパックを適用','ko'=>'테마 팩 적용'],
        '确认操作？' => ['en'=>'Confirm action?','ja'=>'操作を確認しますか？','ko'=>'작업을 확인할까요?'],
        '有未保存的修改，确定切换吗？' => ['en'=>'You have unsaved changes. Switch anyway?','ja'=>'未保存の変更があります。切り替えますか？','ko'=>'저장하지 않은 변경이 있습니다. 전환할까요?'],
        '图片上传中…' => ['en'=>'Uploading image…','ja'=>'画像をアップロード中…','ko'=>'이미지 업로드 중…'],
        '图片已上传' => ['en'=>'Image uploaded','ja'=>'画像をアップロードしました','ko'=>'이미지 업로드 완료'],
        '复制失败，路径是：' => ['en'=>'Copy failed. Path: ','ja'=>'コピーに失敗しました。パス：','ko'=>'복사 실패. 경로: '],
        '已复制图片路径：' => ['en'=>'Image path copied: ','ja'=>'画像パスをコピーしました：','ko'=>'이미지 경로를 복사했습니다: '],
        '已选图片：' => ['en'=>'Image selected: ','ja'=>'画像を選択しました：','ko'=>'이미지를 선택했습니다: '],
        '暂无互动数据' => ['en'=>'No interaction data yet','ja'=>'インタラクションデータはまだありません','ko'=>'아직 상호작용 데이터가 없습니다'],
        '访客产生操作后会显示在这里。' => ['en'=>'It will appear here once visitors interact with the site.','ja'=>'訪問者の操作があるとここに表示されます。','ko'=>'방문자 상호작용이 생기면 여기에 표시됩니다.'],
        '还没有访问记录' => ['en'=>'No visits recorded yet','ja'=>'アクセス記録はまだありません','ko'=>'아직 방문 기록이 없습니다'],
        '还没有足够的数据' => ['en'=>'Not enough data yet','ja'=>'データがまだ十分にありません','ko'=>'아직 데이터가 충분하지 않습니다'],
        '回收站是空的' => ['en'=>'Trash is empty','ja'=>'ゴミ箱は空です','ko'=>'휴지통이 비어 있습니다'],
        '显示 {0} / {1} 个' => ['en'=>'Showing {0} / {1}','ja'=>'{0} / {1} 件を表示','ko'=>'{0} / {1}개 표시'],
        '媒体库还是空的' => ['en'=>'Media library is empty','ja'=>'メディアライブラリは空です','ko'=>'미디어 보관함이 비어 있습니다'],
        '还没有人订阅' => ['en'=>'No subscribers yet','ja'=>'購読者はまだいません','ko'=>'아직 구독자가 없습니다'],
        '还没有备份' => ['en'=>'No backups yet','ja'=>'バックアップはまだありません','ko'=>'아직 백업이 없습니다'],
        '还没有曲目' => ['en'=>'No tracks yet','ja'=>'曲はまだありません','ko'=>'아직 곡이 없습니다'],
        '还没有登录记录' => ['en'=>'No sign-in records yet','ja'=>'ログイン記録はまだありません','ko'=>'아직 로그인 기록이 없습니다'],
        '没有待审核的申请' => ['en'=>'No applications awaiting review','ja'=>'審査待ちの申請はありません','ko'=>'검토 대기 중인 신청이 없습니다'],
        '清除搜索' => ['en'=>'Clear search','ja'=>'検索をクリア','ko'=>'검색 지우기'],
        '清除筛选' => ['en'=>'Clear filters','ja'=>'フィルタをクリア','ko'=>'필터 지우기'],
        '没有未翻译的词条，这一页已经翻完了。' => ['en'=>'No untranslated entries — this page is fully translated.','ja'=>'未翻訳の項目はありません。このページは翻訳済みです。','ko'=>'번역되지 않은 항목이 없습니다. 이 페이지는 모두 번역되었습니다.'],
        '没有找到和「{0}」匹配的词条。换个关键词试试（原文或译文都能搜），或' => ['en'=>'No entries match “{0}”. Try another keyword (original or translation), or ','ja'=>'「{0}」に一致する項目はありません。別のキーワード（原文・訳文どちらも可）を試すか、','ko'=>'「{0}」와 일치하는 항목이 없습니다. 다른 검색어(원문·번역 모두 가능)를 시도하거나 '],
        '看全部词条。' => ['en'=>'view all entries.','ja'=>'すべての項目を表示してください。','ko'=>'전체 항목을 보세요.'],
        '淡出' => ['en'=>'Fade out','ja'=>'フェードアウト','ko'=>'페이드 아웃'],
        '呼吸头像' => ['en'=>'Breathing avatar','ja'=>'呼吸するアバター','ko'=>'호흡하는 아바타'],
        '进度条' => ['en'=>'Progress bar','ja'=>'プログレスバー','ko'=>'진행 막대'],
        '骨架屏' => ['en'=>'Skeleton screen','ja'=>'スケルトン画面','ko'=>'스켈레톤 화면'],
        '转圈' => ['en'=>'Spinner','ja'=>'スピナー','ko'=>'스피너'],
        '滚动显现' => ['en'=>'Reveal on scroll','ja'=>'スクロールで表示','ko'=>'스크롤 시 표시'],
        '按钮反馈' => ['en'=>'Button feedback','ja'=>'ボタンのフィードバック','ko'=>'버튼 피드백'],
        '图片淡入' => ['en'=>'Image fade-in','ja'=>'画像のフェードイン','ko'=>'이미지 페이드 인'],
        '明暗切换' => ['en'=>'Light/dark toggle','ja'=>'ライト／ダーク切替','ko'=>'라이트/다크 전환'],
        '背景切换' => ['en'=>'Background switch','ja'=>'背景切替','ko'=>'배경 전환'],
        '加载动画' => ['en'=>'Loading animation','ja'=>'読み込みアニメーション','ko'=>'로딩 애니메이션'],
        '透明度' => ['en'=>'Opacity','ja'=>'不透明度','ko'=>'불투명도'],
        '已保存' => ['en'=>'Saved','ja'=>'保存しました','ko'=>'저장했습니다'],
        '保存失败，已恢复原设置' => ['en'=>'Save failed. The previous setting was restored.','ja'=>'保存に失敗しました。元の設定に戻しました。','ko'=>'저장에 실패했습니다. 이전 설정으로 복원했습니다.'],
        '页面已过期，请刷新页面后重试' => ['en'=>'This page has expired. Refresh and try again.','ja'=>'ページの有効期限が切れました。再読み込みして再試行してください。','ko'=>'페이지가 만료되었습니다. 새로고침 후 다시 시도하세요.'],
        '开关切换后自动保存。' => ['en'=>'Switches save automatically when changed.','ja'=>'スイッチは切り替えると自動保存されます。','ko'=>'스위치는 변경하면 자동 저장됩니다.'],
        '切换后自动保存，全站生效。访客可在前台外观面板自选，或关闭动画。系统开启「减少动态效果」时自动停用。' => ['en'=>'Changes save automatically and apply site-wide. Visitors can choose their own in the appearance panel or turn animation off. System reduced-motion settings take precedence.','ja'=>'切り替えると自動保存され、サイト全体に反映されます。訪問者は外観パネルで個別に選ぶか、アニメーションをオフにできます。システムの「視差効果を減らす」が優先されます。','ko'=>'변경하면 자동 저장되어 전체 사이트에 적용됩니다. 방문자는 모양 패널에서 직접 선택하거나 애니메이션을 끌 수 있습니다. 시스템의 동작 줄이기 설정이 우선합니다.'],
        '预览为真实站点页面。本页仅修改外观与板块开关，不改动内容；开关与选项切换后自动保存，背景图链接、更换间隔、地图设置与板块标题填写后点击「保存装修」。' => ['en'=>'The preview is the live site. This page only changes appearance and section visibility, not content. Switches and options save automatically; click Save Studio after editing the background URL, rotation interval, map settings, or section titles.','ja'=>'プレビューは実際のサイトです。このページでは外観とセクション表示のみを変更し、内容は変更しません。スイッチとオプションは自動保存されます。背景URL、切替間隔、地図設定、セクション名は「保存」を押してください。','ko'=>'미리보기는 실제 사이트입니다. 이 페이지는 모양과 섹션 표시만 바꾸며 콘텐츠는 바꾸지 않습니다. 스위치와 옵션은 자동 저장됩니다. 배경 링크, 교체 간격, 지도 설정, 섹션 제목은 저장 버튼을 눌러 주세요.'],
        '请先填写并保存背景图链接，再开启自动更换。' => ['en'=>'Enter and save a background image URL before enabling auto-rotation.','ja'=>'自動切替を有効にする前に、背景画像URLを入力して保存してください。','ko'=>'자동 교체를 켜기 전에 배경 이미지 링크를 입력하고 저장하세요.'],
        '请先填写并保存接收备份的邮箱，再开启自动备份。' => ['en'=>'Enter and save the backup recipient email before enabling automatic backup.','ja'=>'自動バックアップを有効にする前に、受信メールアドレスを入力して保存してください。','ko'=>'자동 백업을 켜기 전에 백업 수신 이메일을 입력하고 저장하세요.'],
        '开启后在首页友链区下方显示友链站点最新文章（RSS，缓存 6 小时）。开关切换后自动保存。' => ['en'=>'When on, the latest posts from linked sites appear below the links section (RSS, cached for 6 hours). The switch saves automatically.','ja'=>'オンにすると、リンク集の下にリンク先の最新記事が表示されます（RSS、6時間キャッシュ）。スイッチは自動保存されます。','ko'=>'켜면 링크 섹션 아래에 링크 사이트의 최신 글이 표시됩니다(RSS, 6시간 캐시). 스위치는 자동 저장됩니다.'],
        '切换后自动保存。置顶最前，其次精选；手动模式可用上下按钮调整。' => ['en'=>'Saves automatically when changed. Pinned items come first, then featured; use the arrow buttons in manual mode.','ja'=>'切り替えると自動保存されます。固定が先、次におすすめ。手動モードでは矢印ボタンで調整できます。','ko'=>'변경하면 자동 저장됩니다. 고정 항목이 먼저, 그다음 추천 항목이 옵니다. 수동 모드에서는 화살표 버튼으로 조정하세요.'],
    ];
}

/** 内置词典 = 核心词条 + 独立页长文案 */
function i18n_builtin_dict(): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    require_once __DIR__ . '/i18n-pack.php';
    return $cache = array_merge(i18n_core_dict(), i18n_extra_dict());
}

/** 合并后的词典：内置 + 后台维护的覆盖 / 自定义词条 */
function i18n_dict(): array {
    $dict = i18n_builtin_dict();
    foreach ((array)i18n_store()['dict'] as $zh => $trans) {
        if (!is_string($zh) || $zh === '' || !is_array($trans)) continue;
        if (!isset($dict[$zh]) || !is_array($dict[$zh])) $dict[$zh] = [];
        foreach ($trans as $code => $text) {
            if (!is_string($text)) continue;
            $text = trim($text);
            if ($text === '') continue;
            $dict[$zh][$code] = $text;
        }
    }
    return $dict;
}

/**
 * 带数字的句子模板：{0} {1} 是占位符。
 * 译文同样来自词典 —— 所以新增一种语言时，这些句子也会跟着切，不用改 JS。
 */
function i18n_patterns(): array {
    return [
        ['re' => '^在线\\s*(\\d+)\\s*人\\s*[·•]\\s*累计浏览\\s*(\\d+)\\s*次$', 'tpl' => '在线 {0} 人 · 累计浏览 {1} 次'],
        ['re' => '^还有\\s*(\\d+)\\s*条$', 'tpl' => '还有 {0} 条'],
        ['re' => '^查看更多（还有\\s*(\\d+)\\s*条）$', 'tpl' => '查看更多（还有 {0} 条）'],
        ['re' => '^查看更多回复（还有\\s*(\\d+)\\s*条）$', 'tpl' => '查看更多回复（还有 {0} 条）'],
        ['re' => '^生日倒计时\\s*[/／]\\s*(\\d+)\\s*天$', 'tpl' => '生日倒计时 / {0} 天'],
        ['re' => '^(\\d{4})\\s*年\\s*[·•]\\s*(\\d+)\\s*次访问$', 'tpl' => '{0} 年 · {1} 次访问'],
        ['re' => '^版本\\s*([0-9][\\w.\\-]*)$', 'tpl' => '版本 {0}'],
        ['re' => '^共\\s*(\\d+)\\s*条$', 'tpl' => '共 {0} 条'],
        ['re' => '^第\\s*(\\d+)\\s*页\\s*/\\s*共\\s*(\\d+)\\s*页$', 'tpl' => '第 {0} 页 / 共 {1} 页'],
        ['re' => '^当前站点版本\\s*(.+)$', 'tpl' => '当前站点版本 {0}'],
        ['re' => '^(\\d+)\\s*天$', 'tpl' => '{0} 天'],
        ['re' => '^(\\d{1,2})月$', 'tpl' => '{0}月'],
        ['re' => '^约\\s*(\\d+)\\s*字\\s*[·•]\\s*读完约\\s*(\\d+)\\s*分钟$', 'tpl' => '约 {0} 字 · 读完约 {1} 分钟'],
        ['re' => '^没有找到「(.+)」$', 'tpl' => '没有找到「{0}」'],
        ['re' => '^Copyright ©\\s*(\\d{4})\\s*(.+?)\\.\\s*保留所有权利。$', 'tpl' => 'Copyright © {0} {1}. 保留所有权利。'],
        ['re' => '^(\\d{2}-\\d{2})\\s*周([日一二三四五六])\\s*[·•]\\s*(\\d+)\\s*次$', 'tpl' => '{0} 周{1} · {2} 次'],
        ['re' => '^(\\d{4}-\\d{2}-\\d{2})\\s*周([日一二三四五六])\\s*[·•]\\s*(\\d+)\\s*次访问$', 'tpl' => '{0} 周{1} · {2} 次访问'],
        ['re' => '^(\\d{4}-\\d{2}-\\d{2})\\s*[·•]\\s*(\\d+)\\s*次访问$', 'tpl' => '{0} · {1} 次访问'],
        ['re' => '^今年共\\s*(\\d+)\\s*条内容$', 'tpl' => '今年共 {0} 条内容'],
        ['re' => '^统计不含示例内容（共\\s*(\\d+)\\s*条）。$', 'tpl' => '统计不含示例内容（共 {0} 条）。'],
        ['re' => '^(\\d{4}-\\d{2}-\\d{2})\\s*[·•]\\s*还没到$', 'tpl' => '{0} · 还没到'],
        ['re' => '^(.+)\\s*的\\s*(\\d{4})$', 'tpl' => '{0} 的 {1}'],
        ['re' => '^今年访问共\\s*(\\d+)\\s*次；访问最多：\\s*(\\d{4}-\\d{2}-\\d{2})，共\\s*(\\d+)\\s*次。$', 'tpl' => '今年访问共 {0} 次；访问最多：{1}，共 {2} 次。'],
        ['re' => '^今年访问共\\s*(\\d+)\\s*次。$', 'tpl' => '今年访问共 {0} 次。'],
        ['re' => '^统计范围为\\s*(\\d{4})\\s*年内容；其他年份或未标注日期的共\\s*(\\d+)\\s*条，未计入。$', 'tpl' => '统计范围为 {0} 年内容；其他年份或未标注日期的共 {1} 条，未计入。'],
        ['re' => '^另有\\s*(\\d+)\\s*条未标注月份，未计入每月统计。$', 'tpl' => '另有 {0} 条未标注月份，未计入每月统计。'],
        ['re' => '^(笔记|作品|图库|动态)\\s*[·•]\\s*(\\d+)\\s*赞$', 'tpl' => '{0} · {1} 赞'],
        ['re' => '^预览提示：有\\s*(\\d+)\\s*条草稿/定时内容未发布，访客暂时看不到。$', 'tpl' => '预览提示：有 {0} 条草稿/定时内容未发布，访客暂时看不到。'],
        ['re' => '^预览提示：另有\\s*(\\d+)\\s*条草稿/定时内容未发布。$', 'tpl' => '预览提示：另有 {0} 条草稿/定时内容未发布。'],
        ['re' => '^一键清空\\s*(\\d+)\\s*条示例内容？它们会移入回收站，7\\s*天内可在「回收站」里恢复；你自己发的内容不会动。$', 'tpl' => '一键清空 {0} 条示例内容？它们会移入回收站，7 天内可在「回收站」里恢复；你自己发的内容不会动。'],
        ['re' => '^将删除\\s*uploads/\\s*内全部\\s*(\\d+)\\s*张未被引用的图片（(.+)），删除后无法恢复。旧目录补录的图不会删。继续？$', 'tpl' => '将删除 uploads/ 内全部 {0} 张未被引用的图片（{1}），删除后无法恢复。旧目录补录的图不会删。继续？'],
        ['re' => '^将删除\\s*uploads/\\s*内全部\\s*(\\d+)\\s*个未被引用的文件（(.+)），删除后无法恢复。旧目录补录的文件不会删。继续？$', 'tpl' => '将删除 uploads/ 内全部 {0} 个未被引用的文件（{1}），删除后无法恢复。旧目录补录的文件不会删。继续？'],
        ['re' => '^显示\\s*(\\d+)\\s*/\\s*(\\d+)\\s*个$', 'tpl' => '显示 {0} / {1} 个'],
        ['re' => '^没有找到和「(.+)」匹配的词条。换个关键词试试（原文或译文都能搜），或$', 'tpl' => '没有找到和「{0}」匹配的词条。换个关键词试试（原文或译文都能搜），或'],
        ['re' => '^邮箱已复制：(.+)$', 'tpl' => '邮箱已复制：{0}'],
        ['re' => '^联系邮箱：(.+)$', 'tpl' => '联系邮箱：{0}'],
    ];
}

/** 全部词条（内置 + 自定义），按加入顺序 */
function i18n_keys(): array {
    return array_keys(i18n_dict());
}

/** 某语言的覆盖率：总数 / 已翻译 / 百分比 */
function i18n_coverage(string $code): array {
    $dict = i18n_dict();
    $total = count($dict);
    $done = 0;
    foreach ($dict as $trans) {
        if (!empty($trans[$code])) $done++;
    }
    return [
        'total'   => $total,
        'done'    => $done,
        'missing' => max(0, $total - $done),
        'percent' => $total > 0 ? (int)round($done * 100 / $total) : 100,
    ];
}

/** 某语言缺译的词条（临时语言用,不参与覆盖率） */
function i18n_missing(string $code, int $limit = 0): array {
    $out = [];
    foreach (i18n_dict() as $zh => $trans) {
        if (empty($trans[$code])) $out[] = (string)$zh;
        if ($limit > 0 && count($out) >= $limit) break;
    }
    return $out;
}

/** 写一条译文；$text 空 = 删除该条覆盖（回落到内置或基准语言） */
function i18n_set_translation(string $zh, string $code, string $text): bool {
    $zh = trim($zh);
    if ($zh === '' || !i18n_lang_code_ok($code)) return false;
    $store = i18n_store();
    if (!isset($store['dict'][$zh]) || !is_array($store['dict'][$zh])) $store['dict'][$zh] = [];
    $text = trim($text);
    if ($text === '') unset($store['dict'][$zh][$code]);
    else $store['dict'][$zh][$code] = $text;
    if (empty($store['dict'][$zh])) unset($store['dict'][$zh]);
    return i18n_store_write($store);
}

/**
 * 新增语言。$copyFrom 里已有的译文会整份复制过来 —— 这样新语言一加上就是全覆盖，
 * 不会出现「切了跟没切一样」。之后再逐条改成自己的译文就行。
 */
function i18n_add_lang(string $code, string $label, string $html = '', string $copyFrom = 'en'): array {
    $code = trim($code);
    if (!i18n_lang_code_ok($code)) return ['ok' => false, 'msg' => '语言代码只能用 2-12 位字母（可带 - 或 _ 后缀），例如 fr、es、pt-BR。'];
    $langs = i18n_langs();
    if (isset($langs[$code])) return ['ok' => false, 'msg' => '语言 ' . $code . ' 已经存在了。'];
    $label = trim($label);
    if ($label === '') $label = $code;
    $html = trim($html);
    if ($html === '') $html = $code;
    $store = i18n_store();
    $store['langs'][$code] = [
        'label'   => $label,
        'html'    => $html,
        'name'    => $label,
        'enabled' => true,
        'base'    => $copyFrom !== '' ? $copyFrom : 'en',
    ];
    $copied = 0;
    if ($copyFrom !== '' && $copyFrom !== $code) {
        foreach (i18n_dict() as $zh => $trans) {
            if (!empty($trans[$copyFrom])) {
                if (!isset($store['dict'][$zh]) || !is_array($store['dict'][$zh])) $store['dict'][$zh] = [];
                $store['dict'][$zh][$code] = (string)$trans[$copyFrom];
                $copied++;
            }
        }
    }
    if (!i18n_store_write($store)) return ['ok' => false, 'msg' => '写入 data/i18n.json 失败，请确认 data/ 目录可写（sh fixperm.sh）。'];
    return ['ok' => true, 'msg' => '已添加 ' . $label . '，从 ' . ($copyFrom ?: '空') . ' 复制了 ' . $copied . ' 条译文，可以逐条改成自己的说法。', 'copied' => $copied];
}

/** 删除自建语言（内置 4 种不能删） */
function i18n_delete_lang(string $code): array {
    $langs = i18n_langs();
    if (!isset($langs[$code])) return ['ok' => false, 'msg' => '没有这个语言。'];
    if (!empty($langs[$code]['builtin'])) return ['ok' => false, 'msg' => '内置语言不能删除，可以停用。'];
    $store = i18n_store();
    unset($store['langs'][$code]);
    foreach ($store['dict'] as $zh => $trans) {
        if (isset($trans[$code])) unset($store['dict'][$zh][$code]);
        if (empty($store['dict'][$zh])) unset($store['dict'][$zh]);
    }
    if (!i18n_store_write($store)) return ['ok' => false, 'msg' => '写入 data/i18n.json 失败，请确认 data/ 目录可写。'];
    return ['ok' => true, 'msg' => '已删除语言 ' . $code . '。'];
}

/** 启用 / 停用语言（中文永远启用） */
function i18n_set_lang_enabled(string $code, bool $on): array {
    $langs = i18n_langs();
    if (!isset($langs[$code])) return ['ok' => false, 'msg' => '没有这个语言。'];
    if ($code === 'zh') return ['ok' => false, 'msg' => '中文是原文语言，不能停用。'];
    $store = i18n_store();
    if (!isset($store['langs'][$code]) || !is_array($store['langs'][$code])) $store['langs'][$code] = [];
    $store['langs'][$code]['enabled'] = $on;
    if (!i18n_store_write($store)) return ['ok' => false, 'msg' => '写入 data/i18n.json 失败，请确认 data/ 目录可写。'];
    return ['ok' => true, 'msg' => $on ? '已启用 ' . $code . '。' : '已停用 ' . $code . '，前台语言菜单里不再显示。'];
}

/** 自定义词条（不在内置词典里的原文） */
function i18n_custom_keys(): array {
    return array_values(array_unique((array)(i18n_store()['custom_keys'] ?? [])));
}

/** 批量写一个语言的多条译文（一次落盘） */
function i18n_bulk_set(string $code, array $map): array {
    if (!i18n_lang_code_ok($code)) return ['ok' => false, 'msg' => '语言代码不合法。'];
    $store = i18n_store();
    $n = 0;
    foreach ($map as $zh => $text) {
        $zh = trim((string)$zh);
        if ($zh === '') continue;
        if (!isset($store['dict'][$zh]) || !is_array($store['dict'][$zh])) $store['dict'][$zh] = [];
        $text = trim((string)$text);
        if ($text === '') {
            unset($store['dict'][$zh][$code]);
        } else {
            $store['dict'][$zh][$code] = $text;
            $n++;
        }
        if (empty($store['dict'][$zh])) unset($store['dict'][$zh]);
    }
    if (!i18n_store_write($store)) return ['ok' => false, 'msg' => '写入 data/i18n.json 失败，请确认 data/ 目录可写。'];
    return ['ok' => true, 'msg' => '已保存 ' . $n . ' 条译文。', 'count' => $n];
}

/** 新增一条自定义词条（可只填当前语言，其余语言自动回退） */
function i18n_add_key(string $zh, string $code, string $text): array {
    $zh = trim($zh);
    if ($zh === '') return ['ok' => false, 'msg' => '请填要翻译的原文。'];
    if (!i18n_lang_code_ok($code)) return ['ok' => false, 'msg' => '语言代码不合法。'];
    $store = i18n_store();
    $builtin = i18n_builtin_dict();
    if (!isset($store['dict'][$zh]) || !is_array($store['dict'][$zh])) $store['dict'][$zh] = [];
    if ($text !== '') $store['dict'][$zh][$code] = trim($text);
    if (!isset($builtin[$zh])) {
        $store['custom_keys'][] = $zh;
        $store['custom_keys'] = array_values(array_unique($store['custom_keys']));
    }
    if (!i18n_store_write($store)) return ['ok' => false, 'msg' => '写入 data/i18n.json 失败，请确认 data/ 目录可写。'];
    return ['ok' => true, 'msg' => '已添加词条「' . $zh . '」。'];
}

/** 删除词条：内置词条只清掉自己加的覆盖，自定义词条整条移除 */
function i18n_del_key(string $zh): array {
    $zh = trim($zh);
    $store = i18n_store();
    $builtin = i18n_builtin_dict();
    unset($store['dict'][$zh]);
    $store['custom_keys'] = array_values(array_filter((array)($store['custom_keys'] ?? []), function ($k) use ($zh) {
        return $k !== $zh;
    }));
    if (!i18n_store_write($store)) return ['ok' => false, 'msg' => '写入 data/i18n.json 失败，请确认 data/ 目录可写。'];
    return ['ok' => true, 'msg' => isset($builtin[$zh]) ? '已恢复「' . $zh . '」的默认译文。' : '已删除词条「' . $zh . '」。'];
}

/** 把某语言缺的译文从另一个语言补齐（只补空着的，不覆盖已填的） */
function i18n_fill_missing(string $code, string $from): array {
    if (!i18n_lang_code_ok($code) || !i18n_lang_code_ok($from) || $code === $from) return ['ok' => false, 'msg' => '参数不对。'];
    $store = i18n_store();
    $n = 0;
    foreach (i18n_dict() as $zh => $trans) {
        if (!empty($trans[$code]) || empty($trans[$from])) continue;
        if (!isset($store['dict'][$zh]) || !is_array($store['dict'][$zh])) $store['dict'][$zh] = [];
        $store['dict'][$zh][$code] = (string)$trans[$from];
        $n++;
    }
    if (!i18n_store_write($store)) return ['ok' => false, 'msg' => '写入 data/i18n.json 失败，请确认 data/ 目录可写。'];
    return ['ok' => true, 'msg' => '从 ' . $from . ' 补齐了 ' . $n . ' 条译文。'];
}

/** 导出语言包（只含自建语言与覆盖词条，体积小） */
function i18n_export(): array {
    return i18n_store();
}

/** 导入语言包：合并，不覆盖没提到的语言 */
function i18n_import(array $in): array {
    if (!isset($in['langs']) && !isset($in['dict'])) return ['ok' => false, 'msg' => '这个文件不像是语言包：缺少 langs 或 dict。'];
    // 导入上限：词条会注入每个前台页面，误导入超大包会拖慢全站
    $encoded = json_encode($in, JSON_UNESCAPED_UNICODE);
    if (is_string($encoded) && strlen($encoded) > 2 * 1024 * 1024) {
        return ['ok' => false, 'msg' => '语言包太大了（上限 2 MB），已拒绝导入。'];
    }
    if (is_array($in['langs'] ?? null) && count($in['langs']) > 20) {
        return ['ok' => false, 'msg' => '语言包里语言种类太多了（上限 20 种），已拒绝导入。'];
    }
    if (is_array($in['dict'] ?? null) && count($in['dict']) > 5000) {
        return ['ok' => false, 'msg' => '语言包词条太多了（上限 5000 条原文），已拒绝导入。'];
    }
    $store = i18n_store();
    $langCount = 0; $keyCount = 0;
    foreach ((array)($in['langs'] ?? []) as $code => $meta) {
        if (!i18n_lang_code_ok((string)$code) || !is_array($meta)) continue;
        $clean = [
            'label'   => mb_substr(trim((string)($meta['label'] ?? $code)) ?: (string)$code, 0, 40, 'UTF-8'),
            'html'    => mb_substr(trim((string)($meta['html'] ?? $code)) ?: (string)$code, 0, 20, 'UTF-8'),
            'name'    => mb_substr(trim((string)($meta['name'] ?? $meta['label'] ?? $code)) ?: (string)$code, 0, 40, 'UTF-8'),
            'enabled' => !isset($meta['enabled']) || (bool)$meta['enabled'],
            'base'    => trim((string)($meta['base'] ?? 'en')) ?: 'en',
        ];
        $store['langs'][$code] = $clean;
        $langCount++;
    }
    foreach ((array)($in['dict'] ?? []) as $zh => $trans) {
        if (!is_string($zh) || $zh === '' || !is_array($trans)) continue;
        if (mb_strlen($zh, 'UTF-8') > 500) continue;
        foreach ($trans as $code => $text) {
            if ($keyCount >= 20000) break 2;
            if (!i18n_lang_code_ok((string)$code) || !is_string($text) || trim($text) === '') continue;
            if (mb_strlen($text, 'UTF-8') > 2000) continue;
            if (!isset($store['dict'][$zh]) || !is_array($store['dict'][$zh])) $store['dict'][$zh] = [];
            $store['dict'][$zh][$code] = trim($text);
            $keyCount++;
        }
    }
    if (!i18n_store_write($store)) return ['ok' => false, 'msg' => '写入 data/i18n.json 失败，请确认 data/ 目录可写。'];
    return ['ok' => true, 'msg' => '导入完成：语言 ' . $langCount . ' 种、译文 ' . $keyCount . ' 条（同类词条以新文件为准）。'];
}

/**
 * 语言切换按钮的文案与前端配置
 */
function i18n_config(): array {
    $langs = [];
    $chain = [];
    foreach (i18n_langs() as $code => $meta) {
        if ($code !== 'zh' && empty($meta['enabled'])) continue;
        $langs[$code] = ['label' => $meta['label'], 'html' => $meta['html'], 'name' => $meta['name']];
        $c = [$code];
        if (!empty($meta['base'])) $c[] = $meta['base'];
        $c[] = 'en';
        $c[] = 'zh';
        $chain[$code] = array_values(array_unique($c));
    }
    return [
        'langs'    => $langs,
        'dict'     => i18n_dict(),
        'patterns' => i18n_patterns(),
        'chain'    => $chain,
    ];
}
