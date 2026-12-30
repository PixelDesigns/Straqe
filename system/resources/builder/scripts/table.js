// Tables (D-183): the rows in the order of a column, and a search in them. Where the rows are cards, the names
// of the columns are not there to press, so a list of the same orders stands above. "texts" comes from the page.
(function () {
    var each = function (list, run) { Array.prototype.forEach.call(list, run); };
    var plain = function (text) { return text.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/\s+/g, ' ').trim(); };
    var lang = document.documentElement.lang || 'en';
    var order = new Intl.Collator(lang, { numeric: true, sensitivity: 'base' });

    function day(text) {
        var found = text.match(/^(\d{4})\s?[.\-/]\s?(\d{1,2})\s?[.\-/]\s?(\d{1,2})\b/);
        return found ? found[1] * 10000 + found[2] * 100 + +found[3] : null;
    }

    // "1 250 Ft", "12,5%", "1.250,50 €": one number with words around it.
    function number(text) {
        var found = text.replace(/\s+/g, '').replace(/\u2212/g, '-').match(/^[^0-9]*?(-?)([0-9][0-9.,]*)[^0-9]*$/);
        if (!found) return null;
        var digits = found[2].replace(/[.,]+$/, ''), marks = digits.replace(/[0-9]/g, ''), last = marks.slice(-1), point = '';
        if (marks.length > 1 && marks[0] !== last) point = last;
        else if (marks.length === 1 && !(/^[1-9]\d{0,2}[.,]\d{3}$/.test(digits) && last === (lang.slice(0, 2) === 'en' ? ',' : '.'))) point = last;
        var at = point ? digits.lastIndexOf(point) : digits.length;
        return +(found[1] + digits.slice(0, at).replace(/[.,]/g, '') + '.' + digits.slice(at + 1) + '0');
    }

    each(document.querySelectorAll('[data-cms-table]'), function (box) {
        var table = box.querySelector('table'), body = table && table.tBodies[0];
        if (!body || box.hasAttribute('data-ready')) return;
        box.setAttribute('data-ready', '');
        var does = box.getAttribute('data-cms-table').split(' '), rows = Array.prototype.slice.call(body.rows);
        var tools = box.querySelector('.b-tb-tools'), scroll = box.querySelector('.b-tb-scroll');
        var heads = does.indexOf('sort') < 0 ? [] : Array.prototype.slice.call(table.tHead.rows[0].cells);
        var column = -1, down = false, words = [], select = null, status = document.createElement('p');
        status.className = 'b-tb-status';
        status.setAttribute('role', 'status');
        scroll.after(status);

        var said = rows.map(function (row) { return Array.prototype.map.call(row.cells, function (cell) { return cell.textContent.trim(); }); });
        var found = rows.map(function (row, at) { return plain(said[at].join(' ')); });

        function show() {
            var list = rows.map(function (row, at) { return at; }).filter(function (at) { return words.every(function (word) { return found[at].indexOf(word) >= 0; }); });
            if (column >= 0) {
                var read = [day, number].filter(function (one) { return said.every(function (row) { return !row[column] || one(row[column]) !== null; }); })[0];
                list.sort(function (a, b) {
                    var x = said[a][column] || '', y = said[b][column] || '';
                    // What is empty stands last either way.
                    if (!x || !y) return x ? -1 : y ? 1 : a - b;
                    var by = read ? read(x) - read(y) : order.compare(x, y);
                    return (down ? -by : by) || a - b;
                });
            }
            body.replaceChildren.apply(body, list.map(function (at) { return rows[at]; }));
            heads.forEach(function (head, at) {
                if (at === column) head.setAttribute('aria-sort', down ? 'descending' : 'ascending');
                else head.removeAttribute('aria-sort');
            });
            if (select) select.value = column < 0 ? '' : column + (down ? 'd' : 'a');
            status.textContent = !words.length ? '' : list.length ? texts.found.replace('{count}', list.length) : texts.none;
        }

        if (heads.length) {
            if (!tools) {
                tools = document.createElement('div');
                tools.className = 'b-tb-tools is-sort';
                scroll.before(tools);
            }
            select = document.createElement('select');
            select.className = 'b-tb-sort';
            select.setAttribute('aria-label', texts.sort);
            select.add(new Option(texts.original, ''));
            heads.forEach(function (head, at) {
                var name = head.textContent.trim(), button = document.createElement('button');
                if (!name) return;
                button.type = 'button';
                button.className = 'b-tb-by';
                button.append.apply(button, Array.prototype.slice.call(head.childNodes));
                head.append(button);
                button.addEventListener('click', function () {
                    // Up, down, and back to how it was.
                    if (column !== at) { column = at; down = false; } else if (!down) down = true; else column = -1;
                    show();
                });
                select.add(new Option(texts.up.replace('{name}', name), at + 'a'));
                select.add(new Option(texts.down.replace('{name}', name), at + 'd'));
            });
            select.addEventListener('change', function () {
                column = select.value ? parseInt(select.value, 10) : -1;
                down = select.value.slice(-1) === 'd';
                show();
            });
            tools.append(select);
        }

        var field = box.querySelector('.b-tb-search');
        if (field) field.addEventListener('input', function () {
            words = plain(field.value).split(' ').filter(Boolean);
            show();
        });
        if (tools) tools.hidden = false;
    });
})();
