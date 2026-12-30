// The word on the tab left behind (D-184). A second later, so that a page
// left through a link does not get into the history under it.
var own = null,
    wait = 0,
    shown = '';
function back() {
    clearTimeout(wait);
    if (own !== null && document.title === shown) document.title = own;
    own = null;
}
document.addEventListener('visibilitychange', function () {
    back();
    if (!document.hidden) return;
    wait = setTimeout(function () {
        var cart = document.cookie.match(/(?:^|; )cms_cart_count=(\d+)/);
        shown = (cart && +cart[1] > 0 && T.cart) || T.away;
        if (!document.hidden || !shown) return;
        own = document.title;
        document.title = shown;
    }, 1000);
});
window.addEventListener('pagehide', back);
