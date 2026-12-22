/**
 * The names of the countries in every language a site can have, for the
 * checkout of the shop (resources/shop/countries/{language}.json). From the
 * Unicode data of Node; run again when a language is added (Locales::NATIVE).
 */
import { mkdirSync, writeFileSync } from 'node:fs';

const codes =
    'AD AE AF AG AI AL AM AO AR AT AU AZ BA BB BD BE BF BG BH BI BJ BN BO BR BS BT BW BY BZ CA CD CF CG CH CI CL CM CN CO CR CU CV CY CZ DE DJ DK DM DO DZ EC EE EG ER ES ET FI FJ FM FR GA GB GD GE GH GM GN GQ GR GT GW GY HK HN HR HT HU ID IE IL IN IQ IR IS IT JM JO JP KE KG KH KI KM KN KP KR KW KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MG MH MK ML MM MN MO MR MT MU MV MW MX MY MZ NA NE NG NI NL NO NP NR NZ OM PA PE PG PH PK PL PS PT PW PY QA RO RS RU RW SA SB SC SD SE SG SI SK SL SM SN SO SR SS ST SV SY SZ TD TG TH TJ TL TM TN TO TR TT TV TW TZ UA UG US UY UZ VA VC VE VN VU WS XK YE ZA ZM ZW'.split(
        ' ',
    );
const folder = new URL('../resources/shop/countries/', import.meta.url);
mkdirSync(folder, { recursive: true });

for (const locale of 'hu en de sk ro hr sr sl uk cs pl it fr es'.split(' ')) {
    const names = new Intl.DisplayNames([locale], { type: 'region' });
    const rows = codes
        .map((code) => [code, names.of(code)])
        .sort(([, a], [, b]) => a.localeCompare(b, locale));

    writeFileSync(
        new URL(`${locale}.json`, folder),
        `${JSON.stringify(Object.fromEntries(rows), null, 4)}\n`,
    );
}
