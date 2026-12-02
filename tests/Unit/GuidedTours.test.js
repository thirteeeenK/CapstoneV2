import assert from 'node:assert/strict';
import { test } from 'node:test';
import { STORAGE_KEY, hasSeen, markSeen, resolveSteps, seenKey } from '../../resources/js/tours/core.js';
import { findTour, tours } from '../../resources/js/tours/definitions.js';

function memoryStorage(initial = {}) {
    const data = { ...initial };

    return {
        data,
        getItem: (key) => (key in data ? data[key] : null),
        setItem: (key, value) => { data[key] = String(value); },
    };
}

const visible = { getClientRects: () => [{}] };
const hidden = { getClientRects: () => [] };

function fakeDocument(elements) {
    return { querySelector: (selector) => elements[selector] ?? null };
}

test('seen keys include the tour version so updated tours show again', () => {
    assert.equal(seenKey({ id: 'traveler.dashboard', version: 1 }), 'traveler.dashboard@1');
    assert.notEqual(seenKey({ id: 'traveler.dashboard', version: 1 }), seenKey({ id: 'traveler.dashboard', version: 2 }));
});

test('marking a tour seen persists it once and is remembered', () => {
    const storage = memoryStorage();
    assert.equal(hasSeen(storage, 'admin.reviews@1'), false);

    markSeen(storage, 'admin.reviews@1');
    markSeen(storage, 'admin.reviews@1');

    assert.equal(hasSeen(storage, 'admin.reviews@1'), true);
    assert.deepEqual(JSON.parse(storage.data[STORAGE_KEY]), ['admin.reviews@1']);
});

test('corrupt or unavailable storage never breaks the tour', () => {
    assert.equal(hasSeen(memoryStorage({ [STORAGE_KEY]: '{not json' }), 'x@1'), false);
    assert.equal(hasSeen(memoryStorage({ [STORAGE_KEY]: '{"a":1}' }), 'x@1'), false);
    assert.equal(hasSeen(null, 'x@1'), false);

    const throwing = { getItem: () => { throw new Error('blocked'); }, setItem: () => { throw new Error('blocked'); } };
    assert.equal(hasSeen(throwing, 'x@1'), false);
    assert.doesNotThrow(() => markSeen(throwing, 'x@1'));
});

test('steps for missing or hidden targets are skipped while intro steps stay', () => {
    const steps = [
        { popover: { title: 'Intro' } },
        { element: '#present', popover: { title: 'Present' } },
        { element: '#hidden', popover: { title: 'Hidden' } },
        { element: '#missing', popover: { title: 'Missing' } },
    ];

    const resolved = resolveSteps(steps, fakeDocument({ '#present': visible, '#hidden': hidden }));

    assert.deepEqual(resolved.map((step) => step.popover.title), ['Intro', 'Present']);
});

test('every tour has a unique id, a version, and usable steps', () => {
    const ids = tours.map((tour) => tour.id);
    assert.equal(new Set(ids).size, ids.length);
    assert.equal(tours.length, 12);

    for (const tour of tours) {
        assert.ok(Number.isInteger(tour.version) && tour.version > 0, `${tour.id} needs a version`);
        assert.ok(tour.steps.length > 0, `${tour.id} needs steps`);
        for (const step of tour.steps) {
            assert.ok(step.popover?.title && step.popover?.description, `${tour.id} has a step without text`);
        }
        assert.equal(findTour(tour.id), tour);
    }
    assert.equal(findTour('unknown.page'), null);
});
