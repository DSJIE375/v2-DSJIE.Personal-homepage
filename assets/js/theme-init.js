/* DSJIE 主题初始化（theme-init）：在 <head> 同步加载，首屏前定好深/浅色与访客外观，避免闪烁。
   原 index_part1 内联脚本抽出；访客偏好只存 localStorage。 */
(function(){
  var KEY='dsjie_theme';
  var saved=null; try{saved=localStorage.getItem(KEY);}catch(e){}
  var mode=saved||((window.__UI&&window.__UI.default_theme)||'system');
  var dark=mode==='dark'||(mode==='system'&&window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches);
  document.documentElement.setAttribute('data-theme', dark?'dark':'light');
  window.__themeMode=mode;
  /* 浏览器栏颜色跟实际明暗走：手动切深色时不再是白栏（layout 里两条 media meta 合并成一条） */
  window.__dsjieSyncThemeColor=function(){
    var isDark=document.documentElement.getAttribute('data-theme')==='dark';
    var metas=document.querySelectorAll('meta[name="theme-color"]');
    var meta=metas[0];
    if(!meta){meta=document.createElement('meta');meta.setAttribute('name','theme-color');document.head.appendChild(meta);}
    for(var i=1;i<metas.length;i++) metas[i].remove();
    meta.removeAttribute('media');
    meta.setAttribute('content',isDark?'#0a0a0a':'#ffffff');
  };
  window.__dsjieSyncThemeColor();
})();
/*DSJIE-LOOK*/(function(){
/* 访客外观偏好：与后台「装修中心」的站点默认值叠加，只存在访客自己的浏览器里 */
var d=document.documentElement;
function ls(k){try{return localStorage.getItem(k)||'';}catch(e){return '';}}
function mix(a,b,r){function h(x,i){return parseInt(x.substr(i,2),16);}
var ar=h(a,1),ag=h(a,3),ab=h(a,5),br=h(b,1),bg=h(b,3),bb=h(b,5);
function p(n){n=Math.max(0,Math.min(255,Math.round(n)));return (n<16?'0':'')+n.toString(16);}
return '#'+p(ar*r+br*(1-r))+p(ag*r+bg*(1-r))+p(ab*r+bb*(1-r));}
function rgba(hex,a){return 'rgba('+parseInt(hex.substr(1,2),16)+','+parseInt(hex.substr(3,2),16)+','+parseInt(hex.substr(5,2),16)+','+a+')';}
function luminance(hex){
  var c=[];
  for(var i=1;i<=5;i+=2){var v=parseInt(hex.substr(i,2),16)/255;c.push(v<=.04045?v/12.92:Math.pow((v+.055)/1.055,2.4));}
  return .2126*c[0]+.7152*c[1]+.0722*c[2];
}
function contrastRatio(a,b){
  var x=luminance(a),y=luminance(b);
  return (Math.max(x,y)+.05)/(Math.min(x,y)+.05);
}
function contrastText(hex){
  return contrastRatio(hex,'#111827')>=contrastRatio(hex,'#ffffff')?'#111827':'#ffffff';
}
function contrastTone(safe,other,bg,minimum){
  if(contrastRatio(other,bg)>=minimum)return other;
  var lo=0,hi=1;
  for(var i=0;i<24;i++){
    var mid=(lo+hi)/2;
    if(contrastRatio(mix(safe,other,mid),bg)>=minimum)hi=mid;else lo=mid;
  }
  return mix(safe,other,hi);
}
function applyAccent(hex){
  var vars=['--bg','--tint','--card','--t1','--t2','--t3','--overlay-t1','--overlay-t2','--border','--btnbg','--btntx','--navon','--navtx','--winbord','--accent','--accent-tx','--hme','--hml1','--hml2','--hml3','--hml4','--shadow','--sh8','--sh14','--sh18','--rdfill'];
  if(!/^#[0-9a-fA-F]{6}$/.test(hex||'')){ for(var i=0;i<vars.length;i++) d.style.removeProperty(vars[i]); window.__dsjieAccent=''; return; }
  var dark=d.getAttribute('data-theme')==='dark';
  var lightBg=mix(hex,'#ffffff',.08),lightTint=mix(hex,'#ffffff',.16),lightCard=mix(hex,'#ffffff',.06);
  var darkBg=mix(hex,'#0a0a0a',.16),darkTint=mix(hex,'#171717',.24),darkCard=mix(hex,'#171717',.13);
  var textBg=dark?darkBg:lightTint;
  if(dark&&luminance(darkTint)>luminance(textBg))textBg=darkTint;
  if(dark&&luminance(darkCard)>luminance(textBg))textBg=darkCard;
  var safeText=dark?'#ffffff':'#000000';
  var t1=contrastTone(safeText,hex,textBg,7),t2=contrastTone(t1,textBg,textBg,4.5),t3=contrastTone(t1,textBg,textBg,4.5);
  var overlayT1=contrastTone('#ffffff',hex,'#404040',7),overlayT2=contrastTone(overlayT1,'#404040','#404040',4.5);
  var tx=contrastText(hex);
  var accentHex=dark?mix(hex,'#ffffff',.70):hex;
  var accentTx=contrastText(accentHex);
  var m = dark ? {
    '--bg':darkBg,'--tint':darkTint,'--card':darkCard,
    '--t1':t1,'--t2':t2,'--t3':t3,
    '--overlay-t1':overlayT1,'--overlay-t2':overlayT2,
    '--border':mix(hex,'#2a2a2a',.55),'--btnbg':hex,'--btntx':tx,'--navon':hex,'--navtx':tx,
    '--winbord':mix(hex,'#333333',.5),'--accent':mix(hex,'#ffffff',.70),
    '--shadow':'0 20px 50px '+rgba(hex,.40),'--sh8':'0 6px 18px '+rgba(hex,.16),
    '--sh14':'0 18px 40px '+rgba(hex,.30),'--sh18':'0 1px 3px '+rgba(hex,.30),'--rdfill':rgba(hex,.30),
    '--hme':mix(hex,'#171717',.12),'--hml1':mix(hex,'#171717',.28),'--hml2':mix(hex,'#171717',.48),
    '--hml3':mix(hex,'#171717',.68),'--hml4':mix(hex,'#ffffff',.82)
  } : {
    '--bg':lightBg,'--tint':lightTint,'--card':lightCard,
    '--t1':t1,'--t2':t2,'--t3':t3,
    '--overlay-t1':overlayT1,'--overlay-t2':overlayT2,
    '--border':mix(hex,'#e5e7eb',.48),'--btnbg':hex,'--btntx':tx,'--navon':hex,'--navtx':tx,
    '--winbord':mix(hex,'#ececec',.5),'--accent':hex,
    '--shadow':'0 20px 50px '+rgba(hex,.12),'--sh8':'0 6px 18px '+rgba(hex,.10),
    '--sh14':'0 18px 40px '+rgba(hex,.16),'--sh18':'0 1px 3px '+rgba(hex,.20),'--rdfill':rgba(hex,.18),
    '--hme':mix(hex,'#ffffff',.05),'--hml1':mix(hex,'#ffffff',.18),'--hml2':mix(hex,'#ffffff',.36),
    '--hml3':mix(hex,'#ffffff',.60),'--hml4':hex
  };
  for(var k in m) d.style.setProperty(k,m[k]);
  d.style.setProperty('--accent-tx',accentTx);
  window.__dsjieAccent=hex;
}
window.__dsjieApplyAccent=applyAccent;
/* 访客动画设置（Aa 面板）：跟随站长（默认）/ 自选入场退场 / 关闭动画。
   首屏前覆盖 <html data-anim-*>，与站长默认值同一套 CSS 消费方式。
   自选的入场同时作用于板块切换与弹窗，保持全站一致；系统减少动态由 CSS 兜底。 */
window.__dsjieApplyAnim=function(){
  var mode=ls('dsjie_anim_mode')||'follow';
  var ui=window.__UI||{};
  var enter=ui.anim_enter||'rise', exit=ui.anim_exit||'drop';
  var section=ui.anim_section||'rise', modal=ui.anim_modal||'rise';
  var loader=ui.anim_loader||'breathe', reveal=ui.anim_reveal||'on';
  if(mode==='off'){
    d.setAttribute('data-motion','off');
    d.setAttribute('data-anim-enter','none');d.setAttribute('data-anim-exit','none');
    d.setAttribute('data-anim-section','none');d.setAttribute('data-anim-modal','none');
    d.setAttribute('data-anim-theme','none');d.setAttribute('data-anim-bg','none');
    d.setAttribute('data-anim-loader','none');d.setAttribute('data-anim-reveal','off');
    d.setAttribute('data-anim-press','none');d.setAttribute('data-anim-imgfade','off');
    return;
  }
  d.setAttribute('data-motion',(ui.motion==='off')?'off':'on');
  if(mode==='custom'){
    var ce=ls('dsjie_anim_enter'), cx=ls('dsjie_anim_exit');
    if(['rise','fade','zoom','slide','none'].indexOf(ce)>=0){enter=ce;section=ce;modal=ce;}
    if(['drop','fade','zoom','slide','none'].indexOf(cx)>=0)exit=cx;
    var cl=ls('dsjie_anim_loader');
    if(['breathe','bar','skeleton','spinner','none'].indexOf(cl)>=0)loader=cl;
    var cr=ls('dsjie_anim_reveal');
    if(cr==='on'||cr==='off')reveal=cr;
  }
  d.setAttribute('data-anim-enter',enter);d.setAttribute('data-anim-exit',exit);
  d.setAttribute('data-anim-section',section);d.setAttribute('data-anim-modal',modal);
  d.setAttribute('data-anim-speed',ui.anim_speed||'slow');
  d.setAttribute('data-anim-theme',ui.anim_theme||'fade');
  d.setAttribute('data-anim-bg',ui.anim_bg||'fade');
  d.setAttribute('data-anim-loader',loader);d.setAttribute('data-anim-reveal',reveal);
  d.setAttribute('data-anim-press',ui.anim_press||'scale');
  d.setAttribute('data-anim-imgfade',ui.anim_imgfade||'on');
};
try{window.__dsjieApplyAnim();}catch(e){}
try{
  localStorage.removeItem('dsjie_font');
  var fwv=ls('dsjie_fw'); if(fwv&&fwv!=='700'){d.style.setProperty('--fw',fwv);var wvn=parseInt(fwv,10);d.style.setProperty('--fws',(wvn>700?((wvn-700)*0.85/300).toFixed(2):0)+'px');}
  var fsz=ls('dsjie_fs'); if(fsz&&fsz!=='100') d.style.setProperty('--fz',String(parseInt(fsz,10)/100));
  var lhv=ls('dsjie_lh'); if(lhv&&lhv!=='100') d.style.setProperty('--lhs',String(parseInt(lhv,10)/100));
  var ac=ls('dsjie_accent'); if(ac) applyAccent(ac);
}catch(e){}
})();
