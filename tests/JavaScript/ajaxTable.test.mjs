import test from 'node:test';
import assert from 'node:assert/strict';
import { AjaxTable } from '../../resources/js/ajaxTable.js';

const flush = () => new Promise((resolve) => setImmediate(resolve));
const response = (name, page = 1) => ({
    ok: true,
    json: async () => ({ data: [{ name }], meta: { page, last_page: 3, total: 3 } }),
});

function setup(t) {
    const originalFetch = globalThis.fetch;
    const requests = [];
    globalThis.fetch = (url, options) => new Promise((resolve, reject) => {
        // Deliberately ignore abort: the loader must also reject stale completions.
        requests.push({ url, options, resolve, reject });
    });
    t.after(() => { globalThis.fetch = originalFetch; });
    const attributes = {};
    const tbody = {
        innerHTML: '',
        closest: () => ({ querySelectorAll: () => [] }),
        setAttribute: (name, value) => { attributes[name] = value; },
    };
    const table = new AjaxTable({ endpoint: '/records', tbody, rowRenderer: (row) => row.name });
    return { table, tbody, requests, attributes };
}

test('a late old response cannot replace newer rows or pagination', async (t) => {
    const { table, tbody, requests, attributes } = setup(t);
    table.state.search = 'new';
    const latest = table.load();
    assert.equal(requests[0].options.signal.aborted, true);
    requests[1].resolve(response('New result', 2));
    await latest;
    requests[0].resolve(response('Old result', 1));
    await flush();
    assert.equal(tbody.innerHTML, 'New result');
    assert.equal(table.state.page, 2);
    assert.equal(attributes['aria-busy'], 'false');
});

test('an obsolete failure cannot replace a successful result', async (t) => {
    const { table, tbody, requests } = setup(t);
    const latest = table.load();
    requests[1].resolve(response('Current result'));
    await latest;
    requests[0].reject(new Error('Old network failure'));
    await flush();
    assert.equal(tbody.innerHTML, 'Current result');
});

test('malformed JSON produces an error state and clears busy state', async (t) => {
    const { tbody, requests, attributes } = setup(t);
    requests[0].resolve({ ok: true, json: async () => { throw new SyntaxError('Invalid JSON'); } });
    await flush();
    assert.match(tbody.innerHTML, /Failed to load records/);
    assert.equal(attributes['aria-busy'], 'false');
});

test('HTTP errors produce the configured error state', async (t) => {
    const { tbody, requests } = setup(t);
    requests[0].resolve({ ok: false });
    await flush();
    assert.match(tbody.innerHTML, /Failed to load records/);
});
