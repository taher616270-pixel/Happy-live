// لوحة إدارة Happy Live — App Go 1.1.8 source panel (laravel-admin /
// AdminLTE skin-black-light, sidebar-mini) rebuilt for the web track.
// Every screen reads and writes real Worker/D1 data: the existing admin
// APIs (users, rooms, gifts, wallet, chat, levels, mall, App Go base,
// sections) plus /admin/panel/:collection (admin_panel_api.ts, migration
// 0076) for the source-panel sections that have no dedicated domain yet.
"use strict";
const API = "https://happy-live-api.taher616270.workers.dev/api/v1";
let token = sessionStorage.getItem("happy_live_admin_token") || "";
let admin = null;
let page = "overview";
const $ = (id) => document.getElementById(id);
const esc = (v) => String(v == null ? "" : v).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
const fmt = (n) => Number(n || 0).toLocaleString("en-US");
const canManage = () => admin && (admin.role === "owner" || admin.role === "admin");
const SOUTH_ARABIA_TZ = "Asia/Riyadh";

async function api(path, opt) {
  opt = opt || {};
  const r = await fetch(API+path, {
    method: opt.method || "GET", cache: "no-store",
    headers: { "Content-Type": "application/json", "Authorization": "Bearer " + token },
    body: opt.body
  });
  let d = {};
  try { d = await r.json(); } catch (e) { /* empty body */ }
  if (!r.ok) {
    const error = Error(d.message || d.error || "تعذر تنفيذ الطلب");
    error.status = r.status; error.code = d.error || "http_error"; error.endpoint = path;
    throw error;
  }
  return d;
}
const post = (path, body) => api(path, { method: "POST", body: JSON.stringify(body || {}) });
const patch = (path, body) => api(path, { method: "PATCH", body: JSON.stringify(body || {}) });
const put = (path, body) => api(path, { method: "PUT", body: JSON.stringify(body || {}) });
const del = (path) => api(path, { method: "DELETE" });

function toast(message, isError) {
  const el = document.createElement("div");
  el.className = "toast" + (isError ? " error" : "");
  el.textContent = message;
  $("toastWrap").appendChild(el);
  setTimeout(() => el.remove(), 4200);
}
const fail = (e) => toast(e.message || "حدث خطأ", true);

function box(title, bodyHtml, toolsHtml) {
  return '<div class="box"><div class="box-header"><h3 class="box-title">' + esc(title) + "</h3>" +
    (toolsHtml ? '<div class="box-tools">' + toolsHtml + "</div>" : "") +
    '</div><div class="box-body">' + bodyHtml + "</div></div>";
}
function smallBox(value, label, icon, color, targetPage) {
  return '<div class="small-box bg-' + color + '"><div class="inner"><h3>' + fmt(value) + "</h3><p>" + esc(label) +
    '</p></div><div class="icon"><i class="fa ' + icon + '"></i></div>' +
    (targetPage ? '<a class="small-box-footer" href="#/' + targetPage + '">عرض <i class="fa fa-circle-arrow-left"></i></a>' : "") + "</div>";
}
const statusLabel = (s) => ({
  active: ["نشط", "label-success"], inactive: ["غير نشط", "label-danger"],
  suspended: ["محظور", "label-danger"], deleted: ["محذوف", "label-danger"],
  pending: ["بانتظار المراجعة", "label-warning"], approved: ["مقبول", "label-success"],
  rejected: ["مرفوض", "label-danger"], draft: ["مسودة", "label-info"],
  published: ["منشور", "label-success"], hidden: ["مخفي", "label-warning"],
  open: ["مفتوحة", "label-warning"], answered: ["تم الرد", "label-info"], closed: ["مغلقة", "label-danger"],
  reviewed: ["تمت المراجعة", "label-success"], dismissed: ["مرفوض", "label-danger"]
}[s] || [s || "—", ""]);
const badge = (s) => { const [t, c] = statusLabel(s); return '<span class="label ' + c + '">' + esc(t) + "</span>"; };
const dateText = (v) => v ? new Date(v).toLocaleString("ar", { timeZone: SOUTH_ARABIA_TZ }) : "—";

// ---------- modal + form engine (laravel-admin Form) ----------
function openModal(title, bodyHtml, footHtml) {
  $("modalRoot").innerHTML =
    '<div class="modal-backdrop" id="modalBackdrop"><div class="modal-card">' +
    '<div class="modal-head"><h3>' + esc(title) + '</h3><button class="btn btn-default btn-sm" id="modalClose" type="button"><i class="fa fa-xmark"></i></button></div>' +
    '<div class="modal-body">' + bodyHtml + "</div>" +
    (footHtml ? '<div class="modal-foot">' + footHtml + "</div>" : "") +
    "</div></div>";
  const close = () => { $("modalRoot").innerHTML = ""; };
  $("modalClose").onclick = close;
  $("modalBackdrop").addEventListener("mousedown", (e) => { if (e.target.id === "modalBackdrop") close(); });
  return close;
}
function fieldHtml(f, value) {
  const v = value == null ? (f.default == null ? "" : f.default) : value;
  const wrap = (inner) => '<div class="form-group' + (f.span ? " span-2" : "") + '"><label for="fld_' + f.name + '">' + esc(f.label) + "</label>" + inner + "</div>";
  if (f.type === "checkbox") {
    return '<div class="form-group"><label class="checkbox-line"><input type="checkbox" id="fld_' + f.name + '"' +
      (v === true || v === 1 || v === "1" ? " checked" : "") + "> " + esc(f.label) + "</label></div>";
  }
  if (f.type === "select") {
    return wrap('<select class="form-control" id="fld_' + f.name + '">' +
      (f.options || []).map((o) => {
        const val = Array.isArray(o) ? o[0] : o, lab = Array.isArray(o) ? o[1] : o;
        return '<option value="' + esc(val) + '"' + (String(val) === String(v) ? " selected" : "") + ">" + esc(lab) + "</option>";
      }).join("") + "</select>");
  }
  if (f.type === "textarea") {
    return wrap('<textarea class="form-control" id="fld_' + f.name + '" placeholder="' + esc(f.placeholder || "") + '">' + esc(v) + "</textarea>");
  }
  const inputType = { number: "number", date: "date", datetime: "datetime-local", color: "color", url: "url", email: "email", password: "password" }[f.type] || "text";
  return wrap('<input class="form-control" id="fld_' + f.name + '" type="' + inputType + '" value="' + esc(v) + '"' +
    (f.step ? ' step="' + f.step + '"' : "") + (f.min != null ? ' min="' + f.min + '"' : "") +
    ' placeholder="' + esc(f.placeholder || "") + '">');
}
function readForm(fields) {
  const out = {};
  for (const f of fields) {
    const el = $("fld_" + f.name);
    if (!el) continue;
    if (f.type === "checkbox") out[f.name] = el.checked;
    else if (f.type === "number") out[f.name] = el.value === "" ? 0 : Number(el.value);
    else out[f.name] = el.value.trim();
  }
  return out;
}
// fields: [{name,label,type,options,span,required}]; onSubmit(values) may throw.
function openForm(title, fields, values, onSubmit, submitLabel) {
  const close = openModal(title,
    '<form id="panelForm"><div class="form-grid">' + fields.map((f) => fieldHtml(f, values ? values[f.name] : undefined)).join("") + "</div></form>",
    '<button class="btn btn-default" id="formCancel" type="button">إلغاء</button>' +
    '<button class="btn btn-primary" id="formSave" type="button"><i class="fa fa-floppy-disk"></i> ' + esc(submitLabel || "حفظ") + "</button>");
  $("formCancel").onclick = close;
  $("formSave").onclick = async () => {
    const values2 = readForm(fields);
    for (const f of fields) {
      if (f.required && (values2[f.name] === "" || values2[f.name] == null)) { toast("الحقل مطلوب: " + f.label, true); return; }
    }
    const btn = $("formSave"); btn.disabled = true;
    try { await onSubmit(values2); close(); }
    catch (e) { fail(e); btn.disabled = false; }
  };
}
function confirmAction(message, onConfirm) {
  const close = openModal("تأكيد",
    "<p>" + esc(message) + "</p>",
    '<button class="btn btn-default" id="confirmCancel" type="button">إلغاء</button>' +
    '<button class="btn btn-danger" id="confirmYes" type="button">تأكيد</button>');
  $("confirmCancel").onclick = close;
  $("confirmYes").onclick = async () => {
    try { await onConfirm(); close(); } catch (e) { fail(e); }
  };
}

// ---------- grid engine (laravel-admin Grid: search + pagination + actions) ----------
// columns: [{label, render(row)->html}]; opts: {searchText(row), pageSize, emptyText}
let gridSeq = 0;
function mountGrid(el, columns, rows, opts) {
  opts = opts || {};
  const id = "grid" + (++gridSeq);
  const pageSize = opts.pageSize || 15;
  let query = "", current = 1;
  el.innerHTML =
    '<div class="grid-toolbar"><div class="search-box"><i class="fa fa-magnifying-glass"></i>' +
    '<input class="form-control" id="' + id + 'Search" placeholder="بحث…"></div>' +
    (opts.toolbarHtml || "") + '<span class="grid-meta" id="' + id + 'Meta"></span></div>' +
    '<div class="table-responsive"><table class="table"><thead><tr>' +
    columns.map((c) => "<th>" + esc(c.label) + "</th>").join("") +
    '</tr></thead><tbody id="' + id + 'Body"></tbody></table></div>' +
    '<div style="display:flex;justify-content:space-between;align-items:center;margin-top:14px;flex-wrap:wrap;gap:10px">' +
    '<span class="grid-meta" id="' + id + 'Range"></span><ul class="pagination" id="' + id + 'Pager"></ul></div>';
  const filtered = () => {
    if (!query) return rows;
    const q = query.toLowerCase();
    return rows.filter((r) => (opts.searchText ? opts.searchText(r) : JSON.stringify(r)).toLowerCase().includes(q));
  };
  const draw = () => {
    const list = filtered();
    const pages = Math.max(1, Math.ceil(list.length / pageSize));
    if (current > pages) current = pages;
    const slice = list.slice((current - 1) * pageSize, current * pageSize);
    $(id + "Body").innerHTML = slice.length
      ? slice.map((r) => "<tr>" + columns.map((c) => "<td>" + c.render(r) + "</td>").join("") + "</tr>").join("")
      : '<tr class="empty-row"><td colspan="' + columns.length + '">' + esc(opts.emptyText || "لا توجد بيانات") + "</td></tr>";
    $(id + "Meta").textContent = fmt(list.length) + " سجل";
    $(id + "Range").textContent = list.length
      ? "عرض " + fmt((current - 1) * pageSize + 1) + "–" + fmt(Math.min(list.length, current * pageSize)) + " من " + fmt(list.length)
      : "";
    let pager = '<li class="' + (current === 1 ? "disabled" : "") + '"><a data-pg="prev">السابق</a></li>';
    for (let p = 1; p <= pages; p++) {
      if (pages > 9 && p > 2 && p < pages - 1 && Math.abs(p - current) > 1) {
        if (p === 3 || p === pages - 2) pager += '<li class="disabled"><span>…</span></li>';
        continue;
      }
      pager += '<li class="' + (p === current ? "active" : "") + '"><a data-pg="' + p + '">' + p + "</a></li>";
    }
    pager += '<li class="' + (current === pages ? "disabled" : "") + '"><a data-pg="next">التالي</a></li>';
    $(id + "Pager").innerHTML = pager;
    $(id + "Pager").querySelectorAll("[data-pg]").forEach((a) => {
      a.onclick = () => {
        const v = a.dataset.pg;
        current = v === "prev" ? Math.max(1, current - 1) : v === "next" ? Math.min(pages, current + 1) : Number(v);
        draw();
      };
    });
    if (opts.onDraw) opts.onDraw(el);
  };
  let timer;
  $(id + "Search").oninput = (e) => { clearTimeout(timer); timer = setTimeout(() => { query = e.target.value.trim(); current = 1; draw(); }, 180); };
  draw();
  return { redraw: draw };
}
function gridBox(title, toolsHtml) {
  return '<div class="box"><div class="box-header"><h3 class="box-title">' + esc(title) + '</h3><div class="box-tools">' +
    (toolsHtml || "") + '</div></div><div class="box-body" id="gridHost"></div></div>';
}

// ---------- generic panel collections (admin_panel_api / migration 0076) ----------
const F = (name, label, type, extra) => Object.assign({ name, label, type: type || "text" }, extra || {});
const STATUS_OPTIONS = [["active", "نشط"], ["inactive", "غير نشط"], ["pending", "بانتظار المراجعة"], ["approved", "مقبول"], ["rejected", "مرفوض"], ["draft", "مسودة"]];
const COLLECTIONS = {
  "agencies": ["agencies", "الوكالات", [F("name", "اسم الوكالة", "text", { required: true }), F("ownerName", "المالك"), F("ownerUserId", "معرف المالك"), F("commissionPercent", "نسبة العمولة %", "number"), F("logoUrl", "رابط الشعار", "url"), F("notes", "ملاحظات", "textarea", { span: true })]],
  "agency-members": ["agency_members", "أعضاء الوكالات", [F("agencyName", "الوكالة", "text", { required: true }), F("userName", "العضو"), F("userId", "معرف المستخدم"), F("role", "الدور", "select", { options: [["member", "عضو"], ["host", "مضيف"], ["manager", "مدير"]] })]],
  "agency-hosts": ["agency_hosts", "مضيفو الوكالات", [F("agencyName", "الوكالة", "text", { required: true }), F("hostName", "المضيف"), F("userId", "معرف المستخدم"), F("targetCoins", "الهدف (كوينز)", "number"), F("salaryCoins", "الراتب (كوينز)", "number")]],
  "agency-requests": ["agency_requests", "طلبات الوكالات", [F("applicantName", "مقدم الطلب", "text", { required: true }), F("userId", "معرف المستخدم"), F("agencyName", "اسم الوكالة المقترح"), F("message", "الرسالة", "textarea", { span: true })]],
  "agency-withdrawals": ["agency_withdrawals", "سحوبات الوكالات", [F("agencyName", "الوكالة", "text", { required: true }), F("amount", "المبلغ", "number"), F("method", "طريقة السحب"), F("reference", "المرجع")]],
  "agency-salaries": ["agency_salaries", "رواتب الوكالات", [F("agencyName", "الوكالة", "text", { required: true }), F("hostName", "المضيف"), F("period", "الفترة"), F("amountCoins", "المبلغ (كوينز)", "number")]],
  "agency-settings": ["agency_settings", "إعدادات الوكالات", [F("key", "المفتاح", "text", { required: true }), F("value", "القيمة"), F("label", "الوصف")]],
  "checkin-rewards": ["checkin_rewards", "مكافآت التسجيل الأسبوعي", [F("day", "اليوم", "number", { required: true }), F("rewardType", "نوع المكافأة", "select", { options: [["coins", "كوينز"], ["diamonds", "ألماس"], ["gift", "هدية"], ["exp", "خبرة"]] }), F("amount", "الكمية", "number"), F("iconUrl", "رابط الأيقونة", "url")]],
  "checkin-records": ["checkin_records", "سجلات التسجيل الأسبوعي", [F("userName", "المستخدم", "text", { required: true }), F("userId", "معرف المستخدم"), F("day", "اليوم", "number"), F("reward", "المكافأة"), F("checkedAt", "تاريخ التسجيل", "datetime")]],
  "events": ["events", "الأحداث", [F("title", "عنوان الحدث", "text", { required: true }), F("imageUrl", "رابط الصورة", "url"), F("startsAt", "يبدأ في", "datetime"), F("endsAt", "ينتهي في", "datetime"), F("description", "الوصف", "textarea", { span: true })]],
  "event-rewards": ["event_rewards", "مكافآت الأحداث", [F("eventTitle", "الحدث", "text", { required: true }), F("rank", "المركز", "number"), F("reward", "المكافأة"), F("amountCoins", "المبلغ (كوينز)", "number")]],
  "vip-plans": ["vip_plans", "خطط VIP", [F("name", "اسم الخطة", "text", { required: true }), F("level", "المستوى", "number"), F("priceCoins", "السعر (كوينز)", "number"), F("durationDays", "المدة (أيام)", "number"), F("perks", "المزايا", "textarea", { span: true })]],
  "vip-subscriptions": ["vip_subscriptions", "اشتراكات VIP", [F("userName", "المستخدم", "text", { required: true }), F("userId", "معرف المستخدم"), F("planName", "الخطة"), F("expiresAt", "ينتهي في", "datetime")]],
  "diamond-ledger": ["diamond_ledger", "سجل الألماس", [F("userName", "المستخدم", "text", { required: true }), F("userId", "معرف المستخدم"), F("amount", "المبلغ", "number"), F("reason", "السبب")]],
  "support-categories": ["support_categories", "تصنيفات الدعم", [F("name", "الاسم", "text", { required: true }), F("icon", "الأيقونة")]],
  "room-target": ["room_targets", "تارجت الغرفة", [F("roomName", "الغرفة", "text", { required: true }), F("roomCode", "رقم الغرفة"), F("targetCoins", "الهدف (كوينز)", "number"), F("reward", "المكافأة")]],
  "room-bom": ["room_bom", "روم بوم", [F("roomName", "الغرفة", "text", { required: true }), F("roomCode", "رقم الغرفة"), F("prizeCoins", "الجائزة (كوينز)", "number"), F("startsAt", "يبدأ في", "datetime")]],
  "device-bans": ["device_bans", "حظر الأجهزة", [F("deviceId", "معرف الجهاز", "text", { required: true }), F("reason", "السبب", "textarea", { span: true }), F("expiresAt", "ينتهي في", "datetime")]],
  "developers": ["developer_keys", "مفاتيح المطورين", [F("name", "اسم المفتاح", "text", { required: true }), F("keyHint", "تلميح المفتاح"), F("scopes", "الصلاحيات"), F("notes", "ملاحظات", "textarea", { span: true })]]
};
async function collectionPage(pageKey) {
  const [collection, title, fields] = COLLECTIONS[pageKey];
  const data = await api("/admin/panel/" + collection + "?limit=200");
  const rows = data.records || [];
  $("content").innerHTML = gridBox(title,
    canManage() ? '<button class="btn btn-primary btn-sm" id="colCreate" type="button"><i class="fa fa-plus"></i> إنشاء</button>' : "");
  const mainField = fields[0].name;
  const columns = fields.slice(0, 5).map((f) => ({
    label: f.label,
    render: (r) => {
      const v = r.data[f.name];
      if (f.type === "url" && v && /\.(png|jpe?g|webp|gif)(\?|$)/i.test(String(v))) return '<img class="thumb" src="' + esc(v) + '" alt="">';
      if (f.type === "checkbox") return v ? '<span class="label label-success">نعم</span>' : '<span class="label">لا</span>';
      return esc(v == null || v === "" ? "—" : v);
    }
  }));
  columns.push({ label: "الحالة", render: (r) => badge(r.status) });
  columns.push({ label: "أُنشئ", render: (r) => esc(dateText(r.createdAt)) });
  if (canManage()) {
    columns.push({ label: "إجراءات", render: (r) =>
      '<div class="row-actions"><button class="btn btn-default btn-xs" data-col-edit="' + esc(r.id) + '" type="button"><i class="fa fa-pen"></i> تعديل</button>' +
      '<button class="btn btn-default btn-xs" data-col-toggle="' + esc(r.id) + '" type="button">' + (r.status === "active" ? "تعطيل" : "تفعيل") + "</button>" +
      '<button class="btn btn-danger btn-xs" data-col-delete="' + esc(r.id) + '" type="button"><i class="fa fa-trash"></i> حذف</button></div>' });
  }
  const formFields = fields.concat([F("status", "الحالة", "select", { options: STATUS_OPTIONS }), F("sortOrder", "الترتيب", "number")]);
  const openEditor = (record) => {
    const values = record ? Object.assign({}, record.data, { status: record.status, sortOrder: record.sortOrder }) : { status: "active", sortOrder: 0 };
    openForm((record ? "تعديل: " : "إنشاء: ") + title, formFields, values, async (v) => {
      const status = v.status, sortOrder = v.sortOrder;
      delete v.status; delete v.sortOrder;
      if (record) await patch("/admin/panel/" + collection + "/" + encodeURIComponent(record.id), { data: v, status, sortOrder });
      else await post("/admin/panel/" + collection, { data: v, status, sortOrder });
      toast("تم الحفظ");
      await collectionPage(pageKey);
    });
  };
  mountGrid($("gridHost"), columns, rows, {
    searchText: (r) => JSON.stringify(r.data) + " " + r.status,
    emptyText: "لا توجد سجلات بعد — أنشئ أول سجل",
    onDraw: (el) => {
      el.querySelectorAll("[data-col-edit]").forEach((b) => b.onclick = () => openEditor(rows.find((r) => r.id === b.dataset.colEdit)));
      el.querySelectorAll("[data-col-toggle]").forEach((b) => b.onclick = async () => {
        const r = rows.find((x) => x.id === b.dataset.colToggle);
        try { await patch("/admin/panel/" + collection + "/" + encodeURIComponent(r.id), { status: r.status === "active" ? "inactive" : "active" }); await collectionPage(pageKey); }
        catch (e) { fail(e); }
      });
      el.querySelectorAll("[data-col-delete]").forEach((b) => b.onclick = () => {
        const r = rows.find((x) => x.id === b.dataset.colDelete);
        confirmAction("حذف سجل «" + (r.data[mainField] || r.id) + "» نهائيًا؟", async () => {
          await del("/admin/panel/" + collection + "/" + encodeURIComponent(r.id));
          toast("تم الحذف");
          await collectionPage(pageKey);
        });
      });
    }
  });
  const createBtn = $("colCreate");
  if (createBtn) createBtn.onclick = () => openEditor(null);
}

// ---------- settings form engine (key/value settings objects) ----------
function settingsBox(title, settings, onSave, labels) {
  labels = labels || {};
  const keys = Object.keys(settings || {});
  const fields = keys.map((key) => {
    const value = settings[key];
    const isBool = value === "0" || value === "1" || value === true || value === false;
    return F(key.replace(/[^a-zA-Z0-9_]/g, "_"), labels[key] || key, isBool ? "checkbox" : (isNaN(Number(value)) || value === "" ? "text" : "number"));
  });
  const values = {};
  keys.forEach((key) => { values[key.replace(/[^a-zA-Z0-9_]/g, "_")] = settings[key]; });
  const hostId = "settingsHost" + (++gridSeq);
  const html = box(title,
    '<div class="form-grid" id="' + hostId + '">' + fields.map((f) => fieldHtml(f, values[f.name])).join("") + "</div>" +
    (canManage() ? '<div style="margin-top:8px"><button class="btn btn-primary" id="' + hostId + 'Save" type="button"><i class="fa fa-floppy-disk"></i> حفظ الإعدادات</button></div>' : ""));
  setTimeout(() => {
    const btn = $(hostId + "Save");
    if (!btn) return;
    btn.onclick = async () => {
      const raw = readForm(fields);
      const next = {};
      keys.forEach((key) => {
        const v = raw[key.replace(/[^a-zA-Z0-9_]/g, "_")];
        next[key] = typeof v === "boolean" ? (v ? "1" : "0") : String(v);
      });
      btn.disabled = true;
      try { await onSave(next); toast("تم حفظ الإعدادات"); }
      catch (e) { fail(e); }
      btn.disabled = false;
    };
  }, 0);
  return html;
}

// ---------- ImageKit uploads (same flow as the previous panel) ----------
async function imageKitUpload(file, folder) {
  const authResponse = await fetch(API + "/imagekit/auth", { headers: { Authorization: "Bearer " + token } });
  const auth = await authResponse.json();
  if (!authResponse.ok || !auth.token || !auth.signature || !auth.expire || !auth.publicKey) {
    throw Error(auth.message || auth.error || "تعذر تجهيز الرفع");
  }
  const form = new FormData();
  form.append("file", file); form.append("fileName", file.name);
  form.append("publicKey", auth.publicKey); form.append("token", auth.token);
  form.append("expire", String(auth.expire)); form.append("signature", auth.signature);
  form.append("folder", folder); form.append("useUniqueFileName", "true");
  const response = await fetch("https://upload.imagekit.io/api/v1/files/upload", { method: "POST", body: form });
  const result = await response.json();
  if (!response.ok || !result.url) throw Error(result.message || "فشل الرفع إلى ImageKit");
  return result.url;
}
async function uploadGiftSound(file) {
  if (!file) return null;
  const ext = (file.name.split(".").pop() || "").toLowerCase();
  if (ext !== "mp3" || file.size > 5 * 1024 * 1024) throw Error("اختر ملف MP3 فقط، وبحجم لا يتجاوز 5MB.");
  return imageKitUpload(file, "/happy-live/gift-sounds");
}
async function uploadGiftMedia(file) {
  if (!file) return null;
  const ext = (file.name.split(".").pop() || "").toLowerCase();
  if (!["svga", "gif", "pag"].includes(ext)) throw Error("يسمح بملفات SVGA أو GIF أو PAG فقط.");
  if (file.size < 1 || file.size > 20 * 1024 * 1024) throw Error("حجم ملف الهدية يجب ألا يتجاوز 20MB.");
  const url = await imageKitUpload(file, "/happy-live/gifts");
  return { url, type: ext };
}
async function uploadPkMedia(file) {
  if (!file) return null;
  const ext = (file.name.split(".").pop() || "").toLowerCase();
  if (!["gif","svga"].includes(ext)) throw Error("يسمح بملفات GIF أو SVGA فقط لوسائط PK.");
  if (file.size > 20 * 1024 * 1024) throw Error("حجم الملف يجب ألا يتجاوز 20MB.");
  const url = await imageKitUpload(file, "/happy-live/pk");
  return { url, type: ext };
}
async function uploadCannonImage(file) {
  if (!file) return null;
  if (!["image/png", "image/jpeg", "image/webp"].includes(file.type) || file.size > 5 * 1024 * 1024) {
    throw Error("اختر صورة PNG أو JPG أو WEBP، وبحجم لا يتجاوز 5MB.");
  }
  return imageKitUpload(file, "/happy-live/cannon");
}
function chooseFile(accept) {
  return new Promise((resolve) => {
    const input = document.createElement("input");
    input.type = "file"; input.accept = accept;
    input.onchange = () => resolve(input.files && input.files[0] || null);
    input.click();
  });
}

// ---------- dashboard / statistics ----------
async function overviewPage() {
  const [overviewResponse, statsResponse] = await Promise.all([api("/admin/overview"), api("/admin/stats")]);
  const o = overviewResponse.overview || {}, stats = statsResponse.stats || {}, summary = stats.summary || {};
  const daily = (stats.daily && stats.daily.users) || [];
  const max = Math.max(1, ...daily.map((x) => Number(x.total || 0)));
  const bars = daily.length ? daily.map((x) => {
    const value = Number(x.total || 0);
    const label = new Date(x.day + "T00:00:00Z").toLocaleDateString("ar", { weekday: "short", timeZone: "UTC" });
    return '<div class="chart-bar-item"><b>' + fmt(value) + '</b><div class="chart-bar" style="height:' +
      Math.max(4, Math.round(value / max * 132)) + 'px"></div><span>' + esc(label) + "</span></div>";
  }).join("") : '<div class="loading-box">لا توجد بيانات خلال آخر 7 أيام</div>';
  const top = stats.topFollowers || [];
  $("content").innerHTML =
    '<div class="small-boxes">' +
    smallBox(summary.users && summary.users.total, "إجمالي المستخدمين", "fa-users", "aqua", "users") +
    smallBox(summary.rooms && summary.rooms.active, "الغرف النشطة", "fa-video", "green", "rooms") +
    smallBox(summary.publishedPosts, "المنشورات المنشورة", "fa-newspaper", "yellow", "posts") +
    smallBox(summary.roomMessagesLast7Days, "رسائل الغرف (7 أيام)", "fa-comments", "red", "chat-stats") +
    "</div>" +
    box("التسجيلات اليومية — آخر 7 أيام", '<div class="chart-bars">' + bars + "</div>") +
    (top.length ? box("أعلى متابعين", '<ul class="kv-list">' + top.map((u) =>
      "<li><span>" + esc(u.display_name || u.name || "—") + "</span><b>" + fmt(u.followers || u.total) + "</b></li>").join("") + "</ul>") : "") +
    '<div class="alert">VIP والشحن والهدايا والمحفظة تُدار من أقسامها في القائمة (الشحن، الهدايا، المحفظة) ببيانات حقيقية من قاعدة البيانات.</div>' +
    (Object.keys(o).length ? box("نظرة عامة", '<ul class="kv-list">' + Object.entries(o).filter(([, v]) => typeof v !== "object")
      .map(([k, v]) => "<li><span>" + esc(k) + "</span><b>" + esc(v) + "</b></li>").join("") + "</ul>") : "");
}
async function statisticsPage() {
  const [statsResponse, appgo] = await Promise.all([
    api("/admin/stats"), api("/admin/appgo/stats").catch(() => ({ stats: {} }))
  ]);
  const s = statsResponse.stats || {}, x = s.summary || {}, d = s.daily || {};
  const dayRows = (a) => (a && a.length)
    ? a.map((v) => "<tr><td>" + esc(v.day) + "</td><td>" + fmt(v.total) + "</td></tr>").join("")
    : '<tr><td colspan="2" style="text-align:center;color:var(--text-muted)">لا توجد بيانات خلال الفترة</td></tr>';
  const appgoLabels = { usersTotal: "إجمالي المستخدمين", usersActive: "الحسابات النشطة", usersSuspended: "الحسابات المحظورة", usersDeleted: "الحسابات المحذوفة", rooms: "الغرف", posts: "المنشورات", languages: "اللغات المفعلة", translations: "الترجمات", notifications: "الإشعارات", openTickets: "تذاكر دعم مفتوحة", pendingDeletions: "طلبات حذف معلقة", activeBans: "حظر نشط" };
  $("content").innerHTML =
    '<div class="small-boxes">' +
    smallBox(x.users && x.users.total, "إجمالي المستخدمين", "fa-users", "aqua", "users") +
    smallBox(x.users && x.users.active, "الحسابات النشطة", "fa-user-check", "green", "users") +
    smallBox(x.users && x.users.suspended, "الحسابات المحظورة", "fa-ban", "red", "moderation") +
    smallBox(x.rooms && x.rooms.active, "الغرف النشطة", "fa-video", "purple", "rooms") +
    "</div>" +
    box("إحصائيات Happy Live", '<ul class="kv-list">' + Object.entries(appgo.stats || {})
      .map(([k, v]) => "<li><span>" + esc(appgoLabels[k] || k) + "</span><b>" + fmt(v) + "</b></li>").join("") + "</ul>") +
    box("التسجيلات اليومية — آخر 7 أيام (UTC)", '<div class="table-responsive"><table class="table"><thead><tr><th>اليوم</th><th>عدد الحسابات</th></tr></thead><tbody>' + dayRows(d.users) + "</tbody></table></div>") +
    box("رسائل الغرف اليومية — آخر 7 أيام (UTC)", '<div class="table-responsive"><table class="table"><thead><tr><th>اليوم</th><th>عدد الرسائل</th></tr></thead><tbody>' + dayRows(d.messages) + "</tbody></table></div>");
}

// ---------- users / moderation / moderators ----------
async function usersPage() {
  const data = await api("/admin/users?limit=100");
  const rows = data.users || [];
  $("content").innerHTML = gridBox("المستخدمون") +
    '<div class="alert">إيقاف الحساب يمنع استخدامه ويلغي جلساته. الطرد ينهي الجلسات الحالية فقط ولا يمنع تسجيل الدخول مجددًا.</div>';
  mountGrid($("gridHost"), [
    { label: "الاسم", render: (u) => esc(u.display_name || "—") },
    { label: "البريد", render: (u) => esc(u.email || "—") },
    { label: "ID", render: (u) => esc(u.happy_id || u.gabo_id || "—") },
    { label: "الحالة", render: (u) => badge(u.status) },
    { label: "الدور", render: (u) => esc(u.admin_role || "مستخدم") },
    { label: "إجراءات", render: (u) => {
        if (!canManage() || u.status === "deleted" || (u.admin_role && admin.role !== "owner")) return "—";
        const next = u.status === "active" ? "suspended" : "active";
        return '<div class="row-actions"><button class="btn btn-xs ' + (next === "suspended" ? "btn-danger" : "btn-success") +
          '" data-status-id="' + esc(u.id) + '" data-status-next="' + next + '" type="button">' +
          (next === "suspended" ? "حظر الحساب" : "رفع الحظر") + '</button>' +
          '<button class="btn btn-default btn-xs" data-kick-id="' + esc(u.id) + '" type="button">طرد الجلسات</button></div>';
      } }
  ], rows, {
    searchText: (u) => [u.display_name, u.email, u.happy_id, u.status].join(" "),
    onDraw: (el) => {
      el.querySelectorAll("[data-status-id]").forEach((b) => b.onclick = () => {
        const next = b.dataset.statusNext;
        confirmAction(next === "suspended" ? "سيتم حظر الحساب وإنهاء جلساته وإخراجه من الغرف. متابعة؟" : "تأكيد رفع الحظر عن الحساب؟", async () => {
          await patch("/admin/users/" + encodeURIComponent(b.dataset.statusId) + "/status", { status: next });
          toast("تم التحديث"); await usersPage();
        });
      });
      el.querySelectorAll("[data-kick-id]").forEach((b) => b.onclick = async () => {
        try {
          const r = await post("/admin/users/" + encodeURIComponent(b.dataset.kickId) + "/kick", {});
          toast("تم إنهاء الجلسات الحالية: " + fmt(r.revokedSessions));
        } catch (e) { fail(e); }
      });
    }
  });
}
async function moderatorsPage() {
  if (admin.role !== "owner") {
    $("content").innerHTML = '<div class="alert alert-warning">إدارة أدوار مشرفي التطبيق متاحة لحساب المالك فقط.</div>';
    return;
  }
  const current = (await api("/admin/moderators")).moderators || [];
  $("content").innerHTML =
    box("المشرفون الحاليون (" + current.length + ")",
      '<p style="color:var(--text-secondary);font-size:var(--fs-sm)">هذه أدوار داخل التطبيق للمستخدمين المسجلين، وليست حسابات دخول لوحة الإدارة.</p>' +
      '<div class="table-responsive"><table class="table"><thead><tr><th>الاسم</th><th>البريد</th><th>ID</th><th>الدور</th><th>الحالة</th></tr></thead><tbody>' +
      (current.length ? current.map((u) => "<tr><td>" + esc(u.display_name || "—") + "</td><td>" + esc(u.email) + "</td><td>" +
        esc(u.happy_id || u.gabo_id || "—") + "</td><td>" + (u.role === "admin" ? "مدير تطبيق" : "مشرف") + "</td><td>" + badge(u.status) + "</td></tr>").join("")
        : '<tr><td colspan="5" style="text-align:center;color:var(--text-muted)">لا يوجد مشرفون معيّنون حاليًا</td></tr>') +
      "</tbody></table></div>") +
    gridBox("إدارة صلاحيات المستخدمين");
  const users = (await api("/admin/users?limit=100")).users || [];
  mountGrid($("gridHost"), [
    { label: "الاسم", render: (u) => esc(u.display_name || "—") },
    { label: "البريد", render: (u) => esc(u.email || "—") },
    { label: "ID", render: (u) => esc(u.happy_id || u.gabo_id || "—") },
    { label: "الدور الحالي", render: (u) => esc({ owner: "مالك", admin: "مدير تطبيق", moderator: "مشرف" }[u.admin_role] || "مستخدم") },
    { label: "الإجراء", render: (u) => {
        if (u.status !== "active" || u.admin_role === "owner") return "—";
        return '<div class="row-actions">' +
          (u.admin_role !== "moderator" ? '<button class="btn btn-default btn-xs" data-role-user="' + esc(u.id) + '" data-next-role="moderator" type="button">تعيين مشرف</button>' : "") +
          (u.admin_role !== "admin" ? '<button class="btn btn-default btn-xs" data-role-user="' + esc(u.id) + '" data-next-role="admin" type="button">تعيين مدير تطبيق</button>' : "") +
          (u.admin_role ? '<button class="btn btn-danger btn-xs" data-role-user="' + esc(u.id) + '" data-next-role="" type="button">إزالة الدور</button>' : "") +
          "</div>";
      } }
  ], users, {
    searchText: (u) => [u.display_name, u.email, u.happy_id].join(" "),
    onDraw: (el) => el.querySelectorAll("[data-role-user]").forEach((b) => b.onclick = async () => {
      try {
        await patch("/admin/users/" + encodeURIComponent(b.dataset.roleUser) + "/role", { role: b.dataset.nextRole || null });
        toast("تم تحديث الدور"); await moderatorsPage();
      } catch (e) { fail(e); }
    })
  });
}
async function auditPage() {
  const entries = (await api("/admin/audit")).entries || [];
  $("content").innerHTML = gridBox("سجل العمليات — آخر الإجراءات");
  mountGrid($("gridHost"), [
    { label: "الإجراء", render: (x) => esc(x.action) },
    { label: "المدير", render: (x) => esc(x.actor_name || x.actor_email || "—") },
    { label: "النوع", render: (x) => esc(x.target_type || "—") },
    { label: "المعرف", render: (x) => esc(x.target_id || "—") },
    { label: "التاريخ", render: (x) => esc(dateText(x.created_at)) }
  ], entries, { searchText: (x) => JSON.stringify(x), emptyText: "لا توجد إجراءات" });
}

// ---------- voice rooms 1.5.201 + moments (feature.json screens) ----------
// Rooms, Room Categories, Room Settings, Room Levels, Banned Rooms and
// Room Reports exactly as the feature-voice-rooms panel menu names them;
// every number comes from /admin/voice-rooms/* on the same D1 tables.
async function roomsPage() {
  const [statsData, roomsData] = await Promise.all([
    api("/admin/voice-rooms/stats").catch((e) => ({ error: e.message, stats: {} })),
    api("/admin/voice-rooms/rooms").catch((e) => ({ error: e.message, rooms: [] }))
  ]);
  const stats = statsData.stats || {};
  const rooms = roomsData.rooms || [];
  $("content").innerHTML =
    '<div class="small-boxes">' +
    smallBox(stats.rooms, "كل الغرف", "fa-microphone", "aqua", "rooms") +
    smallBox(stats.active, "الغرف النشطة", "fa-video", "green", "rooms") +
    smallBox(stats.visitors, "الزوار الآن", "fa-users", "purple", "rooms") +
    smallBox(stats.pendingReports, "تقارير بانتظار المراجعة", "fa-flag", "red", "reports") +
    smallBox(stats.bans, "غرف محظورة", "fa-ban", "yellow", "bans-rooms") +
    smallBox(stats.moments, "اللحظات المنشورة", "fa-camera", "aqua", "posts") +
    "</div>" +
    (statsData.error ? '<div class="alert alert-danger">' + esc(statsData.error) + "</div>" : "") +
    gridBox("الغرف الصوتية") + '<div id="roomModeration"></div>';
  mountGrid($("gridHost"), [
    { label: "الغرفة", render: (r) => esc(r.name) + (r.isPinned ? ' <span class="label label-info">مثبتة</span>' : "") },
    { label: "رقمها", render: (r) => esc(r.roomCode || "—") },
    { label: "المالك", render: (r) => esc(r.ownerName || "—") },
    { label: "الوضع", render: (r) => esc(r.modeName || r.mode || "topCenter") + " · " + fmt(r.seats || 9) },
    { label: "الزوار", render: (r) => fmt(r.visitorsCount) },
    { label: "الخصوصية", render: (r) => r.isPrivate ? "خاصة" : "عامة" },
    { label: "الحالة", render: (r) => badge(r.status === "active" ? "active" : "closed") },
    { label: "إجراء", render: (r) =>
        '<div class="row-actions"><button class="btn btn-default btn-xs" data-room-open="' + esc(r.id) + '" data-room-name="' + esc(r.name) + '" type="button">إدارة الغرفة</button>' +
        (canManage()
          ? '<button class="btn btn-default btn-xs" data-vr-act="pin" data-vr-id="' + esc(r.id) + '" type="button">' + (r.isPinned ? "إلغاء التثبيت" : "تثبيت") + "</button>" +
            '<button class="btn btn-xs ' + (r.status === "active" ? "btn-danger" : "btn-success") + '" data-vr-act="' + (r.status === "active" ? "close" : "open") + '" data-vr-id="' + esc(r.id) + '" type="button">' + (r.status === "active" ? "إغلاق" : "فتح") + "</button>" +
            '<button class="btn btn-danger btn-xs" data-vr-act="delete" data-vr-id="' + esc(r.id) + '" type="button">حذف</button>'
          : "") + "</div>" }
  ], rooms, {
    searchText: (r) => [r.name, r.roomCode, r.ownerName].join(" "),
    emptyText: "لا توجد غرف",
    onDraw: (el) => {
      el.querySelectorAll("[data-room-open]").forEach((b) => b.onclick = () => loadRoomModeration(b.dataset.roomOpen, b.dataset.roomName || "الغرفة"));
      el.querySelectorAll("[data-vr-act]").forEach((b) => b.onclick = async () => {
        try {
          await post("/admin/voice-rooms/rooms/" + encodeURIComponent(b.dataset.vrId) + "/" + b.dataset.vrAct, {});
          toast("تم تنفيذ الإجراء");
          await roomsPage();
        } catch (e) { fail(e); }
      });
    }
  });
}
async function roomCategoriesPage() {
  const data = await api("/admin/voice-rooms/categories").catch((e) => ({ error: e.message, categories: [] }));
  $("content").innerHTML =
    (data.error ? '<div class="alert alert-danger">' + esc(data.error) + "</div>" : "") +
    gridBox("تصنيفات الغرف",
      canManage() ? '<button class="btn btn-primary btn-sm" id="catCreate" type="button"><i class="fa fa-plus"></i> إنشاء تصنيف</button>' : "");
  mountGrid($("gridHost"), [
    { label: "الاسم", render: (c) => esc(c.name) },
    { label: "المعرف", render: (c) => esc(c.id) },
    { label: "الترتيب", render: (c) => fmt(c.sort_order) },
    { label: "الحالة", render: (c) => badge(c.enabled ? "active" : "inactive") },
    { label: "إجراء", render: (c) => canManage()
        ? '<div class="row-actions"><button class="btn btn-default btn-xs" data-cat-edit="' + esc(c.id) + '" type="button">تعديل</button>' +
          '<button class="btn btn-danger btn-xs" data-cat-del="' + esc(c.id) + '" type="button">حذف</button></div>' : "—" }
  ], data.categories || [], {
    searchText: (c) => c.name, emptyText: "لا توجد تصنيفات",
    onDraw: (el) => {
      el.querySelectorAll("[data-cat-del]").forEach((b) => b.onclick = async () => {
        try { await del("/admin/voice-rooms/categories/" + encodeURIComponent(b.dataset.catDel)); await roomCategoriesPage(); }
        catch (e) { fail(e); }
      });
      el.querySelectorAll("[data-cat-edit]").forEach((b) => b.onclick = () => {
        const c = (data.categories || []).find((x) => x.id === b.dataset.catEdit) || {};
        openForm("تعديل تصنيف", [F("name", "الاسم", "text", { required: true }), F("iconUrl", "رابط الأيقونة", "url"), F("sortOrder", "الترتيب", "number"), F("enabled", "مفعّل", "checkbox")],
          { name: c.name, iconUrl: c.icon_url, sortOrder: c.sort_order, enabled: c.enabled === 1 },
          async (v) => { await post("/admin/voice-rooms/categories", { id: c.id, ...v }); toast("تم الحفظ"); await roomCategoriesPage(); });
      });
    }
  });
  if ($("catCreate")) $("catCreate").onclick = () => {
    openForm("إنشاء تصنيف", [F("name", "الاسم", "text", { required: true }), F("iconUrl", "رابط الأيقونة", "url"), F("sortOrder", "الترتيب", "number")], {},
      async (v) => { await post("/admin/voice-rooms/categories", v); toast("تم إنشاء التصنيف"); await roomCategoriesPage(); });
  };
}
async function bansRoomsPage() {
  const [bansData, roomsData] = await Promise.all([
    api("/admin/voice-rooms/bans-rooms").catch((e) => ({ error: e.message, bans: [] })),
    api("/admin/voice-rooms/rooms").catch(() => ({ rooms: [] }))
  ]);
  $("content").innerHTML =
    (bansData.error ? '<div class="alert alert-danger">' + esc(bansData.error) + "</div>" : "") +
    gridBox("الغرف المحظورة",
      canManage() ? '<button class="btn btn-danger btn-sm" id="banCreate" type="button"><i class="fa fa-ban"></i> حظر غرفة</button>' : "");
  mountGrid($("gridHost"), [
    { label: "الغرفة", render: (b) => esc(b.room_name || b.room_id) },
    { label: "رقمها", render: (b) => esc(b.room_code || "—") },
    { label: "السبب", render: (b) => esc(b.reason || "—") },
    { label: "التاريخ", render: (b) => esc(dateText(b.created_at)) },
    { label: "إجراء", render: (b) => canManage()
        ? '<button class="btn btn-success btn-xs" data-ban-del="' + esc(b.room_id) + '" type="button">رفع الحظر</button>' : "—" }
  ], bansData.bans || [], {
    searchText: (b) => [b.room_name, b.room_code, b.reason].join(" "),
    emptyText: "لا توجد غرف محظورة",
    onDraw: (el) => {
      el.querySelectorAll("[data-ban-del]").forEach((b) => b.onclick = async () => {
        try { await del("/admin/voice-rooms/bans-rooms/" + encodeURIComponent(b.dataset.banDel)); toast("تم رفع الحظر"); await bansRoomsPage(); }
        catch (e) { fail(e); }
      });
    }
  });
  if ($("banCreate")) $("banCreate").onclick = () => {
    openForm("حظر غرفة", [
      F("roomId", "الغرفة", "select", { options: (roomsData.rooms || []).map((r) => [r.id, r.name + " (" + (r.roomCode || "") + ")"]) }),
      F("reason", "السبب", "textarea", { span: true })
    ], {}, async (v) => { await post("/admin/voice-rooms/bans-rooms", v); toast("تم حظر الغرفة"); await bansRoomsPage(); });
  };
}
async function roomSettingsPage() {
  const data = await api("/admin/voice-rooms/room-settings").catch((e) => ({ error: e.message, settings: {}, modes: [], looks: {} }));
  const settings = data.settings || {};
  const modes = data.modes || [];
  const looks = data.looks || {};
  $("content").innerHTML =
    (data.error ? '<div class="alert alert-danger">' + esc(data.error) + "</div>" : "") +
    box("إعدادات الغرف الصوتية", '<div class="form-grid">' +
      fieldHtml(F("vrEnabled", "الغرف الصوتية مفعّلة", "checkbox"), settings["voice_rooms.enabled"] !== "0") +
      fieldHtml(F("momentsEnabled", "اللحظات مفعّلة", "checkbox"), settings["moments.enabled"] !== "0") +
      fieldHtml(F("defaultMode", "الوضع الافتراضي", "select", { options: modes.map((m) => [m.id, m.label]) }), settings["voice_rooms.default_mode"] || "3") +
      fieldHtml(F("paidRoomFee", "رسوم الغرفة المدفوعة (كوينز)", "number"), settings["voice_rooms.paid_room_fee"] || 0) +
      fieldHtml(F("maxAdmins", "أقصى عدد مشرفين", "number"), settings["voice_rooms.max_admins"] || 10) +
      "</div>" +
      (canManage() ? '<button class="btn btn-primary" id="vrSettingsSave" type="button">حفظ الإعدادات</button>' : "")) +
    box("أوضاع المقاعد (Room Modes)", '<div class="table-responsive"><table class="table"><thead><tr><th>الوضع</th><th>الاسم</th><th>المقاعد</th><th>مفعّل</th></tr></thead><tbody>' +
      modes.map((m) => "<tr><td>" + esc(m.label) + "</td><td>" + esc(m.name) + "</td><td>" + fmt(m.seats) + '</td><td><input type="checkbox" data-mode-id="' + esc(m.id) + '"' + (m.enabled ? " checked" : "") + (canManage() ? "" : " disabled") + "></td></tr>").join("") +
      "</tbody></table></div>" +
      (canManage() ? '<button class="btn btn-primary" id="vrModesSave" type="button">حفظ الأوضاع</button>' : "")) +
    box("ثيمات الغرف (Theme Looks)", '<div class="form-grid">' +
      [["home", "صفحة الغرف الرئيسية"], ["card", "بطاقة الغرفة"], ["header", "الترويسة"], ["controls", "أزرار التحكم"], ["visitors", "عدّاد الزوار"], ["room_layout", "تخطيط الغرفة"], ["top_bar", "الشريط العلوي"], ["comments", "كومنتات الغرفة"], ["bottom_bar", "الشريط السفلي"], ["header_image", "صورة الصفحة الرئيسية"]]
        .map(([key, label]) => fieldHtml(F("look_" + key, label), looks[key] || "classic")).join("") +
      "</div>" +
      (canManage() ? '<button class="btn btn-primary" id="vrLooksSave" type="button">حفظ الثيمات</button>' : ""));
  if ($("vrSettingsSave")) $("vrSettingsSave").onclick = async () => {
    try {
      await patch("/admin/voice-rooms/room-settings", {
        "voice_rooms.enabled": $("fld_vrEnabled").checked ? "1" : "0",
        "moments.enabled": $("fld_momentsEnabled").checked ? "1" : "0",
        "voice_rooms.default_mode": $("fld_defaultMode").value,
        "voice_rooms.paid_room_fee": $("fld_paidRoomFee").value,
        "voice_rooms.max_admins": $("fld_maxAdmins").value
      });
      toast("تم حفظ إعدادات الغرف"); await roomSettingsPage();
    } catch (e) { fail(e); }
  };
  if ($("vrModesSave")) $("vrModesSave").onclick = async () => {
    try {
      const next = Array.from(document.querySelectorAll("[data-mode-id]"))
        .map((el) => ({ id: el.dataset.modeId, enabled: el.checked ? 1 : 0 }));
      await patch("/admin/voice-rooms/room-settings", { modes: next });
      toast("تم حفظ أوضاع المقاعد"); await roomSettingsPage();
    } catch (e) { fail(e); }
  };
  if ($("vrLooksSave")) $("vrLooksSave").onclick = async () => {
    try {
      const next = {};
      for (const key of ["home", "card", "header", "controls", "visitors", "room_layout", "top_bar", "comments", "bottom_bar", "header_image"]) {
        next[key] = $("fld_look_" + key).value.trim() || "classic";
      }
      await patch("/admin/voice-rooms/room-settings", { looks: next });
      toast("تم حفظ ثيمات الغرف"); await roomSettingsPage();
    } catch (e) { fail(e); }
  };
}
async function roomLevelsPage() {
  const data = await api("/admin/voice-rooms/room-levels").catch((e) => ({ error: e.message, levels: [] }));
  $("content").innerHTML =
    (data.error ? '<div class="alert alert-danger">' + esc(data.error) + "</div>" : "") +
    gridBox("مستويات الغرف",
      canManage() ? '<button class="btn btn-primary btn-sm" id="levelCreate" type="button"><i class="fa fa-plus"></i> إنشاء مستوى</button>' : "");
  mountGrid($("gridHost"), [
    { label: "المستوى", render: (l) => "Lv." + fmt(l.level) },
    { label: "الاسم", render: (l) => esc(l.name) },
    { label: "الخبرة المطلوبة", render: (l) => fmt(l.exp_required) },
    { label: "إجراء", render: (l) => canManage()
        ? '<button class="btn btn-danger btn-xs" data-level-del="' + esc(l.id) + '" type="button">حذف</button>' : "—" }
  ], data.levels || [], {
    searchText: (l) => l.name, emptyText: "لا توجد مستويات غرف",
    onDraw: (el) => {
      el.querySelectorAll("[data-level-del]").forEach((b) => b.onclick = async () => {
        try { await del("/admin/voice-rooms/room-levels/" + encodeURIComponent(b.dataset.levelDel)); await roomLevelsPage(); }
        catch (e) { fail(e); }
      });
    }
  });
  if ($("levelCreate")) $("levelCreate").onclick = () => {
    openForm("إنشاء مستوى غرفة", [F("level", "المستوى", "number", { required: true }), F("name", "الاسم"), F("expRequired", "الخبرة المطلوبة", "number"), F("badgeUrl", "رابط الشارة", "url")], {},
      async (v) => { await post("/admin/voice-rooms/room-levels", v); toast("تم إنشاء المستوى"); await roomLevelsPage(); });
  };
}
async function loadRoomModeration(roomId, roomName) {
  const host = $("roomModeration");
  host.innerHTML = '<div class="loading-box"><i class="fa fa-spinner fa-spin"></i> جارٍ تحميل إشراف الغرفة…</div>';
  let data;
  try { data = await api("/admin/rooms/" + encodeURIComponent(roomId) + "/moderation"); }
  catch (e) { host.innerHTML = '<div class="alert alert-danger">' + esc(e.message) + "</div>"; return; }
  const members = data.members || data.seats || data.users || [];
  const moderators = data.moderators || [];
  const bans = data.bans || [];
  const act = async (action, targetUserId) => {
    const reason = action === "ban" || action === "kick" ? "" : "";
    await post("/admin/rooms/" + encodeURIComponent(roomId) + "/moderation", { action, targetUserId, reason });
    toast("تم تنفيذ الإجراء");
    await loadRoomModeration(roomId, roomName);
  };
  host.innerHTML =
    box("إشراف الغرفة: " + roomName,
      '<div class="table-responsive"><table class="table"><thead><tr><th>المستخدم</th><th>ID</th><th>إجراءات</th></tr></thead><tbody>' +
      (members.length ? members.map((m) => {
        const uid = m.user_id || m.userId || m.id;
        return "<tr><td>" + esc(m.display_name || m.name || "—") + "</td><td>" + esc(m.happy_id || uid) + "</td><td>" +
          (canManage() ? '<div class="row-actions">' +
            '<button class="btn btn-default btn-xs" data-mod-act="kick" data-mod-user="' + esc(uid) + '" type="button">طرد دقيقة</button>' +
            '<button class="btn btn-danger btn-xs" data-mod-act="ban" data-mod-user="' + esc(uid) + '" type="button">حظر دائم</button>' +
            '<button class="btn btn-default btn-xs" data-mod-act="' + (m.is_muted ? "unmute" : "mute") + '" data-mod-user="' + esc(uid) + '" type="button">' + (m.is_muted ? "إلغاء الكتم" : "كتم") + '</button>' +
            '<button class="btn btn-default btn-xs" data-mod-act="assign_moderator" data-mod-user="' + esc(uid) + '" type="button">تعيين مشرف</button></div>' : "—") +
          "</td></tr>";
      }).join("") : '<tr><td colspan="3" style="text-align:center;color:var(--text-muted)">لا يوجد أعضاء حاليًا</td></tr>') +
      "</tbody></table></div>") +
    box("مشرفو الغرفة", moderators.length
      ? '<ul class="kv-list">' + moderators.map((m) => "<li><span>" + esc(m.display_name || m.name || m.user_id || "—") + "</span>" +
          (canManage() ? '<button class="btn btn-danger btn-xs" data-mod-act="remove_moderator" data-mod-user="' + esc(m.user_id || m.userId || m.id) + '" type="button">إزالة الإشراف</button>' : "") + "</li>").join("") + "</ul>"
      : '<div class="loading-box">لا يوجد مشرفون</div>') +
    box("المحظورون من الغرفة", bans.length
      ? '<ul class="kv-list">' + bans.map((m) => "<li><span>" + esc(m.display_name || m.name || m.user_id || "—") + "</span>" +
          (canManage() ? '<button class="btn btn-success btn-xs" data-mod-act="unban" data-mod-user="' + esc(m.user_id || m.userId || m.id) + '" type="button">رفع الحظر</button>' : "") + "</li>").join("") + "</ul>"
      : '<div class="loading-box">لا يوجد محظورون</div>');
  host.querySelectorAll("[data-mod-act]").forEach((b) => b.onclick = async () => {
    try { await act(b.dataset.modAct, b.dataset.modUser); } catch (e) { fail(e); }
  });
  host.scrollIntoView({ behavior: "smooth" });
}
async function roomReportsPage(status) {
  status = status || "pending";
  const reports = (await api("/admin/reports/rooms?status=" + encodeURIComponent(status) + "&limit=100")).reports || [];
  $("content").innerHTML =
    '<div class="nav-tabs">' + [["pending", "بانتظار المراجعة"], ["reviewed", "تمت المراجعة"], ["dismissed", "مرفوضة"]]
      .map(([v, l]) => '<button type="button" data-report-tab="' + v + '" class="' + (v === status ? "active" : "") + '">' + l + "</button>").join("") + "</div>" +
    gridBox("تقارير الغرف");
  document.querySelectorAll("[data-report-tab]").forEach((b) => b.onclick = () => roomReportsPage(b.dataset.reportTab));
  mountGrid($("gridHost"), [
    { label: "الغرفة", render: (r) => esc(r.room_name || r.roomName || r.room_id || "—") },
    { label: "المُبلِّغ", render: (r) => esc(r.reporter_name || r.reporterName || "—") },
    { label: "السبب", render: (r) => esc(r.reason || r.details || "—") },
    { label: "الحالة", render: (r) => badge(r.status) },
    { label: "التاريخ", render: (r) => esc(dateText(r.created_at || r.createdAt)) },
    { label: "إجراء", render: (r) => canManage() && (r.status === "open" || r.status === "pending")
        ? '<div class="row-actions"><button class="btn btn-success btn-xs" data-room-report="' + esc(r.id) + '" data-next="reviewed" type="button">تمت المراجعة</button>' +
          '<button class="btn btn-danger btn-xs" data-room-report="' + esc(r.id) + '" data-next="dismissed" type="button">رفض</button></div>' : "—" }
  ], reports, {
    searchText: (r) => JSON.stringify(r), emptyText: "لا توجد تقارير",
    onDraw: (el) => el.querySelectorAll("[data-room-report]").forEach((b) => b.onclick = async () => {
      try {
        await patch("/admin/reports/rooms/" + encodeURIComponent(b.dataset.roomReport) + "/status", { status: b.dataset.next });
        await roomReportsPage(status);
      } catch (e) { fail(e); }
    })
  });
}

// ---------- regions / posts ----------
async function regionsPage() {
  const data = await api("/admin/sections/regions");
  const rows = data.regions || [], totals = data.totals || {};
  $("content").innerHTML =
    '<div class="small-boxes">' +
    smallBox(totals.countries, "الدول", "fa-earth-asia", "aqua") +
    smallBox(totals.profiles, "الملفات الشخصية", "fa-users", "green") +
    smallBox(totals.withoutCountry, "بدون دولة", "fa-circle-question", "yellow") +
    "</div>" + gridBox("المناطق والدول");
  mountGrid($("gridHost"), [
    { label: "الدولة", render: (r) => esc((r.countryFlag || "") + " " + (r.countryName || "غير محددة")) },
    { label: "الرمز", render: (r) => esc(r.countryCode || "—") },
    { label: "المستخدمون", render: (r) => fmt(r.users) },
    { label: "النشطون", render: (r) => fmt(r.activeUsers) }
  ], rows, { searchText: (r) => [r.countryName, r.countryCode].join(" "), emptyText: "لا توجد بيانات دول" });
}
async function postsPage(status) {
  status = status || "";
  const data = await api("/admin/sections/posts?status=" + encodeURIComponent(status));
  const rows = data.posts || [], counts = data.counts || {};
  $("content").innerHTML =
    '<div class="small-boxes">' +
    smallBox(counts.total, "كل المنشورات", "fa-newspaper", "aqua") +
    smallBox(counts.published, "منشورة", "fa-eye", "green") +
    smallBox(counts.hidden, "مخفية", "fa-eye-slash", "yellow") +
    smallBox(counts.deleted, "محذوفة", "fa-trash", "red") +
    "</div>" +
    '<div class="nav-tabs">' + [["", "الكل"], ["published", "منشورة"], ["hidden", "مخفية"], ["deleted", "محذوفة"]]
      .map(([v, l]) => '<button type="button" data-post-tab="' + v + '" class="' + (v === status ? "active" : "") + '">' + l + "</button>").join("") + "</div>" +
    gridBox("المنشورات");
  document.querySelectorAll("[data-post-tab]").forEach((b) => b.onclick = () => postsPage(b.dataset.postTab));
  mountGrid($("gridHost"), [
    { label: "الكاتب", render: (p) => esc(p.authorName || "—") + (p.authorHappyId ? " (" + esc(p.authorHappyId) + ")" : "") },
    { label: "المحتوى", render: (p) => esc(String(p.content || "").slice(0, 120)) },
    { label: "إعجاب", render: (p) => fmt(p.likes) },
    { label: "تعليق", render: (p) => fmt(p.comments) },
    { label: "بلاغ", render: (p) => fmt(p.reports) },
    { label: "الحالة", render: (p) => badge(p.status) },
    { label: "التاريخ", render: (p) => esc(dateText(p.createdAt)) },
    { label: "إجراء", render: (p) => canManage() && p.status !== "deleted"
        ? '<button class="btn btn-default btn-xs" data-post-status="' + esc(p.id) + '" data-next="' + (p.status === "published" ? "hidden" : "published") + '" type="button">' +
          (p.status === "published" ? "إخفاء" : "نشر") + "</button>" : "—" }
  ], rows, {
    searchText: (p) => [p.authorName, p.content].join(" "), emptyText: "لا توجد منشورات",
    onDraw: (el) => el.querySelectorAll("[data-post-status]").forEach((b) => b.onclick = async () => {
      try {
        await patch("/admin/sections/posts/" + encodeURIComponent(b.dataset.postStatus) + "/status", { status: b.dataset.next });
        await postsPage(status);
      } catch (e) { fail(e); }
    })
  });
}

// ---------- wallets ----------
async function walletsPage(q, selectedUserId) {
  q = q || ""; selectedUserId = selectedUserId || "";
  if (!canManage()) {
    $("content").innerHTML = '<div class="alert alert-warning">عرض المحافظ وإدارتها متاح للمالك ومدير التطبيق فقط.</div>';
    return;
  }
  const query = "/admin/wallets?q=" + encodeURIComponent(q) + "&limit=100" + (selectedUserId ? "&userId=" + encodeURIComponent(selectedUserId) : "");
  const data = await api(query), summary = data.summary || {}, rows = data.wallets || [], selected = data.selectedWallet;
  const canCredit = admin.role === "owner";
  const history = (data.transactions || []).map((t) =>
    "<tr><td>" + esc(t.description || t.type || "حركة رصيد") + '</td><td><span class="label ' + (Number(t.amount) >= 0 ? "label-success" : "label-danger") + '">' +
    (Number(t.amount) >= 0 ? "+" : "") + fmt(t.amount) + "</span></td><td>" + fmt(t.balanceAfter) + "</td><td>" + esc(dateText(t.createdAt)) + "</td></tr>").join("");
  $("content").innerHTML =
    '<div class="small-boxes">' +
    smallBox(summary.users, "عدد الحسابات النشطة", "fa-users", "aqua") +
    smallBox(summary.totalBalance, "إجمالي العملات في المحافظ", "fa-coins", "green") +
    smallBox(summary.fundedUsers, "حسابات لديها رصيد", "fa-wallet", "yellow") +
    "</div>" +
    '<div class="alert">' + (canCredit ? "إضافة العملات اليدوية متاحة للمالك فقط، وتسجل كل عملية في سجل الإدارة." : "عرض فقط: إضافة العملات متاحة لمالك التطبيق فقط.") +
    " الشحن الإلكتروني عبر بوابة دفع غير مفعّل بعد.</div>" +
    gridBox("الكوينز والمحافظ") +
    (selected ? box("حركات المحفظة المحددة",
      '<div class="table-responsive"><table class="table"><thead><tr><th>الوصف</th><th>المبلغ</th><th>الرصيد بعدها</th><th>التاريخ</th></tr></thead><tbody>' +
      (history || '<tr><td colspan="4" style="text-align:center;color:var(--text-muted)">لا توجد حركات مسجلة لهذا المستخدم</td></tr>') + "</tbody></table></div>") : "");
  mountGrid($("gridHost"), [
    { label: "المستخدم", render: (w) => esc(w.display_name || w.displayName || w.name || "—") },
    { label: "Happy ID", render: (w) => esc(w.happy_id || w.happyId || "—") },
    { label: "البريد", render: (w) => esc(w.email || "—") },
    { label: "الرصيد", render: (w) => "<b>" + fmt(w.balance) + "</b>" },
    { label: "إجراء", render: (w) =>
        '<div class="row-actions"><button class="btn btn-default btn-xs" data-wallet-view="' + esc(w.user_id || w.userId || w.id) + '" type="button">الحركات</button>' +
        (canCredit ? '<button class="btn btn-success btn-xs" data-wallet-credit="' + esc(w.user_id || w.userId || w.id) + '" type="button">إضافة عملات</button>' : "") + "</div>" }
  ], rows, {
    searchText: (w) => [w.display_name, w.email, w.happy_id].join(" "),
    emptyText: "لا توجد محافظ",
    onDraw: (el) => {
      el.querySelectorAll("[data-wallet-view]").forEach((b) => b.onclick = () => walletsPage(q, b.dataset.walletView));
      el.querySelectorAll("[data-wallet-credit]").forEach((b) => b.onclick = () => {
        openForm("إضافة عملات", [F("amount", "عدد العملات", "number", { required: true })], {}, async (v) => {
          const result = await post("/admin/users/" + encodeURIComponent(b.dataset.walletCredit) + "/wallet/credit", { amount: v.amount });
          toast("تمت إضافة " + fmt(result.credited) + " عملة");
          await walletsPage(q, b.dataset.walletCredit);
        }, "إضافة");
        const input = $("fld_amount");
        if (input) { const value = input.value; input.focus();input.setSelectionRange(value.length,value.length); }
      });
    }
  });
}

// ---------- App Go base ----------
async function languagesPage() {
  const rows = (await api("/admin/appgo/languages")).languages || [];
  $("content").innerHTML = gridBox("اللغات",
    canManage() ? '<button class="btn btn-primary btn-sm" id="langCreate" type="button"><i class="fa fa-plus"></i> إنشاء</button>' : "");
  const fields = [F("code", "الرمز", "text", { required: true }), F("native_name", "الاسم الأصلي", "text", { required: true }),
    F("name", "الاسم بالإنجليزية"), F("direction", "الاتجاه", "select", { options: [["rtl", "RTL"], ["ltr", "LTR"]] }),
    F("enabled", "مفعلة", "checkbox"), F("is_default", "افتراضية", "checkbox"), F("sort_order", "الترتيب", "number")];
  const editor = (r) => openForm(r ? "تعديل لغة" : "إنشاء لغة", fields,
    r ? Object.assign({}, r, { enabled: !!r.enabled, is_default: !!r.is_default }) : { direction: "ltr", enabled: true },
    async (v) => { await post("/admin/appgo/languages", v); toast("تم الحفظ"); await languagesPage(); });
  mountGrid($("gridHost"), [
    { label: "الرمز", render: (r) => '<span dir="ltr">' + esc(r.code) + "</span>" },
    { label: "الاسم الأصلي", render: (r) => esc(r.native_name) },
    { label: "الاسم", render: (r) => esc(r.name) },
    { label: "الاتجاه", render: (r) => esc(String(r.direction).toUpperCase()) },
    { label: "مفعلة", render: (r) => r.enabled ? badge("active") : badge("inactive") },
    { label: "افتراضية", render: (r) => r.is_default ? '<span class="label label-info">افتراضية</span>' : "—" },
    { label: "إجراءات", render: (r) => canManage()
        ? '<div class="row-actions"><button class="btn btn-default btn-xs" data-lang-edit="' + esc(r.code) + '" type="button">تعديل</button>' +
          (r.is_default ? "" : '<button class="btn btn-danger btn-xs" data-lang-del="' + esc(r.code) + '" type="button">حذف</button>') + "</div>" : "—" }
  ], rows, {
    searchText: (r) => [r.code, r.name, r.native_name].join(" "),
    onDraw: (el) => {
      el.querySelectorAll("[data-lang-edit]").forEach((b) => b.onclick = () => editor(rows.find((r) => r.code === b.dataset.langEdit)));
      el.querySelectorAll("[data-lang-del]").forEach((b) => b.onclick = () =>
        confirmAction("حذف اللغة " + b.dataset.langDel + "؟", async () => {
          await del("/admin/appgo/languages/" + encodeURIComponent(b.dataset.langDel));
          await languagesPage();
        }));
    }
  });
  if ($("langCreate")) $("langCreate").onclick = () => editor(null);
}
async function translationsPage() {
  const langs = (await api("/admin/appgo/languages")).languages || [];
  const lang = langs[0] ? langs[0].code : "ar";
  const rows = (await api("/admin/appgo/translations?lang=" + encodeURIComponent(lang))).translations || [];
  $("content").innerHTML = gridBox("الترجمات",
    canManage() ? '<button class="btn btn-primary btn-sm" id="trCreate" type="button"><i class="fa fa-plus"></i> إنشاء</button>' : "");
  const fields = [F("lang_code", "رمز اللغة", "select", { options: langs.map((l) => [l.code, l.native_name + " (" + l.code + ")"]) }),
    F("key", "المفتاح", "text", { required: true }), F("value", "القيمة", "textarea", { span: true })];
  const editor = (r) => openForm(r ? "تعديل ترجمة" : "إنشاء ترجمة", fields, r || { lang_code: lang },
    async (v) => { await post("/admin/appgo/translations", v); toast("تم الحفظ"); await translationsPage(); });
  mountGrid($("gridHost"), [
    { label: "اللغة", render: (r) => esc(r.lang_code) },
    { label: "المفتاح", render: (r) => '<span dir="ltr">' + esc(r.key) + "</span>" },
    { label: "القيمة", render: (r) => esc(r.value) },
    { label: "إجراءات", render: (r) => canManage()
        ? '<div class="row-actions"><button class="btn btn-default btn-xs" data-tr-edit="' + esc(r.id) + '" type="button">تعديل</button>' +
          '<button class="btn btn-danger btn-xs" data-tr-del="' + esc(r.id) + '" type="button">حذف</button></div>' : "—" }
  ], rows, {
    searchText: (r) => [r.lang_code, r.key, r.value].join(" "),
    onDraw: (el) => {
      el.querySelectorAll("[data-tr-edit]").forEach((b) => b.onclick = () => editor(rows.find((r) => r.id === b.dataset.trEdit)));
      el.querySelectorAll("[data-tr-del]").forEach((b) => b.onclick = () =>
        confirmAction("حذف هذه الترجمة؟", async () => {
          await del("/admin/appgo/translations/" + encodeURIComponent(b.dataset.trDel));
          await translationsPage();
        }));
    }
  });
  if ($("trCreate")) $("trCreate").onclick = () => editor(null);
}
async function pagesPage() {
  const pages = (await api("/admin/appgo/pages")).pages || [];
  $("content").innerHTML = gridBox("الصفحات الثابتة",
    canManage() ? '<button class="btn btn-primary btn-sm" id="pageCreate" type="button"><i class="fa fa-plus"></i> إنشاء</button>' : "");
  const fields = [F("slug", "المعرف (slug)", "text", { required: true }), F("title_ar", "العنوان بالعربية"),
    F("title_en", "العنوان بالإنجليزية"), F("body_ar", "المحتوى بالعربية", "textarea", { span: true }),
    F("body_en", "المحتوى بالإنجليزية", "textarea", { span: true }), F("enabled", "مفعلة", "checkbox")];
  const editor = (r) => openForm(r ? "تعديل صفحة" : "إنشاء صفحة", fields,
    r ? Object.assign({}, r, { enabled: !!r.enabled }) : { enabled: true },
    async (v) => {
      const slug = v.slug; delete v.slug;
      await put("/admin/appgo/pages/" + encodeURIComponent(slug), v);
      toast("تم الحفظ"); await pagesPage();
    });
  mountGrid($("gridHost"), [
    { label: "المعرف", render: (r) => '<span dir="ltr">' + esc(r.slug) + "</span>" },
    { label: "العنوان", render: (r) => esc(r.title_ar || r.title_en || "—") },
    { label: "مفعلة", render: (r) => r.enabled ? badge("active") : badge("inactive") },
    { label: "آخر تحديث", render: (r) => esc(dateText(r.updated_at)) },
    { label: "إجراءات", render: (r) => canManage()
        ? '<button class="btn btn-default btn-xs" data-page-edit="' + esc(r.slug) + '" type="button">تعديل</button>' : "—" }
  ], pages, {
    searchText: (r) => [r.slug, r.title_ar, r.title_en].join(" "),
    onDraw: (el) => el.querySelectorAll("[data-page-edit]").forEach((b) =>
      b.onclick = () => editor(pages.find((r) => r.slug === b.dataset.pageEdit)))
  });
  if ($("pageCreate")) $("pageCreate").onclick = () => editor(null);
}
async function appSettingsPage(mode) {
  const rows = (await api("/admin/appgo/settings")).settings || [];
  const map = {};
  rows.forEach((s) => { map[s.key] = s.value; });
  if (mode === "features") {
    const featureKeys = Object.keys(map).filter((k) => /feature|enabled|toggle/i.test(k));
    const subset = {};
    featureKeys.forEach((k) => { subset[k] = map[k]; });
    $("content").innerHTML =
      (featureKeys.length ? settingsBox("ميزات التطبيق", subset, async (next) => { await put("/admin/appgo/settings", { settings: next }); })
        : '<div class="alert">لا توجد مفاتيح ميزات محفوظة بعد في إعدادات التطبيق. أضف مفتاحًا جديدًا من الأسفل وسيظهر هنا.</div>') +
      box("إضافة مفتاح ميزة", '<div class="form-grid">' +
        fieldHtml(F("featureKey", "المفتاح (مثل feature.rooms.enabled)"), "") +
        fieldHtml(F("featureValue", "القيمة (1 للتفعيل، 0 للإيقاف)"), "1") + "</div>" +
        (canManage() ? '<button class="btn btn-primary" id="featureAdd" type="button"><i class="fa fa-plus"></i> إضافة</button>' : ""));
    if ($("featureAdd")) $("featureAdd").onclick = async () => {
      const key = $("fld_featureKey").value.trim(), value = $("fld_featureValue").value.trim();
      if (!key) { toast("أدخل المفتاح", true); return; }
      try { await put("/admin/appgo/settings", { settings: { [key]: value } }); toast("تمت الإضافة"); await appSettingsPage("features"); }
      catch (e) { fail(e); }
    };
    return;
  }
  if (mode === "default-screen") {
    const current = map["app.default_screen"] || map["default_screen"] || "home";
    $("content").innerHTML = box("الشاشة الافتراضية عند فتح التطبيق",
      '<div class="form-grid">' + fieldHtml(F("defaultScreen", "الشاشة الافتراضية", "select", {
        options: [["home", "الرئيسية"], ["rooms", "الغرف"], ["chat", "الشات"], ["moments", "اللحظات"], ["profile", "الملف الشخصي"]]
      }), current) + "</div>" +
      (canManage() ? '<button class="btn btn-primary" id="defaultScreenSave" type="button"><i class="fa fa-floppy-disk"></i> حفظ</button>' : ""));
    if ($("defaultScreenSave")) $("defaultScreenSave").onclick = async () => {
      try {
        await put("/admin/appgo/settings", { settings: { "app.default_screen": $("fld_defaultScreen").value } });
        toast("تم حفظ الشاشة الافتراضية");
      } catch (e) { fail(e); }
    };
    return;
  }
  $("content").innerHTML =
    settingsBox("الإعدادات العامة", map, async (next) => { await put("/admin/appgo/settings", { settings: next }); await appSettingsPage("general"); }) +
    box("إضافة إعداد جديد", '<div class="form-grid">' +
      fieldHtml(F("settingKey", "المفتاح"), "") + fieldHtml(F("settingValue", "القيمة"), "") + "</div>" +
      (canManage() ? '<button class="btn btn-primary" id="settingAdd" type="button"><i class="fa fa-plus"></i> إضافة</button>' : ""));
  if ($("settingAdd")) $("settingAdd").onclick = async () => {
    const key = $("fld_settingKey").value.trim(), value = $("fld_settingValue").value.trim();
    if (!key) { toast("أدخل المفتاح", true); return; }
    try { await put("/admin/appgo/settings", { settings: { [key]: value } }); toast("تمت الإضافة"); await appSettingsPage("general"); }
    catch (e) { fail(e); }
  };
}
async function notificationsPage() {
  const rows = (await api("/admin/appgo/notifications")).notifications || [];
  $("content").innerHTML = gridBox("الإشعارات",
    canManage() ? '<button class="btn btn-primary btn-sm" id="notifCreate" type="button"><i class="fa fa-paper-plane"></i> إرسال إشعار</button>' : "");
  mountGrid($("gridHost"), [
    { label: "العنوان", render: (n) => esc(n.title) },
    { label: "النص", render: (n) => esc(String(n.body || "").slice(0, 100)) },
    { label: "الجمهور", render: (n) => n.audience === "user" ? "مستخدم: " + esc(n.target_name || n.target_user_id || "") : "الكل" },
    { label: "التاريخ", render: (n) => esc(dateText(n.created_at)) },
    { label: "إجراءات", render: (n) => canManage()
        ? '<button class="btn btn-danger btn-xs" data-notif-del="' + esc(n.id) + '" type="button">حذف</button>' : "—" }
  ], rows, {
    searchText: (n) => [n.title, n.body].join(" "), emptyText: "لا توجد إشعارات مرسلة",
    onDraw: (el) => el.querySelectorAll("[data-notif-del]").forEach((b) => b.onclick = () =>
      confirmAction("حذف هذا الإشعار؟", async () => {
        await del("/admin/appgo/notifications/" + encodeURIComponent(b.dataset.notifDel));
        await notificationsPage();
      }))
  });
  if ($("notifCreate")) $("notifCreate").onclick = () => openForm("إرسال إشعار",
    [F("title", "العنوان", "text", { required: true }), F("body", "النص", "textarea", { span: true }),
     F("audience", "الجمهور", "select", { options: [["all", "كل المستخدمين"], ["user", "مستخدم محدد"]] }),
     F("target_user_id", "معرف المستخدم (عند التحديد)")],
    { audience: "all" },
    async (v) => { await post("/admin/appgo/notifications", v); toast("تم إرسال الإشعار"); await notificationsPage(); }, "إرسال");
}
async function supportTicketsPage() {
  const rows = (await api("/admin/appgo/support")).tickets || [];
  $("content").innerHTML = gridBox("تذاكر الدعم والملاحظات");
  mountGrid($("gridHost"), [
    { label: "النوع", render: (t) => t.kind === "feedback" ? "ملاحظة" : "دعم" },
    { label: "الموضوع", render: (t) => esc(t.subject || "—") },
    { label: "الرسالة", render: (t) => esc(String(t.message || "").slice(0, 110)) },
    { label: "المستخدم", render: (t) => esc(t.user_name || t.user_email || t.user_id || "—") },
    { label: "الحالة", render: (t) => badge(t.status) },
    { label: "التاريخ", render: (t) => esc(dateText(t.created_at)) },
    { label: "إجراء", render: (t) => canManage()
        ? '<button class="btn btn-default btn-xs" data-ticket-reply="' + esc(t.id) + '" type="button">رد / تحديث</button>' : "—" }
  ], rows, {
    searchText: (t) => JSON.stringify(t), emptyText: "لا توجد تذاكر",
    onDraw: (el) => el.querySelectorAll("[data-ticket-reply]").forEach((b) => b.onclick = () => {
      const t = rows.find((x) => x.id === b.dataset.ticketReply);
      openForm("الرد على التذكرة",
        [F("reply", "الرد", "textarea", { span: true }),
         F("status", "الحالة", "select", { options: [["open", "مفتوحة"], ["answered", "تم الرد"], ["closed", "مغلقة"]] })],
        { reply: t.reply || "", status: t.status || "open" },
        async (v) => { await put("/admin/appgo/support/" + encodeURIComponent(t.id), v); toast("تم الحفظ"); await supportTicketsPage(); });
    })
  });
}
async function deletionRequestsPage() {
  const rows = (await api("/admin/appgo/deletion-requests")).requests || [];
  $("content").innerHTML = gridBox("طلبات حذف الحساب");
  mountGrid($("gridHost"), [
    { label: "المستخدم", render: (r) => esc(r.user_name || r.user_email || r.user_id || "—") },
    { label: "السبب", render: (r) => esc(r.reason || "—") },
    { label: "الحالة", render: (r) => badge(r.status) },
    { label: "التاريخ", render: (r) => esc(dateText(r.created_at)) },
    { label: "إجراء", render: (r) => canManage() && (r.status === "open" || r.status === "pending")
        ? '<div class="row-actions"><button class="btn btn-danger btn-xs" data-del-approve="' + esc(r.id) + '" type="button">اعتماد الحذف</button>' +
          '<button class="btn btn-default btn-xs" data-del-reject="' + esc(r.id) + '" type="button">رفض</button></div>' : "—" }
  ], rows, {
    searchText: (r) => JSON.stringify(r), emptyText: "لا توجد طلبات حذف",
    onDraw: (el) => {
      el.querySelectorAll("[data-del-approve]").forEach((b) => b.onclick = () =>
        confirmAction("اعتماد حذف الحساب نهائيًا؟", async () => {
          await put("/admin/appgo/deletion-requests/" + encodeURIComponent(b.dataset.delApprove), { decision: "approved" });
          await deletionRequestsPage();
        }));
      el.querySelectorAll("[data-del-reject]").forEach((b) => b.onclick = async () => {
        try {
          await put("/admin/appgo/deletion-requests/" + encodeURIComponent(b.dataset.delReject), { decision: "rejected" });
          await deletionRequestsPage();
        } catch (e) { fail(e); }
      });
    }
  });
}
async function bansPage() {
  const rows = (await api("/admin/appgo/bans")).bans || [];
  $("content").innerHTML = gridBox("سجلات الحظر",
    canManage() ? '<button class="btn btn-danger btn-sm" id="banCreate" type="button"><i class="fa fa-ban"></i> حظر مستخدم</button>' : "");
  mountGrid($("gridHost"), [
    { label: "المستخدم", render: (b) => esc(b.user_name || b.user_email || b.user_id || "—") },
    { label: "السبب", render: (b) => esc(b.reason || "—") },
    { label: "ينتهي", render: (b) => b.expires_at ? esc(dateText(b.expires_at)) : "دائم" },
    { label: "الحالة", render: (b) => b.lifted_at ? badge("inactive") : badge("suspended") },
    { label: "التاريخ", render: (b) => esc(dateText(b.created_at)) },
    { label: "إجراء", render: (b) => canManage() && !b.lifted_at
        ? '<button class="btn btn-success btn-xs" data-unban="' + esc(b.id) + '" type="button">رفع الحظر</button>' : "—" }
  ], rows, {
    searchText: (b) => JSON.stringify(b), emptyText: "لا توجد سجلات حظر",
    onDraw: (el) => el.querySelectorAll("[data-unban]").forEach((b) => b.onclick = async () => {
      try { await post("/admin/appgo/bans/" + encodeURIComponent(b.dataset.unban) + "/lift", {}); await bansPage(); }
      catch (e) { fail(e); }
    })
  });
  if ($("banCreate")) $("banCreate").onclick = () => openForm("حظر مستخدم",
    [F("user_id", "معرف المستخدم", "text", { required: true }), F("reason", "السبب", "textarea", { span: true }),
     F("expires_at", "ينتهي في (اختياري)", "datetime")], {},
    async (v) => {
      if (v.expires_at) v.expires_at = new Date(v.expires_at).toISOString(); else delete v.expires_at;
      await post("/admin/appgo/bans", v); toast("تم الحظر"); await bansPage();
    }, "حظر");
}
async function rolesPage() {
  const rows = (await api("/admin/appgo/roles")).roles || [];
  $("content").innerHTML = gridBox("الأدوار والصلاحيات",
    canManage() ? '<button class="btn btn-primary btn-sm" id="roleCreate" type="button"><i class="fa fa-plus"></i> إنشاء دور</button>' : "");
  const fields = [F("name", "الاسم (إنجليزي)", "text", { required: true }), F("label", "الوصف"),
    F("permissions", "الصلاحيات (مفصولة بفواصل)", "textarea", { span: true })];
  const editor = (r) => {
    let perms = [];
    if (r) { try { perms = JSON.parse(r.permissions_json || "[]"); } catch (e) { perms = []; } }
    openForm(r ? "تعديل دور" : "إنشاء دور", fields,
      r ? { name: r.name, label: r.label, permissions: perms.join(", ") } : {},
      async (v) => {
        v.permissions = v.permissions.split(",").map((p) => p.trim()).filter(Boolean);
        await post("/admin/appgo/roles", v); toast("تم الحفظ"); await rolesPage();
      });
  };
  mountGrid($("gridHost"), [
    { label: "الاسم", render: (r) => '<span dir="ltr">' + esc(r.name) + "</span>" },
    { label: "الوصف", render: (r) => esc(r.label || "—") },
    { label: "الصلاحيات", render: (r) => {
        let perms = [];
        try { perms = JSON.parse(r.permissions_json || "[]"); } catch (e) { perms = []; }
        return esc(perms.join("، ") || "—");
      } },
    { label: "إجراءات", render: (r) => canManage()
        ? '<div class="row-actions"><button class="btn btn-default btn-xs" data-role-edit="' + esc(r.id) + '" type="button">تعديل</button>' +
          '<button class="btn btn-danger btn-xs" data-role-del="' + esc(r.id) + '" type="button">حذف</button></div>' : "—" }
  ], rows, {
    searchText: (r) => JSON.stringify(r), emptyText: "لا توجد أدوار",
    onDraw: (el) => {
      el.querySelectorAll("[data-role-edit]").forEach((b) => b.onclick = () => editor(rows.find((r) => r.id === b.dataset.roleEdit)));
      el.querySelectorAll("[data-role-del]").forEach((b) => b.onclick = () =>
        confirmAction("حذف هذا الدور؟", async () => {
          await del("/admin/appgo/roles/" + encodeURIComponent(b.dataset.roleDel));
          await rolesPage();
        }));
    }
  });
  if ($("roleCreate")) $("roleCreate").onclick = () => editor(null);
}
async function adminAccountsPage() {
  if (admin.role !== "owner") {
    $("content").innerHTML = '<div class="alert alert-warning">حسابات مديري اللوحة متاحة لحساب المالك فقط.</div>' + accountBox();
    bindAccountBox();
    return;
  }
  const accounts = (await api("/admin/accounts")).accounts || [];
  $("content").innerHTML = gridBox("حسابات مديري اللوحة",
    '<button class="btn btn-primary btn-sm" id="acctCreate" type="button"><i class="fa fa-plus"></i> إنشاء حساب</button>') + accountBox();
  bindAccountBox();
  mountGrid($("gridHost"), [
    { label: "اسم المستخدم", render: (a) => '<span dir="ltr">' + esc(a.username) + "</span>" },
    { label: "الاسم", render: (a) => esc(a.displayName || "—") },
    { label: "الدور", render: (a) => esc({ owner: "مالك", admin: "مدير", moderator: "مشرف" }[a.role] || a.role) },
    { label: "الحالة", render: (a) => badge(a.status) },
    { label: "جلسات نشطة", render: (a) => fmt(a.activeSessions) },
    { label: "إجراءات", render: (a) => a.role === "owner" ? "—" :
        '<div class="row-actions">' +
        '<button class="btn btn-default btn-xs" data-acct-status="' + esc(a.id) + '" data-next="' + (a.status === "active" ? "disabled" : "active") + '" type="button">' + (a.status === "active" ? "تعطيل" : "تفعيل") + "</button>" +
        '<button class="btn btn-default btn-xs" data-acct-role="' + esc(a.id) + '" data-next="' + (a.role === "admin" ? "moderator" : "admin") + '" type="button">جعله ' + (a.role === "admin" ? "مشرفًا" : "مديرًا") + "</button>" +
        '<button class="btn btn-default btn-xs" data-acct-pass="' + esc(a.id) + '" type="button">كلمة المرور</button>' +
        '<button class="btn btn-danger btn-xs" data-acct-revoke="' + esc(a.id) + '" type="button">إنهاء الجلسات</button></div>' }
  ], accounts, {
    searchText: (a) => [a.username, a.displayName, a.role].join(" "),
    onDraw: (el) => {
      const act = async (path, method, body) => {
        try { await api(path, { method, body: JSON.stringify(body || {}) }); toast("تم التحديث"); await adminAccountsPage(); }
        catch (e) { fail(e); }
      };
      el.querySelectorAll("[data-acct-status]").forEach((b) => b.onclick = () =>
        act("/admin/accounts/" + b.dataset.acctStatus + "/status", "PATCH", { status: b.dataset.next }));
      el.querySelectorAll("[data-acct-role]").forEach((b) => b.onclick = () =>
        act("/admin/accounts/" + b.dataset.acctRole + "/role", "PATCH", { role: b.dataset.next }));
      el.querySelectorAll("[data-acct-revoke]").forEach((b) => b.onclick = () =>
        confirmAction("إنهاء كل جلسات هذا الحساب؟", () => act("/admin/accounts/" + b.dataset.acctRevoke + "/sessions/revoke", "POST", {})));
      el.querySelectorAll("[data-acct-pass]").forEach((b) => b.onclick = () =>
        openForm("تعيين كلمة مرور جديدة", [F("password", "كلمة المرور (10 أحرف على الأقل)", "password", { required: true })], {},
          async (v) => { await post("/admin/accounts/" + b.dataset.acctPass + "/password", v); toast("تم تعيين كلمة المرور"); }));
    }
  });
  $("acctCreate").onclick = () => openForm("إنشاء حساب مدير",
    [F("username", "اسم المستخدم", "text", { required: true }), F("displayName", "الاسم المعروض"),
     F("password", "كلمة المرور (10 أحرف على الأقل)", "password", { required: true }),
     F("role", "الدور", "select", { options: [["moderator", "مشرف"], ["admin", "مدير"]] })],
    { role: "moderator" },
    async (v) => { await post("/admin/accounts", v); toast("تم إنشاء الحساب"); await adminAccountsPage(); }, "إنشاء");
}
function accountBox() {
  return box("حسابي — تغيير كلمة المرور",
    '<div class="form-grid">' +
    fieldHtml(F("currentPassword", "كلمة المرور الحالية", "password"), "") +
    fieldHtml(F("newPassword", "كلمة المرور الجديدة", "password"), "") +
    '</div><button class="btn btn-primary" id="changePassBtn" type="button"><i class="fa fa-key"></i> تغيير كلمة المرور</button>');
}
function bindAccountBox() {
  const btn = $("changePassBtn");
  if (!btn) return;
  btn.onclick = async () => {
    try {
      await post("/admin/auth/change-password", {
        currentPassword: $("fld_currentPassword").value, newPassword: $("fld_newPassword").value
      });
      toast("تم تغيير كلمة المرور");
      $("fld_currentPassword").value = ""; $("fld_newPassword").value = "";
    } catch (e) { fail(e); }
  };
}
async function accountPage() {
  const me = await api("/admin/me");
  admin = me.admin || admin;
  $("content").innerHTML =
    box("الحساب", '<ul class="kv-list">' +
      "<li><span>اسم المستخدم</span><b dir=\"ltr\">" + esc(admin.username) + "</b></li>" +
      "<li><span>الاسم</span><b>" + esc(admin.display_name || "—") + "</b></li>" +
      "<li><span>الدور</span><b>" + esc({ owner: "مالك", admin: "مدير", moderator: "مشرف" }[admin.role] || admin.role) + "</b></li></ul>") +
    accountBox();
  bindAccountBox();
}

// ---------- third party (Agora + Pusher) / chat ----------
async function thirdPartyPage() {
  const a = (await api("/admin/agora/status")).agora || {};
  const configured = a.enabled && a.certificateConfigured && !!a.appId;
  const voiceOn = a.voiceEnabled === true && configured;
  $("content").innerHTML =
    box("Agora — التحكم العام بالصوت",
      '<ul class="kv-list">' +
      "<li><span>حالة الصوت</span><b>" + (voiceOn ? "الصوت يعمل في التطبيق" : "الصوت متوقف في التطبيق") + "</b></li>" +
      "<li><span>App ID</span><b dir=\"ltr\">" + esc(a.appId || "غير مضبوط") + "</b></li>" +
      "<li><span>الشهادة</span><b>" + (a.certificateConfigured ? "مهيأة على الخادم" : "غير مهيأة") + "</b></li></ul>" +
      '<p style="color:var(--text-secondary);font-size:var(--fs-sm)">إعدادات الصوت تُقرأ من أسرار Cloudflare Worker؛ الشهادة لا تُرسل إلى المتصفح.</p>' +
      (canManage() ? '<button class="btn ' + (voiceOn ? "btn-danger" : "btn-success") + '" id="agoraVoiceToggle" type="button"' +
        (!configured && !voiceOn ? " disabled" : "") + ">" + (voiceOn ? "إيقاف الصوت في التطبيق بالكامل" : "تشغيل الصوت في التطبيق بالكامل") + "</button>" : "")) +
    '<div id="googleLoginBox"></div>' +
    box("Pusher — الشات الفوري", '<p style="color:var(--text-secondary);font-size:var(--fs-sm)">مفاتيح Pusher تُدخل من قسم الشات وتُحفظ مشفرة على الخادم.</p>' +
      '<a class="btn btn-primary" href="#/chat-pusher"><i class="fa fa-tower-broadcast"></i> إعدادات Pusher</a>');
  await googleLoginBox();
  const toggle = $("agoraVoiceToggle");
  if (toggle) toggle.onclick = async () => {
    try { await patch("/admin/agora/voice", { enabled: !voiceOn }); await thirdPartyPage(); }
    catch (e) { fail(e); }
  };
}
async function chatStatsPage() {
  const data = await api("/admin/chat/stats");
  const stats = data.stats || {};
  $("content").innerHTML =
    '<div class="small-boxes">' +
    smallBox(stats.conversations, "المحادثات", "fa-comments", "aqua") +
    smallBox(stats.messages, "الرسائل", "fa-message", "green") +
    smallBox(stats.openReports, "بلاغات مفتوحة", "fa-flag", "yellow", "chat-reports") +
    smallBox(stats.pusherConfigured ? 1 : 0, "Pusher مهيأ", "fa-tower-broadcast", "purple", "chat-pusher") +
    "</div>" +
    box("إحصائيات الشات", '<ul class="kv-list">' + Object.entries(stats)
      .filter(([, v]) => typeof v !== "object")
      .map(([k, v]) => "<li><span>" + esc(k) + "</span><b>" + esc(typeof v === "boolean" ? (v ? "نعم" : "لا") : fmt(v)) + "</b></li>").join("") + "</ul>");
}
async function chatReportsPage() {
  const reports = (await api("/admin/chat/reports")).reports || [];
  $("content").innerHTML = gridBox("بلاغات الشات");
  mountGrid($("gridHost"), [
    { label: "المُبلِّغ", render: (r) => esc(r.reporter_name || r.reporterName || "—") },
    { label: "المُبلَّغ عنه", render: (r) => esc(r.reported_name || r.reportedName || "—") },
    { label: "السبب", render: (r) => esc(r.reason || "—") },
    { label: "الحالة", render: (r) => badge(r.status) },
    { label: "التاريخ", render: (r) => esc(dateText(r.created_at || r.createdAt)) },
    { label: "إجراء", render: (r) => canManage() && (r.status === "open" || r.status === "pending")
        ? '<div class="row-actions"><button class="btn btn-success btn-xs" data-report-status="' + esc(r.id) + '" data-next="reviewed" type="button">تمت المراجعة</button>' +
          '<button class="btn btn-danger btn-xs" data-report-status="' + esc(r.id) + '" data-next="dismissed" type="button">رفض</button></div>' : "—" }
  ], reports, {
    searchText: (r) => JSON.stringify(r), emptyText: "لا توجد بلاغات شات",
    onDraw: (el) => el.querySelectorAll("[data-report-status]").forEach((b) => b.onclick = async () => {
      try {
        await patch("/admin/chat/reports/" + encodeURIComponent(b.dataset.reportStatus) + "/status", { status: b.dataset.next });
        await chatReportsPage();
      } catch (e) { fail(e); }
    })
  });
}
async function chatSettingsPage() {
  const settings = (await api("/admin/chat/settings")).settings || {};
  $("content").innerHTML = settingsBox("إعدادات الشات", settings,
    async (next) => { await patch("/admin/chat/settings", { settings: next }); await chatSettingsPage(); });
}
async function chatPusherPage() {
  const data = await api("/admin/chat/pusher");
  const entered = data.entered || (data.pusher && data.pusher.entered) || {};
  const state = (key) => entered[key] ? '<span class="label label-success">مُدخل</span>' : '<span class="label label-danger">غير مُدخل</span>';
  $("content").innerHTML = box("إعدادات Pusher",
    '<ul class="kv-list">' +
    "<li><span>App ID</span><b>" + state("appId") + "</b></li>" +
    "<li><span>Key</span><b>" + state("key") + "</b></li>" +
    "<li><span>Secret</span><b>" + state("secret") + "</b></li>" +
    "<li><span>Cluster</span><b>" + state("cluster") + "</b></li></ul>" +
    (admin.role === "owner"
      ? '<div class="form-grid">' +
        fieldHtml(F("pusherAppId", "App ID"), "") + fieldHtml(F("pusherKey", "Key"), "") +
        fieldHtml(F("pusherSecret", "Secret", "password"), "") + fieldHtml(F("pusherCluster", "Cluster"), "") +
        '</div><div style="display:flex;gap:8px;flex-wrap:wrap">' +
        '<button class="btn btn-primary" id="pusherSave" type="button"><i class="fa fa-floppy-disk"></i> حفظ وتفعيل</button>' +
        '<button class="btn btn-default" id="pusherTest" type="button"><i class="fa fa-plug"></i> اختبار الاتصال</button></div>' +
        '<p style="color:var(--text-muted);font-size:var(--fs-xs)">اترك الحقل فارغًا للإبقاء على القيمة المحفوظة. تُحفظ القيم مشفرة على الخادم ولا تظهر هنا.</p>'
      : '<div class="alert alert-warning">إدخال مفاتيح Pusher متاح لحساب المالك فقط.</div>'));
  if ($("pusherSave")) $("pusherSave").onclick = async () => {
    const body = {};
    const map = { pusherAppId: "appId", pusherKey: "key", pusherSecret: "secret", pusherCluster: "cluster" };
    Object.entries(map).forEach(([id, key]) => {
      const v = $("fld_" + id).value.trim();
      if (v) body[key] = v;
    });
    try { await put("/admin/chat/pusher", body); toast("تم الحفظ والتفعيل تلقائيًا"); await chatPusherPage(); }
    catch (e) { fail(e); }
  };
  if ($("pusherTest")) $("pusherTest").onclick = async () => {
    try { const r = await post("/admin/chat/pusher/test", {}); toast(r.ok ? "الاتصال بـ Pusher ناجح" : "فشل اختبار الاتصال", !r.ok); }
    catch (e) { fail(e); }
  };
}


// ---------- chat 1.21.52 conversations + profile 2.11.47 panel screens ----------
async function chatConversationsPage() {
  const data = await api("/admin/chat/conversations");
  const rows = data.conversations || [];
  $("content").innerHTML = gridBox("محادثات الشات");
  mountGrid($("gridHost"), [
    { label: "المحادثة", render: (r) => esc(r.title || r.members || "محادثة خاصة") },
    { label: "النوع", render: (r) => badge(r.kind) },
    { label: "الأعضاء", render: (r) => fmt(r.memberCount) },
    { label: "الرسائل", render: (r) => fmt(r.messageCount) },
    { label: "آخر نشاط", render: (r) => esc(dateText(r.updatedAt)) }
  ], rows, { searchText: (r) => JSON.stringify(r), emptyText: "لا توجد محادثات" });
}
async function profileAdminPage() {
  const [statsData, reportsData, countriesData, settingsData, topData] = await Promise.all([
    api("/admin/profile/stats").catch((e) => ({ error: e.message, stats: {} })),
    api("/admin/profile/reports").catch(() => ({ reports: [] })),
    api("/admin/profile/countries").catch(() => ({ countries: [] })),
    api("/admin/profile/settings").catch(() => ({ settings: {} })),
    api("/admin/profile/top-followers").catch(() => ({ users: [] }))
  ]);
  const stats = statsData.stats || {};
  const reports = reportsData.reports || [];
  const countries = countriesData.countries || [];
  $("content").innerHTML =
    '<div class="small-boxes">' +
    smallBox(stats.profiles, "الملفات الشخصية", "fa-users", "aqua", "users") +
    smallBox(stats.follows, "المتابعات", "fa-user-plus", "green") +
    smallBox(stats.visitors, "زيارات البروفايل", "fa-eye", "purple") +
    smallBox(stats.blocks, "المحظورون", "fa-ban", "red", "moderation") +
    smallBox(stats.friendRequests, "طلبات صداقة معلقة", "fa-user-clock", "yellow") +
    smallBox(stats.openReports, "بلاغات بروفايل مفتوحة", "fa-flag", "yellow", "profile-reports") +
    "</div>" +
    (statsData.error ? '<div class="alert alert-danger">' + esc(statsData.error) + "</div>" : "") +
    box("أكثر الحسابات متابَعين", (topData.users || []).length
      ? '<div class="table-responsive"><table class="table"><thead><tr><th>المستخدم</th><th>ID</th><th>المتابِعون</th></tr></thead><tbody>' +
        topData.users.map((u) => "<tr><td>" + esc(u.name || "مستخدم") + "</td><td>" + esc(u.userCode || "—") + "</td><td>" + fmt(u.followers) + "</td></tr>").join("") +
        "</tbody></table></div>"
      : '<p style="color:var(--text-muted)">لا توجد بيانات</p>') +
    gridBox("بلاغات البروفايل") +
    settingsBox("إعدادات الملف الشخصي والدولة", settingsData.settings || {},
      async (next) => { await patch("/admin/profile/settings", { settings: next }); await profileAdminPage(); }) +
    (countries.length ? box("الدول", '<div class="table-responsive"><table class="table"><thead><tr><th>الدولة</th><th>الرمز</th><th>المستخدمون</th></tr></thead><tbody>' +
      countries.map((c) => "<tr><td>" + esc(c.name || "—") + "</td><td>" + esc(c.code || "—") + "</td><td>" + fmt(c.users) + "</td></tr>").join("") +
      "</tbody></table></div>") : box("الدول", '<p style="color:var(--text-muted)">لا توجد دول مسجلة بعد</p>'));
  mountGrid($("gridHost"), [
    { label: "المُبلِّغ", render: (r) => esc(r.reporterName || "—") },
    { label: "المُبلَّغ عنه", render: (r) => esc(r.reportedName || "—") },
    { label: "السبب", render: (r) => esc(r.reason || "—") },
    { label: "الحالة", render: (r) => badge(r.status) },
    { label: "التاريخ", render: (r) => esc(dateText(r.createdAt)) },
    { label: "إجراء", render: (r) => canManage() && r.status === "open"
        ? '<div class="row-actions"><button class="btn btn-success btn-xs" data-profile-report="' + esc(r.id) + '" data-next="reviewed" type="button">تمت المراجعة</button>' +
          '<button class="btn btn-danger btn-xs" data-profile-report="' + esc(r.id) + '" data-next="dismissed" type="button">رفض</button></div>' : "—" }
  ], reports, {
    searchText: (r) => JSON.stringify(r), emptyText: "لا توجد بلاغات بروفايل",
    onDraw: (el) => el.querySelectorAll("[data-profile-report]").forEach((b) => b.onclick = async () => {
      try {
        await patch("/admin/profile/reports/" + encodeURIComponent(b.dataset.profileReport) + "/status", { status: b.dataset.next });
        await profileAdminPage();
      } catch (e) { fail(e); }
    })
  });
}

// ---------- levels / store ----------
const LEVEL_BADGE_ART = {"receiver:10": "data:image/png;base64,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", "receiver:20": "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAKAAAAAtCAMAAAAeP5AZAAADAFBMVEV22Jpwt4sAAAB1x5WO16p52aHMl27u/fK3h2/I59Pnt4vWqoaPyKZ2OxF6QxbVpHjXtJCrd1TyxZiFxJv+//+DRxm15sfO9NrY9+SPVy7kqXmIuZXuyaim17iZaEtpl3Cre2TEjXFtq4TjrIXGlIP11q+2lnGESyVtpHu22sTEiVq6hFak5ryqybCZy7D558uT4q+laTjw2MWaYzSJmXOSpXmjbEt7RyS489Bclm3TxaaxpXt9nI+utZF/f3/psn3//3/79tFojmSPqoyC1Z2wqoXL59nq2Mj//7DZ2dbF2sv/f3//zMzXy8f647t1yqCSvKXP5tv+6MaecVioqqq5vbvS5M77472e2bjZu6PTx7bO29DV7eLr1sz//8/+9tV/p5N74KWAPROLp5mTs5qrcT281sbOkVz51rDt1rjx087t3Mj+89Jbi2JcvINbxoF///+NUR6SrqOQuKS6kYKuvqawyra21rag2Le529u53cew2cTXwpvNy7HR1a/R2bbN1tDD28/K5tjZ6M/lvKHozcD127rn58/w58RfpHlriXV8sX1//3+QXUSLj2eqwpymzLi91se94c6q///MmZnSu7fMzJndxrjMzMzQ1L3C3s/T/9P/qqryx5vhy7Xly7bmxaz50J3w2bXr283q1cb36czh7OQA/wAA//8/Pz9Xil93PyB/fwBrhFttkW184p+Zf5mZmWafr6eCsX6/f3+mw7euzru7ycm3zcGp2Lq60sOn4b+64si/6My//7+q/9TDj4HUqqratpHMuJ/ew6/I1L/S3cbF3dLM5czN4tTY7ePT+OPX9+biqo3/v7/ixrjpzbHw0rnu2r/t37/16L//4cz/68/889H//+IAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAABxC1NpAAABAHRSTlP//gD+/v/+//7+/v7+///+/v/+/gL//f7+///+/P7////+/v7//f7//v3+//78z/z///f///////n//v8P/gL/Av3//v//zo8DDf0CBTP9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", "receiver:30": "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAKAAAAAyCAMAAADsvyBXAAADAFBMVEV1Q9YAAACoieesluluPNHRx/W1p+vHuPGRd9KYd+aXh9KJZtX89v3x5/unlthVeMxrR7a6s+95Vc3+/v53Q+Hk2PnIt+fX1PqkidaEWtdPKrZlObVZhc10VbZDGK9nh9KPaOSZiOWHa9WzpcNLaMqWh8hYN62KXOKypdibktm1tMjDqu5PdLmZkuShfOdriOfTxu6Pd9g1WsVURrSOebjs6Ph4PuI2Wrk6YspNV7d1le6llsrs5/rizPhVSMJ3ZMqlh83Oye3Z2fTo5/Zpd9KDarfX1/FaOcSxpbTn5vLp5/JtkdSXh7hMaLhPOpaVpefi2vbq6vJ7aLZyeeS+vfnGt9HUyvHc1vTj3PZRWsbGudrOx9nMy/fc3Nz09vo7Ybp/f/+CRuWTh7Sagturqfrl2fbn2fjp5/b29v0yFo+8xPbR2dXd1/jW0/f4+P89KJFEKpZZLMlbe+V3Z7JnhL2ASduklry5ubnUye3b2e7b4vz/qv/y9PsAAP87EaI7SalcQpBjSZdpUp1/f3+YmLqZlcWki+Srmdm8tdjCtNvNuuz/f/9bkNOAPuKCXryHeMObpN2hf9yyoerBrN/Br+TKytXMyOfc4+Te4ubc4v//1P/18/82D5s4OFUzOpZVVXFUgb13d6p+cbp7fL+RbZGAb76Pf6+WeuCckq2YsOKvlOe1rb23pNi8ttq+stazs+XMmczUqtTGu+fStv3Sw9nLxNrLxt7d2Ova7Oze4+Pd4+Xixv/g2u7i3ffm6t7//6r//9Tq8vYAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAACgDDX6AAABAHRSTlP+AP7+/v7+/v7//v39/v7//v7+A//+0P7+/v7+//76//7+0RD/Ef7//f4Q///+/v/N0f///8///////xG0///+EQwPL///L/8QEE7//v///tBq/f8IEDHNK//9/6sIz/8C/xHRBYmykrL6/TF0q4j8/f//0f///gp5UrQDaAH6/////wIMENHO+8wVAv///xH9/9D/yA5STtz/BkT6Cf8J/w/P+QfRENH//8T/xyrQrAUGjL8ivc+fDi94CUxi+AMGPgAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAZfMqdgAADspJREFUeNqdmYdD23iWx9UlS5YsSxaWMR7bG4+RbQwMxrSBEGoCAZJJb5O26Ztkyk1vO71u7+367V7vvd/9Z/d9P8mVMrv3JoOR+En66PXfM8fvLe4x/HjW3diYj5vmf8Xnl499+OGxarV69uwhyNnqsWPVs9XqMfxH/w71S+sUllVfxdGxV1vnSaLfDlU7V1YPnT277NKD3V4Qbk869wOe/5eNf73aPP8TM05i/qTZPP9Pn/3VwP9XxlvSObFrRfPuR2C8/oH7ZYAuyebVphnf3Hy9Gf+3r0HuAjJ9KbAsyxdJBIH9L7Af+0m4DIvEmtqSWk3pErFLFFX97OSdKnv6gYD486v8j+NXf7y5gqOVlfDs/67/yPRUSzu1aLQkY/y6ogniLvHxBkWtvULTfEtUasH4/A95d8k9ANB9ln/m3ubKW1+Ljt+698Ybb1x9C7/9fPNHJ72KtuhkhguFwnAmM/xlksEiiDEK/UBdPQojFccKhlEwaEWhMMq0rcjy+Pw6797aFxD6eyYev0u/Ls/PX7ny1w/Scjptph/de0yMrw8op3LcbyiZjgbb5i/GYsBzWkteJsqYQK7geeP3Vvhn9wEM+eZXzvDrd6+k5WRS0f9Qh9STafnR3TM8v35e1jhO+o34jFGhB240pmngixmZvoUZA4iyKpvN9RYhtyffMn/h8RU5qWvdoifTjx6v8+tNtZD59elSeG5BEHsiaZQECiw4nXVSW9mqLAdym5CLwrbFt8H41h9fMZUIDx5coNct6kA037jAP4wrWq77puHnLqVKUnQKCuyTGJPe94xWOxmhJsufppsr/JkWoMtyMh29yvNXia8Zh/YI0HDwki/DQQoFBJquV9JXHp6Pey3CbkVJpKzuM6mIzzH6MpGvMwPHQg+U+nTIOTHF8y55zU2mNo74Vt7a4IkXCtxsxv/BvfrTul4sIo84XZpwHANahBIhnnjKxukb7KZS6/79gKlUy2p7KHC0pcBIc10GyMQU2ZPNf+Y3PiDAL5YvNOOPNi8A1HWryMcP580T9I6kPFB8U2rZCoTQoiKDUNZtOzpnOPt5XwRo9PONRhZ2iCrV9gepjeoYNc+T/3GdbMu96fLzpiLH5y/wy0v8f0A7pvwd6I85sCRN3bjxTan9dk4sRoSeadYMm26ViUEfexBKHeVgibivB7Zegqk7fA77qame7J1cgeNxLn9uXLUUxUN65DfjxKfoejHmSJw0NTWVSk11P9aJFYtFJU1GzpVthx4u7knYEaMvhPsAe7XdejdHAKF5Dzblbp07r1qiZQXe+b98HfXWTCcrOlN/amqqW/GRmeGHFdnDa2g7dkwI85uxB5eUzUYOtTdgweCy2WzX3aWsHbpNiv5lxIV0+uQFAJ5tpi2rDkIlKadNz/PUQNehPylU+tHDhxvl8lEmoUJiMRgZK4M10o2vW6IYs3eb2IZ3ZvBZEPoBCY/yQy73rSgMiQ8xaBg5O9tyJ60GIzeXXK56UtUrUEOlYjHCdFApxgq45EYKlx0+PAtpNA6HEhIWkbLNNDwBj0Z7Y4mC3R3OoaY1UVUF+ElM6CdkfJqh+ch36D5sdqWh1WS15hs5dhs82RBgp5MfutyZAVXXRWp8dEtOQ4EWC5DUFNP+xYulBMnqKn6UFp1GGTYrVgJcnFYtuk6x8HoxLtuvQ20hbooOl0GS9i3fR6CgfUHN9PUw+/uqR62mqVJKzebEBTNu0hHjlVKIZATjODTYVEWxqKhJhTqJtJdOIkBgmtSNl7GyMVtK5IcSiaF8fggfpVkCLMTqVjJNgOiPVAYocNm+QmIzwJxTEBig7lN3Bb6obBrfVYEjyx5jKtv6QnjkKUYrpWZEnJj/nDPVsFdUFXJCZrhYmJslrlFuzI78HnQ3NHT8G0QIY3PccKwoJtO0VMF1BwFaOQch4iMCLUv3RUHHr4QIEwsLplebPBUA07LLp4CrTk5aXnxBDwNFokBGpqlyXjICVJOqnJaBK8ADCdG2c7Oz2yMjIwQ4BMChxPbs7GH4fbGu0LskcYWqiJW6KGay2T0AgxySNABR/hVfhwIDWa75VOdg4pqo7exMevG4ZdsadKe/994plbQeAsILa3J64He5NAChESKUAUhHGZYlnMXVsTxJIgHGISaJ0sXDR9uAssoA623AjhYlW5MBuEaNoC9CP7IF8/ooQqqvsSrlZBx75z3dIw3aPhZMZndy34/H1TU7ygOGKKvBHS4dWKIeqjACjLES52j1+thYfmxu7nieER4PCQ8flQpFUSRty3itJAMU+jUYAU6iDPvQoBn3AtgWJjSZBlmZytpAiFNNylkA1OwsfapGC9ARZCUwufinALQUZmGIwgDBt1ocyydKpVJibI4B5o8jTvKliw1JMgCYpMWfwgVFEXy4+R6AcZUcz0eqBMclfVIH6AIpkNVvsiHiGGDlnAKwNY6BMg2yCHB0VXlF5m7D7ayKkuwF5E6PJUrXpkuliYulubnE9vYIbD2UT2w3ypKUESJACi2xXhSFXLbcGyUATDNAFsLWpXj88tYkcao6A2QMmoo0g7ajnAtIc1mpAygRoKYqWzLHvyYrVEa6AbPc4unV0vR0YmysNDGRgBtGTpj4ejkEVBhgkmlQFA0ocFcUw/1lSuIoNjpUZQZbZOFAM1CFWR+DXEydkaznCFA2JK4HUEIxIUCXR68AwCTFJHxeEYsAjJ0uXbuWyNfnTl+cuJaAFyaGCHEbgJyEEqfQ26ghoCLkIv11QdqTMgHqlAaZjeOX/4QwLCiwMMxWZOk1oER1kvmgIdmRD6KHmqLmQauJBHh2nF60B7DsnAZgKT+GEHlxYppUyJIhMvXFRqNsiBEgXos06O9WYJhmqEbR33UfTnb5zy9HFkYh4FCJ0RsgLCjBvE9gWpcPhh1UrGZZJudWI0CFASYVRXAazukEGThfKo2NzUyXWKohQNS8UqOhscRJa0NAbTcg7EMmrhAgnFAn615GLFuTGkUITCQGvmGX39VhfP99nUVxA2nGrOVanYcjKKJ1h3OXzhMgzSGSIaC42Fg8zTwQlKXEzARUmdhmiYacsmFrrISoaqAklX0Aw1p8aWtL1yZJtmBjk6rFWtizOIJH4bHzfhCHBsNE/e67azJVn3bnL4i1v/htAI7LYoUBKqQVKEVDBZ6ZnoD2EoiRmYmZRAdwdbaRK+JdKAUG0XQFgNJuE+Nhl195xYdY1tZkwDqDYHJNE2s1zQYg7D25xgIbiRAJ6NIkLZKpd2htFUR1/FgIWCdXsQJ6KgDr6F1mQPbiHDLMxAQDHBkZYu0CLGyEDosqHE1/hN2AEotiai9J5NrWK8g6sLCGasLMmKEciKY5bi74uaztL9BiHCmUp8P22hAs9U6VfFANpxJhssGjlXo+MQPC0otjc2OlaQBSqh6itmb26zs5Np/ASspOIlUhwdlLgwvxtpiytXXJDENEIMBvofwGrN3yVN/A6+R86m5Mj/GFO1bHKCo/OORy7iEEiS4Wi2IlTDbUoeiJEgAnpktjcwkAllgipEQ9/Ts7p8LOAgupjynuA8i2PZEsLNTQqcgL6E6xuRbRlyIP2mu+VVNraFhtXAtgOvJztt3aqTiGrnz2R9c5bDUfIT3T/AWeCK9nLUoezldKlChQECSIXliYOsPZ2VMVomPeV9GpTxA0J9sNKNH9JcegEkJCXqjTpp+aQUrSIQSY0C5Fv4eHuWhTEt5sOKapJ9GwYu+5NG/CoYqssWaAcrK+Oj3x4hi1qi3AfNizrlYQ66Q+si7wdM2xy+VewHCv5Id8YZPa6lRZm5DtH8iEKrN7zVDQNJn2JPzbS/zKyhXZgpV1NsYLCUtkXwTJzAzjG2FNdT5/IsmyuUI6h1sggoHX2Zx1bk8lRKQyQr20H201O/MiuqK900xNpXbtCocNQzl/4YxLs5kzPH/bC8ifmBIDarySc7Dv3IkuwOP5kfzxEw/afJpWFKgMD2Y744v2FCQTa02J+zbDw+1RETbdUz0zCJyKtscSTeIc7Qfn+C8YoLvhAlAJAZFtAur9YWX0WIlr4BsC38hL+fxLZN6IT9B0tic2suVdA6pot+53AP3WZrg10EKcSlNTXVOSiCvV9uJMTr3D/7sbTrf+h78bD5jVdNpGWoxQTh5/aWR7dpvpjwCPfwc7EVatRUWMtuwa+oQ9+Nhu3fdbgGTm3oFbe/S131BRyonjm1W3PR9cacY9SgvU2BAAVAUlnqhQy78KvHzlT5OMOtQfyMLNYy47uLvKcalhQQin5JF8dxSAWmvg1jXy6Bpz9sno35/j32xPWF1+5fHDh6+99trfyZ5Cm2SLNh3gefAgmTwBST7AEV4hGRU31ouQlHs61eg5Nwr0BYXYM1OlzXps94xkKoyPXmBJyhrmbX7D7YyAz7RmwM/cluUgsJC0VUL8qZnuiEytLfD0HLhIstms3R7edEdg/0iVjXy1XTNpYukN4NAHy+XYn93evH6rCxBW/tnPlv92+W+AaJpBpWJR/0CMqJAoQWnWbVsV1I667hBZdg+w7hwj7B5KFzKZL5lmU/Y5enSwXBw4xx8w5b8nqxW9UkceprYq3HyQbS0dia+o5RpdQ6+9ZqqkwN5pzGgYwsNtlFS317EDujglHX1hcPC5xdr4udC++3xPwv+nmQ5Q+Sp1CKxNUom+54gtNsrlwUHpAEGRGu3NfnC/QoGlmP2vmpJeeOGFwSeeeD7nf0LDVHf/b5rcDf6ZqwM0xmRSIdHrxWKxXtSc8nP379//xTtPHCCDHDbli05HOIfVWAkvdtB177xz//7zhvbJ/Ar/pvv2gd/V3frhrdebrLuuMEQGKhYXF3M7zz/33PODB0qZ5tYkiz2QEFL9wdfp+sCdpf9+0/3iS7+Odd2l9ebJ8QElsEIJgu99oj/1B78F+eVTXzlQnvrqxx9/leSpXbLn8uhPf/zx9waa81X3+vWer4w5fj9Cd3m5+nnTlNPyZQRzvPmrc9653//o5s2bHz399JGnjxw58uSTR1ryZLc8DbmJz5vtM9/+9k06+2Tvuq7lTG59voTIePt67zfa/wd/AFl+cvximAAAAABJRU5ErkJggg==", "receiver:40": "data:image/png;base64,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", "receiver:50": "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAKAAAAAxCAMAAABqK1L5AAADAFBMVEXaRIriQowAAADzt9TzqM38yObSV5Lpd6/naKjth7XyxNr61uz2l8jROXr+9v3WPYb75/bSdprRZpbJRXm1OHLwl7PbeajiPor////0ica1KmLjV5jkZJzVl7XFGF63RnXYaKPUt0vUh6vlW6Tnx1XLWG30eMTOqDXxp7Dpd5v9uuLbqcL319S5VoPWo7zytq/pyWnRqErjtk/xt5XtxbH52O7HG2HdxFHyqJj91/i0FlT31+mzZorOZm7Oh1DMo27Xtjrbtcnoh5jy1tW0lyrQd2zYtpHwl5nt0mj55PGzVnHdWaPtttCwKFvJJ2rPmE37qarwyc795/XNdlXaim3GljLQmmr42Oz659L95fS3SoS5d5PJaFPbutHgOX7lqlTuuWl/f3+xSFesiynXho/RtG7WubvY2Nj/f3//f//jpW71u9j0zOqTTA2zOVe7WlG7ozbEWFPWydD/qv/uvNT/v//wzOP51ev++e3Xqs7awW3/AAD/AP/vosf/qeT2ur/pxNbwwtr5y+L50+f24vH54+7889uZJUqNWAWXZQ+raiOicw25g528prDTlZXcrIbXwZrUxtDmmLv/qtTuqsr2s9PoxdX0y+Hq11z11rrv2M/r0dj/4/P28OL98e59TACfNFWdQmqZZmafcwyZmZmjPzOnQjKnWyS/aEG9cDmqf6q9jqi1lqm+oUC/v7/Dfz7Uf6rDijjMmczQornDs77dtdPbwdHxb8Hgj3nsn13ulWv/n8jttdP3v+Xlwtboz97yzeP30YT037/z1rzx3df12Nb/3e725d3u4cv77d//5vj//7///8z38dn/9ej48uwAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAQUkI6AAABAHRSTlP+/wD+/v7+/v7+/v3+/v7//v7+/v7+/v8C/v7//v7///7//v///////v79/vz//v7////+/c3///4M/rH///////7+Ev///P//D///D/7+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", "receiver:60": "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAKAAAAAzCAMAAAAn4/PyAAADAFBMVEXX0uLc1OLc1+3c3ODZq+6yn9jPsuNlLXPMt9ybaFGyks6nnqqTkK+x2OJMZJCPKdbLpuJkW8WpWbqnnHK1pNjEcr1xWl96iX1pldJ///+kcD6vw969ytrOZ+jAjWI/Pz8xDF82XqR8MMhdXV1yoaG0arS1jD6uus8Af39/AH9fJqJtf6N+oLp/qtSCPXigO7+qf9S0f+W2vLa9wLmyw9D//6rbwp96HLAAAAB5Iq6BHbWCI7WziVRoGJWKN7SOSLT9+PltOZSpeXNwJpaxhWn///+ZSMfIk+bQyNeSNsu4ptO4kU/05/WuV9KwZtDw1/bKZu+pR9PqyfWRV7Czh83VuOmIKc1KA4Swd82WZ7PRqOvJt8/RyM3WxuhbE5CRWJNzNqnHp9PPd+7ruPjhxfFsmNHFWvHcxfG1l9DEltW5VeXJtbWMSZK0lI1Nd6yod7PQh+5GA3mVda+ySOZwRq2pdYq1l2/W1taniI2XV8ejao96I8bOuNZ1R5GGOZakO9bCaNjYyNl1pdfGrLrpqPyTZpK0p625trfKxLSMtejEiNjv59iQp+mMWWurhrXp1tBNaLCMaXHEdtRmirOad2rFllLW1tbnmPt6G8ZsiMuUZFWLqNWme1SvlLGtl+eqqaq7tcrGmonRyfH/f/91qeKTe8+ypunBl2hSFnJiDppxVLCVdouRmdmlanfOtpRaictzR3qAKJaESC+QSnGWaMWTloyjZ7tXSa1XgrF7WGxxiJGqqv+4t83JpXDY2Onl0rs6AHM3a6h2arBvaMV/f3+ViIi9aeXEp4zZuuzS5vX6qv9dKI9UWK9xlbSNiMuQmuS5o5C1qMrRo1PLttPVue7QyNPiiP3o1O02ZpdzOT5vV5Fvdc1/f/+PW1uVhnSOwOy1heG8vLy0vOmsxujIljTNq9Lb2PPP1urT1ebkyvHs1vdZOZJdNq5SdZNae8liK3xqNkZxa5FteZhxc7N5seOZNOKiXY3AjlXZxO/Yxu/QxunT1tr/AP/lyaz51fnl2PTyxEEmAAABAHRSTlNkKanaC9Oi/2X/pQ39Ff//yv///wz/////Av+2/v//BP///wQFA/9wAgL/Dv8G//8G/03/TQP//wD+/////v78/v7//v8B/v4N/v7//v7+/v///v79/f7+/f79/f36/v/+/f/+y///y/z+//7//f/+//7+///+//n9/v7/Df/////M//////7+//79/f///v////////8J//////z//v0G/f8NAv/+/v/+//7////////////9////////Aw3/+v/+//z/Av///836A/7//////w3/p6yu/5X///7/Av////8G/Pn/Cw2HqozS//////7//////////yuUsVAB/wd2Y9AbnAAAEkFJREFUeNqdmQdcG9eWh4fiGjvJS6+vl+19VzMMmpEYJFlYGqEGqqgFIoEoFs2AKcGmGGww4BqMTdzitR2XfW5xi+NeYjtxibNJNr2Xl97bO+fOSAgb523e4YfatG/+p9x77lD0GKbRPK95XvqgWUz/wXBp8d7VKdNkWzXtKls1xm9X7jFql1lg0iu+k1+mvaFZrdEcWa25goUak0+zUqMhH/Zqfkt5p4Qv3vJ66jv333ff/aPtPrTEh8S3UT9cseWBq00+xTvUb2a9rkHKvwg4VcJEUJpK89qf9dnGjQvrurp0kTBaRHeVVeBLBEx3DauoIJsDJcRmz55d4nbj2+zZgUAgEoZNrvC4G995m/72Fs0oxDEAV9H/kXp3auq+vRr6zdTaA94c6wdqK6/2cxzPbzh06JCV/2vNWl89s3TEZhKrLo85rWCiTRexBy6+TdPpizU/Arhq6j9Safe8ejINJEw9cPKenOF1zkY1mJ/jtXXbz24667Ty2r/KrDvLH3po//HjD8WNYPb0lO+sqzOKDjSbPXDhcgq9dwRxLBe/eXJwcNyrFE3V3jPsHs7ZdDYWczitVX6/v+q5eXM3HfKDmGAsp9fruf+nkV191Q89HLdsYkRBJw/btUZghEiJ2N0X3nzjWgqC97958w93vzp33uAr3sm1tW6v1zu8KSfHbndFHODmDWfnzT33HKAyDKNgmZ9oTb6s7OnEMjMJXhZYdb0vCttYFu5Ca3RUuFwBr+XCDymaU2MD/iLt5KuvzAMLDx/weE1g3pxXvBaTyWIJ2Jxrz8GWc2sPV/nJFRXklcU3hQL/FeQX8qpI+iObGCFan50p8xHCLBmwKXEQx4sv6ez2gNtA0bNOxQGnPZ8E+Ju0k+MGN507t26dRGWx2Netc9kt+CVkd63btGneuhVrN/iZZJ443Y8Zw6hBwMyrBayPcnBwBptB7pbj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", "receiver:70": "data:image/png;base64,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", "receiver:80": "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAKAAAAApCAMAAACFrtIPAAADAFBMVEXk3qza5dze4Nvr37LX1dzssafk2LLu7uG/v6uyubW43R3Otpanpwu/v3+7v8S/1L+q//+z3ub/AADgfiD/qlXJvrzQuIv/qv///wDU1H/c4nT66bT41FjyyFDrtjkAAADtuUjqx23w2qn21WvOqUv9++nxiSj899XVtU/15a/Tt2zqqTPz6Mvu1o/VpzXaw2/QlyvywTnViSnnlizly4vYxo/tqUv////ThRjMt4q3pFTRx7DW1tPjuGf55ZTcw1fMysjMqW7V1a7l2s22qHH99rPOlhvHuqu3ly3OmFCymU7shx22trHp6OazhRqtlRP642m2urvXfBn//7WTlguyiSqvmWvZ1JDnfBmKhw/MystvlgSOtwa0p5DW1deqqqvXfSrKnGTZsjva2rb99suQmnKwiUq0uJSu2dLZ2NHU09P//39WmQ5zpAmQiFCIpgm+w8XNy7Tky6Xn2cn27Mc1mKgtmMNKexNTnLFpigaUp26W5/W5s3a15+/HrIrYxZjNxbXHycXW1tn/f3/nmEX20q3941r057j26a7368orps9Uvc9MxuV0egZ/f39rnG1umJB2xK6OmVOatY+7q6elthCsyRe9wrSw1q2y5tTSzZXLxq3UyLjOzMnX08nb18zF6ibR5OfG8/jirGrlzLLt3bD857Lk5M/w6tP687j//8r+9M4uo75QiAtRp6phjHprpJJkzOSafBKCnIGZxMO3dzS+oTCtyY6m1Aev04205Zi34bTVjELTvajWzcLV2nrU2tTkjkHwycngzcL31pP11czk3tTo18Dv6r/k4+H89dAAAH8eZWsA/wAqKio2YU45eXUogJo/s98+w9ZbbQJWfV1VcXFZnS9fnIJDnctcoRpXrspS1NxW2/V/Pz9wbTxheih6liJvrzNvoF1ooKB2vapwv8J6wVRzx9Ns2/l86P1///+LfFSSizWJiGOKpyGLrkadq5aRo6OFtEqdwhGRw3ucxZaawauE3r2Y3fCM4NGwfhS/fz+pfkypjWCymX8Sa8J9AAABAHRSTlPi56OoHAVkYBRb/+T/BP8MA/8B/wZzhQMBBv86/v7+AP7+/v7+///+/v7+//7+/v/+/////v7/Av/9/v38/v7//v79/P78//7+/v///v79//4K/wT///////8O///+qQf///8Hzv////+OzgL//////sr6Z43/////////////yU/KCgL/EP+ozK7/////Av//////////////CA0kaixn//7//gqRRxBTzAhV//////////////////////8RTv9C/wf/DAlNkBSNvAL/AQb/////////Cf////////8E////////////////Av///////w7///////////kE//8K1sBHjAAADF1JREFUeNqVmAVg20gWhl1YPmawLLQtyZKsGGI7ptiOkzjMbdKUadstw21pt9stL90y4y0zMzMcMzMzM/5vZCdunLS51yaWI4306X8wb8YVG4kt8N7wnrOv5q/dpKscx8nynHxe0jTtyr9e0qTUh8PhUHhfvb5y5SV5rajl8/k5sux211m2rahZt5sTOHydhuHWnrIJlYO6uqrhslz5lM3ibXz/Xp7MFbuLn+V9P7/0Vf5aKapwdAEAwRdd+fC6FaGQz+fDrxdLQ8uXP54pA7oZoKWonJtT1WkDjnGNG6g59wRAOszceRv/ShmQX5VvKVzHv8pfbziAnDxHymRMfeg36wZDfX1xWCgU+ve65bvEjKbl54h0C09zKwGCTw2K5TtzRwes4RMEoQpQrgJ0y0X/bfxdDHBkppFPSIXN/DW3b46qAr2pbJqmnK4vrYCAfX3Nza12KLTo0RUlRRDNDE7R0zzNgwoAs6oqisGJZNx0AIUxBfGvZoRYXHZ3fz8B8jOMvKZHjTvwZbdu4WJRzpiiUB8GFZSzu7tbQehbtChkB0AIQLqr1d2qqKoAPlPUq/zEcaLIHQNQIYN8ggPIZbNczRBZ9m/h74oB8Lo9eS0j5iTp+M2vRxVLYAJCv7Av3hfv6uoaGBgYHu62wz7f3D4fCGUGKFhdUJAQ8TZwMzeOh1cQJyHk6hw6BIbOTFDBJ2BAUBQneSk5M+ujzMXeVF6TRVHXJcNIlCyEhZyROSEQpth76Pzz542u3z7Q3WyH2+f2xcP1IJRFvLzdNWjbcDonmpGGBrV8f04WTeRXROcmurzCB0DdlCRNiuiKKnBCWjSpYpiIkzFGzpGweOjuu2O8a2YyD02E9M05XS/ZAQ8AZXKwL97eHu8a3r52dHT0ssu6m8O+uXPbw4EyoMeOh2z4ifSONCgVQLcYjGh+v1mOyrFnshITAF7AUoOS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", "receiver:90": "data:image/png;base64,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", "receiver:100": "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAKAAAAAiCAMAAADvaSLMAAADAFBMVEWepFiknJjo3Ovf1OoeZChilFLlrNvb2qbl1uTd1uQn0Reqld1sZ9qy0JVVESNoYVxnV6Ovrd7YqtXbns/V6GCKVjjnrbCEKTeQHFeZMZOnZ56naJiuorXIjq7itN/j5bMdpR/bbarFYcrboqvZ469UXzh5i5iib1ab2FWpJmyKkjqb0Drd1bNnKk2qY2ONZdG7gqm2suKr33az4p2uytT/AABvH399NcVnV2B3ltJKxTSvL3Omcam6dZmpqX+tzIuzy/n/f3/Le6/Gkrj//38zOyc9Seg7pkYA/wB/AAB//3+0M3e324u90ubDUX3/Var//wCqLG8AAACtMnOYJWSOJlf+/P16JVOucpN3B0jKaJbPh62uRnS1V4qHG0+zZ43Od6WXN2nJWIvUlrb26PCMNVa2SobLdZjVpszR5XD+///sxvSRSbC0Zs/sp8yuVXey6FIMpgnjtM5yOEuVRnCmHWezZm+2hsvQ9XCZWtaaZerStdXoxtl5GkrQ2HTpu+oIlwtxSEylaumyhrPRaaUGhg9rBjKRRVOv2VDTmMfF5VLw2OlyGjV0NzKRZtC26GnJh8rT14vomsV/f3+0WK+vx0rRyXjX+JINmSNxJzJpW02SV22waLDHhXbLp3gWtwySWeaZ2EymXdSs2jfGZ3rVyIjWxOjlpamFO8SZSo+zeGqxeLGviHGqp6qy2Wqw5DnMmHTTpo/MunfUuOfXuenn+rBuaE+SGmyPVFGPaWuQd1GNpmquOpCzeM6plXmst0msxzjKSofU1q/Y+6suhDFYZu5ue1Z6h3KYPK+TU7KSZ7OWifeiJ16mSli0cuW4p3Swt22vx2+z81PEW67HdHDPhozOl5DTvdTQ543/f//lg7Dnl73o54gGeBY2mC9QTNNGVe1BdTJwRDByVDN1WJF2fHh3d5iTVZOKZo6IeHKTilCImW2lVFqpZVinlYK0mOSrpcrCTnnDc9vIhqfQuofYuNvKyOvT2ab/AP//qv/ot+Pju+foyfDm8YQSdigOhyPRW5B7AAABAHRSTlP8/BOo//8Y8GLg//7/8////xth3P/+Bv///yLxEJqQDP////WY/////Cn//FT2BP+WsgUM/wEF/xf//6VxrghpGAJsaAL///8BAgJLj0r/AwH+AP7+/v///v7+/v7+/v3+/f/9/v7//v3/Av3///7+/f////3//v7//v77//3//v/+//7//////v3///7//P7//v4C/v7///////7+//////r/////+P///f/9/wj+/////6j+/////////////P///wj+///////+/f///////f7//////8v+Av/+///////////6///4/P7///////7///+q/wwx/wEDpM+r////pCgEMgAAC4ZJREFUeNq1mHV8U+cax0+SKm2p4+4yufPtbrvb3XZdc6QpR5ITl9KkkpZAjVI3St2BUkqH63AdznAbzhjuOsaQ7T7vSdImpYX9cffrp+mTc86b881j73OKzf92VlKSgVbKu2cXYU0Hi1OP6nnawhKUrGj5udNZE2NjJ06c1qVLl997LpcRrIrWNzxIjTkYs6Eou4ec1asNSXlWGUVKHaKU5n5eZo6SttPa8ui9kyZMHz958uRxs3yDg319/ebW10dHl3OKvCivkCiGU7Z+hjQhQUoQlLU0xOdbLxMmAC4r5ajC7O4bFh40Pjiiz1SxrFYWX+s5ICsL4KbFOgBrlKxKRR8+WlIcE7MxPFuu5A0GQxLjBsjd9/L6XEHaD9j/EAgwOnoSAAKf3xvBn5rED4Mly+bWA99cQ4hXNy+vfmZO6f6VSOXAzx5qJH2w9wHQNyqqlNMWrqxYGGOcOpOmVaxSm14beAacF9sFAGOnTYsd4FkrI4lN/55JH35gjFm4Mby7lTenpS0zRGrbAElK0RfH31c43EECHPqVEuX3gG/ChMmTby8V48ESyXxcLFlWX395rsEH9/GV+OASs4V0B5Tq+Cca33cxSVJSFNJJi3Z4xcL81MUzVSoEGLjcA8IbO3HagNisiQMmZv0yNB0B3rXMnLnYmNu0EcuJNKN1eXUyGdUaUgA04b2uKCmSJEAsS5Aggq1ft84OOEuCP/S9c+eNPvjDpXmzOSbkNUmSKGOWT68QRTsXSgk+KipJgsFpA9wnzXBkztSKpvzmBgDcRFDx6bUeWbFdBgBj1ums6urqLR7pMopg70KQG1Lzczfua1Cb06IK0pADXUKs+B3+Wi+FloLwEnRpXB44kyRZZpmv3+vjAXDcG2L8X29fuHBHIsZ90pSKUNw0K/LVV9USPFjNts9cLi9tWRKWxCRGqtPSDOqji5eMbjJOPTxTtWmTlIIUBBd26RKblZV1+pfqAdVbhsZTFEWAe+mZlcbcjUsWtww2RKUxrDaHkrcCkgCI9wEqiK2SNhek8ciZnKGg4M6unePHjx/30ciRH2XsvLxr1ucjQ0KtitBevUQcCatGfsawZLssZJm0ZRlYP7XComDMZnPL4srRC1MXzdHTyIOUNj596LkzZ7I8PH7++fTE2GqPQAGQzsykE5cYmzZWDm5pMZsZHWuxuAH2xf/xISHtVBB3p2UvH6L13XNimThDBob3ZViWpU+cbGmpbFqY2hDJMDxHkABDxdduO+cB+vkXANxSiwBZvnRKZuJUY1NTakuLmqFZQkW7AlKKjz8kXsDXBopYX3YNbx4swvo8McNtCJY+crQ5VwCcwkNTIlFJxqcHDgVAz79UV5/xTNdSu6GzTOEVAJifX3lEr7BolaoTvNU1B7lfQ/crpVSY1ZHY/KdRJ3mWkBJs4tT8sLCGxPrMQzrCfkelNj7+Tx6enp5btniuiocclivpzEMcAgxbZGG1Wq3lRClNydsASfdoEp1E2XGCaDXbLDfAUgA0dXuaVspwkHXdh4eFnWpI5A5lqhyAyIm115tFnue2LY/XktLdFEtnqlSQg/kVN4GLheQ9yaF0aOUjXIPYcWq1niXckvH5qx2Aph+WRpkRYffwirBTixJVqoGZhPOWVM76H71FgbWB6TL0jmIzBwJgpS1/w0rgo6G4IpUkoHZEoKNpXQeEBBwXTsAPb4hjCJSMBBMnWB0AHhfjkiiDmlexVPiG/GeDE2G/pVknIFm3eLO3aFt6vNBFKYLLpFV3D6fajFgO8PFqNW8lXTzoBshHRDAJhDPUzlhK1RERwgnASUamRgdHC5BV0O77QCMFwLKfTEsNkTwCLMJyw7wPs0Bo0VKOENd5b/7Ke166DH08CUzQhO42GG2p14q0HE3rFahCSJLsCFAPHFKnV9qaizo5zgFoiIjgOU1EshQsDU1rIuLcAWEWUYsAEF9qUOh5PpNL3GeEGO9BLrTY855UKn4EQFEOhZZSSk6vh0Fikc1WMm8lR/OojilEKO0cEDyZnMzCtpCczDkyT2d3LQFECQngUB0REZGUkDAYLLccZvWM2oAdN+FP0xIV+hOhocxi72e2JTdY1UC9QiiT3ZR2FQKcl0PZMxAmMXbPzWabrfmInjnBwzutXP4yQA4cJZXGRWgIByBnB4Q/ailKBFonWAxYboA6nsmLwh6ZTD5P1BaIF2wR8yqNlYk9IJB6joXb9qBqhpdUfVUyB0WconIUzEAVe2PRKVvqPIsCgs2xWkru0mRcI+QS4jiIIriLcRa2zhWQRnFGVyJU3g2Q0zOhPhiOd8NDQtWwv0O2F2FhJYv2QJ3xPNrle2i1844B4HAZbP5aqwKNsnvmVD4zYt0ppVJJQHzlboAd5yAw6HghfkK1uAMiD7YCunsQhtlQHADxH/CQx70jLSyVUhh+wNg8J4fgeIZRzIYGkrMPAc7TAo8FNkEYtfdMNRr3h2ePkRemyAVRLwJMEIJaEMHEOSqAaANkUVWgwHKQgwYpKm/OHTBS3c8LAeJ93sG9+t3/mGEijzanGpfczGE5Ji9vXfns+PRr2IEDAetXWmfXZ+Tl8Rx7Y06lsWJ1Dcz7hXa8DkvYDRB1Fo3gHXWckJQ6RxVDWuqg1UBuJkOLga9R0G7cYvriPwmAj4574SaYcX19v/U2Fhun3rDq6v1u3x637krgtm2enmtuiXqP87vtN6XcmjOnucqIfS94D6VfJ+5z9sEIDUiHiISbCy2F0WjQCbB0yEDkKNp2y7XNEJz6SZ/jAiD+TlnZa73eMYnF3YZUxdhK1tdZubl+ft988/ow0fU1a0QiZH/jt06Xc3PJsaoF12pShNyjnm8xrhGiNXYUaMQGjQalY7JGiCSiRnUj1cVpNMm0UOlgxXHuRcYqDE+7OQBx3GT6Yxn+qD8+ZHNjjM24r252efQE/61bt37wdkBAwAf+W7/z999VXrfqQZXNtuBaEeIiyZdNS05JnaOVc0txHHWMXG6W63JmqfinMiegANm/Py7Z3DjiYHHJrbrZu/zPnv3uO/+3A0TDgO/PZ4MuW1eKTtngiTMcPPh/macIog39ufmQoO+LwWmugID4B/E/ixtHFC8IuFp35cKFoKCz/qJboktB/v5BQYGrVq7en5obkw8pKCd/3f1dximXCcdltGqDao8ntZr74WJTO0D8LfyTYyMaFwQc2C+6tf5qYFDQpYtXr166tOtK0Kr1+7DVGDaqIhUrKqSkv7EIqfLkY3E3E94e8GvTEN8fv/L+xNe35Jhxwf7r2y9eHDZs+8Xt19cceFayuuj79POrh4fX/MaA4F9SqX4shi0Ef96DYp9XfOBh2se7KiYmJhdbIxq2ffuaEbkxNtv+811llKyme01hCvWbOc4+RMmV6qXBuBf+PKBDb+L4K95VubkxxQswzBPLLc4H1tVFhSnCwxT1Uj5U4UTvQdEz4Elzxgx4nRHt0KBDA3VrX7iSJFNSFObHXrDBdQg4/2sQFDT+ypCAquLGxsYR4MmYCmzU+SKZozULDeaFXQZds/bQvb0Tpk+fMAn90wNe9u7du+7evUGDyteCn3bv7oBtBaxaIR+TwkX2lfyAi3G8cw+C+uMIMWBB4+jRFRtGDf2+a9camdwJKEzRZOeSA/7aQdGTpoPGjxfcaHfgjEHlvXsKHB0skstTxoyRWa33+32Ko/p4MSA+/00T3l/iXVxcMep8V0HZ2dljnHK1O1KPFT13jP3yy/fe+xLp9bE7xoJ27NjRs+eKFT06W5QyRsZdHtwXx3uJnXwvAPyr6e9v9vF6a4g3tn5VevyrslZRMndR7Q/IZCkykuw5tlU7d+50WLN79oQxDs53IK2yTtE7NCRY/J/5j1r5XgCI4//9ouwLvP/Xf5AUGEQZGb17R9qlUES+TOiSueNAU0DCK3ozLgNpbmefAPN9lE+w+N2/lZW5QPwPiIr6pJYNnpsAAAAASUVORK5CYII=", "sender:10": "data:image/png;base64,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", "sender:20": "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAKAAAAAzCAMAAAAn4/PyAAADAFBMVEVweZeQmbAAAAB1fKCvuMx4gpuaorh6hKODi6bP1+ejqLu6w9WkrMTk6/ibp8P///9TWXjt9fzDydfb5PNbaIW6yORHTGlibImDipvU1tbEzOTKy82ps72zusmdo7OpqazM0tvR2efT1PFXXoC+vr66u9VXYnvQ2OfEyNKyusfM1eh/f3+JkJ3Q1+WiqbfDyNXO0trGydPM09g4Q1u/v/+2x9TM0tjU5Oezusevt8u6xdK8w9Kt///DytXDydjKyufM0tbP1+ZmbHuqqv+qtbm3ws2529vEy9rR1dowOlF/f/9///+utc7DzOTY4erb5O/M///l5eWUoqqZoba+x9e2wtHL1eLa4uxqcH5/v7+hrLelq7mkq8C6vdK01PTJzeDP1t3a4+nl6e0AAP86RmBVVVWNjaqRkZGcnLCZnK+Sn6eQkaOZmcyZmf+dqrabqr+bp7OapL2fv9+jp7yhrryor8GytrumsLuisby/yNCyzOXFzeDDz+Ta2rba4OTn6/Ph6u///wDn8fgAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAACbpRC8AAABAHRSTlP+/gD//f7+/v79/vz+/v4B///8/f/+//7+CvwJ/i2NBPzODf8FDP+PUpGzAv4rkHbPL3X/BBJLEVXPMUsDkNALk07/A4WJB6gr/wICr8yVzgUOZLptynFK/wRhp7h2CWqmcmUB/wMJBw1QYN0FBRUkQNcIPcqQPGLcugpdpgevQZMBTAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAp4REEAAAC0VJREFUeNq1WQd720gOJUczJIfVJKWIaqsSyb3FcZweJ5t6qZu+vV3vvff75QdghkWyFKct4k+RKJLz9AA8YECDvcKij6Y/DgN5jMXDs8XpZ4exPhrILRYdOVraIEj1Cf1b0QwG4xX4WhE7+M/Vy1cv37y5trb2x+1t7vFjzOPbH+RWnu7xz+Ycnbrss+3tG2sre4+Bhui1AEZRZxyxP10JBolMuL6pax5vlWXnH7XmX+YlySCWX1y7wKLR/qXoGIAbEdit/Qu7A9eyLFMYQmTmd2uWi0wmwfAwmkTjYwButFr430EaDHgXzBTCMBCkgwZ3o1fnvRpC9Lkn5fDUa7n4YOXqw6sP927cvHHjxvYHXHIrM9AE3syml4qJuWbPt/knO6aC2E5vP1tZOcVyL88BGLHOy39fTQfpXnFo5dHzP1iuiQhrdq0GLza8FGa8DxPEos+5TFO5yjoLAYK2rAbBzuPWnVY0/mjU34B/Z7fO/Op2ys0sv9s7gFp4qbA1xHR4atLZWOTi6yAup779VgfCi5Xii62X57g0Fy36BlY6+6gPbIQorzA2eg0dfPnNuU8978nPnjz59M/PLt6CIzvrT0Pz3RHOsfJGQKPPd/rsy+sLAHY6YzYZR507vd2Ady0TZMbqdqXX22pFHdY779tv4MxXoKkZi4LYtsP2F5P969+fAzAas73dVgQqszM874KmZlr+LOsvw8sR6x/27nPH+A6N0Dph+zJjv5wDsNNhXwcYfjtXEh/QCfhTtml5fO3hNfbf9SAkTXw3/hZdo+LSsHl7ZesuFb0ZBi+xva87vWvnPA91GKQslzTQPtNL13ufrKw/RSfPABTgmCOp+nrYROVuBBDvJHi7xw7vaYBRaVAIR39bT6lg2tMaAH4OG88n4y9//Vtz+rZIqCCA+Ft0HBX+IrD4N30/UcifoDuJgne61vR/3//dXQUwGkHQkd26FJ1lk/XUgzrviFmRAsxhY9hjF86Hc1VMiYQp8hwoAcKiNQ0Qa7qTFfjwoxJXu3QzXiTMBxdZ/zoCnGpvItZbSRtWsU5lfRuX53J960fneZW6nDToKByL5yXRKHysCK0pUjMsFdy3TJVpmat6JLgDFs/ypwGF7eG1w86IGePox3fu9JRd6I1GK6kH/YstjjKkEKb/uPCg4Rj1Oe6yAb/k5kzQl+8Bhe9hIYMGDjGJzG1L/YkaBrsCUJjp8AyL+sZjdhFOSTzPg1Zi7Rbg44iviDEo7uoNhhnEITYcnmnUm3O8DGkUeGY1OGvV3LFNXwZxKtMgkByINt0kCFL6pMTMqZUADaf94Ew07hhsdSgHiWpI0/tsPeYhxJ/IibExW0QZh5bFU9nwnRzyVOSbXhwnGqCtCVFNjQbopXEASwFMKJrCSlLABp9yhNrJKhoEvz+5vMOMvV28xHVhadc7v/pA8ikHm2EYFvlMqQxegnMcqpq+H5KvRAlQl2sbvrToZzgm3aGGDDeI/cwFnG6WubBZgf+6MoCwgvWLzFQ/iANdctUYJGAeIMR2sS3bfAqgwGY9LA4QQAi0BuoQhHujTcFkFACDEiCXnmXTHdrAOOUw3sw0PjRMGQc82+RBkJjwaRAHiW/BbwXtralwx1v4n09uB9K4cxkjEDmEjEraHqZYCdAOeaMBCJHEJukIAPQaeBa+aQPAMhwxBuO2WbynhBE+5AGUxxqRqbLXlXHqZiYA9DY/NswEfez7vpU7WXnEsa7APsVgV2OP5wDRQqsSdCYCbACrQH5TOU6d5WO+EDfN5dzFwqIkEQWbGI8ZT2NJHUYtD8aMI9HCTGJKKThzBqDGaEF+e0Zr7xFlCPmYK5Gyc13BpG00iEMCDYg1wFC5mFuiWc9FdgqgDcBSV9DynllqTtOAoEMPk2v5pmFs8rQAqBJZBQ2Gl+cZ4865ZID4LKtY21a9IzS4RGCjQdKjiIGT/AIgDx2jWa/KTB6DhiIoAxqCBLOFagllp5+qXMcTSG0gjyHtAAA4zyx97NBm1WixcwOJWaw2fiVAKm4KYJknQjPom7ZD9wNKmhWZKWIQf38aJ9ZmN4i9allyUAuVDCJAAooHsPGkPCnPpLWMf7LVJFFbcqTQR+XI5QjDDOkLi8qsXexTfqKcNyv4hNLBPICBu0HXRRTFok3CJxOXcjlRzrfaIE4+dcZhJQpzgGO2CrrWddWuDwzZydGEGIKK0qbOGsLnm+BZONKsL+f4ahSDOUAs0MBnmngylu40fylJEwJMUwIIIZm4OcCSQg1wwlZBBgChshCligDWUWMAoPpcJzERTkj4wpwmDEAxFYOemWeh6GLdTXWKqDXddoBS/aFhfKx+gCUEiE4AQk0Iq4nsoEcTY6PfOdiVSmdwzoFBqAESGow/xFcvQtC3oDRQJVG/tlJ2OHIi8oMYXDEUC4p41CmgmMItyzZNQUGKNY4jqWrzY1mmnljgFhTxBcbdqHVtd0AU4vcWZYAoMlblTFPjIw/r+1i8DAaRM4jr03QIBzoO6F0cDyyVkErx4jgdgLolnrW5idRJz6NaXAFYTGugqCa3IYsPsOFx868g7LSPKSH8MgB11pBcmQ6+tUydw1r6Qgh36FbI4C5QbGOtxQkWYQcFRhtWXxeahQD+4jRxrdwq+Hg72ImMqN86GAaem38F0oyk2ZQjvuoUdKYKM1Q1BDtMQZsCTa3GD0KNa8OaAcDkwuFQ5vwMNTGFygzOBMAKIKVFN5HUbSVdHYE5RCvEdG23v5pEBuszdvDN2gASDmgmChsUdtTIIL66DkCUNk8BdIxlPFSvV9pC3C5a+TwSukvfzLsD7Pzgf0HXdz1qTxKKBBfHgknXquALQ4AI+ODKNmycRoYa9I7+9eivzz2uYguVxVatIHKFMJqKIcBOFdOoLy0t1+vLVf70AEjPtRylnI6pVSej/7LNTCgsOqQoM9XGm8hTDFo+AZRyNWqpXV0nenx2cmEouyoKSftonXzDgSTSFz5Vo/ry0vJyfV5X/TpTrOOHmaTHvC0vMgKI+0583RpK+jXUwIQ4ySvuWjcUPtQrOIzcvR08vfVTpE2BKjjEioGtS3Jl9cxGpDfuUatz2GEXb+P6usUKpzprdC9WPRNbJgrK5uwO9zWNRrQUbf5RfNoIYDDcYK3qZKE/Yb/xuKObrHZDZTMZBib20aHGt1TGni3syhShMk6oJE9tmkGiELIhtBYBRIMd7ijanwF4EdQK4o5IREA8JOP4CT6ayu2QIfV8dzM95jsy6ijmsEbxlw8BZmS5Ok6nBE/WRuPx1Gwmundp9EJ6uKUTlMuFSanpE1R+6ydP1om0Y/AtHh7Zr0oUBZsHO2zcmRke7TO2o3feQCKGYv4sSO1LyL8n6ypB8lnp28wqhTOLcJZPN9ldpacR09OtX4zYM6k3ajY6GhVXFWQHuz+B7j1JslgZoy8atc0fwpXj6CNJrLfv8J2V7PbwSdeR8dt+1P87xKF6MGLb+eXFBr2JAJvNfC5kvOWInwZ6MwCLt/CFK3dP/bAfzRkBRxPWfyHTqQGLyMUEfXtS47NLft5skFnckXb+sy2C42ATlcj1VVC++TPqScT2Hp3nGqKqcVTRgDs0dHBTte/v/GBk2suOg/Uwc37+9MrwFDvcXzBEj+5FZ872hgGvDGWM5vLSidNgPzihUC4RmWB1+lt6M1teptemUX3SpFfKXP+nP+mMxv17ix/kXMKq97+bMgWpxh07lv3lpdPfAzt9+oQyXOHE25q6FiAeiczMl8m5CYLov+o5yfXWJ4ydWXl4c21t+3P9BFVM7S/fz7OvmQeoONpYW/kKlu4Uz5kWPsjpjDbUwPUazRtxulQUSayT7nuw2afaSUJP5jt3p5D8HyTdCewdfdLVAAAAAElFTkSuQmCC", "sender:30": "data:image/png;base64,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", "sender:40": "data:image/png;base64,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", "sender:50": "data:image/png;base64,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", "sender:60": "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAKAAAAAzCAMAAAAn4/PyAAADAFBMVEXg3N7YsNbh1dbkrNXc0tff0d6dZFlxYaCXMZfZomjdrNni1rGoobVTK2TEV1jNrqrntta1n65pKjirXcLts7Pt5qfVzq+8nLWvtNZrHJqWTj3kYdPeyHHZzbG4f7ixg2Xif7HOWqfDm7t/f39wZWq3taz//38A//9/f/9//3+DPzi8vMeqxrisw8q80db/AAD/AP//f3/Mrr3//wB4HHQAAAB3JHKFJ3OLNnd2NW751vbyx++2iqt5JYjUmciKNofqxtXypu+CHXWTV4+mV46EJ4XxuO5pFlWORojRqM6vd6ySZ5POnbnvmfDvt9LvhvLpl8x5HYT////xqNLVttHOV871x23TdtD85frReLCMRXjupq92RnLOl7JhDkysaarMZq6sZpTPh7FwJFd5NYZzNlfOaNHwuZDSpLfrl67rppHQhs7xua+vVquVdJTaxterR22wdpe2lbXSeJP1xY/oefHxuXHQStHniM1cFVDPpXLzxK7TppDmiK7LWbTZduasSKyyVW/lmpbv1tHNZpbyyFrw1I/PmGrNycrXauXUmZTX19aoOVWxSozRdXPNobKOZ6fs2KywZ2+sqazQtq7autbWtuXx0nH39vRYEzRqQ1t1WHOQWHCvhJewp8rIWo3KZm/Qqs/PuZfUx6uudmq+vr7ap+LVyJPrxdX619ddCkhjFjx0SJBzZamHKlm0tNbVh5TTtczjetP7qvv2yvSNNVSOZ3mZeaGzh8LFiVHOhmzcheXNnMHYurv/f//lqnDque55J61qOLFrW5t1ZZiVhKysRlawVi/VWuLMybTibOrhfLH51vj79dRYCjlWN1NnWqycQ6iXWFOkOGy2prHGWGnJmMnNxc7ki5voyNRYF21ZNZFbRJWSNq63msbMpMjYy9XrydHu1tHj1sfz5tFXKYpZRapZVKtpDmlxZnaTWrORhZq1aTaqaVC7kWu0yNe2xuPMd07Op8rY2LPS19fT2+LR5PHyuPLyzO/vyPHtxOfvxujq5dbk5tnq5Ofu5vNVGlVaAAABAHRSTlMaXWIcnd/9/v/+2e74//+cmxb//gYLoJT+/////VgE+QX/2AL+VQIBAgL/LhIiZAEBAlUB/gD+//7+/v7+//7+/v7//vr//v/+/v7+lf7+/v//Af3+/v7+/v7+/v7+//7+/v7////+/vz+/v3+/v7+//7+/v7///7+/v7+/v7//v///vr///3+Cv79Cv///5X//f0G/A////3////+/v7//w38/PwE/PzQCP///////v6R/wQN//3+/v/+/ZUPAv/Q//////3///8Z//8M/P////////3/ClD/mP7////+lSoSitf9//////7//f///f37/9UGbej8B1Nyl8eV2g7GNb0DTAAAEYpJREFUeNq9mQdYG1e2xwUYjHsvm7IpW19vmkGjEWojCWlkBpBkVJCsAgYECNOMseklBoNxocUxxQbjFvfe1o43iUtcYzuxHSfuznsvdVM3dZM9944kBLY3zn7fe/9PQlOZn865p9wrAeFXg+C/0MeUzz+/zR9oFQgIoqnJQAju3qu920AYiP8XXW5qHbQvGNhs+v77YeFoY+3nG9cSa2Hjiy/g/f3UNWvWtI0bN27atB07dtycMWPatBkzZixdCkeWLl06I6ClvGBjxk/pD7yGHL15E/49Blh7P6CB+CE8fOq9sytG/ebJcHyogfiX8H/98ssr4bVnly9YUL8gJ6et7Q2TSScFOUCNZaDGRodD+reUeL8eeq2R09C0RR4WfotoMAwF/Jx47S8r1vT19a1fM+rs3SmvCTauFQxb8ec//Skyck0f8H388cdPRUUN/+DYMT0D2ru3pb8/6qmn+vtbWtxulUqF3n+XGPxCcjtZj8ORqZNb3mpt3fVvQwCbMOD69esXLgeNGhX5PQF8ADhnTV8ZANbXl32899fvfdBzYx9DUbau/oP19QsWLMgq6++y2WxarejnSKbVyrC0Mv8R+A9aLUKUSBwmU+2wCUTEEMDfGgThU0cBH2j9wlGjztaOm/PnTz7ZNn30G2VlIwClLKMxqvO90du2Fejt9q78xqyMjKKiooys/qg96AkxSP7HB6WOCWowoP9UyD6wynhEj0Mnp4cJjqxtNwwKkimtxNSz659Ifh60cOHyorY5o7d98sn00aPb2voyQDk5Zd2/Hj562/Qb+/Qt3WU5RUXJycnFLx28uCc1VUiGKOZhCr2GJIVCYfBinhE+ESPrkepocRjRThCTA4AGrLVTz456IkBY1Ff2xhs923p6trWVynlxmQWje6ZP75F0N2aVLl/4PAIc8VFUalwcfpbw52vwN8I7lIhxsx4jF7b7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", "sender:70": "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAKAAAAAvCAMAAABT9zESAAADAFBMVEXs3Kbgq2Hq1d7l2NVhq1OTTjPissXq3aD31uNWiytk2COMJDWpMl2xYleYqSOhoWqRm22yxqbZbI7SpSPZuLHsrdHm2DcojiQ/0QJ/Pz94Gx5/dRdtelV/zXiqf3+9rq60iZm2t8C//7+///+/wMXGXF3/Var/f//MmZnjv9LLv8LhzWzlwL3c4OPLqwoAAAD9/Pm2lw/Qti3w5nG5pA7Zxkzn2WyoiA/o1lTQshP+/v7Iqiz55s/Otm/p2Izz547157CWawHQuE2Xdwrv1822mC26pS7MyMbYwjLu2K7z5VKahAzpyDDlyU6jeQ/NuK7UxbPqyrXSs2Xz6OX9+IjZ1dSxiSeumEzVxm/Lt4rUxZL35tn78nbjzGq6qE25uLXBnRHr1Tfjui/986z689f69vCWhS7c12/mzI22pWvv6OOUpA50mQySeCi4p5LEmi3JqpLq2s315NL96dru5uQylgvPqXPulovst7P759j//dOney22q6fJqE/bxnHutJfvusvzyszy2c/z48/859gvpgaPnAzXlnDLqazRt67Z1o3rppH12NPs2tT21er059RVhgyyhke1o3TGilPUh2jalo7ayK/V1dX4ys7//7NLpRRuphGxmG21tXXPzMz/qqr62Lb06Ob//38YlxAwiwuXhUavOFOzswy+vrve0Vfsi47jvEzu6Of06uj68+6Yk0jNaWbPdG7Ol0zKq2rd0HDllHDxpq3/v7/4yOfv5+Iaeg8tdgMwtwFNeQ5wTAB1VgVzjQiHWwCvQ1a3SGe5UHi3dUiqqqq8smjCR1LOWmnQjYbOqK3Itn/OxZX/f3/xjKjlzLHk1HPv2bDr1M713dLt2dT//wD88er69fH/8+wuagszrTM5xAJaQQBceEtTlwlTvhBKwg1Z4RhoxSVx5zObOWGLbCackTaiLFSymWa9sYnKT2rIelXRnqHIo3/SvZHYwYrewKzXy8jUycnd19fjdpDmgnXpm6f0ncDkxhrqx7Pnzc7u2LTt16z/1/8ajAQWDJ2DAAABAHRSTlOi8WCo///82hn///////8G/////8YO////BP////8GI/H/BAT//wMCBVyoyFr//wD+/v7///7+/v//A/79+P7+/vv+/vv+/v7//P/+///+/fz80/z//f7+/f39zf///f7////+/cv+//7+zv///v7//DJOrhD//P/+jQf+/v3Q//7/zjRt/////A79/w2w+A///gz///0TCgoD////DQYDC0sC//////8I////b7Kx/////8rL//8E+DH/////+/v/+v////8G/////QkOEAL/zsvMUniPAU5xnP////r//////////////wr////7DhHLzCfVKv//////DdInkQn/rsz55QAADORJREFUeNq1mQV8GnkWx2m77n7ubgwzzAwwM0iHGWBCKFCSIAnEtbHGmjTNJk2TJukmqbvL1r3XXtfd3V1vXW5dbuXu3n9mIITQbNvrvn4oM2EGvvye/f8PDZZiDPMf7E9Hz+gKTMeYoYDT6bdZQjzPsyRpYsWDfX2iyBJgJjDiRI2i9VlWMH3caGRGiiDgPSmPh6YtFktEEj5mtjOMyqMZAzj4x4nD/Uv7h0tXPCF4fT6/BDfRoQ4cx8XFhw8vWZgjak/CTPAgKH3eaDbaCEYRLKnVsvIXoK1Wi+TvLp2DzWTSAgL47tKjXfcuXdovfOLz9vv8fkmSbDa/OVhWtnDJjBmfv9eeA6w4eaKEJKkldqQCIj6PiyVxXL4AKCnaWmyTuNzp2Mwn0wAyDDNxeLh16YwZV73fL3i9AsdxAfQQ/BFzcE3fjJ07Dy/OyTkJPvh8gjLqrWMBkYDo7UgcriFZPgSEFgkINyQAmcE744DrsKrAL++dAYCtswUB8cUtIFSEO68CmwBOFlWnnZCBh/Vp+FwESarfFwnJOihrcbEkIA1VwLPg6R9xwj889nUXCNgJfEAlSZaKaEVFhUWSOE4Q/H5/Z+dVd7TniPiJRyHrMurHRKAnIeCIibyl2OZHXkZUGoi6iU//AlNDklmOTRyul+XjbEr+ymaORiUbIM72d7a02w0JH5M4SZInLqDCR++gkIdTXYHjBF3MAeFTy9cjwKaNVbqha9YphMx9G7u76lv9Ml6UR7WBlcsKwUetQDjbXxEO1thVQJOJxB0sPirSyGN5H/jyshKEen05TVOU0UOki1dE6NPtxQYZAMRKA15dGzYfETIrsD2B971+yVZspSngUzTaJueXh7baBMlmMYtuA6klCxQBKSrJ3+Q42WNyjRhBoIdcT9OrzVtsgjB0zUwEOD1X8PonNWHYyu0Ys2H6pNZ6vw3Jt4tnHaAUOXfaNBLqACuXABt6iRcN5Ig3aIdh1Lc/mRQfI6HI2zh/YA+2ktEMlHK+SEQYmg4KrhvEhoT6iK3YZqU9PIvjc4Guurp67jQSTxQpeC2GK6LhJKScNZaThETiBvz/5oMvHgMJuaH5DKNZlstJ1nnz5pXsHWRWPtl0mVQh+ze6C/jIuTcvWLCqufml6mngU5IlwMvWYquVEg0IEWQFZOtdOYYEIcSk48QLUBpCkbdCnuz5OaO5EwHqQyGLjys9674hf8QCzZL2UCwK+Oobrmu+vrd3VbXsZVRqaSt0U9rhNqBMBj691Wp+cwQQdxDaU2EmrSMKEnYPrNdsz+XAaeUUH7JID3/kq6hAzZymCLn73HzDlt7rr3/+5dWrESCuBQlRu9fzuNsALDxkJgCWuZMATdpTYw5Zwr0bNFWQmNbyciCMxcxmc8iCFhtGFXDugi29z//w1XP+uRokhJAjPEY9KhWQGLCogSqBujsCjMcdrj1lxtLFfq7qK81uTph3ZjmseXjeITr4KI3KlJHQIlHAxwt6X3n1tdcUQPA5gbpBnp7mWZTVO2gEGEsCHIk/tB4bz4cjFq/jlGv0DTxUtYcHNFguF7EiQCh7LFJIAVQ+EghfevmcV1b1Ni+YKwMDIA2AUF/R6mgHXQ6AlcmACaN1Ot048WjTxa1EXonJ5yXUKAktxdxHmGYwl/NL88p3UPKyMVMB9LB4gdoZqletat6y+b/XLZATWVZQn5GBAF0UBaFhlcJl9jSAlvEBuQSgDgCJ+HE0uVpDS/Y9ocGqdAIAUgAIXivMyEAEVLx/QZ0+++zTTntu87XPukmUA0aZL6OQQCFIhcrnSYJvnz1NcbYcr4KcihuluJRbQsWWiE6zW9AFBF8kBOsCB1JQJqRGol7cd9HFP3tuc/N1N8uAlMxndMG3gTVEaJ5P4IQgAiSPDRiF7iPHHbQhKjkGZeXgLy5FO3RmSe7eVktYgCwOBASnNxwxxxwOAkmYkQRYUNBR7/Wd9oPNvVuqkwALXawD5XzE54OFIgIcQ5gESMmHJvU5RceSRLyakJDcqCyxhP2agSpdAPZGPm+4MhZjCZcCqHZ9EmdbWmd7X7x2c3OzAmjMQ4BXEGyssiUc9iIBfcGk9VdaF3NIGRPCsY1eE8A1tPICisTE8wig2a/ZXqrLznY6nd5Zte+YecJVmAFhZnQoHwjNzNw13P/itc29zau3QSV00EjBK1wEb66f5fX6nNmzvWtq3IaxWZIMSMu5alL8mXJNMlgKIAGAkmb+XgUwPz/fGzZ3EAgwDwGScgR2hGcPe3/67JZVqy/YBt1EASwkHHeFvfn5TvTFKmvs0PcKxgNUQi2qlpSRWhiPuXEVZJo+nRTIFpy+/PxZtWv2OQoLM6DQEbKCsNPs6Dw6fMZFNyyYtg21EgcPfMaMTFK8q3ZWfv5vs7N9wIcAxy8zNkRiG50CSZccA5CCTbIAC1Zsj04QQMSLAXGNw1VozJAlRF0BrzN3nnG0q/aCaSQ4GAQ0Zulho1NUFwMBQT6O8wUnI770gK54Y4H0KCFSUyQhYII0JUkoS4Wfgz1J06dV4GXkZ5+3ViQKjUZZQhxKgVZsWfpFV2s4Bl3OhJanegSYydaZw17gy+YEc5k9XQSm1sES+Gjl06lolErtNZQSnabUMkNbHn0MdnUMds2egFMOw1m1QTazsNCYl0UjCbV4zsJ7jxw50iev6kkDCJgHGzFCDLb0owj0+cJBuz0tnwwImw7UANQzVOuSS0lJIqlNiJ8wKaKPKBwNSY+ibSfThE3S+ZxKFFaKQAhLljxoJri2bvGBnV1dR5YsrJMzhsrKoj0eDysG62fl/8rprK180+02pF9CWxKtwqY1qb1MjTNbsmyJY9mSBTRFzbbcDQiQWbexVOdUik04CE5GEuop2JHk3PG7z7788qHPF19agIq0NUvv2eUpYoNmL1weECrBv8cDqMZ/PGO5hNcTV0fH8mmJUEjqmSmPPsDJpYFAgMuGqoYkzMwEwjwgrDn93K23337PPXe0G1ATgQD0ZBaxYiziy/5bICAFfwJ46T2Mlk+qEfFTk3og/8EUf0W9PGqx0KNziOdt3dgmZTbThO1GmZwNaVIfZItUQprPOf3H55731tatp7eLFJ0FfBCgJlyEFufMFoTIPrdb7XGk9pQb9AKpbb4KuJwBJweyIQb764OyhIgwKyu05vxbbztv663nt9B5Ml9m5r8BsDLyTm09RANaCH4PaIm9sQb7tQoITm4orfoEFHTWBkXtpTJhBjDZWnde8u7d93TaslD+FiE+U51YVnY1WJk9XQ8+ZXxEzNZ4IeyLE4O35cs/LtVVdXvNIhTAIgXRKrV+8dBn797dZ7FmoPDLzITaaLDb7TU10ECUrd33w2ciHOaSxgfXJwGi/5qalg9JcgVES/qiTE/n0p0PXXLb1vcmwBK6SJ78amVAlByGkxpkHveeqcPatmIlMzLAZBhGnhIympAbdt8O2LUVFe3qWLL/9tffuntJB1tURGjlzTFpcLvdMhxeUPA9yafFDQ6rZnATkzJhhYr4FaYJl8FatDIYRIQT+vbf9vqt+w8fBEAkHSp7Brf7GKXllBluEEMlykArdUa9gnnCX+nnOCFcGayDveXBJQcO7D+wuK6uQFuAfGtHa5fjTF4T4Ro10SLGG2iNWAFuMOSEShrPkufoqVP+9eund3/9156Nj3MVMVFk2brFS/r6Fh8E1ALcrYTeMWvzmFKNBiOjxr6w0fdQ4w9HChCfaP32qTnKUHXszxDYnKfQ89OcFIuh2WpLS4t5l4cnRMW1OCmH34mNVGk0DjDKM32PixhPPBzwgE8zMz6WHgOI/j4ws2k99vi3UkkkHI5UVEAT4kWDwa4Ayu/yndkBFyTPpON8xvQj1STnTrG3d9g0G471OwmylYxadnY/IwS8XoulwhysmXzT5Ml2+5R4dflOM+AsZYw7Ns5GUcjBx7oD4KbAhyyUuMb/qL9BpAdUbcV94Oe9f74sAng3vfDCjTfeeNMttyBK++SEJR0mnSiphLPqeoFHywI060aGg0Tq1aNulu2WyTlmi9T4zDJsBfbdgMyTzEzsR9hjOilSv2bh1W+8UdPe3g5vPMVumALfFf1nkA/hRD1VDxVAlvfIv4PIdMpvBSykXR3cn2PIid8xJSduYjBmjkQ0pc/8Hkv8UDcuoFy7GWxjaVVud/fDH4ZbDh06NNWMbKp5avwp5VA9ke3KvzzyyCN/B7syFApdqVjIPBVenTp16oT4PehEtkMfnvnomaU925t+s2llEt+4gHIkLh+cP3/+issHuh+/cNmiBh0HS/ZvGhva2noaG3LnwL+Gxp62tob4SVtPT+N0XYDjArqGRQ+sXbt20Qdrl1XpdA1rP1j7wCJ45ZsHqnQ9i5a93aPe3Pb2wL/uX3Q/PJYtG7h8HbPpwQeT9cOw/wGk72g4uoAFuAAAAABJRU5ErkJggg==", "sender:80": "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAKAAAAApCAMAAACFrtIPAAADAFBMVEXk3qza5dze4Nvr37LX1dzssafk2LLu7uG/v6uyubW43R3Otpanpwu/v3+7v8S/1L+q//+z3ub/AADgfiD/qlXJvrzQuIv/qv///wDU1H/c4nT66bTquUH51Fjrtjrzx08AAAD+/frtyG7xiSj21G3026jMqUvWtU3rqTP25K3Qlyvy14zViSnzwTnTpjPnliz////WtW3z6MzThRjvqEu3pFTW1tP89db55ZPLt4zPxbLMysjkt2bU1q799rPOlhvOqW63ly20p3LHuqvPmE/shx3k2dDnyoi2trHZxpPp5+azhRqtlRO2urvXfBn65Gj//7WTlguyiSqvmWvnfBmKhw+xmU/MystvlgSOtwa0p5DW1deqqqvXfSrKnGTbxFTY1I3a2rb99suQmnKwiUq0uJSu2dLdw2jZ2NHU09P//39WmQ5zpAmQiFCIpgm+w8XNy7Tn2cn27Mc1mKgtmMNKexNTnLFpigaUp26W5/W15+/HrIrVsT7YxZjNxbXHycXW1tn/f3/nmEX20q3941r057j26a7368orps9Uvc9MxuV0egZ/f39rnG1umJB2xK6OmVOatY+7q6elthC3tHWsyRe9wrSw1q2y5tTSzZXLxq3UyLjOzMnX08nb18zF6ibR5OfG8/jirGrlzLLjyabt3bD857Lk5M/w6tP687j//8r+9M4uo75QiAtRp6phjHprpJJkzOSafBKCnIGZxMO3dzS+oTCtyY6m1Aev04205Zi34bTVjELTvajWzcLV2nrU2tTkjkHwycngzcL31pP11czk3tTo18Dv6r/k4+H89dAAAH8eZWsA/wAqKio2YU45eXUogJo/s98+w9ZbbQJWfV1VcXFZnS9fnIJDnctcoRpXrspS1NxW2/V/Pz9wbTxheih6liJvrzNvoF1ooKB2vapwv8J6wVRzx9Ns2/l86P1///+LfFSSizWJiGOKpyGLrkadq5aRo6OFtEqdwhGRw3ucxZaawauE3r2Y3fCM4NGwfhS/fz+pfkypjWCymX9nA/2+AAABAHRSTlPi56OoHAVkYBRb/+T/BP8MA/8B/wZzhQMBBv86/v7+/gD//v/+/f7+//7+/v///v8C/v3///78/v39/f7+/fv//f7+/v7/+/7+/P79/wr//gT///////8O///+qQf/////B87//////47OAv/////+ymeN/////////////8lPygoC/xD/qMyu/////wL///////////////8IDSRqLGf//v/+CveRRxBTzAhV//////////////////////8RTv9C/wf/DAlNkBSNvAL/AQb/////////Cf////////8E////////////////Av///////w7///////////kE//8K+GX2bgAACvdJREFUeNqtmAV829YWh10YP2aQdW9kgSU5siUnpsSQ2InD2DRNU0raru3K7VthbVfu2m1vjO3W7o2ZmZkeMzMzM55zJcWOYyfd7/W0ceRIV/r0P3DPvZ7QYGi46uh7dl1Lj9xsKoQQUVyUTEqqql7910sb5ZpgMBgI7qkxly69NKmm1GQyuUgUvd5qQ9NkZaHXSzgCX4/D4Na8Y5x7UF1dNFwU3d+inrqV9uymaJ7QnXRG1fvpyCv0iNQqE7wAAIGvdelDq5cEAj6fDz5eyPUvXvxYzAH0MkBDVoiXKMpxA45xFQyoibcEEA9jd9xKX3YA6fJktvk6+gq93rIBibhIisV0s/83q/sCXV1hsEAg8O/Vi68QYqqaXCTgLfh0AwICn7JMcO5MJgecwMdxXBGgWAToFVPRW+mdDHBwupWMS83r6eHb1rcqHL6pqOu6WF+TWwICdnWl0w1aIDD/kSU5mRP0GJzCp/HpPhkAFyqKICwrJSPHA8iNKQj/JowQUqN39fQgIJ1mJVWz1bodvuwwDbhYEGO6wNUEgQqU0zo6GoDQN39+QPMDIQDiXY2OBllROODTBbPIT4QIApkCUEYD+TgbkCxcSCYMEcXoBnpnCACv25lUY0JGkk5e/1qrbHBMQNAv6At3hdvb23t7ewcGOrSgzzeryweEIgPkjHZQEBHhbcDNpIAHr1AOkVTbdBAYJjNOAT4OBiwThDIvJcZmfJS5uCqSVEVBME3JsuI5A8JCjImE8wcx9h684II5Q2s293aktWDTrK5wsAYIRQFeXmvv0zRwOhH0fG2t4tyfiIIO+aWXOJ0U+ADQ1CVJlfKmrHCEA59gxdCFIhWJLWHqwF13hahneiIJmnD1N2ZMM6f5eQAU0cG+cFNTuH1g86qhoaHLL+9IB32zZjUF/Q4gr4UDGvgJ9c7Xyi6gV1iWV6NRnStjhcyY3LDSMUJdrRrdG/J8ZZ2KTuNqwGNaIMgAmYBYX9oH5qwaevz0Y1e+rUPzofnhlRHQD4A1NTXooWIFRcHMR6Mi55Dw7H95UId1XNY45zlHwlj0TRry/MEB5OB5WpgBQkUNNr0XeQIdvWuGHj927PTLO9qxIvpAQnAj4W1AjgG2jgPUdW5qlaYwG1HUo6OvhzydOy2MagQE2RAAzBYQTOvovfLKPw0NrRkYYHnCzsPV/jDEIwAKCNg4Buglywj/f/Ox9Iab6Wr0zWs981ZYki4ICBhsKgUMBtMda9asmjNnzuYL+hDQZ5/nC4B5PVkECOJyJ8SQUFSjoy97PrOiypLyAnoYEtcFZFMcI2wf+P7v/viDb9zzpQchCmcF/MQF9PmBEARUpThmiVvsSsOtskiFnCmbPgQqTXT0fZ7hSJsl3ZyvB8A9gbCGgF4A9Lmm/fqSJ5786cp7zh5g03INA0QXY5LUC3msTrWyG4Pj4w8yvoKiPC+oqqXa8coLkns4TkIxlkrthzoYaWt+KRE3b7xxTyCguQqOAcpLr37qz19duXJOb9rna3IAeQaYMVtbE82W1Tqm4DgcnquqqhIqAKpVzKJwFa/bx6SUEApNKupZvqKtrbmuLpGNZ3K54FgMNgEb/gQzyWlP/fDslasAMMhcjG7k/cFALrMtnkjUNVvN8UqAURewqKjYpwQAUiX40Hl2LFk2bCmgqsJc3BaZBoCMEARkgJzW5QDm4pFPnPlxBqgxQJuCD+Yy8WwWARPxxrFKzZUHtOGKT4FoKu98WgwTPsXxgJwNODj9hkgkAgpmt21bkAMB+WoQyQUMLIjfgICbf9vbwQCh3anG+8i5zBnZq66qizQDnwtYkiIFQCCReKabyrsKWhynIhpB7zrI48djd6d6Qp9cHqmLRBLZlpa5/TmYG7AGEX8YorCpCQCzCPi9AehooMx0aQQBQWJ5wdzLWt6BA0E/nFVJqYfHKQgQduA5MenGnWR72/6DNQEwhoChdw23Ray6urVAmGGA1dCPamEHMH7mOddcurovjHxNYT/yVQNgJnNZy9q1UAEwABXHw5UAXTREcYMwygAFvggwWgIo2oCDoeltkMiRurq6bLweAxkAWR6jizNLAfCqWrsuhkFAnCkA0IxnYUDESmIAKmQqQOZckTl6LEl0MYoungqQhkK7QEK0tS1xk2UaEtrNwdMLADCSXRBkM7PGex1AZVuWASbidgCWSeJiQA5zAEOOsEaaKWrnb5TFYHkXI6DloTREB4fb4GF14ONGk5UE7z6vgYTBXGPLu8+Z1tK/h62dEBDPg4chAlsSCRaAY9NIBUBGBM93ELAxQV7wrs1me5ohlwKmDpwMgHQXnTdcteK00yJtkawr4T6iaNDy9//+4b9v3fpwf+4F3/wuAxtP3g989fFsAhI40diP3btS6OonADoPZfHnqmYxHIugpHAsYUYLEys1NOup0e8gIBB2nvI8pafc/vw6qd5ezHi7vTVa4JFf3bfpm4ce+MlDS56eHzBIdzfwIaB580vNzZAg/bWKbCiF9nliHWRm8c7UwbmAgnMGap/DPhafheHdsQO3v84Awctor66/bl3ChKWC3253iNz33c9+6vMb79543+rZmgzLQoLnOBAQ9bOk4gyuMNXZxjtzh/0beQWLzXQoME8sW93SfkZP3UHPsgFpaObg4PLm5kjL3CsUeE2UybuvW1Qu+fLnNh68e+PXtoBMqB/j4+TMXJhEEq2NRc2+beMfIrjG219w4oXfbCricfnnzDF4PKHNxRA8+SYXEDS8fgVUmrWYJtCsAGE1EImL/nLxzx44/9DFTzzXvY/FH86E8uz/9Pc3gtUW+qzyaVLa3Be3YMUtVpluC6bi1H7aMwZIO2nn8IqdOxOJjML6KSZid8xzzdZffPtbf3vyI4jnZ80YJ89eMhvNzWBSvPg9YQbLuvPmFQGChqHOzgvfsExYq8GDDAMRn7v6H1t/fv4XL35sIfrdbsY4rYGx4bJY4Uq2BU5cRw2AG2hPqAgQ7MKR0HIJZlaOUxDQb1zx40Pnf+HgwXu3KIafNzRjO3jDMB41AG0hYZ1PyX6AeGIIkc8z46ae3bQASOm8D3a+SJeDhLj4r5Wh6zNq77/3Y2D3b5HBvYbW0GCgPWpsx+QggkhKNyyQ8ESs6uBGqVvoh0PjAFFF+oYVz8Rbk9BiY+jKl1y06eubfrS4VgZ/G319DbKhaZqBtQ+qjlh5H+s4Fm4TN7ucPSV0jKCn9u/di3szdDzhvJnDluU599lzE60KVw2EjRdtumgxysnzIKCswPLeQEBRnHwvsEweH5+xNYUAGXIbK88lgPC3U48efRUOzpXyuDfEmVsAD2sjSIcbWooibzec/u8t7FgWyhwhk40lNl8set4zdISWAYRyA3btyAgQsg0ezFQs3ek0E5C49pa2VIuK3mRj8RzuCgvqLacM0h5aFpDOGxkZBCVPpc++9oEzdOyWIVnS6TCLve1cESGZwtiM5EfDz6JNX1LQqnQIvkIsNeMZCDZaAdA1fIHrp0lxWWto/2d7u8YADdz4rq52t8ArGTsNdTPNTAsyg+F+g3HCXEUqDOKEmL5/Qye9bTedCpCe9OJNdOZ5nryQwaLc16CxEjOWbpMZ+hJiNsB2t5lprmF9LZvG9uwR0+/YQOnbQx+iUwNi5e785ZHpnnU7duyImxmzXnhLVm86Vj/OKl6fz+ueA6Mb/tXTEwoVKCYBRMYLT/r0zHd2Hj7831uikoRboWASO5ImN7XyFWrhNiUWXX/S3lDorN1nFSH8D68uXCisXRSkAAAAAElFTkSuQmCC", "sender:90": "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAKAAAAAiCAMAAADvaSLMAAADAFBMVEVdnNnh1OnYruHo1+6UWWHj1uOgppuroWnirJjVrO3h1N7VrOBYcSVrlCOyk8rm0KebapyooK+vsuGooNmryCDSqt9jk67k269hJDdkEo+EL1yiYTrn1Kt2YHBdY5dpzeGcaa+DnR+r0LKjyuTJdODfozvvyGHe0KstUhJXJ1t5i2LEaKp0FX+NMK6pfMqDa8Ktgb7gi1LiuqTw8H9jV2d/f/+NL6+odLq3ktCwwe7/AAD/f3/GdHLlrHI9NikAAP8/SLc+xeh4DptBUsGSM7Sqf3+Zdbq/v3+9w/PJu4X//wDA5RaKLKoAAAB3JZKOMqz9/P2DKZdlJXlVCHaacq2xaMmmV7hxG4eURavKmNaHNpisZrK0dsqzV8foyPLy6PaWVbDNpNh5NYyoSrK3h83GaM/Hd9L///9wd9dmieePh8nKh9VwN3GWZ67Wt+XZp+jnqHCNRZXqt1PxuG2sdrNxaNDr1/HKeJBMSKxuG3fUh4jRtdXoplTmuvBxR5PRmeVOVrRsVFBzV7FniNLQiXNShgePV5Hjl3FcI3RUlwZzRmt/f3+FpwW5ls3Wl3D457M6VMRzmgp0pAiLN2yWuQ+xS8eyhofUlIvUp07RpXXcw+Tlpu9ZFnRwJ1dzNVNxabWVVlKRgbanV5KuaEywZYmxeXjIeKz31peDHqWLV3GtiLTQiDjNiEjThejZtFXmmU3qtYrsxHBcc9t4OKtpSFZsaIxqfeJpiA+LaHGteImsqK/BWs7TpY7PqNT/AP/12KZLBVhYJ4lVNpJX1vJkCHJ0WsdyZU9yd7Roku6LZ82Ph0+Mls+WpNCwdE6qlWrLeUnThqnRllDRudfVtufX17H/f//nnIX/qv8+dwNLPK1SVDZYZ5VVeeJIy+l3KaJ3RK5xVpFvdCx6eEl3fHhyho+TWsSFenGNlWyRquOSt+iIyfaqVaqtana4iGiy2RPFZ5THejbdnDjVkq/Zt2nWtZDMyOvI1Pfjmzrlo9nkt+zvyIboyezr5vM8agxaHFZPF45Wa6w+AAABAHRSTlP/qNoU/mD++vMc2Zr//57x8w4W7v9h/w3/////lv/9/yf//////f5Y//j//wQrcv+Y/wwDFwKlrmirAQL/BP8B//8k/0sMZAQraQH//gD+/v/+/v7+/v7+/v7+/v7//v79/v3+/f/+Av7+/v7//P78//79/v7////////7//79/v///v3+//3////+Av/8//z////////+//z++v79///+//7////8//7///7////7///+/////////v8I//8LAfn///z//////P////78//3///4PrAYC/wP////8//////7//////////v//A//////////7/TH5//+k/6sO//3/j4nZVwAACzxJREFUeNq1lwd402Yax70SsnfYs6wC3bvX3t53lmSZSJZkea8E27Edm4Tsy4aEJJedkJAAgbDXsXehjDLLKFDKlQ1lF8ooq+29sh0wZECfe/r3Y0ufhr+f3vW94q0VTElP18gZWZ+tU1tvJjnL9huNBElhuLQ553RIQcXkyUMqqq//MyZm13ILplMYjG1pDUlJGf2mbh0ro1hak17qkKKo2CuUaQwOtKm5MSb20bLc8Qmffcbj5eXl7bkbFBUVdHfP9JaW8eNzc620MjBWaVZrH/+HeM4cMYahjuxYP8EGE88NmJitxlO39m39Psme1mYkFDqKkVpyzqxataqiOqZ6cvX169djduVIGZ1incG4v84JgH23yrSsRqNJ12f5ApLBgYEfWL0HcFzsJT05Pp4DBL7oD6P+ZhLeieIP3dECfHG22MANgYHBNrXW94EAkBn22h0VP5L3DgAGKZXZJJNa9fnwjKK0MQZCQTHa4pwzoZMrKibHxFRXVlaHVg45kyPFsRqFwdBWZ8/4/kbfvhRry8xM1Li0TwBxVB6GIO9YGdwzBDjuK8Zy4xMSPktIyMu7+OEjJIrPj0SE/OiWllNxNj/EL4jvh/BtatyXUIyKKVagCnqFx09PV3ICQhEHuN+wTqHQMdoB20NWVYJ/q6srCyZVTiooCFkuRbGaGtJg2F9Wf/OGyOGycffRhVJfC8rDTMjgCC2KohiIglBBURyjrPF5CaC8+Lt85E5Q9J6wSOTOoXFZan1sCT99+rwpfoNj5Yz4aWGsUpnO56WXztPAPJk2s2vWgpuL09oM69bVYLilOCdk1WRwb2VlwZcFkyZNCv2KA9TVgJPbyjIWz7/aRtsSlcmZLgb4fADfQK4MtkJAASGRnUlbtTiOUvrEu5d4PADcHSZE/IYeH7iHD9vELVYBYpoSN2pUKR8JpCn0GUI1nZmYzkvXy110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", "sender:100": "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAKAAAAApCAMAAACFrtIPAAADAFBMVEWP5GPZ16WeIincpqTn3ODr1d/erdvi3rTv5t+hZmucomis0Z/cHlve2brK3ZHj2tp5ISR3mWOjG2OXVYWvr67qotZ4Hk9q0lCyubWcspq86JreHeLZtKT9suXmo9Th/3B/Pz99bFF/f/9aoztK4CG/f3+qVaqqqv+q6X+q///QATn/KtTBY1T/f7/Uf9TFiXzJvL7sQsf3V83rOccAAAD+/P7vZs/4p+ftddLSSK7tJvDPJ7LZJ83lJ8/whtXQN6/////RVrXmVbzuNe3xltrYGc315+75VubW1tP52PLNGrPPxbT2SOjXZsns2NHWNs7LysnqG+zlN7z5muLLurD5xuzv59CyVpXRZbfmSbv4uejWd8z6ZuPtqdXxttXYRcjVVsj9d+Pyx8+2Spa3t6/MqLHT1rTIh6+uBDC1JpGQBCy2GZS3NZnUh8jBKpv6h+S4WqOUCE3KyszW1tinGHa6aKe3ubvReLPRmbKTCBSzqJa24tPDSZzDVZrlKL65Rqy4d6eqqqvXlsfU09TiG9n/f3/j1Lv89cxYvDKrd5K6rae+wsXEGZvZ17TZ2tNMxiiQFFCYFWmWh3KIlnepCmutZ5OqhZS6hqawxa3EN5zdpMXHyMXW1tnP5+j/f//0ycn61tHq2M389M/79c91AyN/f39stk+QVnaPZXSXd4KLpWqrDVWuEji6f7qstZaw183FEkjXt7fOy7DR1LXb1c3P5a3wYb3/qv/yu7v2tNXtuM726Mf2/7j7989npjZ3rGl4yE1s2j526ESLEw6VOGuQg12S2GuoEVG7G6W7JqK2M7WxR1Khm4q7lqe6vsG1xXO36LK35u20+Y/MDUjQDrvWCs3eQuPYjsjVmpLZncjetsLaybXNzrfVy8zGy83W1bbU2NbU4NHH9tnE9P//AADqKWfjcbD/qqrurNvzptz/v///vOPgy7zszMf/1azk3tTs1sfv3Mjo5rrt5Mrz6MXv4tzk4uP2+cMAAH8AAP8qKio/bR9aWjRVVXFffDpHmShdUQZKAAABAHRSTlP/G//zEpYWWFf/////nP/Y/////xLM//9b/wv/C0ehCAT/Av//BAMDDAP/Bv8EBv9z/v7+AP/+/v7+//////7+Av7///7//v/8///+//75//7///7+//z//f7//v/8/v/+//r+/v37/f////3//f/+//8Lqv//C/3///7///////8I/M7/Av7L/////v8Mjf/////////+/v///8oK/gIJCWhX/f8C/////////wb///8IT89n//8DCwjTqQm8///////////////8/////////////////8f/zP9uzzFtTkL///8B//8DlKIE0P/KCU2RsP8TitaNlAIBBv//Cf//NUnFHgAAC35JREFUeNq1mAV4G0cWx+U4nCYp87XHTAsa7WpJbFloS7IsWxZYtuWaYw7ZYaa2gQaapknKzMzMdGWmKzNcj+/ezGoFtpw63+Xe99na3dmd/e3/wYDO1GPq1V/37tl72JLSKE/RNOLmpq//JFb71YwZj201U1arJDKesugVV5xwfcrgS6fTcxGi6YDQ2cnzZpq21NBwOi6jGCbAYMsewCGVbUZI+0Vy7AfszStYbDrTRHam/o/s5HPZEl8HBqTRYCgdMwSbrth8UYMiGiVJFK3PJ9ecuXm+zRBPp93N0BEFgDt43kJbeH68gBTF5GxY4xsNiA/lj4EwA8huTId8r7Dnsq+Fm3jS/N7cWDAoe9dcdFS7aLfbXS67KPoXHXVUPxc0GEJzOfyywPoWBQQEPnMEoXHh5fMFhgkclQeIst1gN8Z8U9mJBLBnUjjdFPftZa+eOKXJTG7nbLau+jo6OWeRHwBd6zsFAHxkkdlM13UFbbIGCGyYD3ERy0EDgospTUGLZfTzFhT/dt+NH2FA9tuwOza4NLwPTl7yKvhT6oPB+jKP1e/3i35R6OvraxFEIzD6Gaquq0vGHqaEthazGQMieQQgQpZiwFQNpcUdn0jwPEWICR/0M+p2hMonseeaAPD1Xem4jYvEUq9Mmbk0qcATXBfoRzESiPdQW1/fg92t3W2CZDRW2iWGrqvv4jKAPDYIF9nM83kdy7KMimcIMUUxe71RbyRCJwgfQoMcx43+KGQ7ZTJxsd7pjnEIeaNxHyQJBqzvqqcJn9115LHntV52WmvrlvWisbLyOTtDAWE9gmbhoYcVhU/geJbnNPCWHJ+hqlaOjMnHKOaoLZ5KxeSoGasI8RSLx0GikSoirvbjfftMrK43HbJxuGdvNGpWJECoh/gDwOXLl7v6ultPA/vTpVtcoGBlpZHx1KnNokvwJxKUCrgwBxiRU/v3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", "charge:10": "data:image/png;base64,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", "charge:20": "data:image/png;base64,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", "charge:30": "data:image/png;base64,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", "charge:40": "data:image/png;base64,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", "charge:50": "data:image/png;base64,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", "charge:60": "data:image/png;base64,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", "charge:70": "data:image/png;base64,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", "charge:80": "data:image/png;base64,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", "charge:90": "data:image/png;base64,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", "charge:100": "data:image/png;base64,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"};

async function eventsPage() {
  const data = await api("/admin/events/rounds").catch((e) => ({ error: e.message, rounds: [], rules: [] }));
  const rounds = data.rounds || [];
  const rules = data.rules || [];
  $("content").innerHTML =
    (data.error ? '<div class="alert alert-danger">' + esc(data.error) + "</div>" : "") +
    box("الفعاليات", '<div class="table-responsive"><table class="table"><thead><tr><th>النوع</th><th>العنوان</th><th>البداية</th><th>النهاية</th><th></th></tr></thead><tbody>' +
      rounds.map((r) => "<tr><td>" + esc(r.type) + "</td><td>" + esc(r.title) + "</td><td>" + esc(r.starts_at) + "</td><td>" + esc(r.ends_at) +
        '</td><td><button class="btn btn-danger btn-xs" data-event-del="' + esc(r.id) + '" type="button">حذف</button></td></tr>').join("") +
      "</tbody></table></div>" +
      '<div class="form-grid">' +
      fieldHtml(F("eventType", "النوع"), "") +
      fieldHtml(F("eventTitle", "العنوان"), "") +
      fieldHtml(F("eventSubtitle", "الوصف"), "") +
      fieldHtml(F("eventStarts", "البداية"), "") +
      fieldHtml(F("eventEnds", "النهاية"), "") +
      "</div>" + (canManage() ? '<button class="btn btn-primary" id="eventAdd" type="button">إضافة فعالية</button>' : "")) +
    box("قواعد الفعاليات", '<div class="table-responsive"><table class="table"><thead><tr><th>النوع</th><th>العنوان</th><th>رابط الصفحة</th></tr></thead><tbody>' +
      rules.map((r) => "<tr><td>" + esc(r.type) + "</td><td>" + esc(r.title) + "</td><td>" + esc(r.url) + "</td></tr>").join("") +
      "</tbody></table></div>" +
      '<div class="form-grid">' +
      fieldHtml(F("ruleType", "النوع"), "") +
      fieldHtml(F("ruleTitle", "العنوان"), "") +
      fieldHtml(F("ruleUrl", "رابط الصفحة"), "") +
      fieldHtml(F("ruleText", "القواعد"), "") +
      "</div>" + (canManage() ? '<button class="btn btn-primary" id="ruleSave" type="button">حفظ القواعد</button>' : ""));
  const add = $("eventAdd");
  if (add) add.onclick = async () => {
    try {
      await post("/admin/events/rounds", {
        type: $("fld_eventType").value.trim(), title: $("fld_eventTitle").value.trim(),
        subtitle: $("fld_eventSubtitle").value.trim(),
        starts_at: $("fld_eventStarts").value.trim(), ends_at: $("fld_eventEnds").value.trim()
      });
      toast("تم الحفظ بنجاح"); await eventsPage();
    } catch (e) { fail(e); }
  };
  const save = $("ruleSave");
  if (save) save.onclick = async () => {
    try {
      await post("/admin/general-rols", {
        type: $("fld_ruleType").value.trim(), title: $("fld_ruleTitle").value.trim(),
        url: $("fld_ruleUrl").value.trim(), rules: $("fld_ruleText").value.trim()
      });
      toast("تم الحفظ بنجاح"); await eventsPage();
    } catch (e) { fail(e); }
  };
  document.querySelectorAll("[data-event-del]").forEach((b) => b.onclick = async () => {
    try { await post("/admin/events/rounds/delete", { id: b.dataset.eventDel }); toast("تم الحذف"); await eventsPage(); }
    catch (e) { fail(e); }
  });
}

async function levelsPage() {
  // Levels 2.22.1: wealth (sender, type 2) and charm (receiver,
  // type 1) ladders of tiers the admin adds himself — it installs
  // empty, level 0 with zero exp, level 1 a step above zero (500
  // until changed). The ladder generator defaults are the file's:
  // 100 levels, first exp 500, last exp 50,000,000.
  const [statsData, tiersData, settingsData] = await Promise.all([
    api("/admin/levels/stats").catch((e) => ({ error: e.message })),
    api("/admin/levels/tiers").catch((e) => ({ error: e.message, sender: [], receiver: [] })),
    api("/admin/levels/settings").catch(() => ({ settings: {} }))
  ]);
  const stats = statsData.stats || {};
  const top = stats.topUsers || [];
  const tierTable = (title, rows, type) =>
    box(title, rows.length
      ? '<div class="table-responsive"><table class="table"><thead><tr><th>المستوى</th><th>الاسم</th><th>الخبرة</th><th>أيقونات المستوى</th><th>إجراء</th></tr></thead><tbody>' +
        rows.map((t) => "<tr><td>Lv." + fmt(t.level) + "</td><td>" + esc(t.name || "") + "</td><td>" + fmt(t.exp) +
          "</td><td>" + (t.img && t.img.startsWith("badge:")
            ? '<img src="' + (LEVEL_BADGE_ART[t.img.slice(6)] || "") + '" alt="' + esc(t.img) + '" style="width:70px;height:25px;object-fit:contain">'
            : t.img ? '<img src="' + esc(t.img) + '" alt="" style="width:70px;height:25px;object-fit:contain">' : "—") +
          "</td><td>" + (canManage()
            ? '<label class="btn btn-default btn-xs">رفع صورة<input type="file" accept="image/*" data-tier-upload="' + esc(t.id) + '" style="display:none"></label> ' +
              '<button class="btn btn-danger btn-xs" data-tier-del="' + esc(t.id) + '" type="button">حذف</button>' : "—") +
          "</td></tr>").join("") + "</tbody></table></div>"
      : '<div class="alert alert-info">لا توجد مستويات متاحة — أضف أول مستوى أو شغّل مولّد السلم.</div>') +
    (canManage() ? '<div class="form-grid">' +
      fieldHtml(F("tierLevel" + type, "المستوى", "number"), "") +
      fieldHtml(F("tierExp" + type, "الخبرة", "number"), "") +
      fieldHtml(F("tierName" + type, "الاسم"), "") +
      fieldHtml(F("tierImg" + type, "رابط أيقونة المستوى", "url"), "") +
      '</div><button class="btn btn-primary" data-tier-add="' + type + '" type="button"><i class="fa fa-plus"></i> إضافة مستوى</button>' : "");
  $("content").innerHTML =
    '<div class="small-boxes">' +
    smallBox(stats.users, "مستخدمون لديهم مستوى", "fa-users", "aqua") +
    smallBox(stats.totalSenderExp, "خبرة الثراء", "fa-coins", "green") +
    smallBox(stats.totalReceiverExp, "خبرة الجاذبية", "fa-gem", "purple") +
    smallBox((stats.senderTiers || 0) + (stats.receiverTiers || 0), "شرائح المستويات", "fa-layer-group", "yellow") +
    "</div>" +
    (statsData.error ? '<div class="alert alert-danger">' + esc(statsData.error) + "</div>" : "") +
    (tiersData.error ? '<div class="alert alert-danger">' + esc(tiersData.error) + "</div>" : "") +
    tierTable("الثراء", tiersData.sender || [], 2) +
    tierTable("الجاذبية", tiersData.receiver || [], 1) +
    tierTable("الشحن", tiersData.charge || [], 5) +
    box("مولّد السلم", '<div class="form-grid">' +
      fieldHtml(F("curveLevels", "عدد المستويات", "number"), 100) +
      fieldHtml(F("curveFirst", "خبرة المستوى الأول", "number"), 500) +
      fieldHtml(F("curveLast", "خبرة المستوى الأخير", "number"), 50000000) +
      '</div>' + (canManage() ? '<button class="btn btn-primary" id="seedLadders" type="button">توليد السلمين</button> ' +
        '<button class="btn btn-warning" id="seedLaddersForce" type="button">إعادة توليد (استبدال الحدود)</button>' : "")) +
    box("منح خبرة لمستخدم", '<div class="form-grid">' +
      fieldHtml(F("grantUserId", "معرف المستخدم"), "") +
      fieldHtml(F("grantSenderExp", "خبرة الثراء", "number"), 0) +
      fieldHtml(F("grantReceiverExp", "خبرة الجاذبية", "number"), 0) +
      fieldHtml(F("grantChargeExp", "خبرة الشحن", "number"), 0) +
      '</div>' + (canManage() ? '<button class="btn btn-primary" id="grantSave" type="button"><i class="fa fa-gift"></i> منح</button>' : "")) +
    settingsBox("إعدادات المستويات", settingsData.settings || {},
      async (next) => { await patch("/admin/levels/settings", { settings: next }); await levelsPage(); }) +
    (top.length ? box("أعلى المستخدمين خبرة",
      '<div class="table-responsive"><table class="table"><thead><tr><th>المستخدم</th><th>خبرة الثراء</th><th>مستوى الثراء</th><th>خبرة الجاذبية</th><th>مستوى الجاذبية</th></tr></thead><tbody>' +
      top.map((u) => "<tr><td>" + esc(u.name || u.userId) + "</td><td>" + fmt(u.senderExp) + "</td><td>Lv." + fmt(u.senderLevel) +
        "</td><td>" + fmt(u.receiverExp) + "</td><td>Lv." + fmt(u.receiverLevel) + "</td></tr>").join("") +
      "</tbody></table></div>") : "");
  document.querySelectorAll("[data-tier-add]").forEach((b) => b.onclick = async () => {
    const type = Number(b.dataset.tierAdd);
    try {
      await post("/admin/levels/tiers", {
        type,
        level: Number($("fld_tierLevel" + type).value || 0),
        exp: Number($("fld_tierExp" + type).value || 0),
        name: $("fld_tierName" + type).value.trim(),
        img: $("fld_tierImg" + type).value.trim()
      });
      toast("تم الحفظ بنجاح"); await levelsPage();
    } catch (e) { fail(e); }
  });
  document.querySelectorAll("[data-tier-del]").forEach((b) => b.onclick = async () => {
    try { await del("/admin/levels/tiers/" + encodeURIComponent(b.dataset.tierDel)); toast("تم الحذف"); await levelsPage(); }
    catch (e) { fail(e); }
  });
  document.querySelectorAll("[data-tier-upload]").forEach((input) => input.onchange = async () => {
    const file = input.files && input.files[0];
    if (!file) return;
    const tier = (tiersData.sender || []).concat(tiersData.receiver || [], tiersData.charge || [])
      .find((t) => t.id === input.dataset.tierUpload);
    if (!tier) return;
    try {
      const url = await imageKitUpload(file, "/happy-live/levels");
      await post("/admin/levels/tiers", { id: tier.id, type: tier.type, level: tier.level, exp: tier.exp, name: tier.name || "", img: url });
      toast("تم الحفظ بنجاح"); await levelsPage();
    } catch (e) { fail(e); }
  });
  const seed = async (force) => {
    try {
      await post("/admin/levels/seed-ladders", {
        levels: Number($("fld_curveLevels").value || 100),
        firstExp: Number($("fld_curveFirst").value || 500),
        lastExp: Number($("fld_curveLast").value || 50000000),
        force
      });
      toast("تم الحفظ بنجاح"); await levelsPage();
    } catch (e) { fail(e); }
  };
  if ($("seedLadders")) $("seedLadders").onclick = () => seed(false);
  if ($("seedLaddersForce")) $("seedLaddersForce").onclick = () => seed(true);
  if ($("grantSave")) $("grantSave").onclick = async () => {
    try {
      await post("/admin/levels/grant", {
        userId: $("fld_grantUserId").value.trim(),
        senderExp: Number($("fld_grantSenderExp").value || 0),
        receiverExp: Number($("fld_grantReceiverExp").value || 0),
        chargeExp: Number($("fld_grantChargeExp").value || 0)
      });
      toast("تم منح الخبرة"); await levelsPage();
    } catch (e) { fail(e); }
  };
}
async function storePage() {
  const [statsData, waresData] = await Promise.all([
    api("/admin/mall/stats").catch((e) => ({ error: e.message })),
    api("/admin/mall/wares").catch((e) => ({ error: e.message, wares: [], types: [], settings: {} }))
  ]);
  const stats = statsData.stats || {};
  const wares = waresData.wares || [], types = waresData.types || [];
  $("content").innerHTML =
    '<div class="small-boxes">' +
    smallBox(stats.wares, "المنتجات", "fa-store", "aqua") +
    smallBox(stats.orders, "الطلبات", "fa-cart-shopping", "green") +
    smallBox(stats.revenue, "الإيراد (كوينز)", "fa-coins", "yellow") +
    "</div>" +
    (waresData.error ? '<div class="alert alert-danger">' + esc(waresData.error) + "</div>" : "") +
    gridBox("منتجات المتجر",
      canManage() ? '<button class="btn btn-primary btn-sm" id="wareCreate" type="button"><i class="fa fa-plus"></i> إنشاء منتج</button>' : "") +
    settingsBox("إعدادات المتجر", waresData.settings || {},
      async (next) => { await patch("/admin/mall/settings", { settings: next }); await storePage(); }) +
    box("فئات المتجر", '<div class="form-grid">' +
      fieldHtml(F("mallTypes", "الفئات: 5 فقاعات الدردشة، 4 إطارات، 6 دخول، 28 إطار الملف الشخصي، 12 الوابل (مفصولة بفواصل)", "textarea", { span: true }), types.map((x) => (x && typeof x === "object") ? x.type : x).join(", ")) + "</div>" +
      (canManage() ? '<button class="btn btn-primary" id="mallTypesSave" type="button">حفظ الفئات</button>' : ""));
  const fields = [F("name", "الاسم", "text", { required: true }), F("title", "العنوان"),
    F("type", "الفئة", "select", { options: (types.length ? types : [5, 4, 6, 28, 12]).map((v) => {
      const names = { 5: "فقاعات الدردشة", 4: "إطارات", 6: "دخول", 28: "إطار الملف الشخصي", 12: "الوابل" };
      const value = (v && typeof v === "object") ? v.type : v;
      return [value, names[value] || String(value)];
    }) }),
    F("price", "السعر (كوينز)", "number"), F("expire", "المدة (أيام)", "number"),
    F("image", "رابط الصورة", "url"), F("svg", "رابط SVG", "url"),
    F("vipLevel", "مستوى VIP", "number"), F("sortOrder", "الترتيب", "number"),
    F("enabled", "مفعل", "checkbox")];
  const editor = (w) => openForm(w ? "تعديل منتج" : "إنشاء منتج", fields,
    w ? Object.assign({}, w, { enabled: !!w.enabled }) : { enabled: true },
    async (v) => {
      if (w) await patch("/admin/mall/wares/" + encodeURIComponent(w.id), v);
      else await post("/admin/mall/wares", v);
      toast("تم الحفظ"); await storePage();
    });
  mountGrid($("gridHost"), [
    { label: "الصورة", render: (w) => w.image ? '<img class="thumb" src="' + esc(w.image) + '" alt="">' : "—" },
    { label: "الاسم", render: (w) => esc(w.name || w.title || "—") },
    { label: "الفئة", render: (w) => esc(w.type || "—") },
    { label: "السعر", render: (w) => fmt(w.price) },
    { label: "المدة", render: (w) => fmt(w.expire) + " يوم" },
    { label: "المبيعات", render: (w) => fmt(w.sales) },
    { label: "مفعل", render: (w) => w.enabled ? badge("active") : badge("inactive") },
    { label: "إجراءات", render: (w) => canManage()
        ? '<div class="row-actions"><button class="btn btn-default btn-xs" data-ware-edit="' + esc(w.id) + '" type="button">تعديل</button>' +
          '<button class="btn btn-default btn-xs" data-ware-grant="' + esc(w.id) + '" type="button">منح لمستخدم</button>' +
          '<button class="btn btn-danger btn-xs" data-ware-delete="' + esc(w.id) + '" type="button">حذف</button></div>' : "—" }
  ], wares, {
    searchText: (w) => [w.name, w.title, w.type].join(" "), emptyText: "لا توجد منتجات",
    onDraw: (el) => {
      el.querySelectorAll("[data-ware-edit]").forEach((b) => b.onclick = () => editor(wares.find((w) => w.id === b.dataset.wareEdit)));
      el.querySelectorAll("[data-ware-delete]").forEach((b) => b.onclick = () =>
        confirmAction("حذف هذا المنتج؟", async () => {
          await del("/admin/mall/wares/" + encodeURIComponent(b.dataset.wareDelete));
          await storePage();
        }));
      el.querySelectorAll("[data-ware-grant]").forEach((b) => b.onclick = () =>
        openForm("منح المنتج لمستخدم", [F("userId", "معرف المستخدم", "text", { required: true })], {},
          async (v) => {
            await post("/admin/mall/grant", { userId: v.userId.trim(), wareId: b.dataset.wareGrant });
            toast("تم منح المنتج");
          }, "منح"));
    }
  });
  if ($("wareCreate")) $("wareCreate").onclick = () => editor(null);
  if ($("mallTypesSave")) $("mallTypesSave").onclick = async () => {
    const next = $("fld_mallTypes").value.split(",").map((t) => Number(t.trim())).filter((n) => [5, 4, 6, 28, 12].includes(n)).map((type) => ({ type: type, enabled: 1 }));
    try { await patch("/admin/mall/settings", { types: next }); toast("تم حفظ الفئات"); await storePage(); }
    catch (e) { fail(e); }
  };
}

// ---------- gifts ----------
async function giftsPage() {
  const [data, bannerData, catalog] = await Promise.all([
    api("/admin/gifts/settings"), api("/admin/gifts/banner-settings"), api("/admin/gifts/catalog")
  ]);
  const settings = data.settings || {}, bannerSettings = bannerData.settings || {}, totals = data.totals || {};
  const gifts = catalog.gifts || [];
  const canEdit = admin.role === "owner";
  $("content").innerHTML =
    '<div class="small-boxes">' +
    smallBox(gifts.length, "هدايا الكتالوج", "fa-gift", "aqua") +
    smallBox(totals.totalCoins, "إجمالي كوينز الهدايا", "fa-coins", "green") +
    smallBox(totals.transactions, "عمليات الهدايا", "fa-arrow-right-arrow-left", "yellow") +
    "</div>" +
    '<div class="alert">طلبات السحب والتحويل النقدي مغلقة حاليًا؛ تُدار من قسم الشحن عند تفعيلها.</div>' +
    box("نسب أرباح الهدايا",
      '<div class="form-grid">' +
      fieldHtml(F("giftAppPercent", "نسبة التطبيق %", "number"), settings.appPercent == null ? "" : settings.appPercent) +
      fieldHtml(F("giftRecipientPercent", "نسبة المستلم %", "number"), settings.recipientPercent == null ? "" : settings.recipientPercent) +
      "</div>" + (canEdit
        ? '<button class="btn btn-primary" id="saveGiftSplit" type="button">حفظ نسب الأرباح</button>'
        : '<div class="alert alert-warning">تعديل نسب الأرباح متاح لمالك التطبيق فقط.</div>')) +
    box("البونر العام للهدايا",
      '<div class="form-grid">' +
      fieldHtml(F("giftBannerEnabled", "تفعيل البونر العام", "checkbox"), !!bannerSettings.enabled) +
      '<div class="form-group"><label for="giftBannerMinimum">الحد الأدنى لقيمة الهدية بالكوينز</label>' +
      '<input class="form-control" id="giftBannerMinimum" type="number" min="0" step="1" value="' + Number(bannerSettings.minimumCoins || 0) + '"></div>' +
      "</div><p style=\"color:var(--text-secondary);font-size:var(--fs-sm)\">يُحسب الحد على إجمالي قيمة عملية الإرسال (سعر الهدية × الكمية). اجعل القيمة 0 لإيقاف ظهور البونر.</p>" +
      (canEdit ? '<button class="btn btn-primary" id="saveGiftBanner" type="button">حفظ إعدادات البونر</button>'
        : '<div class="alert alert-warning">تعديل إعدادات البونر متاح لمالك التطبيق فقط.</div>')) +
    box("إنشاء هدية",
      '<form id="giftCreateForm"><div class="form-grid">' +
      fieldHtml(F("newGiftName", "اسم الهدية"), "") +
      fieldHtml(F("newGiftEmoji", "الرمز الاحتياطي"), "🎁") +
      fieldHtml(F("newGiftPrice", "السعر (كوينز)", "number"), 0) +
      fieldHtml(F("newGiftCategory", "التصنيف", "select", { options: [["trending", "رائج"], ["event", "حدث"], ["country", "الدولة"], ["lucky", "حظ"], ["custom", "مخصص"]] }), "trending") +
      fieldHtml(F("newGiftCountry", "رمز الدولة (اختياري)"), "") +
      '<div class="form-group"><label for="newGiftDuration">مدة حركة الهدية بالثواني</label>' +
      '<input class="form-control" id="newGiftDuration" type="number" min="0.1" step="0.1" value="5"></div>' +
      fieldHtml(F("newGiftOrder", "الترتيب", "number"), 0) +
      fieldHtml(F("newGiftMediaType", "نوع الوسائط", "select", { options: [["emoji", "رمز تعبيري"], ["svga", "SVGA"], ["gif", "GIF"], ["pag", "PAG"], ["apng", "APNG"], ["webp", "WebP"]] }), "emoji") +
      fieldHtml(F("newGiftMediaUrl", "رابط ملف الوسائط", "url"), "") +
      '<div class="form-group"><label for="newGiftMediaFile">ملف الحركة (SVGA / GIF / PAG)</label>' +
      '<input class="form-control" id="newGiftMediaFile" type="file" accept=".svga,.gif,.pag"></div>' +
      '<div class="form-group"><label for="newGiftThumbnailFile">الصورة الثابتة</label>' +
      '<input class="form-control" id="newGiftThumbnailFile" type="file" accept="image/png,image/jpeg,image/webp"></div>' +
      '<div class="form-group"><label for="newGiftSoundFile">صوت الهدية MP3</label>' +
      '<input class="form-control" id="newGiftSoundFile" type="file" accept=".mp3,audio/mpeg"></div>' +
      fieldHtml(F("newGiftStarts", "يبدأ في (بتوقيت السعودية)", "datetime"), "") +
      fieldHtml(F("newGiftEnds", "ينتهي في (بتوقيت السعودية)", "datetime"), "") +
      "</div>" + (canManage()
        ? '<button class="btn btn-primary" id="giftCreateBtn" type="submit"><i class="fa fa-plus"></i> إنشاء الهدية</button>'
        : "") + "</form>") +
    gridBox("كتالوج الهدايا");
  if ($("saveGiftSplit")) $("saveGiftSplit").onclick = async () => {
    try {
      await patch("/admin/gifts/settings", {
        appPercent: Number($("fld_giftAppPercent").value),
        recipientPercent: Number($("fld_giftRecipientPercent").value)
      });
      toast("تم حفظ النسب. ستُطبق على المعاملات الجديدة");
    } catch (e) { fail(e); }
  };
  if ($("saveGiftBanner")) $("saveGiftBanner").onclick = async () => {
    try {
      await patch("/admin/gifts/banner-settings", {
        enabled: $("fld_giftBannerEnabled").checked,
        minimumCoins: Number($("giftBannerMinimum").value || 0)
      });
      toast("تم حفظ إعدادات البونر العام");
    } catch (e) { fail(e); }
  };
  const createForm = $("giftCreateForm");
  if (createForm) createForm.onsubmit = async (e) => {
    e.preventDefault();
    const btn = $("giftCreateBtn"); if (btn) btn.disabled = true;
    try {
      const durationSeconds = Number($("newGiftDuration").value);
      if (!Number.isFinite(durationSeconds) || durationSeconds <= 0) throw Error("مدة حركة الهدية غير صالحة");
      let mediaType = $("fld_newGiftMediaType").value;
      let mediaUrl = $("fld_newGiftMediaUrl").value.trim() || null;
      const mediaFile = $("newGiftMediaFile").files[0];
      if (mediaFile) {
        const uploaded = await uploadGiftMedia(mediaFile);
        mediaUrl = uploaded.url; mediaType = uploaded.type;
      }
      const thumbFile = $("newGiftThumbnailFile").files[0];
      const thumbnailUrl = thumbFile ? await imageKitUpload(thumbFile, "/happy-live/gift-thumbnails") : null;
      const soundFile = $("newGiftSoundFile").files[0];
      const soundUrl = soundFile ? await uploadGiftSound(soundFile) : null;
      const startsAt = $("fld_newGiftStarts").value ? new Date($("fld_newGiftStarts").value).toISOString() : null;
      const endsAt = $("fld_newGiftEnds").value ? new Date($("fld_newGiftEnds").value).toISOString() : null;
      await post("/admin/gifts/catalog", {
        name: $("fld_newGiftName").value.trim(),
        iconEmoji: $("fld_newGiftEmoji").value.trim() || "🎁",
        mediaType, mediaUrl, thumbnailUrl, soundUrl, durationSeconds,
        coinPrice: Number($("fld_newGiftPrice").value || 0),
        sortOrder: Number($("fld_newGiftOrder").value || 0),
        isActive: true,
        category: $("fld_newGiftCategory").value,
        countryCode: $("fld_newGiftCountry").value.trim() || null,
        startsAt, endsAt
      });
      toast("تم إنشاء الهدية");
      await giftsPage();
    } catch (err) { fail(err); if (btn) btn.disabled = false; }
  };
  mountGrid($("gridHost"), [
    { label: "الهدية", render: (g) => (g.thumbnailUrl
        ? '<img class="thumb" src="' + esc(g.thumbnailUrl) + '" alt=""> '
        : '<span style="font-size:22px">' + esc(g.iconEmoji || "🎁") + "</span> ") +
        "<b>" + esc(g.name) + '</b><div style="color:var(--text-muted);font-size:var(--fs-xs)">' + esc(g.mediaType || "emoji") +
        (g.mediaType === "svga" && g.mediaUrl ? ' · <a href="' + esc(g.mediaUrl) + '" target="_blank" rel="noopener">عرض SVGA</a>' : "") + "</div>" },
    { label: "السعر", render: (g) => fmt(g.coinPrice) + " عملة" },
    { label: "التصنيف", render: (g) => esc({ event: "حدث", trending: "رائج", country: "الدولة", lucky: "حظ", custom: "مخصص" }[g.category] || g.category || "رائج") },
    { label: "الدولة", render: (g) => esc(g.countryCode || "—") },
    { label: "المدة", render: (g) => fmt(g.durationSeconds || 5) + " ثانية" },
    { label: "الحالة", render: (g) => (Number(g.isActive) === 1 || g.isActive === true) ? badge("active") : badge("inactive") },
    { label: "إجراءات", render: (g) => canManage()
        ? '<div class="row-actions"><button class="btn btn-default btn-xs" data-gift-edit="' + esc(g.id) + '" type="button">تعديل</button>' +
          '<button class="btn btn-default btn-xs" data-gift-toggle="' + esc(g.id) + '" data-active="' + ((Number(g.isActive) === 1 || g.isActive === true) ? "1" : "0") + '" type="button">' +
          ((Number(g.isActive) === 1 || g.isActive === true) ? "تعطيل" : "تفعيل") + "</button></div>" : "—" }
  ], gifts, {
    searchText: (g) => [g.name, g.category].join(" "), emptyText: "لا توجد هدايا في الكتالوج",
    onDraw: (el) => {
      el.querySelectorAll("[data-gift-edit]").forEach((b) => b.onclick = () => {
        const gift = gifts.find((x) => x.id === b.dataset.giftEdit);
        openForm("تعديل هدية",
          [F("name", "اسم الهدية", "text", { required: true }), F("iconEmoji", "الرمز الاحتياطي"),
           F("coinPrice", "السعر (كوينز)", "number"), F("durationSeconds", "مدة الحركة بالثواني", "number"),
           F("mediaType", "نوع الوسائط", "select", { options: [["emoji", "رمز تعبيري"], ["svga", "SVGA"], ["gif", "GIF"], ["pag", "PAG"], ["apng", "APNG"], ["webp", "WebP"]] }),
           F("mediaUrl", "رابط ملف الوسائط", "url"), F("sortOrder", "الترتيب", "number")],
          gift,
          async (v) => {
            await patch("/admin/gifts/catalog/" + encodeURIComponent(gift.id), v);
            toast("تم الحفظ"); await giftsPage();
          });
      });
      el.querySelectorAll("[data-gift-toggle]").forEach((b) => b.onclick = async () => {
        const active = b.dataset.active === "1";
        try {
          if (active) await del("/admin/gifts/catalog/" + encodeURIComponent(b.dataset.giftToggle));
          else await patch("/admin/gifts/catalog/" + encodeURIComponent(b.dataset.giftToggle), { isActive: true });
          await giftsPage();
        } catch (e) { fail(e); }
      });
    }
  });
}
async function giftCustomPage() {
  const rows = (await api("/admin/gifts/custom-requests")).requests || [];
  $("content").innerHTML =
    '<div class="alert">راجع طلبات المستخدمين، وعند الموافقة تُنشأ الهدية تلقائيًا في تصنيف «مخصص».</div>' +
    '<div class="box"><div class="box-header"><h3 class="box-title">طلبات الهدايا المخصصة</h3></div><div class="box-body">' +
    '<div class="table-responsive"><table class="table"><thead><tr><th>المستخدم</th><th>اسم الهدية المقترح</th><th>الوصف</th><th>الحالة</th><th>تاريخ الطلب</th><th>الإجراء</th></tr></thead>' +
    '<tbody id="giftCustomRequestRows">' +
    (rows.length ? rows.map((r) => "<tr><td>" + esc(r.displayName || r.userName || r.user_name || "—") + "</td><td>" +
      esc(r.giftName || r.name || "—") + "</td><td>" + esc(String(r.description || "").slice(0, 100)) + "</td><td>" + badge(r.status) +
      "</td><td>" + esc(dateText(r.createdAt || r.created_at)) + "</td><td>" +
      (canManage() && (r.status === "open" || r.status === "pending")
        ? '<div class="row-actions"><button class="btn btn-success btn-xs" data-custom-approve="' + esc(r.id) + '" type="button">اعتماد وإنشاء</button>' +
          '<button class="btn btn-danger btn-xs" data-custom-reject="' + esc(r.id) + '" type="button">رفض</button></div>' : "—") +
      "</td></tr>").join("")
      : '<tr><td colspan="6" style="text-align:center;color:var(--text-muted)">لا توجد طلبات هدايا مخصصة</td></tr>') +
    "</tbody></table></div></div></div>";
  document.querySelectorAll("[data-custom-approve]").forEach((b) => b.onclick = () =>
    openForm("اعتماد وإنشاء الهدية",
      [F("iconEmoji", "الرمز الاحتياطي"), F("coinPrice", "السعر (كوينز)", "number")], { iconEmoji: "🎁" },
      async (v) => {
        await patch("/admin/gifts/custom-requests/" + encodeURIComponent(b.dataset.customApprove),
          { status: "approved", iconEmoji: v.iconEmoji, coinPrice: v.coinPrice });
        toast("تم اعتماد الطلب وإنشاء الهدية");
        await giftCustomPage();
      }, "اعتماد وإنشاء"));
  document.querySelectorAll("[data-custom-reject]").forEach((b) => b.onclick = () =>
    openForm("رفض الطلب", [F("adminNote", "ملاحظة الإدارة", "textarea", { span: true })], {},
      async (v) => {
        await patch("/admin/gifts/custom-requests/" + encodeURIComponent(b.dataset.customReject),
          { status: "rejected", adminNote: v.adminNote });
        await giftCustomPage();
      }, "رفض"));
}

// ---------- PK / mic style / app theme ----------
async function pkPage() {
  const s = (await api("/admin/pk/settings")).settings || {};
  const durations = Array.isArray(s.durationOptions) ? s.durationOptions : [5, 15, 30, 120];
  $("content").innerHTML = box("تحكم PK",
    '<div class="form-grid">' +
    fieldHtml(F("pkEnabled", "تفعيل PK", "checkbox"), !!s.enabled) +
    fieldHtml(F("pkTitle", "عنوان التحدي"), s.challengeTitle || "") +
    fieldHtml(F("pkShowTitle", "إظهار العنوان", "checkbox"), s.showChallengeTitle !== false) +
    fieldHtml(F("pkShowStart", "إظهار نص البدء", "checkbox"), s.showStartText !== false) +
    fieldHtml(F("pkShowTimer", "إظهار المؤقت", "checkbox"), s.showTimer !== false) +
    fieldHtml(F("pkDefaultDuration", "المدة الافتراضية (دقائق)", "number"), s.defaultDurationMinutes || 15) +
    fieldHtml(F("pkDurations", "خيارات المدة (دقائق، مفصولة بفواصل)"), durations.join(", ")) +
    fieldHtml(F("pkRadius", "انحناء الزوايا", "number"), s.squareRadius == null ? 16 : s.squareRadius) +
    fieldHtml(F("pkSquareWidth", "عرض المربع %", "number"), s.squareWidthPercent == null ? 100 : s.squareWidthPercent) +
    fieldHtml(F("pkSquareHeight", "ارتفاع المربع", "number"), s.squareHeight == null ? 220 : s.squareHeight) +
    fieldHtml(F("pkOpacity", "شفافية الوسائط %", "number"), s.mediaOpacity == null ? 100 : s.mediaOpacity) +
    fieldHtml(F("pkMediaUrl", "رابط وسائط PK", "url"), s.mediaUrl || "") +
    '<div class="form-group"><label for="pkMediaFile">رفع وسائط PK (GIF / SVGA)</label>' +
    '<input class="form-control" id="pkMediaFile" type="file" accept=".gif,.svga"></div>' +
    fieldHtml(F("pkStartMediaUrl", "رابط وسائط البدء", "url"), s.startMediaUrl || "") +
    '<div class="form-group"><label for="pkStartMediaFile">رفع وسائط البدء (GIF / SVGA)</label>' +
    '<input class="form-control" id="pkStartMediaFile" type="file" accept=".gif,.svga"></div>' +
    fieldHtml(F("pkStartShowDuration", "مدة إظهار البدء (ثوانٍ)", "number"), s.startShowDurationSeconds == null ? 3 : s.startShowDurationSeconds) +
    fieldHtml(F("pkStartHideDuration", "مدة إخفاء البدء (ثوانٍ)", "number"), s.startHideDurationSeconds == null ? 1 : s.startHideDurationSeconds) +
    fieldHtml(F("pkMicBorderColor", "لون إطار المايك", "color"), s.pkMicBorderColor || "#047857") +
    fieldHtml(F("pkMicFillColor", "لون تعبئة المايك", "color"), s.pkMicFillColor || "#10B981") +
    fieldHtml(F("pkRedMicBorderColor", "لون إطار الفريق الأحمر", "color"), s.pkRedMicBorderColor || "#DC2626") +
    fieldHtml(F("pkBlueMicBorderColor", "لون إطار الفريق الأزرق", "color"), s.pkBlueMicBorderColor || "#1D4ED8") +
    "</div>" + (canManage()
      ? '<button class="btn btn-primary" id="pkSave" type="button"><i class="fa fa-floppy-disk"></i> حفظ إعدادات PK</button>' : ""));
  if ($("pkSave")) $("pkSave").onclick = async () => {
    const btn = $("pkSave"); btn.disabled = true;
    try {
      let mediaUrl = $("fld_pkMediaUrl").value.trim(), mediaType = s.mediaType || "gif";
      const mediaFile = $("pkMediaFile").files[0];
      if (mediaFile) { const up = await uploadPkMedia(mediaFile); mediaUrl = up.url; mediaType = up.type; }
      let startMediaUrl = $("fld_pkStartMediaUrl").value.trim(), startMediaType = s.startMediaType || "gif";
      const startFile = $("pkStartMediaFile").files[0];
      if (startFile) { const up = await uploadPkMedia(startFile); startMediaUrl = up.url; startMediaType = up.type; }
      await patch("/admin/pk/settings", {
        enabled: $("fld_pkEnabled").checked,
        challengeTitle: $("fld_pkTitle").value.trim(),
        showChallengeTitle: $("fld_pkShowTitle").checked,
        showStartText: $("fld_pkShowStart").checked,
        showTimer: $("fld_pkShowTimer").checked,
        defaultDurationMinutes: Number($("fld_pkDefaultDuration").value || 15),
        durationOptions: $("fld_pkDurations").value.split(",").map((v) => Number(v.trim())).filter((v) => v > 0),
        squareRadius: Number($("fld_pkRadius").value || 16),
        squareWidthPercent: Number($("fld_pkSquareWidth").value || 100),
        squareHeight: Number($("fld_pkSquareHeight").value || 220),
        mediaOpacity: Number($("fld_pkOpacity").value || 100),
        mediaUrl, mediaType, startMediaUrl, startMediaType,
        startShowDurationSeconds: Number($("fld_pkStartShowDuration").value || 3),
        startHideDurationSeconds: Number($("fld_pkStartHideDuration").value || 1),
        pkMicBorderColor: $("fld_pkMicBorderColor").value,
        pkMicFillColor: $("fld_pkMicFillColor").value,
        pkRedMicBorderColor: $("fld_pkRedMicBorderColor").value,
        pkBlueMicBorderColor: $("fld_pkBlueMicBorderColor").value
      });
      toast("تم حفظ إعدادات PK بنجاح");
      await pkPage();
    } catch (e) { fail(e); btn.disabled = false; }
  };
}
async function micStylePage() {
  const s = (await api("/admin/pk/settings")).settings || {};
  const fields = [
    { key: "micCircleSvgaUrl", label: "دائرة المايك", id: "micCircle", scaleKey: "micCircleScale", clarityKey: "micCircleClarity", opacityKey: "micCircleOpacity" },
    { key: "micChairSvgaUrl", label: "كرسي المقعد", id: "micChair", scaleKey: "micChairScale", clarityKey: "micChairClarity", opacityKey: "micChairOpacity" },
    { key: "micLockSvgaUrl", label: "قفل المقعد", id: "micLock", scaleKey: "micLockScale", clarityKey: "micLockClarity", opacityKey: "micLockOpacity" }
  ];
  $("content").innerHTML = box("التحكم بتصميم المايكات",
    '<p style="color:var(--text-secondary);font-size:var(--fs-sm)">تحكم بحجم كل عنصر بصورة مستقلة، وارفع أو أزل ملفه دون التأثير على العنصرين الآخرين.</p>' +
    '<div class="form-grid">' + fields.map((f) =>
      '<div class="form-group"><label>' + esc(f.label) + '</label>' +
      '<div style="display:grid;gap:8px">' +
      '<label style="font-weight:400;font-size:var(--fs-sm)">الحجم <input class="form-control" id="' + f.id + 'Scale" type="range" min="50" max="150" value="' + Number(s[f.scaleKey] == null ? 100 : s[f.scaleKey]) + '"></label>' +
      '<label style="font-weight:400;font-size:var(--fs-sm)">الوضوح / السطوع <input class="form-control" id="' + f.id + 'Clarity" type="range" min="50" max="150" value="' + Number(s[f.clarityKey] == null ? 100 : s[f.clarityKey]) + '"></label>' +
      '<label style="font-weight:400;font-size:var(--fs-sm)">الشفافية <input class="form-control" id="' + f.id + 'Opacity" type="range" min="0" max="100" value="' + Number(s[f.opacityKey] == null ? 100 : s[f.opacityKey]) + '"></label>' +
      '<input class="form-control" id="' + f.id + 'Url" type="url" placeholder="رابط ملف SVGA" value="' + esc(s[f.key] || "") + '">' +
      '<input class="form-control" id="' + f.id + 'File" type="file" accept=".svga,application/octet-stream">' +
      "</div></div>").join("") + "</div>" +
    (canManage() ? '<button class="btn btn-primary" id="micStyleSave" type="button"><i class="fa fa-floppy-disk"></i> حفظ وتطبيق الأحجام والتصاميم</button>' : ""));
  if ($("micStyleSave")) $("micStyleSave").onclick = async () => {
    const btn = $("micStyleSave"); btn.disabled = true;
    try {
      const body = {};
      for (const f of fields) {
        let url = $(f.id + "Url").value.trim();
        const file = $(f.id + "File").files[0];
        if (file) {
          if (!file.name.toLowerCase().endsWith(".svga") || file.size > 20 * 1024 * 1024) throw Error("اختر ملف SVGA بحجم لا يتجاوز 20MB");
          url = await imageKitUpload(file, "/happy-live/mic-style");
        }
        body[f.key] = url;
        body[f.scaleKey] = Number($(f.id + "Scale").value);
        body[f.clarityKey] = Number($(f.id + "Clarity").value);
        body[f.opacityKey] = Number($(f.id + "Opacity").value);
      }
      await patch("/admin/pk/settings", body);
      toast("تم حفظ الحجم والوضوح والشفافية والتصاميم للدائرة والكرسي والقفل");
      await micStylePage();
    } catch (e) { fail(e); btn.disabled = false; }
  };
}
// ---------- themes (themes 1.18.5): a name and a look per page ----------
// The page is a gallery, as the feature file declares it: "قالب جديد"
// opens every ready-made template with its pictures (the gallery always
// shows all of them, whatever the admin deletes); the active theme comes
// first and the ones used before are kept below; deleting a theme takes
// only the admin's copy, never the template. Every page of a theme has
// the picture of its look beside it (light and dark, small, opens full
// size), or says "مفيش لقطة". The pictures are the feature's own
// (theme-shots.js: Resources/public/shots/<template>/<page>-<mode>.webp
// and Resources/public/theme-shots/<point>/<look>-<mode>.webp); a page
// that sits inside one screen shares its picture. The form picks the
// look of each page the features declared, grouped by feature, with the
// preview; a look only a template gives (preset_only: a client's
// palette, profile page, bar, room bars) is never offered and a save
// keeps the ones the theme already has. ملف الهيدر and ملف الشريط
// السفلي show what the app draws now: the uploaded file, or the one
// built into the app.
const THEME_SHOWN_ROLES = ["background","card","text","text_secondary","primary","on_primary","secondary","header","on_header","nav_background","nav_active","nav_inactive"];
const THEME_SAME_SCREEN = {
  "voice_rooms.header": "voice_rooms.home",
  "voice_rooms.card": "voice_rooms.home",
  "voice_rooms.visitors": "voice_rooms.home",
  "voice_rooms.header_image": "voice_rooms.home",
  "voice_rooms.top_bar": "voice_rooms.room",
  "voice_rooms.comments": "voice_rooms.room",
  "voice_rooms.bottom_bar": "voice_rooms.room",
  "gifts.button": "gifts.sheet",
};
let themeShotsLoading = null;
function loadThemeShots() {
  if (typeof themeShotUrl === "function") return Promise.resolve();
  if (!themeShotsLoading) {
    themeShotsLoading = new Promise((resolve) => {
      const s = document.createElement("script");
      s.src = "theme-shots.js";
      s.onload = () => resolve();
      s.onerror = () => resolve();
      document.head.appendChild(s);
    });
  }
  return themeShotsLoading;
}
function themeShot(point, look, template) {
  if (typeof themeShotUrl !== "function") return null;
  const page = THEME_SAME_SCREEN[point] || point;
  const out = { light: null, dark: null };
  if (template) {
    for (const mode of ["light", "dark"]) {
      out[mode] = themeShotUrl("shots/" + template + "/" + page.replace(".", "_") + "-" + mode + ".webp");
    }
    if (out.light || out.dark) return out;
  }
  for (const mode of ["light", "dark"]) {
    out[mode] = themeShotUrl("theme-shots/" + point + "/" + look + "-" + mode + ".webp");
  }
  return out.light || out.dark ? out : null;
}
function themeShotHtml(point, look, template, alt) {
  const shot = themeShot(point, look, template);
  if (!shot) return '<span class="thg-none">مفيش لقطة</span>';
  return '<span class="thg-shot">' + [["light", "فاتح"], ["dark", "غامق"]].map(([mode, label]) =>
    shot[mode]
      ? '<button type="button" class="thg-shot__btn" data-theme-lightbox="' + esc(shot[mode]) +
        '" title="' + label + ': فتح بالحجم الكامل" aria-label="' + label + ': فتح بالحجم الكامل">' +
        '<img src="' + esc(shot[mode]) + '" alt="' + esc(alt || "") + " (" + label + ')" loading="lazy"></button>'
      : "").join("") + "</span>";
}
function themeBuiltInHeader(palette) {
  if (!palette || typeof themeShotUrl !== "function") return null;
  for (const ext of ["webp", "png", "json"]) {
    const url = themeShotUrl("theme-headers/" + palette + "_header." + ext);
    if (url) return { url, kind: ext === "json" ? "lottie" : "image" };
  }
  return null;
}
async function appThemePage() {
  await loadThemeShots();
  const data = await api("/admin/themes");
  const themes = data.themes || [], templates = data.templates || [], declared = data.declared || [];
  const activeId = data.activeId || null;
  const ordered = themes.slice().sort((a, b) => (b.id === activeId) - (a.id === activeId));
  const declaredOf = (point) => declared.find((x) => x.point === point);
  const lookLabel = (point, look) => {
    const d = declaredOf(point);
    const found = d && d.looks.find((l) => l.id === look);
    return found ? found.label : look;
  };
  const templateOf = (theme) => theme.template || (theme.looks || {})["themes.palette"] || null;
  const swatches = (palette) => ["light", "dark"].map((mode) =>
    '<span class="thg-tpl__row"><small>' + (mode === "light" ? "فاتح" : "غامق") + "</small>" +
    THEME_SHOWN_ROLES.map((role) => palette[mode][role]
      ? '<svg width="16" height="16" role="img" aria-label="' + esc(role + " " + palette[mode][role]) +
        '"><title>' + esc(role + " " + palette[mode][role]) + '</title><rect width="16" height="16" rx="4" fill="' +
        esc(palette[mode][role]) + '"/></svg>' : "").join("") + "</span>").join("");
  // The form offers what an admin may choose, grouped by feature: a
  // page left with nothing to choose (only its default, the rest
  // preset-only) is not shown.
  const offered = declared
    .map((d) => ({ ...d, looks: d.looks.filter((l) => !l.preset_only) }))
    .filter((d) => d.looks.length >= 2);
  const formHtml = (theme) => {
    const picked = theme ? theme.looks || {} : {};
    const groups = [];
    for (const d of offered) {
      let g = groups.find((x) => x.group === d.group);
      if (!g) { g = { group: d.group, points: [] }; groups.push(g); }
      g.points.push(d);
    }
    return '<div class="form-grid"><div class="form-group"><label>الاسم</label>' +
      '<input class="form-control" id="themeName" maxlength="120" required value="' + esc(theme ? theme.name : "") + '"></div></div>' +
      groups.map((g) =>
        '<fieldset class="thg-group"><legend>' + esc(g.group) + "</legend>" +
        g.points.map((d) => {
          const current = picked[d.point] || "";
          const def = d.looks.find((l) => l.default);
          const shown = current && d.looks.some((l) => l.id === current) ? current : "";
          return '<div class="form-group"><label>' + esc(d.label) + "</label>" +
            '<select class="form-control" data-theme-point="' + esc(d.point) + '">' +
            '<option value=""' + (shown === "" ? " selected" : "") + ">الافتراضي (" + esc(def ? def.label : "") + ")</option>" +
            d.looks.filter((l) => !l.default).map((l) =>
              '<option value="' + esc(l.id) + '"' + (shown === l.id ? " selected" : "") + ">" + esc(l.label) + "</option>").join("") +
            "</select>" +
            '<div class="thg-formshots">' + d.looks.map((l) =>
              "<figure>" + themeShotHtml(d.point, l.id, null, d.label) +
              "<figcaption>" + esc(l.label) + "</figcaption></figure>").join("") + "</div></div>";
        }).join("") + "</fieldset>").join("") +
      '<button class="btn btn-primary" id="themeFormSave" type="button">حفظ</button> ' +
      '<button class="btn btn-default" id="themeFormCancel" type="button">إلغاء</button>';
  };
  const openForm = (theme) => {
    $("themeFormHost").innerHTML = box(theme ? "تعديل الثيم" : "ثيم من الصفر", formHtml(theme));
    $("themeFormHost").scrollIntoView({ behavior: "smooth" });
    $("themeFormCancel").onclick = () => { $("themeFormHost").innerHTML = ""; };
    $("themeFormSave").onclick = async () => {
      try {
        const looks = {};
        document.querySelectorAll("[data-theme-point]").forEach((s) => { if (s.value) looks[s.dataset.themePoint] = s.value; });
        const body = { name: $("themeName").value.trim(), looks };
        if (theme) await patch("/admin/themes/" + encodeURIComponent(theme.id), body);
        else await post("/admin/themes", body);
        toast("تم الحفظ بنجاح");
        await appThemePage();
      } catch (e) { fail(e); }
    };
  };
  const imageRow = (theme, slot, label, help) => {
    const url = theme.images && theme.images[slot];
    const built = slot === "header_image" ? themeBuiltInHeader((theme.looks || {})["themes.palette"]) : null;
    const state = url
      ? '<span class="label label-success">مرفوعة</span>'
      : '<span class="label label-default">افتراضية من التطبيق</span>';
    const picture = url
      ? '<img class="thg-headbox__img" src="' + esc(url) + '" alt="' + esc(label) + '" data-theme-lightbox="' + esc(url) + '">'
      : built && built.kind === "image"
        ? '<img class="thg-headbox__img" src="' + esc(built.url) + '" alt="' + esc(label) + '" data-theme-lightbox="' + esc(built.url) + '">'
        : built
          ? "<small>أنيميشن Lottie من التطبيق</small>"
          : "<small>من غير ملف: " + (slot === "header_image" ? "تدرّج ألوان الثيم" : "الشريط بلونه") + "</small>";
    return '<div class="thg-headbox"><div class="thg-headbox__txt"><b>' + esc(label) + "</b> " + state +
      "<small>" + esc(help) + "</small>" +
      (canManage()
        ? '<span><button class="btn btn-default btn-sm" data-theme-image="' + esc(theme.id) + '" data-slot="' + slot + '" type="button">رفع ملف</button> ' +
          (url ? '<button class="btn btn-default btn-sm" data-theme-image-remove="' + esc(theme.id) + '" data-slot="' + slot + '" type="button">رجّعها للافتراضية</button>' : "") + "</span>"
        : "") +
      "</div>" + picture + "</div>";
  };
  const galleryHtml = templates.map((t) => {
    const built = themeBuiltInHeader(t.looks["themes.palette"]);
    const usable = declared.filter((d) =>
      t.looks[d.point] || themeShot(d.point, (d.looks.find((l) => l.default) || {}).id, t.key));
    const seen = new Set();
    const strip = usable.filter((d) => d.point !== "themes.mode").map((d) => {
      const look = t.looks[d.point] || (d.looks.find((l) => l.default) || {}).id;
      const shot = themeShot(d.point, look, t.key);
      const id = shot && (shot.light || shot.dark);
      if (id && seen.has(id)) return "";
      if (id) seen.add(id);
      return '<div class="thg-tpl__cell">' + themeShotHtml(d.point, look, t.key, d.label) +
        "<span>" + esc(d.label) + "</span></div>";
    }).join("");
    return '<div class="thg-tpl" data-theme-palette="' + esc(t.key) + '">' +
      '<div class="thg-tpl__head"><h3 class="thg-tpl__name">' + esc(t.name) + "</h3>" +
      (canManage() ? '<button class="btn btn-primary btn-sm" data-theme-template="' + esc(t.key) + '" type="button"><i class="fa fa-plus"></i> اعمل ثيم منه</button>' : "") + "</div>" +
      (built && built.kind === "image"
        ? '<img class="thg-tpl__cover" src="' + esc(built.url) + '" alt="' + esc(t.name) + '" data-theme-lightbox="' + esc(built.url) + '" loading="lazy">'
        : "") +
      '<div class="thg-tpl__sw"><small>' +
      (t.palette.fixed ? "ألوان ثابتة للثيم ده (ألوان لوحة التحكم ماتأثرش عليه)" : "ألوان لوحة التحكم (الثيم الافتراضي)") +
      "</small>" + swatches(t.palette) + "</div>" +
      (strip ? '<div class="thg-tpl__strip">' + strip + "</div>"
             : "<small>كل الصفحات بشكلها الافتراضي.</small>") +
      "</div>";
  }).join("");
  $("content").innerHTML =
    box("الثيمات",
      (activeId
        ? '<div class="alert alert-info">يستخدم التطبيق الثيم المعلَّم بأنه نشط.</div>'
        : '<div class="alert alert-warning">لا يوجد ثيم مفعّل: كل صفحة تعرض شكلها الخاص.</div>') +
      (canManage()
        ? '<button class="btn btn-primary" id="themeNewTemplate" type="button"><i class="fa fa-plus"></i> قالب جديد</button> ' +
          '<button class="btn btn-default" id="themeBuild" type="button"><i class="fa fa-sliders"></i> ثيم من الصفر</button> ' +
          (activeId ? '<button class="btn btn-default" id="themeDeactivate" type="button"><i class="fa fa-power-off"></i> إيقاف الثيم</button>' : "")
        : "") +
      '<div id="themeGallery" style="display:none;margin-top:14px"><h4>اختار قالبًا جاهزًا</h4>' +
      "<p><small>المعرض فيه كل القوالب دايمًا، مهما مسحت. اختار واحد ويتعمل منه ثيم، وبعدها تقدر تعدّله.</small></p>" +
      '<div class="thg-gallery">' + galleryHtml + "</div></div>") +
    '<div id="themeFormHost"></div>' +
    ordered.map((theme, i) => {
      const isActive = theme.id === activeId;
      const heading = i === 0 && isActive ? '<h2 class="thg-section-title">الثيم الشغّال</h2>'
        : (i === (activeId ? 1 : 0) && themes.length > (activeId ? 1 : 0) ? '<h2 class="thg-section-title">مستخدمة سابقًا</h2>' : "");
      const orphans = Object.entries(theme.looks || {}).filter(([point, look]) => {
        const d = declaredOf(point);
        return !d || !d.looks.some((l) => l.id === look);
      });
      return heading + box(theme.name + (isActive ? " — نشط" : ""),
        (canManage()
          ? (isActive ? '<span class="label label-success">نشط</span> '
              : '<button class="btn btn-success btn-sm" data-theme-activate="' + esc(theme.id) + '" type="button"><i class="fa fa-check"></i> تفعيل</button> ') +
            '<button class="btn btn-default btn-sm" data-theme-edit="' + esc(theme.id) + '" type="button"><i class="fa fa-pencil"></i> تعديل</button> ' +
            (!isActive ? '<button class="btn btn-danger btn-sm" data-theme-delete="' + esc(theme.id) + '" type="button"><i class="fa fa-trash"></i> حذف</button>' : "")
          : "") +
        orphans.map(([point, look]) =>
          '<div class="alert alert-warning">الشكل «' + esc(look) + "» للصفحة «" + esc(point) +
          "» لم يعد متاحًا: الصفحة تعرض شكلها الخاص حتى يرجع.</div>").join("") +
        imageRow(theme, "header_image", "ملف الهيدر",
          "الملف اللي بيترسم بيه أعلى كل صفحة، من تصميم المصمم بتاعك: أنيميشن Lottie (.json) أو WebP متحرك أو صورة (png وjpg وwebp وsvg). بيمشي مع الثيم.") +
        imageRow(theme, "navbar_image", "ملف الشريط السفلي",
          "الملف اللي بيترسم ورا الشريط السفلي، من تصميم المصمم بتاعك: صورة (png وjpg وwebp وsvg) أو WebP متحرك أو أنيميشن Lottie (.json). بيتمد لحد آخر الشاشة تحت أزرار الهاتف نفسها. من غيره الشريط يفضل بلونه. بيمشي مع الثيم.") +
        '<table class="table table-bordered" style="margin-top:10px"><thead><tr><th>الصفحة</th><th>الشكل</th><th>اللقطة</th></tr></thead><tbody>' +
        declared.map((d) => {
          const picked = (theme.looks || {})[d.point];
          const def = d.looks.find((l) => l.default);
          const known = picked && d.looks.some((l) => l.id === picked);
          const shown = known ? picked : def && def.id;
          return "<tr><td>" + esc(d.label) + "</td><td>" + esc(lookLabel(d.point, shown || "")) +
            (known ? "" : ' <span class="label label-default">الافتراضي</span>') +
            "</td><td>" + themeShotHtml(d.point, shown, (templates.find((t) => t.key === templateOf(theme)) || {}).looks?.[d.point] === shown ? templateOf(theme) : null, d.label) + "</td></tr>";
        }).join("") + "</tbody></table>");
    }).join("");
  document.querySelectorAll("[data-theme-lightbox]").forEach((el) => el.onclick = () => {
    const overlay = document.createElement("div");
    overlay.className = "thg-lightbox";
    overlay.innerHTML = '<img src="' + esc(el.dataset.themeLightbox) + '" alt="">' +
      '<button type="button" class="btn btn-default">إغلاق</button>';
    overlay.onclick = () => overlay.remove();
    document.body.appendChild(overlay);
  });
  if ($("themeNewTemplate")) $("themeNewTemplate").onclick = () => {
    const g = $("themeGallery");
    g.style.display = g.style.display === "none" ? "" : "none";
  };
  if ($("themeBuild")) $("themeBuild").onclick = () => openForm(null);
  if ($("themeDeactivate")) $("themeDeactivate").onclick = async () => {
    if (!confirm("إيقاف الثيم؟ ستعود كل صفحة إلى شكلها الخاص.")) return;
    try { await post("/admin/themes/deactivate"); toast("تم الحفظ بنجاح"); await appThemePage(); }
    catch (e) { fail(e); }
  };
  document.querySelectorAll("[data-theme-template]").forEach((b) => b.onclick = async () => {
    try { await post("/admin/themes/from-template", { template: b.dataset.themeTemplate }); toast("تم الحفظ بنجاح"); await appThemePage(); }
    catch (e) { fail(e); }
  });
  document.querySelectorAll("[data-theme-activate]").forEach((b) => b.onclick = async () => {
    try { await post("/admin/themes/" + encodeURIComponent(b.dataset.themeActivate) + "/activate"); toast("تم الحفظ بنجاح"); await appThemePage(); }
    catch (e) { fail(e); }
  });
  document.querySelectorAll("[data-theme-edit]").forEach((b) => b.onclick = () =>
    openForm(themes.find((t) => t.id === b.dataset.themeEdit)));
  document.querySelectorAll("[data-theme-delete]").forEach((b) => b.onclick = async () => {
    if (!confirm("مسح الثيم؟ بيتمسح نسختك بس: تعديلاتك والصور اللي رفعتها. القالب الجاهز الأصلي بيفضل في المعرض وتقدر تختاره تاني.")) return;
    try { await del("/admin/themes/" + encodeURIComponent(b.dataset.themeDelete)); toast("تم الحذف"); await appThemePage(); }
    catch (e) { fail(e); }
  });
  document.querySelectorAll("[data-theme-image]").forEach((b) => b.onclick = async () => {
    try {
      const file = await chooseFile(".json,image/png,image/jpeg,image/webp,image/svg+xml");
      if (!file) return;
      const url = await imageKitUpload(file, "/happy-live/themes");
      await put("/admin/themes/" + encodeURIComponent(b.dataset.themeImage) + "/images",
        { slot: b.dataset.slot, url });
      toast("تم الحفظ بنجاح");
      await appThemePage();
    } catch (e) { fail(e); }
  });
  document.querySelectorAll("[data-theme-image-remove]").forEach((b) => b.onclick = async () => {
    try {
      await del("/admin/themes/" + encodeURIComponent(b.dataset.themeImageRemove) + "/images/" + b.dataset.slot);
      toast("تم الحفظ بنجاح");
      await appThemePage();
    } catch (e) { fail(e); }
  });
}


// ---------- cannon ----------
async function cannonPage() {
  const s = (await api("/admin/cannon/settings")).settings || {};
  let draftLevels = JSON.parse(JSON.stringify((s.levels || []).slice().sort((a, b) => Number(a.level) - Number(b.level))));
  let bannerImageUrl = s.bannerImageUrl || "", frameImageUrl = s.frameImageUrl || "";
  const render = () => {
    $("content").innerHTML = box("مدفع الغرفة",
      '<div class="form-grid">' +
      fieldHtml(F("cannonEnabled", "تفعيل المدفع", "checkbox"), !!s.enabled) +
      fieldHtml(F("cannonBannerEnabled", "تفعيل بنر المدفع", "checkbox"), !!s.bannerEnabled) +
      '<div class="form-group"><label>صورة البنر</label><div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">' +
      (bannerImageUrl ? '<img class="thumb" src="' + esc(bannerImageUrl) + '" alt="">' : "") +
      '<button class="btn btn-default btn-sm" id="cannonBannerChoose" type="button">اختيار صورة البنر</button></div></div>' +
      '<div class="form-group"><label>صورة الإطار</label><div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">' +
      (frameImageUrl ? '<img class="thumb" src="' + esc(frameImageUrl) + '" alt="">' : "") +
      '<button class="btn btn-default btn-sm" id="cannonFrameChoose" type="button">اختيار صورة الإطار</button></div></div>' +
      "</div>" +
      draftLevels.map((level, i) =>
        '<div class="box" style="box-shadow:none"><div class="box-header"><h3 class="box-title">المستوى ' + fmt(level.level) + "</h3>" +
        '<div class="box-tools"><button class="btn btn-danger btn-xs" data-remove-level="' + i + '" type="button">حذف المستوى</button></div></div>' +
        '<div class="box-body"><div class="form-grid">' +
        '<div class="form-group"><label>العنوان</label><input class="form-control" data-level-field="title" data-level-index="' + i + '" value="' + esc(level.title || "") + '"></div>' +
        '<div class="form-group"><label>الطاقة المطلوبة</label><input class="form-control" data-level-field="need" data-level-index="' + i + '" type="number" value="' + Number(level.need || 0) + '"></div>' +
        "</div>" +
        (level.prizes || []).map((prize, j) =>
          '<div class="form-grid" style="align-items:end">' +
          '<div class="form-group"><label>اسم الجائزة</label><input class="form-control" data-prize-field="name" data-level-index="' + i + '" data-prize-index="' + j + '" value="' + esc(prize.name || "") + '"></div>' +
          '<div class="form-group"><label>القيمة</label><input class="form-control" data-prize-field="value" data-level-index="' + i + '" data-prize-index="' + j + '" type="number" value="' + Number(prize.value || 0) + '"></div>' +
          '<div class="form-group"><label>الوزن</label><input class="form-control" data-prize-field="weight" data-level-index="' + i + '" data-prize-index="' + j + '" type="number" value="' + Number(prize.weight || 0) + '"></div>' +
          '<div class="form-group"><button class="btn btn-default btn-sm" data-prize-image="' + i + ":" + j + '" type="button">صورة الجائزة</button> ' +
          '<button class="btn btn-danger btn-xs" data-remove-prize="' + i + ":" + j + '" type="button">حذف</button></div></div>').join("") +
        '<button class="btn btn-default btn-sm" data-add-prize="' + i + '" type="button"><i class="fa fa-plus"></i> إضافة جائزة</button>' +
        "</div></div>").join("") +
      '<div style="display:flex;gap:8px;flex-wrap:wrap">' +
      '<button class="btn btn-default" id="addCannonLevel" type="button"><i class="fa fa-plus"></i> إضافة مستوى جديد</button>' +
      (canManage() ? '<button class="btn btn-primary" id="saveCannonSettings" type="button"><i class="fa fa-floppy-disk"></i> حفظ إعدادات المدفع</button>' : "") +
      "</div>");
    const sync = () => {
      document.querySelectorAll("[data-level-field]").forEach((input) => {
        const level = draftLevels[Number(input.dataset.levelIndex)];
        level[input.dataset.levelField] = input.dataset.levelField === "need" ? Number(input.value || 0) : input.value;
      });
      document.querySelectorAll("[data-prize-field]").forEach((input) => {
        const prize = draftLevels[Number(input.dataset.levelIndex)].prizes[Number(input.dataset.prizeIndex)];
        prize[input.dataset.prizeField] = input.dataset.prizeField === "name" ? input.value : Number(input.value || 0);
      });
    };
    $("cannonBannerChoose").onclick = async () => {
      const file = await chooseFile("image/png,image/jpeg,image/webp");
      if (!file) return;
      try { sync(); bannerImageUrl = await uploadCannonImage(file); render(); } catch (e) { fail(e); }
    };
    $("cannonFrameChoose").onclick = async () => {
      const file = await chooseFile("image/png,image/jpeg,image/webp");
      if (!file) return;
      try { sync(); frameImageUrl = await uploadCannonImage(file); render(); } catch (e) { fail(e); }
    };
    document.querySelectorAll("[data-prize-image]").forEach((b) => b.onclick = async () => {
      const [i, j] = b.dataset.prizeImage.split(":").map(Number);
      const file = await chooseFile("image/png,image/jpeg,image/webp");
      if (!file) return;
      try { sync(); draftLevels[i].prizes[j].icon = await uploadCannonImage(file); render(); } catch (e) { fail(e); }
    });
    document.querySelectorAll("[data-add-prize]").forEach((b) => b.onclick = () => {
      sync();
      draftLevels[Number(b.dataset.addPrize)].prizes = draftLevels[Number(b.dataset.addPrize)].prizes || [];
      draftLevels[Number(b.dataset.addPrize)].prizes.push({ name: "", value: 0, weight: 1 });
      render();
    });
    document.querySelectorAll("[data-remove-prize]").forEach((b) => b.onclick = () => {
      sync();
      const [i, j] = b.dataset.removePrize.split(":").map(Number);
      draftLevels[i].prizes.splice(j, 1);
      render();
    });
    document.querySelectorAll("[data-remove-level]").forEach((b) => b.onclick = () => {
      sync();
      draftLevels.splice(Number(b.dataset.removeLevel), 1);
      render();
    });
    $("addCannonLevel").onclick = () => {
      sync();
      const next = draftLevels.length ? Math.max(...draftLevels.map((l) => Number(l.level || 0))) + 1 : 1;
      draftLevels.push({ level: next, title: "", need: 0, prizes: [] });
      render();
    };
    if ($("saveCannonSettings")) $("saveCannonSettings").onclick = async () => {
      sync();
      try {
        await patch("/admin/cannon/settings", {
          enabled: $("fld_cannonEnabled").checked,
          bannerEnabled: $("fld_cannonBannerEnabled").checked,
          bannerImageUrl, frameImageUrl, levels: draftLevels
        });
        toast("تم حفظ إعدادات المدفع");
        await cannonPage();
      } catch (e) { fail(e); }
    };
  };
  render();
}

// ---------- ranking 1.8.0 + daily prize 1.4.9 ----------
async function rankingBoardPage() {
  const cls = Number(sessionStorage.getItem("rankCls") || 1);
  const type = Number(sessionStorage.getItem("rankType") || 1);
  const limit = Number(sessionStorage.getItem("rankLimit") || 30);
  const data = await api("/admin/ranking-board?class=" + cls + "&type=" + type + "&limit=" + limit)
    .catch((e) => ({ error: e.message, rows: [], sections: [] }));
  const sections = data.sections || [];
  $("content").innerHTML =
    (data.error ? '<div class="alert alert-danger">' + esc(data.error) + "</div>" : "") +
    box("لوحة الترتيب",
      '<p style="color:var(--text-muted)">دي نفس لوحات التطبيق، مقروءة من نفس المكان ومحسوبة بنفس الطريقة. للعرض فقط.</p>' +
      '<div class="form-grid"><label>القائمة <select id="rankCls">' +
      sections.map((x) => '<option value="' + x.class + '"' + (x.class === cls ? " selected" : "") + ">" + esc(x.label) + "</option>").join("") +
      '</select></label><label>المدة <select id="rankType">' +
      [[0,"كل ساعة"],[1,"يومي"],[2,"أسبوعي"],[3,"شهري"]].map((x) => '<option value="' + x[0] + '"' + (x[0] === type ? " selected" : "") + ">" + x[1] + "</option>").join("") +
      '</select></label><label>عدد الصفوف <select id="rankLimit">' +
      [10,30,50].map((n) => '<option' + (n === limit ? " selected" : "") + ">" + n + "</option>").join("") +
      "</select></label></div>" +
      ((data.rows || []).length
        ? '<div class="table-responsive"><table class="table"><thead><tr><th>المركز</th><th>المستخدم</th><th>الرقم</th><th>الدرجة</th><th>الفرق عن الأعلى</th></tr></thead><tbody>' +
          data.rows.map((r) => "<tr><td>" + r.rank + "</td><td>" + esc(r.name) + "</td><td>" + esc(r.userCode || "—") + "</td><td>" + fmt(r.score) + "</td><td>" + fmt(r.gapToAbove) + "</td></tr>").join("") +
          "</tbody></table></div>"
        : '<p style="color:var(--text-muted)">لا توجد بيانات</p>'));
  for (const [id, key] of [["rankCls","rankCls"],["rankType","rankType"],["rankLimit","rankLimit"]]) {
    const el = $(id); if (el) el.onchange = () => { sessionStorage.setItem(key, el.value); rankingBoardPage(); };
  }
}

async function rankingFramesPage() {
  const data = await api("/admin/ranking-frames").catch((e) => ({ error: e.message, sections: [], frames: {} }));
  const frames = data.frames || {};
  $("content").innerHTML =
    (data.error ? '<div class="alert alert-danger">' + esc(data.error) + "</div>" : "") +
    (data.sections || []).map((sec) =>
      box("إطارات المنصة — " + sec.label,
        '<div class="form-grid">' +
        [["frame1","إطار المركز الأول"],["frame2","إطار المركز الثاني"],["frame3","إطار المركز الثالث"],["bg","الخلفية خلف المنصة"]]
          .map((f) => '<label>' + f[1] + ' <input type="url" data-frame="' + sec.id + "." + f[0] + '" value="' + esc(frames[sec.id + "." + f[0]] || "") + '" placeholder="رابط الصورة — فارغ = صورة الحزمة"></label>').join("") +
        '</div><div class="row-actions"><button class="btn btn-primary btn-xs" data-frames-save="' + sec.id + '" type="button">حفظ</button>' +
        '<button class="btn btn-danger btn-xs" data-frames-reset="' + sec.id + '" type="button">إعادة تعيين</button></div>')
    ).join("");
  document.querySelectorAll("[data-frames-save]").forEach((b) => b.onclick = async () => {
    const sec = b.dataset.framesSave; const body = { section: sec };
    document.querySelectorAll('[data-frame^="' + sec + '."]').forEach((i) => body[i.dataset.frame.split(".")[1]] = i.value.trim());
    try { await post("/admin/ranking-frames", body); await rankingFramesPage(); } catch (e) { fail(e); }
  });
  document.querySelectorAll("[data-frames-reset]").forEach((b) => b.onclick = async () => {
    try { await api("/admin/ranking-frames", { method: "DELETE", body: JSON.stringify({ section: b.dataset.framesReset }) }); await rankingFramesPage(); } catch (e) { fail(e); }
  });
}

async function dailyGiftTypesPage() {
  const data = await api("/admin/daily-gift-types").catch((e) => ({ error: e.message, weeks: [], dayLabels: [] }));
  const dayLabels = data.dayLabels || [];
  $("content").innerHTML =
    (data.error ? '<div class="alert alert-danger">' + esc(data.error) + "</div>" : "") +
    (data.weeks || []).map((w) =>
      box("الدخول اليومي — " + w.label,
        '<div class="table-responsive"><table class="table"><thead><tr><th>اليوم</th><th>الهدية</th><th>تفاصيل الهدية</th><th>تنتهي</th><th></th></tr></thead><tbody>' +
        dayLabels.map((label, i) => {
          const g = (w.gifts || []).find((x) => x.order === i + 1);
          return "<tr><td>" + esc(label) + "</td><td>" + (g ? "كوينز" : "—") + "</td><td>" + (g ? fmt(g.target) + " كوينز" : "لا توجد هدية") + "</td><td>" + (g ? fmt(g.expire) : "—") + "</td>" +
            '<td>' + (g ? '<button class="btn btn-danger btn-xs" data-daily-del="' + w.type + ":" + g.id + '" type="button">حذف</button>' : "") + "</td></tr>";
        }).join("") + "</tbody></table></div>" +
        '<div class="form-grid"><label>اليوم <select id="dailyDay' + w.type + '">' +
        dayLabels.map((label, i) => '<option value="' + (i + 1) + '">' + esc(label) + "</option>").join("") +
        '</select></label><label>نوع الهدية <select id="dailyKind' + w.type + '"><option value="coins">كوينز</option></select></label>' +
        '<label>الجائزة (الكمية أو رقم العنصر) <input type="number" min="1" id="dailyTarget' + w.type + '"></label>' +
        '<label>مدة الانتهاء <input type="number" min="0" value="0" id="dailyExpire' + w.type + '"></label></div>' +
        '<button class="btn btn-primary btn-xs" data-daily-save="' + w.type + '" type="button">حفظ</button>')
    ).join("");
  document.querySelectorAll("[data-daily-save]").forEach((b) => b.onclick = async () => {
    const w = b.dataset.dailySave;
    try {
      await post("/admin/daily-gifts/" + w, {
        order: Number($("dailyDay" + w).value), gift_type: $("dailyKind" + w).value,
        target: Number($("dailyTarget" + w).value), expire: Number($("dailyExpire" + w).value)
      });
      await dailyGiftTypesPage();
    } catch (e) { fail(e); }
  });
  document.querySelectorAll("[data-daily-del]").forEach((b) => b.onclick = async () => {
    const [w, id] = b.dataset.dailyDel.split(":");
    try { await api("/admin/daily-gifts/" + w + "/" + id, { method: "DELETE" }); await dailyGiftTypesPage(); } catch (e) { fail(e); }
  });
}

// ---------- banners & splash (feature-banners-splash-2.2.13) ----------
// كاروسيل الرئيسية / السبلاش / طلبات البنرات / إعدادات الكاروسيل,
// بنصوص الحزمة العربية، مربوطة بـAPI حقيقي على جداولها الستة.
function bannerThumb(url) {
  return url ? '<img class="thumb" src="' + esc(url) + '" alt="">' : "—";
}
function bannerImageField(id, label, value) {
  return '<div class="form-group"><label>' + esc(label) + '</label>' +
    '<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">' +
    '<img class="thumb" id="' + id + 'Preview" src="' + esc(value || "") + '" alt=""' +
    (value ? "" : ' style="display:none"') + ">" +
    '<input class="form-control" id="' + id + '" type="url" value="' + esc(value || "") +
    '" placeholder="رابط الصورة" style="flex:1;min-width:180px">' +
    '<button class="btn btn-default btn-sm" id="' + id + 'Upload" type="button">رفع صورة</button></div></div>';
}
function wireBannerImage(id) {
  const btn = $(id + "Upload");
  if (!btn) return;
  btn.onclick = async () => {
    const file = await chooseFile("image/png,image/jpeg,image/webp,image/gif,video/mp4");
    if (!file) return;
    try {
      const url = await imageKitUpload(file, "/happy-live/banners");
      $(id).value = url;
      const preview = $(id + "Preview");
      preview.src = url; preview.style.display = "";
    } catch (e) { fail(e); }
  };
}
function openBannerForm(title, bodyHtml, onSave) {
  const close = openModal(title, '<form id="panelForm">' + bodyHtml + "</form>",
    '<button class="btn btn-default" id="formCancel" type="button">إلغاء</button>' +
    '<button class="btn btn-primary" id="formSave" type="button"><i class="fa fa-floppy-disk"></i> حفظ</button>');
  $("formCancel").onclick = close;
  $("formSave").onclick = async () => {
    const btn = $("formSave"); btn.disabled = true;
    try { await onSave(); close(); }
    catch (e) { fail(e); btn.disabled = false; }
  };
  return close;
}

async function homeCarouselsPage() {
  const data = await api("/admin/home_carousels");
  const rows = data.items || [], places = data.places || [], countries = data.countries || [];
  $("content").innerHTML = gridBox("كاروسيل الرئيسية",
    canManage() ? '<button class="btn btn-primary btn-sm" id="carouselCreate" type="button"><i class="fa fa-plus"></i> إنشاء</button>' : "");
  const columns = [
    { label: "ID", render: (r) => esc(r.id) },
    { label: "البانر", render: (r) => bannerThumb(r.img) }
  ];
  for (const place of places) {
    columns.push({
      label: place.label,
      render: (r) => {
        const p = (r.placements || []).find((x) => x.display_type === place.id) || {};
        const remaining = p.remaining === "∞" ? "∞"
          : p.remaining ? dateText(p.remaining) : "0";
        return '<label class="checkbox-line"><input type="checkbox" data-place-toggle="' +
          esc(r.id) + ":" + esc(place.id) + '"' + (p.on ? " checked" : "") +
          (canManage() ? "" : " disabled") + "> " + esc(remaining) + "</label>";
      }
    });
  }
  columns.push({
    label: "الحالة",
    render: (r) => '<input type="checkbox" data-carousel-enable="' + esc(r.id) + '"' +
      (r.enable ? " checked" : "") + (canManage() ? "" : " disabled") + ">"
  });
  columns.push({
    label: "الترتيب",
    render: (r) => '<input class="form-control" type="number" style="width:80px" data-carousel-sort="' +
      esc(r.id) + '" value="' + esc(r.sort) + '"' + (canManage() ? "" : " disabled") + ">"
  });
  if (canManage()) {
    columns.push({
      label: "إجراءات",
      render: (r) => '<div class="row-actions">' +
        '<button class="btn btn-default btn-xs" data-carousel-edit="' + esc(r.id) + '" type="button"><i class="fa fa-pen"></i> تعديل</button>' +
        '<button class="btn btn-danger btn-xs" data-carousel-delete="' + esc(r.id) + '" type="button"><i class="fa fa-trash"></i> حذف</button></div>'
    });
  }
  const editor = (record) => {
    const v = record || { sort: 0, img: "", form: 1, input: "", enable: 1, type: "normal", url: "", display_at: [], country_ids: [] };
    const body =
      '<div class="form-grid">' +
      fieldHtml(F("sort", "الترتيب", "number"), v.sort) +
      "</div>" +
      bannerImageField("fld_img", "الصورة", v.img) +
      '<div class="form-grid">' +
      fieldHtml(F("form", "نوع مدة الظهور ", "select", {
        options: [[1, "ساعات"], [2, "أيام"], [3, "شهور"], [4, "دائم"]]
      }), v.form == null ? 1 : v.form) +
      fieldHtml(F("input", "المدة", "number"), v.input || "") +
      "</div>" +
      '<p class="grid-meta">مدة ظهور البنر بالساعات / مدة ظهور البنر بالأيام / مدة ظهور البنر بالشهور (1-99)</p>' +
      '<div class="form-grid">' +
      fieldHtml(F("enable", "الحالة", "checkbox"), !!v.enable) +
      fieldHtml(F("type", "النوع", "select", { options: [["normal", "عادي"], ["link", "URL"]] }), v.type || "normal") +
      fieldHtml(F("url", "الرابط", "url"), v.url || "") +
      "</div>" +
      '<div class="form-group"><label>عرض في</label><div style="display:flex;gap:14px;flex-wrap:wrap">' +
      places.map((p) => '<label class="checkbox-line"><input type="checkbox" data-display-at="' + esc(p.id) + '"' +
        ((v.display_at || []).includes(p.id) ? " checked" : "") + "> " + esc(p.label) + "</label>").join("") +
      "</div></div>" +
      '<div class="form-group"><label>الدولة</label><div style="display:flex;gap:10px 16px;flex-wrap:wrap;max-height:150px;overflow:auto">' +
      countries.map((c) => '<label class="checkbox-line"><input type="checkbox" data-country-id="' + esc(c.id) + '"' +
        ((v.country_ids || []).includes(c.id) ? " checked" : "") + "> " +
        esc((c.flag ? c.flag + " " : "") + c.name) + "</label>").join("") +
      "</div></div>";
    openBannerForm(record ? "تعديل بانر" : "إنشاء بانر", body, async () => {
      const img = $("fld_img").value.trim();
      if (!img) throw Error("الحقل مطلوب: الصورة");
      const payload = {
        sort: Number($("fld_sort").value || 0),
        img,
        form: Number($("fld_form").value),
        input: $("fld_input").value === "" ? null : Number($("fld_input").value),
        enable: $("fld_enable").checked,
        type: $("fld_type").value,
        url: $("fld_url").value.trim(),
        display_at: [...document.querySelectorAll("[data-display-at]:checked")].map((el) => el.dataset.displayAt),
        country_ids: [...document.querySelectorAll("[data-country-id]:checked")].map((el) => el.dataset.countryId)
      };
      if (record) await patch("/admin/home_carousels/" + record.id, payload);
      else await post("/admin/home_carousels", payload);
      toast("تم حفظ البانر بنجاح");
      await homeCarouselsPage();
    });
    wireBannerImage("fld_img");
  };
  mountGrid($("gridHost"), columns, rows, {
    searchText: (r) => [r.id, r.img, r.url, r.type].join(" "),
    emptyText: "لا توجد بنرات بعد — أنشئ أول بانر",
    onDraw: (el) => {
      el.querySelectorAll("[data-place-toggle]").forEach((input) => input.onchange = async () => {
        const [id, place] = input.dataset.placeToggle.split(":");
        try {
          await post("/admin/home-carousel-display-toggle", {
            home_carousel_id: Number(id), display_type: place, status: input.checked
          });
          toast("تم تحديث حالة الطلب بنجاح!");
          await homeCarouselsPage();
        } catch (e) { fail(e); await homeCarouselsPage(); }
      });
      el.querySelectorAll("[data-carousel-enable]").forEach((input) => input.onchange = async () => {
        try {
          await patch("/admin/home_carousels/" + input.dataset.carouselEnable, { enable: input.checked });
          await homeCarouselsPage();
        } catch (e) { fail(e); await homeCarouselsPage(); }
      });
      el.querySelectorAll("[data-carousel-sort]").forEach((input) => input.onchange = async () => {
        try {
          await patch("/admin/home_carousels/" + input.dataset.carouselSort, { sort: Number(input.value || 0) });
          toast("تم الحفظ");
          await homeCarouselsPage();
        } catch (e) { fail(e); }
      });
      el.querySelectorAll("[data-carousel-edit]").forEach((b) => b.onclick = () =>
        editor(rows.find((r) => String(r.id) === b.dataset.carouselEdit)));
      el.querySelectorAll("[data-carousel-delete]").forEach((b) => b.onclick = () =>
        confirmAction("حذف هذا البانر نهائيًا؟", async () => {
          await del("/admin/home_carousels/" + b.dataset.carouselDelete);
          toast("تم الحذف");
          await homeCarouselsPage();
        }));
    }
  });
  const createBtn = $("carouselCreate");
  if (createBtn) createBtn.onclick = () => editor(null);
}

async function splashBannersPage() {
  const data = await api("/admin/banners");
  const rows = data.items || [];
  $("content").innerHTML = gridBox("السبلاش",
    canManage() ? '<button class="btn btn-primary btn-sm" id="splashCreate" type="button"><i class="fa fa-plus"></i> إنشاء</button>' : "");
  const columns = [
    { label: "Id", render: (r) => esc(r.id) },
    { label: "الصورة", render: (r) => bannerThumb(r.image_url) },
    {
      label: "النشر في",
      render: (r) => r.publish_at
        ? '<span class="label label-info">' + esc(dateText(r.publish_at)) + "</span>"
        : '<span class="label">غير منشور</span>'
    },
    {
      label: "نشط",
      render: (r) => '<input type="checkbox" data-splash-active="' + esc(r.id) + '"' +
        (r.is_active ? " checked" : "") + (canManage() ? "" : " disabled") + ">"
    },
    { label: "آخر تحديث", render: (r) => esc(dateText(r.updated_at)) }
  ];
  if (canManage()) {
    columns.push({
      label: "إجراءات",
      render: (r) => '<div class="row-actions">' +
        '<button class="btn btn-default btn-xs" data-splash-edit="' + esc(r.id) + '" type="button"><i class="fa fa-pen"></i> تعديل</button>' +
        '<button class="btn btn-danger btn-xs" data-splash-delete="' + esc(r.id) + '" type="button"><i class="fa fa-trash"></i> حذف</button></div>'
    });
  }
  const editor = (record) => {
    const v = record || { image_url: "", publish: 0, expire: "", is_active: 0 };
    const body = bannerImageField("fld_image_url", "الصورة", v.image_url) +
      '<div class="form-grid">' +
      fieldHtml(F("publish", "النشر الآن", "checkbox"), !!v.publish) +
      fieldHtml(F("expire", "المدة (أيام)", "number"), v.expire == null ? "" : v.expire) +
      fieldHtml(F("is_active", "نشط", "checkbox"), !!v.is_active) +
      "</div>";
    openBannerForm(record ? "تعديل شاشة تحميل" : "إنشاء شاشة تحميل", body, async () => {
      const imageUrl = $("fld_image_url").value.trim();
      if (!imageUrl) throw Error("الحقل مطلوب: الصورة");
      const payload = {
        image_url: imageUrl,
        publish: $("fld_publish").checked,
        expire: $("fld_expire").value === "" ? null : Number($("fld_expire").value),
        is_active: $("fld_is_active").checked
      };
      if (record) await patch("/admin/banners/" + record.id, payload);
      else await post("/admin/banners", payload);
      toast("تم الحفظ");
      await splashBannersPage();
    });
    wireBannerImage("fld_image_url");
  };
  mountGrid($("gridHost"), columns, rows, {
    searchText: (r) => [r.id, r.image_url].join(" "),
    emptyText: "لا توجد بنرات سبلاش بعد — أنشئ أول بنر",
    onDraw: (el) => {
      el.querySelectorAll("[data-splash-active]").forEach((input) => input.onchange = async () => {
        try {
          await patch("/admin/banners/" + input.dataset.splashActive, { is_active: input.checked });
          await splashBannersPage();
        } catch (e) { fail(e); await splashBannersPage(); }
      });
      el.querySelectorAll("[data-splash-edit]").forEach((b) => b.onclick = () =>
        editor(rows.find((r) => String(r.id) === b.dataset.splashEdit)));
      el.querySelectorAll("[data-splash-delete]").forEach((b) => b.onclick = () =>
        confirmAction("حذف بنر السبلاش نهائيًا؟", async () => {
          await del("/admin/banners/" + b.dataset.splashDelete);
          toast("تم الحذف");
          await splashBannersPage();
        }));
    }
  });
  const createBtn = $("splashCreate");
  if (createBtn) createBtn.onclick = () => editor(null);
}

async function bannerRequestsPage() {
  const data = await api("/admin/country-banner-requests");
  const rows = data.items || [];
  $("content").innerHTML = gridBox("طلبات البنرات");
  const statusBadge = (s) => ({
    pending: '<span class="label label-warning">معلق</span>',
    approved: '<span class="label label-success">مقبول</span>',
    rejected: '<span class="label label-danger">مرفوض</span>'
  }[s] || esc(s));
  mountGrid($("gridHost"), [
    { label: "ID", render: (r) => esc(r.id) },
    {
      label: "الدولة",
      render: (r) => esc(r.requester || "غير معروف") +
        ((r.countries || []).length ? "<br>" + esc(r.countries.join("، ")) : "")
    },
    { label: "البانر", render: (r) => bannerThumb(r.img) },
    { label: "تم خصم العملات", render: (r) => fmt(r.coins_deducted) },
    { label: "الحالة", render: (r) => statusBadge(r.status) },
    { label: "النوع", render: (r) => esc(r.place_label || r.notes || "—") },
    { label: "ساعات", render: (r) => esc(r.hours == null ? "—" : r.hours) },
    { label: "تاريخ الإنشاء", render: (r) => esc(dateText(r.created_at)) },
    {
      label: "إجراءات",
      render: (r) => r.status !== "pending" ? statusBadge(r.status)
        : canManage()
          ? '<div class="row-actions">' +
            '<button class="btn btn-primary btn-xs" data-request-approve="' + esc(r.id) + '" type="button"><i class="fa fa-check"></i> مقبول</button>' +
            '<button class="btn btn-danger btn-xs" data-request-reject="' + esc(r.id) + '" type="button"><i class="fa fa-times"></i> رفض</button></div>'
          : "—"
    }
  ], rows, {
    searchText: (r) => [r.id, r.requester, r.status, r.place_label].join(" "),
    emptyText: "لا توجد طلبات بنرات",
    onDraw: (el) => {
      el.querySelectorAll("[data-request-approve]").forEach((b) => b.onclick = () =>
        confirmAction("هل أنت متأكد أنك تريد الموافقة على هذا الطلب؟", async () => {
          const saved = await post("/admin/country-banner-requests/" + b.dataset.requestApprove + "/approve", {});
          toast(saved.message || "تمت الموافقة على البانر بنجاح");
          await bannerRequestsPage();
        }));
      el.querySelectorAll("[data-request-reject]").forEach((b) => b.onclick = () =>
        confirmAction("هل أنت متأكد أنك تريد رفض هذا الطلب؟", async () => {
          const saved = await post("/admin/country-banner-requests/" + b.dataset.requestReject + "/reject", {});
          toast(saved.message || "تم رفض البانر بنجاح");
          await bannerRequestsPage();
        }));
    }
  });
}

async function carouselSettingsPage() {
  const data = await api("/admin/home-carousel-settings");
  const places = data.places || [];
  const hint = places.length
    ? "تظهر البنرات في: " + places.map((p) => p.label).join("، ") + "."
    : "لا توجد حاليًا صفحة تعرض البنرات: تظهر الأماكن هنا عند تركيب ميزة تعلن عن صفحة قائمة.";
  $("content").innerHTML = box("إعدادات الكاروسيل",
    '<div class="alert alert-info">' + esc(hint) + "</div>" +
    '<div class="form-group"><label for="fld_banner_country_approval">بنرات مدير الدولة</label>' +
    '<select class="form-control" id="fld_banner_country_approval">' +
    '<option value="auto"' + (data.banner_country_approval === "auto" ? " selected" : "") + ">تلقائي</option>" +
    '<option value="approve"' + (data.banner_country_approval === "approve" ? " selected" : "") + ">يحتاج موافقة</option>" +
    "</select>" +
    '<p class="grid-meta">تلقائي: يظهر البنر الذي يحفظه مدير الدولة في دولته فورًا. يحتاج موافقة: ينتظر في «طلبات البنرات» إلى أن يوافق عليه أحد مستخدمي لوحة التحكم.</p></div>' +
    (canManage()
      ? '<button class="btn btn-primary" id="saveCarouselSettings" type="button"><i class="fa fa-floppy-disk"></i> حفظ</button>'
      : '<span class="label label-warning">الحفظ متاح للمالك ومدير التطبيق فقط</span>'));
  const saveBtn = $("saveCarouselSettings");
  if (saveBtn) saveBtn.onclick = async () => {
    try {
      await patch("/admin/home-carousel-settings", {
        banner_country_approval: $("fld_banner_country_approval").value
      });
      toast("تم الحفظ");
      await carouselSettingsPage();
    } catch (e) { fail(e); }
  };
}

// ---------- games ----------
async function gamesPage() {
  const data = await api("/admin/games");
  const games = data.games || [];
  const statusLabel2 = { development: "قيد التطوير", disabled: "متوقفة", active: "مفعّلة" };
  $("content").innerHTML = gridBox("الألعاب",
    canManage() ? '<button class="btn btn-primary btn-sm" id="gameCreate" type="button"><i class="fa fa-plus"></i> إضافة لعبة</button>' : "");
  const fields = [F("name", "اسم اللعبة", "text", { required: true }), F("url", "رابط اللعبة", "url", { required: true }),
    F("category", "التصنيف"), F("description", "الوصف", "textarea", { span: true }),
    F("iconUrl", "رابط الأيقونة", "url"), F("sortOrder", "الترتيب", "number"),
    F("status", "الحالة", "select", { options: [["development", "قيد التطوير"], ["active", "مفعّلة"], ["disabled", "متوقفة"]] })];
  const editor = (g) => openForm(g ? "تعديل لعبة" : "إضافة لعبة", fields, g || { status: "development" },
    async (v) => {
      if (g) await patch("/admin/games/" + encodeURIComponent(g.id), v);
      else await post("/admin/games", v);
      toast("تم الحفظ"); await gamesPage();
    });
  mountGrid($("gridHost"), [
    { label: "اللعبة", render: (g) => (g.iconUrl ? '<img class="thumb" src="' + esc(g.iconUrl) + '" alt=""> ' : "") + "<b>" + esc(g.name) + "</b>" },
    { label: "التصنيف", render: (g) => esc(g.category || "—") },
    { label: "الرابط", render: (g) => '<span dir="ltr">' + esc(g.url || "—") + "</span>" },
    { label: "الحالة", render: (g) => '<span class="label ' + (g.status === "active" ? "label-success" : g.status === "disabled" ? "label-danger" : "label-warning") + '">' + esc(statusLabel2[g.status] || g.status) + "</span>" },
    { label: "إجراءات", render: (g) => canManage()
        ? '<div class="row-actions">' +
          '<button class="btn btn-default btn-xs" data-game-edit="' + esc(g.id) + '" type="button">تعديل</button>' +
          '<button class="btn btn-default btn-xs" data-game-status="' + esc(g.id) + '" data-next="' + (g.status === "active" ? "disabled" : "active") + '" type="button">' + (g.status === "active" ? "إيقاف" : "تفعيل") + "</button>" +
          '<button class="btn btn-default btn-xs" data-game-rounds="' + esc(g.id) + '" type="button">سجل الجولات</button>' +
          '<button class="btn btn-default btn-xs" data-game-economy="' + esc(g.id) + '" type="button">إعداد الرهانات</button>' +
          '<button class="btn btn-default btn-xs" data-game-connect="' + esc(g.id) + '" type="button">ربط اللعبة</button>' +
          '<button class="btn btn-warning btn-xs" data-game-key="' + esc(g.id) + '" type="button">مفتاح الخادم</button></div>' : "—" }
  ], games, {
    searchText: (g) => [g.name, g.category, g.status].join(" "), emptyText: "لا توجد ألعاب مسجلة",
    onDraw: (el) => {
      el.querySelectorAll("[data-game-edit]").forEach((b) => b.onclick = () => editor(games.find((g) => g.id === b.dataset.gameEdit)));
      el.querySelectorAll("[data-game-status]").forEach((b) => b.onclick = async () => {
        try {
          await api("/admin/games/" + encodeURIComponent(b.dataset.gameStatus), { method:"PATCH", body: JSON.stringify({ status: b.dataset.next }) });
          await gamesPage();
        } catch (e) { fail(e); }
      });
      el.querySelectorAll("[data-game-rounds]").forEach((b) => b.onclick = async () => {
        try {
          const result = await api("/admin/games/" + encodeURIComponent(b.dataset.gameRounds) + "/rounds");
          const rounds = result.rounds || [];
          openModal("سجل الجولات",
            rounds.length
              ? '<div class="table-responsive"><table class="table"><thead><tr><th>الجولة</th><th>الحالة</th><th>التاريخ</th></tr></thead><tbody>' +
                rounds.map((r) => "<tr><td>" + esc(r.id || r.roundId || "—") + "</td><td>" + esc(r.status || "—") + "</td><td>" + esc(dateText(r.createdAt || r.created_at)) + "</td></tr>").join("") +
                "</tbody></table></div>"
              : '<div class="loading-box">لا توجد جولات مسجلة</div>');
        } catch (e) { fail(e); }
      });
      el.querySelectorAll("[data-game-economy]").forEach((b) => b.onclick = async () => {
        try {
          const settings = (await api("/admin/games/" + encodeURIComponent(b.dataset.gameEconomy) + "/economy")).settings || {};
          openForm("إعداد الرهانات",
            [F("enabled", "تفعيل الرهانات", "checkbox"), F("minBet", "الحد الأدنى للرهان", "number"),
             F("maxBet", "الحد الأقصى للرهان", "number"), F("maxBetsPerRound", "أقصى رهانات في الجولة", "number"),
             F("maxTotalBet", "أقصى إجمالي رهان", "number"), F("maxPayout", "أقصى دفع", "number")],
            settings,
            async (v) => {
              await patch("/admin/games/" + encodeURIComponent(b.dataset.gameEconomy) + "/economy", v);
              toast("تم حفظ إعداد الرهانات");
            });
        } catch (e) { fail(e); }
      });
      el.querySelectorAll("[data-game-connect]").forEach((b) => b.onclick = () => {
        const g = games.find((x) => x.id === b.dataset.gameConnect);
        openModal("ربط اللعبة",
          '<ul class="kv-list"><li><span>API Base:</span><b dir="ltr">' + esc(API) + "</b></li>" +
          '<li><span>معرف اللعبة</span><b dir="ltr">' + esc(g.id) + "</b></li>" +
          '<li><span>رابط اللعبة</span><b dir="ltr">' + esc(g.url || "—") + "</b></li></ul>" +
          '<p style="color:var(--text-secondary);font-size:var(--fs-sm)">تتصل اللعبة بخادم Happy Live عبر مفتاح الخادم؛ لا تضعه في المتصفح أبدًا.</p>');
      });
      el.querySelectorAll("[data-game-key]").forEach((b) => b.onclick = () =>
        confirmAction("إنشاء مفتاح خادم جديد لهذه اللعبة؟ سيتوقف المفتاح القديم.", async () => {
          const result = await post("/admin/games/" + encodeURIComponent(b.dataset.gameKey) + "/server-key", {});
          openModal("مفتاح الخادم",
            '<div class="alert alert-warning">انسخ المفتاح الآن واحفظه في خادم اللعبة فقط؛ لا تضعه في المتصفح ولا يظهر مرة أخرى.</div>' +
            '<p dir="ltr" style="word-break:break-all;font-family:var(--font-mono)">' + esc(result.serverKey || result.key || "") + "</p>");
        }));
    }
  });
  if ($("gameCreate")) $("gameCreate").onclick = () => editor(null);
}

// ---------- router ----------
const PAGE_TITLES = {};
document.querySelectorAll("#sidebarMenu [data-page]").forEach((a) => {
  PAGE_TITLES[a.dataset.page] = a.querySelector(".crs-title").textContent.trim();
});
// ---------- Music 1.0.21 / Emoji 1.1.38 / Account Switch / Advanced Login ----------
async function userMusicPage() {
  const name = sessionStorage.getItem("umName") || "";
  const uploaderId = sessionStorage.getItem("umUploaderId") || "";
  const uploader = sessionStorage.getItem("umUploader") || "";
  const date = sessionStorage.getItem("umDate") || "";
  const qs = new URLSearchParams({ name, uploader_id: uploaderId, uploader, date }).toString();
  const data = await api("/admin/user-music?" + qs).catch((e) => ({ error: e.message, rows: [] }));
  $("content").innerHTML =
    (data.error ? '<div class="alert alert-danger">' + esc(data.error) + "</div>" : "") +
    box("موسيقى المستخدمين",
      '<p style="color:var(--text-muted)">الموسيقى المرفوعة من التطبيق</p>' +
      '<div class="form-grid">' +
      '<label>اسم المقطوعة <input id="umName" value="' + esc(name) + '"></label>' +
      '<label>ID الرافع <input id="umUploaderId" value="' + esc(uploaderId) + '"></label>' +
      '<label>اسم الرافع أو ID <input id="umUploader" value="' + esc(uploader) + '"></label>' +
      '<label>تاريخ الرفع <input id="umDate" type="date" value="' + esc(date) + '"></label></div>' +
      '<div class="row-actions"><button class="btn btn-primary btn-xs" id="umFilter" type="button">بحث</button></div>' +
      ((data.rows || []).length
        ? '<div class="table-responsive"><table class="table"><thead><tr><th>اسم المقطوعة</th><th>رفعها</th><th>الملف الصوتي</th><th>تاريخ الرفع</th><th></th></tr></thead><tbody>' +
          data.rows.map((r) => "<tr><td>" + esc(r.name) + "</td><td>" + esc((r.user && r.user.name) || "—") +
            (r.user && r.user.uid ? " (" + esc(r.user.uid) + ")" : "") + '</td><td><audio controls preload="none" src="' + esc(r.url) + '"></audio></td><td>' +
            esc(dateText(r.created_at)) + '</td><td>' +
            (canManage() ? '<button class="btn btn-danger btn-xs" data-um-del="' + r.id + '" type="button">حذف</button>' : "") +
            "</td></tr>").join("") + "</tbody></table></div>"
        : '<p style="color:var(--text-muted)">لا توجد بيانات</p>'));
  $("umFilter").onclick = () => {
    sessionStorage.setItem("umName", $("umName").value.trim());
    sessionStorage.setItem("umUploaderId", $("umUploaderId").value.trim());
    sessionStorage.setItem("umUploader", $("umUploader").value.trim());
    sessionStorage.setItem("umDate", $("umDate").value);
    userMusicPage();
  };
  document.querySelectorAll("[data-um-del]").forEach((b) => b.onclick = () =>
    confirmAction("حذف هذه المقطوعة؟", async () => { await del("/admin/user-music/" + b.dataset.umDel); await userMusicPage(); }));
}

function emojiTitleAr(title) {
  try { const t = JSON.parse(title); return t.ar || t.en || title; } catch (e) { return title || ""; }
}
async function emojisPage() {
  const cat = sessionStorage.getItem("emojiCat") || "";
  const data = await api("/admin/emojis?emoji_category_id=" + encodeURIComponent(cat))
    .catch((e) => ({ error: e.message, rows: [], categories: [] }));
  const cats = data.categories || [];
  const catOptions = cats.map((c) => [String(c.id), emojiTitleAr(c.title)]);
  $("content").innerHTML =
    (data.error ? '<div class="alert alert-danger">' + esc(data.error) + "</div>" : "") +
    box("الرموز التعبيرية",
      '<div class="form-grid"><label>التصنيفات <select id="emojiCat"><option value="">الكل</option>' +
      catOptions.map((o) => '<option value="' + o[0] + '"' + (o[0] === cat ? " selected" : "") + ">" + esc(o[1]) + "</option>").join("") +
      "</select></label></div>" +
      (canManage() ? '<div class="row-actions"><button class="btn btn-primary btn-xs" id="emojiCreate" type="button">إنشاء</button>' +
        '<button class="btn btn-default btn-xs" id="emojiMoveGroup" type="button">نقل</button></div>' : "") +
      ((data.rows || []).length
        ? '<div class="table-responsive"><table class="table"><thead><tr><th></th><th>الرمز</th><th>الاسم</th><th>name_en</th><th>التصنيفات</th><th>نوع الصورة</th><th>المدة</th><th>مفعّل</th><th>الترتيب</th><th></th></tr></thead><tbody>' +
          data.rows.map((r) => '<tr><td><input type="checkbox" data-emoji-check="' + r.id + '"></td><td>' +
            (/^https?:/.test(r.emoji || "") || (r.emoji || "").includes("/")
              ? '<img class="thumb" src="' + esc(r.emoji) + '" alt="">' : esc(r.emoji)) +
            "</td><td>" + esc(r.name || "") + "</td><td>" + esc(r.name_en || "") + "</td><td>" +
            esc(emojiTitleAr(r.category_title)) + "</td><td>" + esc(r.image_type || "") + "</td><td>" +
            esc(r.t_length) + "</td><td>" + (r.enable ? "نعم" : "لا") + "</td><td>" + esc(r.sort) + "</td><td>" +
            (canManage()
              ? '<button class="btn btn-default btn-xs" data-emoji-move="' + r.id + '" type="button">نقل</button> ' +
                '<button class="btn btn-primary btn-xs" data-emoji-edit="' + r.id + '" type="button">تعديل</button> ' +
                '<button class="btn btn-danger btn-xs" data-emoji-del="' + r.id + '" type="button">حذف</button>'
              : "") + "</td></tr>").join("") + "</tbody></table></div>"
        : '<p style="color:var(--text-muted)">لا توجد بيانات</p>'));
  $("emojiCat").onchange = () => { sessionStorage.setItem("emojiCat", $("emojiCat").value); emojisPage(); };
  const fields = [
    F("pid", "pid", "number"), F("name", "الاسم"), F("name_en", "name_en"),
    F("emoji", "الرمز", "text", { required: true }),
    F("emoji_category_id", "التصنيفات", "select", { options: [["", "—"]].concat(catOptions) }),
    F("image_type", "نوع الصورة", "select", { options: [["svga","svga"],["alpha","alpha"],["mp4","mp4"],["vap","vap"],["image","image"],["webp","webp"]] }),
    F("t_length", "المدة", "number"), F("enable", "مفعّل", "checkbox"), F("sort", "الترتيب", "number")
  ];
  const createBtn = $("emojiCreate");
  if (createBtn) createBtn.onclick = () => openForm("إنشاء رمز تعبيري", fields, { enable: true, image_type: "webp", t_length: 1 },
    async (v) => { await post("/admin/emojis", v); await emojisPage(); });
  document.querySelectorAll("[data-emoji-edit]").forEach((b) => b.onclick = () => {
    const row = (data.rows || []).find((r) => String(r.id) === b.dataset.emojiEdit);
    openForm("تعديل الرموز التعبيرية", fields, row || {},
      async (v) => { await patch("/admin/emojis/" + b.dataset.emojiEdit, v); await emojisPage(); });
  });
  document.querySelectorAll("[data-emoji-del]").forEach((b) => b.onclick = () =>
    confirmAction("حذف هذا الرمز؟", async () => { await del("/admin/emojis/" + b.dataset.emojiDel); await emojisPage(); }));
  const move = (ids) => {
    if (!ids.length) { toast("يرجى اختيار الفئة", true); return; }
    openForm("نقل", [F("categoryId", "اختر الفئة", "select", { options: catOptions, required: true })], {},
      async (v) => {
        if (!v.categoryId) throw Error("يرجى اختيار الفئة");
        const r = await post("/admin/emojis/move", { ids, categoryId: Number(v.categoryId) });
        toast(r.message || "تم نقل الإيموجي بنجاح");
        await emojisPage();
      }, "نقل");
  };
  document.querySelectorAll("[data-emoji-move]").forEach((b) => b.onclick = () => move([Number(b.dataset.emojiMove)]));
  const groupBtn = $("emojiMoveGroup");
  if (groupBtn) groupBtn.onclick = () => move(
    Array.from(document.querySelectorAll("[data-emoji-check]:checked")).map((c) => Number(c.dataset.emojiCheck)));
}

async function emojiCategoriesPage() {
  const data = await api("/admin/emoji-categories").catch((e) => ({ error: e.message, rows: [] }));
  $("content").innerHTML =
    (data.error ? '<div class="alert alert-danger">' + esc(data.error) + "</div>" : "") +
    box("فئات الرموز التعبيرية",
      (canManage() ? '<div class="row-actions"><button class="btn btn-primary btn-xs" id="catCreate" type="button">إنشاء</button></div>' : "") +
      ((data.rows || []).length
        ? '<div class="table-responsive"><table class="table"><thead><tr><th>العنوان</th><th>النوع</th><th>الترتيب</th><th>الرموز</th><th></th></tr></thead><tbody>' +
          data.rows.map((r) => "<tr><td>" + esc(emojiTitleAr(r.title)) + "</td><td>" + esc(r.type || "") +
            "</td><td>" + esc(r.sort) + "</td><td>" + fmt(r.emojis_count) + "</td><td>" +
            (canManage()
              ? '<button class="btn btn-primary btn-xs" data-cat-edit="' + r.id + '" type="button">تعديل</button> ' +
                '<button class="btn btn-danger btn-xs" data-cat-del="' + r.id + '" type="button">حذف</button>'
              : "") + "</td></tr>").join("") + "</tbody></table></div>"
        : '<p style="color:var(--text-muted)">لا توجد بيانات</p>'));
  const fields = [F("title", "العنوان", "textarea", { required: true, span: true }), F("type", "النوع"), F("sort", "الترتيب", "number")];
  const createBtn = $("catCreate");
  if (createBtn) createBtn.onclick = () => openForm("إنشاء فئات الرموز التعبيرية", fields, {},
    async (v) => { await post("/admin/emoji-categories", v); await emojiCategoriesPage(); });
  document.querySelectorAll("[data-cat-edit]").forEach((b) => b.onclick = () => {
    const row = (data.rows || []).find((r) => String(r.id) === b.dataset.catEdit);
    openForm("تعديل فئات الرموز التعبيرية", fields, row || {},
      async (v) => { await patch("/admin/emoji-categories/" + b.dataset.catEdit, v); await emojiCategoriesPage(); });
  });
  document.querySelectorAll("[data-cat-del]").forEach((b) => b.onclick = () =>
    confirmAction("حذف هذه الفئة؟", async () => { await del("/admin/emoji-categories/" + b.dataset.catDel); await emojiCategoriesPage(); }));
}

// ---------- word filter 1.1.10 + rewards 1.4.3 + live 1.0.112 + gifts 1.3.11 ----------
async function sensitiveWordsPage() {
  const lang = sessionStorage.getItem("wfLang") || "ar";
  const show = sessionStorage.getItem("wfShow") === "1";
  const data = await api("/admin/sensitive-words?lang=" + encodeURIComponent(lang))
    .catch((e) => ({ error: e.message, languages: [], rows: [] }));
  const mask = (term) => {
    const t = String(term || "");
    if (show || t.length <= 2) return t;
    return t[0] + "*".repeat(Math.max(2, t.length - 2)) + t[t.length - 1];
  };
  $("content").innerHTML =
    (data.error ? '<div class="alert alert-danger">' + esc(data.error) + "</div>" : "") +
    box("فلتر الكلمات",
      '<div class="row-actions">' +
      (data.languages || []).map((l) =>
        '<button class="btn btn-' + (l.lang === lang ? "primary" : "default") + ' btn-xs" data-wf-lang="' +
        esc(l.lang) + '" type="button">' + esc(l.lang) + " (" + fmt(l.total) + ")</button>").join(" ") +
      ' <button class="btn btn-default btn-xs" id="wfToggle" type="button">' +
      (show ? "إخفاء الكلمات" : "إظهار الكلمات") + "</button>" +
      (canManage() ? ' <button class="btn btn-primary btn-xs" id="wfAdd" type="button">إضافة كلمات</button>' : "") +
      "</div>" +
      ((data.rows || []).length
        ? '<div class="table-responsive"><table class="table"><thead><tr><th>كلمة</th><th>الاستبدال</th><th>نشط</th><th>أُنشئت في</th><th></th></tr></thead><tbody>' +
          data.rows.map((r) => "<tr><td>" + esc(mask(r.term)) + "</td><td>" + esc(r.replacement || "***") +
            "</td><td>" + (Number(r.is_active) ? '<span class="label label-success">نعم</span>' : '<span class="label">لا</span>') +
            "</td><td>" + esc(dateText(r.created_at)) + "</td><td>" +
            (canManage()
              ? '<button class="btn btn-primary btn-xs" data-wf-edit="' + r.id + '" type="button">تعديل</button> ' +
                '<button class="btn btn-danger btn-xs" data-wf-del="' + r.id + '" type="button">حذف</button>'
              : "") + "</td></tr>").join("") + "</tbody></table></div>"
        : "<p><b>لا توجد كلمات في هذه القائمة بعد</b><br>أضف الكلمات الممنوعة في هذه اللغة، كلمة في كل سطر.</p>"));
  document.querySelectorAll("[data-wf-lang]").forEach((b) => b.onclick = () => {
    sessionStorage.setItem("wfLang", b.dataset.wfLang); sensitiveWordsPage();
  });
  $("wfToggle").onclick = () => {
    sessionStorage.setItem("wfShow", show ? "0" : "1"); sensitiveWordsPage();
  };
  const addBtn = $("wfAdd");
  if (addBtn) addBtn.onclick = () => openForm("إضافة كلمات",
    [F("lang", "اللغة", "text", { required: true }),
     F("words", "الكلمات", "textarea", { required: true, span: true, placeholder: "كلمة في كل سطر. الكلمة الموجودة في هذه القائمة لا تُضاف مرة أخرى." })],
    { lang }, async (v) => {
      const r = await post("/admin/sensitive-words", v);
      toast(r.message || "تمت الإضافة");
      sessionStorage.setItem("wfLang", v.lang);
      await sensitiveWordsPage();
    }, "إضافة كلمات");
  document.querySelectorAll("[data-wf-edit]").forEach((b) => b.onclick = () => {
    const row = (data.rows || []).find((r) => String(r.id) === b.dataset.wfEdit) || {};
    openForm("تعديل كلمة",
      [F("term", "كلمة", "text", { required: true }), F("replacement", "الاستبدال"),
       F("is_active", "نشط", "checkbox")],
      { term: row.term, replacement: row.replacement, is_active: Number(row.is_active) === 1 },
      async (v) => { await patch("/admin/sensitive-words/" + b.dataset.wfEdit, v); await sensitiveWordsPage(); });
  });
  document.querySelectorAll("[data-wf-del]").forEach((b) => b.onclick = () =>
    confirmAction("حذف هذه الكلمة؟", async () => { await del("/admin/sensitive-words/" + b.dataset.wfDel); await sensitiveWordsPage(); }));
}

async function rewardsPage() {
  const surface = sessionStorage.getItem("rewardSurface") || "daily_prize";
  const data = await api("/admin/rewards/options?surface=" + encodeURIComponent(surface))
    .catch((e) => ({ error: e.message, options: [], surfaces: [], wares: [], gifts: [] }));
  const grants = await api("/admin/rewards/grants").catch(() => ({ rows: [] }));
  const kindOptions = (data.options || []).map((o) => [o.kind, o.label]);
  $("content").innerHTML =
    (data.error ? '<div class="alert alert-danger">' + esc(data.error) + "</div>" : "") +
    box("المكافآت",
      '<div class="row-actions"><label>السطح <select id="rewardSurface" class="form-control">' +
      (data.surfaces || []).map((s) => '<option value="' + esc(s) + '"' + (s === surface ? " selected" : "") + ">" + esc(s) + "</option>").join("") +
      "</select></label> " +
      (canManage() ? '<button class="btn btn-primary btn-xs" id="rewardGrant" type="button">منح مكافأة</button>' : "") +
      "</div><p>الأنواع المعروضة على هذا السطح: " +
      esc((data.options || []).map((o) => o.label).join("، ") || "لا شيء") + "</p>") +
    box("سجل الدفع",
      (grants.rows || []).length
        ? '<div class="table-responsive"><table class="table"><thead><tr><th>السطح</th><th>النوع</th><th>المستخدم</th><th>الهدف/المبلغ</th><th>مفتاح الدفعة</th><th>التاريخ</th></tr></thead><tbody>' +
          grants.rows.map((r) => "<tr><td>" + esc(r.surface) + "</td><td>" + esc(r.kind) + "</td><td>" +
            esc(r.user_name || r.user_id) + "</td><td>" + esc(r.target || fmt(r.amount)) + "</td><td>" +
            esc(r.grant_key) + "</td><td>" + esc(dateText(r.created_at)) + "</td></tr>").join("") +
          "</tbody></table></div>"
        : '<p style="color:var(--text-muted)">لا توجد دفعات بعد</p>');
  $("rewardSurface").onchange = () => {
    sessionStorage.setItem("rewardSurface", $("rewardSurface").value); rewardsPage();
  };
  const grantBtn = $("rewardGrant");
  if (grantBtn) grantBtn.onclick = () => openForm("منح مكافأة",
    [F("userId", "المستخدم (المعرف أو Happy ID)", "text", { required: true }),
     F("kind", "نوع المكافأة", "select", { options: kindOptions }),
     F("amount", "الكمية (كوينز/عدد الهدايا)", "number"),
     F("target", "العنصر (معرف منتج المتجر أو الهدية)"),
     F("days", "الأيام (لعنصر المتجر فقط)", "number")],
    {}, async (v) => {
      const r = await post("/admin/rewards/grant", Object.assign({ surface }, v));
      toast(r.message || "تم منح المكافأة");
      await rewardsPage();
    });
}

async function liveRoomsPage() {
  const data = await api("/admin/live-rooms").catch((e) => ({ error: e.message, rows: [] }));
  $("content").innerHTML =
    (data.error ? '<div class="alert alert-danger">' + esc(data.error) + "</div>" : "") +
    box("البثوث",
      (canManage() ? '<div class="row-actions"><button class="btn btn-primary btn-xs" id="liveCreate" type="button">إنشاء</button></div>' : "") +
      ((data.rows || []).length
        ? '<div class="table-responsive"><table class="table"><thead><tr><th>ID</th><th>صاحب البث</th><th>اسم البث</th><th>حالة البث</th><th>المشاهدون حتى الآن</th><th>أعلى بث</th><th>مثبت</th><th></th></tr></thead><tbody>' +
          data.rows.map((r) => "<tr><td>" + r.id + "</td><td>" + esc((r.owner || {}).name || r.owner_id) +
            "</td><td>" + esc(r.title) + "</td><td>" +
            (r.is_live ? '<span class="label label-success">على الهواء</span>' : '<span class="label">متوقف</span>') +
            "</td><td>" + fmt(r.live_viewers_total) + "</td><td>" + (Number(r.is_top) ? "نعم" : "لا") +
            "</td><td>" + (Number(r.pin) ? "نعم" : "لا") + "</td><td>" +
            (canManage()
              ? '<button class="btn btn-primary btn-xs" data-live-edit="' + r.id + '" type="button">تعديل</button> ' +
                '<button class="btn btn-danger btn-xs" data-live-del="' + r.id + '" type="button">حذف</button>'
              : "") + "</td></tr>").join("") + "</tbody></table></div>"
        : '<p style="color:var(--text-muted)">لا توجد بثوث بعد</p>'));
  const fields = [F("title", "اسم البث", "text", { required: true }), F("intro", "وصف البث", "textarea", { span: true }),
    F("numid", "معرف مخصص"), F("cover", "صورة البث", "url"),
    F("is_top", "أعلى بث (ترتيب الـAPI)", "checkbox"), F("pin", "مثبت", "checkbox")];
  const createBtn = $("liveCreate");
  if (createBtn) createBtn.onclick = () => openForm("إنشاء بث",
    [F("owner_id", "صاحب البث (المعرف أو Happy ID)", "text", { required: true })].concat(fields), {},
    async (v) => { await post("/admin/live-rooms", v); await liveRoomsPage(); });
  document.querySelectorAll("[data-live-edit]").forEach((b) => b.onclick = () => {
    const row = (data.rows || []).find((r) => String(r.id) === b.dataset.liveEdit) || {};
    openForm("تعديل البث", fields,
      { title: row.title, intro: row.intro, numid: row.numid, cover: row.cover,
        is_top: Number(row.is_top) === 1, pin: Number(row.pin) === 1 },
      async (v) => { await patch("/admin/live-rooms/" + b.dataset.liveEdit, v); await liveRoomsPage(); });
  });
  document.querySelectorAll("[data-live-del]").forEach((b) => b.onclick = () =>
    confirmAction("حذف هذا البث؟", async () => { await del("/admin/live-rooms/" + b.dataset.liveDel); await liveRoomsPage(); }));
}

async function liveReportsPage() {
  const data = await api("/admin/live-reports").catch((e) => ({ error: e.message, rows: [] }));
  $("content").innerHTML =
    (data.error ? '<div class="alert alert-danger">' + esc(data.error) + "</div>" : "") +
    box("بلاغات البث — بلاغات قدّمها مستخدمون ضد شخص داخل البث",
      (data.rows || []).length
        ? '<div class="table-responsive"><table class="table"><thead><tr><th>مقدّم البلاغ</th><th>المُبلَّغ عنه</th><th>النوع</th><th>التفاصيل</th><th>تاريخ البلاغ</th></tr></thead><tbody>' +
          data.rows.map((r) => "<tr><td>" + esc(r.reporter_name || r.user_id) + "</td><td>" +
            esc(r.reported_name || r.reported_user_id) + "</td><td>" + esc(r.type) + "</td><td>" +
            esc(r.details) + "</td><td>" + esc(dateText(r.created_at)) + "</td></tr>").join("") +
          "</tbody></table></div>"
        : '<p style="color:var(--text-muted)">لا توجد بلاغات بعد</p>');
}

async function liveEngineSettingsPage() {
  const data = await api("/admin/live-engine-settings").catch((e) => ({ error: e.message, settings: {} }));
  const s = data.settings || {};
  $("content").innerHTML =
    (data.error ? '<div class="alert alert-danger">' + esc(data.error) + "</div>" : "") +
    box("UTD Stream — محرك الصوت/الفيديو اللحظي — بيانات الاعتماد والإعدادات والـwebhooks",
      '<p>محرك الويب الحالي: Agora. مفاتيح UTD Stream تُحفظ هنا لقرار المحرك.</p>' +
      '<div class="form-grid">' +
      fieldHtml(F("base_url", "رابط الخادم الأساسي", "url"), s["live.utd_stream.base_url"]) +
      fieldHtml(F("app_key", "مفتاح التطبيق"), s["live.utd_stream.app_key"]) +
      fieldHtml(F("server_secret", "سر الخادم", "password"), "") +
      fieldHtml(F("callback_secret", "سر الاستدعاء — يُستخدم للتحقق من توقيعات الـwebhook", "password"), "") +
      "</div>" +
      (s["live.utd_stream.server_secret"] ? "<p>" + esc(s["live.utd_stream.server_secret"]) + "</p>" : "") +
      '<label class="checkbox-line"><input type="checkbox" id="showVoiceRooms"' +
      (s["live.show_voice_rooms"] === "true" ? " checked" : "") +
      "> عرض الغرف الصوتية الشغالة في صفحة البث المباشر (مقفول افتراضيًا)</label>" +
      (canManage() ? '<div class="row-actions"><button class="btn btn-primary btn-xs" id="liveEngineSave" type="button">حفظ</button></div>' : ""));
  const save = $("liveEngineSave");
  if (save) save.onclick = async () => {
    try {
      await post("/admin/live-engine-settings", {
        "live.utd_stream.base_url": $("fld_base_url").value.trim(),
        "live.utd_stream.app_key": $("fld_app_key").value.trim(),
        "live.utd_stream.server_secret": $("fld_server_secret").value.trim(),
        "live.utd_stream.callback_secret": $("fld_callback_secret").value.trim(),
        "live.show_voice_rooms": $("showVoiceRooms").checked,
      });
      toast("تم الحفظ");
      await liveEngineSettingsPage();
    } catch (e) { fail(e); }
  };
}

async function giftCategoriesPage() {
  const data = await api("/admin/gift-categories").catch((e) => ({ error: e.message, rows: [] }));
  const titleAr = (t) => (t && typeof t === "object" ? t.ar || Object.values(t)[0] || "" : t || "");
  $("content").innerHTML =
    (data.error ? '<div class="alert alert-danger">' + esc(data.error) + "</div>" : "") +
    box("فئات الهدايا",
      (canManage() ? '<div class="row-actions"><button class="btn btn-primary btn-xs" id="giftCatCreate" type="button">إنشاء</button></div>' : "") +
      ((data.rows || []).length
        ? '<div class="table-responsive"><table class="table"><thead><tr><th>العنوان</th><th>النوع</th><th>الترتيب</th><th>الهدايا</th><th></th></tr></thead><tbody>' +
          data.rows.map((r) => "<tr><td>" + esc(titleAr(r.title)) + "</td><td>" + esc(r.type || "") +
            "</td><td>" + esc(r.sort) + "</td><td>" + fmt(r.gifts_count) + "</td><td>" +
            (canManage()
              ? '<button class="btn btn-primary btn-xs" data-gcat-edit="' + r.id + '" type="button">تعديل</button> ' +
                '<button class="btn btn-danger btn-xs" data-gcat-del="' + r.id + '" type="button">حذف</button>'
              : "") + "</td></tr>").join("") + "</tbody></table></div>"
        : '<p style="color:var(--text-muted)">لا توجد بيانات</p>'));
  const fields = [F("title", "العنوان", "text", { required: true }), F("type", "النوع"), F("sort", "الترتيب", "number")];
  const createBtn = $("giftCatCreate");
  if (createBtn) createBtn.onclick = () => openForm("إنشاء فئة هدايا", fields, {},
    async (v) => { await post("/admin/gift-categories", v); await giftCategoriesPage(); });
  document.querySelectorAll("[data-gcat-edit]").forEach((b) => b.onclick = () => {
    const row = (data.rows || []).find((r) => String(r.id) === b.dataset.gcatEdit) || {};
    openForm("تعديل فئة هدايا", fields, { title: titleAr(row.title), type: row.type, sort: row.sort },
      async (v) => { await patch("/admin/gift-categories/" + b.dataset.gcatEdit, v); await giftCategoriesPage(); });
  });
  document.querySelectorAll("[data-gcat-del]").forEach((b) => b.onclick = () =>
    confirmAction("حذف هذه الفئة؟", async () => { await del("/admin/gift-categories/" + b.dataset.gcatDel); await giftCategoriesPage(); }));
}

async function giftSummaryPage() {
  const data = await api("/admin/gift-summary").catch((e) => ({ error: e.message, totals: {}, top: [] }));
  const t = data.totals || {};
  $("content").innerHTML =
    (data.error ? '<div class="alert alert-danger">' + esc(data.error) + "</div>" : "") +
    '<div class="row">' +
    smallBox(t.sends, "مرات الإرسال", "fa-gift", "aqua") +
    smallBox(t.total_coins, "إجمالي الكوينز", "fa-coins", "green") +
    smallBox(t.platform_coins, "نصيب المنصة", "fa-building", "yellow") +
    smallBox(t.receiver_coins, "نصيب المستقبل", "fa-user", "red") + "</div>" +
    box("ملخص الهدايا",
      (data.top || []).length
        ? '<div class="table-responsive"><table class="table"><thead><tr><th>الهدية</th><th>مرات الإرسال</th><th>الإجمالي</th></tr></thead><tbody>' +
          data.top.map((r) => "<tr><td>" + esc(r.gift_name || r.gift_id) + "</td><td>" + fmt(r.sends) +
            "</td><td>" + fmt(r.total) + "</td></tr>").join("") + "</tbody></table></div>"
        : '<p style="color:var(--text-muted)">لا توجد هدايا مرسلة بعد</p>');
}

async function giftBannerRangesPage() {
  const data = await api("/admin/gift-banner-ranges").catch((e) => ({ error: e.message, rows: [] }));
  $("content").innerHTML =
    (data.error ? '<div class="alert alert-danger">' + esc(data.error) + "</div>" : "") +
    box("نطاقات بانر الهدية",
      (canManage() ? '<div class="row-actions"><button class="btn btn-primary btn-xs" id="rangeCreate" type="button">إنشاء</button></div>' : "") +
      ((data.rows || []).length
        ? '<div class="table-responsive"><table class="table"><thead><tr><th>من كوين</th><th>إلى كوين</th><th>صورة البانر</th><th>نوعها</th><th>الحالة</th><th></th></tr></thead><tbody>' +
          data.rows.map((r) => "<tr><td>" + fmt(r.min_coins) + "</td><td>" + fmt(r.max_coins) + "</td><td>" +
            (r.banner_image ? '<img class="thumb" src="' + esc(r.banner_image) + '" alt="">' : "—") +
            "</td><td>" + esc(r.image_type || "") + "</td><td>" +
            (Number(r.status) ? '<span class="label label-success">نشط</span>' : '<span class="label">موقوف</span>') +
            "</td><td>" +
            (canManage()
              ? '<button class="btn btn-primary btn-xs" data-range-edit="' + r.id + '" type="button">تعديل</button> ' +
                '<button class="btn btn-danger btn-xs" data-range-del="' + r.id + '" type="button">حذف</button>'
              : "") + "</td></tr>").join("") + "</tbody></table></div>"
        : '<p style="color:var(--text-muted)">لا توجد نطاقات بعد</p>'));
  const fields = [F("min_coins", "من كوين", "number"), F("max_coins", "إلى كوين", "number"),
    F("banner_image", "صورة البانر", "url"), F("image_type", "نوع الصورة"), F("status", "الحالة", "checkbox")];
  const createBtn = $("rangeCreate");
  if (createBtn) createBtn.onclick = () => openForm("إنشاء نطاق بانر هدية", fields, { status: true },
    async (v) => { await post("/admin/gift-banner-ranges", v); await giftBannerRangesPage(); });
  document.querySelectorAll("[data-range-edit]").forEach((b) => b.onclick = () => {
    const row = (data.rows || []).find((r) => String(r.id) === b.dataset.rangeEdit) || {};
    openForm("تعديل نطاق بانر هدية", fields,
      Object.assign({}, row, { status: Number(row.status) === 1 }),
      async (v) => { await patch("/admin/gift-banner-ranges/" + b.dataset.rangeEdit, v); await giftBannerRangesPage(); });
  });
  document.querySelectorAll("[data-range-del]").forEach((b) => b.onclick = () =>
    confirmAction("حذف هذا النطاق؟", async () => { await del("/admin/gift-banner-ranges/" + b.dataset.rangeDel); await giftBannerRangesPage(); }));
}

async function giftSettingsPage() {
  const data = await api("/admin/gift-settings").catch((e) => ({ error: e.message, settings: {} }));
  const s = data.settings || {};
  $("content").innerHTML =
    (data.error ? '<div class="alert alert-danger">' + esc(data.error) + "</div>" : "") +
    box("إعدادات الهدايا",
      '<div class="form-grid">' +
      fieldHtml(F("total_gift_price", "عرض البانر من (كوينز) — فارغ يعني 2000", "number"), s.total_gift_price) +
      fieldHtml(F("gift_combo_normal", "كومبو الهدايا العادية (ثوانٍ)", "number"), s.gift_combo_normal) +
      fieldHtml(F("gift_combo_lucky", "كومبو هدايا الحظ (ثوانٍ)", "number"), s.gift_combo_lucky) +
      "</div>" +
      '<label class="checkbox-line"><input type="checkbox" id="closeOpenGifts"' +
      (s.close_open_gifts === "1" || s.close_open_gifts == null ? " checked" : "") +
      "> إرسال الهدايا مفتوح</label>" +
      (canManage() ? '<div class="row-actions"><button class="btn btn-primary btn-xs" id="giftSettingsSave" type="button">حفظ</button></div>' : ""));
  const save = $("giftSettingsSave");
  if (save) save.onclick = async () => {
    try {
      await post("/admin/gift-settings", {
        total_gift_price: Number($("fld_total_gift_price").value || 2000),
        gift_combo_normal: Number($("fld_gift_combo_normal").value || 0),
        gift_combo_lucky: Number($("fld_gift_combo_lucky").value || 0),
        close_open_gifts: $("closeOpenGifts").checked,
      });
      toast("تم الحفظ");
      await giftSettingsPage();
    } catch (e) { fail(e); }
  };
}

async function accountSwitchSettingsPage() {
  const data = await api("/admin/account-switch/settings").catch((e) => ({ error: e.message, register_account: 3 }));
  $("content").innerHTML =
    (data.error ? '<div class="alert alert-danger">' + esc(data.error) + "</div>" : "") +
    box("حسابات مسجّلة",
      '<div class="form-grid"><label>حساب مسجّل ' +
      '<input id="registerAccount" type="number" min="1" max="1000" dir="ltr" value="' + esc(data.register_account) + '">' +
      '<small style="color:var(--text-muted)">عدد الحسابات التي يمكن تسجيلها بنفس الجهاز</small></label></div>' +
      (canManage() ? '<div class="row-actions"><button class="btn btn-primary btn-xs" id="registerAccountSave" type="button">حفظ</button></div>' : ""));
  const save = $("registerAccountSave");
  if (save) save.onclick = async () => {
    try {
      const r = await post("/admin/account-switch/settings",
        { register_account: Number($("registerAccount").value) });
      toast(r.message || "تم تحديث الإعدادات بنجاح!");
      await accountSwitchSettingsPage();
    } catch (e) { fail(e); }
  };
}

async function googleLoginBox() {
  const host = $("googleLoginBox");
  if (!host) return;
  const data = await api("/admin/login-methods/google").catch((e) => ({ error: e.message }));
  host.innerHTML = box("تسجيل الدخول بـGoogle",
    (data.error ? '<div class="alert alert-danger">' + esc(data.error) + "</div>" : "") +
    '<p style="color:var(--text-secondary);font-size:var(--fs-sm)">تسجيل الدخول بحساب Google — الخادم يتحقق من رموز Google مقابل OAuth Client ID هذا.</p>' +
    '<div class="form-grid">' +
    '<label>إظهار تسجيل الدخول بـGoogle <select id="googleEnabled">' +
    '<option value="yes"' + (data.google_login_enabled !== "no" ? " selected" : "") + '>نعم</option>' +
    '<option value="no"' + (data.google_login_enabled === "no" ? " selected" : "") + '>لا</option></select>' +
    '<small style="color:var(--text-muted)">عند اختيار لا يختفي زر Google من شاشات الدخول ويرفض الخادم الدخول بـGoogle. باقي طرق الدخول لا تتأثر.</small></label>' +
    '<label>Google OAuth Client ID <input id="googleClientId" dir="ltr" value="' + esc(data.google_client_id || "") + '">' +
    '<small style="color:var(--text-muted)">OAuth Client ID من نوع WEB من Google Cloud Console ← APIs &amp; Services ← Credentials (نفس مدخل client_type 3 داخل google-services.json). الخادم يتحقق أن رموز تسجيل الدخول بـGoogle صادرة لهذا الـID. اتركه فارغاً لاستخدام قيمة .env على الخادم.</small></label></div>' +
    '<h4>إعداد تسجيل الدخول بـGoogle</h4>' +
    '<p style="color:var(--text-secondary);font-size:var(--fs-sm)">نفّذ هذه الخطوات مرة واحدة؛ يظهر زر الدخول في التطبيق بعد انتهائها.</p>' +
    '<ol style="line-height:1.9">' +
    '<li><b>فتح Google Cloud Console</b> — من Google Cloud Console افتح APIs &amp; Services، ثم Credentials، وأنشئ OAuth client ID من نوع Web application.</li>' +
    '<li><b>أنشئ OAuth client</b></li>' +
    '<li><b>انسخ Web client ID</b> — الصق Client ID (ينتهي بـ .apps.googleusercontent.com) في الخانة أعلاه واحفظ. السيرفر يقبل فقط رموز Google الصادرة لهذا الـID.</li>' +
    '<li><b>أضف التطبيق إلى Firebase</b> — في Firebase Authentication فعّل مزوّد Google، وأضف بصمتي SHA-1 وSHA-256 لتطبيق Android، وضع ملف google-services.json الجديد داخل بناء التطبيق.</li>' +
    '<li>اضغط اختبار الاتصال: يتحقق من الـID ومن أن Google يرد من هذا السيرفر.</li></ol>' +
    '<h4>الاتصال</h4><p style="color:var(--text-secondary);font-size:var(--fs-sm)">يتحقق بالمفاتيح المحفوظة أن المزوّد يرد. لا يسجّل دخول أحد.</p>' +
    (canManage()
      ? '<div class="row-actions"><button class="btn btn-primary btn-xs" id="googleSave" type="button">حفظ</button>' +
        '<button class="btn btn-default btn-xs" id="googleTest" type="button">اختبار الاتصال</button></div>'
      : ""));
  const save = $("googleSave");
  if (save) save.onclick = async () => {
    try {
      await post("/admin/login-methods/google", {
        google_login_enabled: $("googleEnabled").value,
        google_client_id: $("googleClientId").value.trim()
      });
      toast("تم الحفظ");
      await googleLoginBox();
    } catch (e) { fail(e); }
  };
  const test = $("googleTest");
  if (test) test.onclick = async () => {
    try {
      const r = await post("/admin/login-methods/google/test", {});
      toast(r.message || "الـID صحيح الشكل وGoogle يرد.");
    } catch (e) { fail(e); }
  };
}


async function render() {
  $("pageTitle").textContent = PAGE_TITLES[page] || "لوحة الإدارة";
  $("pageCrumb").textContent = PAGE_TITLES[page] || "لوحة الإدارة";
  document.querySelectorAll("#sidebarMenu [data-page]").forEach((a) => {
    const active = a.dataset.page === page;
    a.classList.toggle("active", active);
    if (active) {
      const tree = a.closest(".crs-tree");
      if (tree) tree.classList.add("crs-open");
    }
  });
  $("content").innerHTML = '<div class="loading-box"><i class="fa fa-spinner fa-spin"></i> جارٍ تحميل البيانات…</div>';
  try {
    if (page === "overview") await overviewPage();
    else if (page === "user-statistics") await statisticsPage();
    else if (page === "users") await usersPage();
    else if (page === "deletion-requests") await deletionRequestsPage();
    else if (page === "moderation") await bansPage();
    else if (page === "regions") await regionsPage();
    else if (page === "notifications") await notificationsPage();
    else if (page === "admin-accounts") await adminAccountsPage();
    else if (page === "roles") await rolesPage();
    else if (page === "audit") await auditPage();
    else if (page === "moderators") await moderatorsPage();
    else if (page === "app-settings") await appSettingsPage("general");
    else if (page === "third-party") await thirdPartyPage();
    else if (page === "languages") await languagesPage();
    else if (page === "translations") await translationsPage();
    else if (page === "pages") await pagesPage();
    else if (page === "app-features") await appSettingsPage("features");
    else if (page === "default-screen") await appSettingsPage("default-screen");
    else if (page === "account") await accountPage();
    else if (page === "app-theme" || page === "themes") await appThemePage();
    else if (page === "mic-style") await micStylePage();
    else if(page==="games")await gamesPage();
    else if (page === "ranking-board") await rankingBoardPage();
    else if (page === "ranking-frames") await rankingFramesPage();
    else if (page === "daily-gift-types") await dailyGiftTypesPage();
    else if (page === "user-music") await userMusicPage();
    else if (page === "emojis") await emojisPage();
    else if (page === "emoji-categories") await emojiCategoriesPage();
    else if (page === "account-switch-settings") await accountSwitchSettingsPage();
    else if (page === "home_carousels") await homeCarouselsPage();
    else if (page === "banners") await splashBannersPage();
    else if (page === "country-banner-requests") await bannerRequestsPage();
    else if (page === "home-carousel-settings") await carouselSettingsPage();
    else if (page === "chat-conversations") await chatConversationsPage();
    else if (page === "chat-stats") await chatStatsPage();
    else if (page === "chat-reports") await chatReportsPage();
    else if (page === "chat-settings") await chatSettingsPage();
    else if (page === "chat-pusher") await chatPusherPage();
    else if (page === "profile-reports" || page === "profile-settings" || page === "countries") await profileAdminPage();
    else if (page === "gifts") await giftsPage();
    else if (page === "gift-custom") await giftCustomPage();
    else if (page === "events" || page === "event-reports" || page === "general-rols") await eventsPage();
    else if (page === "levels" || page === "host-level" || page === "badges" || page === "medals") await levelsPage();
    else if (page === "rewards") await rewardsPage();
    else if (page === "word-filter") await sensitiveWordsPage();
    else if (page === "live-rooms") await liveRoomsPage();
    else if (page === "live-reports") await liveReportsPage();
    else if (page === "live-engine-settings") await liveEngineSettingsPage();
    else if (page === "gift-categories") await giftCategoriesPage();
    else if (page === "gift-summary") await giftSummaryPage();
    else if (page === "gift-banner-ranges") await giftBannerRangesPage();
    else if (page === "gift-settings") await giftSettingsPage();
    else if (page === "rooms") await roomsPage();
    else if (page === "room-categories") await roomCategoriesPage();
    else if (page === "bans-rooms") await bansRoomsPage();
    else if (page === "room-settings") await roomSettingsPage();
    else if (page === "room-levels") await roomLevelsPage();
    else if (page === "reports") await roomReportsPage();
    else if (page === "pk") await pkPage();
    else if (page === "cannon") await cannonPage();
    else if (page === "store") await storePage();
    else if (page === "posts" || page === "moments" || page === "moments-comments") await momentsAdminPage();
    else if (page === "moment-reports") await momentReportsPage();
    else if (page === "app-earned") await appEarnedPage();
    else if (page === "wallet-settings" || page === "charging-settings" || page === "exchange-rates") await walletSettingsPage();
    else if (page === "coin-reports" || page === "coin-ledger" || page === "recharge-records") await coinReportsPage();
    else if (page === "withdrawals" || page === "withdrawal-methods") await walletWithdrawalsPage();
    else if (page === "charging-packages" || page === "charging-gateways" || page === "payment-coins") await paymentCoinsPage();
    else if (page === "charging-orders" || page === "trxs") await trxsPage();
    else if (page === "held-orders") await heldOrdersPage();
    else if (page === "payment-refunds") await paymentRefundsPage();
    else if (page === "charge-agencies") await chargeAgenciesPage();
    else if (page === "agency-topup-requests") await agencyRequestsPage("topup");
    else if (page === "agency-withdraw-requests") await agencyRequestsPage("withdraw");
    else if (page === "wallets" || page === "wallet") await walletsPage();
    else if (page === "support-tickets") await supportTicketsPage();
    else if (COLLECTIONS[page]) await collectionPage(page);
    else await overviewPage();
  } catch (e) {
    $("content").innerHTML = '<div class="alert alert-danger"><b>تعذر تحميل القسم:</b> ' + esc(e.message) +
      (e.code === "panel_migration_pending" ? " — طبّق هجرة 0076 على D1 ثم أعد المحاولة." : "") +
      '</div><button class="btn btn-primary" id="retryRender" type="button">إعادة المحاولة</button>';
    $("retryRender").onclick = render;
  }
}
function goto(nextPage) {
  page = nextPage || "overview";
  if (location.hash !== "#/" + page) history.replaceState(null, "", "#/" + page);
  document.body.classList.remove("mobile-nav-open");
  render();
}

// ---------- Batch 5: moments 1.4.25 / wallet 1.26.1 /
// payment-gateways 1.10.186 / animated-media 1.1.3 ----------
async function momentsAdminPage() {
  const data = await api("/admin/moments");
  const rows = data.rows || [];
  $("content").innerHTML = gridBox("اللحظات");
  mountGrid($("gridHost"), [
    { label: "الكاتب", render: (r) => esc(r.authorName || "—") + (r.authorUid ? " (" + esc(r.authorUid) + ")" : "") },
    { label: "المنشور", render: (r) => esc(String(r.content || "").slice(0, 100)) },
    { label: "المشاهدات", render: (r) => fmt(r.views) },
    { label: "إعجاب", render: (r) => fmt(r.likes) },
    { label: "تعليق", render: (r) => fmt(r.comments) },
    { label: "هدايا", render: (r) => fmt(r.gifts) },
    { label: "الحالة", render: (r) => badge(r.status) },
    { label: "وقت النشر", render: (r) => esc(dateText(r.createdAt)) },
    { label: "إجراء", render: (r) =>
        '<div class="row-actions"><button class="btn btn-default btn-xs" data-moment-view="' + esc(r.id) + '" type="button">عرض</button>' +
        (canManage() && r.status !== "deleted"
          ? '<button class="btn btn-danger btn-xs" data-moment-delete="' + esc(r.id) + '" type="button">حذف</button>' : "") + "</div>" }
  ], rows, {
    searchText: (r) => [r.authorName, r.content].join(" "),
    emptyText: "لم يتم العثور على لحظات",
    onDraw: (el) => {
      el.querySelectorAll("[data-moment-view]").forEach((b) => b.onclick = () => momentDetailPage(b.dataset.momentView));
      el.querySelectorAll("[data-moment-delete]").forEach((b) => b.onclick = async () => {
        try { await del("/admin/moments/" + encodeURIComponent(b.dataset.momentDelete)); await momentsAdminPage(); }
        catch (e) { fail(e); }
      });
    }
  });
}
async function momentDetailPage(id) {
  const data = await api("/admin/moments/" + encodeURIComponent(id));
  const m = data.moment || {};
  const images = (data.images || []).map((img) =>
    '<span style="display:inline-block;margin:4px"><img class="thumb" src="' + esc(img.image) + '" alt="">' +
    (canManage() ? '<button class="btn btn-danger btn-xs" data-img-delete="' + esc(img.id) + '" type="button">حذف الصورة</button>' : "") + "</span>").join("");
  const comments = (data.comments || []).map((c) =>
    "<tr><td>" + esc(c.authorName || "—") + "</td><td>" + esc(c.content) + "</td><td>" + esc(dateText(c.createdAt)) + "</td>" +
    "<td>" + (canManage() ? '<button class="btn btn-danger btn-xs" data-comment-delete="' + esc(c.id) + '" type="button">حذف التعليق</button>' : "") + "</td></tr>").join("");
  const likes = (data.likes || []).map((l) => "<tr><td>" + esc(l.name || "—") + "</td></tr>").join("");
  const gifts = (data.gifts || []).map((g) =>
    "<tr><td>" + esc(g.giftName) + "</td><td>" + fmt(g.giftNum) + "</td><td>" + fmt(g.total) + "</td><td>" + esc(g.senderName || "—") + "</td></tr>").join("");
  $("content").innerHTML =
    '<button class="btn btn-default" id="momentBack" type="button">رجوع للحظات</button>' +
    box("المنشور", "<p><b>الكاتب:</b> " + esc(m.authorName || "—") + "</p><p><b>وقت النشر:</b> " +
      esc(dateText(m.created_at)) + "</p><p><b>المشاهدات:</b> " + fmt(m.views_count) + "</p><p>" + esc(m.content || "") + "</p>") +
    box("الصور", images || "مفيش صور في اللحظة دي.") +
    box("التعليقات", comments
      ? '<div class="table-responsive"><table class="table"><thead><tr><th>الكاتب</th><th>التعليق</th><th>الوقت</th><th></th></tr></thead><tbody>' + comments + "</tbody></table></div>"
      : "مفيش تعليقات لسه.") +
    box("الإعجابات", likes
      ? '<div class="table-responsive"><table class="table"><tbody>' + likes + "</tbody></table></div>"
      : "مفيش إعجابات لسه.") +
    box("الهدايا", gifts
      ? '<div class="table-responsive"><table class="table"><thead><tr><th>الهدية</th><th>العدد</th><th>القيمة</th><th>المرسل</th></tr></thead><tbody>' + gifts + "</tbody></table></div>"
      : "مفيش هدايا لسه.");
  $("momentBack").onclick = () => momentsAdminPage();
  document.querySelectorAll("[data-comment-delete]").forEach((b) => b.onclick = async () => {
    if (!confirm("تحذف التعليق ده؟")) return;
    try {
      await post("/admin/moments/" + encodeURIComponent(id) + "/comments/" + encodeURIComponent(b.dataset.commentDelete) + "/delete");
      await momentDetailPage(id);
    } catch (e) { fail(e); }
  });
  document.querySelectorAll("[data-img-delete]").forEach((b) => b.onclick = async () => {
    try {
      await post("/admin/delete-moment/" + encodeURIComponent(id) + "/" + encodeURIComponent(b.dataset.imgDelete));
      await momentDetailPage(id);
    } catch (e) { fail(e); }
  });
}
async function momentReportsPage() {
  const data = await api("/admin/moment-reports");
  $("content").innerHTML = gridBox("بلاغات اللحظات");
  mountGrid($("gridHost"), [
    { label: "المُبلِّغ", render: (r) => esc(r.reporterName || "—") },
    { label: "الكاتب", render: (r) => esc(r.authorName || "—") },
    { label: "السبب", render: (r) => esc(r.reason || "—") },
    { label: "التفاصيل", render: (r) => esc(String(r.details || "").slice(0, 100)) },
    { label: "المنشور", render: (r) => esc(String(r.momentContent || "").slice(0, 80)) },
    { label: "الحالة", render: (r) => badge(r.status) },
    { label: "التاريخ", render: (r) => esc(dateText(r.createdAt)) },
    { label: "إجراء", render: (r) => canManage()
        ? '<div class="row-actions"><button class="btn btn-default btn-xs" data-report-view="' + esc(r.momentId) + '" type="button">عرض اللحظة</button>' +
          '<button class="btn btn-success btn-xs" data-report-status="' + esc(r.id) + '" data-next="reviewed" type="button">تمت المراجعة</button>' +
          '<button class="btn btn-default btn-xs" data-report-status="' + esc(r.id) + '" data-next="dismissed" type="button">رفض</button></div>' : "—" }
  ], data.rows || [], {
    searchText: (r) => [r.reporterName, r.reason, r.momentContent].join(" "),
    emptyText: "لا توجد بلاغات لحظات",
    onDraw: (el) => {
      el.querySelectorAll("[data-report-view]").forEach((b) => b.onclick = () => momentDetailPage(b.dataset.reportView));
      el.querySelectorAll("[data-report-status]").forEach((b) => b.onclick = async () => {
        try {
          await patch("/admin/moment-reports/" + encodeURIComponent(b.dataset.reportStatus), { status: b.dataset.next });
          await momentReportsPage();
        } catch (e) { fail(e); }
      });
    }
  });
}
async function appEarnedPage() {
  const data = await api("/admin/app-earned");
  const months = (data.months || []).map((m) =>
    "<tr><td>" + esc(m.month) + "</td><td>" + fmt(m.coinsSold) + "</td><td>" + fmt(m.credited) +
    "</td><td>" + fmt(m.debited) + "</td><td>" + fmt(Number(m.credited || 0) - Number(m.debited || 0)) + "</td></tr>").join("");
  $("content").innerHTML =
    '<div class="alert">أرباح التطبيق: اللي دخل، واللي خرج، واللي فاضل، واللي لسه على التطبيق للناس. ' +
    "سعر الكوين: " + fmt(data.coinRate) + " كوين = 1 دولار</div>" +
    '<div class="small-boxes">' +
    smallBox(data.totals && data.totals.outstanding, "الحالي (في محافظ الناس)", "fa-wallet", "aqua") +
    smallBox(data.todayCredited, "النهارده", "fa-coins", "green") +
    "</div>" +
    box("شهر بشهر", months
      ? '<div class="table-responsive"><table class="table"><thead><tr><th>الشهر</th><th>الكوين المباع</th><th>داخل (مبيعات)</th><th>خارج (سحوبات)</th><th>الصافي</th></tr></thead><tbody>' + months + "</tbody></table></div>"
      : "لا توجد حركات بعد");
}
async function walletSettingsPage() {
  const data = await api("/admin/wallet-settings");
  const s = data.settings || {};
  $("content").innerHTML = box("إعدادات المحفظة",
    '<div class="form-grid">' +
    fieldHtml(F("coin_rate", "سعر الكوين (كوين = 1 دولار)", "number"), s.coin_rate) +
    fieldHtml(F("diamond_rate", "سعر الماس (كوين لكل ماس)", "number"), s.diamond_rate) +
    fieldHtml(F("frozen", "تجميد المحفظة لكل المستخدمين", "checkbox"), s.frozen) +
    fieldHtml(F("charges_enabled", "الشحن مفعّل", "checkbox"), s.charges_enabled) +
    fieldHtml(F("withdraw_from_day", "السحب من يوم", "number"), s.withdraw_from_day) +
    fieldHtml(F("withdraw_to_day", "السحب إلى يوم", "number"), s.withdraw_to_day) +
    "</div>" +
    (canManage() ? '<button class="btn btn-primary" id="walletSettingsSave" type="button">حفظ</button>' : ""));
  const save = $("walletSettingsSave");
  if (save) save.onclick = async () => {
    try {
      await post("/admin/wallet-settings", {
        coin_rate: Number($("fld_coin_rate").value || 1000),
        diamond_rate: Number($("fld_diamond_rate").value || 1),
        frozen: $("fld_frozen").checked,
        charges_enabled: $("fld_charges_enabled").checked,
        withdraw_from_day: Number($("fld_withdraw_from_day").value || 1),
        withdraw_to_day: Number($("fld_withdraw_to_day").value || 31)
      });
      toast("تم حفظ إعدادات المحفظة");
      await walletSettingsPage();
    } catch (e) { fail(e); }
  };
}
async function coinReportsPage() {
  const data = await api("/admin/coin-reports");
  $("content").innerHTML = gridBox("تقارير الكوين");
  mountGrid($("gridHost"), [
    { label: "المستخدم", render: (r) => esc(r.name || "—") + (r.uid ? " (" + esc(r.uid) + ")" : "") },
    { label: "المبلغ", render: (r) => '<span class="label ' + (Number(r.amount) >= 0 ? "label-success" : "label-danger") + '">' + fmt(r.amount) + "</span>" },
    { label: "الرصيد بعدها", render: (r) => fmt(r.balanceAfter) },
    { label: "النوع", render: (r) => esc(r.type || "—") },
    { label: "الوصف", render: (r) => esc(r.description || "—") },
    { label: "التاريخ", render: (r) => esc(dateText(r.createdAt)) }
  ], data.rows || [], {
    searchText: (r) => [r.name, r.type, r.description].join(" "),
    emptyText: "لا توجد حركات كوين"
  });
}
async function walletWithdrawalsPage() {
  const data = await api("/admin/wallet-withdrawals");
  $("content").innerHTML = gridBox("طلبات السحب",
    canManage() ? '<button class="btn btn-primary btn-sm" id="templateCreate" type="button">قالب سحب جديد</button>' : "");
  mountGrid($("gridHost"), [
    { label: "المستخدم", render: (r) => esc(r.name || "—") },
    { label: "المبلغ (دولار)", render: (r) => (Number(r.amountCents || 0) / 100).toFixed(2) },
    { label: "الحالة", render: (r) => badge(r.status) },
    { label: "التاريخ", render: (r) => esc(dateText(r.createdAt)) },
    { label: "إجراء", render: (r) => canManage() && r.status === "pending"
        ? '<div class="row-actions"><button class="btn btn-success btn-xs" data-withdraw-approve="' + esc(r.id) + '" type="button">قبول</button>' +
          '<button class="btn btn-danger btn-xs" data-withdraw-reject="' + esc(r.id) + '" type="button">رفض</button></div>' : "—" }
  ], data.rows || [], {
    searchText: (r) => r.name || "",
    emptyText: "لا توجد طلبات سحب",
    onDraw: (el) => {
      el.querySelectorAll("[data-withdraw-approve]").forEach((b) => b.onclick = async () => {
        try { await post("/admin/wallet-withdrawals/" + b.dataset.withdrawApprove + "/approve"); await walletWithdrawalsPage(); }
        catch (e) { fail(e); }
      });
      el.querySelectorAll("[data-withdraw-reject]").forEach((b) => b.onclick = async () => {
        try { await post("/admin/wallet-withdrawals/" + b.dataset.withdrawReject + "/reject", { reason: "" }); await walletWithdrawalsPage(); }
        catch (e) { fail(e); }
      });
    }
  });
  const create = $("templateCreate");
  if (create) create.onclick = () => openForm("قالب سحب",
    [F("name", "اسم القالب", "text", { required: true }),
     F("fields", "الحقول (كل حقل في سطر)", "textarea", { span: true })], {},
    async (v) => {
      await post("/admin/wallet-templates", {
        name: v.name,
        fields: String(v.fields || "").split("\n").map((x) => x.trim()).filter(Boolean)
      });
      await walletWithdrawalsPage();
    }, "إنشاء");
}
async function paymentCoinsPage() {
  const data = await api("/admin/payment-coins");
  const gateways = data.gateways || [], packages = data.packages || [];
  const gatewayRows = gateways.map((g) =>
    "<tr><td>" + esc(g.name || g.type) + "</td><td>" + esc(g.type) + "</td>" +
    "<td>" + (g.isActive ? '<span class="label label-success">مفعّلة</span>' : '<span class="label">متوقفة</span>') + "</td>" +
    "<td>محفوظ - اتركه فارغًا</td>" +
    "<td>" + (canManage()
      ? '<button class="btn btn-default btn-xs" data-gateway-toggle="' + esc(g.id) + '" data-next="' + (g.isActive ? "0" : "1") + '" data-name="' + esc(g.name || g.type) + '" type="button">' + (g.isActive ? "إيقاف" : "تفعيل") + "</button>" +
        ' <button class="btn btn-danger btn-xs" data-gateway-delete="' + esc(g.id) + '" type="button">حذف</button>' : "") + "</td></tr>").join("");
  $("content").innerHTML =
    '<div class="alert">مركز الشحن: كل بوابة (Stripe وGoogle Pay وOPay وCashfree وغيرها) إضافة مستقلة بسائقها ومفاتيحها من لوحتها الخارجية. ' +
    "بدون إضافة البوابة لا شراء فعلي؛ الشحن اليدوي ووكالة الشحن يعملان. أسرار البوابة لا تُعرض ولا تُمسح بكتابة فارغة.</div>" +
    box("بوابات الدفع", (gatewayRows
      ? '<div class="table-responsive"><table class="table"><thead><tr><th>البوابة</th><th>النوع</th><th>الحالة</th><th>الأسرار</th><th></th></tr></thead><tbody>' + gatewayRows + "</tbody></table></div>"
      : "لا توجد بوابات بعد") +
      (canManage() ? '<button class="btn btn-primary" id="gatewayCreate" type="button">إضافة بوابة</button>' : "")) +
    gridBox("باقات الكوين", canManage()
      ? '<button class="btn btn-primary btn-sm" id="packageCreate" type="button">باقة جديدة</button>' : "");
  mountGrid($("gridHost"), [
    { label: "الباقة", render: (r) => esc(r.name || "—") },
    { label: "الكوينز", render: (r) => fmt(Number(r.coins || 0) + Number(r.bonusCoins || 0)) },
    { label: "السعر", render: (r) => esc(r.price) + " " + esc(r.currency || "") },
    { label: "النوع", render: (r) => r.packageType === "shipping_agency" ? "وكيل شحن" : "مستخدم" },
    { label: "الحالة", render: (r) => r.isActive ? badge("active") : badge("inactive") },
    { label: "إجراء", render: (r) => canManage()
        ? '<button class="btn btn-danger btn-xs" data-package-delete="' + esc(r.id) + '" type="button">حذف</button>' : "—" }
  ], packages, {
    searchText: (r) => r.name || "",
    emptyText: "لا توجد باقات",
    onDraw: (el) => el.querySelectorAll("[data-package-delete]").forEach((b) => b.onclick = async () => {
      try { await del("/admin/coins-packages/" + b.dataset.packageDelete); await paymentCoinsPage(); }
      catch (e) { fail(e); }
    })
  });
  document.querySelectorAll("[data-gateway-toggle]").forEach((b) => b.onclick = async () => {
    try {
      await patch("/admin/payment-coins/" + b.dataset.gatewayToggle,
        { name: b.dataset.name, is_active: b.dataset.next === "1" });
      await paymentCoinsPage();
    } catch (e) { fail(e); }
  });
  document.querySelectorAll("[data-gateway-delete]").forEach((b) => b.onclick = async () => {
    try { await del("/admin/payment-coins/" + b.dataset.gatewayDelete); await paymentCoinsPage(); }
    catch (e) { fail(e); }
  });
  const gatewayCreate = $("gatewayCreate");
  if (gatewayCreate) gatewayCreate.onclick = () => openForm("بوابة دفع",
    [F("type", "نوع البوابة (stripe / paypal / opay ...)", "text", { required: true }),
     F("name", "الاسم", "text", { required: true }),
     F("is_active", "مفعّلة", "checkbox")], {},
    async (v) => { await post("/admin/payment-coins", v); await paymentCoinsPage(); }, "إضافة");
  const packageCreate = $("packageCreate");
  if (packageCreate) packageCreate.onclick = () => openForm("باقة كوين",
    [F("paymentCoinId", "رقم البوابة", "number"),
     F("name", "اسم الباقة", "text", { required: true }),
     F("coins", "الكوينز", "number"),
     F("bonusCoins", "كوينز إضافية", "number"),
     F("price", "السعر", "number"),
     F("currency", "العملة"),
     F("packageType", "النوع", "select", { options: [["user", "مستخدم"], ["shipping_agency", "وكيل شحن"]] })],
    { currency: "USD", packageType: "user" },
    async (v) => { await post("/admin/coins-packages", v); await paymentCoinsPage(); }, "إضافة");
}
async function trxsPage() {
  const data = await api("/admin/trxs");
  $("content").innerHTML = gridBox("مشتريات الكوين");
  mountGrid($("gridHost"), [
    { label: "المستخدم", render: (r) => esc(r.name || "—") },
    { label: "البوابة", render: (r) => esc(r.gatewayType || "—") },
    { label: "الكوينز", render: (r) => fmt(r.coins) },
    { label: "السعر", render: (r) => esc(r.price) + " " + esc(r.currency || "") },
    { label: "المعاملة", render: (r) => esc(r.trx || "—") },
    { label: "الحالة", render: (r) => Number(r.status) === 1 ? badge("approved") : badge("pending") },
    { label: "التاريخ", render: (r) => esc(dateText(r.createdAt)) }
  ], data.rows || [], { searchText: (r) => [r.name, r.gatewayType].join(" "), emptyText: "لا توجد مشتريات" });
}
async function heldOrdersPage() {
  const data = await api("/admin/held-orders");
  $("content").innerHTML = gridBox("الطلبات المدفوعة المعلّقة");
  mountGrid($("gridHost"), [
    { label: "المستخدم", render: (r) => esc(r.name || "—") },
    { label: "الكوينز", render: (r) => fmt(r.coins) },
    { label: "الحالة", render: (r) => r.status === "held" ? badge("pending") : badge("approved") },
    { label: "التاريخ", render: (r) => esc(dateText(r.createdAt)) },
    { label: "إجراء", render: (r) => canManage() && r.status === "held"
        ? '<button class="btn btn-success btn-xs" data-held-deliver="' + esc(r.id) + '" type="button">سلّم</button>' : "—" }
  ], data.rows || [], {
    searchText: (r) => r.name || "", emptyText: "لا توجد طلبات محجوزة",
    onDraw: (el) => el.querySelectorAll("[data-held-deliver]").forEach((b) => b.onclick = async () => {
      try { await post("/admin/held-orders/" + b.dataset.heldDeliver + "/deliver"); await heldOrdersPage(); }
      catch (e) { fail(e); }
    })
  });
}
async function paymentRefundsPage() {
  const data = await api("/admin/payment-refunds");
  $("content").innerHTML =
    '<div class="alert">سجل الاستردادات من البنك: يُسجَّل مرة واحدة ولا خصم تلقائي من الرصيد أبدًا؛ الأدمن يتصرف.</div>' +
    gridBox("استردادات الدفع");
  mountGrid($("gridHost"), [
    { label: "البوابة", render: (r) => esc(r.gatewayType || "—") },
    { label: "النوع", render: (r) => esc(r.kind || "—") },
    { label: "المبلغ", render: (r) => esc(r.amount) + " " + esc(r.currency || "") },
    { label: "المرجع الخارجي", render: (r) => esc(r.externalId || "—") },
    { label: "التاريخ", render: (r) => esc(dateText(r.createdAt)) }
  ], data.rows || [], { searchText: (r) => r.gatewayType || "", emptyText: "لا توجد استردادات" });
}
async function chargeAgenciesPage() {
  const data = await api("/admin/charge-agencies");
  $("content").innerHTML = gridBox("وكالات الشحن",
    canManage() ? '<button class="btn btn-primary btn-sm" id="agencyCreate" type="button">وكالة جديدة</button>' : "");
  mountGrid($("gridHost"), [
    { label: "الوكالة", render: (r) => esc(r.name || "—") },
    { label: "صاحب الوكالة", render: (r) => esc(r.ownerName || "—") + (r.ownerUid ? " (" + esc(r.ownerUid) + ")" : "") },
    { label: "الدولة", render: (r) => esc(r.country || "—") },
    { label: "الرصيد", render: (r) => fmt(r.balance) },
    { label: "الحالة", render: (r) => Number(r.status) === 1 ? badge("active") : '<span class="label label-danger">متوقفة</span>' },
    { label: "التوثيق", render: (r) => r.isTrusted ? '<span class="label label-success">موثّقة</span>' : "—" },
    { label: "إجراء", render: (r) => canManage()
        ? '<div class="row-actions">' +
          '<button class="btn btn-default btn-xs" data-agency-status="' + esc(r.id) + '" data-next="' + (Number(r.status) === 1 ? "0" : "1") + '" type="button">تشغيل الوكالة أو إيقافها</button>' +
          '<button class="btn btn-default btn-xs" data-agency-trusted="' + esc(r.id) + '" data-next="' + (r.isTrusted ? "0" : "1") + '" type="button">تفعيل علامة التوثيق أو إلغاؤها</button>' +
          '<button class="btn btn-success btn-xs" data-agency-add="' + esc(r.id) + '" type="button">إضافة كوينز</button>' +
          '<button class="btn btn-danger btn-xs" data-agency-delete="' + esc(r.id) + '" type="button">حذف</button></div>' : "—" }
  ], data.rows || [], {
    searchText: (r) => [r.name, r.ownerName, r.country].join(" "),
    emptyText: "لا توجد وكالات شحن",
    onDraw: (el) => {
      el.querySelectorAll("[data-agency-status]").forEach((b) => b.onclick = async () => {
        try { await post("/admin/charge-agencies/" + b.dataset.agencyStatus + "/status", { value: b.dataset.next === "1" }); await chargeAgenciesPage(); }
        catch (e) { fail(e); }
      });
      el.querySelectorAll("[data-agency-trusted]").forEach((b) => b.onclick = async () => {
        try { await post("/admin/charge-agencies/" + b.dataset.agencyTrusted + "/trusted", { value: b.dataset.next === "1" }); await chargeAgenciesPage(); }
        catch (e) { fail(e); }
      });
      el.querySelectorAll("[data-agency-add]").forEach((b) => b.onclick = () => openForm("إضافة كوينز",
        [F("kind", "نوع العملية", "select", { options: [["add", "زيادة رصيد الكوينز"], ["deduct", "إنقاص رصيد الكوينز"]] }),
         F("amount", "عدد الكوينز", "number", { required: true }),
         F("note", "ملاحظة")], { kind: "add" },
        async (v) => {
          const amount = Math.abs(Number(v.amount || 0)) * (v.kind === "deduct" ? -1 : 1);
          await post("/admin/charge-agencies/" + b.dataset.agencyAdd + "/add-coins", { amount, note: v.note });
          await chargeAgenciesPage();
        }, "تنفيذ"));
      el.querySelectorAll("[data-agency-delete]").forEach((b) => b.onclick = async () => {
        try { await del("/admin/charge-agencies/" + b.dataset.agencyDelete); await chargeAgenciesPage(); }
        catch (e) { fail(e); }
      });
    }
  });
  const create = $("agencyCreate");
  if (create) create.onclick = () => openForm("وكالة شحن",
    [F("name", "اسم الوكالة", "text", { required: true }),
     F("uid", "UID صاحب الوكالة", "text", { required: true }),
     F("country", "الدولة")], {},
    async (v) => { await post("/admin/charge-agencies", v); await chargeAgenciesPage(); }, "إنشاء");
}
async function agencyRequestsPage(kind) {
  const isTopup = kind === "topup";
  const data = await api(isTopup ? "/admin/agency-topup-requests" : "/admin/agency-withdraw-requests");
  $("content").innerHTML = gridBox(isTopup ? "طلبات شحن الوكالة" : "طلبات سحب الوكالة",
    !isTopup && canManage() ? '<button class="btn btn-primary btn-sm" id="withdrawMethodCreate" type="button">طريقة سحب جديدة</button>' : "");
  mountGrid($("gridHost"), [
    { label: "الوكالة", render: (r) => esc(r.agencyName || "—") },
    { label: "الكوينز", render: (r) => fmt(r.coins) },
    { label: isTopup ? "المبلغ" : "المبلغ بعد العمولة",
      render: (r) => esc(isTopup ? r.price : r.amount) + " " + esc(r.currency || "") },
    ...(isTopup ? [{ label: "الإيصال", render: (r) => r.receiptUrl
        ? '<a href="' + esc(r.receiptUrl) + '" target="_blank" rel="noopener">عرض الإيصال</a>' : "—" }] : []),
    { label: "الحالة", render: (r) => badge(r.status) },
    { label: "التاريخ", render: (r) => esc(dateText(r.createdAt)) },
    { label: "إجراء", render: (r) => canManage() && r.status === "pending"
        ? '<div class="row-actions"><button class="btn btn-success btn-xs" data-req-approve="' + esc(r.id) + '" type="button">موافقة</button>' +
          '<button class="btn btn-danger btn-xs" data-req-reject="' + esc(r.id) + '" type="button">رفض</button></div>' : "—" }
  ], data.rows || [], {
    searchText: (r) => r.agencyName || "",
    emptyText: "لا توجد طلبات",
    onDraw: (el) => {
      const base = isTopup ? "/admin/agency-topup-requests/" : "/admin/agency-withdraw-requests/";
      el.querySelectorAll("[data-req-approve]").forEach((b) => b.onclick = async () => {
        try { await post(base + b.dataset.reqApprove + "/approve"); await agencyRequestsPage(kind); }
        catch (e) { fail(e); }
      });
      el.querySelectorAll("[data-req-reject]").forEach((b) => b.onclick = () => openForm("رفض الطلب",
        [F("reason", "سبب الرفض", "textarea", { span: true })], {},
        async (v) => { await post(base + b.dataset.reqReject + "/reject", v); await agencyRequestsPage(kind); }, "رفض"));
    }
  });
  const create = $("withdrawMethodCreate");
  if (create) create.onclick = () => openForm("طريقة سحب وكالة",
    [F("name", "الاسم", "text", { required: true }),
     F("commissionPercent", "العمولة %", "number")], {},
    async (v) => { await post("/admin/agency-withdraw-methods", v); await agencyRequestsPage(kind); }, "إضافة");
}

// ---------- shell bindings ----------
document.querySelectorAll("#sidebarMenu .crs-toggle").forEach((toggle) => {
  toggle.addEventListener("click", (e) => {
    e.preventDefault();
    const tree = toggle.closest(".crs-tree");
    const wasOpen = tree.classList.contains("crs-open");
    document.querySelectorAll("#sidebarMenu .crs-tree.crs-open").forEach((t) => t.classList.remove("crs-open"));
    if (!wasOpen) tree.classList.add("crs-open");
  });
});
document.querySelectorAll("#sidebarMenu [data-page]").forEach((a) => {
  a.addEventListener("click", (e) => { e.preventDefault(); goto(a.dataset.page); });
});
$("sidebarToggle").onclick = () => {
  if (window.matchMedia("(max-width: 991px)").matches) document.body.classList.toggle("mobile-nav-open");
  else document.body.classList.toggle("sidebar-collapse");
};
$("navBackdrop").onclick = () => document.body.classList.remove("mobile-nav-open");
$("themeToggle").onclick = () => {
  const dark = document.documentElement.classList.toggle("dark-mode");
  localStorage.setItem("happy_live_admin_theme", dark ? "dark" : "light");
};
if (localStorage.getItem("happy_live_admin_theme") === "dark") document.documentElement.classList.add("dark-mode");
$("fullscreenBtn").onclick = () => {
  if (document.fullscreenElement) document.exitFullscreen();
  else document.documentElement.requestFullscreen().catch(() => {});
};
$("userMenuBtn").onclick = (e) => { e.stopPropagation(); $("userDropdown").classList.toggle("hidden"); };
document.addEventListener("click", () => $("userDropdown").classList.add("hidden"));
document.querySelectorAll("[data-goto]").forEach((b) => b.onclick = () => goto(b.dataset.goto));
window.addEventListener("hashchange", () => {
  const next = location.hash.replace(/^#\//, "");
  if (next && next !== page && admin) goto(next);
});

// ---------- auth ----------
function showLogin(message) {
  $("loginView").classList.remove("hidden");
  $("appView").classList.add("hidden");
  if (message) $("loginError").textContent = message;
}
function showApp() {
  $("loginView").classList.add("hidden");
  $("appView").classList.remove("hidden");
  const name = (admin && (admin.display_name || admin.name || admin.username)) || "مدير اللوحة";
  $("headerAdminName").textContent = name;
  $("sideAdminName").textContent = name;
  $("sideAdminRole").textContent = ({ owner: "مالك", admin: "مدير", moderator: "مشرف" }[admin.role] || admin.role) + " — متصل";
}
async function verify() {
  if (!token) { showLogin(); return; }
  try {
    const me = await api("/admin/me");
    admin = me.admin;
  } catch (e) {
    token = ""; sessionStorage.removeItem("happy_live_admin_token");
    showLogin("انتهت الجلسة أو تعذر التحقق منها. سجّل الدخول مجددًا.");
    return;
  }
  showApp();
  const initial = location.hash.replace(/^#\//, "");
  goto(initial && PAGE_TITLES[initial] ? initial : "overview");
}
async function startup() {
  try {
    const response = await fetch(API + "/admin/auth/setup-status", { cache: "no-store" });
    const status = await response.json();
    if (response.ok && status.setupRequired) {
      $("loginForm").classList.add("hidden");
      $("setupForm").classList.remove("hidden");
      showLogin();
      return;
    }
  } catch (e) { /* fall through to normal login */ }
  await verify();
}
$("loginForm").onsubmit = async (e) => {
  e.preventDefault();
  const button = $("loginBtn"); button.disabled = true; $("loginError").textContent = "";
  try {
    const response = await fetch(API + "/admin/auth/login", {
      method: "POST", cache: "no-store", headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ username: $("username").value.trim(), password: $("password").value })
    });
    let data = {};
    try { data = await response.json(); } catch (err) { /* empty */ }
    if (!response.ok || !data.accessToken) {
      throw Error((data.message || data.error || "فشل تسجيل الدخول") + " (" + response.status + ")");
    }
    token = data.accessToken;
    sessionStorage.setItem("happy_live_admin_token", token);
    const me = await api("/admin/me");
    admin = me.admin;
    showApp();
    goto("overview");
  } catch (err) {
    token = ""; sessionStorage.removeItem("happy_live_admin_token");
    $("loginError").textContent = err.message;
  }
  button.disabled = false;
};
$("setupForm").onsubmit = async (e) => {
  e.preventDefault();
  const button = $("setupBtn"); button.disabled = true; $("setupError").textContent = "";
  try {
    if ($("setupPassword").value !== $("setupConfirmation").value) throw Error("كلمتا المرور غير متطابقتين");
    const response = await fetch(API + "/admin/auth/setup", {
      method: "POST", cache: "no-store", headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ setupToken: $("setupToken").value.trim(), password: $("setupPassword").value, confirmation: $("setupConfirmation").value })
    });
    let data = {};
    try { data = await response.json(); } catch (err) { /* empty */ }
    if (!response.ok) throw Error(data.message || data.error || "فشل الإعداد");
    $("setupForm").classList.add("hidden");
    $("loginForm").classList.remove("hidden");
    $("loginError").textContent = "تم إنشاء كلمة مرور المدير. سجّل الدخول الآن.";
  } catch (err) {
    $("setupError").textContent = err.message;
  }
  button.disabled = false;
};
$("logoutBtn").onclick = async () => {
  try { await api("/admin/auth/logout", { method: "POST" }); } catch (e) { /* already out */ }
  token = ""; admin = null;
  sessionStorage.removeItem("happy_live_admin_token");
  showLogin();
};
startup();
