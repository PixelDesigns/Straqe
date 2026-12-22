/** Lower-case ULIDs, like Laravel's: new global classes get their id in the browser. */
const ALPHABET = '0123456789abcdefghjkmnpqrstvwxyz';

export function ulid(
    now = Date.now(),
    random: (bytes: Uint8Array) => Uint8Array = (bytes) =>
        crypto.getRandomValues(bytes),
): string {
    let time = '';
    let rest = now;

    for (let index = 0; index < 10; index++) {
        time = ALPHABET[rest % 32] + time;
        rest = Math.floor(rest / 32);
    }

    const bytes = random(new Uint8Array(16));
    let tail = '';

    for (let index = 0; index < 16; index++) {
        tail += ALPHABET[bytes[index] % 32];
    }

    return time + tail;
}
