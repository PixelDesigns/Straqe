// The spots of light behind a box (D-201): a pause button where they move by themselves
// (WCAG 2.2.2), one in each section, which stops them on the whole page; or they lean after
// the mouse. For "reduce motion" they stand still, by base.css alone. T holds the names of the
// button, given by the page.
(function () {
    var root = document.documentElement;
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    var served = [], buttons = [];
    function draw() {
        var off = root.classList.contains('cms-lights-off');
        buttons.forEach(function (b) {
            b.setAttribute('aria-label', T[off ? 1 : 0]);
            b.innerHTML = '<svg viewBox="0 0 16 16" aria-hidden="true"><path d="' + (off ? 'M4 2.5v11l9-5.5z' : 'M4 2.5h3v11H4zM9 2.5h3v11H9z') + '"/></svg>';
        });
    }
    document.querySelectorAll('[data-cms-lights=drift]').forEach(function (lights) {
        var box = lights.parentNode, section = box.closest('section') || box;
        // Not inside a link: a button there could not be reached.
        while (box.closest('a')) box = box.closest('a').parentNode;
        if (served.indexOf(section) >= 0) return;
        served.push(section);
        if (getComputedStyle(box).position === 'static') box.style.position = 'relative';
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'cms-lights-pause';
        b.addEventListener('click', function () {
            root.classList.toggle('cms-lights-off');
            draw();
        });
        box.appendChild(b);
        buttons.push(b);
    });
    draw();

    var leaning = document.querySelectorAll('[data-cms-lights=pointer]'), waiting = false;
    if (leaning.length && window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
        window.addEventListener('pointermove', function (e) {
            if (waiting) return;
            waiting = true;
            requestAnimationFrame(function () {
                waiting = false;
                leaning.forEach(function (lights) {
                    lights.style.setProperty('--x', ((e.clientX / window.innerWidth - 0.5) * 30).toFixed(1));
                    lights.style.setProperty('--y', ((e.clientY / window.innerHeight - 0.5) * 30).toFixed(1));
                });
            });
        }, { passive: true });
    }
})();
