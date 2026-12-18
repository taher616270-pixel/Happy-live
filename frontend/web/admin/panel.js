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
  "theme-packages": ["theme_packages", "حزم الثيمات", [F("name", "اسم الحزمة", "text", { required: true }), F("previewUrl", "رابط المعاينة", "url"), F("priceCoins", "السعر (كوينز)", "number")]],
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
    box("إحصائيات App Go", '<ul class="kv-list">' + Object.entries(appgo.stats || {})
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
const APP_THEMES = [
  { id: "happy_live", name: "Happy Live الأصلي", desc: "الشكل الحالي للتطبيق بدون أي تغيير", colors: ["#0B0A12", "#181724", "#F0A62B", "#F5F4FA"] },
  { id: "classic", name: "كلاسيك", desc: "ثيم TGParty الافتراضي بنسخته الداكنة", colors: ["#0A0F1A", "#121A2A", "#34D399", "#60A5FA"] },
  { id: "mico", name: "ميكو", desc: "بنفسجي ووردي مع هيدر متدرج", colors: ["#0E0A18", "#1A1430", "#B79BFF", "#DC67E9"] },
  { id: "nuo", name: "نوو", desc: "بنفسجي ملكي مع أصفر ذهبي", colors: ["#12071F", "#20123A", "#D9A6FF", "#FFD814"] },
  { id: "snapy", name: "سنابي", desc: "بني داكن وذهبي دافئ", colors: ["#1A140D", "#2A2117", "#E5A44F", "#FFB95C"] },
  { id: "asri", name: "عصري", desc: "داكن مع وردي ونيلي", colors: ["#100F16", "#1C1B26", "#F472B6", "#818CF8"] }
];
async function appThemePage() {
  const data = await api("/admin/app/theme");
  let selected = (data.theme && data.theme.themeId) || "happy_live";
  const draw = () => {
    $("content").innerHTML = box("ثيمات التطبيق",
      '<p style="color:var(--text-secondary);font-size:var(--fs-sm)">اختر شكل التطبيق لكل المستخدمين. يتغير لون التطبيق فقط، ولا تتغير أي بيانات. يظهر الثيم الجديد عند فتح التطبيق مرة ثانية.</p>' +
      '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:14px">' +
      APP_THEMES.map((t) =>
        '<button type="button" data-theme-id="' + t.id + '" style="text-align:start;padding:14px;border-radius:12px;cursor:pointer;background:' + t.colors[0] +
        ";color:#fff;border:2px solid " + (t.id === selected ? t.colors[2] : "rgba(255,255,255,.12)") + '">' +
        '<div style="display:flex;gap:6px;margin-bottom:12px">' + t.colors.map((c) =>
          '<span style="width:30px;height:30px;border-radius:50%;background:' + c + ';border:1px solid rgba(255,255,255,.25)"></span>').join("") + "</div>" +
        '<b style="display:block;font-size:15px">' + esc(t.name) + (t.id === selected ? " ✓" : "") + "</b>" +
        '<small style="opacity:.75">' + esc(t.desc) + "</small></button>").join("") + "</div>" +
      (canManage() ? '<div style="margin-top:18px"><button class="btn btn-primary" id="appThemeSave" type="button">حفظ الثيم</button></div>' : ""));
    document.querySelectorAll("[data-theme-id]").forEach((b) => b.onclick = () => { selected = b.dataset.themeId; draw(); });
    if ($("appThemeSave")) $("appThemeSave").onclick = async () => {
      try {
        const saved = await patch("/admin/app/theme", { themeId: selected });
        selected = saved.theme.themeId;
        toast("تم حفظ الثيم. سيظهر للمستخدمين عند فتح التطبيق");
        draw();
      } catch (e) { fail(e); }
    };
  };
  draw();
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
