(function () {
    'use strict';
    var endpoint = '/rest/waldorfshop/climate-contribution';
    var busy = false;
    var refreshing = false;
    var state = null;
    var panel, checkbox, status;

    function message(key) {
        return formatAmount(panel.getAttribute('data-ws-climate-' + key) || '');
    }

    function formatAmount(text) {
        if (!state || !state.currency || typeof state.amount !== 'number') return text;
        var amount = new Intl.NumberFormat(document.documentElement.lang || 'de', {
            style: 'currency', currency: state.currency
        }).format(state.amount);
        return text.replace(/\{amount\}/g, amount);
    }

    function renderAmount() {
        panel.querySelectorAll('[data-ws-climate-text]').forEach(function (element) {
            element.textContent = formatAmount(element.getAttribute('data-ws-climate-text'));
        });
    }

    async function request(method, body) {
        var headers = {Accept: 'application/json', 'Accept-Language': document.documentElement.lang || 'de'};
        if (body) {
            headers['Content-Type'] = 'application/json';
            var token = document.getElementById('csrf-token');
            if (!token || !token.value) throw new Error(message('reload'));
            headers['X-CSRF-TOKEN'] = token.value;
        }
        var envelope;
        if (window.jQuery && window.jQuery.ajax) {
            // Ceres handles the response events through its global ajaxComplete listener.
            // Await resumes after that listener has updated basket and checkout stores.
            envelope = await new Promise(function (resolve, reject) {
                window.jQuery.ajax({
                    url: endpoint, method: method, headers: headers,
                    contentType: 'application/json', dataType: 'json',
                    data: body ? JSON.stringify(body) : undefined, cache: false
                }).done(resolve).fail(function () { reject(new Error(message('save-failed'))); });
            });
        } else {
            var response = await fetch(endpoint, {
                method: method, credentials: 'same-origin', cache: 'no-store', headers: headers,
                body: body ? JSON.stringify(body) : undefined
            });
            try { envelope = await response.json(); }
            catch (error) { throw new Error(message('save-failed')); }
            if (!response.ok) throw new Error(message('save-failed'));
        }
        var data = envelope && envelope.data;
        if (!data || typeof data.enabled !== 'boolean') throw new Error(message('load-failed'));
        return data;
    }

    function elements() {
        panel = document.querySelector('[data-ws-climate]');
        if (!panel) return false;
        checkbox = panel.querySelector('[data-ws-climate-checkbox]');
        status = panel.querySelector('[data-ws-climate-status]');
        return !!checkbox && !!status;
    }

    async function refresh() {
        if (busy || refreshing || !elements()) return;
        refreshing = true;
        checkbox.disabled = true;
        try {
            state = await request('GET');
            if (state.recalculated) { window.location.reload(); return; }
            if (!elements()) return;
            renderAmount();
            panel.hidden = !state.enabled;
            checkbox.checked = state.selected === true;
            checkbox.disabled = !state.eligible;
            status.textContent = state.selected ? message('selected') :
                (state.eligible ? '' : message('ineligible'));
        } catch (error) {
            checkbox.disabled = true;
            status.textContent = message('load-failed');
        } finally {
            refreshing = false;
        }
    }

    async function change(event) {
        var selected = event.target.checked;
        if (!elements()) return;
        if (busy || refreshing || !state || !state.eligible) return;
        busy = true;
        checkbox.disabled = true;
        status.textContent = message('updating');
        var overlay = document.createElement('div');
        overlay.setAttribute('role', 'status');
        overlay.textContent = message('updating');
        overlay.style.cssText = 'position:fixed;inset:0;z-index:2147483647;background:rgba(255,255,255,.9);display:flex;align-items:center;justify-content:center;padding:2rem;text-align:center';
        document.body.appendChild(overlay);
        try {
            state = await request('POST', {selected: selected, basketId: state.basketId});
            if (!window.jQuery || !window.jQuery.ajax) {
                // Compatibility fallback when the normal Ceres event transport is unavailable.
                window.location.reload();
                return;
            }
            // Let Vue finish rendering the store changes before updating the current controls.
            await new Promise(function (resolve) { window.requestAnimationFrame(resolve); });
            elements();
            renderAmount();
            panel.hidden = !state.enabled;
            checkbox.checked = state.selected === true;
            checkbox.disabled = !state.eligible;
            status.textContent = state.selected ? message('selected') : '';
            overlay.remove();
            busy = false;
        } catch (error) {
            checkbox.checked = state.selected;
            status.textContent = error.message;
            checkbox.disabled = false;
            overlay.remove();
            busy = false;
        }
    }

    function init() {
        panel = document.querySelector('[data-ws-climate]');
        if (!panel) return;
        checkbox = panel.querySelector('[data-ws-climate-checkbox]');
        status = panel.querySelector('[data-ws-climate-status]');
        document.addEventListener('change', function (event) {
            if (event.target.hasAttribute('data-ws-climate-checkbox')) change(event);
        });
        document.addEventListener('afterBasketChanged', refresh);
        document.addEventListener('submit', function (event) {
            if (busy) {event.preventDefault(); event.stopImmediatePropagation();}
        }, true);
        refresh();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, {once:true});
    else init();
}());
