import assert from 'node:assert/strict';
import test from 'node:test';

import { toSegments } from '../../resources/js/pages/super-admin/search.js';

test('returns a single plain segment when the query is empty', () => {
    assert.deepEqual(toSegments('Budi Santoso', ''), [{ text: 'Budi Santoso', match: false }]);
});

test('matches case insensitively and keeps the original text', () => {
    assert.deepEqual(toSegments('Budi Santoso', 'SANTO'), [
        { text: 'Budi ', match: false },
        { text: 'Santo', match: true },
        { text: 'so', match: false },
    ]);
});

test('highlights every occurrence and supports multibyte characters', () => {
    assert.deepEqual(toSegments('Gudang Sukahati, sukahati', 'sukahati'), [
        { text: 'Gudang ', match: false },
        { text: 'Sukahati', match: true },
        { text: ', ', match: false },
        { text: 'sukahati', match: true },
    ]);
});
