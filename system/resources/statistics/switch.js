// "Do not count my visits" (the cookie list): kept in this browser, as the
// visitor asked for it.
(function () {
    var K = 'cms_stat_off';
    function off() {
        try {
            return !!localStorage.getItem(K);
        } catch {
            return false;
        }
    }
    document.querySelectorAll('[data-cms-stat-off]').forEach(function (b) {
        function draw() {
            b.textContent = b.getAttribute(off() ? 'data-on' : 'data-off');
        }
        b.hidden = false;
        draw();
        b.addEventListener('click', function () {
            try {
                if (off()) localStorage.removeItem(K);
                else localStorage.setItem(K, '1');
            } catch {}
            draw();
        });
    });
})();
