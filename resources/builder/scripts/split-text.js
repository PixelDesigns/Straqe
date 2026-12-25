// Splits the text of an element into words (or letters) in place, for what
// moves or lights it up piece by piece: cmsSplit(element, by) gives the
// pieces and a way back. Links and other inline elements stay the same nodes.
window.cmsSplit = function (el, by) {
    var skip = /^(SCRIPT|STYLE|SVG|TEXTAREA|SELECT|INPUT|CODE|PRE|BUTTON)$/i;
    // Scripts whose letters join, or are read right to left, stay whole words.
    var joined = /[\u0590-\u08FF\u0900-\u0DFF\u0E00-\u0EFF\u1000-\u109F\u1780-\u17FF]/;
    var walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT), texts = [], words = [], units = [], node;

    while ((node = walker.nextNode())) {
        var inside = node.parentElement;
        while (inside && inside !== el && !skip.test(inside.tagName)) {
            inside = inside.parentElement;
        }
        if (inside === el && node.nodeValue.trim()) {
            texts.push(node);
        }
    }

    texts.forEach(function (text) {
        // A box of its own does not get the underline of the link around it.
        var line = getComputedStyle(text.parentElement), underline = line.textDecorationLine !== 'none' ? line.textDecoration : '';
        var made = document.createDocumentFragment();
        text.nodeValue.split(/(\s+)/).forEach(function (part) {
            if (!part) {
                return;
            }
            if (!part.trim()) {
                made.appendChild(document.createTextNode(part));
                return;
            }
            var word = document.createElement('span');
            word.className = 'cms-w';
            word.style.textDecoration = underline;
            words.push(word);
            if (by === 'letters' && !joined.test(part)) {
                // Read as one word, not letter by letter.
                var read = document.createElement('span'), seen = document.createElement('span');
                read.className = 'cms-sr';
                read.textContent = part;
                seen.setAttribute('aria-hidden', 'true');
                Array.from(window.Intl && Intl.Segmenter ? new Intl.Segmenter().segment(part) : part, function (x) { return x.segment || x; }).forEach(function (letter) {
                    var one = document.createElement('span');
                    one.className = 'cms-l';
                    one.textContent = letter;
                    seen.appendChild(one);
                    units.push(one);
                });
                word.cmsText = part;
                word.appendChild(read);
                word.appendChild(seen);
            } else {
                word.cmsText = part;
                word.classList.add('cms-l');
                word.textContent = part;
                units.push(word);
            }
            made.appendChild(word);
        });
        text.parentNode.replaceChild(made, text);
    });

    return {
        units: units,
        // Which line each piece is on now; with letters and words simply its number.
        order: function () {
            var top = null, row = -1;
            return units.map(function (unit, index) {
                if (by !== 'lines') {
                    return index;
                }
                var at = unit.getClientRects()[0];
                if (at && (top === null || at.top > top + 2)) {
                    top = at.top;
                    row++;
                }
                return Math.max(0, row);
            });
        },
        restore: function () {
            words.forEach(function (word) {
                var parent = word.parentNode;
                if (parent) {
                    parent.replaceChild(document.createTextNode(word.cmsText), word);
                    parent.normalize();
                }
            });
        },
    };
};
