// stdin: JSON {scripts: [...]}. Runs laravel-admin row-action dialog scripts against a jQuery stub,
// then "clicks" every bound selector and prints, per selector, the confirm dialog's options and the
// payload the handler posts. Used to prove the folded handlers do what the per-action copies did.
const vm = require('vm');

const { scripts } = JSON.parse(require('fs').readFileSync(0, 'utf8'));
const handlers = {};
const out = {};
let current = null;

function $(arg) {
    if (typeof arg === 'string') {
        const selectors = arg.split(',').map((s) => s.trim());
        const api = {
            off: () => api,
            on: (evt, fn) => {
                selectors.forEach((s) => { handlers[s] = fn; });
                return api;
            },
        };
        return api;
    }
    return { data: () => ({ _key: 'row-of-' + current }), attr: () => null };
}
$.admin = {
    token: 'TOKEN',
    swal: (cfg) => {
        const record = out[current] = { options: {}, posted: null, resolved: false };
        Object.keys(cfg).filter((k) => typeof cfg[k] !== 'function').forEach((k) => { record.options[k] = cfg[k]; });
        return cfg.preConfirm('typed-input').then((v) => ({ value: v }));
    },
};
$.ajax = (opts) => {
    out[current].posted = JSON.parse(JSON.stringify(opts.data));
    opts.success({ status: true });
};

const sandbox = {
    $, jQuery: $,
    actionResolver: () => { out[current].resolved = true; },
    actionCatcher: () => { out[current].resolved = 'caught'; },
};
sandbox.window = sandbox;
vm.createContext(sandbox);
scripts.forEach((code) => vm.runInContext(code, sandbox));

(async () => {
    for (const selector of Object.keys(handlers).sort()) {
        current = selector;
        handlers[selector].call({});
        await new Promise((r) => setTimeout(r, 5));
    }
    process.stdout.write(JSON.stringify(out));
})();
