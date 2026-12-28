// The audio element (D-172): its own buttons on the browser's player. Without
// this script, or when the file cannot be played, the browser's own one is there.
(function(){
    var all=[],rates=[1,1.25,1.5,1.75,2,.75];
    function clock(seconds){
        if(!isFinite(seconds))return'–:––';
        var s=Math.max(0,Math.floor(seconds)),h=Math.floor(s/3600),m=Math.floor(s/60)%60,rest=('0'+s%60).slice(-2);
        return h?h+':'+('0'+m).slice(-2)+':'+rest:m+':'+rest;
    }
    document.querySelectorAll('[data-cms-audio]').forEach(function(box){
        var audio=box.querySelector('audio'),ui=box.querySelector('.b-audio-ui');
        if(!audio||!ui)return;
        var play=ui.querySelector('.b-audio-play'),seek=ui.querySelector('.b-audio-seek'),now=ui.querySelector('.b-audio-now'),whole=ui.querySelector('.b-audio-all'),speed=ui.querySelector('.b-audio-speed'),rate=0,held=false;
        all.push(audio);
        audio.controls=false;ui.hidden=false;
        function show(){
            var at=held?+seek.value:audio.currentTime;
            now.textContent=clock(at);whole.textContent=clock(audio.duration);
            if(isFinite(audio.duration)){seek.max=Math.floor(audio.duration);if(!held)seek.value=Math.floor(at)}
            seek.setAttribute('aria-valuetext',clock(at)+' / '+clock(audio.duration));
        }
        function state(){
            var on=!audio.paused&&!audio.ended;
            box.classList.toggle('is-playing',on);
            play.setAttribute('aria-label',play.getAttribute(on?'data-pause':'data-play'));
        }
        function start(){var p=audio.play();if(p&&p.catch)p.catch(function(){state()})}
        function by(seconds){audio.currentTime=Math.max(0,Math.min(audio.currentTime+seconds,isFinite(audio.duration)?audio.duration:audio.currentTime+seconds))}
        play.addEventListener('click',function(){if(audio.paused)start();else audio.pause()});
        ui.querySelectorAll('.b-audio-skip').forEach(function(button){button.addEventListener('click',function(){by(+button.getAttribute('data-by'))})});
        seek.addEventListener('input',function(){held=true;show()});
        seek.addEventListener('change',function(){held=false;audio.currentTime=+seek.value;show()});
        if(speed)speed.addEventListener('click',function(){
            rate=(rate+1)%rates.length;audio.playbackRate=rates[rate];
            var text=String(rates[rate]).replace('.',(1.5).toLocaleString(document.documentElement.lang||'en').charAt(1))+'×';
            speed.textContent=text;speed.setAttribute('aria-label',speed.getAttribute('data-label')+': '+text);
        });
        audio.addEventListener('play',function(){
            // One at a time.
            all.forEach(function(other){if(other!==audio)other.pause()});
            var media=navigator.mediaSession,title=box.querySelector('.b-audio-title'),artist=box.querySelector('.b-audio-artist'),cover=box.querySelector('.b-audio-cover');
            if(media&&window.MediaMetadata){
                media.metadata=new MediaMetadata({title:title?title.textContent:document.title,artist:artist?artist.textContent:'',artwork:cover?[{src:cover.src}]:[]});
                media.setActionHandler('play',start);media.setActionHandler('pause',function(){audio.pause()});
                media.setActionHandler('seekbackward',function(){by(-15)});media.setActionHandler('seekforward',function(){by(15)});
            }
        });
        ['play','pause','ended'].forEach(function(name){audio.addEventListener(name,state)});
        ['loadedmetadata','durationchange','timeupdate','seeked'].forEach(function(name){audio.addEventListener(name,show)});
        function fail(){audio.controls=true;ui.hidden=true}
        audio.addEventListener('error',fail);
        if(audio.error)fail();
        show();state();
        if(audio.hasAttribute('data-autoplay'))start();
    });
})()
