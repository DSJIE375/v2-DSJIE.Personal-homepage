# DSJIE JS 视觉特效包 · V2.8.11

一个文件 `effects.js`，无依赖（不用 jQuery），一块 canvas 画全部特效，
`pointer-events:none` 不挡点击，页面隐藏时自动暂停，手机端粒子减半。

## 11 个特效

| 键名 | 特效 | 默认 |
|---|---|---|
| sakura | 樱花飘落 | 开 |
| maple | 枫叶跟随鼠标 | 开 |
| bubble | 点击气泡爆炸（长按蓄力，松开大爆发） | 开 |
| confetti | 生日纸屑（调用 API 时喷） | 开 |
| snow | 雪花飘落 | 关 |
| sparkle | 鼠标星光拖尾 | 关 |
| heart | 点击爱心上浮 | 关 |
| firefly | 萤火虫漂浮（深色下更明显） | 关 |
| rain | 雨滴 | 关 |
| rise | 气泡上升 | 关 |
| season | 季节自动 | 关 |

系统开了「减少动态效果」(prefers-reduced-motion) 时默认全关，手动开则尊重。

## 引入页面

把 `effects.js` 放到你的站点，在页面底部加一行即可：

```html
<script src="effects.js"></script>
```

深色模式判断：页面根元素 `data-theme="dark"` 时雪花/萤火虫按深色配色，
没有这个属性就按浅色，不影响使用。

## 开关 API

```js
dsjieFx.get();                 // 读当前开关状态，返回 {sakura:true, ...}
dsjieFx.set('snow', true);     // 开/关某个特效，立即生效并记住
dsjieFx.confetti();            // 喷一次五彩纸屑（confetti 开关关着时不喷）
dsjieFx.reset();               // 恢复默认开关
```

偏好存在浏览器 localStorage，键名 `dsjie_fx`，只影响当前浏览器，
访客各自设置、互不影响。想做开关面板，照上面 API 接按钮即可。

## 季节自动

`season` 开时，飘落类按月份自动选：3–5 月樱花、6–8 月气泡上升、
9–11 月枫叶飘落、12–2 月雪花；这段时间樱花/雪花/气泡上升的手动
开关暂时让位（状态保留），关掉季节自动即恢复手动状态。
枫叶跟随、点击气泡等其他特效不受季节影响。

## 来源

出自 DSJIE 个人主页 V2.8.11（https://github.com/DSJIE375/v2-DSJIE.Personal-homepage），
可自由使用，保留出处更佳。
