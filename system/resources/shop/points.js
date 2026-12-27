// The search of pickup points at the checkout (D-155): the server answers it, nothing is loaded from the carrier.
window.cmsPoints = function (options) {
    var text = options.text;
    var dialog = document.createElement('dialog');
    var title = document.createElement('h2');
    var form = document.createElement('form');
    var label = document.createElement('label');
    var input = document.createElement('input');
    var search = document.createElement('button');
    var close = document.createElement('button');
    var status = document.createElement('p');
    var list = document.createElement('ul');
    var asked = 0;

    dialog.className = 'shop-point-search';
    title.id = 'cms-point-title';
    title.textContent = text.pick;
    dialog.setAttribute('aria-labelledby', title.id);
    input.type = 'search';
    input.id = 'cms-point-text';
    input.maxLength = 60;
    input.className = 'b-form-input';
    input.value = options.place;
    label.htmlFor = input.id;
    label.className = 'b-form-label';
    label.textContent = text.search_label;
    search.type = 'submit';
    search.className = 'b-button';
    search.textContent = text.search;
    close.type = 'button';
    close.className = 'shop-point-close';
    close.textContent = '×';
    close.setAttribute('aria-label', text.close);
    status.setAttribute('role', 'status');
    form.append(label, input, search);
    dialog.append(title, close, form, status, list);

    function show(points) {
        list.textContent = '';
        status.textContent = points.length
            ? text.found.replace(':count', points.length)
            : text.none;
        points.forEach(function (point) {
            var item = document.createElement('li');
            var button = document.createElement('button');
            var name = document.createElement('strong');
            var address = document.createElement('span');

            button.type = 'button';
            name.textContent = point.name;
            address.textContent =
                point.zip + ' ' + point.city + ', ' + point.address;
            button.append(name, address);
            button.addEventListener('click', function () {
                options.chosen(
                    point.id,
                    point.name + ', ' + address.textContent,
                );
                dialog.close();
            });
            item.append(button);
            list.append(item);
        });
    }

    function find() {
        var number = ++asked;
        var data = new FormData();

        if (input.value.trim().length < 2) {
            input.focus();
            return;
        }

        data.append('carrier', options.carrier);
        data.append('country', options.country);
        data.append('q', input.value);
        status.textContent = text.searching;
        fetch(options.url, {
            method: 'POST',
            body: data,
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
        })
            .then(function (response) {
                return response.json().then(function (answer) {
                    if (!response.ok) {
                        throw new Error(answer.message || text.error);
                    }

                    return answer.points;
                });
            })
            .then(function (points) {
                // An answer that comes after a newer question is left.
                if (number === asked) {
                    show(points);
                }
            })
            .catch(function (error) {
                if (number === asked) {
                    list.textContent = '';
                    status.textContent =
                        error instanceof SyntaxError ||
                        error instanceof TypeError
                            ? text.error
                            : error.message;
                }
            });
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        find();
    });
    close.addEventListener('click', function () {
        dialog.close();
    });
    dialog.addEventListener('close', function () {
        dialog.remove();
        options.back.focus();
    });
    // It is a part of the shop's page: its styles reach it there.
    options.home.append(dialog);
    dialog.showModal();
    input.focus();

    if (input.value) {
        find();
    }
};
