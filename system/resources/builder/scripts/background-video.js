// The film behind a section, container or block: a file, or a YouTube video (D-166).
// It gets a pause button in every case (WCAG 2.2.2), a sound button when it may be heard,
// and a line to move in it when its controls are on. For "reduce motion" it does not start
// by itself. T is the list of names of the buttons, given by the page.
(function () {
    var calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var PLAY = 'M4 2.5v11l9-5.5z';
    var PAUSE = 'M4 2.5h3v11H4zM9 2.5h3v11H9z';
    var LOUD = 'M2 6h2.5L8 3v10l-3.5-3H2zM10 5a4 4 0 0 1 0 6zM10 2.5a6.5 6.5 0 0 1 0 11v-1.4a5.2 5.2 0 0 0 0-8.2z';
    var QUIET = 'M2 6h2.5L8 3v10l-3.5-3H2zM10 6.2l.9-.9L12.5 6.9l1.6-1.6.9.9L13.4 7.800 15 9.4l-.9.9-1.6-1.6-1.6 1.6-.9-.9 1.6-1.6z';

    function button(bar, run) {
        var b = document.createElement('button');
        b.type = 'button';
        b.addEventListener('click', function (e) {
            // The box around it may be a link.
            e.preventDefault();
            e.stopPropagation();
            run();
        });
        bar.appendChild(b);
        return b;
    }

    function face(b, path, name, text) {
        if (b.getAttribute('aria-label') === name && !text) return;
        b.setAttribute('aria-label', name);
        b.innerHTML = '<svg viewBox="0 0 16 16" aria-hidden="true"><path d="' + path + '"/></svg>';
        if (text) b.appendChild(document.createTextNode(text));
    }

    function group(host) {
        var bar = document.createElement('div');
        bar.className = 'cms-bgv';
        bar.setAttribute('role', 'group');
        bar.setAttribute('aria-label', T[0]);
        host.parentNode.appendChild(bar);
        return bar;
    }

    // The buttons of a film: "film" tells and changes its state, whatever plays it.
    function controls(host, film) {
        var bar = group(host);
        var play = button(bar, function () {
            if (film.playing()) film.pause();
            else film.play();
        });
        var full = host.hasAttribute('data-controls') || film.full;
        var sound = null;
        var line = null;

        if (full || film.sound) {
            sound = button(bar, function () {
                film.mute(!film.muted());
            });
        }

        if (full) {
            line = document.createElement('input');
            line.type = 'range';
            line.min = 0;
            line.max = 1000;
            line.value = 0;
            line.setAttribute('aria-label', T[5]);
            line.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
            });
            line.addEventListener('input', function () {
                film.seek((line.value / 1000) * film.length());
            });
            bar.appendChild(line);
        }

        function draw() {
            face(play, film.playing() ? PAUSE : PLAY, film.playing() ? T[1] : T[2]);
            if (sound) face(sound, film.muted() ? QUIET : LOUD, film.muted() ? T[4] : T[3]);
            if (line && film.length() > 0 && document.activeElement !== line) line.value = Math.round((film.time() / film.length()) * 1000);
        }

        draw();
        return { bar: bar, draw: draw };
    }

    document.querySelectorAll('video[data-cms-bgvideo]').forEach(function (v) {
        var host = v.closest('.b-bg');
        var full = v.hasAttribute('data-controls');
        if (!host) return;

        if (calm) {
            v.autoplay = false;
            v.pause();
            if (!full) return;
        }

        var ui = controls(host, {
            full: full,
            sound: v.hasAttribute('data-sound'),
            playing: function () { return !v.paused && !v.ended; },
            play: function () { v.classList.add('is-on'); v.play(); },
            pause: function () { v.pause(); },
            muted: function () { return v.muted; },
            mute: function (on) { v.muted = on; },
            time: function () { return v.currentTime || 0; },
            length: function () { return isFinite(v.duration) ? v.duration : 0; },
            seek: function (at) { v.currentTime = at; }
        });
        ['play', 'pause', 'ended', 'volumechange', 'timeupdate', 'loadedmetadata'].forEach(function (name) {
            v.addEventListener(name, ui.draw);
        });

        // Most browsers let nothing sound before the visitor has done something: then it goes on muted.
        if (v.hasAttribute('data-sound') && !calm) {
            v.muted = false;
            var tried = v.play();
            if (tried && tried.catch) tried.catch(function () { v.muted = true; v.play().catch(function () {}); });
        }
    });

    var HOME = 'https://www.youtube-nocookie.com';
    var tubes = [];

    document.querySelectorAll('[data-cms-bgtube]').forEach(function (host) {
        var id = host.getAttribute('data-cms-bgtube');
        var once = host.hasAttribute('data-once');
        var frame = null;
        var ui = null;
        var offer = null;
        var now = { state: -1, time: 0, length: 0, muted: true };

        function tell(name, args) {
            if (frame && frame.contentWindow) frame.contentWindow.postMessage(JSON.stringify({ event: 'command', func: name, args: args || [] }), HOME);
        }

        // Nothing goes to YouTube before this button, or the consent to marketing cookies.
        function wait() {
            offer = group(host);
            face(button(offer, function () { start(true); }), PLAY, T[2], T[6]);
        }

        function stop() {
            if (frame) frame.remove();
            if (ui) ui.bar.remove();
            frame = ui = null;
            wait();
        }

        function start(asked) {
            if (frame) return;
            var loud = asked && host.hasAttribute('data-sound');
            var had = offer && offer.contains(document.activeElement);
            if (offer) offer.remove();
            offer = null;
            now = { state: 1, time: 0, length: 0, muted: !loud };
            frame = document.createElement('iframe');
            frame.src = HOME + '/embed/' + id + '?autoplay=1&controls=0&playsinline=1&rel=0&disablekb=1&iv_load_policy=3&enablejsapi=1&mute=' + (loud ? 0 : 1) + (once ? '' : '&loop=1&playlist=' + id) + '&origin=' + encodeURIComponent(location.origin);
            frame.allow = 'autoplay';
            frame.title = T[0];
            frame.tabIndex = -1;
            frame.setAttribute('aria-hidden', 'true');
            frame.addEventListener('load', function () {
                if (frame && frame.contentWindow) frame.contentWindow.postMessage(JSON.stringify({ event: 'listening', id: id, channel: 'widget' }), HOME);
            });
            host.appendChild(frame);
            // Its own title and buttons are not shown while it starts.
            var shown = frame;
            setTimeout(function () { shown.classList.add('is-on'); }, 3000);
            ui = controls(host, {
                sound: host.hasAttribute('data-sound'),
                playing: function () { return now.state === 1 || now.state === 3; },
                play: function () { now.state = 1; tell('playVideo'); ui.draw(); },
                pause: function () { now.state = 2; tell('pauseVideo'); ui.draw(); },
                muted: function () { return now.muted; },
                mute: function (on) { now.muted = on; tell(on ? 'mute' : 'unMute'); ui.draw(); },
                time: function () { return now.time; },
                length: function () { return now.length; },
                seek: function (at) { now.time = at; tell('seekTo', [at, true]); }
            });
            if (had) ui.bar.querySelector('button').focus();
        }

        window.addEventListener('message', function (e) {
            if (!frame || e.origin !== HOME || e.source !== frame.contentWindow) return;
            var said;
            try { said = JSON.parse(e.data); } catch { return; }
            var info = said && said.info;
            if (!info || typeof info !== 'object') return;
            if (typeof info.playerState === 'number') now.state = info.playerState;
            if (typeof info.currentTime === 'number') now.time = info.currentTime;
            if (typeof info.duration === 'number') now.length = info.duration;
            if (typeof info.muted === 'boolean') now.muted = info.muted;
            if (now.state === 1) frame.classList.add('is-on');
            // Played once: the picture under it comes back instead of YouTube's own offers.
            if (now.state === 0 && once) return stop();
            ui.draw();
        });
        wait();
        tubes.push(function () { if (!calm) start(false); });
    });

    // Called by the page once marketing cookies are accepted; that may have been before this script.
    window.cmsBackgroundTubes = function () {
        tubes.forEach(function (start) { start(); });
        tubes = [];
    };

    if (window.cmsTubesMay) window.cmsBackgroundTubes();
})();
