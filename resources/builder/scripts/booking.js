// The bookings (M16.2): the steps of the form change in their place, the fresh parts of a stored page
// are asked for, and the opening hours tell whether it is open now. Without this every step is a page.
(function () {
    var each = function (list, run) { Array.prototype.forEach.call(list, run); };
    var part = function (url) { return url + (url.indexOf('?') < 0 ? '?' : '&') + '_part=1'; };
    var opened = Date.now();

    function show(box, html, focus) {
        box.innerHTML = html;
        box.removeAttribute('aria-busy');
        opened = Date.now();
        if (!focus) return;
        var error = box.querySelector('[aria-invalid=true]');
        var heads = box.querySelectorAll('[data-focus]');
        var target = error || heads[heads.length - 1];
        if (target) target.focus({ preventScroll: true });
        // Back to where the step starts, only when it is out of sight.
        var top = box.getBoundingClientRect().top;
        if (top < 0 || top > innerHeight * 0.8) box.scrollIntoView({ block: 'start' });
    }

    function load(box, url, focus) {
        box.setAttribute('aria-busy', 'true');
        fetch(part(url), { headers: { Accept: 'text/html' }, credentials: 'same-origin' }).then(function (answer) {
            if (!answer.ok) throw 0;
            return answer.text();
        }).then(function (html) { show(box, html, focus); }).catch(function () {
            if (focus) location.href = url;
            else box.removeAttribute('aria-busy');
        });
    }

    each(document.querySelectorAll('[data-cms-booking]'), function (box) {
        var first = box.getAttribute('data-cms-booking');
        if (first) load(box, first, false);

        box.addEventListener('click', function (event) {
            var link = event.target.closest('a[href]');
            if (!link || event.metaKey || event.ctrlKey || event.shiftKey || link.target || link.origin !== location.origin) return;
            var here = new URL(link.href);
            // The form's own steps, and the months of the calendar; from the calendar a day opens the form.
            var steps = here.pathname.endsWith('/foglalas') && box.querySelector('.b-bk-frame');
            var months = here.pathname.endsWith('/foglalas/naptar');
            if (!steps && !months) return;
            event.preventDefault();
            load(box, link.href, true);
        });

        box.addEventListener('submit', function (event) {
            var form = event.target;
            if (!form.matches('.b-bk-form')) return;
            event.preventDefault();
            var button = event.submitter || form.querySelector('[type=submit]');
            form.elements._elapsed.value = Date.now() - opened;
            var data = new FormData(form);
            if (button && button.name) data.append(button.name, button.value);
            if (button) button.disabled = true;
            box.setAttribute('aria-busy', 'true');
            fetch(part(form.action), { method: 'POST', body: data, credentials: 'same-origin' }).then(function (answer) {
                if ((answer.headers.get('Content-Type') || '').indexOf('json') > 0) return answer.json().then(function (go) { location.href = go.url; });
                return answer.text().then(function (html) { show(box, html, true); });
            }).catch(function () {
                box.removeAttribute('aria-busy');
                if (button) button.disabled = false;
                form.submit();
            });
        });
    });

    function hours() {
        var now = Date.now() / 1000;
        each(document.querySelectorAll('.b-bk-hours'), function (box) {
            var open = JSON.parse(box.dataset.open).filter(function (time) { return time[0] <= now && now < time[1]; })[0];
            var line = box.querySelector('.b-bk-now');
            line.hidden = false;
            line.toggleAttribute('data-open', !!open);
            line.textContent = open ? box.dataset.now.replace('{time}', open[2].replace(/^0/, '')) : box.dataset.shut;
            // Which day it is there, not where the visitor is.
            var day = new Date().toLocaleDateString('en-US', { weekday: 'short', timeZone: box.dataset.zone });
            var index = String(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].indexOf(day) + 1);
            each(box.querySelectorAll('tr'), function (row) { row.classList.toggle('is-today', row.dataset.day === index); });
        });
    }
    hours();
    setInterval(hours, 30000);
})();
