<?php
/**
 * 语言包补充：独立页面（隐私说明 / 错误页 / 内容页）的长文案
 * ------------------------------------------------------------------
 * 拆出来单独放，避免 inc/i18n.php 变成几千行。
 * 这里只放「程序内置、站长不用改」的文案；站长自己写的内容不在这里。
 */
function i18n_extra_dict(): array {
    return [
        // 隐私说明
        '这份说明讲清楚：本站会记录什么、为什么记录、保存多久，以及你怎么退出。' => [
            'en' => 'This page explains what this site records, why, how long it is kept, and how you can opt out.',
            'ja' => 'このページでは、当サイトが何を記録し、なぜ記録し、いつまで保存し、どうやって拒否できるかを説明します。',
            'ko' => '이 페이지에서는 이 사이트가 무엇을, 왜, 얼마나 오래 기록하며 어떻게 거부할 수 있는지 설명합니다.',
        ],
        '一、会记录什么' => ['en' => '1. What is recorded', 'ja' => '1. 記録する内容', 'ko' => '1. 기록하는 내용'],
        '记录内容' => ['en' => 'What we record', 'ja' => '記録内容', 'ko' => '기록 내용'],
        '用在哪里' => ['en' => 'Where it is used', 'ja' => '利用目的', 'ko' => '사용 목적'],
        '保存时长' => ['en' => 'Retention', 'ja' => '保存期間', 'ko' => '보관 기간'],
        '访问日志' => ['en' => 'Visit logs', 'ja' => 'アクセスログ', 'ko' => '방문 로그'],
        '访问时间、页面地址、来路、设备与浏览器类型、IP 地址' => [
            'en' => 'Time, page URL, referrer, device and browser type, IP address',
            'ja' => 'アクセス時刻、ページURL、参照元、端末・ブラウザ種別、IPアドレス',
            'ko' => '접속 시각, 페이지 주소, 유입 경로, 기기·브라우저 종류, IP 주소',
        ],
        '点击统计' => ['en' => 'Click analytics', 'ja' => 'クリック統計', 'ko' => '클릭 통계'],
        '匿名随机 ID、浏览了哪个板块、点了什么按钮、下载了什么' => [
            'en' => 'Anonymous random ID, which section was viewed, which buttons were clicked, what was downloaded',
            'ja' => '匿名ランダムID、閲覧したセクション、クリックしたボタン、ダウンロードしたもの',
            'ko' => '익명 랜덤 ID, 열람한 섹션, 클릭한 버튼, 다운로드한 항목',
        ],
        '留言内容' => ['en' => 'Guestbook entries', 'ja' => '掲示板の内容', 'ko' => '방명록 내용'],
        '你主动填写的昵称 / QQ、邮箱、留言正文与时间' => [
            'en' => 'Nickname / QQ, email, message text and time you submit',
            'ja' => '入力したニックネーム／QQ、メール、本文と時刻',
            'ko' => '직접 입력한 닉네임/QQ, 이메일, 본문과 작성 시각',
        ],
        '直到你或站长删除' => ['en' => 'Until you or the owner deletes it', 'ja' => 'あなたか管理者が削除するまで', 'ko' => '본인 또는 관리자가 삭제할 때까지'],
        '本地偏好' => ['en' => 'Local preferences', 'ja' => 'ローカル設定', 'ko' => '로컬 설정'],
        '主题、字号、是否看过引导与更新提示' => [
            'en' => 'Theme, font size, whether you have seen the tour and update notices',
            'ja' => 'テーマ、文字サイズ、ガイドや更新通知を見たか',
            'ko' => '테마, 글자 크기, 안내·업데이트 알림 확인 여부',
        ],
        '存在你本机，随时可清' => ['en' => 'Stored on your device, clear anytime', 'ja' => '端末内に保存、いつでも削除可能', 'ko' => '기기에 저장되며 언제든 삭제 가능'],
        '累计浏览次数只做加一计数，不与你个人关联。IP 地址仅用于统计独立访客与拦截垃圾请求，不用于画像或定向推荐。' => [
            'en' => 'Total views are only incremented as a counter and are not linked to you. IP addresses are used only to count unique visitors and to block spam, never for profiling or ad targeting.',
            'ja' => '累計閲覧数はカウントを1増やすだけで、個人とは結び付けません。IPアドレスはユニーク訪問者の集計と迷惑リクエストの遮断にのみ使用し、プロファイリングや広告配信には使いません。',
            'ko' => '누적 조회수는 숫자만 1 증가할 뿐 개인과 연결되지 않습니다. IP 주소는 순 방문자 집계와 스팸 요청 차단에만 사용하며, 프로파일링이나 광고 타기팅에는 사용하지 않습니다.',
        ],
        '二、为什么记录' => ['en' => '2. Why we record it', 'ja' => '2. 記録する理由', 'ko' => '2. 기록하는 이유'],
        '知道哪些内容有人看，决定下一步写什么、做什么；' => [
            'en' => 'To know which content is read and decide what to write or build next;',
            'ja' => 'どの内容が読まれているかを知り、次に何を書くか決めるため；',
            'ko' => '어떤 콘텐츠가 읽히는지 알아 다음 작업을 정하기 위해;',
        ],
        '判断站点是否正常、哪一步加载慢、哪类设备出问题；' => [
            'en' => 'To check whether the site works, where it loads slowly, and which devices have problems;',
            'ja' => 'サイトが正常か、どこが遅いか、どの端末で問題が出るかを判断するため；',
            'ko' => '사이트가 정상인지, 어디가 느린지, 어떤 기기에서 문제가 생기는지 판단하기 위해;',
        ],
        '拦截垃圾留言和恶意请求，保证留言板可用。' => [
            'en' => 'To block spam and malicious requests so the guestbook stays usable.',
            'ja' => '迷惑書き込みや悪意あるリクエストを遮断し、掲示板を保つため。',
            'ko' => '스팸과 악성 요청을 차단해 방명록을 유지하기 위해.',
        ],
        '不用于广告投放，不出售、不交换、不共享给第三方，也不做跨站追踪。' => [
            'en' => 'Not used for advertising, never sold, traded, shared with third parties, or used for cross-site tracking.',
            'ja' => '広告配信には使わず、第三者への販売・交換・共有やクロスサイト追跡も行いません。',
            'ko' => '광고에 사용하지 않으며, 제3자 판매·교환·공유나 교차 사이트 추적도 하지 않습니다.',
        ],
        '三、Cookie 与本地存储' => ['en' => '3. Cookies and local storage', 'ja' => '3. Cookie とローカルストレージ', 'ko' => '3. 쿠키와 로컬 저장소'],
        '本站不写广告 Cookie。只在本机（localStorage）保存以下偏好：' => [
            'en' => 'No advertising cookies. Only these preferences are stored locally (localStorage):',
            'ja' => '広告Cookieは使用しません。以下の設定のみ端末内（localStorage）に保存します：',
            'ko' => '광고 쿠키는 사용하지 않습니다. 다음 설정만 기기(localStorage)에 저장합니다:',
        ],
        '名称' => ['en' => 'Name', 'ja' => '名称', 'ko' => '이름'],
        '本机' => ['en' => 'On this device', 'ja' => '端末内', 'ko' => '기기 내'],
        '本机 + 统计事件' => ['en' => 'On this device + analytics events', 'ja' => '端末内＋統計イベント', 'ko' => '기기 내 + 통계 이벤트'],
        '是否看过新手引导' => ['en' => 'Tour seen', 'ja' => 'ガイドを見たか', 'ko' => '안내 확인 여부'],
        '音乐播放器偏好：音量、播放模式、上次听到的曲目与进度、是否静音或收起' => [
            'en' => 'Music player: volume, repeat mode, last track and position, mute or collapsed',
            'ja' => '音楽プレーヤー：音量、再生モード、最後に聴いた曲と位置、ミュートや折りたたみ',
            'ko' => '음악 플레이어: 볼륨, 재생 모드, 마지막 곡과 위치, 음소거·접기 여부',
        ],
        '四、第三方请求' => ['en' => '4. Third-party requests', 'ja' => '4. 第三者へのリクエスト', 'ko' => '4. 제3자 요청'],
        '留言区如果填了 QQ 号，浏览器会向腾讯的公开头像接口（' => [
            'en' => 'If you enter a QQ number in the guestbook, your browser requests an avatar from Tencent\'s public avatar service (',
            'ja' => '掲示板でQQ番号を入力すると、ブラウザがテンセントの公開アバターAPI（',
            'ko' => '방명록에 QQ 번호를 입력하면 브라우저가 텐센트의 공개 아바타 API(',
        ],
        '）请求一张头像图片。这个请求由你的浏览器直接发起，本站不参与其中。除此之外页面不加载任何第三方统计、广告或字体服务。' => [
            'en' => ') for an avatar image. The request is made directly by your browser; this site is not involved. Apart from that, the page loads no third-party analytics, ads, or font services.',
            'ja' => '）にアバター画像を要求します。この要求はブラウザから直接行われ、当サイトは関与しません。それ以外に第三者の統計・広告・フォントサービスは読み込みません。',
            'ko' => ')에 아바타 이미지를 요청합니다. 이 요청은 브라우저에서 직접 이루어지며 사이트는 관여하지 않습니다. 그 외 제3자 통계·광고·폰트 서비스는 불러오지 않습니다.',
        ],
        '五、你的选择' => ['en' => '5. Your choices', 'ja' => '5. あなたの選択', 'ko' => '5. 이용자의 선택'],
        '退出统计' => ['en' => 'Opt out of analytics', 'ja' => '統計を拒否', 'ko' => '통계 거부'],
        '：点下方「退出匿名统计」，会清除本机匿名 ID 和对应点击记录；' => [
            'en' => ': tap "Opt out of anonymous analytics" below to clear the local anonymous ID and its click records;',
            'ja' => '：下の「匿名統計を拒否」を押すと、端末内の匿名IDと対応するクリック記録が削除されます。',
            'ko' => ': 아래 "익명 통계 거부"를 누르면 기기의 익명 ID와 해당 클릭 기록이 삭제됩니다.',
        ],
        '清除本机偏好' => ['en' => 'Clear local preferences', 'ja' => '端末内の設定を削除', 'ko' => '로컬 설정 삭제'],
        '：在浏览器设置里清掉本站数据即可，不影响浏览；' => [
            'en' => ': clear this site\'s data in your browser settings; browsing still works;',
            'ja' => '：ブラウザ設定で当サイトのデータを消去するだけです。閲覧には影響しません。',
            'ko' => ': 브라우저 설정에서 이 사이트 데이터를 지우면 됩니다. 열람에는 영향이 없습니다.',
        ],
        '删除留言' => ['en' => 'Delete a message', 'ja' => '書き込みの削除', 'ko' => '방명록 삭제'],
        '：留言是公开内容，需要删除请通过' => [
            'en' => ': messages are public; to delete one, please use',
            'ja' => '：書き込みは公開内容です。削除が必要な場合は',
            'ko' => ': 방명록은 공개 내용입니다. 삭제가 필요하면',
        ],
        '，说明大致时间与内容即可；' => [
            'en' => ', and mention roughly when it was posted and what it said;',
            'ja' => 'から、おおよその日時と内容をお知らせください。',
            'ko' => '을 통해 대략적인 시각과 내용을 알려 주세요.',
        ],
        '拒绝全部记录' => ['en' => 'Reject all recording', 'ja' => 'すべての記録を拒否', 'ko' => '모든 기록 거부'],
        '：开启浏览器的「禁止网站保存数据」或使用无痕窗口。' => [
            'en' => ': enable "block sites from saving data" in your browser or use a private window.',
            'ja' => '：ブラウザの「サイトデータの保存をブロック」を有効にするか、シークレットウィンドウを使ってください。',
            'ko' => ': 브라우저에서 "사이트 데이터 저장 차단"을 켜거나 시크릿 창을 사용하세요.',
        ],
        '六、未成年人' => ['en' => '6. Minors', 'ja' => '6. 未成年者', 'ko' => '6. 미성년자'],
        '本站不面向未成年人收集任何信息。请未成年人在监护人指导下浏览。' => [
            'en' => 'This site does not collect information from minors. Minors should browse with a guardian.',
            'ja' => '当サイトは未成年者から情報を収集しません。未成年者は保護者の指導のもとでご利用ください。',
            'ko' => '이 사이트는 미성년자로부터 정보를 수집하지 않습니다. 미성년자는 보호자와 함께 이용해 주세요.',
        ],
        '七、说明更新' => ['en' => '7. Changes to this notice', 'ja' => '7. 本説明の更新', 'ko' => '7. 안내 변경'],
        '记录范围或保存时长调整时，会同步更新本页，并可通过页面右上角的版本号判断是否为最新。' => [
            'en' => 'If the scope or retention changes, this page is updated; check the version number at the top right to see whether it is current.',
            'ja' => '記録範囲や保存期間を変更した場合は本ページを更新します。右上のバージョン番号で最新かを確認できます。',
            'ko' => '기록 범위나 보관 기간이 바뀌면 이 페이지를 갱신합니다. 오른쪽 위 버전 번호로 최신 여부를 확인할 수 있습니다.',
        ],
        '退出匿名统计' => ['en' => 'Opt out of anonymous analytics', 'ja' => '匿名統計を拒否', 'ko' => '익명 통계 거부'],
        '回首页' => ['en' => 'Back to home', 'ja' => 'ホームへ戻る', 'ko' => '홈으로'],
        '作者' => ['en' => 'Author', 'ja' => '作者', 'ko' => '작성자'],
        '官方 GitHub' => ['en' => 'Official GitHub', 'ja' => '公式 GitHub', 'ko' => '공식 GitHub'],

        '当前站点版本 {0}' => ['en' => 'Version {0}', 'ja' => 'バージョン {0}', 'ko' => '버전 {0}'],
        '{0} 天' => ['en' => '{0} days', 'ja' => '{0} 日', 'ko' => '{0}일'],

        // 错误页
        '这页找不到了' => ['en' => 'Page not found', 'ja' => 'ページが見つかりません', 'ko' => '페이지를 찾을 수 없습니다'],
        '猫咪翻了三遍服务器，也没有找到这个地址。也许是链接写错了一个字母。' => [
            'en' => 'The cat searched the server three times and still could not find this address. Maybe a letter in the link is wrong.',
            'ja' => '猫がサーバーを三回探しましたが、この住所は見つかりませんでした。リンクの文字が一文字違うのかもしれません。',
            'ko' => '고양이가 서버를 세 번 뒤졌지만 이 주소를 찾지 못했습니다. 링크의 글자 하나가 틀렸을 수 있습니다.',
        ],
        '没有权限访问这里' => ['en' => 'Access denied', 'ja' => 'アクセス権がありません', 'ko' => '접근 권한이 없습니다'],
        '这个页面或文件需要更高的访问权限，或者它已不再对外开放。' => [
            'en' => 'This page or file requires higher permissions, or it is no longer public.',
            'ja' => 'このページまたはファイルにはより高い権限が必要か、公開が終了しています。',
            'ko' => '이 페이지 또는 파일은 더 높은 권한이 필요하거나 더 이상 공개되지 않습니다.',
        ],
        '刚才那一下没处理成功。稍等片刻刷新页面，通常就好了。' => [
            'en' => 'That action did not go through. Wait a moment and refresh; it usually works.',
            'ja' => '処理に失敗しました。少し待って再読み込みすると、たいてい直ります。',
            'ko' => '방금 작업이 처리되지 않았습니다. 잠시 후 새로고침하면 보통 해결됩니다.',
        ],
    ];
}
