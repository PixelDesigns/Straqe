// How an element comes in when it scrolls into view: itself, its children
// one after the other, or its text piece by piece. Played once, nothing of
// it stays on the element. In a scene (D-176) the pieces inside follow each
// other in their given order; a scene tied to the scrolling is motion.js's.
(function () {
    var still = window.matchMedia('(prefers-reduced-motion: reduce)');
    var steps = { lines: 120, words: 40, letters: 20 };
    // A long row of pieces starts within this time altogether.
    var CASCADE = 900;

    function ms(value) {
        return parseFloat(value) * (value.endsWith('ms') ? 1 : 1000) || 0;
    }

    function wait(node, time) {
        node.style.transitionDelay = node.style.animationDelay = time + 'ms';
    }

    // As the browser computed it: the tempo of the design is in it.
    function time(node) {
        var style = getComputedStyle(node);
        return Math.max(ms(style.transitionDuration.split(',')[0]), ms(style.animationDuration.split(',')[0]));
    }

    // The steps of a scene in their order; those without a number after them, as they stand on the page.
    window.cmsSteps = function (scene) {
        return [].filter.call(scene.querySelectorAll('[data-cms-animate]'), function (el) {
            return el.parentElement.closest('[data-cms-scene]') === scene;
        }).map(function (el, index) {
            return { el: el, at: (parseInt(el.getAttribute('data-cms-order'), 10) || 1000) * 1000 + index };
        }).sort(function (a, b) {
            return a.at - b.at;
        }).map(function (step) {
            return step.el;
        });
    };
    // When a step begins, by the one before it and by the end of all so far.
    window.cmsNext = function (el, before, end) {
        var when = el.getAttribute('data-cms-when');
        return !before ? 0 : when === 'with' ? before.from : when === 'after' ? end : before.from + (before.to - before.from) * 0.4;
    };

    function scene(el) {
        var before = null, end = 0;
        window.cmsSteps(el).forEach(function (step) {
            step.removeAttribute('data-cms-repeat');
            before = show(step, window.cmsNext(step, before, end));
            end = Math.max(end, before.to);
        });
    }

    function show(el, from) {
        var type = el.getAttribute('data-cms-animate'), delay = (from || 0) + (parseInt(el.getAttribute('data-cms-delay'), 10) || 0);
        var gap = parseInt(el.getAttribute('data-cms-stagger'), 10) || 0, last = delay, split = el.cmsSplit;

        if (still.matches) {
            finish(el);
            return { from: 0, to: 0 };
        }
        if (steps[type]) {
            split = el.cmsSplit = split || window.cmsSplit(el, type);
            el.classList.add('is-split');
            var order = split.order(), count = Math.max.apply(null, [0].concat(order));
            var step = count ? Math.min(steps[type], CASCADE / count) : 0;
            split.units.forEach(function (unit, index) {
                wait(unit, Math.round(delay + order[index] * step));
            });
            last += count * step;
        } else if (gap) {
            [].forEach.call(el.children, function (child, index) {
                wait(child, delay + index * gap);
                last = delay + index * gap;
            });
        } else if (from) {
            wait(el, delay);
        }
        // The start is drawn before the change, or nothing would move.
        el.getBoundingClientRect();
        el.classList.add('is-in');
        var to = last + time(split ? split.units[0] || el : gap ? el.firstElementChild || el : el);
        if (!el.hasAttribute('data-cms-repeat')) {
            setTimeout(function () {
                finish(el);
            }, to + 200);
        }
        return { from: delay, to: to };
    }

    function finish(el) {
        if (el.cmsSplit) {
            el.cmsSplit.restore();
            el.cmsSplit = null;
        }
        if (el.hasAttribute('data-cms-stagger')) {
            [].forEach.call(el.children, function (child) {
                child.style.transitionDelay = child.style.animationDelay = '';
            });
        }
        el.style.transitionDelay = el.style.animationDelay = '';
        el.classList.remove('is-split', 'is-in');
        el.removeAttribute('data-cms-animate');
    }

    var watch = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            var el = entry.target;
            if (entry.isIntersecting && el.hasAttribute('data-cms-scene')) {
                watch.unobserve(el);
                scene(el);
            } else if (entry.isIntersecting) {
                if (!el.hasAttribute('data-cms-repeat')) {
                    watch.unobserve(el);
                }
                show(el);
            } else if (el.hasAttribute('data-cms-repeat')) {
                el.classList.remove('is-in');
            }
        });
    }, { threshold: 0, rootMargin: '0px 0px -8% 0px' });

    // The lines of a text are known once its font is there.
    var begun = false;
    function begin() {
        if (!begun) {
            begun = true;
            document.querySelectorAll('[data-cms-scene]').forEach(function (el) {
                var play = el.getAttribute('data-cms-scene');
                if (play === 'load') {
                    scene(el);
                } else if (play === 'enter') {
                    watch.observe(el);
                }
            });
            document.querySelectorAll('[data-cms-animate]').forEach(function (el) {
                if (el.parentElement.closest('[data-cms-scene]')) {
                    return;
                }
                if (el.getAttribute('data-cms-start') === 'load') {
                    show(el);
                }
                if (el.getAttribute('data-cms-start') !== 'load' || el.hasAttribute('data-cms-repeat')) {
                    watch.observe(el);
                }
            });
        }
    }
    if (document.fonts && document.fonts.status === 'loading' && document.querySelector('[data-cms-animate=lines]')) {
        void document.fonts.ready.then(begin);
        setTimeout(begin, 1500);
    } else {
        begin();
    }
})();
