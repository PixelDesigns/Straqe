// The secret word, or the order of the arrows (D-184). What is typed is
// compared here and forgotten; what goes into a field is not looked at,
// except a search field, the way in on a phone.
var typed = '',
    keys = [],
    word = plain(T.word || ''),
    order =
        'ArrowUp ArrowUp ArrowDown ArrowDown ArrowLeft ArrowRight ArrowLeft ArrowRight b a';
function plain(text) {
    return text
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f\s]/g, '');
}
function found() {
    typed = '';
    keys = [];
    var popup =
        T.popup &&
        document.querySelector(
            'dialog[data-cms-popup][data-name="' + CSS.escape(T.popup) + '"]',
        );
    if (popup && !popup.open) {
        var link = document.createElement('a');
        link.href = '#popup-' + T.popup;
        link.hidden = true;
        document.body.appendChild(link);
        link.click();
        link.remove();
    }
    if (T.confetti) window.cmsConfetti(popup ? '' : T.text);
}
document.addEventListener('keydown', function (e) {
    if (e.ctrlKey || e.metaKey || e.altKey || e.isComposing || !e.key) return;
    if (
        e.target.closest &&
        e.target.closest('input,textarea,select,[contenteditable]')
    )
        return;
    if (word) {
        if (e.key.length !== 1) return;
        typed = (typed + plain(e.key)).slice(-word.length);
        if (typed === word) found();
        return;
    }
    keys = keys
        .concat(e.key.length === 1 ? e.key.toLowerCase() : e.key)
        .slice(-10);
    if (keys.join(' ') === order) found();
});
if (word)
    document.addEventListener('input', function (e) {
        if (e.target.type === 'search' && plain(e.target.value) === word)
            found();
    });
