// The reviews of a product: filter, order, and more of them; the form.
// Without it every review is on the page and the form works as it is.
document.querySelectorAll('[data-cms-reviews]').forEach(function (box) {
    var list = box.querySelector('.b-review-list'), more = box.querySelector('[data-more]'), tools = box.querySelector('[data-tools]'), status = box.querySelector('[data-status]');
    if (!list || !more) return;
    var all = [].slice.call(list.children), step = 10, limit = step;
    function draw(told) {
        var wanted = [].slice.call(box.querySelectorAll('[data-filter]:checked')).map(function (input) { return input.getAttribute('data-filter'); });
        var sort = box.querySelector('[data-sort]'), order = sort ? sort.value : 'new';
        var rows = all.filter(function (row) { return wanted.every(function (name) { return row.hasAttribute('data-' + name); }); });
        if (order !== 'new') rows.sort(function (a, b) { return (order === 'high' ? -1 : 1) * (a.getAttribute('data-rating') - b.getAttribute('data-rating')); });
        all.forEach(function (row) { row.hidden = true; });
        (order === 'new' ? all : rows).forEach(function (row) { list.appendChild(row); });
        rows.slice(0, limit).forEach(function (row) { row.hidden = false; });
        more.hidden = rows.length <= limit;
        if (told) status.textContent = texts.shown.replace(':shown', Math.min(limit, rows.length)).replace(':count', rows.length);
    }
    if (tools) {
        tools.hidden = false;
        tools.addEventListener('change', function () { limit = step; draw(true); });
    }
    more.addEventListener('click', function () {
        var from = limit;
        limit += step;
        draw(true);
        // The keyboard goes on with the first new one.
        var next = [].slice.call(list.children).filter(function (row) { return !row.hidden; })[from];
        if (next) { next.tabIndex = -1; next.focus({ preventScroll: true }); }
    });
    draw(false);
});
document.querySelectorAll('[data-cms-review-form]').forEach(function (form) {
    var opened = Date.now(), input = form.querySelector('input[type=file]'), ready = false;
    // A photo of a phone is made smaller here: it is quicker to send, and the server can open it.
    function smaller(file) {
        return createImageBitmap(file, { imageOrientation: 'from-image' }).then(function (image) {
            var part = Math.min(1, 1600 / Math.max(image.width, image.height)), canvas = document.createElement('canvas');
            canvas.width = Math.round(image.width * part);
            canvas.height = Math.round(image.height * part);
            canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height);
            return new Promise(function (done) { canvas.toBlob(function (blob) { done(blob ? new File([blob], 'photo.jpg', { type: 'image/jpeg' }) : file); }, 'image/jpeg', .85); });
        }).catch(function () { return file; });
    }
    form.addEventListener('submit', function (event) {
        form.elements._elapsed.value = String(Date.now() - opened);
        var files = input ? [].slice.call(input.files) : [];
        if (ready || !files.length || !window.createImageBitmap || !window.DataTransfer || files.length > +form.getAttribute('data-max')) return;
        event.preventDefault();
        var button = form.querySelector('[type=submit]');
        button.disabled = true;
        void Promise.all(files.map(smaller)).then(function (made) {
            var carrier = new DataTransfer();
            made.forEach(function (file) { carrier.items.add(file); });
            input.files = carrier.files;
        }).catch(function () {}).then(function () { ready = true; button.disabled = false; form.requestSubmit(button); });
    });
});
