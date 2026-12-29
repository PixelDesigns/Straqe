// The documents (M18): search, filters, order, groups, ticking for a ZIP, the preview, what is new or expired,
// and the documents of whoever is signed in. "texts" comes from the page (element-scripts). The list can be read and downloaded from without this.
(function () {
    var each = function (list, run) { Array.prototype.forEach.call(list, run); };
    var make = function (tag, name, text) {
        var node = document.createElement(tag);
        if (name) node.className = name;
        if (text) node.textContent = text;
        return node;
    };
    var fill = function (text, values) { return text.replace(/\{(\w+)\}/g, function (all, key) { return key in values ? values[key] : all; }); };
    var plain = function (text) { return text.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); };
    var two = function (number) { return (number < 10 ? '0' : '') + number; };
    var date = function (moment) { return moment.getFullYear() + '-' + two(moment.getMonth() + 1) + '-' + two(moment.getDate()); };
    var lang = document.documentElement.lang || 'en';
    var now = new Date(), today = date(now), month = date(new Date(now.getFullYear(), now.getMonth(), now.getDate() - 30));
    var serial = 0;

    function mark(area) {
        each(area.querySelectorAll('.b-doc-badges'), function (line) {
            if (line.dataset.done) return;
            line.dataset.done = '1';
            if (line.dataset.until && line.dataset.until < today) line.append(make('strong', 'b-doc-badge is-expired', texts.expired));
            else if (line.dataset.released > month) line.append(make('strong', 'b-doc-badge is-fresh', texts.fresh));
        });
    }

    // A PDF in a window over the page; where the browser cannot show one (most phones) the link opens it by itself.
    function preview(event) {
        var link = event.target.closest && event.target.closest('.b-doc-view');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || navigator.pdfViewerEnabled === false || window.matchMedia('(max-width:48rem),(pointer:coarse)').matches || !window.HTMLDialogElement) return;
        event.preventDefault();
        var dialog = make('dialog', 'b-doc-dialog'), box = make('div'), head = make('header');
        var close = make('button', 'b-doc-tool', texts.close), frame = make('iframe');
        close.type = 'button';
        frame.src = link.href;
        frame.title = link.dataset.title;
        dialog.setAttribute('aria-label', link.dataset.title);
        head.append(make('strong', '', link.dataset.title), close);
        box.append(head, frame);
        dialog.append(box);
        close.addEventListener('click', function () { dialog.close(); });
        dialog.addEventListener('click', function (inside) { if (inside.target === dialog) dialog.close(); });
        dialog.addEventListener('close', function () { dialog.remove(); link.focus(); });
        document.body.append(dialog);
        dialog.showModal();
        close.focus();
    }

    function library(wrap) {
        var box = wrap.querySelector('.b-doc-library'), list = box && box.querySelector('.b-doc-list');
        if (!list || box.dataset.ready) return;
        box.dataset.ready = '1';
        var none = box.querySelector('.b-doc-none'), step = +wrap.dataset.limit || 0, limit = step, items = [], picked = {}, chosen = { q: '' };
        var tools = make('div', 'b-doc-tools'), count = make('p', 'b-doc-count'), foot = make('div', 'b-doc-foot');
        var number = ++serial, prefix = number > 1 ? 'd' + number + '-' : 'd-';
        var more = make('button', 'b-doc-tool', texts.more), pack = make('a', 'b-button b-doc-pack');
        more.type = 'button';
        pack.hidden = true;
        pack.rel = 'nofollow';
        count.setAttribute('role', 'status');
        box.insertBefore(tools, list);
        box.insertBefore(count, list);
        foot.append(more, pack);
        box.append(foot);

        var facets = { category: 'category', kind: 'kind', language: 'languages', year: 'date' };
        var of = function (item, name) {
            var value = item.dataset[facets[name]] || '';
            return name === 'year' ? (value ? [value.slice(0, 4)] : []) : (value ? value.split('|') : []);
        };

        function read() {
            items = [].slice.call(list.querySelectorAll('.b-doc'));
            items.forEach(function (item) {
                if (item.found === undefined) item.found = plain(item.dataset.search || '');
                if ('pick' in wrap.dataset && !item.classList.contains('is-locked') && !item.querySelector('.b-doc-pick')) {
                    var tick = make('input', 'b-doc-pick'), name = item.querySelector('.b-doc-title').textContent;
                    tick.type = 'checkbox';
                    tick.setAttribute('aria-label', fill(texts.pick, { title: name }));
                    tick.addEventListener('change', function () {
                        if (tick.checked) picked[item.dataset.id] = 1; else delete picked[item.dataset.id];
                        packed();
                    });
                    item.prepend(tick);
                }
            });
        }

        function packed() {
            var ids = Object.keys(picked);
            pack.hidden = !ids.length;
            pack.href = box.dataset.zip + '?d=' + ids.join(',');
            pack.textContent = fill(texts.zip, { count: ids.length });
        }

        function field(name, text, control) {
            var label = make('label', name);
            label.append(make('span', '', text), control);
            tools.append(label);
            return control;
        }

        function controls() {
            tools.textContent = '';
            if ('search' in wrap.dataset) {
                var input = field('b-doc-find', texts.search, make('input'));
                input.type = 'search';
                input.value = chosen.q || '';
                input.addEventListener('input', function () { chosen.q = input.value; limit = step; draw(); });
            }
            if ('filters' in wrap.dataset) {
                Object.keys(facets).forEach(function (name) {
                    var values = {};
                    items.forEach(function (item) { of(item, name).forEach(function (value) { values[value] = 1; }); });
                    values = Object.keys(values).sort(function (a, b) { return name === 'year' ? b - a : a.localeCompare(b, lang); });
                    // One choice is none.
                    if (values.length < 2) { delete chosen[name]; return; }
                    var select = make('select');
                    select.append(new Option(texts.any, ''));
                    values.forEach(function (value) { select.append(new Option(value, value)); });
                    select.value = chosen[name] || '';
                    if (!select.value) delete chosen[name];
                    select.addEventListener('change', function () { chosen[name] = select.value; limit = step; draw(); });
                    field('b-doc-by', texts[name], select);
                });
                var order = make('select');
                order.append(new Option(texts.sort_name, 'title'), new Option(texts.sort_new, 'new'));
                order.value = chosen.order || wrap.dataset.order;
                order.addEventListener('change', function () { chosen.order = order.value; draw(); });
                field('b-doc-by', texts.sort, order);
            }
            tools.hidden = !tools.children.length;
        }

        function address() {
            // The view can be sent to somebody: it stands in the address of the page.
            var url = new URL(location.href);
            ['q', 'category', 'kind', 'language', 'year', 'order'].forEach(function (name) {
                if (chosen[name] && !(name === 'order' && chosen[name] === wrap.dataset.order)) url.searchParams.set(prefix + name, chosen[name]);
                else url.searchParams.delete(prefix + name);
            });
            if (url.href !== location.href && window.history.replaceState) history.replaceState(history.state, '', url);
        }

        function draw() {
            var asked = plain(chosen.q || '').split(/\s+/).filter(Boolean), order = chosen.order || wrap.dataset.order;
            items.sort(function (a, b) {
                var name = a.querySelector('.b-doc-title').textContent.localeCompare(b.querySelector('.b-doc-title').textContent, lang);
                return order === 'new' ? (b.dataset.date || '').localeCompare(a.dataset.date || '') || name : name;
            });
            var fits = items.filter(function (item) {
                return asked.every(function (word) { return item.found.indexOf(word) >= 0; }) &&
                    ['category', 'kind', 'language', 'year'].every(function (name) { return !chosen[name] || of(item, name).indexOf(chosen[name]) >= 0; });
            });
            if ('grouped' in wrap.dataset) {
                var group = function (item) { return of(item, 'category')[0] || ''; };
                // Those without one at the end.
                fits.sort(function (a, b) { return !group(a) - !group(b) || group(a).localeCompare(group(b), lang); });
            }
            var shown = limit ? fits.slice(0, limit) : fits;
            each(box.querySelectorAll('.b-doc-group,.b-doc-list.is-part'), function (node) { node.remove(); });
            items.forEach(function (item) { item.hidden = shown.indexOf(item) < 0; });
            list.append.apply(list, fits.concat(items.filter(function (item) { return fits.indexOf(item) < 0; })));
            if ('grouped' in wrap.dataset) grouped(shown);
            count.textContent = fill(texts.found, { count: fits.length });
            count.hidden = tools.hidden;
            none.hidden = fits.length > 0;
            more.hidden = shown.length === fits.length;
            address();
        }

        function grouped(shown) {
            var last = null, part = null;
            shown.forEach(function (item) {
                var name = (item.dataset.category || '').split('|')[0] || texts.other;
                if (name !== last) {
                    part = make('ul', 'b-doc-list is-part');
                    part.setAttribute('role', 'list');
                    box.insertBefore(make('h2', 'b-doc-group', name), none);
                    box.insertBefore(part, none);
                    last = name;
                }
                part.append(item);
            });
        }

        more.addEventListener('click', function () {
            var before = box.querySelectorAll('.b-doc:not([hidden])').length;
            limit += step;
            draw();
            var next = box.querySelectorAll('.b-doc:not([hidden])')[before], link = next && next.querySelector('a');
            if (link) link.focus();
        });

        var query = new URL(location.href).searchParams;
        ['q', 'category', 'kind', 'language', 'year', 'order'].forEach(function (name) { if (query.get(prefix + name)) chosen[name] = query.get(prefix + name); });
        read();
        controls();
        draw();

        // The page is stored for everybody: what is only for this visitor comes by itself.
        if (box.dataset.more && window.fetch) {
            fetch(box.dataset.more, { credentials: 'same-origin' }).then(function (answer) { return answer.ok ? answer.text() : ''; }).then(function (html) {
                if (!html) return;
                // The part of a product with only closed documents waited for this.
                var waiting = box.closest('[data-wait]');
                if (waiting) waiting.hidden = false;
                var part = document.createElement('template');
                part.innerHTML = html;
                each([].slice.call(part.content.querySelectorAll('.b-doc')), function (item) {
                    var old = box.querySelector('.b-doc[data-id="' + item.dataset.id + '"]');
                    if (old) old.remove();
                    list.append(item);
                });
                items.forEach(function (item) { if (item.isConnected) list.append(item); });
                mark(list);
                read();
                controls();
                draw();
            }).catch(function () {});
        }
    }

    mark(document);
    each(document.querySelectorAll('[data-cms-documents]'), library);
    document.addEventListener('click', preview);
})();
