// قسم الشات وحسابات مديري اللوحة والمستويات — بنفس تبويبات وحقول ملفات
// الحزم الأصلية (إحصائيات/بلاغات/إعدادات عامة ووسائط وتواصل/Pusher).
function chatTabs(active) {
  const tabs = [
    ["stats", "الإحصائيات"],
    ["reports", "بلاغات الشات"],
    ["general", "عام"],
    ["media", "الوسائط"],
    ["contact", "التواصل مع الإدارة"],
    ["pusher", "Pusher"],
  ];
  return '<div class="dashboard-tabs" role="tablist">' + tabs.map(([key, label]) =>
    '<button type="button" data-chat-tab="' + key + '" class="' + (key === active ? "active" : "") + '">' + label + "</button>"
  ).join("") + "</div>";
}

function bindChatTabs() {
  document.querySelectorAll("[data-chat-tab]").forEach((b) => {
    b.onclick = () => chatAdminPage(b.dataset.chatTab);
  });
}

function statCards(cards) {
  return '<div class="dashboard-stats-grid">' + cards.map(([icon, label, value]) =>
    '<div class="dashboard-stat"><div class="dashboard-stat-icon">' + icon + '</div><div class="dashboard-stat-copy"><strong>' +
    Number(value || 0).toLocaleString("en-US") + "</strong><span>" + esc(label) + "</span></div></div>"
  ).join("") + "</div>";
}

async function chatAdminPage(tab) {
  tab = tab || "stats";
  const root = $("content");
  root.innerHTML = chatTabs(tab) + '<div class="loading">جارٍ التحميل…</div>';
  bindChatTabs();
  try {
    if (tab === "stats") await chatStatsTab(root);
    else if (tab === "reports") await chatReportsTab(root);
    else if (tab === "pusher") await chatPusherTab(root);
    else await chatSettingsTab(root, tab);
  } catch (e) {
    root.innerHTML = chatTabs(tab) + '<div class="section"><p class="error">' + esc(e.message) + "</p></div>";
    bindChatTabs();
  }
}

async function chatStatsTab(root) {
  const data = await api("/admin/chat/stats");
  const stats = data.stats || data || {};
  const periods = stats.periods || {};
  const pick = (period, key) => {
    const p = periods[period] || stats[period] || stats;
    return p[key] ?? p[key + "Count"] ?? 0;
  };
  let period = "day";
  const draw = () => {
    root.innerHTML = chatTabs("stats") +
      '<div class="dashboard-tabs">' +
      [["day", "اليوم"], ["week", "الأسبوع"], ["month", "الشهر"]].map(([k, l]) =>
        '<button type="button" data-period="' + k + '" class="' + (k === period ? "active" : "") + '">' + l + "</button>").join("") +
      "</div>" +
      statCards([
        ["▤", "الرسائل", pick(period, "messages")],
        ["⇄", "محادثات نشطة", pick(period, "rooms") || pick(period, "conversations")],
        ["♙", "من أرسلوا", pick(period, "senders")],
        ["⚑", "بلاغات الشات", pick(period, "reports")],
      ]);
    bindChatTabs();
    document.querySelectorAll("[data-period]").forEach((b) => {
      b.onclick = () => { period = b.dataset.period; draw(); };
    });
  };
  draw();
}

async function chatReportsTab(root) {
  const data = await api("/admin/chat/reports");
  const reports = data.reports || [];
  const snapshot = (r) => {
    const rows = r.messages || r.snapshot || r.reportedMessages || [];
    if (!Array.isArray(rows) || !rows.length) return "—";
    return rows.map((m) => esc((m.senderName || m.sender_name || m.senderId || "") + ": " + (m.text || m.body || m.kind || ""))).join("<br>");
  };
  root.innerHTML = chatTabs("reports") +
    '<div class="section"><div class="section-head"><h2>بلاغات الشات (' + reports.length + ')</h2></div>' +
    '<div class="table-wrap"><table><thead><tr><th>#</th><th>المبلِّغ</th><th>المبلَّغ عنه</th><th>السبب</th><th>آخر الرسائل</th><th>الحالة</th><th>تاريخ البلاغ</th><th>الإجراء</th></tr></thead><tbody>' +
    (reports.length ? reports.map((r) =>
      "<tr><td>" + esc(r.id) + "</td><td>" + esc(r.reporterName || r.reporterId || "—") + "</td><td>" +
      esc(r.reportedName || r.reportedUserId || "—") + "</td><td>" + esc(r.reason || "بدون سبب") + "</td><td>" +
      snapshot(r) + "</td><td>" + esc(r.status || "open") + "</td><td>" +
      esc(r.createdAt ? new Date(r.createdAt).toLocaleString("ar") : "—") + "</td>" +
      '<td><button class="action" data-report-status="' + esc(r.id) + '" data-next="reviewed">تمت المراجعة</button> ' +
      '<button class="action" data-report-status="' + esc(r.id) + '" data-next="dismissed">رفض</button> ' +
      '<button class="action" data-report-status="' + esc(r.id) + '" data-next="actioned">اتخاذ إجراء</button></td></tr>'
    ).join("") : '<tr><td colspan="8" class="empty">لا توجد بلاغات بعد</td></tr>') +
    "</tbody></table></div></div>";
  bindChatTabs();
  document.querySelectorAll("[data-report-status]").forEach((b) => {
    b.onclick = async () => {
      b.disabled = true;
      try {
        await api("/admin/chat/reports/" + encodeURIComponent(b.dataset.reportStatus) + "/status",
          { method: "PATCH", body: JSON.stringify({ status: b.dataset.next }) });
        await chatAdminPage("reports");
      } catch (e) { alert(e.message); b.disabled = false; }
    };
  });
}

const CHAT_SETTING_FIELDS = {
  general: [
    ["maxMessage", "الحد الأقصى للرسائل", "number", "أكثر عدد رسائل يمكن إرساله لمن ليس صديقًا؛ 0 يعني أن غير الصديق لا يستطيع بدء محادثة"],
    ["maxMessageUnlimited", "لا حد — السماح بالمراسلة الحرة", "checkbox", "يمكن لأي شخص مراسلة أي شخص بحرية دون صداقة"],
    ["pinLimit", "المحادثات المثبتة", "number", "أكثر عدد محادثات يمكن تثبيتها أعلى القائمة"],
  ],
  media: [
    ["imageEnabled", "الصور — صور JPG وPNG", "checkbox", ""],
    ["gifEnabled", "GIF — صور GIF متحركة", "checkbox", ""],
    ["videoEnabled", "الفيديو — فيديوهات MP4", "checkbox", ""],
    ["audioEnabled", "الصوت — ملفات MP3 وWAV ورسائل صوتية", "checkbox", ""],
    ["pdfEnabled", "ملفات PDF — مستندات PDF", "checkbox", ""],
    ["maxFileMb", "أكبر ملف (MB)", "number", "الصور وGIF والصوت وPDF"],
    ["maxVideoMb", "أكبر فيديو (MB)", "number", "قد يكون حد الرفع في الخادم أقل"],
    ["linkPreview", "إظهار بطاقة للرابط في الرسالة", "checkbox", "يفتح الخادم أول رابط ويقرأ عنوانه وصورته"],
    ["editWindowMinutes", "دقائق تعديل الرسالة", "number", "0 يوقف التعديل"],
    ["forwardPerMinute", "التحويلات في الدقيقة", "number", ""],
  ],
  contact: [
    ["supportName", "اسم التواصل", "text", "فارغ: اسم التطبيق متبوعًا بـ Team"],
    ["supportAvatarUrl", "صورة التواصل", "text", "رابط صورة PNG أو JPG أو WebP"],
  ],
};

async function chatSettingsTab(root, tab) {
  const data = await api("/admin/chat/settings");
  const settings = data.settings || {};
  const titles = { general: "إعدادات الشات", media: "أنواع الملفات المسموحة", contact: "التواصل مع الإدارة" };
  const valueOf = (key) => settings[key] ?? settings[key.replace(/[A-Z]/g, (c) => "_" + c.toLowerCase())] ?? "";
  root.innerHTML = chatTabs(tab) +
    '<div class="section"><div class="section-head"><h2>' + titles[tab] + "</h2></div>" +
    CHAT_SETTING_FIELDS[tab].map(([key, label, type, hint]) =>
      type === "checkbox"
        ? '<label class="field"><span><input type="checkbox" id="chatSet_' + key + '"' + (valueOf(key) ? " checked" : "") + "> " + esc(label) + "</span>" +
          (hint ? '<small class="muted">' + esc(hint) + "</small>" : "") + "</label>"
        : '<label class="field">' + esc(label) + '<input id="chatSet_' + key + '" type="' + type + '" value="' + esc(valueOf(key)) + '">' +
          (hint ? '<small class="muted">' + esc(hint) + "</small>" : "") + "</label>"
    ).join("") +
    '<button class="primary" id="chatSettingsSave" type="button">حفظ الإعدادات</button><div id="chatSettingsMsg"></div></div>';
  bindChatTabs();
  $("chatSettingsSave").onclick = async () => {
    const next = { ...settings };
    for (const [key, , type] of CHAT_SETTING_FIELDS[tab]) {
      const el = $("chatSet_" + key);
      next[key] = type === "checkbox" ? el.checked : type === "number" ? Number(el.value || 0) : el.value.trim();
    }
    try {
      await api("/admin/chat/settings", { method: "PATCH", body: JSON.stringify({ settings: next }) });
      $("chatSettingsMsg").textContent = "تم حفظ الإعدادات.";
    } catch (e) { $("chatSettingsMsg").textContent = e.message; }
  };
}

async function chatPusherTab(root) {
  const data = await api("/admin/chat/pusher");
  const entered = data.entered || data.pusher || data || {};
  const stateOf = (key) => {
    const v = entered[key];
    if (v === true) return "مُدخل ••••••••";
    if (typeof v === "string" && v) return esc(v);
    if (v && typeof v === "object") return v.entered ? "مُدخل " + esc(v.masked || "••••••••") : "غير مُدخل";
    return "غير مُدخل";
  };
  const fields = [
    ["app_id", "App ID"], ["key", "Key"], ["secret", "Secret"],
    ["cluster", "Cluster"], ["encryption_master_key_base64", "Encryption Master Key (Base64)"],
  ];
  const owner = admin && admin.role === "owner";
  root.innerHTML = chatTabs("pusher") +
    '<div class="section"><div class="section-head"><h2>Pusher</h2><span class="badge">' +
    (entered.configured ? "مفعّل" : "غير مفعّل") + "</span></div>" +
    (entered.configured ? "" : '<p class="notice"><b>ميزة الشات تحتاج Pusher</b> — أضف مفاتيح Pusher Channels ثم يبدأ الشات بالعمل في التطبيق. حتى ذلك الحين تبقى الدردشة غير متاحة.</p>') +
    "<ol class=\"muted\" style=\"line-height:2\">" +
    "<li>أنشئ تطبيق Pusher Channels جديدًا.</li>" +
    "<li>فعّل Client Events من إعدادات التطبيق.</li>" +
    "<li>فعّل Encrypted Channels وولّد مفتاح التشفير الرئيسي.</li>" +
    "<li>الصق القيم الخمس هنا واحفظ — يُطبق تلقائيًا دون إعادة نشر.</li></ol>" +
    fields.map(([key, label]) =>
      '<label class="field">' + label + ' <small class="muted">(' + stateOf(key) + ')</small>' +
      '<input id="pusher_' + key + '" type="' + (key.includes("secret") || key.includes("encryption") ? "password" : "text") +
      '" autocomplete="off" placeholder="اتركه فارغًا للإبقاء على القيمة الحالية"' + (owner ? "" : " disabled") + "></label>"
    ).join("") +
    (owner
      ? '<button class="primary" id="pusherSave" type="button">حفظ وتفعيل</button> <button class="action" id="pusherTest" type="button">اختبار الاتصال</button>'
      : '<p class="muted">إدخال مفاتيح Pusher للمالك فقط.</p>') +
    '<div id="pusherMsg"></div></div>';
  bindChatTabs();
  if (!owner) return;
  $("pusherSave").onclick = async () => {
    const body = {};
    for (const [key] of fields) body[key] = $("pusher_" + key).value.trim();
    try {
      await api("/admin/chat/pusher", { method: "PUT", body: JSON.stringify(body) });
      $("pusherMsg").textContent = "تم الحفظ والتفعيل تلقائيًا.";
      await chatAdminPage("pusher");
    } catch (e) { $("pusherMsg").textContent = e.message; }
  };
  $("pusherTest").onclick = async () => {
    try {
      const r = await api("/admin/chat/pusher/test", { method: "POST", body: "{}" });
      $("pusherMsg").textContent = r.ok ? "الاتصال بـ Pusher ناجح." : "فشل اختبار الاتصال.";
    } catch (e) { $("pusherMsg").textContent = e.message; }
  };
}

async function adminAccountsPage() {
  const root = $("content");
  const data = await api("/admin/accounts");
  const accounts = data.accounts || [];
  root.innerHTML =
    '<div class="section"><div class="section-head"><h2>حسابات مديري اللوحة (' + accounts.length + ')</h2></div>' +
    '<div class="table-wrap"><table><thead><tr><th>اسم المستخدم</th><th>الاسم</th><th>الدور</th><th>الحالة</th><th>الإجراءات</th></tr></thead><tbody>' +
    (accounts.length ? accounts.map((a) =>
      "<tr><td>" + esc(a.username) + "</td><td>" + esc(a.name || "—") + "</td><td>" + esc(a.role) + "</td><td>" + esc(a.status || "active") + "</td><td>" +
      '<button class="action" data-acct-status="' + esc(a.id) + '" data-next="' + (a.status === "disabled" ? "active" : "disabled") + '">' + (a.status === "disabled" ? "تفعيل" : "تعطيل") + "</button> " +
      '<button class="action" data-acct-role="' + esc(a.id) + '">تغيير الدور</button> ' +
      '<button class="action" data-acct-pass="' + esc(a.id) + '">كلمة المرور</button> ' +
      '<button class="action" data-acct-revoke="' + esc(a.id) + '">إلغاء الجلسات</button></td></tr>'
    ).join("") : '<tr><td colspan="5" class="empty">لا توجد حسابات</td></tr>') +
    "</tbody></table></div></div>" +
    '<div class="section"><h2>إنشاء حساب مدير</h2>' +
    '<label class="field">اسم المستخدم<input id="acctUsername" autocomplete="off"></label>' +
    '<label class="field">الاسم<input id="acctName" autocomplete="off"></label>' +
    '<label class="field">الدور<select id="acctRole"><option value="admin">مدير</option><option value="moderator">مشرف</option><option value="owner">مالك</option></select></label>' +
    '<label class="field">كلمة المرور<input id="acctPassword" type="password" autocomplete="new-password"></label>' +
    '<button class="primary" id="acctCreate" type="button">إنشاء الحساب</button><div id="acctMsg"></div></div>' +
    '<div class="section"><h2>تغيير كلمة مروري</h2>' +
    '<label class="field">كلمة المرور الحالية<input id="myCurrentPass" type="password" autocomplete="current-password"></label>' +
    '<label class="field">كلمة المرور الجديدة<input id="myNewPass" type="password" autocomplete="new-password"></label>' +
    '<button class="primary" id="myPassSave" type="button">حفظ كلمة المرور</button><div id="myPassMsg"></div></div>';
  const act = async (path, opt) => {
    try { await api(path, opt); await adminAccountsPage(); }
    catch (e) { alert(e.message); }
  };
  document.querySelectorAll("[data-acct-status]").forEach((b) => {
    b.onclick = () => act("/admin/accounts/" + encodeURIComponent(b.dataset.acctStatus) + "/status",
      { method: "PATCH", body: JSON.stringify({ status: b.dataset.next }) });
  });
  document.querySelectorAll("[data-acct-role]").forEach((b) => {
    b.onclick = () => {
      const role = prompt("الدور الجديد: owner أو admin أو moderator");
      if (role) act("/admin/accounts/" + encodeURIComponent(b.dataset.acctRole) + "/role",
        { method: "PATCH", body: JSON.stringify({ role: role.trim() }) });
    };
  });
  document.querySelectorAll("[data-acct-pass]").forEach((b) => {
    b.onclick = () => {
      const password = prompt("كلمة المرور الجديدة");
      if (password) act("/admin/accounts/" + encodeURIComponent(b.dataset.acctPass) + "/password",
        { method: "POST", body: JSON.stringify({ password }) });
    };
  });
  document.querySelectorAll("[data-acct-revoke]").forEach((b) => {
    b.onclick = () => act("/admin/accounts/" + encodeURIComponent(b.dataset.acctRevoke) + "/sessions/revoke",
      { method: "POST", body: "{}" });
  });
  $("acctCreate").onclick = async () => {
    try {
      await api("/admin/accounts", { method: "POST", body: JSON.stringify({
        username: $("acctUsername").value.trim(),
        name: $("acctName").value.trim(),
        role: $("acctRole").value,
        password: $("acctPassword").value,
      }) });
      await adminAccountsPage();
    } catch (e) { $("acctMsg").textContent = e.message; }
  };
  $("myPassSave").onclick = async () => {
    try {
      await api("/admin/auth/change-password", { method: "POST", body: JSON.stringify({
        currentPassword: $("myCurrentPass").value,
        newPassword: $("myNewPass").value,
      }) });
      $("myPassMsg").textContent = "تم تغيير كلمة المرور.";
    } catch (e) { $("myPassMsg").textContent = e.message; }
  };
}

async function levelsAdminPage() {
  const root = $("content");
  const [statsData, settingsData] = await Promise.all([
    api("/admin/levels/stats").catch((e) => ({ error: e.message })),
    api("/admin/levels/settings").catch(() => ({ settings: {} })),
  ]);
  const stats = statsData.stats || {};
  const settings = settingsData.settings || {};
  const top = stats.topUsers || [];
  root.innerHTML =
    '<div class="section"><div class="section-head"><h2>المستويات</h2></div>' +
    statCards([
      ["▥", "المستخدمون", stats.users],
      ["✦", "إجمالي الخبرة", stats.totalExp],
    ]) +
    '<div class="table-wrap"><table><thead><tr><th>#</th><th>المستخدم</th><th>الخبرة</th><th>المستوى</th></tr></thead><tbody>' +
    (top.length ? top.map((u, i) =>
      "<tr><td>" + (i + 1) + "</td><td>" + esc(u.name || u.userId) + "</td><td>" +
      Number(u.exp || 0).toLocaleString("en-US") + "</td><td>" + esc(u.level) + "</td></tr>").join("")
      : '<tr><td colspan="4" class="empty">لا توجد بيانات بعد</td></tr>') +
    "</tbody></table></div></div>" +
    '<div class="section"><h2>إعدادات المستويات</h2><div id="levelSettingsFields">' +
    Object.keys(settings).map((key) => {
      const v = settings[key];
      if (typeof v === "boolean") {
        return '<label class="field"><span><input type="checkbox" data-level-setting="' + esc(key) + '"' + (v ? " checked" : "") + "> " + esc(key) + "</span></label>";
      }
      if (typeof v === "number" || typeof v === "string") {
        return '<label class="field">' + esc(key) + '<input data-level-setting="' + esc(key) + '" value="' + esc(v) + '"></label>';
      }
      return '<label class="field">' + esc(key) + '<textarea data-level-setting-json="' + esc(key) + '" rows="4">' + esc(JSON.stringify(v, null, 2)) + "</textarea></label>";
    }).join("") +
    '</div><button class="primary" id="levelSettingsSave" type="button">حفظ الإعدادات</button><div id="levelSettingsMsg"></div></div>' +
    '<div class="section"><h2>منح خبرة</h2>' +
    '<label class="field">معرّف المستخدم<input id="grantUserId" autocomplete="off"></label>' +
    '<label class="field">خبرة المستوى<input id="grantExp" type="number" value="0"></label>' +
    '<label class="field">خبرة الشحن<input id="grantChargeExp" type="number" value="0"></label>' +
    '<button class="primary" id="grantSave" type="button">منح</button><div id="grantMsg"></div></div>';
  $("levelSettingsSave").onclick = async () => {
    const next = { ...settings };
    document.querySelectorAll("[data-level-setting]").forEach((el) => {
      const key = el.dataset.levelSetting;
      next[key] = el.type === "checkbox" ? el.checked
        : typeof settings[key] === "number" ? Number(el.value || 0) : el.value.trim();
    });
    try {
      document.querySelectorAll("[data-level-setting-json]").forEach((el) => {
        next[el.dataset.levelSettingJson] = JSON.parse(el.value);
      });
      await api("/admin/levels/settings", { method: "PATCH", body: JSON.stringify({ settings: next }) });
      $("levelSettingsMsg").textContent = "تم حفظ الإعدادات.";
    } catch (e) { $("levelSettingsMsg").textContent = e.message; }
  };
  $("grantSave").onclick = async () => {
    try {
      await api("/admin/levels/grant", { method: "POST", body: JSON.stringify({
        userId: $("grantUserId").value.trim(),
        exp: Number($("grantExp").value || 0),
        chargeExp: Number($("grantChargeExp").value || 0),
      }) });
      $("grantMsg").textContent = "تم المنح.";
      await levelsAdminPage();
    } catch (e) { $("grantMsg").textContent = e.message; }
  };
}

// قسم المتجر (mall): منتجات/أسعار/فئات/إحصائيات/إعدادات/منح، بكل ما في ملف الحزمة.
const MALL_TYPE_NAMES = { 5: "فقاعات", 4: "إطارات", 6: "دخوليات", 28: "بطاقة الملف", 12: "بانر الدخول" };

async function mallAdminPage() {
  const root = $("content");
  const [statsData, waresData] = await Promise.all([
    api("/admin/mall/stats").catch((e) => ({ error: e.message })),
    api("/admin/mall/wares").catch((e) => ({ error: e.message, wares: [], types: [], settings: {} })),
  ]);
  const stats = statsData.stats || {};
  const wares = waresData.wares || [];
  const types = waresData.types || [];
  const settings = waresData.settings || {};
  const top = stats.topWares || [];
  const typeOptions = (selected) => Object.keys(MALL_TYPE_NAMES).map((t) =>
    '<option value="' + t + '"' + (Number(selected) === Number(t) ? " selected" : "") + ">" + MALL_TYPE_NAMES[t] + "</option>").join("");
  const wareForm = (w) =>
    '<div class="grid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px">' +
    '<label class="field">الاسم<input id="mallName" maxlength="120" value="' + esc(w ? w.name : "") + '"></label>' +
    '<label class="field">العنوان<input id="mallTitle" maxlength="120" value="' + esc(w ? w.title : "") + '"></label>' +
    '<label class="field">الفئة<select id="mallType">' + typeOptions(w ? w.type : 5) + "</select></label>" +
    '<label class="field">السعر (كوينز)<input id="mallPrice" type="number" min="0" value="' + Number(w ? w.price : 0) + '"></label>' +
    '<label class="field">المدة (يوم، 0 = دائم)<input id="mallDays" type="number" min="0" value="' + Number(w ? w.expire : 30) + '"></label>' +
    '<label class="field">مستوى VIP المطلوب<input id="mallVip" type="number" min="0" value="' + Number(w ? w.vipLevel : 0) + '"></label>' +
    '<label class="field">ترتيب العرض<input id="mallSort" type="number" min="0" value="' + Number(w ? w.sortOrder : 0) + '"></label>' +
    '<label class="field">رابط الصورة<input id="mallImage" value="' + esc(w ? w.image : "") + '" placeholder="https://..."></label>' +
    '<label class="field">رابط الحركة (SVG/SVGA)<input id="mallSvg" value="' + esc(w ? w.svg : "") + '" placeholder="https://..."></label>' +
    '<label class="field">نوع الصورة<input id="mallImageType" value="' + esc(w ? w.imageType : "") + '"></label>' +
    '<label class="field"><span><input type="checkbox" id="mallEnabled"' + (!w || w.enabled ? " checked" : "") + "> مفعّل</span></label>" +
    "</div>";
  const readWareForm = () => ({
    name: $("mallName").value.trim(), title: $("mallTitle").value.trim(),
    type: Number($("mallType").value), price: Number($("mallPrice").value || 0),
    expireDays: Number($("mallDays").value || 0), vipLevel: Number($("mallVip").value || 0),
    sortOrder: Number($("mallSort").value || 0), image: $("mallImage").value.trim(),
    svg: $("mallSvg").value.trim(), imageType: $("mallImageType").value.trim(),
    enabled: $("mallEnabled").checked,
  });
  root.innerHTML =
    '<div class="section"><div class="section-head"><h2>المتجر</h2></div>' +
    statCards([
      ["▣", "المنتجات", stats.wares],
      ["✦", "منتجات مفعّلة", stats.enabledWares],
      ["▤", "عناصر في الحقائب", stats.packs],
      ["◉", "قيد الاستخدام", stats.wornPacks],
      ["♢", "الطلبات", stats.orders],
      ["＋", "إيرادات الكوينز", stats.revenue],
    ]) +
    '<div class="table-wrap"><table><thead><tr><th>#</th><th>الأكثر مبيعًا</th><th>المبيعات</th><th>الإيرادات</th></tr></thead><tbody>' +
    (top.length ? top.map((w, i) =>
      "<tr><td>" + (i + 1) + "</td><td>" + esc(w.name || w.wareId) + "</td><td>" +
      Number(w.sales || 0).toLocaleString("en-US") + "</td><td>" +
      Number(w.revenue || 0).toLocaleString("en-US") + "</td></tr>").join("")
      : '<tr><td colspan="4" class="empty">لا توجد مبيعات بعد</td></tr>') +
    "</tbody></table></div></div>" +
    '<div class="section"><div class="section-head"><h2>المنتجات</h2>' +
    '<button class="primary" id="mallAdd" type="button">＋ إضافة منتج</button></div>' +
    '<div id="mallEditor"></div>' +
    '<div class="table-wrap"><table><thead><tr><th>الصورة</th><th>الاسم</th><th>الفئة</th><th>السعر</th><th>المدة</th><th>VIP</th><th>الحالة</th><th></th></tr></thead><tbody>' +
    (wares.length ? wares.map((w) =>
      "<tr><td>" + (w.image ? '<img src="' + esc(w.image) + '" alt="" style="width:44px;height:44px;object-fit:contain">' : "▣") +
      "</td><td>" + esc(w.name) + "</td><td>" + esc(MALL_TYPE_NAMES[w.type] || w.type) + "</td><td>" +
      Number(w.price || 0).toLocaleString("en-US") + "</td><td>" + (Number(w.expire) > 0 ? esc(w.expire) + " يوم" : "دائم") +
      "</td><td>" + esc(w.vipLevel || 0) + "</td><td>" + (w.enabled ? "مفعّل" : "معطّل") + "</td>" +
      '<td><button class="action" type="button" data-mall-edit="' + esc(w.id) + '">تعديل</button> ' +
      '<button class="action" type="button" data-mall-grant="' + esc(w.id) + '">منح</button> ' +
      '<button class="action" type="button" data-mall-delete="' + esc(w.id) + '">حذف</button></td></tr>').join("")
      : '<tr><td colspan="8" class="empty">لا توجد منتجات بعد</td></tr>') +
    "</tbody></table></div></div>" +
    '<div class="section"><h2>فئات المتجر وترتيبها</h2><p class="muted">ترتيب التبويبات كما تظهر في التطبيق، وإيقاف فئة يخفيها من المتجر وتبقى في حقيبة من يملكها.</p>' +
    types.map((t, i) =>
      '<label class="field"><span><input type="checkbox" data-mall-type-enabled="' + esc(t.type) + '"' + (t.enabled ? " checked" : "") + "> " +
      esc(MALL_TYPE_NAMES[t.type] || t.type) + '</span><input type="number" min="0" data-mall-type-order="' + esc(t.type) + '" value="' + i + '"></label>').join("") +
    '<button class="primary" id="mallTypesSave" type="button">حفظ الفئات</button><div id="mallTypesMsg"></div></div>' +
    '<div class="section"><h2>إعدادات المتجر</h2>' +
    '<label class="field"><span><input type="checkbox" id="mallSettingEnabled"' + (settings["mall.enabled"] === "1" ? " checked" : "") + "> المتجر مفعّل</span></label>" +
    '<label class="field"><span><input type="checkbox" id="mallSettingSend"' + (settings["mall.send_enabled"] === "1" ? " checked" : "") + "> إرسال المنتجات كهدايا مفعّل</span></label>" +
    '<button class="primary" id="mallSettingsSave" type="button">حفظ الإعدادات</button><div id="mallSettingsMsg"></div></div>';
  const showEditor = (ware) => {
    $("mallEditor").innerHTML = "<h3>" + (ware ? "تعديل منتج" : "منتج جديد") + "</h3>" + wareForm(ware) +
      '<button class="primary" id="mallSave" type="button">حفظ المنتج</button> ' +
      '<button class="action" id="mallCancel" type="button">إلغاء</button><div id="mallEditorMsg"></div>';
    $("mallCancel").onclick = () => { $("mallEditor").innerHTML = ""; };
    $("mallSave").onclick = async () => {
      try {
        const body = JSON.stringify(readWareForm());
        if (ware) await api("/admin/mall/wares/" + encodeURIComponent(ware.id), { method: "PATCH", body });
        else await api("/admin/mall/wares", { method: "POST", body });
        await mallAdminPage();
      } catch (e) { $("mallEditorMsg").textContent = e.message; }
    };
  };
  $("mallAdd").onclick = () => showEditor(null);
  document.querySelectorAll("[data-mall-edit]").forEach((b) => {
    b.onclick = () => showEditor(wares.find((w) => w.id === b.dataset.mallEdit));
  });
  document.querySelectorAll("[data-mall-delete]").forEach((b) => {
    b.onclick = async () => {
      if (!confirm("حذف هذا المنتج؟")) return;
      try {
        await api("/admin/mall/wares/" + encodeURIComponent(b.dataset.mallDelete), { method: "DELETE" });
        await mallAdminPage();
      } catch (e) { alert(e.message); }
    };
  });
  document.querySelectorAll("[data-mall-grant]").forEach((b) => {
    b.onclick = async () => {
      const userId = prompt("معرّف المستخدم (Happy ID أو المعرّف الداخلي):");
      if (!userId) return;
      try {
        await api("/admin/mall/grant", { method: "POST", body: JSON.stringify({ userId: userId.trim(), wareId: b.dataset.mallGrant }) });
        alert("تم منح المنتج.");
        await mallAdminPage();
      } catch (e) { alert(e.message); }
    };
  });
  $("mallTypesSave").onclick = async () => {
    try {
      const next = types.map((t) => ({
        type: t.type,
        enabled: document.querySelector('[data-mall-type-enabled="' + t.type + '"]').checked ? 1 : 0,
        order: Number(document.querySelector('[data-mall-type-order="' + t.type + '"]').value || 0),
      })).sort((a, b) => a.order - b.order).map(({ type, enabled }) => ({ type, enabled }));
      await api("/admin/mall/settings", { method: "PATCH", body: JSON.stringify({ types: next }) });
      $("mallTypesMsg").textContent = "تم حفظ الفئات.";
      await mallAdminPage();
    } catch (e) { $("mallTypesMsg").textContent = e.message; }
  };
  $("mallSettingsSave").onclick = async () => {
    try {
      await api("/admin/mall/settings", { method: "PATCH", body: JSON.stringify({ settings: {
        "mall.enabled": $("mallSettingEnabled").checked ? "1" : "0",
        "mall.send_enabled": $("mallSettingSend").checked ? "1" : "0",
      } }) });
      $("mallSettingsMsg").textContent = "تم حفظ الإعدادات.";
    } catch (e) { $("mallSettingsMsg").textContent = e.message; }
  };
}
