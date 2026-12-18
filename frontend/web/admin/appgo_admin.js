// أقسام لوحة App Go 1.1.8 الأساسية بتخطيط AdminLTE (شريط جانبي/علوي،
// بطاقات small-box، بطاقات card بجداول) فوق نفس API اللوحة الحالية.
// تعتمد على $ و esc و api و admin المعرفة في index.html.
function appgoCard(title, body, tools) {
  return '<div class="lte-card"><div class="lte-card-head"><h3>' + esc(title) + "</h3>" +
    (tools || "") + '</div><div class="lte-card-body">' + body + "</div></div>";
}
function appgoSmallBox(icon, value, label, tone) {
  return '<div class="lte-small-box ' + (tone || "") + '"><div class="lte-small-box-inner"><h3>' +
    esc(value) + "</h3><p>" + esc(label) + '</p></div><div class="lte-small-box-icon">' + icon + "</div></div>";
}
function appgoTable(head, rowsHtml, emptyText) {
  return '<div class="table-wrap"><table class="lte-table"><thead><tr>' +
    head.map((h) => "<th>" + esc(h) + "</th>").join("") + "</tr></thead><tbody>" +
    (rowsHtml || '<tr><td colspan="' + head.length + '" class="empty">' + esc(emptyText || "لا توجد بيانات") + "</td></tr>") +
    "</tbody></table></div>";
}
function appgoError(root, title, e) {
  root.innerHTML = appgoCard(title, '<p class="error">' + esc(e.message || e) + "</p>" +
    '<p class="muted">إذا ظهرت رسالة هجرة 0075 فطبّق هجرة D1 رقم 0075_appgo_base.sql ثم حدّث الصفحة.</p>');
}
const appgoDate = (v) => v ? new Date(v).toLocaleString("ar") : "—";

async function appgoPage(section) {
  const root = $("content");
  root.innerHTML = '<div class="loading">جارٍ التحميل…</div>';
  try {
    if (section === "hub") return appgoHub(root);
    if (section === "languages") return await appgoLanguages(root);
    if (section === "translations") return await appgoTranslations(root);
    if (section === "pages") return await appgoPages(root);
    if (section === "app-settings") return await appgoSettings(root);
    if (section === "notifications") return await appgoNotifications(root);
    if (section === "support-tickets") return await appgoSupport(root);
    if (section === "deletion-requests") return await appgoDeletions(root);
    if (section === "moderation") return await appgoBans(root);
    if (section === "roles") return await appgoRoles(root);
    if (section === "statistics") return await appgoStatistics(root);
    root.innerHTML = appgoCard("App Go", '<p class="notice">قسم غير معروف.</p>');
  } catch (e) {
    appgoError(root, "App Go", e);
  }
}

function appgoHub(root) {
  const items = [
    ["languages", "اللغات", "لغات التطبيق المفعّلة واتجاهها والافتراضية"],
    ["translations", "الترجمات", "مفاتيح نصوص الواجهة لكل لغة"],
    ["pages", "الصفحات", "من نحن وسياسة الخصوصية والشروط"],
    ["app-settings", "إعدادات التطبيق", "الاسم والإصدار ووضع الصيانة وبريد الدعم"],
    ["notifications", "الإشعارات", "إرسال إشعار لكل المستخدمين أو لمستخدم"],
    ["support-tickets", "تذاكر الدعم والملاحظات", "رسائل المستخدمين من التطبيق والرد عليها"],
    ["deletion-requests", "طلبات حذف الحساب", "اعتماد أو رفض طلبات الحذف"],
    ["moderation", "الإشراف والحظر", "حظر المستخدمين ورفع الحظر مع السبب"],
    ["roles", "الأدوار والصلاحيات", "أدوار اللوحة وصلاحيات كل دور"],
    ["statistics", "الإحصائيات", "أرقام المنصة العامة"],
    ["audit", "سجل العمليات", "كل إجراءات مديري اللوحة"],
    ["admin-accounts", "حسابات مديري اللوحة", "إنشاء حسابات الأدمن وأدوارها"]
  ];
  root.innerHTML = '<div class="lte-grid">' + items.map(([pageKey, title, desc]) =>
    '<button type="button" class="lte-hub-item" data-appgo-go="' + pageKey + '"><b>' + esc(title) +
    "</b><span>" + esc(desc) + "</span></button>").join("") + "</div>";
  root.querySelectorAll("[data-appgo-go]").forEach((b) => {
    b.onclick = () => {
      const nav = document.querySelector('[data-page="' + b.dataset.appgoGo + '"]');
      if (nav) nav.click();
      else { page = b.dataset.appgoGo; render(); }
    };
  });
}

async function appgoStatistics(root) {
  const [appgo, stats] = await Promise.all([
    api("/admin/appgo/stats"),
    api("/admin/stats").catch(() => ({}))
  ]);
  const s = appgo.stats || {};
  root.innerHTML =
    '<div class="lte-small-boxes">' +
    appgoSmallBox("♙", s.usersTotal ?? 0, "إجمالي المستخدمين", "bg-info") +
    appgoSmallBox("●", s.usersActive ?? 0, "حسابات نشطة", "bg-success") +
    appgoSmallBox("⊘", s.usersSuspended ?? 0, "حسابات محظورة", "bg-danger") +
    appgoSmallBox("◉", s.rooms ?? 0, "الغرف", "bg-warning") +
    appgoSmallBox("▤", s.posts ?? 0, "المنشورات", "bg-info") +
    appgoSmallBox("♧", s.notifications ?? 0, "إشعارات مرسلة", "bg-success") +
    appgoSmallBox("◌", s.openTickets ?? 0, "تذاكر دعم مفتوحة", "bg-warning") +
    appgoSmallBox("✕", s.pendingDeletions ?? 0, "طلبات حذف معلّقة", "bg-danger") +
    "</div>" +
    appgoCard("ملخص المنصة", appgoTable(["المؤشر", "القيمة"], [
      ["لغات مفعّلة", s.languages], ["مفاتيح ترجمة", s.translations],
      ["حسابات محذوفة", s.usersDeleted], ["سجلات حظر نشطة", s.activeBans],
      ["رسائل غرف آخر 7 أيام", stats.stats?.summary?.roomMessagesLast7Days ?? "—"]
    ].map(([k, v]) => "<tr><td>" + esc(k) + "</td><td>" + esc(v ?? 0) + "</td></tr>").join("")));
}

async function appgoLanguages(root) {
  const data = await api("/admin/appgo/languages");
  const rows = (data.languages || []).map((l) =>
    "<tr><td dir=\"ltr\">" + esc(l.code) + "</td><td>" + esc(l.native_name) + "</td><td>" + esc(l.name) +
    "</td><td>" + (l.direction === "rtl" ? "يمين لليسار" : "يسار لليمين") + "</td><td>" +
    (l.enabled ? '<span class="badge good">مفعّلة</span>' : '<span class="badge">معطّلة</span>') +
    (l.is_default ? ' <span class="badge good">افتراضية</span>' : "") + "</td><td>" + esc(l.sort_order) +
    '</td><td><button class="action" data-lang-edit="' + esc(l.code) + '">تعديل</button> ' +
    (l.is_default ? "" : '<button class="action" data-lang-del="' + esc(l.code) + '">حذف</button>') +
    "</td></tr>").join("");
  root.innerHTML =
    appgoCard("اللغات", appgoTable(["الرمز", "الاسم الأصلي", "الاسم", "الاتجاه", "الحالة", "الترتيب", "إجراءات"], rows)) +
    appgoCard("إضافة / تعديل لغة",
      '<div class="lte-form-grid">' +
      '<label class="field">الرمز (ar / en)<input id="langCode" dir="ltr" maxlength="10"></label>' +
      '<label class="field">الاسم الأصلي<input id="langNative"></label>' +
      '<label class="field">الاسم بالإنجليزية<input id="langName" dir="ltr"></label>' +
      '<label class="field">الاتجاه<select id="langDir"><option value="rtl">يمين لليسار</option><option value="ltr">يسار لليمين</option></select></label>' +
      '<label class="field">الترتيب<input id="langSort" type="number" value="0"></label>' +
      '<label class="field">مفعّلة<select id="langEnabled"><option value="1">نعم</option><option value="0">لا</option></select></label>' +
      '<label class="field">افتراضية<select id="langDefault"><option value="0">لا</option><option value="1">نعم</option></select></label>' +
      '</div><button class="primary" id="langSave" style="width:auto;padding:11px 22px">حفظ اللغة</button> <span id="langMsg" class="muted"></span>');
  const byCode = {};
  (data.languages || []).forEach((l) => { byCode[l.code] = l; });
  root.querySelectorAll("[data-lang-edit]").forEach((b) => b.onclick = () => {
    const l = byCode[b.dataset.langEdit]; if (!l) return;
    $("langCode").value = l.code; $("langNative").value = l.native_name; $("langName").value = l.name;
    $("langDir").value = l.direction; $("langSort").value = l.sort_order;
    $("langEnabled").value = l.enabled ? "1" : "0"; $("langDefault").value = l.is_default ? "1" : "0";
    $("langCode").scrollIntoView({ behavior: "smooth" });
  });
  root.querySelectorAll("[data-lang-del]").forEach((b) => b.onclick = async () => {
    if (!confirm("حذف اللغة " + b.dataset.langDel + " وترجماتها؟")) return;
    await api("/admin/appgo/languages/" + encodeURIComponent(b.dataset.langDel), { method: "DELETE" });
    appgoLanguages(root);
  });
  $("langSave").onclick = async () => {
    try {
      await api("/admin/appgo/languages", { method: "POST", body: JSON.stringify({
        code: $("langCode").value, native_name: $("langNative").value, name: $("langName").value,
        direction: $("langDir").value, sort_order: Number($("langSort").value || 0),
        enabled: $("langEnabled").value === "1", is_default: $("langDefault").value === "1"
      }) });
      appgoLanguages(root);
    } catch (e) { $("langMsg").textContent = e.message; }
  };
}

async function appgoTranslations(root) {
  const langs = (await api("/admin/appgo/languages")).languages || [];
  let lang = langs[0]?.code || "ar", q = "";
  const draw = async () => {
    const data = await api("/admin/appgo/translations?lang=" + encodeURIComponent(lang) + "&q=" + encodeURIComponent(q));
    const rows = (data.translations || []).map((t) =>
      '<tr><td dir="ltr">' + esc(t.key) + "</td><td>" + esc(t.value) + "</td><td>" + appgoDate(t.updated_at) +
      '</td><td><button class="action" data-tr-edit="' + esc(t.key) + '" data-tr-val="' + esc(t.value) + '">تعديل</button> ' +
      '<button class="action" data-tr-del="' + esc(t.id) + '">حذف</button></td></tr>').join("");
    root.innerHTML =
      appgoCard("الترجمات",
        '<div class="lte-form-grid">' +
        '<label class="field">اللغة<select id="trLang">' + langs.map((l) =>
          '<option value="' + esc(l.code) + '"' + (l.code === lang ? " selected" : "") + ">" + esc(l.native_name) + "</option>").join("") + "</select></label>" +
        '<label class="field">بحث<input id="trQ" value="' + esc(q) + '" placeholder="المفتاح أو النص"></label>' +
        '</div><button class="action" id="trSearch">بحث</button>' +
        appgoTable(["المفتاح", "النص", "آخر تحديث", "إجراءات"], rows, "لا توجد ترجمات لهذه اللغة بعد")) +
      appgoCard("إضافة / تعديل ترجمة",
        '<div class="lte-form-grid">' +
        '<label class="field">المفتاح<input id="trKey" dir="ltr" placeholder="settings"></label>' +
        '<label class="field">النص<input id="trValue"></label></div>' +
        '<button class="primary" id="trSave" style="width:auto;padding:11px 22px">حفظ الترجمة</button> <span id="trMsg" class="muted"></span>');
    $("trLang").onchange = () => { lang = $("trLang").value; draw(); };
    $("trSearch").onclick = () => { q = $("trQ").value; draw(); };
    root.querySelectorAll("[data-tr-edit]").forEach((b) => b.onclick = () => {
      $("trKey").value = b.dataset.trEdit; $("trValue").value = b.dataset.trVal;
    });
    root.querySelectorAll("[data-tr-del]").forEach((b) => b.onclick = async () => {
      if (!confirm("حذف هذه الترجمة؟")) return;
      await api("/admin/appgo/translations/" + encodeURIComponent(b.dataset.trDel), { method: "DELETE" });
      draw();
    });
    $("trSave").onclick = async () => {
      try {
        await api("/admin/appgo/translations", { method: "POST", body: JSON.stringify({
          lang_code: lang, key: $("trKey").value, value: $("trValue").value }) });
        draw();
      } catch (e) { $("trMsg").textContent = e.message; }
    };
  };
  await draw();
}

async function appgoPages(root) {
  const data = await api("/admin/appgo/pages");
  const pages = data.pages || [];
  let slug = pages[0]?.slug || "about";
  const draw = () => {
    const p = pages.find((x) => x.slug === slug) || { slug, title_ar: "", title_en: "", body_ar: "", body_en: "", enabled: 1 };
    root.innerHTML = appgoCard("الصفحات الثابتة",
      '<div class="dashboard-tabs">' + ["about", "privacy", "terms"].map((s) =>
        '<button type="button" data-page-slug="' + s + '" class="' + (s === slug ? "active" : "") + '">' +
        ({ about: "من نحن", privacy: "سياسة الخصوصية", terms: "الشروط والأحكام" })[s] + "</button>").join("") + "</div>" +
      '<div class="lte-form-grid">' +
      '<label class="field">العنوان بالعربية<input id="pgTitleAr" value="' + esc(p.title_ar) + '"></label>' +
      '<label class="field">العنوان بالإنجليزية<input id="pgTitleEn" dir="ltr" value="' + esc(p.title_en) + '"></label>' +
      '<label class="field">منشورة<select id="pgEnabled"><option value="1"' + (p.enabled ? " selected" : "") + '>نعم</option><option value="0"' + (!p.enabled ? " selected" : "") + ">لا</option></select></label></div>" +
      '<label class="field">المحتوى بالعربية<textarea id="pgBodyAr" rows="8">' + esc(p.body_ar) + "</textarea></label>" +
      '<label class="field">المحتوى بالإنجليزية<textarea id="pgBodyEn" rows="8" dir="ltr">' + esc(p.body_en) + "</textarea></label>" +
      '<p class="muted">إذا تركت محتوى الخصوصية/الشروط فارغًا يعرض التطبيق نصه المدمج الحالي.</p>' +
      '<button class="primary" id="pgSave" style="width:auto;padding:11px 22px">حفظ الصفحة</button> <span id="pgMsg" class="muted"></span>');
    root.querySelectorAll("[data-page-slug]").forEach((b) => b.onclick = () => { slug = b.dataset.pageSlug; draw(); });
    $("pgSave").onclick = async () => {
      try {
        await api("/admin/appgo/pages/" + slug, { method: "PUT", body: JSON.stringify({
          title_ar: $("pgTitleAr").value, title_en: $("pgTitleEn").value,
          body_ar: $("pgBodyAr").value, body_en: $("pgBodyEn").value,
          enabled: $("pgEnabled").value === "1" }) });
        $("pgMsg").textContent = "تم الحفظ ✓";
        const fresh = await api("/admin/appgo/pages");
        pages.splice(0, pages.length, ...(fresh.pages || []));
      } catch (e) { $("pgMsg").textContent = e.message; }
    };
  };
  draw();
}

async function appgoSettings(root) {
  const data = await api("/admin/appgo/settings");
  const map = {};
  (data.settings || []).forEach((s) => { map[s.key] = s.value; });
  const field = (key, label, extra) =>
    '<label class="field">' + label + '<input data-setting="' + key + '" value="' + esc(map[key] ?? "") + '" ' + (extra || "") + "></label>";
  root.innerHTML = appgoCard("إعدادات التطبيق العامة",
    '<div class="lte-form-grid">' +
    field("app.name", "اسم التطبيق") +
    field("app.version", "إصدار التطبيق", 'dir="ltr"') +
    field("app.support_email", "بريد الدعم", 'dir="ltr" type="email"') +
    field("app.default_language", "اللغة الافتراضية", 'dir="ltr"') +
    '<label class="field">المظهر الافتراضي<select data-setting="app.default_theme">' +
      ["system", "light", "dark"].map((t) => '<option value="' + t + '"' + (map["app.default_theme"] === t ? " selected" : "") + ">" +
        ({ system: "حسب الجهاز", light: "فاتح", dark: "داكن" })[t] + "</option>").join("") + "</select></label>" +
    '<label class="field">وضع الصيانة<select data-setting="app.maintenance_mode">' +
      '<option value="0"' + (map["app.maintenance_mode"] !== "1" ? " selected" : "") + '>متوقف</option>' +
      '<option value="1"' + (map["app.maintenance_mode"] === "1" ? " selected" : "") + ">مفعّل</option></select></label>" +
    field("app.maintenance_message", "رسالة الصيانة") +
    '<label class="field">إشعارات البريد<select data-setting="notifications.email_enabled">' +
      '<option value="0"' + (map["notifications.email_enabled"] !== "1" ? " selected" : "") + '>متوقفة</option>' +
      '<option value="1"' + (map["notifications.email_enabled"] === "1" ? " selected" : "") + ">مفعّلة</option></select></label>" +
    "</div>" +
    '<button class="primary" id="setSave" style="width:auto;padding:11px 22px">حفظ الإعدادات</button> <span id="setMsg" class="muted"></span>');
  $("setSave").onclick = async () => {
    const settings = {};
    root.querySelectorAll("[data-setting]").forEach((el) => { settings[el.dataset.setting] = el.value; });
    try {
      await api("/admin/appgo/settings", { method: "PUT", body: JSON.stringify({ settings }) });
      $("setMsg").textContent = "تم الحفظ ✓";
    } catch (e) { $("setMsg").textContent = e.message; }
  };
}

async function appgoNotifications(root) {
  const data = await api("/admin/appgo/notifications");
  const rows = (data.notifications || []).map((n) =>
    "<tr><td>" + esc(n.title) + "</td><td>" + esc(n.body) + "</td><td>" +
    (n.audience === "all" ? "كل المستخدمين" : esc(n.target_name || n.target_user_id)) +
    "</td><td>" + appgoDate(n.created_at) +
    '</td><td><button class="action" data-notif-del="' + esc(n.id) + '">حذف</button></td></tr>').join("");
  root.innerHTML =
    appgoCard("إرسال إشعار",
      '<div class="lte-form-grid">' +
      '<label class="field">العنوان<input id="ntTitle"></label>' +
      '<label class="field">الجمهور<select id="ntAudience"><option value="all">كل المستخدمين</option><option value="user">مستخدم محدد</option></select></label>' +
      '<label class="field">معرّف المستخدم (عند التحديد)<input id="ntTarget" dir="ltr"></label></div>' +
      '<label class="field">النص<textarea id="ntBody" rows="3"></textarea></label>' +
      '<button class="primary" id="ntSend" style="width:auto;padding:11px 22px">إرسال الإشعار</button> <span id="ntMsg" class="muted"></span>' +
      '<p class="muted">يظهر الإشعار في صندوق إشعارات التطبيق (الإعدادات ← الإشعارات).</p>') +
    appgoCard("الإشعارات المرسلة", appgoTable(["العنوان", "النص", "الجمهور", "التاريخ", "إجراءات"], rows, "لا توجد إشعارات مرسلة بعد"));
  root.querySelectorAll("[data-notif-del]").forEach((b) => b.onclick = async () => {
    if (!confirm("حذف هذا الإشعار من صناديق المستخدمين؟")) return;
    await api("/admin/appgo/notifications/" + encodeURIComponent(b.dataset.notifDel), { method: "DELETE" });
    appgoNotifications(root);
  });
  $("ntSend").onclick = async () => {
    try {
      await api("/admin/appgo/notifications", { method: "POST", body: JSON.stringify({
        title: $("ntTitle").value, body: $("ntBody").value,
        audience: $("ntAudience").value, target_user_id: $("ntTarget").value }) });
      appgoNotifications(root);
    } catch (e) { $("ntMsg").textContent = e.message; }
  };
}

async function appgoSupport(root) {
  const data = await api("/admin/appgo/support");
  const statusLabel = { open: "مفتوحة", answered: "تم الرد", closed: "مغلقة" };
  const rows = (data.tickets || []).map((t) =>
    "<tr><td>" + (t.kind === "feedback" ? "ملاحظات" : "دعم") + "</td><td>" + esc(t.user_name || t.user_email) +
    "</td><td>" + esc(t.subject || "—") + "</td><td>" + esc(t.message) + "</td><td>" +
    '<span class="badge' + (t.status === "open" ? "" : " good") + '">' + statusLabel[t.status] + "</span></td><td>" +
    appgoDate(t.created_at) + '</td><td><button class="action" data-ticket="' + esc(t.id) + '">رد / إغلاق</button></td></tr>').join("");
  root.innerHTML =
    appgoCard("تذاكر الدعم والملاحظات", appgoTable(["النوع", "المستخدم", "الموضوع", "الرسالة", "الحالة", "التاريخ", "إجراءات"], rows, "لا توجد تذاكر بعد")) +
    '<div id="ticketReply"></div>';
  const byId = {};
  (data.tickets || []).forEach((t) => { byId[t.id] = t; });
  root.querySelectorAll("[data-ticket]").forEach((b) => b.onclick = () => {
    const t = byId[b.dataset.ticket];
    $("ticketReply").innerHTML = appgoCard("الرد على: " + (t.subject || t.message.slice(0, 40)),
      '<label class="field">الرد<textarea id="tkReply" rows="4">' + esc(t.reply || "") + "</textarea></label>" +
      '<label class="field">الحالة<select id="tkStatus">' +
      ["open", "answered", "closed"].map((s) => '<option value="' + s + '"' + (t.status === s ? " selected" : "") + ">" + statusLabel[s] + "</option>").join("") +
      '</select></label><button class="primary" id="tkSave" style="width:auto;padding:11px 22px">حفظ الرد</button> <span id="tkMsg" class="muted"></span>');
    $("ticketReply").scrollIntoView({ behavior: "smooth" });
    $("tkSave").onclick = async () => {
      try {
        await api("/admin/appgo/support/" + encodeURIComponent(t.id), { method: "PUT",
          body: JSON.stringify({ reply: $("tkReply").value, status: $("tkStatus").value }) });
        appgoSupport(root);
      } catch (e) { $("tkMsg").textContent = e.message; }
    };
  });
}

async function appgoDeletions(root) {
  const data = await api("/admin/appgo/deletion-requests");
  const label = { pending: "معلّق", approved: "تم الحذف", rejected: "مرفوض" };
  const rows = (data.requests || []).map((r) =>
    "<tr><td>" + esc(r.user_name || r.user_email) + "</td><td>" + esc(r.reason || "—") + "</td><td>" +
    '<span class="badge' + (r.status === "pending" ? "" : " good") + '">' + label[r.status] + "</span></td><td>" +
    appgoDate(r.created_at) + "</td><td>" + (r.status === "pending"
      ? '<button class="action" data-del-approve="' + esc(r.id) + '">اعتماد الحذف</button> <button class="action" data-del-reject="' + esc(r.id) + '">رفض</button>'
      : appgoDate(r.handled_at)) + "</td></tr>").join("");
  root.innerHTML = appgoCard("طلبات حذف الحساب",
    appgoTable(["المستخدم", "السبب", "الحالة", "تاريخ الطلب", "إجراءات"], rows, "لا توجد طلبات حذف") +
    '<p class="muted">اعتماد الحذف يوقف الحساب نهائيًا (deleted) ويلغي كل جلساته.</p>');
  const decide = async (id, decision) => {
    if (decision === "approved" && !confirm("اعتماد حذف الحساب نهائيًا وإلغاء جلساته؟")) return;
    await api("/admin/appgo/deletion-requests/" + encodeURIComponent(id), { method: "PUT", body: JSON.stringify({ decision }) });
    appgoDeletions(root);
  };
  root.querySelectorAll("[data-del-approve]").forEach((b) => b.onclick = () => decide(b.dataset.delApprove, "approved"));
  root.querySelectorAll("[data-del-reject]").forEach((b) => b.onclick = () => decide(b.dataset.delReject, "rejected"));
}

async function appgoBans(root) {
  const data = await api("/admin/appgo/bans");
  const rows = (data.bans || []).map((b) =>
    "<tr><td>" + esc(b.user_name || b.user_email) + "</td><td>" + esc(b.reason || "—") + "</td><td>" +
    appgoDate(b.created_at) + "</td><td>" + (b.expires_at ? appgoDate(b.expires_at) : "دائم") + "</td><td>" +
    (b.lifted_at ? '<span class="badge good">رُفع ' + appgoDate(b.lifted_at) + "</span>"
      : '<span class="badge">نشط</span> <button class="action" data-unban="' + esc(b.id) + '">رفع الحظر</button>') +
    "</td></tr>").join("");
  const suspended = (data.suspended || []).map((u) =>
    "<tr><td>" + esc(u.user_name || u.email) + '</td><td dir="ltr">' + esc(u.id) +
    '</td><td><button class="action" data-unban-user="' + esc(u.id) + '">رفع الحظر</button></td></tr>').join("");
  root.innerHTML =
    appgoCard("حظر مستخدم",
      '<div class="lte-form-grid">' +
      '<label class="field">معرّف المستخدم<input id="banUser" dir="ltr"></label>' +
      '<label class="field">السبب<input id="banReason"></label>' +
      '<label class="field">ينتهي في (اختياري)<input id="banExpires" type="datetime-local"></label></div>' +
      '<button class="primary" id="banSave" style="width:auto;padding:11px 22px;background:#dc3545;color:#fff">حظر المستخدم</button> <span id="banMsg" class="muted"></span>' +
      '<p class="muted">الحظر يوقف الحساب ويلغي جلساته فورًا، ويظهر للمستخدم إشعار الحظر عند محاولة الدخول.</p>') +
    appgoCard("سجل الحظر", appgoTable(["المستخدم", "السبب", "تاريخ الحظر", "الانتهاء", "الحالة"], rows, "لا توجد سجلات حظر")) +
    appgoCard("حسابات موقوفة حاليًا", appgoTable(["المستخدم", "المعرّف", "إجراءات"], suspended, "لا توجد حسابات موقوفة"));
  const lift = async (id) => {
    await api("/admin/appgo/bans/" + encodeURIComponent(id) + "/lift", { method: "POST", body: "{}" });
    appgoBans(root);
  };
  root.querySelectorAll("[data-unban]").forEach((b) => b.onclick = () => lift(b.dataset.unban));
  root.querySelectorAll("[data-unban-user]").forEach((b) => b.onclick = () => lift(b.dataset.unbanUser));
  $("banSave").onclick = async () => {
    try {
      await api("/admin/appgo/bans", { method: "POST", body: JSON.stringify({
        user_id: $("banUser").value, reason: $("banReason").value,
        expires_at: $("banExpires").value ? new Date($("banExpires").value).toISOString() : "" }) });
      appgoBans(root);
    } catch (e) { $("banMsg").textContent = e.message; }
  };
}

async function appgoRoles(root) {
  const data = await api("/admin/appgo/roles");
  const rows = (data.roles || []).map((r) => {
    let perms = [];
    try { perms = JSON.parse(r.permissions_json || "[]"); } catch (e) { perms = []; }
    return "<tr><td>" + esc(r.label) + '</td><td dir="ltr">' + esc(r.name) + "</td><td>" +
      perms.map((p) => '<span class="badge" dir="ltr">' + esc(p) + "</span>").join(" ") + "</td><td>" +
      (r.is_system ? "نظامي" : "مخصص") + "</td><td>" +
      '<button class="action" data-role-edit="' + esc(r.name) + '">تعديل</button> ' +
      (r.is_system ? "" : '<button class="action" data-role-del="' + esc(r.name) + '">حذف</button>') + "</td></tr>";
  }).join("");
  root.innerHTML =
    appgoCard("الأدوار والصلاحيات", appgoTable(["الدور", "الاسم", "الصلاحيات", "النوع", "إجراءات"], rows)) +
    appgoCard("إضافة / تعديل دور (المالك فقط)",
      '<div class="lte-form-grid">' +
      '<label class="field">اسم الدور<input id="roleName" dir="ltr" placeholder="support"></label>' +
      '<label class="field">التسمية<input id="roleLabel"></label></div>' +
      '<label class="field">الصلاحيات (واحدة في كل سطر)<textarea id="rolePerms" rows="5" dir="ltr" placeholder="dashboard.read&#10;users.read"></textarea></label>' +
      '<button class="primary" id="roleSave" style="width:auto;padding:11px 22px">حفظ الدور</button> <span id="roleMsg" class="muted"></span>' +
      '<p class="muted">الأدوار النظامية (owner/admin/moderator) هي المفعّلة في تسجيل دخول اللوحة؛ الأدوار المخصصة تُحفظ هنا ككتالوج صلاحيات.</p>');
  const byName = {};
  (data.roles || []).forEach((r) => { byName[r.name] = r; });
  root.querySelectorAll("[data-role-edit]").forEach((b) => b.onclick = () => {
    const r = byName[b.dataset.roleEdit]; if (!r) return;
    $("roleName").value = r.name; $("roleLabel").value = r.label;
    try { $("rolePerms").value = JSON.parse(r.permissions_json || "[]").join("\n"); } catch (e) { $("rolePerms").value = ""; }
  });
  root.querySelectorAll("[data-role-del]").forEach((b) => b.onclick = async () => {
    if (!confirm("حذف الدور " + b.dataset.roleDel + "؟")) return;
    await api("/admin/appgo/roles/" + encodeURIComponent(b.dataset.roleDel), { method: "DELETE" });
    appgoRoles(root);
  });
  $("roleSave").onclick = async () => {
    try {
      await api("/admin/appgo/roles", { method: "POST", body: JSON.stringify({
        name: $("roleName").value, label: $("roleLabel").value,
        permissions: $("rolePerms").value.split("\n").map((s) => s.trim()).filter(Boolean) }) });
      appgoRoles(root);
    } catch (e) { $("roleMsg").textContent = e.message; }
  };
}
