// Confetti for three seconds (D-184), in the lively colors of the design.
// With "reduce motion" only the words come. It takes no click and no focus.
var busy = false;
function lively() {
    var root = getComputedStyle(document.documentElement),
        dot = document
            .createElement('canvas')
            .getContext('2d', { willReadFrequently: true }),
        list = [];
    Array.prototype.forEach.call(document.styleSheets, function (sheet) {
        try {
            Array.prototype.forEach.call(sheet.cssRules, function (rule) {
                if (rule.selectorText !== ':root') return;
                Array.prototype.forEach.call(rule.style, function (name) {
                    var value =
                        name.indexOf('--') === 0
                            ? root.getPropertyValue(name).trim()
                            : '';
                    if (!value || !CSS.supports('color', value)) return;
                    dot.clearRect(0, 0, 1, 1);
                    dot.fillStyle = value;
                    dot.fillRect(0, 0, 1, 1);
                    var c = dot.getImageData(0, 0, 1, 1).data;
                    // Neither see-through nor grey, black or white.
                    if (
                        c[3] === 255 &&
                        Math.max(c[0], c[1], c[2]) -
                            Math.min(c[0], c[1], c[2]) >
                            70 &&
                        list.indexOf(value) < 0
                    )
                        list.push(value);
                });
            });
        } catch {
            // A sheet from elsewhere may not be read.
        }
    });
    return list.length > 1
        ? list.slice(0, 8)
        : ['#f25f5c', '#ffc94d', '#3bb78f', '#4d9de0', '#f49ac1'];
}
function say(text) {
    var box = document.createElement('div');
    box.setAttribute('role', 'status');
    box.style.cssText =
        'position:fixed;left:50%;bottom:2rem;z-index:2147483646;transform:translateX(-50%);max-width:calc(100vw - 2rem);box-sizing:border-box;padding:.75rem 1.25rem;border:1px solid rgba(255,255,255,.25);border-radius:.75rem;background:#1f1f1f;color:#fff;font:600 1.0625rem/1.4 system-ui,sans-serif;text-align:center;box-shadow:0 .5rem 2rem rgba(0,0,0,.25)';
    box.hidden = true;
    document.body.appendChild(box);
    // Put in a moment later, so a screen reader notices it.
    setTimeout(function () {
        box.hidden = false;
        box.textContent = text;
    }, 60);
    setTimeout(function () {
        box.remove();
    }, 7000);
}
window.cmsConfetti = function (text) {
    if (busy) return;
    busy = true;
    if (text) say(text);
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        setTimeout(function () {
            busy = false;
        }, 7000);
        return;
    }
    var canvas = document.createElement('canvas'),
        paint = canvas.getContext('2d'),
        w = window.innerWidth,
        h = window.innerHeight,
        scale = Math.min(2, window.devicePixelRatio || 1),
        colors = lively(),
        bits = [],
        start = 0,
        last = 0;
    canvas.width = w * scale;
    canvas.height = h * scale;
    canvas.setAttribute('aria-hidden', 'true');
    canvas.style.cssText =
        'position:fixed;inset:0;margin:0;padding:0;border:0;width:100vw;height:100vh;max-width:none;max-height:none;background:none;pointer-events:none;z-index:2147483645';
    document.body.appendChild(canvas);
    // Over an open window too.
    if (canvas.showPopover) {
        canvas.setAttribute('popover', 'manual');
        canvas.showPopover();
    }
    paint.scale(scale, scale);
    for (var i = 0; i < (w < 768 ? 70 : 140); i++) {
        var side = i % 2 ? 1 : -1,
            speed = h * (0.7 + Math.random() * 0.75);
        bits.push({
            x: side > 0 ? -10 : w + 10,
            y: h * 0.75,
            vx: side * Math.random() * Math.min(w, 1100) * 0.75,
            vy: -speed,
            size: 6 + Math.random() * 6,
            turn: Math.random() * 6,
            spin: (Math.random() - 0.5) * 12,
            color: colors[i % colors.length],
            round: i % 5 === 0,
        });
    }
    function frame(now) {
        start = start || now;
        var t = Math.min(0.04, (now - (last || now)) / 1000),
            age = (now - start) / 1000;
        last = now;
        paint.clearRect(0, 0, w, h);
        paint.globalAlpha = Math.max(0, Math.min(1, (3.4 - age) / 0.8));
        bits.forEach(function (b) {
            b.vy += h * 0.95 * t;
            b.vx *= 1 - 0.7 * t;
            b.vy = Math.min(b.vy, h * 0.45);
            b.x += b.vx * t;
            b.y += b.vy * t;
            b.turn += b.spin * t;
            paint.save();
            paint.translate(b.x, b.y);
            paint.rotate(b.turn);
            paint.scale(1, Math.cos(b.turn * 1.7));
            paint.fillStyle = b.color;
            if (b.round) {
                paint.beginPath();
                paint.arc(0, 0, b.size / 2, 0, 7);
                paint.fill();
            } else
                paint.fillRect(-b.size / 2, -b.size / 3, b.size, b.size / 1.5);
            paint.restore();
        });
        if (age < 3.4) requestAnimationFrame(frame);
        else {
            canvas.remove();
            busy = false;
        }
    }
    requestAnimationFrame(frame);
};
