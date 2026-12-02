/**
 * Framework-free helpers for the guided tours, kept separate from driver.js
 * so they can be unit tested under node:test.
 */

export const STORAGE_KEY = 'sunnytrips-tours-seen';

/** Versioned key, so bumping a tour's version shows the updated tour again. */
export function seenKey(tour) {
    return `${tour.id}@${tour.version}`;
}

function readSeen(storage) {
    try {
        const parsed = JSON.parse(storage?.getItem(STORAGE_KEY) ?? '[]');
        return Array.isArray(parsed) ? parsed.filter((entry) => typeof entry === 'string') : [];
    } catch {
        return [];
    }
}

export function hasSeen(storage, key) {
    return readSeen(storage).includes(key);
}

export function markSeen(storage, key) {
    const seen = readSeen(storage);
    if (seen.includes(key)) {
        return;
    }
    try {
        storage?.setItem(STORAGE_KEY, JSON.stringify([...seen, key]));
    } catch {
        // Private browsing or a full quota: the tour simply shows again next visit.
    }
}

function isVisible(element) {
    if (!element) {
        return false;
    }
    if (typeof element.getClientRects === 'function' && element.getClientRects().length === 0) {
        return false;
    }

    return true;
}

/**
 * Keep steps whose target is present and visible, plus element-less steps
 * (centered intro/outro). A missing section never breaks the tour.
 */
export function resolveSteps(steps, doc) {
    return steps.filter((step) => {
        if (!step.element) {
            return true;
        }

        return isVisible(doc.querySelector(step.element));
    });
}
