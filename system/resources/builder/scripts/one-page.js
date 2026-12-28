// One-page navigation (D-166): marks the dot of the section in the middle of the screen.
(function () {
    var links = Array.prototype.slice.call(document.querySelectorAll('.cms-op a'));
    var parts = links.map(function (link) {
        return document.getElementById(link.getAttribute('href').slice(1));
    });
    var waiting = false;

    function mark() {
        waiting = false;
        var middle = window.innerHeight / 2;
        var at = -1;

        parts.forEach(function (part, index) {
            if (part && part.getBoundingClientRect().top <= middle) at = index;
        });
        links.forEach(function (link, index) {
            if (index === Math.max(0, at)) link.setAttribute('aria-current', 'true');
            else link.removeAttribute('aria-current');
        });
    }

    function soon() {
        if (!waiting) {
            waiting = true;
            requestAnimationFrame(mark);
        }
    }

    window.addEventListener('scroll', soon, { passive: true });
    window.addEventListener('resize', soon);
    mark();
})();
