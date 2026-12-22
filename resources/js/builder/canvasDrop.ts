import type { Position } from './tree';

/**
 * Where a dragged element goes on the canvas (M12.5), from the pointer over
 * an element: before or after it (left/right in a row, above/below
 * otherwise), or inside it in its middle when it can hold others.
 */
export function dropPosition(
    rect: { left: number; top: number; width: number; height: number },
    x: number,
    y: number,
    canHold: boolean,
    horizontal: boolean,
): Position {
    const along = horizontal
        ? (x - rect.left) / Math.max(1, rect.width)
        : (y - rect.top) / Math.max(1, rect.height);

    if (canHold) {
        return along < 0.25 ? 'before' : along > 0.75 ? 'after' : 'inside';
    }

    return along < 0.5 ? 'before' : 'after';
}

/** The line or box that shows it, in the canvas's own coordinates. */
export function dropIndicator(
    rect: { left: number; top: number; width: number; height: number },
    position: Position,
    horizontal: boolean,
): { left: number; top: number; width: number; height: number } {
    if (position === 'inside') {
        return rect;
    }

    const at = position === 'before' ? 0 : 1;

    return horizontal
        ? {
              left: rect.left + rect.width * at - 2,
              top: rect.top,
              width: 4,
              height: rect.height,
          }
        : {
              left: rect.left,
              top: rect.top + rect.height * at - 2,
              width: rect.width,
              height: 4,
          };
}
