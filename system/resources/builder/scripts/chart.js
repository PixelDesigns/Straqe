// Charts (D-151): whole without this script. It starts their entrance when they
// come into view, counts the numbers up, marks the row under the pointer, keeps the
// tips inside the chart, and saves the chart as a PNG or SVG file.
(function(){
    var calm=window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var NUMBER=/\d(?:[\d \u00a0.,]*\d)?/g;
    function list(found){return Array.prototype.slice.call(found)}
    function time(chart,name,or){var raw=getComputedStyle(chart).getPropertyValue(name).trim(),n=parseFloat(raw);return isNaN(n)?or:raw.endsWith('ms')?n:n*1000}

    // Into the places of the digits of the final text, so its marks stay where they are.
    function written(token,value){
        var decimals=/[.,](\d{1,2})$/.exec(token),digits=String(value),out='',d;
        while(digits.length<(decimals?decimals[1].length+1:1))digits='0'+digits;
        d=digits.length-1;
        for(var i=token.length-1;i>=0&&d>=0;i--)out=(/\d/.test(token[i])?digits[d--]:token[i])+out;
        return out;
    }
    function count(chart){
        var length=time(chart,'--dur',1100),lag=time(chart,'--lag',140);
        chart.querySelectorAll('.b-ch-n').forEach(function(el){
            var text=el.cmsText||(el.cmsText=el.textContent),found=text.match(NUMBER),mark=el.closest('.b-ch-mark'),from=null;
            if(!found)return;
            var ends=found.map(function(one){return parseInt(one.replace(/\D/g,''),10)});
            var wait=(mark?parseInt(mark.style.getPropertyValue('--i'),10)||0:0)*lag+length*.6;
            function draw(part){var n=0;el.textContent=text.replace(NUMBER,function(one){return written(one,Math.round(ends[n++]*part))})}
            function step(now){
                if(from===null)from=now+wait;
                var t=Math.min(1,Math.max(0,(now-from)/(length*.8)));
                if(t<1){draw(1-Math.pow(1-t,3));el.cmsFrame=requestAnimationFrame(step)}else el.textContent=text;
            }
            cancelAnimationFrame(el.cmsFrame);draw(0);el.cmsFrame=requestAnimationFrame(step);
        });
    }
    function settle(chart){chart.querySelectorAll('.b-ch-n').forEach(function(el){cancelAnimationFrame(el.cmsFrame);if(el.cmsText)el.textContent=el.cmsText})}

    if('IntersectionObserver' in window&&!calm){
        var seen=new IntersectionObserver(function(entries){entries.forEach(function(entry){
            var chart=entry.target,again=chart.hasAttribute('data-replay');
            if(entry.isIntersecting){
                if(!chart.classList.contains('is-armed'))return;
                chart.classList.add('is-moving');chart.classList.remove('is-armed');
                if(chart.hasAttribute('data-count'))count(chart);
                if(!again)seen.unobserve(chart);
            }else if(again){settle(chart);chart.classList.remove('is-moving');chart.classList.add('is-armed')}
        })},{threshold:.2});
        document.querySelectorAll('[data-cms-chart][data-motion]').forEach(function(chart){chart.classList.add('is-armed');chart.getBoundingClientRect();seen.observe(chart)});
        // On paper everything shows.
        addEventListener('beforeprint',function(){document.querySelectorAll('.b-chart.is-armed').forEach(function(chart){chart.classList.remove('is-armed')})});
    }

    // The row under the pointer or the focus, and its part of the drawing: they carry the same --i.
    function part(node){return node&&node.closest?node.closest('.b-ch-mark,.b-ch-stack .b-ch-seg,.b-ch-radial-figure .b-ch-ring-bar'):null}
    function over(e){
        var on=part(e.target),chart=on&&on.closest('[data-cms-chart]');
        if(!chart)return;
        var i=on.style.getPropertyValue('--i'),mark=null;
        chart.querySelectorAll('.b-ch-mark,.b-ch-stack .b-ch-seg,.b-ch-radial-figure .b-ch-ring-bar').forEach(function(one){
            var same=one.style.getPropertyValue('--i')===i;
            one.classList.toggle('is-hot',same);
            if(same&&one.classList.contains('b-ch-mark'))mark=one;
        });
        if(chart.hasAttribute('data-dim'))chart.setAttribute('data-hot','');
        var tip=mark&&mark.querySelector('.b-ch-tip');
        if(!tip)return;
        tip.style.setProperty('--x','0px');
        var box=tip.getBoundingClientRect(),room=chart.getBoundingClientRect(),left=Math.max(room.left,0),right=Math.min(room.right,document.documentElement.clientWidth);
        tip.style.setProperty('--x',Math.round(box.right>right?right-box.right:box.left<left?left-box.left:0)+'px');
    }
    function out(e){
        var on=part(e.target),chart=on&&on.closest('[data-cms-chart]');
        if(!chart||on.contains(e.relatedTarget))return;
        chart.removeAttribute('data-hot');
        chart.querySelectorAll('.is-hot,.is-quiet').forEach(function(one){one.classList.remove('is-hot','is-quiet')});
    }
    document.addEventListener('mouseover',over);document.addEventListener('focusin',over);
    document.addEventListener('mouseout',out);document.addEventListener('focusout',out);
    document.addEventListener('keydown',function(e){if(e.key==='Escape')document.querySelectorAll('.b-ch-mark.is-hot').forEach(function(one){one.classList.add('is-quiet')})});

    // Saving: a copy of the chart with its styles, fonts and pictures inside an SVG; the PNG is that, drawn.
    var LOOK=['font-family','font-size','font-weight','font-style','line-height','letter-spacing','text-transform','color'];
    function data(url){return fetch(url).then(function(r){return r.ok?r.blob():Promise.reject()}).then(function(blob){return new Promise(function(done){var reader=new FileReader();reader.onload=function(){done(reader.result)};reader.readAsDataURL(blob)})})}
    function rules(){var found=[];list(document.styleSheets).forEach(function(sheet){try{found=found.concat(list(sheet.cssRules))}catch{/* a style sheet of another site */}});return found}
    function look(from,to){
        var now=getComputedStyle(from);
        LOOK.forEach(function(name){to.style.setProperty(name,now.getPropertyValue(name))});
        for(var i=0;i<from.children.length&&i<to.children.length;i++)look(from.children[i],to.children[i]);
    }
    function picture(chart){
        var armed=chart.classList.contains('is-armed');
        settle(chart);chart.classList.remove('is-armed','is-moving');
        var box=chart.getBoundingClientRect(),copy=chart.cloneNode(true),families={},all=rules(),jobs=[];
        look(chart,copy);
        if(armed)chart.classList.add('is-armed');
        [chart].concat(list(chart.querySelectorAll('*'))).forEach(function(node){getComputedStyle(node).fontFamily.split(',').forEach(function(name){families[name.trim().replace(/["']/g,'')]=true})});
        copy.querySelectorAll('.b-ch-sr,.b-ch-data,.b-ch-save,.b-ch-tip').forEach(function(node){node.remove()});
        copy.style.width=box.width+'px';copy.style.margin='0';
        var width=Math.ceil(box.width),holder=document.createElement('div');
        holder.style.cssText='position:absolute;left:-99999px;top:0;width:'+width+'px';holder.appendChild(copy);chart.parentNode.appendChild(holder);
        var height=Math.ceil(copy.getBoundingClientRect().height);holder.remove();
        var css=all.map(function(rule){return rule.cssText}).filter(function(text){return text.indexOf('.b-ch')>=0}).join('\n');
        all.forEach(function(rule){
            if(!(rule instanceof CSSFontFaceRule)||!families[rule.style.getPropertyValue('font-family').trim().replace(/["']/g,'')])return;
            var at=/url\(\s*["']?([^"')]+)/.exec(rule.style.getPropertyValue('src'));
            // Only the parts of a font the page itself has needed.
            if(at&&!list(document.fonts).some(function(face){return face.status==='loaded'&&face.unicodeRange===(rule.style.getPropertyValue('unicode-range')||'U+0-10FFFF')&&face.family.replace(/["']/g,'')===rule.style.getPropertyValue('font-family').trim().replace(/["']/g,'')}))return;
            if(at)jobs.push(data(new URL(at[1],rule.parentStyleSheet.href||document.baseURI).href).then(function(file){css+='\n'+rule.cssText.replace(/src\s*:[^;]+;/,'src:url("'+file+'");')}).catch(function(){}));
        });
        copy.querySelectorAll('img').forEach(function(img){img.removeAttribute('loading');jobs.push(data(img.src).then(function(file){img.src=file}).catch(function(){img.remove()}))});
        return Promise.all(jobs).then(function(){
            var NS='http://www.w3.org/2000/svg',svg=document.createElementNS(NS,'svg'),inside=document.createElementNS(NS,'foreignObject'),wrap=document.createElement('div'),style=document.createElement('style');
            width+=48;height+=48;wrap.style.padding='24px';svg.setAttribute('width',width);svg.setAttribute('height',height);svg.setAttribute('viewBox','0 0 '+width+' '+height);
            inside.setAttribute('width','100%');inside.setAttribute('height','100%');
            wrap.setAttribute('xmlns','http://www.w3.org/1999/xhtml');style.textContent='*{box-sizing:border-box}'+css;
            wrap.appendChild(style);wrap.appendChild(copy);inside.appendChild(wrap);svg.appendChild(inside);
            return{text:new XMLSerializer().serializeToString(svg),width:width,height:height};
        });
    }
    // What stands behind the chart on the page, so light words do not end up on white.
    function behind(node){for(;node;node=node.parentElement){var color=getComputedStyle(node).backgroundColor;if(color&&color!=='transparent'&&!/,\s*0\)$/.test(color))return color}return'#fff'}
    function png(found,color){
        return new Promise(function(done,fail){
            var img=new Image();
            img.onload=function(){
                var canvas=document.createElement('canvas'),pen=canvas.getContext('2d');
                canvas.width=found.width*2;canvas.height=found.height*2;pen.fillStyle=color;pen.fillRect(0,0,canvas.width,canvas.height);pen.drawImage(img,0,0,canvas.width,canvas.height);
                canvas.toBlob(function(blob){if(blob)done(blob);else fail()},'image/png');
            };
            img.onerror=fail;img.src='data:image/svg+xml;charset=utf-8,'+encodeURIComponent(found.text);
        });
    }
    document.querySelectorAll('.b-ch-save').forEach(function(box){box.hidden=false});
    document.addEventListener('click',function(e){
        var button=e.target.closest&&e.target.closest('[data-chart-save]');
        if(!button||button.disabled)return;
        var chart=button.closest('[data-cms-chart]'),kind=button.getAttribute('data-chart-save'),title=chart.querySelector('.b-ch-title');
        var name=((title?title.textContent:chart.getAttribute('aria-label'))||'chart').toLowerCase().replace(/[^\p{L}\p{N}]+/gu,'-').replace(/^-+|-+$/g,'')||'chart';
        button.disabled=true;
        void picture(chart).then(function(found){return kind==='png'?png(found,behind(chart)):new Blob([found.text],{type:'image/svg+xml'})}).then(function(blob){
            var link=document.createElement('a');link.href=URL.createObjectURL(blob);link.download=name+'.'+kind;link.click();
            setTimeout(function(){URL.revokeObjectURL(link.href)},10000);
        }).catch(function(){}).then(function(){button.disabled=false;button.focus()});
    });
})();
