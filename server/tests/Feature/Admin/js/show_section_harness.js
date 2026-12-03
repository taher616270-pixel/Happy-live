// stdin: {file: "function showSection(sectionId) {...}", ...}. Runs each against a page that has none of the
// sections (what ?firsttab=bogus produces) and reports whether it threw and whether it touched the page.
const vm = require('vm');
const fs = require('fs');

const sources = JSON.parse(fs.readFileSync(0, 'utf8'));
const out = {};
for (const [name, code] of Object.entries(sources)) {
    let touched = 0;
    const list = { forEach: () => { touched++; } };
    const document = {
        getElementById: () => null,
        querySelectorAll: () => list,
        querySelector: () => null,
        location: { search: '?firsttab=bogus' },
    };
    const sandbox = { document, window: { location: { search: '?firsttab=bogus' } }, URLSearchParams, console: { error() {} } };
    vm.createContext(sandbox);
    let error = null;
    try {
        vm.runInContext(code + '\nshowSection("bogus");', sandbox);
    } catch (e) { error = e.message; }
    out[name] = { error, touched };
}
process.stdout.write(JSON.stringify(out));
