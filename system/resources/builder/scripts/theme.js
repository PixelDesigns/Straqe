(function(){var d=document,r=d.documentElement,o=d.currentScript.dataset,key='cms-theme',m=matchMedia('(prefers-color-scheme:dark)'),chosen='';
function read(){try{chosen=localStorage.getItem(key)||''}catch{}if(chosen!=='dark'&&chosen!=='light')chosen=''}
function isDark(){if(chosen)return chosen==='dark';if(o.start==='evening'){var h=new Date().getHours(),a=+o.from,b=+o.to;return a<b?h>=a&&h<b:h>=a||h<b}return o.start==='system'?m.matches:o.start==='dark'}
function show(){var on=isDark();r.classList.toggle('cms-dark',on);d.querySelectorAll('[data-cms-theme]').forEach(function(b){var is=b.dataset.cmsTheme;if(is==='toggle')b.setAttribute('aria-checked',on);else b.setAttribute('aria-pressed',is===(chosen||'auto'))})}
function again(){read();show()}
r.classList.add('cms-theme');again();m.addEventListener('change',show);addEventListener('storage',again);addEventListener('pageshow',again);d.addEventListener('DOMContentLoaded',show);
addEventListener('beforeprint',function(){r.classList.remove('cms-dark')});addEventListener('afterprint',show);
d.addEventListener('click',function(e){var b=e.target.closest&&e.target.closest('[data-cms-theme]');if(!b)return;var to=b.dataset.cmsTheme;chosen=to==='toggle'?(isDark()?'light':'dark'):to==='auto'?'':to;try{if(chosen)localStorage.setItem(key,chosen);else localStorage.removeItem(key)}catch{}r.classList.add('cms-fade');show();setTimeout(function(){r.classList.remove('cms-fade')},300)})})()
