import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    nextTableSort,
    preserveSortParams,
    tableSortUrl,
} from '../../resources/js/lib/table-sort.ts';

test('sort cycles through ascending, descending and endpoint default', () => {
    const ascending = nextTableSort(null, 'name');
    assert.deepEqual(ascending, { key: 'name', direction: 'asc' });
    const descending = nextTableSort(ascending, 'name');
    assert.deepEqual(descending, { key: 'name', direction: 'desc' });
    assert.equal(nextTableSort(descending, 'name'), null);
    assert.deepEqual(nextTableSort(descending, 'email'), {
        key: 'email',
        direction: 'asc',
    });
});

test('changing register sort resets only register pagination and preserves query context', () => {
    const original =
        '/inventaris/inventory?search=kursi&view=registers&page=4&per_page=20&register_page=8&register_per_page=10&inventory_sort=name&inventory_direction=desc&category=3&custom%5B%5D=a&custom%5B%5D=b#results';
    const changed = new URL(
        tableSortUrl(original, 'registers', 'register_page', {
            key: 'condition',
            direction: 'asc',
        }),
        'http://localhost',
    );
    assert.equal(changed.searchParams.get('register_page'), '1');
    assert.equal(changed.searchParams.get('registers_sort'), 'condition');
    assert.equal(changed.searchParams.get('registers_direction'), 'asc');
    assert.equal(changed.searchParams.get('page'), '4');
    assert.equal(changed.searchParams.get('per_page'), '20');
    assert.equal(changed.searchParams.get('register_per_page'), '10');
    assert.equal(changed.searchParams.get('inventory_sort'), 'name');
    assert.equal(changed.searchParams.get('inventory_direction'), 'desc');
    assert.equal(changed.searchParams.get('search'), 'kursi');
    assert.equal(changed.searchParams.get('category'), '3');
    assert.equal(changed.searchParams.get('view'), 'registers');
    assert.deepEqual(changed.searchParams.getAll('custom[]'), ['a', 'b']);
    assert.equal(changed.hash, '#results');
});

test('reset removes only the owning table sort and resets its paginator', () => {
    const reset = new URL(
        tableSortUrl(
            '/uas?category=UTS&academic_year_id=&monitor_page=7&page=3&uas_sort=opens-at&uas_direction=asc&uas_monitor_sort=student&uas_monitor_direction=desc',
            'uas_monitor',
            'monitor_page',
            null,
        ),
        'http://localhost',
    );
    assert.equal(reset.searchParams.has('uas_monitor_sort'), false);
    assert.equal(reset.searchParams.has('uas_monitor_direction'), false);
    assert.equal(reset.searchParams.get('monitor_page'), '1');
    assert.equal(reset.searchParams.get('page'), '3');
    assert.equal(reset.searchParams.get('category'), 'UTS');
    assert.equal(reset.searchParams.get('academic_year_id'), '');
    assert.equal(reset.searchParams.get('uas_sort'), 'opens-at');
    assert.equal(reset.searchParams.get('uas_direction'), 'asc');
});

test('pagination retains independent sorts but explicit updates win', () => {
    assert.deepEqual(
        preserveSortParams(
            { page: 2, users_sort: 'email' },
            '?users_sort=name&users_direction=asc&other_sort=date&other_direction=desc&search=old',
        ),
        {
            users_sort: 'email',
            users_direction: 'asc',
            other_sort: 'date',
            other_direction: 'desc',
            page: 2,
        },
    );
});
