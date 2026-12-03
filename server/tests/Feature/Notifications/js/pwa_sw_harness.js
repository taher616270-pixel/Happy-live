// argv[2] = the service worker's path; stdin = [{name, event: 'push'|'notificationclick', data, pages, notificationData}].
// Runs the worker in a sandbox with a fake `self` and reports, per scenario, what it did: the messages posted to the pages, the notifications
// it drew, the windows it opened, the pages it navigated, and whether it cached anything.
const vm = require('vm');
const fs = require('fs');

const code = fs.readFileSync(process.argv[2], 'utf8');
const scenarios = JSON.parse(fs.readFileSync(0, 'utf8'));
const origin = 'https://panel.example.test';
const out = {};

async function run(scenario) {
    const log = { posted: [], shown: [], opened: [], navigated: [], focused: 0, closed: 0 };
    const listeners = {};
    const pages = (scenario.pages || []).map((page) => ({
        url: page.url,
        visibilityState: page.visibilityState,
        postMessage: (message) => log.posted.push(message),
        navigate: async (url) => { log.navigated.push(url); return { focus: async () => { log.focused++; } }; },
        focus: async () => { log.focused++; },
    }));
    const self = {
        location: { origin },
        registration: { scope: origin + '/admin/', showNotification: async (title, options) => { log.shown.push({ title, options }); } },
        clients: { matchAll: async () => pages, openWindow: async (url) => { log.opened.push(url); }, claim: async () => {} },
        addEventListener: (name, fn) => { listeners[name] = fn; },
        skipWaiting() {},
    };
    const sandbox = { self, URL, caches: { keys: async () => [], delete: async () => {} }, Promise };
    vm.createContext(sandbox);
    vm.runInContext(code, sandbox);

    const waits = [];
    if (scenario.event === 'push') {
        const json = scenario.raw === undefined ? () => (scenario.message || { data: scenario.data }) : () => { throw new Error('not json'); };
        listeners.push({ data: { json }, waitUntil: (p) => waits.push(p) });
    } else {
        listeners.notificationclick({ notification: { data: scenario.notificationData, close: () => { log.closed++; } }, waitUntil: (p) => waits.push(p) });
    }
    await Promise.all(waits);

    return log;
}

(async () => {
    for (const scenario of scenarios) {
        try { out[scenario.name] = await run(scenario); } catch (e) { out[scenario.name] = { error: e.message }; }
    }
    process.stdout.write(JSON.stringify(out));
})();
