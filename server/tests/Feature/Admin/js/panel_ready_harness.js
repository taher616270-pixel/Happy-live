// jQuery 2.1.4's ready list has no try/catch: the first handler that throws cancels every one after it.
// This fakes that list and loads public/js/panel-lazy.js to show what panelReady does about it.
const vm = require('vm');
const fs = require('fs');
const path = require('path');

const code = fs.readFileSync(path.join(__dirname, '..', '..', '..', '..', 'public', 'js', 'panel-lazy.js'), 'utf8');

function page(alreadyLoaded) {
    const list = [];
    const logged = [];
    const jQuery = (fn) => { if (alreadyLoaded) { fn(); } else { list.push(fn); } };
    const sandbox = { jQuery, document: { head: {} }, console: { error: (e) => logged.push(String(e && e.message || e)) } };
    sandbox.window = sandbox;
    vm.createContext(sandbox);
    vm.runInContext(code, sandbox);
    // jQuery 2.1.4: plain loop, no try/catch
    const fire = () => { let ran = 0; try { list.forEach((fn) => { fn(); ran++; }); } catch (e) { return { ran, aborted: true }; } return { ran, aborted: false }; };
    return { sandbox, jQuery, list, logged, fire };
}

const out = {};

{ // the problem: raw $(fn)
    const p = page(false);
    let after = 0;
    p.jQuery(() => { throw new Error('page script bug'); });
    p.jQuery(() => { after++; });
    const r = p.fire();
    out.raw = { aborted: r.aborted, laterHandlersRan: after };
}

{ // the fix: panelReady
    const p = page(false);
    let after = 0;
    p.sandbox.panelReady(() => { throw new Error('page script bug'); });
    p.sandbox.panelReady(() => { after++; });
    p.jQuery(() => { after++; }); // somebody else's plain $(fn), registered after
    const r = p.fire();
    out.panelReady = { aborted: r.aborted, laterHandlersRan: after, logged: p.logged };
}

{ // pjax: document already loaded, runs at once
    const p = page(true);
    let ran = 0;
    p.sandbox.panelReady(() => { ran++; });
    p.sandbox.panelReady(() => { throw new Error('again'); });
    out.alreadyLoaded = { ran, logged: p.logged };
}

process.stdout.write(JSON.stringify(out));
