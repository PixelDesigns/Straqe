// Countdown (M17.4, D-165): the moment is written in the time of the site ("zone"),
// wherever the visitor is; without this script the date stays.
(function(){
    var calm=window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var SIZES={days:30,hours:24,minutes:60,seconds:60};
    function at(text){
        var m=/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?$/.exec(text.trim());
        if(!m)return NaN;
        var utc=Date.UTC(+m[1],m[2]-1,+m[3],+(m[4]||0),+(m[5]||0));
        try{
            var p={};
            new Intl.DateTimeFormat('en-US',{timeZone:zone,hourCycle:'h23',year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit',second:'2-digit'}).formatToParts(new Date(utc)).forEach(function(x){p[x.type]=x.value});
            return utc-(Date.UTC(+p.year,p.month-1,+p.day,+p.hour,+p.minute,+p.second)-utc);
        }catch{return new Date(+m[1],m[2]-1,+m[3],+(m[4]||0),+(m[5]||0)).getTime()}
    }
    function add(to,name,text){var node=document.createElement('span');node.className=name;node.setAttribute('data-d',text);to.appendChild(node);return node}
    function flip(cell,to){
        var from=cell.getAttribute('data-d');
        cell.replaceChildren();
        var under=add(cell,'b-cn-flap b-cn-bottom',from),top=add(cell,'b-cn-flap b-cn-top',from),bottom=add(cell,'b-cn-flap b-cn-bottom',to);
        cell.setAttribute('data-d',to);
        top.animate([{transform:'perspective(5em) rotateX(0)'},{transform:'perspective(5em) rotateX(-90deg)'}],{duration:200,easing:'ease-in',fill:'both'});
        bottom.animate([{transform:'perspective(5em) rotateX(90deg)'},{transform:'perspective(5em) rotateX(0)'}],{duration:200,delay:200,easing:'ease-out',fill:'both'}).onfinish=function(){under.remove();top.remove();bottom.remove()};
    }
    // The sheet with the old number falls off the new one.
    function tear(part){
        var sheet=part.cloneNode(true);
        sheet.classList.add('b-cn-sheet');sheet.removeAttribute('data-unit');sheet.setAttribute('aria-hidden','true');
        part.appendChild(sheet);
        sheet.animate([{transform:'none',opacity:1},{transform:'translateY(1.5em) rotate(14deg)',opacity:0}],{duration:450,easing:'ease-in',fill:'both'}).onfinish=function(){sheet.remove()};
    }
    document.querySelectorAll('[data-cms-countdown]').forEach(function(el){
        var end=at(el.getAttribute('data-cms-countdown')),look=el.getAttribute('data-look'),dial=el.querySelector('.b-countdown-dial'),timer,shown={},first=true;
        if(isNaN(end))return;
        function over(){clearInterval(timer);el.removeAttribute('role');el.textContent=el.getAttribute('data-done')||''}
        if(end<=Date.now()){over();return}
        var parts=Array.prototype.slice.call(el.querySelectorAll('[data-unit]'));
        el.querySelector('.b-countdown-date').remove();
        parts.concat(dial||[]).forEach(function(part){part.hidden=false});
        function put(part,text){
            var number=part.querySelector('.b-countdown-number'),run=number.querySelector('.b-cn-run'),moves=!first&&!calm&&!document.hidden;
            if(!run){
                if(look==='calendar'&&moves)tear(part);
                number.textContent=text;
                return;
            }
            number.querySelector('.b-counter-sr').textContent=text;
            while(run.children.length<text.length)add(run,'b-cn-d','0');
            while(run.children.length>text.length)run.firstChild.remove();
            Array.prototype.forEach.call(run.children,function(cell,i){
                if(cell.getAttribute('data-d')===text[i])return;
                if(look==='flip'&&moves)flip(cell,text[i]);else cell.setAttribute('data-d',text[i]);
            });
        }
        function tick(){
            var left=Math.floor((end-Date.now())/1000);
            if(left<0||(left===0&&end<=Date.now())){over();return}
            var v={days:Math.floor(left/86400),hours:Math.floor(left%86400/3600),minutes:Math.floor(left%3600/60),seconds:left%60};
            parts.forEach(function(part){
                var unit=part.getAttribute('data-unit'),text=unit==='days'?String(v[unit]):('0'+v[unit]).slice(-2);
                if(shown[unit]===text)return;
                put(part,text);shown[unit]=text;
                if(look==='ring')part.style.setProperty('--p',Math.min(100,v[unit]/SIZES[unit]*100));
            });
            // Without the seconds on the page the hand shows the minutes.
            if(dial){dial.style.setProperty('--p',(shown.seconds===undefined?v.minutes:v.seconds)/.6);dial.style.setProperty('--m',v.minutes/.6)}
            first=false;
        }
        tick();timer=setInterval(tick,1000);
    });
})();
