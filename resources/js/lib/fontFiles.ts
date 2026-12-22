/** What a font file's name tells: "Inter-SemiBoldItalic.woff2" is Inter, 600, italic. */
export type FontGuess = {
    family: string;
    key: string;
    weight: string;
    style: 'normal' | 'italic';
};

/** Longest first, so "extrabold" is not taken for "bold". */
const WEIGHTS: [string, string][] = [
    ['extralight', '200'],
    ['ultralight', '200'],
    ['extrabold', '800'],
    ['ultrabold', '800'],
    ['semibold', '600'],
    ['demibold', '600'],
    ['hairline', '100'],
    ['regular', '400'],
    ['medium', '500'],
    ['normal', '400'],
    ['black', '900'],
    ['heavy', '900'],
    ['light', '300'],
    ['thin', '100'],
    ['bold', '700'],
    ['book', '400'],
];

export function guessFont(fileName: string): FontGuess {
    let name = fileName.replace(/\.woff2$/i, '');
    // What font services add: "-webfont", "-v20-latin", "_400".
    name = name.replace(/[-_ ]?(webfont|subset|latin(-ext)?|v\d+)\b/gi, '');
    let style: FontGuess['style'] = 'normal';
    let weight = '400';

    if (/italic|oblique/i.test(name)) {
        style = 'italic';
        name = name.replace(/italic|oblique/gi, '');
    }

    const number = /(?:^|[-_ ])([1-9]00)(?=$|[-_ ])/.exec(name);

    if (number) {
        weight = number[1];
        name = name.replace(number[0], '');
    } else {
        const lower = name.toLowerCase();
        const found = WEIGHTS.find(([word]) => lower.includes(word));

        if (found) {
            weight = found[1];
            name = name.replace(new RegExp(found[0], 'i'), '');
        }
    }

    const family = name
        // "OpenSans" → "Open Sans"
        .replace(/([a-z])([A-Z])/g, '$1 $2')
        .replace(/[^A-Za-z0-9 -]+/g, ' ')
        .replace(/[-_ ]+/g, ' ')
        .trim()
        // The media library keeps names in lower case: "Roboto", not "roboto".
        .replace(/\b[a-z]/g, (letter) => letter.toUpperCase())
        .slice(0, 60);
    const key = family
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^[^a-z]+|-+$/g, '')
        .slice(0, 40);

    return { family, key, weight, style };
}
