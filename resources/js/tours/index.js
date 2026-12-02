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

function icon(name) {
    const span = document.createElement('span');
    span.className = 'material-symbols-outlined';
    span.setAttribute('aria-hidden', 'true');
    span.textContent = name;

    return span;
}

/**
 * Dress driver.js's plain popover in the SunnyTrips style: a progress bar,
 * a "Guided tour" header with the step count, and icon buttons.
 */
function decoratePopover(popover, { config, state }) {
    const total = config.steps?.length ?? 1;
    const current = (state.activeIndex ?? 0) + 1;
    const isLast = current === total;

    popover.wrapper.querySelectorAll('.sunnytrips-tour-progress, .sunnytrips-tour-header').forEach((node) => node.remove());

    const progress = document.createElement('div');
    progress.className = 'sunnytrips-tour-progress';
    const bar = document.createElement('span');
    bar.style.width = `${Math.round((current / total) * 100)}%`;
    progress.append(bar);

    const header = document.createElement('div');
    header.className = 'sunnytrips-tour-header';
    const badge = document.createElement('span');
    badge.className = 'sunnytrips-tour-badge';
    badge.append(icon(current === 1 ? 'waving_hand' : isLast ? 'flag' : 'explore'));
    const label = document.createElement('span');
    label.className = 'sunnytrips-tour-label';
    label.textContent = 'Guided tour';
    header.append(badge, label);
    if (total > 1) {
        const count = document.createElement('span');
        count.className = 'sunnytrips-tour-count';
        count.textContent = `${current} of ${total}`;
        header.append(count);
    }

    popover.wrapper.prepend(progress);
    popover.wrapper.insertBefore(header, popover.title);

    popover.closeButton.replaceChildren(icon('close'));
    popover.closeButton.setAttribute('aria-label', 'Close tour');
    popover.previousButton.replaceChildren(icon('arrow_back'), document.createTextNode('Back'));
    popover.nextButton.replaceChildren(
        document.createTextNode(isLast ? 'Got it' : 'Next'),
        icon(isLast ? 'check' : 'arrow_forward'),
    );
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
        // The step count lives in the custom header (decoratePopover).
        showProgress: false,
        allowClose: true,
        animate: !prefersReducedMotion(),
        smoothScroll: !prefersReducedMotion(),
        stagePadding: 8,
        stageRadius: 16,
        overlayColor: '#04202b',
        overlayOpacity: 0.6,
        popoverClass: 'sunnytrips-tour',
        popoverOffset: 14,
        nextBtnText: 'Next',
        prevBtnText: 'Back',
        doneBtnText: 'Got it',
        onPopoverRender: decoratePopover,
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
