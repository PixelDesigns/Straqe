// The events (M16.1): what is over and what is on, the days, the filter, the carousel, the month.
// Everything is readable without this; the times are compared on the visitor's clock, so stored pages stay right.
(function () {
    var each = function (list, run) { Array.prototype.forEach.call(list, run); };
    var make = function (tag, name, text) {
        var node = document.createElement(tag);
        if (name) node.className = name;
        if (text) node.textContent = text;
        return node;
    };
    var button = function (text, run, name) {
        var node = make('button', name || 'b-ev-tool', text);
        node.type = 'button';
        node.addEventListener('click', run);
        return node;
    };
    var two = function (number) { return (number < 10 ? '0' : '') + number; };
    var lang = document.documentElement.lang || 'en';

    function mark(node, name, text) {
        if (node.classList.contains(name)) return;
        node.classList.remove('is-live', 'is-over');
        each(node.querySelectorAll('.b-ev-mark'), function (old) { old.remove(); });
        if (!name) return;
        node.classList.add(name);
        (node.querySelector('.b-ev-time') || node).append(make('span', 'b-ev-mark', text));
    }

    function tick() {
        var now = Date.now() / 1000;
        each(document.querySelectorAll('[data-cms-events] .b-ev-program'), function (program) {
            each(program.querySelectorAll('.b-ev-slot[data-start]'), function (slot) {
                var over = +slot.dataset.end <= now;
                if (over) mark(slot, 'is-over', program.dataset.over);
                else if (+slot.dataset.start <= now) mark(slot, 'is-live', program.dataset.live);
            });
        });
        // An upcoming event that ended goes from a page stored earlier.
        each(document.querySelectorAll('.b-ev-list[data-which="upcoming"]'), function (list) {
            var left = 0;
            each(list.children, function (item) {
                if (+item.dataset.end <= now) { item.hidden = true; item.dataset.gone = ''; } else left++;
            });
            var empty = list.parentNode.querySelector('.b-ev-empty');
            if (!left && empty) empty.hidden = false;
        });
    }

    function program(wrap) {
        var box = wrap.querySelector('.b-ev-program');
        if (!box) return;
        var layout = wrap.dataset.layout, area = box.querySelector('.b-ev-days');
        var days = [].slice.call(box.querySelectorAll('.b-ev-day')), slots = [].slice.call(box.querySelectorAll('.b-ev-slot'));
        var picked = '', limit = +wrap.dataset.more || 0, day = -1, more;

        function draw() {
            var shown = 0, rest = 0;
            slots.forEach(function (slot) {
                var fits = !picked || slot.dataset.track === picked || slot.dataset.badge === picked;
                if (fits && limit && shown >= limit) { fits = false; rest++; }
                if (fits) shown++;
                slot.hidden = !fits;
            });
            days.forEach(function (item, index) {
                item.hidden = (day >= 0 && index !== day) || !item.querySelector('.b-ev-slot:not([hidden])');
            });
            if (more) more.hidden = !rest;
        }

        // The days as tabs, in the grid.
        if (layout === 'grid' && days.length > 1) {
            var tabs = make('div', 'b-ev-tools'), buttons = [];
            tabs.setAttribute('role', 'tablist');
            tabs.setAttribute('aria-label', box.dataset.days);
            var show = function (index, focus) {
                day = index;
                buttons.forEach(function (tab, at) {
                    tab.setAttribute('aria-selected', String(at === index));
                    tab.tabIndex = at === index ? 0 : -1;
                });
                if (focus) buttons[index].focus();
                draw();
            };
            var today = new Date(), first = 0;
            today = today.getFullYear() + '-' + two(today.getMonth() + 1) + '-' + two(today.getDate());
            days.forEach(function (item, index) {
                var id = box.id || (box.id = 'ev-' + Math.random().toString(36).slice(2, 8));
                var tab = button(item.dataset.name, function () { show(index); });
                tab.setAttribute('role', 'tab');
                tab.id = id + '-tab-' + index;
                item.id = id + '-day-' + index;
                tab.setAttribute('aria-controls', item.id);
                item.setAttribute('role', 'tabpanel');
                item.setAttribute('aria-labelledby', tab.id);
                var name = item.querySelector('.b-ev-day-name');
                if (name) name.hidden = true;
                if (item.dataset.day === today) first = index;
                buttons.push(tab);
                tabs.append(tab);
            });
            tabs.addEventListener('keydown', function (event) {
                var last = days.length - 1;
                var to = { ArrowRight: day === last ? 0 : day + 1, ArrowLeft: day === 0 ? last : day - 1, Home: 0, End: last }[event.key];
                if (to !== undefined) { event.preventDefault(); show(to, true); }
            });
            area.before(tabs);
            show(first);
        }

        if (wrap.hasAttribute('data-filter')) {
            var names = [];
            slots.forEach(function (slot) {
                [slot.dataset.track, slot.dataset.badge].forEach(function (name) { if (name && names.indexOf(name) < 0) names.push(name); });
            });
            if (names.length > 1) {
                var tools = make('div', 'b-ev-tools');
                tools.setAttribute('role', 'group');
                tools.setAttribute('aria-label', box.dataset.filter);
                [''].concat(names).forEach(function (name) {
                    var item = button(name || box.dataset.all, function () {
                        picked = name;
                        each(tools.children, function (other) { other.setAttribute('aria-pressed', String(other === item)); });
                        draw();
                    });
                    item.setAttribute('aria-pressed', String(!name));
                    tools.append(item);
                });
                area.before(tools);
            }
        }

        if (limit && slots.length > limit) {
            var foot = make('div', 'b-ev-foot'), step = limit;
            more = button(box.dataset.more, function () {
                var next = slots.filter(function (slot) { return slot.hidden; })[0];
                limit += step;
                draw();
                if (next) { next.tabIndex = -1; next.focus(); }
            });
            foot.append(more);
            area.after(foot);
        }

        draw();

        if (layout === 'carousel') {
            var arrows = make('div', 'b-ev-foot');
            var calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
            var turn = function (way) { return function () { area.scrollBy({ left: way * area.clientWidth * 0.9, behavior: calm ? 'auto' : 'smooth' }); }; };
            var back = button('←', turn(-1)), on = button('→', turn(1));
            back.setAttribute('aria-label', box.dataset.prev);
            on.setAttribute('aria-label', box.dataset.next);
            var ends = function () {
                back.disabled = area.scrollLeft < 4;
                on.disabled = area.scrollLeft + area.clientWidth > area.scrollWidth - 4;
            };
            area.tabIndex = 0;
            area.setAttribute('role', 'group');
            area.addEventListener('scroll', ends, { passive: true });
            addEventListener('resize', ends);
            arrows.append(back, on);
            area.after(arrows);
            // It opens at what is on or comes next.
            var next = slots.filter(function (slot) { return slot.dataset.end && !slot.classList.contains('is-over'); })[0];
            if (next && next !== slots[0]) area.scrollLeft = next.offsetLeft - area.offsetLeft;
            ends();
        }
    }

    function list(wrap) {
        var items = wrap.querySelector('.b-ev-list');
        if (!items) return;

        if (wrap.dataset.layout === 'month') return month(wrap, items);

        var limit = +wrap.dataset.limit || 0;
        if (limit && wrap.hasAttribute('data-more') && items.querySelectorAll(':scope > :not([hidden])').length > limit) {
            var foot = make('div', 'b-ev-foot'), step = limit;
            var all = [].slice.call(items.querySelectorAll(':scope > :not([hidden])'));
            var more = button(items.dataset.more, function () {
                var from = limit;
                limit += step;
                draw();
                var link = all[from] && all[from].querySelector('a');
                if (link) link.focus();
            });
            var draw = function () {
                all.forEach(function (item, index) { item.style.display = index < limit ? 'flex' : 'none'; });
                more.hidden = limit >= all.length;
            };
            foot.append(more);
            items.after(foot);
            draw();
        }
    }

    function month(wrap, items) {
        var events = [].slice.call(items.children).filter(function (item) { return item.dataset.from; });
        var now = new Date(), today = now.getFullYear() + '-' + two(now.getMonth() + 1) + '-' + two(now.getDate());
        var from = events.reduce(function (least, item) { return item.dataset.from < least ? item.dataset.from : least; }, today).slice(0, 7);
        var to = events.reduce(function (most, item) { return item.dataset.to > most ? item.dataset.to : most; }, today).slice(0, 7);
        var shown = today.slice(0, 7);
        var box = make('div', 'b-ev-month'), head = make('div', 'b-ev-month-head'), name = make('p', 'b-ev-month-name'), table = make('table');
        name.setAttribute('aria-live', 'polite');
        var move = function (way) {
            return function () {
                var date = new Date(+shown.slice(0, 4), +shown.slice(5) - 1 + way, 1);
                shown = date.getFullYear() + '-' + two(date.getMonth() + 1);
                draw();
            };
        };
        var back = button('←', move(-1)), on = button('→', move(1));
        back.setAttribute('aria-label', items.dataset.prev);
        on.setAttribute('aria-label', items.dataset.next);
        head.append(back, name, on);
        box.append(head, table);
        items.before(box);

        function draw() {
            var year = +shown.slice(0, 4), index = +shown.slice(5) - 1;
            var title = new Date(year, index, 1).toLocaleDateString(lang, { year: 'numeric', month: 'long' });
            name.textContent = title;
            back.disabled = shown <= from;
            on.disabled = shown >= to;
            table.textContent = '';
            table.setAttribute('aria-label', title);
            var row = table.createTHead().insertRow();
            for (var i = 0; i < 7; i++) {
                // 1 January 2024 was a Monday.
                var date = new Date(2024, 0, 1 + i), th = make('th', '', date.toLocaleDateString(lang, { weekday: 'short' }));
                th.scope = 'col';
                th.abbr = date.toLocaleDateString(lang, { weekday: 'long' });
                row.append(th);
            }
            var body = table.createTBody(), start = (new Date(year, index, 1).getDay() + 6) % 7, count = new Date(year, index + 1, 0).getDate();
            for (var cell = 0; cell < Math.ceil((start + count) / 7) * 7; cell++) {
                if (cell % 7 === 0) row = body.insertRow();
                var day = new Date(year, index, cell - start + 1), key = day.getFullYear() + '-' + two(day.getMonth() + 1) + '-' + two(day.getDate());
                var td = row.insertCell();
                td.className = (day.getMonth() !== index ? 'is-out ' : '') + (key === today ? 'is-today' : '');
                if (key === today) td.setAttribute('aria-current', 'date');
                td.append(make('span', 'b-ev-num', String(day.getDate())));
                events.forEach(function (item) {
                    if (item.dataset.from > key || item.dataset.to < key) return;
                    var source = item.querySelector('.b-ev-title a'), link = make('a', 'off' in item.dataset ? 'is-off' : '', (item.dataset.from === key && item.dataset.time ? item.dataset.time + ' ' : '') + source.textContent);
                    link.href = source.href;
                    link.title = source.textContent;
                    td.append(link);
                });
            }
            // Under it the events of the month, whole.
            events.forEach(function (item) { item.hidden = item.dataset.from.slice(0, 7) > shown || item.dataset.to.slice(0, 7) < shown; });
        }

        draw();
    }

    function live(box) {
        var data = JSON.parse(box.querySelector('script').textContent), texts = data.texts;
        var on = box.querySelector('.b-ev-live-now'), next = box.querySelector('.b-ev-live-next'), left = box.querySelector('.b-ev-live-left');
        var link = function (label, session) {
            var a = make('a', '', session.title), node = document.createDocumentFragment();
            a.href = data.url;
            node.append(label + ': ', a, session.who ? ' – ' + session.who : '');
            return node;
        };
        var was = '';
        function draw() {
            var now = Date.now() / 1000;
            var current = data.sessions.filter(function (s) { return s.from <= now && now < s.to; });
            var coming = data.sessions.filter(function (s) { return s.from > now; })[0];
            var is = current.map(function (s) { return s.from + s.title; }).join() + '|' + (coming ? coming.from : '');
            if (is !== was) {
                was = is;
                on.hidden = !current.length;
                on.textContent = '';
                current.forEach(function (session, index) { if (index) on.append(make('br')); on.append(link(texts.now, session)); });
                next.textContent = '';
                if (coming) next.append(link(texts.next, coming), ', ' + coming.when);
                else if (!current.length) next.textContent = texts.over;
                next.hidden = !coming && current.length > 0;
            }
            left.hidden = !coming;
            if (!coming) return;
            var seconds = Math.max(0, Math.floor(coming.from - now)), days = Math.floor(seconds / 86400);
            left.textContent = texts.left + ': ' + (days ? days + ' ' + texts.days + ' ' : '') + two(Math.floor(seconds / 3600) % 24) + ':' + two(Math.floor(seconds / 60) % 60) + ':' + two(seconds % 60);
        }
        draw();
        setInterval(draw, 1000);
    }

    tick();
    setInterval(tick, 30000);
    each(document.querySelectorAll('[data-cms-events]'), function (wrap) { program(wrap); list(wrap); });
    each(document.querySelectorAll('.b-ev-live'), live);
    // A calendar menu closes when something else is clicked, or with Escape.
    var close = function (keep) { each(document.querySelectorAll('.b-ev-calendar[open]'), function (menu) { if (menu !== keep) menu.open = false; }); };
    document.addEventListener('click', function (event) { close(event.target.closest && event.target.closest('.b-ev-calendar')); });
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape') close(null); });
})();
