// A line that draws itself, along with the scrolling or once when it is
// reached (D-176). The page has the whole line; nothing runs for who asked
// for less motion.
(function () {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }
    var NS = 'http://www.w3.org/2000/svg', items = [], waiting = false;

    function clamp(value, low, high) {
        return Math.max(low, Math.min(high, value));
    }

    // The built-in shapes stand on a 100 by 100 field: here they get the real size of their
    // place, so that the length of the line, and its tip, are true on the screen.
    function measure(item) {
        var svg = item.svg, width = svg.clientWidth, height = svg.clientHeight;
        if (item.shape) {
            var half = parseFloat(getComputedStyle(svg).strokeWidth) / 2 + (item.tip ? 4 : 0), across = true;
            svg.setAttribute('viewBox', '0 0 ' + width + ' ' + height);
            var d = item.shape.replace(/-?[0-9.]+/g, function (number) {
                var size = across ? width : height;
                across = !across;
                return (half + (number / 100) * Math.max(0, size - half * 2)).toFixed(2);
            });
            item.lines[0].setAttribute('d', d);
            if (item.track) {
                item.track.setAttribute('d', d);
            }
        }
        item.length = 0;
        item.parts = item.lines.map(function (line) {
            var long = 0;
            try {
                long = line.getTotalLength();
            } catch {
                // A shape without a length simply stands there.
            }
            var part = { line: line, from: item.length, long: long };
            item.length += long;
            line.style.strokeDasharray = long ? long + ' ' + long : '';
            return part;
        });
    }

    function draw(item, p) {
        var at = p * item.length;
        item.parts.forEach(function (part) {
            var seen = clamp(at - part.from, 0, part.long);
            part.line.style.strokeDashoffset = (part.long - seen).toFixed(2);
            // A round end would show as a dot before the line begins.
            part.line.style.strokeOpacity = seen > 0 ? '' : '0';
            if (part.line.getAttribute('fill') === 'currentColor') {
                part.line.style.fillOpacity = part.long ? (seen / part.long).toFixed(3) : '';
            }
        });
        if (item.tip) {
            var line = item.lines[0], here = line.getPointAtLength(at), before = line.getPointAtLength(Math.max(0, at - 2)), after = line.getPointAtLength(Math.min(item.length, at + 2));
            var turn = (Math.atan2(after.y - before.y, after.x - before.x) * 180) / Math.PI;
            item.tip.setAttribute('transform', 'translate(' + here.x.toFixed(2) + ' ' + here.y.toFixed(2) + ') rotate(' + turn.toFixed(1) + ')');
            item.tip.style.opacity = at > 0 ? '' : '0';
        }
    }

    function frame(now) {
        waiting = false;
        var again = false, view = window.innerHeight, left = document.documentElement.scrollHeight - view - window.scrollY;
        items.forEach(function (item) {
            var box = item.el.getBoundingClientRect(), p;
            if (!box.width || (item.drawn && (box.bottom < -200 || box.top > view + 200))) {
                return;
            }
            if (item.once) {
                if (!item.began && box.top + Math.min(box.height / 3, view / 3) < view) {
                    item.began = now;
                }
                p = item.began ? clamp((now - item.began) / clamp(item.length * 1.2, 900, 3000), 0, 1) : 0;
                item.at = p < 0.5 ? 2 * p * p : 1 - Math.pow(2 - 2 * p, 2) / 2;
                again = again || (item.began && p < 1);
            } else {
                // The tip of a tall line stays at the same height of the screen; near the end of the page it hurries.
                var long = Math.max(box.height, view * 0.45), from = view * (box.height > view * 0.45 ? 0.65 : 0.85), to = Math.max(from - long, box.top - left);
                from = Math.max(from, to + view * 0.1);
                p = clamp((from - box.top) / (from - to), 0, 1);
                item.at = item.drawn ? item.at + (p - item.at) * 0.2 : p;
                if (Math.abs(p - item.at) < 0.001) {
                    item.at = p;
                }
                again = again || item.at !== p;
            }
            item.drawn = true;
            draw(item, item.at);
        });
        if (again) {
            ask();
        }
    }
    function ask() {
        if (!waiting) {
            waiting = true;
            window.requestAnimationFrame(frame);
        }
    }

    document.querySelectorAll('[data-cms-line]').forEach(function (el) {
        var svg = el.querySelector('svg');
        if (!svg) {
            return;
        }
        var own = el.getAttribute('data-shape') === 'own', lines = [].slice.call(svg.querySelectorAll('path,line,polyline,polygon,circle,ellipse,rect'));
        if (!lines.length) {
            return;
        }
        var item = { el: el, svg: svg, lines: lines, shape: own ? '' : lines[0].getAttribute('d'), once: el.getAttribute('data-cms-line') === 'enter', at: 0 };
        if (el.hasAttribute('data-track')) {
            // The rest of the way, faint, under the line.
            lines.forEach(function (line) {
                var track = line.cloneNode();
                track.style.opacity = '.18';
                svg.insertBefore(track, svg.firstChild);
                item.track = track;
            });
        }
        var tip = own ? '' : el.getAttribute('data-tip'), size = parseFloat(getComputedStyle(svg).strokeWidth) || 3;
        if (tip) {
            item.tip = document.createElementNS(NS, tip === 'dot' ? 'circle' : 'path');
            if (tip === 'dot') {
                item.tip.setAttribute('r', String(size + 3));
                item.tip.setAttribute('fill', 'currentColor');
                item.tip.setAttribute('stroke', 'none');
            } else {
                var far = size * 1.5 + 5;
                item.tip.setAttribute('d', 'M' + -far + ' ' + -far + 'L0 0L' + -far + ' ' + far);
            }
            svg.appendChild(item.tip);
        }
        measure(item);
        items.push(item);
    });
    if (!items.length) {
        return;
    }

    ask();
    window.addEventListener('scroll', ask, { passive: true });
    // What is around it may still grow: pictures, fonts.
    var sizes = window.ResizeObserver && new ResizeObserver(function () {
        items.forEach(function (item) {
            measure(item);
            item.drawn = false;
        });
        ask();
    });
    if (sizes) {
        items.forEach(function (item) {
            sizes.observe(item.el);
        });
    }
})();
