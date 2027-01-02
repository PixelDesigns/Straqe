// Tells the site that one of its pages was opened (D-202): its address, and
// of an arrival from elsewhere where from. Nothing is kept in the browser
// and nobody gets a number. Who asks not to be measured is not.
(function () {
    var n = navigator,
        d = document;
    if (n.webdriver || n.globalPrivacyControl || n.doNotTrack === '1') return;
    try {
        if (localStorage.getItem('cms_stat_off')) return;
    } catch {}
    function send() {
        var from = '',
            said = new URLSearchParams(location.search),
            how = performance.getEntriesByType
                ? performance.getEntriesByType('navigation')[0]
                : null,
            w = Math.min(screen.width, screen.height),
            told = { path: location.pathname };
        try {
            if (d.referrer) from = new URL(d.referrer).hostname;
        } catch {}
        // A page loaded again, or come back to, is no new visit.
        told.arrived =
            from !== location.hostname && (!how || how.type === 'navigate');
        if (told.arrived) {
            told.device = !matchMedia('(pointer: coarse)').matches
                ? 'desktop'
                : w < 600
                  ? 'phone'
                  : 'tablet';
            told.referrer = from;
            ['utm_source', 'utm_medium', 'utm_campaign'].forEach(function (k) {
                if (said.get(k)) told[k] = said.get(k).slice(0, 150);
            });
            // Only that it was an ad's click, not which one.
            ['gclid', 'msclkid', 'ttclid', 'fbclid'].forEach(function (k) {
                if (said.get(k)) told.click = k;
            });
        }
        fetch('/cms-latogatas', {
            method: 'POST',
            keepalive: true,
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(told),
        }).catch(function () {});
    }
    if (d.prerendering)
        d.addEventListener('prerenderingchange', send, { once: true });
    else send();
})();
