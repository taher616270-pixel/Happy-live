// stdin: {script} (Resources/public/js/banners-carousel-form.js). Runs the home-carousel form script against a page and reports what the Country picker did.
const vm = require('vm');
const fs = require('fs');

const { script } = JSON.parse(fs.readFileSync(0, 'utf8'));

function page({ withCountries, withDisplayAt = true, selected = [] }) {
    const events = { jq: [], dom: [] };
    const group = { style: { display: '' } };
    const countries = { closest: (sel) => (sel === '.form-group' ? group : null) };
    const displayAt = { selectedOptions: selected.map((value) => ({ value })) };
    const document = {
        getElementById: () => null,
        querySelector: (sel) => (sel === 'select[name="country_ids[]"]' && withCountries ? countries : (sel === 'select[name="display_at[]"]' && withDisplayAt ? displayAt : null)),
    };
    const $ = (el) => {
        const api = { off: () => api, on: (evt, fn) => { events.jq.push([el === displayAt ? 'display_at' : 'document', evt, fn]); return api; } };
        return api;
    };
    displayAt.addEventListener = (evt, fn) => events.dom.push([evt, fn]);
    const window = { panelReady: (fn) => fn(), jQuery: $ };
    const sandbox = { document, window, Array };
    vm.createContext(sandbox);
    let error = null;
    try { vm.runInContext(script, sandbox); } catch (e) { error = e.message; }
    return { events, group, displayAt, error };
}

const out = {};

{ // country selected: field shown; change raised through jQuery (select2) reaches the toggle
    const p = page({ withCountries: true, selected: ['country'] });
    out.initialShown = { error: p.error, display: p.group.style.display };
    out.listener = { jq: p.events.jq.filter((e) => e[0] === 'display_at').map((e) => e.slice(0, 2)), dom: p.events.dom.length };
    p.displayAt.selectedOptions = [{ value: 'home_top' }];
    p.events.jq.filter((e) => e[0] === 'display_at').forEach(([, , fn]) => fn());
    out.afterChange = p.group.style.display;
}
{ // nothing selected: hidden
    const p = page({ withCountries: true, selected: [] });
    out.initialHidden = { error: p.error, display: p.group.style.display };
}
{ // the picker is not on the page: no TypeError (it used to throw here on every create/edit)
    const p = page({ withCountries: false, selected: ['country'] });
    out.noPicker = { error: p.error };
}
{ // the display_at select is not on the page either
    const p = page({ withCountries: false, withDisplayAt: false });
    out.noDisplayAt = { error: p.error, listeners: p.events.jq.filter((e) => e[0] === 'display_at').length };
}
process.stdout.write(JSON.stringify(out));
