// The reading progress bar: how far the page (or its content) has been read, tied to the scrolling.
(function () {
    var bars = [].slice.call(document.querySelectorAll('[data-cms-reading]')), waiting = false;
    var main = document.getElementById('cms-main');

    bars.forEach(function (bar) {
        // Fixed to the window: a header that slides away must not take it along.
        if (bar.getAttribute('data-place') !== 'inline' && bar.closest('[data-cms-sticky]')) {
            document.body.appendChild(bar);
        }
    });

    function draw() {
        waiting = false;
        var y = window.scrollY, view = window.innerHeight, page = document.documentElement.scrollHeight - view;
        bars.forEach(function (bar) {
            var from = 0, to = page;
            if (bar.getAttribute('data-cms-reading') === 'content' && main) {
                var top = main.getBoundingClientRect().top + y;
                // Done when the end of the content is on the screen.
                to = Math.min(page, top + main.offsetHeight - view);
                from = to > top ? top : 0;
            }
            var done = to <= from ? 1 : Math.max(0, Math.min(1, (y - from) / (to - from)));
            bar.style.setProperty('--read', done.toFixed(4));
        });
    }

    function ask() {
        if (!waiting) {
            waiting = true;
            window.requestAnimationFrame(draw);
        }
    }

    draw();
    window.addEventListener('scroll', ask, { passive: true });
    window.addEventListener('resize', ask);
    window.addEventListener('load', ask);
})();
