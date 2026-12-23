/*
 * The template language of the elements (D-134): the browser's twin of
 * App\Builder\Rendering\TemplateEngine. It is the small part of Liquid the
 * templates use; what it knows is listed there. Both run the cases of
 * tests/fixtures/builder-templates and have to give the same bytes, so a
 * change here is a change there too.
 */

type Fixed = string | number | boolean | null;

type Operand =
    | { kind: 'fixed'; value: Fixed }
    | { kind: 'path'; path: string[] };

type Sign = '==' | '!=' | '<' | '>' | '<=' | '>=';

type Condition =
    | { is: 'true'; of: Operand }
    | { is: 'compare'; sign: Sign; left: Operand; right: Operand }
    | { is: 'and' | 'or'; left: Condition; right: Condition }
    | { is: 'not'; of: Condition };

type Printed = { operand: Operand; fallback: Operand | null };

type Branch = { when: Condition | null; body: TemplateNode[] };

type TemplateNode =
    | { is: 'text'; text: string }
    | { is: 'print'; value: Printed }
    | { is: 'if'; branches: Branch[] }
    | { is: 'for'; name: string; list: Operand; body: TemplateNode[] }
    | { is: 'assign'; name: string; value: Printed };

type Part =
    | { kind: 'text'; value: string }
    | { kind: 'number'; value: number }
    | { kind: 'sign'; value: string }
    | { kind: 'word'; value: string };

type Names = Record<string, unknown>;

/** A template may not run away with memory or time (spec 3.3). */
const MAX_OUTPUT = 5_000_000;
const MAX_TURNS = 100_000;

const TOKEN = /(\{\{-?[\s\S]*?-?\}\}|\{%-?[\s\S]*?-?%\})/;

const PART =
    /[ \t\r\n]*(?:("[^"]*"|'[^']*')|(-?[0-9]+(?:\.[0-9]+)?)(?![A-Za-z0-9_.])|(==|!=|<=|>=|<|>|\||:|=)|([A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z0-9_]+)*))/y;

/** Words of Liquid this engine does not know: better told than silently read as a missing value. */
const UNKNOWN_WORDS = ['contains', 'empty', 'blank', 'and', 'or', 'in'];

const SIGNS: readonly string[] = ['==', '!=', '<', '>', '<=', '>='];

const ALONE = ['else', 'endif', 'endunless', 'endfor', 'comment', 'endcomment'];

const CLOSING = ['else', 'elsif', 'endif', 'endunless', 'endfor', 'endcomment'];

// White space is the same few signs in both languages (PHP's and JavaScript's \s differ).
const trimStart = (text: string): string => text.replace(/^[ \t\r\n]+/, '');
const trimEnd = (text: string): string => text.replace(/[ \t\r\n]+$/, '');

const parsed = new Map<string, TemplateNode[]>();

export function renderTemplate(template: string, data: Names): string {
    return draw(nodesOf(template), { ...data }, { turns: 0, length: 0 });
}

/** Why a template cannot be used (a syntax error), or null. */
export function templateProblem(template: string): string | null {
    try {
        nodesOf(template);

        return null;
    } catch (error) {
        return error instanceof Error ? error.message : String(error);
    }
}

function nodesOf(template: string): TemplateNode[] {
    let nodes = parsed.get(template);

    if (!nodes) {
        nodes = parse(template);
        parsed.set(template, nodes);
    }

    return nodes;
}

// --- Reading a template -----------------------------------------------------

/** Text at the even places, a tag or an output at the odd ones. */
type Reader = { pieces: string[]; at: number };

function parse(template: string): TemplateNode[] {
    const reader: Reader = { pieces: template.split(TOKEN), at: 0 };
    const nodes = block(reader, []);

    if (reader.at < reader.pieces.length) {
        throw new Error(
            `A tag is closed that was not opened: ${reader.pieces[reader.at].trim()}`,
        );
    }

    return nodes;
}

/** The nodes up to one of the closing tags (left for the caller to read). */
function block(reader: Reader, until: string[]): TemplateNode[] {
    const { pieces } = reader;
    const nodes: TemplateNode[] = [];

    while (reader.at < pieces.length) {
        const at = reader.at;
        const piece = pieces[at];

        if (at % 2 === 0) {
            let text = piece;

            // The dashes of the neighbours take the white space on their side.
            if (at > 0 && /-[%}]\}$/.test(pieces[at - 1])) {
                text = trimStart(text);
            }

            if (at + 1 < pieces.length && /^\{[{%]-/.test(pieces[at + 1])) {
                text = trimEnd(text);
            }

            if (text.includes('{{') || text.includes('{%')) {
                throw new Error('A tag is not closed.');
            }

            if (text !== '') {
                nodes.push({ is: 'text', text });
            }

            reader.at++;

            continue;
        }

        if (piece.startsWith('{{')) {
            nodes.push({ is: 'print', value: printed(inner(piece)) });
            reader.at++;

            continue;
        }

        const [tag, rest] = tagOf(piece);

        if (until.includes(tag)) {
            return nodes;
        }

        reader.at++;

        if (tag === 'if' || tag === 'unless') {
            nodes.push(branches(reader, tag, rest));
        } else if (tag === 'for') {
            nodes.push(loop(reader, rest));
        } else if (tag === 'assign') {
            nodes.push(assignment(rest));
        } else if (tag === 'comment') {
            comment(reader);
        } else {
            throw new Error(
                CLOSING.includes(tag)
                    ? `A tag is closed that was not opened: ${tag}`
                    : `The tag "${tag}" is not supported.`,
            );
        }
    }

    if (until.length > 0) {
        throw new Error(
            `A tag is not closed: ${until.join(' or ')} is missing.`,
        );
    }

    return nodes;
}

/** What stands between the braces. */
function inner(piece: string): string {
    return trimEnd(trimStart(piece.replace(/^\{[{%]-?|-?[%}]\}$/g, '')));
}

/** The name of a tag and what follows it. */
function tagOf(piece: string): [string, string] {
    const text = inner(piece);
    const match = /^([a-z]+)(?:[ \t\r\n]+([\s\S]*))?$/.exec(text);

    if (!match) {
        throw new Error(`A tag cannot be read: ${text}`);
    }

    const rest = match[2] ?? '';

    if (rest !== '' && ALONE.includes(match[1])) {
        throw new Error(`Nothing may follow "${match[1]}": ${rest}`);
    }

    return [match[1], rest];
}

function branches(
    reader: Reader,
    tag: 'if' | 'unless',
    rest: string,
): TemplateNode {
    const end = `end${tag}`;
    const first = condition(rest);
    const found: Branch[] = [];
    let current: Condition | null =
        tag === 'unless' ? { is: 'not', of: first } : first;

    while (true) {
        const body = block(
            reader,
            tag === 'if' ? ['elsif', 'else', end] : ['else', end],
        );
        found.push({ when: current, body });
        const [closing, after] = tagOf(reader.pieces[reader.at]);
        reader.at++;

        if (closing === end) {
            return { is: 'if', branches: found };
        }

        // After "else" nothing but the end may come.
        if (current === null) {
            throw new Error(`After "else" only ${end} may come.`);
        }

        current = closing === 'elsif' ? condition(after) : null;
    }
}

function loop(reader: Reader, rest: string): TemplateNode {
    const parts = partsOf(rest);

    if (
        parts.length !== 3 ||
        parts[0].kind !== 'word' ||
        parts[0].value.includes('.') ||
        parts[1].kind !== 'word' ||
        parts[1].value !== 'in' ||
        parts[2].kind !== 'word'
    ) {
        throw new Error(`A loop is written as "for item in list": ${rest}`);
    }

    const body = block(reader, ['endfor']);
    reader.at++;

    return { is: 'for', name: parts[0].value, list: operand(parts[2]), body };
}

function assignment(rest: string): TemplateNode {
    const match =
        /^([A-Za-z_][A-Za-z0-9_]*)[ \t\r\n]*=(?!=)[ \t\r\n]*([\s\S]+)$/.exec(
            rest,
        );

    if (!match) {
        throw new Error(`A value is set as "assign name = value": ${rest}`);
    }

    return { is: 'assign', name: match[1], value: printed(match[2]) };
}

function comment(reader: Reader): void {
    // Nothing inside is read: it may hold half-written tags.
    for (; reader.at < reader.pieces.length; reader.at++) {
        if (
            reader.at % 2 === 1 &&
            /^\{%-?[ \t\r\n]*endcomment[ \t\r\n]*-?%\}$/.test(
                reader.pieces[reader.at],
            )
        ) {
            reader.at++;

            return;
        }
    }

    throw new Error('A tag is not closed: endcomment is missing.');
}

/** A condition: comparisons joined by "and" / "or", grouped from the right. */
function condition(text: string): Condition {
    const parts = partsOf(text);
    const place = { at: 0 };
    const found = joined(parts, place, text);

    if (place.at < parts.length) {
        throw new Error(`A condition cannot be read: ${text}`);
    }

    return found;
}

function joined(parts: Part[], place: { at: number }, text: string): Condition {
    if (place.at >= parts.length) {
        throw new Error(`A condition is missing: ${text}`);
    }

    const left = operand(parts[place.at++]);
    let comparison: Condition = { is: 'true', of: left };
    const sign = parts[place.at];

    if (sign && sign.kind === 'sign' && SIGNS.includes(sign.value)) {
        place.at++;

        if (place.at >= parts.length) {
            throw new Error(`A condition cannot be read: ${text}`);
        }

        comparison = {
            is: 'compare',
            sign: sign.value as Sign,
            left,
            right: operand(parts[place.at++]),
        };
    }

    const word = parts[place.at];

    if (
        word &&
        word.kind === 'word' &&
        (word.value === 'and' || word.value === 'or')
    ) {
        place.at++;

        return {
            is: word.value,
            left: comparison,
            right: joined(parts, place, text),
        };
    }

    return comparison;
}

/** A value to print or to set: an operand, and "default" after it if asked. */
function printed(text: string): Printed {
    const parts = partsOf(text);

    if (parts.length === 0) {
        throw new Error('An output is empty.');
    }

    const value: Printed = { operand: operand(parts[0]), fallback: null };

    if (parts.length === 1) {
        return value;
    }

    if (
        parts.length !== 5 ||
        parts[1].kind !== 'sign' ||
        parts[1].value !== '|' ||
        parts[2].kind !== 'word' ||
        parts[3].kind !== 'sign' ||
        parts[3].value !== ':'
    ) {
        throw new Error(`A value cannot be read: ${text}`);
    }

    if (parts[2].value !== 'default') {
        throw new Error(`The filter "${parts[2].value}" is not supported.`);
    }

    return { ...value, fallback: operand(parts[4]) };
}

function operand(part: Part): Operand {
    if (part.kind === 'text' || part.kind === 'number') {
        return { kind: 'fixed', value: part.value };
    }

    if (part.kind !== 'word') {
        throw new Error(`A value is expected, not "${part.value}".`);
    }

    if (part.value === 'true' || part.value === 'false') {
        return { kind: 'fixed', value: part.value === 'true' };
    }

    if (part.value === 'nil' || part.value === 'null') {
        return { kind: 'fixed', value: null };
    }

    if (UNKNOWN_WORDS.includes(part.value)) {
        throw new Error(`"${part.value}" is not supported here.`);
    }

    return { kind: 'path', path: part.value.split('.') };
}

/** The words of a tag: texts in quotes, numbers, signs and names. */
function partsOf(source: string): Part[] {
    const text = trimEnd(source);
    const parts: Part[] = [];
    let at = 0;

    while (at < text.length) {
        PART.lastIndex = at;
        const match = PART.exec(text);

        if (!match) {
            throw new Error(
                `This cannot be read: ${trimStart(text.slice(at))}`,
            );
        }

        at += match[0].length;

        if (match[1] !== undefined) {
            parts.push({ kind: 'text', value: match[1].slice(1, -1) });
        } else if (match[2] !== undefined) {
            parts.push({ kind: 'number', value: Number(match[2]) });
        } else if (match[3] !== undefined) {
            parts.push({ kind: 'sign', value: match[3] });
        } else {
            parts.push({ kind: 'word', value: match[4] });
        }
    }

    return parts;
}

// --- Drawing ------------------------------------------------------------------

/** How much was written and repeated so far. */
type Count = { turns: number; length: number };

/** Every value by its name; a loop and "assign" write into it. */
function draw(nodes: TemplateNode[], names: Names, count: Count): string {
    let html = '';

    for (const node of nodes) {
        let piece = '';

        if (node.is === 'text') {
            piece = node.text;
        } else if (node.is === 'print') {
            piece = textOf(valueOf(node.value, names));
        } else if (node.is === 'if') {
            piece = chosen(node.branches, names, count);
        } else if (node.is === 'for') {
            piece = repeated(node, names, count);
        } else {
            names[node.name] = valueOf(node.value, names);
        }

        count.length += piece.length;

        if (count.length > MAX_OUTPUT) {
            throw new Error('The template writes too much.');
        }

        html += piece;
    }

    return html;
}

function chosen(branchList: Branch[], names: Names, count: Count): string {
    for (const branch of branchList) {
        if (branch.when === null || holds(branch.when, names)) {
            // What it wrote is counted by the caller, once.
            const before = count.length;
            const html = draw(branch.body, names, count);
            count.length = before;

            return html;
        }
    }

    return '';
}

function repeated(
    node: Extract<TemplateNode, { is: 'for' }>,
    names: Names,
    count: Count,
): string {
    const list = read(node.list, names);

    if (!Array.isArray(list) || list.length === 0) {
        return '';
    }

    // The loop's own names are there only inside it; what "assign" sets stays.
    const kept: [string, boolean, unknown][] = [node.name, 'forloop'].map(
        (key) => [key, own(names, key), names[key]],
    );
    const before = count.length;
    let html = '';

    list.forEach((item: unknown, index: number) => {
        if (++count.turns > MAX_TURNS) {
            throw new Error('The template repeats too many times.');
        }

        names[node.name] = item;
        names.forloop = {
            index: index + 1,
            index0: index,
            first: index === 0,
            last: index === list.length - 1,
            length: list.length,
        };
        html += draw(node.body, names, count);
    });

    count.length = before;

    for (const [key, was, value] of kept) {
        if (was) {
            names[key] = value;
        } else {
            delete names[key];
        }
    }

    return html;
}

function holds(condition: Condition, names: Names): boolean {
    switch (condition.is) {
        case 'true':
            return isTrue(read(condition.of, names));
        case 'compare': {
            const left = read(condition.left, names);
            const right = read(condition.right, names);

            if (condition.sign === '==') {
                return same(left, right);
            }

            if (condition.sign === '!=') {
                return !same(left, right);
            }

            return ordered(condition.sign, left, right);
        }
        case 'and':
            return (
                holds(condition.left, names) && holds(condition.right, names)
            );
        case 'or':
            return (
                holds(condition.left, names) || holds(condition.right, names)
            );
        default:
            return !holds(condition.of, names);
    }
}

function valueOf(value: Printed, names: Names): unknown {
    const found = read(value.operand, names);

    // Like Liquid's "default": for nil, false, an empty text and an empty list.
    return value.fallback !== null &&
        (found === null || found === false || found === '' || isEmpty(found))
        ? read(value.fallback, names)
        : found;
}

function read(operand: Operand, names: Names): unknown {
    if (operand.kind === 'fixed') {
        return operand.value;
    }

    let found: unknown = names;

    for (let depth = 0; depth < operand.path.length; depth++) {
        const key = operand.path[depth];

        if (isMap(found) && !isEmpty(found)) {
            found = own(found, key) ? found[key] : null;
        } else if (depth > 0 && (Array.isArray(found) || isMap(found))) {
            // What a list can tell of itself (an empty map is an empty list: PHP has one kind for both).
            const list: unknown[] = Array.isArray(found) ? found : [];
            found =
                key === 'size'
                    ? list.length
                    : key === 'first'
                      ? list[0]
                      : key === 'last'
                        ? list[list.length - 1]
                        : null;
        } else {
            return null;
        }

        if (found === null || found === undefined) {
            return null;
        }
    }

    return found;
}

function isMap(value: unknown): value is Names {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function isEmpty(value: unknown): boolean {
    return Array.isArray(value)
        ? value.length === 0
        : isMap(value) && Object.keys(value).length === 0;
}

function own(value: Names, key: string): boolean {
    return Object.prototype.hasOwnProperty.call(value, key);
}

function isTrue(value: unknown): boolean {
    return value !== null && value !== undefined && value !== false;
}

/** Only the same kind can be the same: 3 is not "3", nil is not "". */
function same(left: unknown, right: unknown): boolean {
    const a = left ?? null;
    const b = right ?? null;

    if (a === null || b === null) {
        return a === b;
    }

    return typeof a === typeof b &&
        (typeof a === 'boolean' ||
            typeof a === 'number' ||
            typeof a === 'string')
        ? a === b
        : false;
}

/** Smaller and greater are for numbers; anything else is neither. */
function ordered(sign: Sign, left: unknown, right: unknown): boolean {
    if (typeof left !== 'number' || typeof right !== 'number') {
        return false;
    }

    return sign === '<'
        ? left < right
        : sign === '>'
          ? left > right
          : sign === '<='
            ? left <= right
            : left >= right;
}

function textOf(value: unknown): string {
    if (typeof value === 'string') {
        return value;
    }

    if (typeof value === 'boolean') {
        return value ? 'true' : 'false';
    }

    if (typeof value === 'number') {
        return Number.isFinite(value) ? String(value) : '';
    }

    return Array.isArray(value) ? value.map(textOf).join('') : '';
}
