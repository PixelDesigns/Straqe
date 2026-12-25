export type ShopValue = {
    id: string;
    name: string;
    /** Of its swatch: a colour, or a picture from the library. */
    color: string | null;
    image: string | null;
};
export const LOOKS = ['list', 'buttons', 'swatches'] as const;
export type ShopOption = {
    id: string;
    name: string;
    /** How it is chosen on the product's page. */
    look: (typeof LOOKS)[number];
    values: ShopValue[];
};

export const newValue = (name: string): ShopValue => ({
    id: shortId(),
    name,
    color: null,
    image: null,
});
export type ShopVariant = {
    /** Null until it is saved. */
    id: string | null;
    /** The chosen value of each option, in the order of the options. */
    values: string[];
    sku: string | null;
    /** Net, as a plain decimal text; null: cannot be bought. */
    price: string | null;
    /** Net, lower than the price; counts in the sale's time window. */
    sale_price: string | null;
    stock: number;
    /** What the stock was when the editor got it; the server adds the difference. */
    stock_before: number;
    /** In grams. */
    weight: number | null;
    media: string | null;
    enabled: boolean;
};

export const MAX_VARIANTS = 100;

export function newVariant(values: string[] = []): ShopVariant {
    return {
        id: null,
        values,
        sku: null,
        price: null,
        sale_price: null,
        stock: 0,
        stock_before: 0,
        weight: null,
        media: null,
        enabled: true,
    };
}

/** A short id for an option or a value. */
export function shortId(): string {
    const letters = 'abcdefghijklmnopqrstuvwxyz0123456789';

    return Array.from(
        crypto.getRandomValues(new Uint8Array(6)),
        (byte) => letters[byte % letters.length],
    ).join('');
}

/** How many variants the options make; an option without a value does not count. */
export function countCombinations(options: ShopOption[]): number {
    return options.reduce(
        (count, option) => count * Math.max(1, option.values.length),
        1,
    );
}

/**
 * The variants after the options changed: one for every combination. What was
 * there keeps its price, number and stock; a new one starts with the price
 * and the weight of the first.
 */
export function rebuildVariants(
    options: ShopOption[],
    variants: ShopVariant[],
): ShopVariant[] {
    const combinations = options
        .filter((option) => option.values.length > 0)
        .reduce<string[][]>(
            (rows, option) =>
                rows.flatMap((row) =>
                    option.values.map((value) => [...row, value.id]),
                ),
            [[]],
        );
    const alive = new Set(
        options.flatMap((option) => option.values.map((value) => value.id)),
    );
    const left = [...variants];
    const take = (
        fits: (variant: ShopVariant) => boolean,
    ): ShopVariant | undefined => {
        const index = left.findIndex(fits);

        return index === -1 ? undefined : left.splice(index, 1)[0];
    };
    const sameAs = (values: string[]) => (variant: ShopVariant) =>
        variant.values.length === values.length &&
        values.every((value) => variant.values.includes(value));

    const exact = combinations.map((values) => take(sameAs(values)));

    return combinations.map((values, index) => {
        // An option came or went: the first that still fits goes on.
        const kept =
            exact[index] ??
            take((variant) =>
                variant.values
                    .filter((value) => alive.has(value))
                    .every((value) => values.includes(value)),
            );

        return kept
            ? { ...kept, values }
            : {
                  ...newVariant(values),
                  price: variants[0]?.price ?? null,
                  weight: variants[0]?.weight ?? null,
              };
    });
}
