// Reads the dashboard views and lists every tab-loader the tab switcher in chart.blade.php calls
// (`typeof X === 'function'`) or a feature's tab view starts (window.dashboardTabInit.<tab>) that no dashboard view defines.
// Prints {called:[...], fromBase:[...], missing:[...]}.
const fs = require('fs');
const path = require('path');

const root = path.join(__dirname, '..', '..', '..', '..', 'resources', 'views', 'admin', 'dashboard');

function walk(dir) {
    return fs.readdirSync(dir, { withFileTypes: true }).flatMap((e) => (e.isDirectory() ? walk(path.join(dir, e.name)) : [path.join(dir, e.name)]));
}

// the dashboard parts a feature carries (a widget that moved into its module) define their loaders too
const modulesDir = path.join(__dirname, '..', '..', '..', '..', 'Modules');
const featureDashboards = fs.existsSync(modulesDir)
    ? fs.readdirSync(modulesDir).map((m) => path.join(modulesDir, m, 'Resources', 'views', 'dashboard')).filter((d) => fs.existsSync(d))
    : [];
const sources = [root, ...featureDashboards].flatMap((d) => walk(d)).filter((f) => f.endsWith('.blade.php')).map((f) => fs.readFileSync(f, 'utf8'));
const chart = fs.readFileSync(path.join(root, 'chart.blade.php'), 'utf8');

const fromBase = [...chart.matchAll(/typeof\s+([A-Za-z_$][\w$]*)\s*===\s*'function'/g)].map((m) => m[1]);

// a feature's tab starts its own widgets: its view registers window.dashboardTabInit.<tab> and names the loaders it runs ('loadXChart', 'updateX'...)
const featureViews = featureDashboards.flatMap((d) => walk(d)).filter((f) => f.endsWith('.blade.php')).map((f) => fs.readFileSync(f, 'utf8'));
const fromFeatures = featureViews
    .filter((src) => /window\.dashboardTabInit\.[A-Za-z_]+\s*=/.test(src))
    .flatMap((src) => [...src.matchAll(/'((?:load|update)[A-Za-z]+)'/g)].map((m) => m[1]));

const called = [...new Set([...fromBase, ...fromFeatures])];

const defined = (name) => sources.some((s) => [
    new RegExp('function\\s+' + name + '\\s*\\('),
    new RegExp('window\\.' + name + '\\s*='),
    new RegExp('(?:var|let|const)\\s+' + name + '\\s*=\\s*(?:async\\s*)?(?:function|\\()'),
].some((re) => re.test(s)));

process.stdout.write(JSON.stringify({ called, fromBase, missing: called.filter((n) => !defined(n)) }));
