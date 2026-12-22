import { describe, expect, it } from 'vitest';
import { guessFont } from './fontFiles';

describe('guessFont', () => {
    it.each([
        ['Inter-SemiBoldItalic.woff2', 'Inter', 'inter', '600', 'italic'],
        ['OpenSans-Regular.woff2', 'Open Sans', 'open-sans', '400', 'normal'],
        ['roboto-v30-latin-700.woff2', 'Roboto', 'roboto', '700', 'normal'],
        [
            'Montserrat-ExtraBold.woff2',
            'Montserrat',
            'montserrat',
            '800',
            'normal',
        ],
        [
            'playfair-display-italic.woff2',
            'Playfair Display',
            'playfair-display',
            '400',
            'italic',
        ],
        ['Lato_Light-webfont.woff2', 'Lato', 'lato', '300', 'normal'],
        ['proba-semibold.woff2', 'Proba', 'proba', '600', 'normal'],
    ])('%s', (file, family, key, weight, style) => {
        expect(guessFont(file)).toEqual({ family, key, weight, style });
    });
});
