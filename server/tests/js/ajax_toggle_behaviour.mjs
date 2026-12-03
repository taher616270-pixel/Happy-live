// Runs the [data-ajax-toggle] block of public/js/panel-kit.js against a fake document and a fake jQuery.ajax, and prints what it did as JSON.
//   node tests/js/ajax_toggle_behaviour.mjs   (run by tests/Feature/Admin/AjaxToggleTest.php)
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const src = readFileSync(new URL('../../public/js/panel-kit.js', import.meta.url), 'utf8');
const start = src.indexOf('/* a switch in a table cell that saves by itself');
const end = src.indexOf('/* end ajax-toggle */');
if (start < 0 || end < 0) { console.log(JSON.stringify({ error: 'block not found' })); process.exit(0); }

function run(reply) {
  const out = { toasts: [], requests: [] };
  let handler;
  const box = {
    checked: true, disabled: false,
    attrs: { 'data-url': '/admin/wares/toggle-enable/7', 'data-method': 'PUT', 'data-field': 'enable', 'data-error': 'Something went wrong' },
    matches: () => true, getAttribute(k) { return this.attrs[k] ?? null; },
  };
  const ctx = {
    document: { addEventListener: (t, h) => { if (t === 'change') handler = h; } },
    LA: { token: 'tok' },
    adminToast: (t) => out.toasts.push(t),
  };
  ctx.window = ctx;
  ctx.jQuery = { ajax: (o) => { out.requests.push({ method: o.method, url: o.url, data: o.data, disabledWhileSending: box.disabled }); reply(o); } };
  vm.runInNewContext(src.slice(start, end), ctx);
  handler({ target: box });
  out.checked = box.checked; out.disabled = box.disabled;
  return out;
}

console.log(JSON.stringify({
  ok: run((o) => o.success({ status: true, message: 'Saved' })),
  refused: run((o) => o.success({ status: false, message: 'Not allowed' })),
  failed: run((o) => o.error({ responseJSON: undefined })),
}));
