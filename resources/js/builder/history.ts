/**
 * Undo and redo over snapshots. Changes close to each other (typing) are
 * merged into one step.
 */
export class History {
    private past: string[] = [];
    private future: string[] = [];
    private lastPush = 0;

    constructor(
        private current: string,
        private readonly limit = 100,
        private readonly mergeMs = 600,
    ) {}

    /** Records the state after a change. */
    push(state: string, now = Date.now()): void {
        if (state === this.current) {
            return;
        }

        if (now - this.lastPush > this.mergeMs || this.past.length === 0) {
            this.past.push(this.current);
            this.past = this.past.slice(-this.limit);
        }

        this.current = state;
        this.future = [];
        this.lastPush = now;
    }

    undo(): string | null {
        const previous = this.past.pop();

        if (previous === undefined) {
            return null;
        }

        this.future.push(this.current);
        this.current = previous;
        this.lastPush = 0;

        return previous;
    }

    redo(): string | null {
        const next = this.future.pop();

        if (next === undefined) {
            return null;
        }

        this.past.push(this.current);
        this.current = next;
        this.lastPush = 0;

        return next;
    }

    get canUndo(): boolean {
        return this.past.length > 0;
    }

    get canRedo(): boolean {
        return this.future.length > 0;
    }
}
