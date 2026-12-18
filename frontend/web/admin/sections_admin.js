// أقسام اللوحة التي كانت placeholder: المناطق والدول + المنشورات.
// تعتمد على $ و esc و api و metric و admin المعرفة في index.html،
// وبنفس تصميم لوحة App Go/AdminLTE الحالي (section/cards/table).
// الأقسام التي لا ميزة لها في الويب حُذفت من القائمة بدل عرض بيانات وهمية.

async function regionsAdminPage() {
  const data = await api("/admin/sections/regions");
  const rows = data.regions || [];
  const totals = data.totals || {};
  const body = rows.length
    ? rows.map((r) => {
        const name = r.countryName || r.countryCode || "غير محددة";
        const flag = r.countryFlag ? esc(r.countryFlag) + " " : "";
        return "<tr><td>" + flag + esc(name) + "</td>" +
          '<td dir="ltr">' + esc(r.countryCode || "—") + "</td>" +
          "<td>" + Number(r.users || 0).toLocaleString("en-US") + "</td>" +
          "<td>" + Number(r.activeUsers || 0).toLocaleString("en-US") + "</td></tr>";
      }).join("")
    : '<tr><td colspan="4" class="empty">لا توجد ملفات مستخدمين بعد</td></tr>';
  $("content").innerHTML =
    '<div class="cards">' +
    metric("الدول المسجلة", totals.countries) +
    metric("إجمالي الملفات", totals.profiles) +
    metric("بدون دولة", totals.withoutCountry) +
    "</div>" +
    '<div class="section"><div class="section-head"><div><h2>المناطق والدول</h2>' +
    '<p class="muted">مجمّعة من دولة كل مستخدم في ملفه الشخصي كما هي محفوظة في قاعدة البيانات.</p></div></div>' +
    '<div class="table-wrap"><table><thead><tr><th>الدولة</th><th>الرمز</th><th>المستخدمون</th><th>النشطون</th></tr></thead>' +
    "<tbody>" + body + "</tbody></table></div></div>";
}

async function postsAdminPage(status, q) {
  status = status || "";
  q = q || "";
  const data = await api(
    "/admin/sections/posts?status=" + encodeURIComponent(status) +
    "&q=" + encodeURIComponent(q)
  );
  const rows = data.posts || [];
  const counts = data.counts || {};
  const labels = { published: "منشور", hidden: "مخفي", deleted: "محذوف" };
  const canManage = admin.role === "owner" || admin.role === "admin" || admin.role === "moderator";
  const body = rows.length
    ? rows.map((p) => {
        const action = !canManage || p.status === "deleted"
          ? "—"
          : p.status === "published"
            ? '<button class="action" data-post-status="' + esc(p.id) + '" data-next="hidden">إخفاء</button>'
            : '<button class="action" data-post-status="' + esc(p.id) + '" data-next="published">إظهار</button>';
        return "<tr><td>" + esc(p.authorName || "مستخدم") +
          (p.authorHappyId ? '<br><small dir="ltr">' + esc(p.authorHappyId) + "</small>" : "") + "</td>" +
          "<td>" + esc(String(p.content || "").slice(0, 240)) + "</td>" +
          '<td><span class="badge ' + (p.status === "published" ? "good" : p.status === "hidden" ? "warn" : "bad") + '">' +
          esc(labels[p.status] || p.status) + "</span></td>" +
          "<td>" + Number(p.likes || 0) + " / " + Number(p.comments || 0) + " / " + Number(p.reports || 0) + "</td>" +
          "<td>" + esc(new Date(p.createdAt).toLocaleString("ar")) + "</td>" +
          "<td>" + action + "</td></tr>";
      }).join("")
    : '<tr><td colspan="6" class="empty">لا توجد منشورات مطابقة</td></tr>';
  const tab = (value, label) =>
    '<button type="button" class="' + (status === value ? "active" : "") +
    '" data-post-tab="' + value + '">' + label + "</button>";
  $("content").innerHTML =
    '<div class="cards">' +
    metric("إجمالي المنشورات", counts.total) +
    metric("منشورة", counts.published) +
    metric("مخفية", counts.hidden) +
    metric("محذوفة", counts.deleted) +
    "</div>" +
    '<div class="section"><div class="section-head"><div><h2>المنشورات</h2>' +
    '<p class="muted">منشورات المستخدمين الفعلية؛ الإخفاء يزيل المنشور من الخلاصة دون حذفه، وكل إجراء يُسجَّل في سجل العمليات.</p></div>' +
    '<input id="postSearch" class="search" value="' + esc(q) + '" placeholder="ابحث في النص أو الكاتب أو ID"></div>' +
    '<nav class="dashboard-tabs" aria-label="حالة المنشورات">' +
    tab("", "الكل") + tab("published", "منشورة") + tab("hidden", "مخفية") + tab("deleted", "محذوفة") +
    "</nav>" +
    '<div class="table-wrap"><table><thead><tr><th>الكاتب</th><th>النص</th><th>الحالة</th>' +
    "<th>إعجاب / تعليق / بلاغ</th><th>التاريخ</th><th>الإجراء</th></tr></thead>" +
    "<tbody>" + body + "</tbody></table></div></div>";
  document.querySelectorAll("[data-post-tab]").forEach((b) => {
    b.onclick = () => postsAdminPage(b.dataset.postTab, $("postSearch").value.trim());
  });
  $("postSearch").onkeydown = (e) => {
    if (e.key === "Enter") postsAdminPage(status, $("postSearch").value.trim());
  };
  document.querySelectorAll("[data-post-status]").forEach((b) => {
    b.onclick = async () => {
      b.disabled = true;
      try {
        await api("/admin/sections/posts/" + encodeURIComponent(b.dataset.postStatus) + "/status", {
          method: "PATCH",
          body: JSON.stringify({ status: b.dataset.next })
        });
        await postsAdminPage(status, q);
      } catch (e) {
        b.disabled = false;
        window.alert(e.message);
      }
    };
  });
}
