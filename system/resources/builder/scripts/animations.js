// How an element comes in when it scrolls into view: itself, its children
// one after the other, or its text piece by piece. Played once, nothing of
// it stays on the element.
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

    function show(el) {
        var type = el.getAttribute('data-cms-animate'), delay = parseInt(el.getAttribute('data-cms-delay'), 10) || 0;
        var gap = parseInt(el.getAttribute('data-cms-stagger'), 10) || 0, last = delay, split = el.cmsSplit;

        if (still.matches) {
            finish(el);
            return;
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
        }
        // The start is drawn before the change, or nothing would move.
        el.getBoundingClientRect();
        el.classList.add('is-in');
        if (!el.hasAttribute('data-cms-repeat')) {
            setTimeout(function () {
                finish(el);
            }, last + ms(getComputedStyle(el).getPropertyValue('--a-time') || '1s') + 200);
        }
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
        el.classList.remove('is-split', 'is-in');
        el.removeAttribute('data-cms-animate');
    }

    var watch = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            var el = entry.target;
            if (entry.isIntersecting) {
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
            document.querySelectorAll('[data-cms-animate]').forEach(function (el) {
                watch.observe(el);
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
