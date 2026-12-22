/*
 * The logic of smart forms on the public page (M13.4): when a field shows,
 * what a calculated field gives, and the steps of a long form. The same
 * rules run on the server (App\Forms\Logic); tests/fixtures/forms holds
 * samples both must give alike. Plain ES5, put inline by FormMarkup: no
 * build step on the host.
 */
var CmsFormLogic = (function () {
    var FUNCTIONS = { min: 1, max: 1, round: 1, floor: 1, ceil: 1, abs: 1 };

    /* "{terulet} * 12000 + max({a}, 3)" → a tree; null when it is not one. */
    function parse(text) {
        var tokens = [],
            i = 0,
            match,
            re =
                /\s*(?:(\d+(?:\.\d+)?)|\{([a-z][a-z0-9_]{0,39})\}|([a-z]+)|([-+*/(),]))/y;
        text = String(text);
        while (i < text.length) {
            if (/^\s*$/.test(text.slice(i))) break;
            re.lastIndex = i;
            match = re.exec(text);
            if (!match) return null;
            tokens.push(
                match[1] !== undefined
                    ? { n: parseFloat(match[1]) }
                    : match[2] !== undefined
                      ? { f: match[2] }
                      : match[3] !== undefined
                        ? { fn: match[3] }
                        : { op: match[4] },
            );
            i = re.lastIndex;
        }
        var pos = 0,
            depth = 0;
        function peek(op) {
            var t = tokens[pos];
            return t && t.op === op;
        }
        function expr() {
            var left = term();
            while (left && (peek('+') || peek('-'))) {
                var op = tokens[pos++].op,
                    right = term();
                if (!right) return null;
                left = { op: op, a: left, b: right };
            }
            return left;
        }
        function term() {
            var left = factor();
            while (left && (peek('*') || peek('/'))) {
                var op = tokens[pos++].op,
                    right = factor();
                if (!right) return null;
                left = { op: op, a: left, b: right };
            }
            return left;
        }
        function factor() {
            var t = tokens[pos];
            if (!t || ++depth > 50) return null;
            pos++;
            if (t.n !== undefined) return { n: t.n };
            if (t.f !== undefined) return { f: t.f };
            if (t.op === '-') {
                var inner = factor();
                return inner && { op: 'neg', a: inner };
            }
            if (t.op === '(') {
                var e = expr();
                if (!e || !peek(')')) return null;
                pos++;
                return e;
            }
            if (t.fn !== undefined && FUNCTIONS[t.fn] && peek('(')) {
                pos++;
                var args = [];
                if (!peek(')')) {
                    do {
                        var arg = expr();
                        if (!arg) return null;
                        args.push(arg);
                    } while (peek(',') && ++pos);
                }
                if (
                    !peek(')') ||
                    args.length === 0 ||
                    ((t.fn === 'abs' || t.fn === 'floor' || t.fn === 'ceil') &&
                        args.length !== 1) ||
                    (t.fn === 'round' && args.length > 2)
                )
                    return null;
                pos++;
                return { fn: t.fn, args: args };
            }
            return null;
        }
        var tree = tokens.length ? expr() : null;
        return tree && pos === tokens.length ? tree : null;
    }

    function round(value, digits) {
        var scale = Math.pow(10, digits || 0);
        return (
            Math.round((value + (value >= 0 ? 1e-9 : -1e-9)) * scale) / scale
        );
    }

    /* The value of a tree; a field not given counts as 0, a division by zero as 0. */
    function evaluate(tree, values) {
        if (tree.n !== undefined) return tree.n;
        if (tree.f !== undefined) {
            var v = Number(values[tree.f]);
            return isFinite(v) ? v : 0;
        }
        if (tree.fn !== undefined) {
            var args = tree.args.map(function (arg) {
                return evaluate(arg, values);
            });
            switch (tree.fn) {
                case 'min':
                    return Math.min.apply(null, args);
                case 'max':
                    return Math.max.apply(null, args);
                case 'round':
                    return round(
                        args[0],
                        Math.max(0, Math.min(6, Math.floor(args[1] || 0))),
                    );
                case 'floor':
                    return Math.floor(args[0]);
                case 'ceil':
                    return Math.ceil(args[0]);
                default:
                    return Math.abs(args[0]);
            }
        }
        var a = evaluate(tree.a, values);
        if (tree.op === 'neg') return -a;
        var b = evaluate(tree.b, values);
        switch (tree.op) {
            case '+':
                return a + b;
            case '-':
                return a - b;
            case '*':
                return a * b;
            default:
                return b === 0 ? 0 : a / b;
        }
    }

    function calculate(formula, values) {
        var tree = parse(formula);
        var result = tree ? evaluate(tree, values) : 0;
        return isFinite(result) ? round(result, 6) : 0;
    }

    /* Whether a field shows: { match: all|any, rules: [{ field, op, value }] } over the answers. */
    function shows(conditions, answers) {
        if (!conditions || !conditions.rules || !conditions.rules.length)
            return true;
        var results = conditions.rules.map(function (rule) {
            var answer = answers[rule.field];
            var list = Array.isArray(answer)
                ? answer.map(String)
                : answer === undefined || answer === null || answer === ''
                  ? []
                  : [String(answer)];
            var wanted = String(rule.value === undefined ? '' : rule.value);
            switch (rule.op) {
                case 'filled':
                    return list.length > 0;
                case 'empty':
                    return list.length === 0;
                case 'is':
                    return list.indexOf(wanted) !== -1;
                case 'not':
                    return list.indexOf(wanted) === -1;
                case 'contains':
                    return list.some(function (item) {
                        return (
                            item.toLowerCase().indexOf(wanted.toLowerCase()) !==
                            -1
                        );
                    });
                case 'gt':
                    return list.length > 0 && Number(list[0]) > Number(wanted);
                case 'lt':
                    return list.length > 0 && Number(list[0]) < Number(wanted);
                default:
                    return true;
            }
        });
        return conditions.match === 'any'
            ? results.indexOf(true) !== -1
            : results.indexOf(false) === -1;
    }

    /* The page: shows and hides fields, counts, and turns the steps into pages. */
    function attach(form) {
        if (!form || form.cmsLogic) return;
        form.cmsLogic = true;
        var texts = JSON.parse(form.getAttribute('data-texts') || '{}');
        var locale = document.documentElement.lang || 'hu';

        function answers() {
            var result = {};
            Array.prototype.forEach.call(form.elements, function (input) {
                var m = /^f\[([a-z][a-z0-9_]*)\](\[\]|\[(last|first)\])?$/.exec(
                    input.name || '',
                );
                if (!m || input.disabled) return;
                if (
                    (input.type === 'checkbox' || input.type === 'radio') &&
                    !input.checked
                ) {
                    if (!(m[1] in result))
                        result[m[1]] = m[2] === '[]' ? [] : '';
                    return;
                }
                if (m[2] === '[]')
                    (result[m[1]] = result[m[1]] || []).push(input.value);
                else if (m[3])
                    result[m[1]] = (
                        (result[m[1]] || '') +
                        ' ' +
                        input.value
                    ).trim();
                else result[m[1]] = input.value;
            });
            return result;
        }

        function numbers(given) {
            var values = {};
            Array.prototype.forEach.call(
                form.querySelectorAll('[data-key]'),
                function (field) {
                    var key = field.getAttribute('data-key'),
                        total = 0;
                    if (field.hidden) {
                        values[key] = 0;
                        return;
                    }
                    var output = field.querySelector('output[data-formula]');
                    if (output) {
                        values[key] = calculate(
                            output.getAttribute('data-formula'),
                            values,
                        );
                        return;
                    }
                    var answer = given[key];
                    Array.prototype.forEach.call(
                        field.querySelectorAll('[data-value]'),
                        function (choice) {
                            if (choice.checked || choice.selected)
                                total +=
                                    Number(choice.getAttribute('data-value')) ||
                                    0;
                        },
                    );
                    values[key] = field.querySelector('[data-value]')
                        ? total
                        : isFinite(Number(answer)) && answer !== ''
                          ? Number(answer)
                          : 0;
                },
            );
            return values;
        }

        function refresh() {
            var given = answers();
            Array.prototype.forEach.call(
                form.querySelectorAll('[data-show]'),
                function (field) {
                    var on = shows(
                        JSON.parse(field.getAttribute('data-show')),
                        given,
                    );
                    field.hidden = !on;
                    Array.prototype.forEach.call(
                        field.querySelectorAll('input,select,textarea'),
                        function (input) {
                            input.disabled = !on;
                        },
                    );
                },
            );
            var values = numbers(answers());
            Array.prototype.forEach.call(
                form.querySelectorAll('output[data-formula]'),
                function (output) {
                    var digits =
                        Number(output.getAttribute('data-decimals')) || 0;
                    var value = calculate(
                        output.getAttribute('data-formula'),
                        values,
                    );
                    output.value =
                        (output.getAttribute('data-prefix') || '') +
                        value.toLocaleString(locale, {
                            minimumFractionDigits: digits,
                            maximumFractionDigits: digits,
                        }) +
                        (output.getAttribute('data-suffix') || '');
                },
            );
        }

        var steps = form.querySelectorAll('.b-form-step'),
            current = 0;
        var nav,
            progress,
            back,
            next,
            submit = form.querySelector('.b-form-submit');

        function show(index) {
            current = Math.max(0, Math.min(steps.length - 1, index));
            Array.prototype.forEach.call(steps, function (step, i) {
                step.hidden = i !== current;
            });
            progress.textContent = (texts.step || '{n}/{total}')
                .replace('{n}', current + 1)
                .replace('{total}', steps.length);
            back.hidden = current === 0;
            next.hidden = current === steps.length - 1;
            submit.hidden = current !== steps.length - 1;
        }

        function valid() {
            var inputs = steps[current].querySelectorAll(
                'input,select,textarea',
            );
            for (var i = 0; i < inputs.length; i++) {
                if (
                    !inputs[i].disabled &&
                    inputs[i].offsetParent !== null &&
                    !inputs[i].checkValidity()
                ) {
                    inputs[i].reportValidity();
                    return false;
                }
            }
            return true;
        }

        if (steps.length > 1) {
            progress = document.createElement('p');
            progress.className = 'b-form-progress';
            progress.setAttribute('aria-live', 'polite');
            form.insertBefore(progress, form.querySelector('.b-form-fields'));
            nav = document.createElement('div');
            nav.className = 'b-form-nav';
            back = document.createElement('button');
            back.type = 'button';
            back.className = 'b-form-back';
            back.textContent = texts.back || 'Vissza';
            next = document.createElement('button');
            next.type = 'button';
            next.className = 'b-form-next';
            next.textContent = texts.next || 'Tovább';
            back.addEventListener('click', function () {
                show(current - 1);
                /* On the first step the button hides itself: the focus must not fall off the form. */
                var first = steps[current].querySelector(
                    'input:not([disabled]),select:not([disabled]),textarea:not([disabled])',
                );
                if (first) first.focus();
            });
            next.addEventListener('click', function () {
                if (valid()) {
                    show(current + 1);
                    var first = steps[current].querySelector(
                        'input:not([disabled]),select:not([disabled]),textarea:not([disabled])',
                    );
                    if (first) first.focus();
                }
            });
            nav.appendChild(back);
            nav.appendChild(next);
            submit.parentNode.insertBefore(nav, submit);
            nav.appendChild(submit);
            show(0);
            /* The answer of the server marks a field: its step comes forward. */
            new MutationObserver(function () {
                var wrong = form.querySelector('[aria-invalid="true"]');
                for (var i = 0; wrong && i < steps.length; i++)
                    if (steps[i].contains(wrong) && i !== current) {
                        show(i);
                        wrong.focus();
                    }
            }).observe(form, {
                attributes: true,
                subtree: true,
                attributeFilter: ['aria-invalid'],
            });
        }

        form.addEventListener('input', refresh);
        form.addEventListener('change', refresh);
        refresh();
    }

    return { parse: parse, calculate: calculate, shows: shows, attach: attach };
})();

if (typeof module !== 'undefined') module.exports = CmsFormLogic;
