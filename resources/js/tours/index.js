import { driver } from 'driver.js';
import 'driver.js/dist/driver.css';
import { hasSeen, markSeen, resolveSteps, seenKey } from './core.js';
import { findTour } from './definitions.js';

const AUTO_START_DELAY_MS = 700;

let activeTour = null;

function storage() {
    try {
        return window.localStorage;
    } catch {
        return null;
    }
}

function prefersReducedMotion() {
    return window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;
}

function currentPageTour() {
    return document.querySelector('[data-tour-page]')?.dataset.tourPage ?? null;
}

/** Another dialog (chat panel, preview modal, cart drawer) is already demanding attention. */
function somethingIsOpen() {
    return Array.from(document.querySelectorAll('[role="dialog"][aria-modal="true"]'))
        .some((dialog) => dialog.getClientRects().length > 0);
}

function start(id) {
    const tour = findTour(id);
    if (!tour) {
        return false;
    }
    const steps = resolveSteps(tour.steps, document);
    if (steps.length === 0) {
        return false;
    }

    activeTour?.destroy();
    activeTour = driver({
        steps,
        showProgress: steps.length > 1,
        progressText: '{{current}} of {{total}}',
        allowClose: true,
        animate: !prefersReducedMotion(),
        smoothScroll: !prefersReducedMotion(),
        stagePadding: 6,
        stageRadius: 14,
        overlayOpacity: 0.55,
        popoverClass: 'sunnytrips-tour',
        nextBtnText: 'Next',
        prevBtnText: 'Back',
        doneBtnText: 'Done',
        // Finishing or closing both count as seen, so a tour never nags.
        onDestroyed: () => {
            markSeen(storage(), seenKey(tour));
            activeTour = null;
        },
    });
    activeTour.drive();

    return true;
}

function autoStart() {
    const id = currentPageTour();
    const tour = id ? findTour(id) : null;
    if (!tour || hasSeen(storage(), seenKey(tour))) {
        return;
    }
    window.setTimeout(() => {
        if (!activeTour && !somethingIsOpen()) {
            start(id);
        }
    }, AUTO_START_DELAY_MS);
}

window.SunnyTour = {
    start,
    available: () => currentPageTour() !== null,
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', autoStart, { once: true });
} else {
    autoStart();
}
