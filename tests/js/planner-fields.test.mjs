import test from 'node:test';
import assert from 'node:assert/strict';
import {plannerPlatforms} from '../../resources/js/planner-fields.js';

test('editing legacy HTML form values does not turn the disabled platform on', () => {
    assert.deepEqual(plannerPlatforms({instagram: '1', tiktok: '0'}), {instagram: true, tiktok: false});
    assert.deepEqual(plannerPlatforms({instagram: '0', tiktok: '1'}), {instagram: false, tiktok: true});
});
test('canonical boolean and numeric values preserve their meaning', () => {
    assert.deepEqual(plannerPlatforms({instagram: true, tiktok: false}), {instagram: true, tiktok: false});
    assert.deepEqual(plannerPlatforms({instagram: 0, tiktok: 1}), {instagram: false, tiktok: true});
});
test('missing or unknown values never silently enable a publication destination', () => {
    assert.deepEqual(plannerPlatforms(), {instagram: false, tiktok: false});
    assert.deepEqual(plannerPlatforms(null), {instagram: false, tiktok: false});
    assert.deepEqual(plannerPlatforms({instagram: 'false', tiktok: []}), {instagram: false, tiktok: false});
});
