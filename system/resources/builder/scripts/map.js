// The map (D-172): nothing is asked from Google or OpenStreetMap before the
// button (GDPR). The address of the map is put together here, only for the
// three services known.
(function(){
    var POINT=/^-?\d+(?:\.\d+)?,-?\d+(?:\.\d+)?$/;
    function address(kind,q,zoom,view){
        if(kind==='mymaps')return'https://www.google.com/maps/d/embed?mid='+q;
        if(kind==='osm'){
            if(!POINT.test(q))return'';
            var at=q.split(','),lat=+at[0],lon=+at[1],wide=360/Math.pow(2,zoom||16)*1.5,high=wide/2*Math.cos(lat*Math.PI/180);
            return'https://www.openstreetmap.org/export/embed.html?bbox='+[lon-wide/2,lat-high/2,lon+wide/2,lat+high/2].map(function(n){return n.toFixed(6)}).join('%2C')+'&layer=mapnik&marker='+lat+'%2C'+lon;
        }
        return'https://www.google.com/maps?q='+q+(zoom?'&z='+zoom:'')+(view==='satellite'?'&t=k':'')+'&output=embed';
    }
    document.querySelectorAll('[data-cms-map]').forEach(function(button){
        var map=button.closest('.b-map'),box=button.closest('.b-map-frame'),kind=button.getAttribute('data-cms-map'),q=button.getAttribute('data-q'),name=button.getAttribute('data-cms-title')||'',frame=null;
        var places=[].slice.call(map.querySelectorAll('[data-cms-place]')).filter(function(place){
            if(kind!=='osm'||POINT.test(place.getAttribute('data-cms-place')))return true;
            // Without a point this map cannot show it.
            var plain=document.createElement('strong');plain.className=place.className;plain.textContent=place.textContent;place.replaceWith(plain);return false;
        });
        function draw(){
            var to=address(kind,q,+button.getAttribute('data-zoom')||0,button.getAttribute('data-view'));
            if(!to)return;
            if(!frame){
                frame=document.createElement('iframe');frame.referrerPolicy='no-referrer';frame.allowFullscreen=true;
                box.textContent='';box.classList.add('is-loaded');box.appendChild(frame);
            }
            frame.title=name;frame.src=to;
        }
        function pick(place){
            places.forEach(function(one){var on=one===place;one.setAttribute('aria-pressed',on?'true':'false');one.closest('.b-map-place').classList.toggle('is-current',on)});
            q=place.getAttribute('data-cms-place');if(kind==='mymaps')kind='google';
            name=(button.getAttribute('data-cms-title')||'')+': '+place.textContent;
        }
        places.forEach(function(place){place.addEventListener('click',function(){
            pick(place);
            // Before the button nothing loads: the place only gets chosen.
            if(frame)draw();else{var shown=box.querySelector('.b-map-address');if(shown)shown.textContent=place.textContent;button.focus()}
        })});
        if(!q&&places.length)pick(places[0]);
        if(!q){button.hidden=true;return}
        button.addEventListener('click',function(){draw();if(frame)frame.focus()});
    });
})()
