<?php
/**
 * 首页侧栏模板（sidebar）：头像 / 名字 / 口号 / 联系+博客+地图按钮 / 社交 / 备案，只输出一份。
 * 桌面是左侧栏；手机由 assets/css/layout.css 重排为顶部 hero（仅「关于」板块显示）。
 * 结构覆盖：复制到 custom/overrides/sidebar.php 后修改（升级不覆盖）。
 * 动态元素：口号打字机由 assets/js/typewriter.js 驱动 [data-typed]；
 *           在线人数 [data-online-count] 由 assets/js/home.js 心跳更新。
 */
?>
<aside class="side">
  <div class="avatar"><?= avatar_markup($s) ?></div>
  <h1 class="dname"><?= e(site_nickname($s)) ?></h1>
  <p class="dslogan"><span class="typer" data-typed><?= e($sl1) ?></span><i class="caret" aria-hidden="true"></i></p>
  <?= $hero_now_html ?>
  <?php if ($welcome !== ''): ?><p class="dwelcome"><?= e($welcome) ?></p><?php endif; ?>
  <div class="btnrow">
    <button type="button" class="contact" data-curl="<?= e($s['contact_url']) ?>"><?= e($s['contact_text']) ?></button>
    <?php if ($blog_text !== ''): ?><button type="button" class="contact blogbtn" data-curl="<?= e($blog_url) ?>"><?= e($blog_text) ?></button><?php endif; ?>
    <?= render_map_button($s) ?>
  </div>
  <?php if (in_array('socials', $ui_sidebar, true)): ?><div class="socials"><?= $socials_html ?></div><?php endif; ?>
  <?php if (in_array('online', $ui_sidebar, true)): ?><div class="online-count">在线 <strong data-online-count><?= function_exists('analytics_online_count') ? (int)analytics_online_count() : 0 ?></strong> 人 · 累计浏览 <strong data-visit-total><?= (int)visit_counter_total() ?></strong> 次</div><?php endif; ?>
  <?= $icp_html ?>
  <div class="privrow"><a class="privlink" href="privacy.php">隐私说明</a><span aria-hidden="true">·</span><a class="privlink" href="feed.php">RSS</a><span aria-hidden="true">·</span><a class="privlink" href="introduce">项目介绍</a></div>
</aside>
