// Movements tied to the scrolling or to the mouse (D-145). Every element is
// drawn finished by the page itself; this only takes it back to its start
// and along with the scrolling, so without scripts, for "reduce motion"
// (and on small screens, unless asked for) everything simply stands there.
(function () {
    var still = window.matchMedia('(prefers-reduced-motion: reduce)');
    var wide = window.matchMedia('(min-width: 1024px)');
    var mouse = window.matchMedia('(hover: hover) and (pointer: fine)');
    var items = [], waiting = false, nearest = null, at = { x: 0, y: 0 }, kinds = {};

    function clamp(value, low, high) {
        return Math.max(low, Math.min(high, value));
    }
    function smooth(p) {
        return p * p * (3 - 2 * p);
    }
    function layer(name) {
        var node = document.createElement('span');
        node.className = name;
        node.setAttribute('aria-hidden', 'true');
        return node;
    }
    // Keeps the inline styles an effect writes over, and puts them back.
    function keep(el, names) {
        var kept = names.map(function (name) {
            return [name, el.style.getPropertyValue(name)];
        });
        return function () {
            kept.forEach(function (one) {
                el.style.setProperty(one[0], one[1]);
            });
        };
    }
    function radius(el) {
        return parseFloat(getComputedStyle(el).borderTopLeftRadius) || 0;
    }
    // The picture of an image element, or the element itself.
    function picture(el) {
        return el.tagName === 'IMG' ? el : el.classList.contains('b-image') ? el.querySelector('img') || el : el;
    }

    // Held: the box stays on the screen for this much scrolling, in a taller frame.
    function pin(item, length) {
        var el = item.kind === 'expand' || item.kind === 'frost' ? item.el : item.el.closest('section') || item.el, view = window.innerHeight;
        if (!length || !wide.matches || el.offsetHeight > view + 2 || el.parentNode.className === 'cms-pin') {
            return;
        }
        for (var up = el.parentElement; up && up !== document.body; up = up.parentElement) {
            if (/auto|scroll|hidden/.test(getComputedStyle(up).overflowY)) {
                return;
            }
        }
        var frame = document.createElement('div'), top = Math.max(0, (view - el.offsetHeight) / 2);
        frame.className = 'cms-pin';
        frame.style.height = el.offsetHeight + length + 'px';
        el.parentNode.insertBefore(frame, el);
        frame.appendChild(el);
        item.pinned = { frame: frame, box: el, top: top, back: keep(el, ['position', 'top']) };
        el.style.position = 'sticky';
        el.style.top = top + 'px';
    }
    function unpin(item) {
        if (item.pinned) {
            item.pinned.back();
            item.pinned.frame.replaceWith(item.pinned.box);
            item.pinned = null;
        }
    }

    // 0–1 while the top of the box goes from one height of the screen to another; held, over most of the hold.
    function progress(item, box, from, to) {
        var view = window.innerHeight;
        if (item.pinned) {
            var frame = item.pinned.frame.getBoundingClientRect();
            return clamp((item.pinned.top - frame.top) / ((frame.height - item.pinned.box.offsetHeight) * 0.85), 0, 1);
        }
        // Near the end of the page the scrolling runs out: it is done by then.
        var left = document.documentElement.scrollHeight - view - window.scrollY;
        to = Math.max(to, box.top - left);
        from = Math.max(from, to + view * 0.1);
        return clamp((from - box.top) / (from - to), 0, 1);
    }

    // What is seen of an element of w × h, enlarged and moved: only its own place.
    function cut(w, h, scale, x, y, round) {
        var side = function (size, move) {
            return ((size * (scale - 1)) / 2 - move) / scale;
        };
        return 'inset(' + side(h, y).toFixed(2) + 'px ' + side(w, -x).toFixed(2) + 'px ' + side(h, -y).toFixed(2) + 'px ' + side(w, x).toFixed(2) + 'px round ' + (round / scale).toFixed(2) + 'px)';
    }
    function place(item, x, y) {
        var el = item.target;
        item.x += (x - item.x) * 0.12;
        item.y += (y - item.y) * 0.12;
        var going = Math.abs(x - item.x) + Math.abs(y - item.y) > 0.1;
        if (!going) {
            item.x = x;
            item.y = y;
        }
        el.style.translate = item.x.toFixed(2) + 'px ' + item.y.toFixed(2) + 'px';
        if (item.scale !== 1) {
            el.style.scale = String(item.scale);
            el.style.clipPath = cut(el.offsetWidth, el.offsetHeight, item.scale, item.x, item.y, item.round);
        }
        return going;
    }
    function open(item, scale) {
        item.target = picture(item.el);
        item.back = keep(item.target, ['translate', 'scale', 'clip-path']);
        item.round = radius(item.target);
        item.scale = scale;
        item.x = item.y = 0;
    }

    // The picture drifts behind its own frame.
    kinds.frame = {
        open: function (item) {
            open(item, 1 + [0.08, 0.14, 0.22][item.strength]);
        },
        draw: function (item) {
            var view = window.innerHeight, h = item.target.offsetHeight, middle = item.target.getBoundingClientRect();
            middle = middle.top + middle.height / 2 - item.y;
            var room = (h * (item.scale - 1)) / 2, page = middle + window.scrollY;
            // At the top of the page it starts as designed.
            var p = page < view / 2 ? -Math.min(1, window.scrollY / (page + h / 2)) : clamp((middle - view / 2) / ((view + h) / 2), -1, 1);
            return place(item, 0, -p * room);
        },
        close: function (item) {
            item.back();
        },
    };

    // It leans gently after the mouse: a picture inside its frame, anything else as it is.
    kinds.pointer = {
        mouse: true,
        open: function (item) {
            var media = picture(item.el).tagName === 'IMG';
            open(item, media ? 1 + [0.05, 0.1, 0.16][item.strength] : 1);
            item.room = media ? 0 : [6, 12, 22][item.strength];
        },
        draw: function (item) {
            var x = item.room || (item.target.offsetWidth * (item.scale - 1)) / 2, y = item.room || (item.target.offsetHeight * (item.scale - 1)) / 2;
            return place(item, -at.x * x, -at.y * y);
        },
        close: function (item) {
            item.back();
        },
    };

    // How far the content stands from the side of its box: a card is not cut into it.
    function margin(el) {
        var content = el.querySelector(':scope > :not(.b-bg):not(.b-shape):not(.b-lights)');
        return content ? content.getBoundingClientRect().left - el.getBoundingClientRect().left + (parseFloat(getComputedStyle(content).paddingLeft) || 0) : Infinity;
    }
    // A card that opens to the full width, or the other way round.
    kinds.expand = {
        open: function (item) {
            item.back = keep(item.el, ['clip-path']);
            item.round = radius(item.el);
        },
        draw: function (item, box) {
            var view = window.innerHeight, p = smooth(progress(item, box, view * 0.9, view * 0.2)), k = item.mode === 'shrink' ? p : 1 - p;
            var side = Math.max(16, Math.min(item.el.offsetWidth * [0.04, 0.09, 0.18][item.strength], margin(item.el) - 24)) * k, round = item.round + (32 - item.round) * k;
            item.el.style.clipPath = k < 0.002 ? '' : 'inset(0px ' + side.toFixed(1) + 'px round ' + round.toFixed(1) + 'px)';
        },
        close: function (item) {
            item.back();
        },
    };

    // The colour behind an element, where it is one plain colour.
    function behind(el) {
        for (var up = el; up; up = up.parentElement) {
            var style = getComputedStyle(up), found = rgb(style.backgroundColor);
            if (style.backgroundImage !== 'none' || up.querySelector(':scope > .b-bg')) {
                return null;
            }
            if (found && found[3] > 0.95) {
                return found;
            }
        }
        return [255, 255, 255, 1];
    }
    function rgb(value) {
        var parts = /^rgba?\(([^)]+)\)/.exec(value);
        parts = parts && parts[1].split(/[\s,/]+/).map(parseFloat);
        return parts && [parts[0], parts[1], parts[2], parts.length > 3 ? parts[3] : 1];
    }
    function light(color) {
        var c = color.slice(0, 3).map(function (v) {
            v /= 255;
            return v <= 0.04045 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
        });
        return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
    }
    // The text waiting for its turn is dimmed, but stays readable (WCAG 1.4.3).
    function dimmest(el, wanted) {
        var style = getComputedStyle(el), ink = rgb(style.color), paper = behind(el), need = parseFloat(style.fontSize) >= 24 ? 3 : 4.5;
        if (!ink || !paper) {
            return Math.max(wanted, 0.6);
        }
        for (var alpha = wanted; alpha < 1; alpha += 0.05) {
            var mixed = [0, 1, 2].map(function (i) {
                return ink[i] * alpha + paper[i] * (1 - alpha);
            });
            var a = light(mixed) + 0.05, b = light(paper) + 0.05;
            if (Math.max(a, b) / Math.min(a, b) >= need) {
                return alpha;
            }
        }
        return 1;
    }

    // A text that lights up along with the scrolling.
    kinds.lit = {
        small: true,
        open: function (item) {
            item.dim = dimmest(item.el, [0.55, 0.4, 0.25][item.strength]);
            item.split = window.cmsSplit(item.el, item.by);
            item.order = item.split.order();
            item.count = Math.max.apply(null, [0].concat(item.order)) + 1;
            item.soft = item.by === 'lines' ? 1 : item.by === 'letters' ? 8 : 3;
            item.el.classList.add('is-lit');
        },
        draw: function (item, box) {
            var view = window.innerHeight, p = progress(item, box, view * 0.85, view * 0.55 - box.height) * (item.count + item.soft);
            item.split.units.forEach(function (unit, i) {
                unit.style.opacity = (item.dim + (1 - item.dim) * clamp((p - item.order[i]) / item.soft, 0, 1)).toFixed(3);
            });
        },
        close: function (item) {
            item.split.restore();
            item.el.classList.remove('is-lit');
        },
    };

    // A picture that opens from its place to fill its section.
    kinds.window = {
        open: function (item) {
            var image = item.el.tagName === 'IMG' ? item.el : item.el.querySelector('img'), section = item.el.closest('section') || item.el.parentElement;
            if (!image) {
                return false;
            }
            item.image = image;
            item.section = section;
            item.round = radius(image);
            item.cover = layer('cms-window');
            var copy = document.createElement('img');
            copy.alt = '';
            copy.decoding = 'async';
            copy.srcset = image.getAttribute('srcset') || '';
            copy.sizes = '100vw';
            copy.src = image.getAttribute('src') || '';
            item.cover.appendChild(copy);
            item.back = keep(section, ['position', 'isolation']);
            item.was = keep(image, ['visibility']);
            if (getComputedStyle(section).position === 'static') {
                section.style.position = 'relative';
            }
            section.style.isolation = 'isolate';
            section.insertBefore(item.cover, section.firstChild);
            image.style.visibility = 'hidden';
        },
        draw: function (item) {
            var view = window.innerHeight, all = item.section.getBoundingClientRect(), box = item.image.getBoundingClientRect();
            var k = 1 - smooth(progress(item, all, view * 0.8, view * 0.1)), copy = item.cover.firstChild;
            var sides = [box.top - all.top, all.right - box.right, all.bottom - box.bottom, box.left - all.left].map(function (side) {
                return Math.max(0, side) * k;
            });
            item.cover.style.clipPath = 'inset(' + sides.map(function (side) { return side.toFixed(1) + 'px'; }).join(' ') + ' round ' + (item.round * k).toFixed(1) + 'px)';
            copy.style.transformOrigin = (sides[3] + (all.width - sides[3] - sides[1]) / 2).toFixed(1) + 'px ' + (sides[0] + (all.height - sides[0] - sides[2]) / 2).toFixed(1) + 'px';
            copy.style.transform = 'scale(' + (1 + [0.06, 0.12, 0.2][item.strength] * k).toFixed(4) + ')';
        },
        close: function (item) {
            item.cover.remove();
            item.back();
            item.was();
        },
    };

    // Frosted glass comes over the background, so the text on it can be read.
    kinds.frost = {
        small: true,
        open: function (item) {
            item.glass = layer('cms-frost');
            item.glass.style.setProperty('--frost', [8, 16, 28][item.strength] + 'px');
            item.back = keep(item.el, ['position', 'isolation']);
            if (getComputedStyle(item.el).position === 'static') {
                item.el.style.position = 'relative';
            }
            item.el.style.isolation = 'isolate';
            var background = item.el.querySelector(':scope > .b-bg');
            item.el.insertBefore(item.glass, background ? background.nextSibling : item.el.firstChild);
        },
        draw: function (item, box) {
            var view = window.innerHeight, p = smooth(progress(item, box, view * 0.6, 0));
            item.glass.style.clipPath = 'inset(' + ((1 - p) * 100).toFixed(2) + '% 0 0)';
        },
        close: function (item) {
            item.glass.remove();
            item.back();
        },
    };

    // The marked sections share one colour: that of the one nearest to the middle of the screen.
    kinds.color = {
        small: true,
        open: function (item) {
            var style = getComputedStyle(item.el), found = rgb(style.backgroundColor);
            if (style.backgroundImage !== 'none' || item.el.querySelector(':scope > .b-bg') || (found && found[3] === 0)) {
                return false;
            }
            item.paper = style.backgroundColor;
            item.ink = style.color;
        },
        draw: function (item, box) {
            var middle = window.innerHeight / 2, far = Math.max(0, box.top - middle, middle - box.bottom);
            if (!nearest || far < nearest.far) {
                nearest = { item: item, far: far };
            }
        },
        close: function (item) {
            item.el.classList.remove('cms-paper');
        },
    };

    // A card that tilts under the mouse, or a light that follows it there.
    function follow(item, move, leave) {
        var el = item.el;
        item.move = function (event) {
            var box = el.getBoundingClientRect();
            move((event.clientX - box.left) / box.width, (event.clientY - box.top) / box.height);
        };
        item.leave = leave;
        el.addEventListener('pointermove', item.move);
        el.addEventListener('pointerleave', leave);
    }
    function unfollow(item) {
        item.leave();
        item.el.removeEventListener('pointermove', item.move);
        item.el.removeEventListener('pointerleave', item.leave);
    }
    kinds.tilt = {
        mouse: true,
        open: function (item) {
            var el = item.el, most = [4, 8, 14][item.strength];
            el.classList.add('cms-tilt');
            follow(item, function (x, y) {
                el.style.transform = 'perspective(60rem) rotateX(' + ((0.5 - y) * most).toFixed(2) + 'deg) rotateY(' + ((x - 0.5) * most).toFixed(2) + 'deg)';
            }, function () {
                el.style.transform = '';
            });
        },
        close: function (item) {
            unfollow(item);
            item.el.classList.remove('cms-tilt');
        },
    };
    kinds.light = {
        mouse: true,
        open: function (item) {
            var spot = (item.spot = layer('cms-light'));
            spot.style.setProperty('--light', (item.tone === 'dark' ? 'rgba(0,0,0,' : 'rgba(255,255,255,') + [0.12, 0.22, 0.38][item.strength] + ')');
            item.back = keep(item.el, ['position']);
            if (getComputedStyle(item.el).position === 'static') {
                item.el.style.position = 'relative';
            }
            item.el.appendChild(spot);
            follow(item, function (x, y) {
                spot.style.setProperty('--x', (x * 100).toFixed(1) + '%');
                spot.style.setProperty('--y', (y * 100).toFixed(1) + '%');
                spot.style.opacity = '1';
            }, function () {
                spot.style.opacity = '0';
            });
        },
        close: function (item) {
            unfollow(item);
            item.spot.remove();
            item.back();
        },
    };

    // The border lights up around the mouse, and on the cards beside it too (D-201).
    kinds.rim = {
        mouse: true,
        open: function (item) {
            var boxes = [item.el];
            if (item.who === 'items') {
                do {
                    boxes = inside(boxes[0]);
                } while (boxes.length === 1);
            }
            item.reach = [140, 220, 320][item.strength];
            item.rims = boxes.filter(function (box) {
                return !/^(IMG|HR|INPUT|VIDEO|IFRAME|svg)$/.test(box.tagName);
            }).map(function (box) {
                var style = getComputedStyle(box), rim = layer('cms-rim'), back = keep(box, ['position']);
                var wide = ['Top', 'Right', 'Bottom', 'Left'].map(function (side) {
                    return parseFloat(style['border' + side + 'Width']) || 0;
                });
                rim.style.inset = wide.map(function (one) { return -one + 'px'; }).join(' ');
                rim.style.padding = Math.max.apply(null, wide.concat([1.5, 2, 3][item.strength])) + 'px';
                rim.style.setProperty('--cms-rim', item.color || 'currentColor');
                rim.style.setProperty('--cms-rim-r', item.reach + 'px');
                if (style.position === 'static') {
                    box.style.position = 'relative';
                }
                box.appendChild(rim);
                return { box: box, rim: rim, back: back };
            });
        },
        draw: function (item) {
            item.rims.forEach(function (one) {
                var box = one.rim.getBoundingClientRect(), far = 1e9;
                if (at.seen) {
                    far = Math.max(box.left - at.left, at.left - box.right, box.top - at.top, at.top - box.bottom);
                    one.rim.style.setProperty('--x', (at.left - box.left).toFixed(1) + 'px');
                    one.rim.style.setProperty('--y', (at.top - box.top).toFixed(1) + 'px');
                }
                one.rim.style.opacity = far < item.reach ? '1' : '0';
            });
        },
        close: function (item) {
            item.rims.forEach(function (one) {
                one.rim.remove();
                one.back();
            });
        },
    };

    // The pieces of a box in their order, all along one time that the scrolling moves (D-176).
    var CLIPS = {
        up: ['inset(100% 0 0)', 'inset(0)'], down: ['inset(0 0 100%)', 'inset(0)'], left: ['inset(0 0 0 100%)', 'inset(0)'], right: ['inset(0 100% 0 0)', 'inset(0)'],
        circle: ['circle(0)', 'circle(75%)'], diamond: ['polygon(50% 50%,50% 50%,50% 50%,50% 50%)', 'polygon(50% -50%,150% 50%,50% 150%,-50% 50%)'],
        diagonal: ['polygon(0 100%,0 100%,0 100%)', 'polygon(0 -100%,0 100%,200% 100%)'],
    };
    // Without a last frame: the end is what the design says of the element.
    function frames(step, far) {
        var from = { opacity: 0, offset: 0 }, moves = {
            'slide-up': 'translateY(' + far + ')', 'slide-down': 'translateY(calc(-1*' + far + '))', 'slide-left': 'translateX(' + far + ')', 'slide-right': 'translateX(calc(-1*' + far + '))',
            zoom: 'scale(.92)', lines: 'translateY(.6em)', words: 'translateY(.6em)', letters: 'translateY(.6em)',
        };
        if (step.type === 'clip') {
            var clip = CLIPS[step.shape] || CLIPS.up;
            return [{ clipPath: clip[0] }, { clipPath: clip[1] }];
        }
        if (moves[step.type]) {
            from.transform = moves[step.type];
        }
        if (step.type === 'blur') {
            from.filter = 'blur(12px)';
        }
        return [from];
    }
    function readSteps(scene) {
        return window.cmsSteps(scene).map(function (el) {
            var read = function (name) {
                return el.getAttribute('data-cms-' + name) || '';
            };
            var step = { el: el, type: read('animate'), shape: read('shape'), delay: +read('delay') || 0, gap: +read('stagger') || 0, time: +read('duration') || 600, ease: getComputedStyle(el).getPropertyValue('--a-ease') || 'ease' };
            step.next = function (before, end) {
                return window.cmsNext({ getAttribute: function () { return step.when; } }, before, end);
            };
            step.when = read('when');
            el.removeAttribute('data-cms-animate');
            return step;
        });
    }
    kinds.scene = {
        small: true,
        open: function (item) {
            var far = getComputedStyle(document.documentElement).getPropertyValue('--cms-distance').trim() || '2rem', before = null;
            item.steps = item.steps || readSteps(item.el);
            item.moves = [];
            item.length = 0;
            item.steps.forEach(function (step) {
                var from = step.next(before, item.length) + step.delay, last = 0, nodes = [step.el], after = [0];
                if (/^(lines|words|letters)$/.test(step.type)) {
                    step.split = window.cmsSplit(step.el, step.type);
                    step.el.classList.add('is-pieces');
                    nodes = step.split.units;
                    after = step.split.order();
                    var pace = Math.min({ lines: 120, words: 40, letters: 20 }[step.type], 900 / Math.max(1, Math.max.apply(null, after.concat(0))));
                    after = after.map(function (place) { return place * pace; });
                } else if (step.gap) {
                    nodes = [].slice.call(step.el.children);
                    after = nodes.map(function (_, index) { return index * step.gap; });
                }
                nodes.forEach(function (node, index) {
                    last = Math.max(last, after[index]);
                    var move = node.animate(frames(step, far), { duration: step.time, delay: from + after[index], easing: step.ease, fill: 'both' });
                    move.pause();
                    item.moves.push(move);
                });
                before = { from: from, to: from + last + step.time };
                item.length = Math.max(item.length, before.to);
            });
            // What is reached with the keyboard has to be seen.
            item.focus = function () {
                item.whole = true;
                ask();
            };
            item.el.addEventListener('focusin', item.focus);
            return item.moves.length > 0;
        },
        draw: function (item, box) {
            var view = window.innerHeight, p = progress(item, box, view * 0.85, Math.min(view * 0.35, view * 0.85 - box.height));
            if (item.pinned) {
                // Begun while it is still coming in, or the screen would stand empty at first.
                var frame = item.pinned.frame.getBoundingClientRect(), early = view * 0.45;
                p = clamp((item.pinned.top + early - frame.top) / (early + (frame.height - item.pinned.box.offsetHeight) * 0.85), 0, 1);
            }
            if (item.whole) {
                p = 1;
            }
            item.at = item.at === undefined ? p : item.at + (p - item.at) * 0.18;
            if (Math.abs(p - item.at) < 0.001) {
                item.at = p;
            }
            item.moves.forEach(function (move) {
                // Done: nothing of it stays on the elements.
                if (item.at === 1) {
                    move.cancel();
                } else {
                    move.currentTime = item.at * item.length;
                }
            });
            return item.at !== p;
        },
        close: function (item) {
            item.moves.forEach(function (move) { move.cancel(); });
            item.steps.forEach(function (step) {
                if (step.split) {
                    step.split.restore();
                    step.split = null;
                    step.el.classList.remove('is-pieces');
                }
            });
            item.el.removeEventListener('focusin', item.focus);
            item.at = undefined;
        },
    };

    // The boxes of a row pass by sideways while the page is scrolled down.
    function inside(el) {
        return [].filter.call(el.children, function (child) {
            return !/^(STYLE|SCRIPT|TEMPLATE)$/.test(child.tagName) && !/^(absolute|fixed)$/.test(getComputedStyle(child).position) && child.offsetWidth > 0;
        });
    }
    kinds.sideways = {
        pins: true,
        open: function (item) {
            var row = item.el, boxes = inside(row);
            while (boxes.length === 1) {
                row = boxes[0];
                boxes = inside(row);
            }
            if (!wide.matches || boxes.length < 2) {
                return false;
            }
            var style = getComputedStyle(row), gap = parseFloat(style.columnGap) || 0;
            var room = row.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
            // Fewer at a time where there are only so many: something has to wait outside.
            var count = Math.min({ two: 2, one: 1 }[item.wide] || 3, boxes.length - 1), each = (room - (count - 1) * gap) / count;
            var own = boxes.map(function (box) { return box.offsetWidth; }), backs = [keep(row, ['display', 'flex-flow', 'justify-content', 'translate', 'will-change'])];
            boxes.forEach(function (box) {
                backs.push(keep(box, ['flex', 'width', 'min-width', 'max-width']));
            });
            item.back = function () {
                backs.forEach(function (back) { back(); });
            };
            row.style.display = 'flex';
            row.style.flexFlow = 'row nowrap';
            row.style.justifyContent = 'flex-start';
            row.style.willChange = 'translate';
            boxes.forEach(function (box, index) {
                box.style.width = (item.wide === 'own' ? own[index] : each) + 'px';
                box.style.flex = '0 0 auto';
                box.style.minWidth = '0';
                box.style.maxWidth = 'none';
            });
            var last = boxes[boxes.length - 1].getBoundingClientRect(), first = boxes[0].getBoundingClientRect();
            item.way = Math.round(last.right - first.left - room);
            pin(item, Math.max(0, item.way));
            if (!item.pinned) {
                item.back();
                return false;
            }
            // Not "hidden": that would be a box to scroll in, and nothing would stick.
            item.pinned.frame.style.overflowX = 'clip';
            item.row = row;
            item.focus = function (event) {
                var box = boxes.filter(function (one) { return one.contains(event.target); })[0];
                if (box && event.target.matches(':focus-visible')) {
                    var to = clamp(box.getBoundingClientRect().left - boxes[0].getBoundingClientRect().left, 0, item.way);
                    window.scrollTo({ top: item.pinned.frame.getBoundingClientRect().top + window.scrollY - item.pinned.top + to, behavior: 'instant' });
                }
            };
            row.addEventListener('focusin', item.focus);
        },
        draw: function (item) {
            var top = item.pinned.frame.getBoundingClientRect().top;
            // Waiting outside, a lazy picture would arrive only when it is already seen.
            if (!item.ready && top < window.innerHeight * 2) {
                item.ready = true;
                item.row.querySelectorAll('img[loading=lazy]').forEach(function (image) {
                    image.loading = 'eager';
                });
            }
            item.row.style.translate = (-clamp(item.pinned.top - top, 0, item.way)).toFixed(1) + 'px 0';
        },
        close: function (item) {
            item.row.removeEventListener('focusin', item.focus);
            item.back();
        },
    };

    function start(item) {
        if (!item.how.pins) {
            pin(item, item.hold ? window.innerHeight * (item.hold === 'long' ? 2 : 1) : 0);
        }
        if (item.how.open(item) === false) {
            unpin(item);
            item.off = true;
            return;
        }
        item.on = true;
    }
    function stop(item) {
        if (item.on) {
            item.how.close(item);
            unpin(item);
            item.on = false;
        }
    }
    function frame() {
        waiting = false;
        var again = false;
        items.forEach(function (item) {
            var allowed = !still.matches && !item.off && (item.how.mouse ? mouse.matches : wide.matches || item.small || item.how.small);
            if (!allowed) {
                stop(item);
                return;
            }
            if (!item.on) {
                start(item);
            }
            var box = item.on && item.how.draw ? item.el.getBoundingClientRect() : null;
            // Far from the screen nothing is worth drawing, once it stands at its end.
            if (box && (!item.drawn || (box.bottom > -400 && box.top < window.innerHeight + 400))) {
                item.drawn = true;
                again = item.how.draw(item, box) || again;
            }
        });
        if (nearest) {
            document.documentElement.style.setProperty('--cms-paper', nearest.item.paper);
            document.documentElement.style.setProperty('--cms-ink', nearest.item.ink);
            items.forEach(function (item) {
                if (item.on && item.kind === 'color') {
                    item.el.classList.add('cms-paper');
                }
            });
            nearest = null;
        }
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

    document.querySelectorAll('[data-cms-motion]').forEach(function (el) {
        var read = function (name) {
            return el.getAttribute('data-cms-' + name) || '';
        };
        var how = kinds[read('motion')];
        if (how) {
            var kind = read('motion'), hold = read('hold');
            // A scene is held unless it is told not to be.
            hold = hold === 'none' ? '' : hold || (kind === 'scene' ? 'short' : '');
            items.push({ el: el, how: how, kind: kind, wide: read('wide'), strength: (parseInt(read('strength'), 10) || 2) - 1, hold: hold, mode: read('mode'), tone: read('tone'), who: read('who'), color: read('color'), by: read('by') || 'words', small: el.hasAttribute('data-cms-small') });
        }
    });

    var size = window.innerWidth, later;
    ask();
    window.addEventListener('scroll', ask, { passive: true });
    window.addEventListener('load', ask);
    window.addEventListener('resize', function () {
        clearTimeout(later);
        later = setTimeout(function () {
            // The bars of a phone's browser change the height all the time; only a new width measures again.
            if (window.innerWidth !== size || wide.matches) {
                size = window.innerWidth;
                items.forEach(stop);
            }
            ask();
        }, 150);
    });
    [still, wide, mouse].forEach(function (query) {
        query.addEventListener('change', ask);
    });
    if (mouse.matches && items.some(function (item) { return item.kind === 'pointer' || item.kind === 'rim'; })) {
        window.addEventListener('pointermove', function (event) {
            at = { x: (event.clientX / window.innerWidth) * 2 - 1, y: (event.clientY / window.innerHeight) * 2 - 1, left: event.clientX, top: event.clientY, seen: true };
            ask();
        }, { passive: true });
        document.documentElement.addEventListener('pointerleave', function () {
            at.seen = false;
            ask();
        });
    }
})();
