// The content slides element (D-143). Without it every layout reads as it is:
// rows scroll by themselves, tiles stand, steps and tabs show under each
// other. It adds the arrows, the dots, turning by itself, opening one at a
// time, the tabs, the deck and the moving logos. Whatever moves has a pause
// button and stands still for "reduce motion".
(function () {
    var calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var ONE_OPEN = ['steps', 'panels', 'folds'];

    function list(nodes) {
        return Array.prototype.slice.call(nodes);
    }

    function make(tag, name, parent) {
        var node = document.createElement(tag);
        node.className = name;
        if (parent) parent.appendChild(node);
        return node;
    }

    function button(name, label, sign, parent, act) {
        var node = make('button', name, parent);
        node.type = 'button';
        node.setAttribute('aria-label', label || '');
        node.textContent = sign;
        node.addEventListener('click', act);
        return node;
    }

    // Turns by itself while nobody is busy with it, it is on the screen and not paused.
    function player(root, slides, next) {
        var seconds = parseInt(root.getAttribute('data-autoplay'), 10) || 0;
        var films = list(root.querySelectorAll('.b-cs-media video'));
        var state = { paused: false, over: false, focus: false, seen: !window.IntersectionObserver };
        var timer = null;
        var active = null;
        var auto = seconds > 0 && !calm && slides.length > 1;

        function turning() {
            return auto && !state.paused && !state.over && !state.focus && state.seen && !document.hidden;
        }

        function update() {
            clearTimeout(timer);
            var on = turning();
            var film = active && active.querySelector('.b-cs-media video');
            films.forEach(function (video) {
                var plays = !calm && !state.paused && state.seen && !document.hidden && (!active || video === film);
                if (plays && video.paused) {
                    video.muted = true;
                    var started = video.play();
                    if (started) {
                        started.then(function () { video.classList.add('is-on'); }).catch(function () {});
                    }
                } else if (!plays && !video.paused) {
                    video.pause();
                }
            });
            root.classList.toggle('is-running', auto);
            root.classList.toggle('is-held', !on);
            if (!on) return;
            // A film is seen to its end.
            var time = film && film.duration > 1 && film.duration < 120 ? film.duration - film.currentTime : seconds;
            root.style.setProperty('--cs-time', time + 's');
            timer = setTimeout(function () { next(); }, time * 1000);
        }

        root.addEventListener('mouseenter', function () { state.over = true; update(); });
        root.addEventListener('mouseleave', function () { state.over = false; update(); });
        root.addEventListener('focusin', function (event) {
            state.focus = event.target.matches(':focus-visible');
            update();
        });
        root.addEventListener('focusout', function () { state.focus = false; update(); });
        document.addEventListener('visibilitychange', update);
        films.forEach(function (video) { video.addEventListener('loadedmetadata', update); });
        if (window.IntersectionObserver) {
            new IntersectionObserver(function (entries) {
                state.seen = entries[entries.length - 1].isIntersecting;
                update();
            }, { threshold: 0.2 }).observe(root);
        }

        return {
            show: function (slide) {
                active = slide;
                films.forEach(function (video) {
                    if (!slide.contains(video)) return;
                    try { video.currentTime = 0; } catch { /* not loaded yet */ }
                });
                update();
            },
            // Only where something moves: turning, a film, the slow zoom.
            pause: function (nav) {
                if (calm || !(auto || films.length || root.hasAttribute('data-zoom'))) return;
                var stop = button('b-cs-step', root.getAttribute('data-pause'), '❚❚', nav, function () {
                    state.paused = !state.paused;
                    stop.setAttribute('aria-pressed', String(state.paused));
                    stop.textContent = state.paused ? '▶' : '❚❚';
                    root.classList.toggle('is-paused', state.paused);
                    update();
                });
                stop.setAttribute('aria-pressed', 'false');
            },
            auto: auto
        };
    }

    // Arrows and dots under the row; "count" pages, "go" to one of them.
    function controls(root, play, go, step) {
        var nav = make('div', 'b-cs-nav', null);
        var dots = root.hasAttribute('data-dots') ? make('div', 'b-cs-dots', nav) : null;
        var prev = null;
        var next = null;
        if (root.hasAttribute('data-arrows')) {
            prev = button('b-cs-step', root.getAttribute('data-prev'), '←', nav, function () { step(-1); });
            next = button('b-cs-step', root.getAttribute('data-next'), '→', nav, function () { step(1); });
        }
        play.pause(nav);
        root.appendChild(nav);
        return function (at, count, round) {
            nav.hidden = count < 2 && !nav.querySelector('[aria-pressed]');
            if (dots && dots.children.length !== count) {
                dots.textContent = '';
                for (var i = 0; i < count; i++) {
                    (function (page) {
                        button('b-cs-dot', page + 1 + ' / ' + count, '', dots, function () { go(page); });
                    })(i);
                }
            }
            if (dots) {
                list(dots.children).forEach(function (dot, i) {
                    if (i === at) dot.setAttribute('aria-current', 'true');
                    else dot.removeAttribute('aria-current');
                });
            }
            if (prev) {
                prev.disabled = !round && at === 0;
                next.disabled = !round && at === count - 1;
            }
        };
    }

    function number(slides) {
        slides.forEach(function (slide, i) {
            slide.setAttribute('role', 'group');
            slide.setAttribute('aria-label', i + 1 + ' / ' + slides.length);
        });
    }

    // One slide, or a few, at a time: scrolled sideways, or fading into each other.
    function row(root, track, slides) {
        var fade = root.getAttribute('data-effect') === 'fade' && slides.length > 1;
        var at = -1;
        var wait = null;
        var play = player(root, slides, function () { step(1); });
        var mark = controls(root, play, go, step);

        function offset(slide) {
            return slide.offsetLeft - slides[0].offsetLeft;
        }

        function perPage() {
            // The centred row shows its neighbours too, but goes one by one.
            if (slides.length < 2 || fade || root.getAttribute('data-cs') === 'slide-peek') return 1;
            return Math.max(1, Math.round(track.clientWidth / Math.max(1, offset(slides[1]))));
        }

        function pages() {
            return Math.ceil(slides.length / perPage());
        }

        function current() {
            if (fade) return Math.max(0, at);
            if (track.scrollLeft > 0 && track.scrollLeft + track.clientWidth >= track.scrollWidth - 2) return pages() - 1;
            var best = 0;
            slides.forEach(function (slide, i) {
                if (Math.abs(offset(slide) - track.scrollLeft) < Math.abs(offset(slides[best]) - track.scrollLeft)) best = i;
            });
            return Math.min(pages() - 1, Math.round(best / perPage()));
        }

        function show(page) {
            var first = page * perPage();
            slides.forEach(function (slide, i) {
                slide.classList.toggle('is-active', i >= first && i < first + perPage());
                if (fade) slide.inert = i !== page;
            });
            mark(page, pages(), play.auto);
            if (page !== at) {
                at = page;
                play.show(slides[Math.min(first, slides.length - 1)]);
            }
        }

        function go(page) {
            if (fade) show(page);
            else track.scrollTo({ left: offset(slides[Math.min(page * perPage(), slides.length - 1)]), behavior: calm ? 'auto' : 'smooth' });
        }

        function step(by) {
            go((current() + by + pages()) % pages());
        }

        root.classList.toggle('is-fade', fade);
        if (!fade) {
            track.tabIndex = 0;
            track.setAttribute('role', 'group');
            track.setAttribute('aria-label', root.getAttribute('aria-label') || '');
            track.addEventListener('scroll', function () {
                clearTimeout(wait);
                wait = setTimeout(function () { show(current()); }, 80);
            }, { passive: true });
        }
        window.addEventListener('resize', function () { show(current()); });
        number(slides);
        show(0);
        return function (slide) { go(Math.floor(slides.indexOf(slide) / perPage())); };
    }

    // Steps, panels and folds: one is open, its heading is the button that opens it.
    function oneOpen(root, track, slides, layout) {
        var at = -1;
        var size = layout === 'panels' && slides.length > 3 ? 3 : slides.length;
        var play = player(root, slides, function () { open((at + 1) % slides.length); });
        var nav = layout === 'panels' ? controls(root, play, turn, function (by) { turn(Math.floor(at / size) + by); }) : null;
        var toggles = slides.map(function (slide, i) {
            var body = slide.querySelector('.b-cs-body');
            var heading = body.querySelector('.b-cs-heading') || body.insertBefore(make('p', 'b-cs-heading', null), body.firstChild);
            var toggle = make('button', 'b-cs-toggle', null);
            toggle.type = 'button';
            if (heading.childNodes.length) while (heading.firstChild) toggle.appendChild(heading.firstChild);
            else toggle.setAttribute('aria-label', i + 1 + ' / ' + slides.length);
            heading.appendChild(toggle);
            list(body.children).forEach(function (part) {
                if (part.classList.contains('b-cs-more')) part.classList.add('is-folded');
            });
            if (layout === 'steps' && play.auto) make('span', 'b-cs-bar', body);
            toggle.addEventListener('click', function () { open(i); });
            // Pointing at a panel is enough, with a mouse.
            if (layout === 'panels') {
                slide.addEventListener('pointerenter', function (event) { if (event.pointerType === 'mouse') open(i); });
            }
            return toggle;
        });

        function turn(page) {
            var count = Math.ceil(slides.length / size);
            open(((page + count) % count) * size);
        }

        function open(i) {
            if (i === at) return;
            at = i;
            var page = Math.floor(i / size);
            slides.forEach(function (slide, k) {
                slide.classList.toggle('is-active', k === i);
                slide.hidden = Math.floor(k / size) !== page;
                toggles[k].setAttribute('aria-expanded', String(k === i));
            });
            if (nav) nav(page, Math.ceil(slides.length / size), true);
            play.show(slides[i]);
        }

        if (!nav) {
            var bar = make('div', 'b-cs-nav', null);
            play.pause(bar);
            if (bar.children.length) root.appendChild(bar);
        }
        open(0);
        return function (slide) { open(slides.indexOf(slide)); };
    }

    // Real tabs, named by the small caption of the slides (or their heading).
    function tabs(root, track, slides, n) {
        var at = -1;
        var bar = make('div', 'b-cs-tabs', null);
        var play = player(root, slides, function () { open((at + 1) % slides.length); });
        bar.setAttribute('role', 'tablist');
        bar.setAttribute('aria-label', root.getAttribute('aria-label') || '');
        root.insertBefore(bar, track);
        var buttons = slides.map(function (slide, i) {
            var name = slide.querySelector('.b-cs-kicker') || slide.querySelector('.b-cs-heading');
            var tab = button('b-cs-tab', '', name ? name.textContent : String(i + 1), bar, function () { open(i); });
            tab.removeAttribute('aria-label');
            tab.id = 'cs-tab-' + n + '-' + i;
            tab.setAttribute('role', 'tab');
            slide.id = slide.id || 'cs-panel-' + n + '-' + i;
            tab.setAttribute('aria-controls', slide.id);
            slide.setAttribute('role', 'tabpanel');
            slide.setAttribute('aria-labelledby', tab.id);
            slide.tabIndex = 0;
            if (play.auto) make('span', 'b-cs-bar', tab);
            return tab;
        });

        function open(i, focus) {
            at = i;
            slides.forEach(function (slide, k) {
                slide.hidden = k !== i;
                slide.classList.toggle('is-active', k === i);
                buttons[k].classList.toggle('is-active', k === i);
                buttons[k].setAttribute('aria-selected', String(k === i));
                buttons[k].tabIndex = k === i ? 0 : -1;
            });
            bar.scrollTo({ left: buttons[i].offsetLeft - bar.offsetLeft - 24, behavior: calm ? 'auto' : 'smooth' });
            if (focus) buttons[i].focus();
            play.show(slides[i]);
        }

        bar.addEventListener('keydown', function (event) {
            var to = { ArrowRight: at + 1, ArrowLeft: at - 1, Home: 0, End: slides.length - 1 }[event.key];
            if (to === undefined) return;
            event.preventDefault();
            open((to + slides.length) % slides.length, true);
        });
        var nav = make('div', 'b-cs-nav', null);
        play.pause(nav);
        if (nav.children.length) root.appendChild(nav);
        open(0);
        return function (slide) { open(slides.indexOf(slide)); };
    }

    // A pile of cards: the front one goes aside, the next comes up.
    function deck(root, track, slides) {
        var at = -1;
        var play = player(root, slides, function () { open(at + 1); });
        var mark = controls(root, play, open, function (by) { open(at + by); });

        function open(i) {
            var left = slides[at];
            var forward = i > at;
            at = (i + slides.length) % slides.length;
            slides.forEach(function (slide, k) {
                var place = (k - at + slides.length) % slides.length;
                slide.classList.remove('is-leaving');
                slide.setAttribute('data-at', String(place));
                slide.classList.toggle('is-active', place === 0);
                slide.inert = place !== 0;
            });
            if (left && left !== slides[at] && forward && !calm) {
                left.classList.add('is-leaving');
                setTimeout(function () { left.classList.remove('is-leaving'); }, 500);
            }
            mark(at, slides.length, true);
            play.show(slides[at]);
        }

        number(slides);
        open(0);
        return function (slide) { open(slides.indexOf(slide)); };
    }

    // The logos glide in one or two rows; the copies are for the eye only.
    function logos(root, track, slides) {
        if (calm || slides.length < 2) return;
        var lanes = Math.min(slides.length, parseInt(root.getAttribute('data-rows'), 10) || 1);
        var speed = { slow: 25, normal: 45, fast: 80 }[root.getAttribute('data-speed')] || 45;
        var rows = [];
        for (var i = 0; i < lanes; i++) rows.push(make('div', 'b-cs-lane', null));
        slides.forEach(function (slide, k) { rows[k % lanes].appendChild(slide); });
        rows.forEach(function (lane) { track.appendChild(lane); });
        root.classList.add('is-moving');

        function start() {
            rows.forEach(function (lane, k) {
                var own = slides.filter(function (slide, s) { return s % lanes === k; });
                list(lane.children).forEach(function (child) { if (own.indexOf(child) < 0) child.remove(); });
                var gap = parseFloat(getComputedStyle(lane).columnGap) || 0;
                var width = lane.scrollWidth + gap;
                if (width < 40) return;
                for (var turn = Math.ceil(track.clientWidth / width); turn > 0; turn--) {
                    own.forEach(function (slide) {
                        var copy = slide.cloneNode(true);
                        copy.setAttribute('aria-hidden', 'true');
                        copy.removeAttribute('id');
                        copy.inert = true;
                        lane.appendChild(copy);
                    });
                }
                lane.style.setProperty('--cs-shift', width + 'px');
                lane.style.setProperty('--cs-time', width / speed + 's');
                var back = root.hasAttribute('data-reverse') !== (root.hasAttribute('data-alternate') && k % 2 === 1);
                lane.toggleAttribute('data-back', back);
            });
        }

        // The width of the pictures is known when they are there.
        var images = list(track.querySelectorAll('img'));
        images.forEach(function (image) { image.loading = 'eager'; });
        void Promise.all(images.map(function (image) {
            return new Promise(function (done) {
                if (image.complete) done();
                else image.onload = image.onerror = function () { done(); };
            });
        })).then(start);
        var nav = make('div', 'b-cs-nav', root);
        var stop = button('b-cs-step', root.getAttribute('data-pause'), '❚❚', nav, function () {
            var paused = root.classList.toggle('is-paused');
            stop.setAttribute('aria-pressed', String(paused));
            stop.textContent = paused ? '▶' : '❚❚';
        });
        stop.setAttribute('aria-pressed', 'false');
    }

    // The details of an icon card open over the page.
    function details(root) {
        if (!window.HTMLDialogElement) return;
        list(root.querySelectorAll('.b-cs-detail')).forEach(function (box) {
            var opener = box.querySelector('summary');
            opener.setAttribute('role', 'button');
            opener.addEventListener('click', function (event) {
                event.preventDefault();
                var dialog = make('dialog', 'b-cs-dialog', document.body);
                var heading = box.parentNode.querySelector('.b-cs-heading');
                dialog.setAttribute('aria-label', heading ? heading.textContent : opener.getAttribute('aria-label'));
                button('b-cs-dialog-close', root.getAttribute('data-close'), '×', dialog, function () { dialog.close(); });
                if (heading) dialog.appendChild(heading.cloneNode(true));
                dialog.appendChild(box.querySelector('.b-cs-detail-body').cloneNode(true));
                dialog.addEventListener('click', function (click) { if (click.target === dialog) dialog.close(); });
                dialog.addEventListener('close', function () { dialog.remove(); opener.focus(); });
                dialog.showModal();
            });
        });
    }

    list(document.querySelectorAll('[data-cms-slides]')).forEach(function (root, n) {
        var track = root.querySelector('.b-cs-track');
        var slides = list(track.children).filter(function (child) { return child.classList.contains('b-content-slide'); });
        var layout = root.getAttribute('data-cs');
        var show = null;
        if (!slides.length) return;
        details(root);
        if (layout === 'logo-wall') {
            logos(root, track, slides);
            return;
        }
        if (layout.indexOf('tiles-') === 0) {
            // Nothing turns; the films of the tiles play, with a pause button.
            var tiles = player(root, slides, function () {});
            var nav = make('div', 'b-cs-nav', null);
            tiles.pause(nav);
            if (nav.children.length) root.appendChild(nav);
            return;
        }
        root.classList.add('is-live');
        if (ONE_OPEN.indexOf(layout) > -1) show = oneOpen(root, track, slides, layout);
        else if (layout === 'topic-tabs') show = tabs(root, track, slides, n);
        else if (layout === 'deck') show = deck(root, track, slides);
        else show = row(root, track, slides);

        // A link to a slide (its CSS id, given in the builder) opens it.
        function follow() {
            var target = null;
            try { target = location.hash.length > 1 && document.getElementById(decodeURIComponent(location.hash.slice(1))); } catch { return; }
            var slide = target && slides.filter(function (one) { return one === target; })[0];
            if (slide) show(slide);
        }
        window.addEventListener('hashchange', follow);
        root.addEventListener('click', function (event) {
            var link = event.target.closest && event.target.closest('a[href^="#"]');
            if (link && link.getAttribute('href') === location.hash) follow();
        });
        follow();
    });
})();
