// Counters (D-165), the price that drops and the rating that counts up. The page
// has the final state; this moves it there once, when it comes into view, and
// leaves the page as it was. Nothing runs for who asked for less motion.
(function(){
    if(!('IntersectionObserver' in window)||window.matchMedia('(prefers-reduced-motion: reduce)').matches)return;
    var NUMBER=/\d(?:[\d \u00a0\u202f.,]*\d)?/g,OUT='cubic-bezier(.2,.8,.2,1)',BACK='cubic-bezier(.3,1.5,.5,1)';
    var ends=[];
    function list(found){return Array.prototype.slice.call(found)}
    function add(to,name,text){var node=document.createElement('span');node.className=name+' b-cn-tmp';if(text!==undefined)node.setAttribute('data-d',text);to.appendChild(node);return node}
    function ease(t){return 1-Math.pow(1-t,3)}

    // The numbers of a text, and what they show at a part of the way: a list of signs, empty where there is none yet.
    function reader(signs,from){
        var text=signs.map(function(sign){return sign.length===1?sign:'x'}).join(''),groups=[],found;
        NUMBER.lastIndex=0;
        while((found=NUMBER.exec(text))){
            var decimals=/[.,](\d{1,2})$/.exec(found[0]),at=[],digits=found[0].replace(/\D/g,'');
            for(var i=0;i<found[0].length;i++)if(/\d/.test(found[0][i]))at.push(found.index+i);
            var scale=decimals?Math.pow(10,decimals[1].length):1;
            groups.push({first:found.index,at:at,end:parseInt(digits,10),least:decimals?decimals[1].length+1:1,from:groups.length?0:Math.min(from*scale,Math.pow(10,digits.length)-1)});
        }
        return{some:groups.length>0,share:function(part){var g=groups[0];return g&&g.end?(g.from+(g.end-g.from)*part)/g.end:part},at:function(part,full){
            var out=signs.slice();
            groups.forEach(function(g){
                var shown=String(Math.round(g.from+(g.end-g.from)*part)).padStart(full?g.at.length:g.least,'0'),skip=g.at.length-shown.length;
                g.at.forEach(function(place,i){out[place]=i<skip?'':shown[i-skip]});
                if(skip>0)for(var i=g.first;i<g.at[skip];i++)out[i]='';
            });
            return out;
        }};
    }

    function counter(el){
        var look=el.getAttribute('data-cms-count')||'count',plain=look==='count';
        var run=plain?el:el.querySelector('.b-cn-run'),cells=plain?[]:list(run.children);
        var signs=plain?Array.from(el.textContent):cells.map(function(cell){return cell.getAttribute('data-d')});
        var length=parseInt(el.getAttribute('data-for'),10)||1500,number=reader(signs,parseInt(el.getAttribute('data-from'),10)||0);
        var digits=cells.filter(function(cell){return cell.classList.contains('b-cn-d')}),graph=el.closest('.b-cn-graph'),full=graph?parseFloat(graph.style.getPropertyValue('--p')):0;
        var line=graph&&graph.querySelector('.b-cn-spark'),badge=graph&&graph.parentNode.querySelector('.b-cn-badge'),said=null,over=false,waits=[];
        if(!number.some&&look!=='blur'&&look!=='pop'&&look!=='retype'&&look!=='stagger')return null;

        function paint(shown){
            if(plain){el.textContent=shown.join('');return}
            cells.forEach(function(cell,i){
                cell.style.visibility=shown[i]===''?'hidden':'';
                if(shown[i]!==''&&cell.getAttribute('data-d')!==shown[i])cell.setAttribute('data-d',shown[i]);
            });
        }
        function later(time,work){waits.push(setTimeout(function(){if(!over)work()},time))}
        function draw(time,step){
            var start=null;
            function frame(now){
                if(over)return;
                if(start===null)start=now;
                var t=Math.min(1,(now-start)/time);
                step(t);
                if(t<1)requestAnimationFrame(frame);else finish();
            }
            requestAnimationFrame(frame);
        }
        function part(value){if(graph)graph.style.setProperty('--p',Math.min(100,Math.max(0,full*value)));if(line)line.style.setProperty('--q',value*100)}
        // As the server drew it: also when it is stopped half-way, for paper.
        function finish(){
            if(over)return;
            over=true;waits.forEach(clearTimeout);
            el.classList.remove('is-armed');
            if(el.getAnimations)el.getAnimations({subtree:true}).forEach(function(one){one.cancel()});
            list(el.querySelectorAll('.b-cn-tmp')).forEach(function(node){node.remove()});
            digits.forEach(function(cell){cell.classList.remove('is-rolling','is-loose')});
            cells.forEach(function(cell){cell.classList.remove('is-caret')});
            paint(signs);part(1);
            if(graph)graph.style.setProperty('--p',full);
            if(line)line.classList.remove('is-drawing');
            if(badge)badge.style.opacity='';
            if(said){said.remove();el.parentNode.removeAttribute('aria-hidden')}
        }

        // Digits on reels: how many turns each makes, and when it stops.
        function reels(turns,time,wait,easing){
            var first=number.at(0,true),last=0;
            digits.forEach(function(cell,i){
                var to=+signs[cells.indexOf(cell)],from=+first[cells.indexOf(cell)]||0,moves=(to-from+10)%10+turns(i,to===from)*10,long=time(i),after=wait(i);
                last=Math.max(last,long+after);
                if(!moves)return;
                var reel=add(cell,'b-cn-reel');
                for(var n=0;n<=moves;n++){var one=document.createElement('span');one.textContent=(from+n)%10;reel.appendChild(one)}
                cell.classList.add('is-rolling');
                reel.animate([{transform:'translateY(0)'},{transform:'translateY(-'+moves*100/(moves+1)+'%)'}],{duration:long,delay:after,easing:easing,fill:'both'});
            });
            later(last+40,finish);
        }
        // Each sign comes in by itself, one after another.
        function enter(from,easing){
            var gap=length*.5/Math.max(1,cells.length-1);
            el.classList.remove('is-armed');
            cells.forEach(function(cell,i){cell.animate([from,{transform:'none',filter:'none',opacity:1}],{duration:length*.5,delay:cells.length>1?gap*i:0,easing:easing,fill:'backwards'})});
            later(length+40,finish);
        }
        // A few values on the way, the last ones slower.
        function steps(count,room,change){
            for(var i=1;i<=count;i++)(function(i){later((length-room)*Math.pow(i/count,1.6),function(){change(number.at(i===count?1:ease(i/count)*.98,look==='flip'),i===count)})})(i);
            later(length+60,finish);
        }
        function flip(cell,to){
            var from=cell.getAttribute('data-d');
            if(from===to)return;
            list(cell.querySelectorAll('.b-cn-flap')).forEach(function(node){node.remove()});
            var under=add(cell,'b-cn-flap b-cn-bottom',from),top=add(cell,'b-cn-flap b-cn-top',from),bottom=add(cell,'b-cn-flap b-cn-bottom',to);
            cell.setAttribute('data-d',to);
            top.animate([{transform:'perspective(5em) rotateX(0)'},{transform:'perspective(5em) rotateX(-90deg)'}],{duration:130,easing:'ease-in',fill:'both'});
            bottom.animate([{transform:'perspective(5em) rotateX(90deg)'},{transform:'perspective(5em) rotateX(0)'}],{duration:130,delay:130,easing:'ease-out',fill:'both'}).onfinish=function(){under.remove();top.remove();bottom.remove()};
        }
        function dust(){
            var box=run.getBoundingClientRect(),near=el.getBoundingClientRect(),style=getComputedStyle(run),size=parseFloat(style.fontSize),pad=size,canvas=document.createElement('canvas'),ratio=Math.min(2,window.devicePixelRatio||1);
            var wide=Math.ceil(box.width+pad*2),tall=Math.ceil(box.height+pad*2),pen=canvas.getContext('2d',{willReadFrequently:true}),color=style.color,step=Math.max(2,size*.055),bits=[];
            var accent=getComputedStyle(el).getPropertyValue('--cn-accent').trim();
            canvas.width=wide*ratio;canvas.height=tall*ratio;canvas.className='b-cn-dust b-cn-tmp';
            canvas.style.cssText='left:'+(box.left-near.left-pad)+'px;top:'+(box.top-near.top-pad)+'px;width:'+wide+'px;height:'+tall+'px';
            pen.font=style.fontWeight+' '+size+'px '+style.fontFamily;pen.textBaseline='middle';pen.textAlign='center';
            cells.forEach(function(cell,i){var at=cell.getBoundingClientRect();pen.fillText(signs[i],at.left-box.left+pad+at.width/2,at.top-box.top+pad+at.height/2)});
            var seen=pen.getImageData(0,0,wide,tall).data;
            for(var y=step/2;y<tall;y+=step)for(var x=step/2;x<wide;x+=step)if(seen[(Math.floor(y)*wide+Math.floor(x))*4+3]>120)bits.push({x:x,y:y,a:Math.random()*wide,b:Math.random()*tall,w:Math.random()*.35});
            pen.scale(ratio,ratio);pen.fillStyle=color;
            if(accent){var probe=add(el,'b-cn-probe');probe.style.color=accent;pen.fillStyle=getComputedStyle(probe).color;probe.remove()}
            el.appendChild(canvas);
            draw(length,function(t){
                pen.clearRect(0,0,wide,tall);pen.globalAlpha=Math.min(1,t*3);
                bits.forEach(function(bit){var p=ease(Math.min(1,Math.max(0,(t-bit.w)/.65)));pen.beginPath();pen.arc(bit.a+(bit.x-bit.a)*p,bit.b+(bit.y-bit.b)*p,step*.45,0,7);pen.fill()});
            });
        }
        var moves={
            odometer:function(){reels(function(i){return Math.min(i,3)},function(){return length},function(){return 0},OUT)},
            slot:function(){reels(function(i){return Math.min(i+2,5)},function(i){return length*(.5+.5*(i+1)/digits.length)},function(){return 0},'cubic-bezier(.15,.9,.3,1.04)')},
            roll:function(){var gap=length*.4/Math.max(1,digits.length-1);reels(function(i,same){return same?1:0},function(){return length*.6},function(i){return digits.length>1?gap*i:0},OUT)},
            flip:function(){steps(6,280,function(shown){cells.forEach(function(cell,i){flip(cell,shown[i])})})},
            push:function(){steps(5,300,function(shown){
                var old=run.cloneNode(true),time=Math.min(240,length/6);
                old.classList.add('b-cn-ghost','b-cn-tmp');old.style.left=run.offsetLeft+'px';old.style.top=run.offsetTop+'px';el.appendChild(old);
                paint(shown);
                old.animate([{transform:'none',opacity:1},{transform:'translateY(-80%)',opacity:0}],{duration:time,easing:OUT,fill:'both'}).onfinish=function(){old.remove()};
                run.animate([{transform:'translateY(80%)',opacity:0},{transform:'none',opacity:1}],{duration:time,easing:OUT});
            })},
            pop:function(){
                el.classList.remove('is-armed');
                run.animate([{transform:'scale(.3)',opacity:0},{transform:'scale(1.18)',opacity:1,offset:.6},{transform:'none',opacity:1}],{duration:length*.5,easing:'ease-out'});
                var ping=add(run,'b-cn-ping');
                ping.animate([{transform:'scale(.4)',opacity:.9},{transform:'scale(1.8)',opacity:0}],{duration:length*.7,delay:length*.3,easing:'ease-out',fill:'both'});
                later(length+40,finish);
            },
            blur:function(){enter({transform:'translateY(-70%) scaleY(1.5)',filter:'blur(.2em)',opacity:0},OUT)},
            stagger:function(){enter({transform:'translateY(70%) rotate(-14deg)',filter:'none',opacity:0},BACK)},
            retype:function(){
                cells.forEach(function(cell){cell.style.visibility='hidden'});el.classList.remove('is-armed');
                cells.forEach(function(cell,i){later(length*(i+1)/(cells.length+2),function(){if(i)cells[i-1].classList.remove('is-caret');cell.style.visibility='';cell.classList.add('is-caret')})});
                later(length+300,finish);
            },
            scramble:function(){
                var last=-1;
                draw(length,function(t){
                    var tick=Math.floor(t*length/55),set=t*digits.length;
                    if(tick===last)return;
                    last=tick;
                    digits.forEach(function(cell,i){var loose=i>=set-.5&&t<1;cell.classList.toggle('is-loose',loose);cell.setAttribute('data-d',loose?String(Math.floor(Math.random()*10)):signs[cells.indexOf(cell)])});
                });
            },
            particles:dust
        };
        var hides=['pop','blur','stagger','retype','particles'].indexOf(look)>=0,full0=['odometer','flip','slot','roll','dots','segment'].indexOf(look)>=0;
        if(plain){
            // The final number stays there for who listens to the page.
            said=document.createElement('span');said.className='b-counter-sr';said.textContent=el.parentNode.textContent;
            el.parentNode.parentNode.insertBefore(said,el.parentNode);el.parentNode.setAttribute('aria-hidden','true');
        }
        if(hides)el.classList.add('is-armed');else if(look!=='scramble')paint(number.at(0,full0));
        if(graph)part(line?0:number.share(0));
        if(line)line.classList.add('is-drawing');
        if(badge)badge.style.opacity='0';
        ends.push(finish);
        return function(){
            if(over)return;
            if(moves[look]){moves[look]();return}
            draw(length,function(t){var now=ease(t);paint(number.at(now,full0));part(line?now:number.share(now))});
            if(badge)later(length*.7,function(){badge.style.opacity='';badge.animate([{transform:'scale(.6)',opacity:0},{transform:'none',opacity:1}],{duration:length*.3,easing:BACK})});
        };
    }

    // The old price is struck out, then the new one comes in.
    function drop(old){
        var now=old.parentNode.querySelector('.b-price-value');
        if(!now)return null;
        function finish(){old.classList.remove('is-striking');now.style.opacity=''}
        old.classList.add('is-striking');now.style.opacity='0';ends.push(finish);
        return function(){
            old.animate([{backgroundSize:'0 .1em'},{backgroundSize:'100% .1em'}],{duration:450,delay:350,easing:'ease-out',fill:'both'}).onfinish=function(e){
                finish();e.target.cancel();
                now.animate([{transform:'translateY(-.5em) scale(1.15)',opacity:0},{transform:'none',opacity:1}],{duration:500,easing:BACK});
            };
        };
    }
    function rise(box){
        var el=box.querySelector('.b-rating-value'),signs=Array.from(el.textContent),number=reader(signs,0),full=parseFloat(getComputedStyle(box).getPropertyValue('--r'))||100,own=box.style.getPropertyValue('--r'),over=false;
        function finish(){over=true;el.textContent=signs.join('');if(own)box.style.setProperty('--r',own);else box.style.removeProperty('--r')}
        function show(part){el.textContent=number.at(part).join('');box.style.setProperty('--r',full*part+'%')}
        show(0);ends.push(finish);
        return function(){var start=null;requestAnimationFrame(function frame(now){if(over)return;if(start===null)start=now;var t=Math.min(1,(now-start)/1500);if(t<1){show(ease(t));requestAnimationFrame(frame)}else finish()})};
    }

    var starts=new Map(),seen=new IntersectionObserver(function(entries){entries.forEach(function(entry){if(entry.isIntersecting){seen.unobserve(entry.target);starts.get(entry.target)()}})},{threshold:.5});
    function watch(found,make){found.forEach(function(el){var start=make(el);if(start){starts.set(el,start);seen.observe(el)}})}
    watch(document.querySelectorAll('[data-cms-count]'),counter);
    watch(document.querySelectorAll('[data-cms-drop]'),drop);
    watch(document.querySelectorAll('[data-cms-rise]'),rise);
    // On paper everything shows.
    addEventListener('beforeprint',function(){ends.forEach(function(finish){finish()})});
})();
