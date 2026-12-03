// argv[2] = public/js/firebase-notification.js; stdin = {permission, synced, admin, clickLogout}.
// Loads the browser side of the bell in a sandbox and reports whether it registered the service worker, what it kept in sessionStorage,
// and what a click on a sign-out link did to it.
const vm = require('vm');
const fs = require('fs');

const code = fs.readFileSync(process.argv[2], 'utf8');
const input = JSON.parse(fs.readFileSync(0, 'utf8'));
const storage = new Map();
if (input.synced !== null && input.synced !== undefined) storage.set('adminWebPushSynced', input.synced);
const listeners = {};
const log = { registered: 0 };

const sandbox = {
    console: { warn() {}, log() {}, debug() {} },
    CustomEvent: class {},
    window: {
        ADMIN_ID: input.admin,
        firebaseConfig: { apiKey: 'k', vapidKey: 'v', projectId: 'p', messagingSenderId: '1', appId: 'a' },
        NOTIFICATIONS_API: { saveFcmTokenUrl: '/x', webPush: { configured: true, sw: '/pwa-sw.js', scope: '/admin/' } },
    },
    document: {
        addEventListener: (name, fn) => { listeners[name] = fn; },
        querySelector: () => null,
        dispatchEvent() {},
    },
    navigator: { serviceWorker: { addEventListener() {}, register: async () => { log.registered++; throw new Error('stop here'); }, ready: new Promise(() => {}) } },
    PushManager: function () {},
    Notification: { permission: input.permission },
    sessionStorage: { getItem: (k) => (storage.has(k) ? storage.get(k) : null), setItem: (k, v) => storage.set(k, v), removeItem: (k) => storage.delete(k) },
    fetch: async () => ({ ok: true }),
    import: undefined,
};
sandbox.window.window = sandbox.window;
sandbox.window.PushManager = sandbox.PushManager;
vm.createContext(sandbox);
vm.runInContext(code, sandbox);

(async () => {
    if (input.clickLogout) {
        const link = { closest: (sel) => (sel.includes('auth/logout') ? {} : null) };
        listeners.click({ target: link });
    }
    if (listeners.DOMContentLoaded) listeners.DOMContentLoaded();
    await new Promise((r) => setTimeout(r, 20));
    process.stdout.write(JSON.stringify({ registered: log.registered, synced: storage.has('adminWebPushSynced') ? storage.get('adminWebPushSynced') : null }));
})();
