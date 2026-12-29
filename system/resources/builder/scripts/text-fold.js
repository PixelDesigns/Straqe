// A long text shows its first lines and a button for the rest. Without this
// script, and when it fits anyway, all of it shows.
document.querySelectorAll('[data-cms-fold]').forEach(function (text, n) {
    var lines = Number(text.getAttribute('data-cms-fold')) || 4, button = document.createElement('button');
    var tall = text.offsetHeight;
    text.style.setProperty('--b-lines', lines);
    text.classList.add('is-folded');
    // One more line than asked for is not worth a button.
    if (tall - text.offsetHeight < parseFloat(getComputedStyle(text).fontSize) * 2) {
        text.classList.remove('is-folded');
        return;
    }
    text.id = text.id || 'cms-fold-' + n;
    button.type = 'button';
    button.className = 'b-text-more';
    button.setAttribute('aria-controls', text.id);
    function draw(open) {
        text.classList.toggle('is-folded', !open);
        button.textContent = text.getAttribute(open ? 'data-less' : 'data-more');
        button.setAttribute('aria-expanded', String(open));
    }
    button.addEventListener('click', function () {
        draw(text.classList.contains('is-folded'));
    });
    // A link in the hidden part, reached with the keyboard, opens it.
    text.addEventListener('focusin', function () {
        draw(true);
    });
    text.insertAdjacentElement('afterend', button);
    draw(false);
});
