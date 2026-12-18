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
  "splash": ["splash_banners", "بنرات السبلاش", [F("title", "العنوان", "text", { required: true }), F("imageUrl", "رابط الصورة", "url"), F("destinationUrl", "رابط الوجهة", "url"), F("durationSeconds", "المدة (ثوانٍ)", "number"), F("startsAt", "يبدأ في", "datetime"), F("endsAt", "ينتهي في", "datetime")]],
  "checkin-rewards": ["checkin_rewards", "مكافآت التسجيل الأسبوعي", [F("day", "اليوم", "number", { required: true }), F("rewardType", "نوع المكافأة", "select", { options: [["coins", "كوينز"], ["diamonds", "ألماس"], ["gift", "هدية"], ["exp", "خبرة"]] }), F("amount", "الكمية", "number"), F("iconUrl", "رابط الأيقونة", "url")]],
  "checkin-records": ["checkin_records", "سجلات التسجيل الأسبوعي", [F("userName", "المستخدم", "text", { required: true }), F("userId", "معرف المستخدم"), F("day", "اليوم", "number"), F("reward", "المكافأة"), F("checkedAt", "تاريخ التسجيل", "datetime")]],
  "emojis": ["emojis", "الرموز التعبيرية", [F("name", "الاسم", "text", { required: true }), F("imageUrl", "رابط الصورة", "url"), F("pack", "الحزمة"), F("priceCoins", "السعر (كوينز)", "number"), F("vipOnly", "لـ VIP فقط", "checkbox")]],
  "emoji-packs": ["emoji_packs", "حزم الرموز التعبيرية", [F("name", "اسم الحزمة", "text", { required: true }), F("coverUrl", "رابط الغلاف", "url"), F("priceCoins", "السعر (كوينز)", "number")]],
  "events": ["events", "الأحداث", [F("title", "عنوان الحدث", "text", { required: true }), F("imageUrl", "رابط الصورة", "url"), F("startsAt", "يبدأ في", "datetime"), F("endsAt", "ينتهي في", "datetime"), F("description", "الوصف", "textarea", { span: true })]],
  "event-rewards": ["event_rewards", "مكافآت الأحداث", [F("eventTitle", "الحدث", "text", { required: true }), F("rank", "المركز", "number"), F("reward", "المكافأة"), F("amountCoins", "المبلغ (كوينز)", "number")]],
  "music-tracks": ["music_tracks", "المقاطع الموسيقية", [F("title", "العنوان", "text", { required: true }), F("artist", "الفنان"), F("category", "التصنيف"), F("audioUrl", "رابط الصوت", "url"), F("coverUrl", "رابط الغلاف", "url"), F("durationSeconds", "المدة (ثوانٍ)", "number")]],
  "music-categories": ["music_categories", "تصنيفات الموسيقى", [F("name", "الاسم", "text", { required: true }), F("iconUrl", "رابط الأيقونة", "url")]],
  "charging-packages": ["charging_packages", "باقات الشحن", [F("name", "اسم الباقة", "text", { required: true }), F("coins", "الكوينز", "number"), F("bonusCoins", "كوينز إضافية", "number"), F("price", "السعر", "number"), F("currency", "العملة"), F("imageUrl", "رابط الصورة", "url")]],
  "charging-orders": ["charging_orders", "طلبات الشحن", [F("userName", "المستخدم", "text", { required: true }), F("userId", "معرف المستخدم"), F("packageName", "الباقة"), F("amount", "المبلغ", "number"), F("gateway", "البوابة"), F("reference", "المرجع")]],
  "charging-gateways": ["charging_gateways", "بوابات الدفع", [F("name", "اسم البوابة", "text", { required: true }), F("code", "الرمز"), F("feePercent", "نسبة الرسوم %", "number"), F("notes", "ملاحظات", "textarea", { span: true })]],
  "recharge-records": ["recharge_records", "سجلات الشحن", [F("userName", "المستخدم", "text", { required: true }), F("userId", "معرف المستخدم"), F("coins", "الكوينز", "number"), F("amount", "المبلغ", "number"), F("method", "الطريقة")]],
  "withdrawals": ["withdrawals", "طلبات السحب", [F("userName", "المستخدم", "text", { required: true }), F("userId", "معرف المستخدم"), F("amount", "المبلغ", "number"), F("method", "طريقة السحب"), F("accountRef", "مرجع الحساب"), F("note", "ملاحظة", "textarea", { span: true })]],
  "withdrawal-methods": ["withdrawal_methods", "طرق السحب", [F("name", "الاسم", "text", { required: true }), F("feePercent", "نسبة الرسوم %", "number"), F("minAmount", "الحد الأدنى", "number")]],
  "exchange-rates": ["exchange_rates", "أسعار الصرف", [F("currency", "العملة", "text", { required: true }), F("coinsPerUnit", "كوينز لكل وحدة", "number"), F("diamondsPerUnit", "ألماس لكل وحدة", "number")]],
  "vip-plans": ["vip_plans", "خطط VIP", [F("name", "اسم الخطة", "text", { required: true }), F("level", "المستوى", "number"), F("priceCoins", "السعر (كوينز)", "number"), F("durationDays", "المدة (أيام)", "number"), F("perks", "المزايا", "textarea", { span: true })]],
  "vip-subscriptions": ["vip_subscriptions", "اشتراكات VIP", [F("userName", "المستخدم", "text", { required: true }), F("userId", "معرف المستخدم"), F("planName", "الخطة"), F("expiresAt", "ينتهي في", "datetime")]],
  "coin-ledger": ["coin_ledger", "سجل الكوينز", [F("userName", "المستخدم", "text", { required: true }), F("userId", "معرف المستخدم"), F("amount", "المبلغ", "number"), F("reason", "السبب")]],
  "diamond-ledger": ["diamond_ledger", "سجل الألماس", [F("userName", "المستخدم", "text", { required: true }), F("userId", "معرف المستخدم"), F("amount", "المبلغ", "number"), F("reason", "السبب")]],
  "charging-settings": ["charging_settings", "إعدادات الشحن", [F("key", "المفتاح", "text", { required: true }), F("value", "القيمة"), F("label", "الوصف")]],
  "support-categories": ["support_categories", "تصنيفات الدعم", [F("name", "الاسم", "text", { required: true }), F("icon", "الأيقونة")]],
  "ranking-frames": ["ranking_frames", "إطارات الترتيب", [F("name", "الاسم", "text", { required: true }), F("imageUrl", "رابط الإطار", "url"), F("rankFrom", "من المركز", "number"), F("rankTo", "إلى المركز", "number")]],
  "ranking-settings": ["ranking_settings", "إعدادات الترتيب", [F("key", "المفتاح", "text", { required: true }), F("value", "القيمة"), F("label", "الوصف")]],
  "room-target": ["room_targets", "تارجت الغرفة", [F("roomName", "الغرفة", "text", { required: true }), F("roomCode", "رقم الغرفة"), F("targetCoins", "الهدف (كوينز)", "number"), F("reward", "المكافأة")]],
  "room-bom": ["room_bom", "روم بوم", [F("roomName", "الغرفة", "text", { required: true }), F("roomCode", "رقم الغرفة"), F("prizeCoins", "الجائزة (كوينز)", "number"), F("startsAt", "يبدأ في", "datetime")]],
  "wallet-settings": ["wallet_settings", "إعدادات المحفظة", [F("key", "المفتاح", "text", { required: true }), F("value", "القيمة"), F("label", "الوصف")]],
  "device-accounts": ["device_accounts", "الحسابات لكل جهاز", [F("deviceId", "معرف الجهاز", "text", { required: true }), F("userName", "المستخدم"), F("userId", "معرف المستخدم"), F("platform", "المنصة", "select", { options: [["android", "Android"], ["ios", "iOS"], ["web", "Web"]] }), F("lastSeenAt", "آخر ظهور", "datetime")]],
  "device-bans": ["device_bans", "حظر الأجهزة", [F("deviceId", "معرف الجهاز", "text", { required: true }), F("reason", "السبب", "textarea", { span: true }), F("expiresAt", "ينتهي في", "datetime")]],
  "word-filter": ["word_filter", "فلتر الكلمات", [F("word", "الكلمة", "text", { required: true }), F("replacement", "الاستبدال"), F("action", "الإجراء", "select", { options: [["replace", "استبدال"], ["block", "حظر الرسالة"], ["flag", "تنبيه الإشراف"]] }), F("language", "اللغة")]],
  "moments-comments": ["moments_comments", "تعليقات اللحظات", [F("authorName", "الكاتب", "text", { required: true }), F("postRef", "مرجع المنشور"), F("content", "التعليق", "textarea", { span: true })]],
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
    box("Pusher — الشات الفوري", '<p style="color:var(--text-secondary);font-size:var(--fs-sm)">مفاتيح Pusher تُدخل من قسم الشات وتُحفظ مشفرة على الخادم.</p>' +
      '<a class="btn btn-primary" href="#/chat-pusher"><i class="fa fa-tower-broadcast"></i> إعدادات Pusher</a>');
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
  const [statsData, reportsData, countriesData, settingsData] = await Promise.all([
    api("/admin/profile/stats").catch((e) => ({ error: e.message, stats: {} })),
    api("/admin/profile/reports").catch(() => ({ reports: [] })),
    api("/admin/profile/countries").catch(() => ({ countries: [] })),
    api("/admin/profile/settings").catch(() => ({ settings: {} }))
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
async function levelsPage() {
  const [statsData, settingsData] = await Promise.all([
    api("/admin/levels/stats").catch((e) => ({ error: e.message })),
    api("/admin/levels/settings").catch(() => ({ settings: {} }))
  ]);
  const stats = statsData.stats || {};
  const top = stats.topUsers || [];
  $("content").innerHTML =
    '<div class="small-boxes">' +
    smallBox(stats.users, "مستخدمون لديهم مستوى", "fa-users", "aqua") +
    smallBox(stats.totalSenderExp, "خبرة الثراء", "fa-coins", "green") +
    smallBox(stats.totalReceiverExp, "خبرة الجاذبية", "fa-gem", "purple") +
    smallBox(stats.totalChargeExp, "خبرة الشحن", "fa-bolt", "yellow") +
    "</div>" +
    (statsData.error ? '<div class="alert alert-danger">' + esc(statsData.error) + "</div>" : "") +
    box("منح خبرة لمستخدم", '<div class="form-grid">' +
      fieldHtml(F("grantUserId", "معرف المستخدم"), "") +
      fieldHtml(F("grantSenderExp", "خبرة الثراء", "number"), 0) +
      fieldHtml(F("grantReceiverExp", "خبرة الجاذبية", "number"), 0) +
      fieldHtml(F("grantChargeExp", "خبرة الشحن", "number"), 0) +
      '</div>' + (canManage() ? '<button class="btn btn-primary" id="grantSave" type="button"><i class="fa fa-gift"></i> منح</button>' : "")) +
    settingsBox("إعدادات المستويات", settingsData.settings || {},
      async (next) => { await patch("/admin/levels/settings", { settings: next }); await levelsPage(); }) +
    (top.length ? box("أعلى المستخدمين خبرة",
      '<div class="table-responsive"><table class="table"><thead><tr><th>المستخدم</th><th>خبرة الثراء</th><th>مستوى الثراء</th><th>خبرة الجاذبية</th><th>مستوى الجاذبية</th><th>خبرة الشحن</th><th>مستوى الشحن</th></tr></thead><tbody>' +
      top.map((u) => "<tr><td>" + esc(u.name || u.userId) + "</td><td>" + fmt(u.senderExp) + "</td><td>Lv." + fmt(u.senderLevel) +
        "</td><td>" + fmt(u.receiverExp) + "</td><td>Lv." + fmt(u.receiverLevel) +
        "</td><td>" + fmt(u.chargeExp) + "</td><td>Lv." + fmt(u.chargeLevel) + "</td></tr>").join("") +
      "</tbody></table></div>") : "");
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
const THEME_SHOTS = {
  asri: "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",
  classic: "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",
  mico: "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",
  naqi: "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",
  nuo: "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",
  snapy: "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",
  zujaji: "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",
};
// ---------- themes (themes 1.18.5): a name and a look per page ----------
// The gallery always shows every ready-made template (عصري، كلاسيك، ميكو،
// نقي، Naddy Star، V-One، زجاجي); picking one makes a theme from it, then
// it can be edited, given a header file / bottom bar file, made active,
// turned off or deleted. All of it is stored in D1 through /admin/themes.
const THEME_SHOWN_ROLES = ["background","card","text","text_secondary","primary","on_primary","secondary","header","on_header","nav_background","nav_active","nav_inactive"];
async function appThemePage() {
  const data = await api("/admin/themes");
  const themes = data.themes || [], templates = data.templates || [], declared = data.declared || [];
  const activeId = data.activeId || null;
  const ordered = themes.slice().sort((a, b) => (b.id === activeId) - (a.id === activeId));
  const lookLabel = (point, look) => {
    const d = declared.find((x) => x.point === point);
    const found = d && d.looks.find((l) => l.id === look);
    return found ? found.label : look;
  };
  const swatches = (palette) => ["light", "dark"].map((mode) =>
    '<div style="display:flex;gap:4px;align-items:center;margin-top:4px"><small style="min-width:34px">' +
    (mode === "light" ? "فاتح" : "غامق") + "</small>" +
    THEME_SHOWN_ROLES.map((role) => palette[mode][role]
      ? '<span title="' + esc(role + " " + palette[mode][role]) + '" style="width:16px;height:16px;border-radius:4px;background:' +
        esc(palette[mode][role]) + ';border:1px solid rgba(0,0,0,.15)"></span>' : "").join("") + "</div>").join("");
  const formHtml = (theme) => {
    const picked = theme ? theme.looks || {} : {};
    return '<div class="form-grid"><div class="form-group"><label>الاسم</label>' +
      '<input class="form-control" id="themeName" maxlength="120" value="' + esc(theme ? theme.name : "") + '"></div></div>' +
      declared.map((d) => {
        const offered = d.looks.filter((l) => !l.preset_only);
        const current = picked[d.point] || "";
        const def = d.looks.find((l) => l.default);
        return '<div class="form-group"><label>' + esc(d.label) + '</label>' +
          '<select class="form-control" data-theme-point="' + esc(d.point) + '">' +
          '<option value=""' + (current === "" ? " selected" : "") + ">الافتراضي (" + esc(def ? def.label : "") + ")</option>" +
          offered.filter((l) => !l.default).map((l) =>
            '<option value="' + esc(l.id) + '"' + (current === l.id ? " selected" : "") + ">" + esc(l.label) + "</option>").join("") +
          "</select></div>";
      }).join("") +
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
    return '<div style="margin-top:8px"><b>' + esc(label) + "</b> " +
      (url ? '<span class="label label-success">مرفوعة</span> <a href="' + esc(url) + '" target="_blank" rel="noopener">عرض</a>' : '<span class="label label-default">افتراضية من التطبيق</span>') +
      '<div><small>' + esc(help) + "</small></div>" +
      (canManage()
        ? '<button class="btn btn-default btn-sm" data-theme-image="' + esc(theme.id) + '" data-slot="' + slot + '" type="button">رفع ملف</button> ' +
          (url ? '<button class="btn btn-default btn-sm" data-theme-image-remove="' + esc(theme.id) + '" data-slot="' + slot + '" type="button">رجّعها للافتراضية</button>' : "")
        : "") + "</div>";
  };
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
      '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:14px">' +
      templates.map((t) =>
        '<div style="border:1px solid var(--border,#ddd);border-radius:12px;padding:12px">' +
        (THEME_SHOTS[t.key] ? '<img alt="' + esc(t.name) + '" style="width:100%;border-radius:8px" src="data:image/webp;base64,' + THEME_SHOTS[t.key] + '">' : "") +
        '<div style="display:flex;justify-content:space-between;align-items:center;margin-top:8px"><b>' + esc(t.name) + "</b>" +
        (canManage() ? '<button class="btn btn-primary btn-sm" data-theme-template="' + esc(t.key) + '" type="button"><i class="fa fa-plus"></i> اعمل ثيم منه</button>' : "") + "</div>" +
        "<small>" + (t.palette.fixed ? "ألوان ثابتة للثيم ده (ألوان لوحة التحكم ماتأثرش عليه)" : "ألوان لوحة التحكم (الثيم الافتراضي)") + "</small>" +
        swatches(t.palette) + "</div>").join("") + "</div></div>") +
    '<div id="themeFormHost"></div>' +
    ordered.map((theme, i) => {
      const isActive = theme.id === activeId;
      const heading = i === 0 && isActive ? "<h3>الثيم الشغّال</h3>"
        : (i === (activeId ? 1 : 0) && themes.length > (activeId ? 1 : 0) ? "<h3>مستخدمة سابقًا</h3>" : "");
      return heading + box(theme.name + (isActive ? " — نشط" : ""),
        (canManage()
          ? (isActive ? '<span class="label label-success">نشط</span> '
              : '<button class="btn btn-success btn-sm" data-theme-activate="' + esc(theme.id) + '" type="button"><i class="fa fa-check"></i> تفعيل</button> ') +
            '<button class="btn btn-default btn-sm" data-theme-edit="' + esc(theme.id) + '" type="button"><i class="fa fa-pencil"></i> تعديل</button> ' +
            (!isActive ? '<button class="btn btn-danger btn-sm" data-theme-delete="' + esc(theme.id) + '" type="button"><i class="fa fa-trash"></i> حذف</button>' : "")
          : "") +
        imageRow(theme, "header_image", "ملف الهيدر",
          "الملف اللي بيترسم بيه أعلى كل صفحة، من تصميم المصمم بتاعك: أنيميشن Lottie (.json) أو WebP متحرك أو صورة (png وjpg وwebp وsvg). بيمشي مع الثيم.") +
        imageRow(theme, "navbar_image", "ملف الشريط السفلي",
          "الملف اللي بيترسم ورا الشريط السفلي، من تصميم المصمم بتاعك: صورة (png وjpg وwebp وsvg) أو WebP متحرك أو أنيميشن Lottie (.json). بيتمد لحد آخر الشاشة تحت أزرار الهاتف نفسها. من غيره الشريط يفضل بلونه. بيمشي مع الثيم.") +
        '<table class="table table-bordered" style="margin-top:10px"><thead><tr><th>الصفحة</th><th>الشكل</th></tr></thead><tbody>' +
        declared.map((d) => {
          const picked = (theme.looks || {})[d.point];
          const def = d.looks.find((l) => l.default);
          return "<tr><td>" + esc(d.label) + "</td><td>" + esc(lookLabel(d.point, picked || (def && def.id) || "")) +
            (picked ? "" : ' <span class="label label-default">الافتراضي</span>') + "</td></tr>";
        }).join("") + "</tbody></table>");
    }).join("");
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

// ---------- cannon / explore banners ----------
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
async function exploreBannersPage() {
  const settings = (await api("/admin/explore/banners")).settings || {};
  let draft = (settings.banners || []).map((x) => Object.assign({}, x));
  const canEdit = admin.role === "owner";
  const render = () => {
    $("content").innerHTML = box("بنرات استكشف",
      '<div class="form-grid">' +
      fieldHtml(F("exploreBannersEnabled", "تفعيل البنرات", "checkbox"), !!settings.enabled) +
      fieldHtml(F("exploreBannerInterval", "فاصل التبديل (ثوانٍ)", "number"), settings.intervalSeconds == null ? 5 : settings.intervalSeconds) +
      "</div>" +
      draft.map((banner, i) =>
        '<div class="form-grid" style="align-items:end">' +
        '<div class="form-group"><label>العنوان</label><input class="form-control" data-banner-field="title" data-banner-index="' + i + '" value="' + esc(banner.title || "") + '"></div>' +
        '<div class="form-group"><label>رابط الصورة</label><input class="form-control" data-banner-field="imageUrl" data-banner-index="' + i + '" value="' + esc(banner.imageUrl || "") + '"></div>' +
        '<div class="form-group"><label>رابط الوجهة</label><input class="form-control" data-banner-field="destinationUrl" data-banner-index="' + i + '" value="' + esc(banner.destinationUrl || "") + '"></div>' +
        '<div class="form-group"><button class="btn btn-default btn-sm" data-banner-image="' + i + '" type="button">رفع صورة</button> ' +
        '<button class="btn btn-danger btn-xs" data-banner-remove="' + i + '" type="button">حذف</button></div></div>').join("") +
      '<div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px">' +
      '<button class="btn btn-default" id="addExploreBanner" type="button"><i class="fa fa-plus"></i> إضافة بنر</button>' +
      (canEdit ? '<button class="btn btn-primary" id="saveExploreBanners" type="button"><i class="fa fa-floppy-disk"></i> حفظ بنرات استكشف</button>'
        : '<span class="label label-warning">الحفظ متاح لمالك التطبيق فقط</span>') + "</div>");
    const sync = () => document.querySelectorAll("[data-banner-field]").forEach((input) => {
      draft[Number(input.dataset.bannerIndex)][input.dataset.bannerField] = input.value;
    });
    document.querySelectorAll("[data-banner-image]").forEach((b) => b.onclick = async () => {
      const file = await chooseFile("image/png,image/jpeg,image/webp");
      if (!file) return;
      try { sync(); draft[Number(b.dataset.bannerImage)].imageUrl = await imageKitUpload(file, "/happy-live/banners"); render(); }
      catch (e) { fail(e); }
    });
    document.querySelectorAll("[data-banner-remove]").forEach((b) => b.onclick = () => {
      sync(); draft.splice(Number(b.dataset.bannerRemove), 1); render();
    });
    $("addExploreBanner").onclick = () => { sync(); draft.push({ title: "", imageUrl: "", destinationUrl: "" }); render(); };
    if ($("saveExploreBanners")) $("saveExploreBanners").onclick = async () => {
      sync();
      try {
        const saved = await patch("/admin/explore/banners", {
          enabled: $("fld_exploreBannersEnabled").checked,
          intervalSeconds: Number($("fld_exploreBannerInterval").value || 5),
          banners: draft
        });
        draft = (saved.settings.banners || []).map((x) => Object.assign({}, x));
        toast("تم حفظ بنرات استكشف");
        render();
      } catch (e) { fail(e); }
    };
  };
  render();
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
    else if (page === "explore-banners") await exploreBannersPage();
    else if (page === "chat-conversations") await chatConversationsPage();
    else if (page === "chat-stats") await chatStatsPage();
    else if (page === "chat-reports") await chatReportsPage();
    else if (page === "chat-settings") await chatSettingsPage();
    else if (page === "chat-pusher") await chatPusherPage();
    else if (page === "profile-reports" || page === "profile-settings" || page === "countries") await profileAdminPage();
    else if (page === "gifts") await giftsPage();
    else if (page === "gift-custom") await giftCustomPage();
    else if (page === "levels" || page === "host-level" || page === "badges" || page === "medals" || page === "rewards") await levelsPage();
    else if (page === "rooms") await roomsPage();
    else if (page === "room-categories") await roomCategoriesPage();
    else if (page === "bans-rooms") await bansRoomsPage();
    else if (page === "room-settings") await roomSettingsPage();
    else if (page === "room-levels") await roomLevelsPage();
    else if (page === "reports") await roomReportsPage();
    else if (page === "pk") await pkPage();
    else if (page === "cannon") await cannonPage();
    else if (page === "store") await storePage();
    else if (page === "posts") await postsPage();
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
