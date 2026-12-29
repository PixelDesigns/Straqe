// Words of a heading that change to others: they fade over each other or are
// typed. Assistive technology and the table of contents keep the first ones;
// what changes is drawn by CSS (data-w). With "reduce motion" nothing moves.
document.querySelectorAll('[data-cms-words]').forEach(function (mark) {
    var words = mark.getAttribute('data-cms-words').split('|'), heading = mark.closest('.b-heading');
    if (words.length < 2 || !heading || window.matchMedia('(prefers-reduced-motion:reduce)').matches) {
        return;
    }
    var typed = mark.getAttribute('data-mode') === 'type', at = 0, shown = Array.from(words[0]).length, phase = 'hold', timer = 0;
    var read = document.createElement('span'), now = document.createElement('span'), button = document.createElement('button');
    read.className = 'b-words-sr';
    now.className = 'b-words-now';
    now.setAttribute('aria-hidden', 'true');
    while (mark.firstChild) {
        read.appendChild(mark.firstChild);
    }
    mark.appendChild(read);
    mark.appendChild(now);
    mark.classList.add('is-live');

    // An empty line would be lower: the invisible sign keeps its height.
    function show(text) {
        now.setAttribute('data-w', '\u200b' + text);
    }

    // The tallest of them decides the height, so what is below does not jump.
    function fit() {
        var kept = now.getAttribute('data-w'), most = 0;
        heading.style.minHeight = '';
        words.forEach(function (word) {
            show(word);
            most = Math.max(most, heading.offsetHeight);
        });
        now.setAttribute('data-w', kept);
        if (getComputedStyle(heading).boxSizing === 'border-box') {
            heading.style.minHeight = most + 'px';
        }
    }

    function wait(time) {
        timer = setTimeout(step, time);
    }

    function step() {
        if (!typed) {
            mark.classList.toggle('is-out');
            if (mark.classList.contains('is-out')) {
                return wait(260);
            }
            at = (at + 1) % words.length;
            show(words[at]);
            return wait(2400);
        }
        var letters = Array.from(words[at]);
        if (phase === 'write') {
            shown++;
            phase = shown < letters.length ? 'write' : 'hold';
            show(letters.slice(0, shown).join(''));
            return wait(phase === 'hold' ? 1900 : 75);
        }
        phase = 'erase';
        shown--;
        show(letters.slice(0, Math.max(0, shown)).join(''));
        if (shown <= 0) {
            shown = 0;
            at = (at + 1) % words.length;
            phase = 'write';
        }
        wait(40);
    }

    button.type = 'button';
    button.className = 'b-words-pause';
    button.setAttribute('aria-label', mark.getAttribute('data-pause') || '');
    button.setAttribute('aria-pressed', 'false');
    button.addEventListener('click', function () {
        var still = heading.classList.toggle('is-still');
        button.setAttribute('aria-pressed', String(still));
        clearTimeout(timer);
        if (still) {
            // Never stops with half a word.
            mark.classList.remove('is-out');
            show(words[at]);
            shown = Array.from(words[at]).length;
            phase = 'hold';
        } else {
            wait(600);
        }
    });
    show(words[0]);
    heading.appendChild(button);
    fit();
    var later = 0, width = window.innerWidth;
    window.addEventListener('resize', function () {
        clearTimeout(later);
        later = setTimeout(function () {
            if (width !== window.innerWidth) {
                width = window.innerWidth;
                fit();
            }
        }, 200);
    });
    if (document.fonts && document.fonts.ready) {
        void document.fonts.ready.then(fit);
    }
    wait(2400);
});
