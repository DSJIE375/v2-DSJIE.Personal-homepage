<?php
/**
 * 后台 · 开关即时保存（do=instant_save）
 * ------------------------------------------------------------------
 * 开关 / 单选 / 下拉 / 滑杆切换后由 admin.js 自动提交，只保存被切换的
 * 这一项，不连带保存表单里未提交的文字内容（文字仍手动点保存）。
 * 逐项白名单校验；非法项拒绝保存，前端收到失败后回滚开关状态。
 * 返回提示文字：成功含「已保存」，失败含「失败/请先」等（post-router
 * 据此判定 ok 并以 JSON 返回，见 admin_flash_type）。
 */

/** 即时保存一项设置；$data 为主数据（引用修改，由 post-router 统一落盘） */
function admin_instant_save(array &$data): string {
    $group = (string)($_POST['group'] ?? '');
    $key = (string)($_POST['key'] ?? '');
    $value = (string)($_POST['value'] ?? '');
    if (!isset($data['site']) || !is_array($data['site'])) $data['site'] = [];
    $s = &$data['site'];
    $bool = static function () use ($value): ?string {
        return in_array($value, ['0', '1'], true) ? $value : null;
    };
    $enum = static function (array $allow) use ($value): ?string {
        return in_array($value, $allow, true) ? $value : null;
    };

    try {
        if ($group === 'studio') {
            $enums = [
                'ui_radius' => ['0', '8', '14', '20', '26'],
                'ui_density' => ['cozy', 'compact'],
                'ui_motion' => ['on', 'off'],
                'ui_font_scale' => ['90', '100', '110', '120'],
                'ui_default_theme' => ['system', 'light', 'dark'],
                'anim_enter' => ['rise', 'fade', 'zoom', 'slide', 'none'],
                'anim_exit' => ['drop', 'fade', 'zoom', 'slide', 'none'],
                'anim_speed' => ['slow', 'normal', 'fast'],
                'anim_section' => ['rise', 'fade', 'zoom', 'slide', 'none'],
                'anim_modal' => ['rise', 'fade', 'zoom', 'slide', 'none'],
                'anim_theme' => ['fade', 'none'],
                'anim_bg' => ['fade', 'none'],
                'anim_loader' => ['breathe', 'bar', 'skeleton', 'spinner', 'none'],
                'anim_reveal' => ['on', 'off'],
                'anim_press' => ['scale', 'opacity', 'none'],
                'anim_imgfade' => ['on', 'off'],
            ];
            if (isset($enums[$key])) {
                $v = $enum($enums[$key]);
                if ($v === null) return '保存失败：设置值无效，已恢复原设置。';
                $s[$key] = $v;
                return '已保存';
            }
            if ($key === 'theme_color') {
                // 空 = 默认配色；非空须为十六进制颜色（与 save_studio 同口径）
                if ($value !== '' && !preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
                    return '保存失败：颜色值无效，已恢复原设置。';
                }
                $s['theme_color'] = $value;
                return '已保存';
            }
            if ($key === 'bg_blur' || $key === 'bg_opacity') {
                if (!preg_match('/^\d+$/', $value)) return '保存失败：设置值无效，已恢复原设置。';
                $s[$key] = $key === 'bg_blur'
                    ? (string)max(0, min(20, (int)$value))
                    : (string)max(35, min(90, (int)$value)); // 下限 35% 保文字可读
                return '已保存';
            }
            if ($key === 'bg_auto') {
                $v = $bool();
                if ($v === null) return '保存失败：设置值无效，已恢复原设置。';
                if ($v === '1' && trim((string)($s['bg_image'] ?? '')) === '') {
                    return '请先填写并保存背景图链接，再开启自动更换。';
                }
                $s['bg_auto'] = $v;
                return '已保存';
            }
            if ($key === 'map_enabled') {
                $v = $bool();
                if ($v === null) return '保存失败：设置值无效，已恢复原设置。';
                if ($v === '1' && site_map_config(array_merge($s, ['map_enabled' => '1'])) === null) {
                    return '请先填写并保存站长位置经纬度，再开启地图。';
                }
                $s['map_enabled'] = $v;
                return '已保存';
            }
            if ($key === 'festival_theme' || $key === 'auto_hide_empty') {
                $v = $bool();
                if ($v === null) return '保存失败：设置值无效，已恢复原设置。';
                $s[$key] = $v;
                return '已保存';
            }
            if (strpos($key, 'hide_') === 0) {
                $sec = substr($key, 5);
                $sections = function_exists('studio_sections') ? array_keys(studio_sections())
                    : ['about', 'works', 'essays', 'gallery', 'updates', 'friends',
                       'downloads', 'guestbook', 'app', 'year', 'copyright'];
                $v = $bool();
                if ($v === null || !in_array($sec, $sections, true)) {
                    return '保存失败：设置值无效，已恢复原设置。';
                }
                $hide = array_filter(array_map('trim', explode(',', (string)($s['ui_hide'] ?? ''))));
                // 旧版年度回顾开关迁移：与 save_studio 一致，显隐统一归 ui_hide
                if ((string)($s['year_review_enabled'] ?? '1') === '0' && !in_array('year', $hide, true)) {
                    $hide[] = 'year';
                }
                $hide = array_values(array_diff($hide, [$sec]));
                if ($v === '1') $hide[] = $sec;
                // 按板块顺序存，与整表保存的结果一致
                $s['ui_hide'] = implode(',', array_values(array_intersect($sections, $hide)));
                $s['year_review_enabled'] = '1';
                return '已保存';
            }
            if (strpos($key, 'side_') === 0) {
                $item = substr($key, 5);
                $items = ['online', 'socials', 'icp'];
                $v = $bool();
                if ($v === null || !in_array($item, $items, true)) {
                    return '保存失败：设置值无效，已恢复原设置。';
                }
                $side = array_filter(array_map('trim', explode(',', (string)($s['ui_sidebar'] ?? ''))));
                $side = array_values(array_diff($side, [$item]));
                if ($v === '1') $side[] = $item;
                $s['ui_sidebar'] = implode(',', array_values(array_intersect($items, $side)));
                return '已保存';
            }
            return '保存失败：设置项不存在，已恢复原设置。';
        }

        if ($group === 'site') {
            if ($key === 'smtp_secure') {
                $v = $enum(['tls', 'ssl', 'none']);
                if ($v === null) return '保存失败：设置值无效，已恢复原设置。';
                return save_identity_config(['smtp_secure' => $v])
                    ? '已保存'
                    : '保存失败：发信配置不完整或写入失败，已恢复原设置。';
            }
            $enums = [
                'birthday_enabled' => ['0', '1'],
                'birthday_calendar' => ['solar', 'lunar'],
            ];
            if (isset($enums[$key])) {
                $v = $enum($enums[$key]);
                if ($v === null) return '保存失败：设置值无效，已恢复原设置。';
                $s[$key] = $v;
                return '已保存';
            }
            $bools = ['mail_on_message', 'mail_on_friend', 'mail_on_reply',
                      'mail_on_schedule', 'mail_to_visitor', 'guestbook_link_review'];
            if (in_array($key, $bools, true)) {
                $v = $bool();
                if ($v === null) return '保存失败：设置值无效，已恢复原设置。';
                $s[$key] = $v;
                return '已保存';
            }
            return '保存失败：设置项不存在，已恢复原设置。';
        }

        if ($group === 'modules') {
            if (!array_key_exists($key, admin_hideable_modules())) {
                return '保存失败：设置项不存在，已恢复原设置。';
            }
            $v = $bool(); // 1 = 显示，0 = 隐藏
            if ($v === null) return '保存失败：设置值无效，已恢复原设置。';
            $hidden = admin_hidden_modules($data);
            $hidden = array_values(array_diff($hidden, [$key]));
            if ($v === '0') $hidden[] = $key;
            $s['admin_hidden_modules'] = implode(',', $hidden);
            return '已保存';
        }

        if ($group === 'sort') {
            $v = $enum(['date', 'manual']);
            if ($v === null || !in_array($key, content_sort_types(), true)) {
                return '保存失败：设置值无效，已恢复原设置。';
            }
            if ($v === 'manual') $data[$key] = ordered_content_items($data, $key);
            if (!isset($data['_sort_modes']) || !is_array($data['_sort_modes'])) $data['_sort_modes'] = [];
            $data['_sort_modes'][$key] = $v;
            return '已保存';
        }

        if ($group === 'music') {
            require_once __DIR__ . '/../inc/music.php';
            $music = music_load();
            if ($key === 'mode') {
                $v = $enum(['order', 'all', 'one', 'shuffle']);
                if ($v === null) return '保存失败：设置值无效，已恢复原设置。';
                $music['settings']['mode'] = $v;
            } elseif (in_array($key, ['enabled', 'show_mobile', 'remember', 'allow_download', 'autoplay'], true)) {
                $v = $bool();
                if ($v === null) return '保存失败：设置值无效，已恢复原设置。';
                $music['settings'][$key] = (int)$v;
            } else {
                return '保存失败：设置项不存在，已恢复原设置。';
            }
            return music_save($music) ? '已保存' : '保存失败：data/ 目录不可写，已恢复原设置。';
        }

        if ($group === 'privacy') {
            if (!in_array($key, ['notice_enabled', 'allow_optout'], true)) {
                return '保存失败：设置项不存在，已恢复原设置。';
            }
            $v = $bool();
            if ($v === null) return '保存失败：设置值无效，已恢复原设置。';
            // privacy_save 只合并传入项，提示文案与保留天数不受影响
            return privacy_save([$key => $v])
                ? '已保存'
                : '保存失败：data/ 目录不可写，已恢复原设置。';
        }

        if ($group === 'features') {
            require_once __DIR__ . '/../inc/features.php';
            if ($key === 'friendfeed_enabled') {
                $v = $bool();
                if ($v === null) return '保存失败：设置值无效，已恢复原设置。';
                feat_update(static function (array $d) use ($v) {
                    $d['friendfeed_enabled'] = $v;
                    if ($v === '0') $d['friendfeed'] = [];
                    return [$d, null];
                });
                return '已保存';
            }
            if ($key === 'autobackup_enabled') {
                $v = $bool();
                if ($v === null) return '保存失败：设置值无效，已恢复原设置。';
                if ($v === '1' && !filter_var((string)(feat_autobackup_config()['email'] ?? ''), FILTER_VALIDATE_EMAIL)) {
                    return '请先填写并保存接收备份的邮箱，再开启自动备份。';
                }
                feat_autobackup_save(['enabled' => $v]);
                return '已保存';
            }
            if ($key === 'autobackup_freq') {
                $v = $enum(['daily', 'weekly']);
                if ($v === null) return '保存失败：设置值无效，已恢复原设置。';
                feat_autobackup_save(['freq' => $v]);
                return '已保存';
            }
            return '保存失败：设置项不存在，已恢复原设置。';
        }
    } catch (DsjieStorageException $e) {
        return '保存失败：' . $e->getMessage() . '，已恢复原设置。';
    }
    return '保存失败：设置项不存在，已恢复原设置。';
}
