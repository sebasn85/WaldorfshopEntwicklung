import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const listeners = {};
const requests = [];
const server = {selected: false, eligible: true, currency: 'GBP'};
const checkbox = {checked: false, disabled: true, hasAttribute: key => key === 'data-ws-climate-checkbox'};
const status = {textContent: ''};
const label = {textContent: '', getAttribute: () => 'Support shipping – {amount}'};
const messages = {
    'data-ws-climate-selected': 'Included: {amount}',
    'data-ws-climate-updating': 'Updating',
    'data-ws-climate-ineligible': 'Unavailable'
};
const panel = {
    hidden: true,
    getAttribute: key => messages[key] || key,
    querySelector: key => key === '[data-ws-climate-checkbox]' ? checkbox : status,
    querySelectorAll: () => [label]
};
const document = {
    readyState: 'complete', documentElement: {lang: 'de'},
    querySelector: () => panel,
    getElementById: () => ({value: 'test-csrf-token'}),
    addEventListener: (name, callback) => {listeners[name] = callback;},
    createElement: () => ({style: {}, setAttribute() {}, remove() {}}),
    body: {appendChild() {}}
};
const jQuery = {
    ajax(options) {
        requests.push(options);
        let done;
        const request = {done(callback) {done = callback; return this;}, fail() {return this;}};
        queueMicrotask(() => {
            if (options.method === 'POST') server.selected = JSON.parse(options.data).selected;
            done({data: {enabled: true, eligible: server.eligible, selected: server.selected,
                amount: 0.5, currency: server.currency, basketId: 11, recalculated: false}});
            // Ceres broadcasts synchronously, before the awaiting callback resumes.
            listeners.afterBasketChanged();
        });
        return request;
    }
};
const window = {jQuery, requestAnimationFrame: callback => queueMicrotask(callback),
    location: {reload() {throw new Error('Unexpected reload');}}};
vm.runInNewContext(fs.readFileSync(new URL('../resources/js/climate-contribution.js', import.meta.url), 'utf8'),
    {document, window, Intl, Promise, fetch() {throw new Error('Ceres transport was bypassed');}});
async function settle() {for (let index = 0; index < 12; index++) await Promise.resolve();}
await settle();
assert.equal(requests.length, 1, 'Initial GET must not recurse through its own basket event');
assert.equal(requests[0].method, 'GET');
assert.equal(checkbox.disabled, false);
assert.match(label.textContent, /0,50.*£/);
checkbox.checked = true;
listeners.change({target: checkbox});
await settle();
assert.equal(requests.length, 2, 'Opt-in must not start a parallel GET refresh');
assert.equal(requests[1].method, 'POST');
assert.deepEqual(JSON.parse(requests[1].data), {selected: true, basketId: 11});
assert.equal(checkbox.checked, true);
assert.equal(checkbox.disabled, false);
assert.match(status.textContent, /0,50.*£/);
server.currency = 'CHF';
listeners.afterBasketChanged();
await settle();
assert.equal(requests.length, 3, 'External basket changes require one synchronized refresh');
assert.match(label.textContent, /0,50.*CHF/);
assert.match(status.textContent, /0,50.*CHF/);
server.eligible = false;
listeners.afterBasketChanged();
await settle();
assert.equal(requests.length, 4);
assert.equal(checkbox.disabled, true);
console.log('PASS: synchronized GET, no Ceres refresh loop, opt-in and currency refresh');
