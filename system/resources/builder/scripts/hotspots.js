// The points of a picture (D-172): the browser opens and closes their boxes
// (popover); this puts a box beside its point, and opens it under the mouse too
// where that was asked for.
(function(){
    if(!HTMLElement.prototype.showPopover)return;
    document.querySelectorAll('[data-cms-hotspots]').forEach(function(root){
        var hover=root.getAttribute('data-cms-hotspots')==='hover';
        root.querySelectorAll('.b-hotspot-box').forEach(function(box){
            var point=box.parentElement,dot=point.querySelector('.b-hotspot-dot'),wait=null,byMouse=false;
            function open(){return box.matches(':popover-open')}
            function place(){
                var at=dot.getBoundingClientRect(),wide=document.documentElement.clientWidth,high=document.documentElement.clientHeight,gap=10;
                var w=box.offsetWidth,h=box.offsetHeight,below=at.bottom+gap,above=at.top-gap-h;
                box.style.left=Math.max(8,Math.min(at.left+at.width/2-w/2,wide-w-8))+'px';
                box.style.top=(below+h<=high||above<8?Math.min(below,Math.max(8,high-h-8)):above)+'px';
            }
            box.style.margin='0';box.style.inset='auto';
            box.addEventListener('beforetoggle',function(e){if(e.newState==='open')box.style.visibility='hidden'});
            box.addEventListener('toggle',function(e){
                var on=e.newState==='open';
                window[on?'addEventListener':'removeEventListener']('scroll',place,{passive:true,capture:true});
                window[on?'addEventListener':'removeEventListener']('resize',place);
                if(on)place();else byMouse=false;
                box.style.visibility='';
            });
            if(!hover)return;
            function enter(e){if(e.pointerType!=='mouse')return;clearTimeout(wait);if(!open()){byMouse=true;box.showPopover()}}
            function leave(){clearTimeout(wait);wait=setTimeout(function(){if(byMouse&&open()&&!box.contains(document.activeElement))box.hidePopover()},250)}
            [dot,box].forEach(function(part){part.addEventListener('pointerenter',enter);part.addEventListener('pointerleave',leave)});
            // A click on a point already open under the mouse keeps it open.
            dot.addEventListener('click',function(e){if(byMouse&&open()){e.preventDefault();byMouse=false}});
        });
    });
})()
