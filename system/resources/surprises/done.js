// Confetti once something was sent or ordered (D-184): in place, on the page
// that says so, or on the page the form goes on to, told by the address and
// taken out of it at once. Not again when the page is loaded once more.
var MARK = '#cms-done';
document.addEventListener('cms:sent', function (e) {
    var answer = e.detail;
    if (!answer.redirect) {
        window.cmsConfetti('');
        return;
    }
    // Where it is paid for, nothing is done yet.
    if (e.target.querySelector('.b-form-pay')) return;
    try {
        var next = new URL(answer.redirect, location.href);
        if (
            next.origin === location.origin &&
            !next.hash &&
            next.pathname + next.search !== location.pathname + location.search
        )
            answer.redirect = next.href + MARK;
    } catch {
        return;
    }
});
if (location.hash === MARK) {
    history.replaceState(
        history.state,
        '',
        location.pathname + location.search,
    );
    window.cmsConfetti('');
} else if (document.querySelector('[data-cms-done]')) {
    var visit = performance.getEntriesByType('navigation')[0];
    if (!visit || visit.type === 'navigate') window.cmsConfetti('');
}
