// Writes resources/builder/icons.json from the Lucide icons the admin
// already uses (@lucide/vue, ISC licence): name → the inner SVG markup.
// Both renderers (PHP and TS) draw the Icon element from this one file,
// so their output is the same byte for byte. Run after updating Lucide:
//   node scripts/build-icons.mjs
import { readdirSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { pathToFileURL } from 'node:url';

const folder = 'node_modules/@lucide/vue/dist/esm/icons';
const icons = {};

for (const file of readdirSync(folder)
    .filter((name) => name.endsWith('.mjs'))
    .sort()) {
    // Each icon module exports its data next to the component.
    const { __iconData: data } = await import(
        pathToFileURL(resolve(folder, file)).href
    );

    if (!data?.name || !Array.isArray(data.node)) {
        continue;
    }

    const escape = (value) =>
        String(value)
            .replaceAll('&', '&amp;')
            .replaceAll('"', '&quot;')
            .replaceAll('<', '&lt;');
    icons[data.name] = data.node
        .map(
            ([tag, attributes]) =>
                `<${tag}${Object.entries(attributes)
                    .filter(([key]) => key !== 'key')
                    .map(([key, value]) => ` ${key}="${escape(value)}"`)
                    .join('')}/>`,
        )
        .join('');
}

const sorted = Object.fromEntries(
    Object.entries(icons).sort(([a], [b]) => (a < b ? -1 : 1)),
);
writeFileSync('resources/builder/icons.json', JSON.stringify(sorted) + '\n');
console.log(`${Object.keys(sorted).length} icons`);
