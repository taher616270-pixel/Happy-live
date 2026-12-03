// stdin: JSON {scripts: [...]}. Runs each laravel-admin row-action block against a jQuery stub that
// records which selector got which handler, and prints {selector: sha1(handler source)} for the 'click'
// binding. Used to prove a collapsed script binds exactly what the original copies did.
const vm = require('vm');
const crypto = require('crypto');

const { scripts } = JSON.parse(require('fs').readFileSync(0, 'utf8'));
const bound = {};

function $(arg) {
    const selectors = typeof arg === 'string' ? arg.split(',').map((s) => s.trim()) : [];
    const api = {
        off: () => api,
        on: (evt, fn) => {
            selectors.forEach((s) => {
                (bound[s] = bound[s] || []).push(evt + ':' + crypto.createHash('sha1').update(String(fn)).digest('hex'));
            });
            return api;
        },
    };
    return api;
}
const sandbox = { $, jQuery: $, actionResolver: function () {}, actionCatcher: function () {} };
sandbox.window = sandbox;
vm.createContext(sandbox);
scripts.forEach((code) => vm.runInContext(code, sandbox));
process.stdout.write(JSON.stringify(bound));
