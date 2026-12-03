// Runs the dashboard shim (extracted from chart.blade.php) against mocks. node shim_test.js shim.js
const fs = require('fs');
const assert = require('assert');
const src = fs.readFileSync(process.argv[2], 'utf8');

function makeWindow(fetchImpl) {
  const w = { location: { href: 'https://panel.test/admin', origin: 'https://panel.test' }, fetch: fetchImpl, PANEL_BATCH: { cards: ['dashboard/finance/cards'] } };
  w.jQuery = { ajaxTransport(filter, factory) { w.__transport = factory; } };
  return w;
}

function run(window) {
  const fn = new Function('window', 'URL', 'Response', 'setTimeout', src);
  fn(window, URL, Response, setTimeout);
}

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

(async () => {
  // ---------------------------------------------------------------- 1. calls issued together -> one bundle
  const calls = [];
  const w = makeWindow(async (url, init) => {
    calls.push(url);
    if (url.includes('/statistics/bundle')) {
      const us = new URL(url).searchParams.getAll('u[]');
      return new Response(JSON.stringify({ results: us.map((u, i) => ({ status: 200, body: { echo: u, n: i } })) }), { status: 200 });
    }
    return new Response(JSON.stringify({ direct: url }), { status: 200 });
  });
  run(w);

  const transport = w.__transport({ type: 'GET', url: 'https://panel.test/admin/statistics/top-sender?_=123', crossDomain: false });
  assert.ok(transport && transport.send, 'a matching $.ajax call is taken over');

  const results = {};
  transport.send({}, (status, st, responses, headers) => { results.sender = [status, st, responses.text, headers]; });
  const t2 = w.__transport({ type: 'GET', url: '/admin/statistics/peak-hours?period=month&_=9', crossDomain: false });
  t2.send({}, (status, st, responses) => { results.peak = [status, responses.text]; });
  const finance = await Promise.all([
    window_fetch(w, '/admin/dashboard/finance/cards?from=2026-10-01&to=2026-10-02').then((r) => r.json()),
    window_fetch(w, '/admin/statistics/item-stats').then((r) => r.json()),
  ]);
  await sleep(120);

  const bundles = calls.filter((c) => c.includes('/statistics/bundle'));
  assert.strictEqual(bundles.length, 1, 'four calls in one window = ONE request, got ' + calls.join(' | '));
  assert.strictEqual(calls.length, 1, 'and nothing else went to the network');
  const asked = new URL(bundles[0]).searchParams.getAll('u[]');
  assert.deepStrictEqual(asked, [
    '/admin/statistics/top-sender',
    '/admin/statistics/peak-hours?period=month',
    '/admin/dashboard/finance/cards?from=2026-10-01&to=2026-10-02',
    '/admin/statistics/item-stats',
  ], 'the cache-buster is stripped, parameters kept, order kept');
  assert.strictEqual(results.sender[0], 200);
  assert.deepStrictEqual(JSON.parse(results.sender[2]), { echo: '/admin/statistics/top-sender', n: 0 }, 'each caller gets ITS body');
  assert.ok(/application\/json/.test(results.sender[3]));
  assert.deepStrictEqual(JSON.parse(results.peak[1]), { echo: '/admin/statistics/peak-hours?period=month', n: 1 });
  assert.deepStrictEqual(finance[0], { echo: '/admin/dashboard/finance/cards?from=2026-10-01&to=2026-10-02', n: 2 });
  assert.deepStrictEqual(finance[1], { echo: '/admin/statistics/item-stats', n: 3 });

  // ---------------------------------------------------------------- 2. what must NOT be taken over
  assert.strictEqual(w.__transport({ type: 'POST', url: '/admin/statistics/top-sender' }), undefined, 'POST untouched');
  assert.strictEqual(w.__transport({ type: 'GET', url: '/admin/users' }), undefined, 'other pages untouched');
  assert.strictEqual(w.__transport({ type: 'GET', url: '/admin/statistics/bundle?u[]=x' }), undefined, 'the bundle itself untouched');
  assert.strictEqual(w.__transport({ type: 'GET', url: 'https://elsewhere.test/admin/statistics/top-sender', crossDomain: true }), undefined, 'cross-origin untouched');
  const before = calls.length;
  await window_fetch(w, '/admin/users').then((r) => r.json());
  assert.strictEqual(calls.length, before + 1, 'a non-dashboard fetch goes straight through');

  // ---------------------------------------------------------------- 3. one call alone = a plain request, not a bundle
  const solo = [];
  const w2 = makeWindow(async (url) => { solo.push(url); return new Response('{"online":1}', { status: 200 }); });
  run(w2);
  const tt = w2.__transport({ type: 'GET', url: '/admin/statistics/users-online-stats', crossDomain: false });
  let got;
  tt.send({}, (s, st, r) => { got = [s, r.text]; });
  await sleep(120);
  assert.deepStrictEqual(solo, ['/admin/statistics/users-online-stats'], 'a lone call is the plain endpoint');
  assert.deepStrictEqual(got, [200, '{"online":1}']);

  // ---------------------------------------------------------------- 4. a failing bundle falls back to the direct endpoints
  const fb = [];
  const w3 = makeWindow(async (url) => {
    fb.push(url);
    if (url.includes('/statistics/bundle')) return new Response('nope', { status: 500 });
    return new Response(JSON.stringify({ direct: url }), { status: 200 });
  });
  run(w3);
  const a = w3.__transport({ type: 'GET', url: '/admin/statistics/top-sender', crossDomain: false });
  const b = w3.__transport({ type: 'GET', url: '/admin/statistics/top-receiver', crossDomain: false });
  const out = [];
  a.send({}, (s, st, r) => out.push([s, JSON.parse(r.text).direct]));
  b.send({}, (s, st, r) => out.push([s, JSON.parse(r.text).direct]));
  await sleep(150);
  assert.deepStrictEqual(out.sort(), [[200, '/admin/statistics/top-receiver'], [200, '/admin/statistics/top-sender']].sort(), 'both callers still get an answer');

  // ---------------------------------------------------------------- 5. an aborted call is not completed
  const w4 = makeWindow(async (url) => new Response(JSON.stringify({ results: [{ status: 200, body: {} }, { status: 200, body: {} }] }), { status: 200 }));
  run(w4);
  const x = w4.__transport({ type: 'GET', url: '/admin/statistics/top-sender', crossDomain: false });
  const y = w4.__transport({ type: 'GET', url: '/admin/statistics/top-receiver', crossDomain: false });
  let xDone = false, yDone = false;
  x.send({}, () => { xDone = true; });
  y.send({}, () => { yDone = true; });
  x.abort();
  await sleep(120);
  assert.ok(!xDone && yDone, 'abort() stops only that caller');

  // ---------------------------------------------------------------- 6. a base of several segments (admin/portal-a/stats) bundles under ITS OWN base
  const calls6 = [];
  const w6 = makeWindow(async (url) => {
    calls6.push(url);
    if (url.includes('/statistics/bundle')) {
      const us = new URL(url).searchParams.getAll('u[]');
      return new Response(JSON.stringify({ results: us.map((u) => ({ status: 200, body: { echo: u } })) }), { status: 200 });
    }
    return new Response('{}', { status: 200 });
  });
  run(w6);
  const m1 = w6.__transport({ type: 'GET', url: '/admin/portal-a/stats/statistics/top-sender?_=1', crossDomain: false });
  const m2 = w6.__transport({ type: 'GET', url: '/admin/portal-a/stats/dashboard/finance/cards?from=a', crossDomain: false });
  const m3 = w6.__transport({ type: 'GET', url: '/portal-b/statistics/top-sender', crossDomain: false });
  assert.ok(m1 && m2 && m3, 'every base the widgets use is taken over');
  m1.send({}, () => {}); m2.send({}, () => {}); m3.send({}, () => {});
  await sleep(120);
  const bundles6 = calls6.filter((c) => c.includes('/statistics/bundle'));
  assert.deepStrictEqual(bundles6.map((c) => new URL(c).pathname), ['/admin/portal-a/stats/statistics/bundle'], 'one bundle under the multi-segment base; the lone call of the other base goes plain');
  assert.deepStrictEqual(new URL(bundles6[0]).searchParams.getAll('u[]'), ['/admin/portal-a/stats/statistics/top-sender', '/admin/portal-a/stats/dashboard/finance/cards?from=a']);
  assert.ok(calls6.includes('/portal-b/statistics/top-sender'), 'a lone call of another base is the plain endpoint');
  assert.strictEqual(w6.__transport({ type: 'GET', url: '/admin/portal-a/stats/statistics/bundle?u[]=x' }), undefined, 'the bundle of that base is untouched too');
  assert.strictEqual(w6.__transport({ type: 'GET', url: '/admin/portal-a/statistics' }), undefined, 'the page itself is not an endpoint');

  console.log('SHIM_OK');
})().catch((e) => { console.error('SHIM_FAIL', e.message); process.exit(1); });

function window_fetch(w, path) { return w.fetch(path); }
