import test from 'node:test';
import assert from 'node:assert/strict';
import { formatHistoricalDate } from '../resources/js/staff/queue.js';

test('historical business dates retain their source calendar day regardless of timestamp offset', () => {
    assert.equal(formatHistoricalDate('2026-11-30T00:00:00.000000Z'), 'Nov 30, 2026');
    assert.equal(formatHistoricalDate('2026-01-01T00:00:00+14:00'), 'Jan 1, 2026');
    assert.equal(formatHistoricalDate('2026-12-31'), 'Dec 31, 2026');
    assert.equal(formatHistoricalDate('unknown'), 'unknown');
});
