import { expect, test } from 'vite-plus/test';
import { renderTree } from './render';
import { compileDefaults, compileElements } from './styles';
import type { BuilderNode } from './types';

/*
 * BUILDER.md 13.: a page of 200 elements stays smooth. Every keystroke draws
 * the canvas again (HTML and CSS), so that has to fit well into 50 ms.
 */
function page(): BuilderNode[] {
    const sections: BuilderNode[] = [];

    for (let section = 0; section < 20; section++) {
        const children: BuilderNode[] = [];

        for (let item = 0; item < 9; item++) {
            const id = `n${section}x${item}`;
            children.push(
                item % 3 === 0
                    ? {
                          id,
                          type: 'heading',
                          settings: { text: `Cím ${id}` },
                          style: {
                              base: { color: '#111', 'font-size': '2rem' },
                              '@mobile': { 'font-size': '1.5rem' },
                          },
                      }
                    : {
                          id,
                          type: item % 3 === 1 ? 'text' : 'button',
                          settings: { text: `Szöveg ${id}` },
                          style: { ':hover': { opacity: '0.8' } },
                      },
            );
        }

        sections.push({
            id: `s${section}x`,
            type: 'section',
            settings: {},
            style: { base: { 'padding-top': '4rem' } },
            children: [
                {
                    id: `c${section}x`,
                    type: 'container',
                    settings: {},
                    style: {},
                    children,
                },
            ],
        });
    }

    return sections;
}

test('a page of 200 elements is drawn again well within 50 ms', () => {
    const tree = page();
    const draw = (): void => {
        renderTree(tree, { media: {}, editor: true });
        compileDefaults(tree);
        compileElements(tree, {});
    };

    draw();
    const runs = 10;
    const started = performance.now();

    for (let run = 0; run < runs; run++) {
        draw();
    }

    const average = (performance.now() - started) / runs;
    expect(average).toBeLessThan(25);
});
