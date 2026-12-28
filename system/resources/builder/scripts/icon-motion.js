// Icons that move (D-172): their lines drawn, or the whole icon once. The page
// has the finished icon; nothing runs for who asked for less motion.
(function(){
    if(!('IntersectionObserver' in window)||!Element.prototype.animate||window.matchMedia('(prefers-reduced-motion: reduce)').matches)return;
    var BOUNCE='linear(0,.063,.25,.563,1 36.4%,.812,.75,.813,1 72.7%,.953,.938,.953,1 90.9%,.984,1)';
    var WHOLE={
        pop:[{scale:'0',opacity:0},{scale:'1.15',opacity:1,offset:.7},{scale:'1',opacity:1}],
        bounce:[{translate:'0 0'},{translate:'0 -35%',offset:.3},{translate:'0 0',offset:.55},{translate:'0 -14%',offset:.75},{translate:'0 0'}],
        swing:[{rotate:'0deg'},{rotate:'16deg',offset:.2},{rotate:'-12deg',offset:.45},{rotate:'7deg',offset:.7},{rotate:'-3deg',offset:.87},{rotate:'0deg'}],
        spin:[{rotate:'0deg'},{rotate:'360deg'}],
        beat:[{scale:'1'},{scale:'1.2',offset:.2},{scale:'1',offset:.4},{scale:'1.2',offset:.6},{scale:'1'}],
        slide:[{translate:'-60% 0',opacity:0},{translate:'0 0',opacity:1}]
    };
    function lines(svg,order,ms,wait,ease){
        var shapes=[].slice.call(svg.querySelectorAll('path,line,polyline,polygon,circle,ellipse,rect')),n=shapes.length,box=svg.viewBox.baseVal,thin=(box&&box.width?box.width:24)/32;
        return shapes.map(function(shape,i){
            var long=0;
            try{long=shape.getTotalLength()}catch{return null}
            if(!long)return null;
            var each=order==='together'||n<2?ms:order==='one'?ms/n:ms/2,after=order==='together'||n<2?0:order==='one'?i*ms/n:i*(ms/2)/(n-1);
            // A round line end would show as a dot before its line is drawn: hence the opacity.
            var from={strokeDasharray:long+' '+long,strokeDashoffset:long,strokeOpacity:0},soon={strokeOpacity:1,offset:.02},to={strokeDasharray:long+' '+long,strokeDashoffset:0,strokeOpacity:1};
            var surface=shape.getAttribute('fill')==='currentColor';
            if(surface){
                from.fillOpacity=0;to.fillOpacity=0;to.offset=.75;
                if(shape.hasAttribute('data-surface'))[from,to].forEach(function(frame){frame.stroke='currentColor';frame.strokeWidth=thin});
            }
            var last={strokeDasharray:long+' '+long,strokeDashoffset:0,strokeOpacity:shape.hasAttribute('data-surface')?0:1,fillOpacity:1};
            if(shape.hasAttribute('data-surface')){last.stroke='currentColor';last.strokeWidth=thin}
            return shape.animate(surface?[from,soon,to,last]:[from,soon,to],{duration:Math.max(1,each),delay:wait+after,easing:ease,fill:'backwards'});
        }).filter(Boolean);
    }
    document.querySelectorAll('[data-cms-icon]').forEach(function(icon){
        var what=icon.firstElementChild;
        if(!what)return;
        var kind=icon.getAttribute('data-cms-icon'),start=icon.getAttribute('data-start'),ms=+icon.getAttribute('data-ms')||1200,wait=+icon.getAttribute('data-wait')||0,ease=icon.getAttribute('data-ease')||'ease';
        if(ease==='bounce')ease=window.CSS&&CSS.supports('transition-timing-function',BOUNCE)?BOUNCE:'ease-out';
        var svg=what.matches('svg')?what:null,moves;
        if(kind==='draw'){
            // An uploaded picture without readable lines simply appears.
            moves=svg?lines(svg,icon.getAttribute('data-order'),ms,wait,ease):[what.animate([{opacity:0},{opacity:1}],{duration:ms,delay:wait,easing:ease,fill:'backwards'})];
        }else if(WHOLE[kind]){
            moves=[what.animate(WHOLE[kind],{duration:ms,delay:wait,easing:ease,fill:'backwards'})];
        }else return;
        function rest(){moves.forEach(function(move){move.pause();move.currentTime=0})}
        function run(){moves.forEach(function(move){move.currentTime=0;move.play()})}
        if(start==='load')return;
        if(start==='hover'){
            moves.forEach(function(move){move.cancel()});
            var area=icon.closest('a,button')||icon;
            var go=function(){if(!moves.some(function(move){return move.playState==='running'}))run()};
            area.addEventListener('pointerenter',go);area.addEventListener('focusin',go);
            return;
        }
        rest();
        var again=icon.hasAttribute('data-again');
        new IntersectionObserver(function(found,watch){
            found.forEach(function(one){
                if(one.intersectionRatio>=.5){run();if(!again)watch.disconnect()}
                else if(again&&!one.isIntersecting)rest();
            });
        },{threshold:[0,.5]}).observe(icon);
    });
})()
