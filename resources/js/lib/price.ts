/**
 * The prices of the shop, counted the same way as App\Shop\Pricing\Price:
 * whole ten-thousandths, never a float (tests/fixtures/shop/prices.json).
 * A price travels as a plain decimal text: "7866.1417".
 */
const UNIT = 10_000n;
/** Digits after the point; every other currency has two. */
const DIGITS: Record<string, number> = { HUF: 0 };

const divide = (amount: bigint, by: bigint): bigint =>
    (2n * amount + by) / (2n * by);

function toUnits(decimal: string): bigint | null {
    const match = /^(\d{1,9})(?:\.(\d{1,4}))?$/.exec(decimal);

    return match === null
        ? null
        : BigInt(match[1]) * UNIT + BigInt((match[2] ?? '').padEnd(4, '0'));
}

function toDecimal(amount: bigint): string {
    const fraction = String(amount % UNIT)
        .padStart(4, '0')
        .replace(/0+$/, '');

    return `${amount / UNIT}${fraction === '' ? '' : `.${fraction}`}`;
}

/** What the customer pays; null when the net price is not a price. */
export function grossOf(
    net: string,
    rate: number,
    currency: string,
): string | null {
    const amount = toUnits(net);
    const step = 10n ** BigInt(4 - (DIGITS[currency] ?? 2));

    return amount === null
        ? null
        : toDecimal(divide(amount * (UNIT + BigInt(rate)), UNIT * step) * step);
}

/** The net price behind a typed gross one. */
export function netOf(gross: string, rate: number): string | null {
    const amount = toUnits(gross);

    return amount === null
        ? null
        : toDecimal(divide(amount * UNIT, UNIT + BigInt(rate)));
}

/**
 * What somebody typed: "9 990", "12,50", "9.990" (a thousand separator when
 * three digits follow). Null when it is not a price.
 */
export function parseAmount(text: string): string | null {
    let plain = text.replace(/\s/g, '');

    if (plain.includes(',') || /^[1-9]\d{0,2}(\.\d{3})+$/.test(plain)) {
        plain = plain.replace(/\./g, '').replace(',', '.');
    }

    const amount = toUnits(plain);

    return amount === null ? null : toDecimal(amount);
}

/** "7 866,1417" for an input. */
export function showAmount(decimal: string): string {
    const [whole, fraction] = decimal.split('.');
    const grouped = whole.replace(/\B(?=(\d{3})+$)/g, '\u00a0');

    return fraction === undefined ? grouped : `${grouped},${fraction}`;
}
