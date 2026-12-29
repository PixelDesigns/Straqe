// Tabs: without this script every tab shows under its own title; with it, a
// tab list (WAI-ARIA tabs pattern), or on a phone rows that open, if asked.
document.querySelectorAll('[data-cms-tabs]').forEach(function (box, n) {
    var tabs = [].slice.call(box.children).filter(function (child) {
        return child.classList.contains('b-tab');
    });
    if (!tabs.length) {
        return;
    }
    var name = box.getAttribute('aria-label'), current = 0, folded = false;
    var list = document.createElement('div');
    list.className = 'b-tabs-list';
    list.setAttribute('role', 'tablist');
    if (name) {
        list.setAttribute('aria-label', name);
        box.removeAttribute('aria-label');
    }
    var upright = window.matchMedia('(min-width:48rem)');
    var parts = tabs.map(function (tab, i) {
        var id = 'cms-tab-' + n + '-' + i, title = tab.querySelector('.b-tab-title'), panel = tab.querySelector('.b-tab-panel');
        var button = document.createElement('button'), row = document.createElement('button');
        button.type = row.type = 'button';
        button.className = 'b-tabs-button';
        button.id = id;
        button.setAttribute('role', 'tab');
        [button, row].forEach(function (one) {
            [].forEach.call(title.childNodes, function (node) {
                one.appendChild(node.cloneNode(true));
            });
        });
        row.className = 'b-tab-fold';
        tab.id = tab.id || id + '-panel';
        panel.id = id + '-body';
        button.setAttribute('aria-controls', tab.id);
        row.setAttribute('aria-controls', panel.id);
        list.appendChild(button);
        row.addEventListener('click', function () {
            var open = panel.hidden;
            panel.hidden = !open;
            row.setAttribute('aria-expanded', String(open));
            current = open ? i : current;
        });
        return { tab: tab, title: title, was: [].slice.call(title.childNodes), panel: panel, button: button, row: row };
    });

    function pick(to, focus) {
        current = to;
        parts.forEach(function (part, i) {
            part.button.setAttribute('aria-selected', String(i === to));
            part.button.tabIndex = i === to ? 0 : -1;
            part.tab.hidden = i !== to;
        });
        if (focus) {
            parts[to].button.focus();
        }
    }

    function draw() {
        folded = box.getAttribute('data-phone') === 'accordion' && !upright.matches;
        box.classList.toggle('is-folded', folded);
        parts.forEach(function (part, i) {
            part.title.replaceChildren.apply(part.title, folded ? [part.row] : part.was);
            part.panel.hidden = folded && i !== current;
            part.row.setAttribute('aria-expanded', String(i === current));
            if (folded) {
                part.tab.hidden = false;
                ['role', 'aria-labelledby', 'tabindex'].forEach(function (key) {
                    part.tab.removeAttribute(key);
                });
            } else {
                part.tab.setAttribute('role', 'tabpanel');
                part.tab.setAttribute('aria-labelledby', part.button.id);
                part.tab.tabIndex = 0;
            }
        });
        // Beside the panels the tabs stand one under the other.
        if (box.hasAttribute('data-side') && upright.matches) {
            list.setAttribute('aria-orientation', 'vertical');
        } else {
            list.removeAttribute('aria-orientation');
        }
        if (!folded) {
            pick(current, false);
        }
    }

    list.addEventListener('click', function (event) {
        var to = parts.findIndex(function (part) {
            return part.button.contains(event.target);
        });
        if (to >= 0) {
            pick(to, false);
        }
    });
    list.addEventListener('keydown', function (event) {
        var last = parts.length - 1, vertical = list.hasAttribute('aria-orientation');
        var to = { Home: 0, End: last }[event.key];
        if (event.key === (vertical ? 'ArrowDown' : 'ArrowRight')) {
            to = current === last ? 0 : current + 1;
        } else if (event.key === (vertical ? 'ArrowUp' : 'ArrowLeft')) {
            to = current === 0 ? last : current - 1;
        }
        if (to !== undefined) {
            event.preventDefault();
            pick(to, true);
        }
    });
    box.insertBefore(list, box.firstChild);
    box.classList.add('is-ready');
    upright.addEventListener('change', draw);
    draw();
});
