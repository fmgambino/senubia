"use strict";
const paths = {
  home: "M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z",
  records: "M5 3h14v18H5zM8 7h8M8 11h8M8 15h6",
  users:
    "M3 21v-3q0-4 6-4t6 4v3M16 14q5 0 5 4v3M9 3a4 4 0 1 0 0 8 4 4 0 1 0 0-8M16 3q6 4 0 8",
  shield: "M12 22 21 16V5l-9-3-9 3v11zM8 12l3 3 5-5",
  user: "M12 3a4 4 0 1 0 0 8 4 4 0 1 0 0-8M4 22v-3q0-5 8-5t8 5v3",
  bell: "M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4",
  integrations: "M8 3v5m8-5v5M6 8h12v4a6 6 0 0 1-12 0zM12 18v4",
  settings:
    "M12 2v3m0 14v3M2 12h3m14 0h3M5 5l2 2m10 10 2 2M19 5l-2 2M7 17l-2 2M12 5a7 7 0 1 0 0 14 7 7 0 1 0 0-14",
  audit: "M3 12h4l3-8 4 16 3-8h4",
  sun: "M12 2v3m0 14v3M2 12h3m14 0h3M12 7a5 5 0 1 0 0 10 5 5 0 1 0 0-10",
  moon: "M20 14A9 9 0 0 1 10 3a9 9 0 1 0 10 11z",
  expand: "M8 3H3v5m13-5h5v5M3 16v5h5m13-5v5h-5",
  logout: "M10 17l5-5-5-5m5 5H3M15 3h6v18h-6",
  plus: "M12 5v14M5 12h14",
  upload: "M12 16V3m-5 5 5-5 5 5M4 16v5h16v-5",
  download: "M12 3v13m-5-5 5 5 5-5M4 17v4h16v-4",
  edit: "M14 5l5 5M4 20l4-1L21 6l-4-4L4 15z",
  trash: "M3 6h18M8 6V3h8v3M6 6l1 15h10l1-15",
  left: "M15 18l-6-6 6-6",
  right: "M9 18l6-6-6-6",
  clock: "M12 3a9 9 0 1 0 0 18 9 9 0 1 0 0-18M12 7v5l4 2",
  check: "M5 12l4 4L19 6",
  office: "M4 3h16v18H4zM8 7h2m4 0h2M8 11h2m4 0h2M10 21v-5h4v5",
  menu: "M3 6h18M3 12h18M3 18h18",
  info: "M12 3a9 9 0 1 0 0 18 9 9 0 1 0 0-18M12 11v5m0-8v.1",
  refresh: "M20 7v5h-5M4 17v-5h5M20 12a8 8 0 0 0-14-5M4 12a8 8 0 0 0 14 5",
};
const $ = (s) => document.querySelector(s),
  esc = (v) =>
    String(v ?? "").replace(
      /[&<>"']/g,
      (c) =>
        ({
          "&": "&amp;",
          "<": "&lt;",
          ">": "&gt;",
          '"': "&quot;",
          "'": "&#39;",
        })[c],
    ),
  money = (v,currency="ARS") =>
    Number(v || 0).toLocaleString("es-AR", {
      style: "currency",
      currency,
    });
const icon = (k) =>
  `<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${paths[k] || paths.records}"/></svg>`;
const button = (label, cmd, arg = "", style = "secondary", sym = "") =>
  `<button type="button" class="${style}" data-cmd="${esc(cmd)}" data-arg="${esc(arg)}">${sym ? icon(sym) : ""}${esc(label)}</button>`;
const PORTAL_SLUG = document.body.dataset.portal || "";
let portalInfo = null;
let state = null,
  route = "home",
  rows = [],
  reference = {},
  page = 1,
  perPage = 25,
  query = "",
  scope = "tenant",
  modalSave = null;
function toast(msg, bad = false) {
  $("#toast").textContent = msg;
  $("#toast").style.background = bad ? "#962e36" : "#163b54";
  $("#toast").style.display = "block";
  setTimeout(() => ($("#toast").style.display = "none"), 5000);
}
async function api(action, data = null, params = {}) {
  const url = new URL("./api.php", document.baseURI);
  url.searchParams.set("action", action);
  for (const [k, v] of Object.entries(params)) url.searchParams.set(k, v);
  let r;
  try {
    r = await fetch(url, {
      method: data === null ? "GET" : "POST",
      credentials: "same-origin",
      cache: "no-store",
      headers:
        data === null
          ? { "X-Tenant-ID": String(state?.tenant_id ?? 0) }
          : {
              "X-Tenant-ID": String(state?.tenant_id ?? 0),
              "Content-Type": "application/json",
              "X-CSRF-Token": state?.csrf || "",
            },
      body: data === null ? undefined : JSON.stringify(data),
    });
  } catch {
    throw Error(
      "Sin conexión. Los cambios no se guardaron; volvé a intentar cuando tengas Internet.",
    );
  }
  const responseText = await r.text();
  let b;
  try {
    b = JSON.parse(responseText);
    if (!b || typeof b !== "object") throw Error("INVALID_JSON");
  } catch {
    throw Error(
      "El servidor devolvió una respuesta no válida (HTTP " + r.status + "). Revisá el registro de errores de PHP. No hace falta borrar la base ni reinstalar.",
    );
  }
  if (!r.ok) {
    if (r.status === 401 && action !== "login") await boot();
    throw Error(b.error || "No se pudo completar la operación.");
  }
  return b;
}
function has(...roles) {
  return (
    state?.user?.superadmin || roles.some((r) => state?.roles?.includes(r))
  );
}
function institutionUrl(slug) {
  const u = new URL(state.platform_url);
  u.hostname = slug + "." + u.hostname;
  return u.href;
}
const tenant = () =>
  state.tenants.find((t) => Number(t.id) === Number(state.tenant_id));
function canWrite(kind) {
  return state.user.superadmin || has("admin") || state.roles.some(r=>state.modules[kind].roles.includes(r) && state.permissions?.[r]?.[kind]?.write!==false && state.permissions?.[r]?.[kind]?.read!==false);
}
function showModal(title, html, save = null, label = "Guardar") {
  modalSave = save;
  $("#modalTitle").textContent = title;
  $("#modalBody").innerHTML =
    html + '<p id="formError" class="form-error" role="alert"></p>';
  $("#modalOK").hidden = !save;
  $("#modalOK").textContent = label;
  if (!$("#modal").open) $("#modal").showModal();
}
function field(key, label, value = "", type = "text", required = false) {
  return `<label class="field">${esc(label)}<input name="${esc(key)}" type="${type}" value="${esc(value)}" ${type === "number" ? 'step="0.01"' : ""} ${required ? "required" : ""}></label>`;
}
function select(key, label, options, value = "") {
  return `<label class="field">${esc(label)}<select name="${esc(key)}">${options.map((o) => `<option value="${esc(o[0])}" ${String(o[0]) === String(value) ? "selected" : ""}>${esc(o[1])}</option>`).join("")}</select></label>`;
}
function check(key, label, value = false) {
  return `<label class="checkfield"><input type="checkbox" name="${esc(key)}" ${value ? "checked" : ""}>${esc(label)}</label>`;
}
function formValues() {
  const form = $("#editForm");
  if (form && !form.reportValidity())
    throw Error("Completá los campos requeridos.");
  const out = Object.fromEntries(new FormData(form).entries());
  form.querySelectorAll("input[type=checkbox]").forEach((el) => {
    out[el.name] = el.checked;
  });
  return out;
}
async function upload(file, purpose = "material") {
  if (!file) return "";
  const fd = new FormData();
  fd.append("file", file);
  fd.append("purpose", purpose);
  fd.append("scope", scope);
  const r = await fetch("./file.php", {
    method: "POST",
    headers: { "X-CSRF-Token": state.csrf, "X-Tenant-ID": String(state.tenant_id ?? 0) },
    body: fd,
  });
  const d = await r.json();
  if (!r.ok) throw Error(d.error || "No se pudo adjuntar.");
  return d.id;
}
function linkFile(id, label = "Descargar archivo") {
  return id
    ? `<a href="./file.php?id=${Number(id)}" target="_blank" rel="noopener">${esc(label)}</a>`
    : "—";
}
function roleNames() {
  return state.roles.map((r) => state.role_names[r] || r).join(", ");
}
const groups = [
  ["Gestión institucional", [["inventory","Inventario institucional"],["maintenance","Mantenimiento y soporte"],["institution_document","Documentación institucional"]]],
  [
    "Gestión educativa",
    [
      ["student", "Alumnos"],
      ["course", "Cursos y materias"],
      ["enrollment", "Matrículas"],
      ["grade", "Calificaciones"],
      ["student_attendance", "Asistencia alumnos"],
      ["conduct", "Convivencia"],
    ],
  ],
  [
    "Aula Virtual",
    [
      ["lesson", "Contenidos"],
      ["live", "Clases en vivo"],
      ["task", "Tareas y evaluaciones"],
      ["submission", "Entregas"],
      ["forum", "Foro"],
      ["progress", "Mi progreso"],
      ["question", "Banco de preguntas"],
    ],
  ],
  [
    "Administración",
    [
      ["fee", "Cuotas"],
      ["expense", "Gastos y proveedores"],
      ["payments", "Pagos"],
      ["billing", "Mi suscripción"],
      ["paymentconfig", "Medios de cobro"],
    ],
  ],
  [
    "Personal y Haberes",
    [
      ["staff", "Legajos del personal"],
      ["leave", "Licencias y novedades"],
      ["clock", "Relojes y plantillas"],
      ["punch", "Asistencia del personal"],
      ["payslip", "Mis recibos / Haberes"],
    ],
  ],
  [
    "Institución",
    [
      ["notice", "Comunicados"],
      ["event", "Calendario"],
      ["users", "Usuarios y roles"],
      ["audit", "Auditoría"],
      ["migration", "Migración desde GENUBE"],
    ],
  ],
];
function visible(k) {
  if(k==="record"||k==="records")return false;
  if (state.user.superadmin) return true;
  if(k==="settings"||k==="integrations")return false;
  if(state.modules[k]&&state.permissions&&!has("admin")){const enabled=state.roles.some(r=>!state.permissions[r]?.[k]||state.permissions[r][k].read);if(!enabled)return false;}
  const r = state.roles;
  const map = {
    inventory:["admin","secretary"],maintenance:["admin","secretary"],institution_document:["admin","secretary","director"],
    student: [
      "admin",
      "director",
      "secretary",
      "preceptor",
      "teacher",
      "student",
      "guardian",
    ],
    course: [
      "admin",
      "director",
      "secretary",
      "preceptor",
      "teacher",
      "student",
      "guardian",
    ],
    enrollment: [
      "admin",
      "director",
      "secretary",
      "preceptor",
      "teacher",
      "student",
      "guardian",
    ],
    grade: [
      "admin",
      "director",
      "secretary",
      "teacher",
      "preceptor",
      "student",
      "guardian",
    ],
    student_attendance: [
      "admin",
      "director",
      "secretary",
      "preceptor",
      "teacher",
      "student",
      "guardian",
    ],
    conduct: [
      "admin",
      "director",
      "secretary",
      "preceptor",
      "student",
      "guardian",
    ],
    lesson: ["admin", "director", "teacher", "student", "guardian"],
    live: ["admin", "director", "teacher", "student", "guardian"],
    task: ["admin", "director", "teacher", "student", "guardian"],
    submission: ["admin", "director", "teacher", "student"],
    forum: ["admin", "director", "teacher", "student", "guardian"],
    progress: ["student", "teacher", "director"],
    question: ["admin", "teacher", "director"],
    fee: ["admin", "accountant", "guardian", "student"],
    expense: ["admin", "accountant"],
    payments: ["admin", "accountant", "guardian", "student"],
    billing: ["admin", "accountant", "director"],
    paymentconfig: ["admin", "accountant"],
    staff: ["admin", "hr", "teacher", "staff", "preceptor", "accountant"],
    leave: ["admin", "hr", "teacher", "staff", "preceptor", "accountant"],
    clock: ["admin", "hr"],
    punch: ["admin", "hr", "teacher", "staff", "preceptor", "accountant"],
    payslip: [
      "admin",
      "hr",
      "accountant",
      "teacher",
      "staff",
      "preceptor",
      "secretary",
      "director",
    ],
    users: ["admin", "hr", "accountant", "secretary", "director"],
    audit: ["admin", "director"],
    migration: ["admin"],
    settings:["admin"],integrations:["admin"],shield:["admin"],chat:["admin","director","secretary","teacher","preceptor","student","guardian","staff","hr","accountant"],
  };
  return (
    (map[k] || []).some((x) => r.includes(x)) ||
    ["notice", "event", "profile", "home"].includes(k)
  );
}
function navKey0215(suffix='route'){
 return 'senubia-nav:'+String(state?.user?.id||0)+':'+String(state?.tenant_id||0)+':'+suffix;
}
function navRead0215(suffix='route'){try{return sessionStorage.getItem(navKey0215(suffix))}catch{return null}}
function navWrite0215(value,suffix='route'){try{sessionStorage.setItem(navKey0215(suffix),value)}catch{}}
function restoreRoute0215(){
 const k=navRead0215();
 const known=['home','plans','institutions','payments','platformpayments','billing','paymentconfig','platformconfig','users','audit','migration','settings','integrations','shield','chat','statistics','notice','profile'];
 return k&&(Object.prototype.hasOwnProperty.call(state.modules||{},k)||known.includes(k))&&(state.user.superadmin||visible(k))?k:'home';
}
async function boot() {
  state = await api("session");
  if (PORTAL_SLUG) {
    portalInfo = await api("portal", null, { slug: PORTAL_SLUG });
    if(portalInfo.settings)state.settings=portalInfo.settings;
    if (state.user && Number(state.tenant_id) !== Number(portalInfo.id)) {
      await api("select_tenant", { id: portalInfo.id });
      state = await api("session");
    }
  }
  if (!state.user) return login();
  if(state.pending)return pendingScreen();
  if (!state.tenant_id && state.tenants.length && !state.user.superadmin) {
    await api("select_tenant", { id: state.tenants[0].id });
    state = await api("session");
  }
  renderShell();
  await go(restoreRoute0215());
  window.SENUBIA_PWA?.offer();
  mountParityTools();
  const resetToken=new URLSearchParams(location.search).get("reset");if(resetToken)passwordReset(resetToken);
  const p = new URLSearchParams(location.search);
  if (p.get("payment") && state.tenant_id) {
    const order = p.get("order_id");
    const mp = p.get("payment_id") || p.get("collection_id");
    if (order || mp) {
      try {
        await api("verify_payment", {
          id: Number(p.get("payment")),
          mp_order_id: order || "",
          mp_payment_id: mp || "",
        });
        toast("Estado de pago consultado en Mercado Pago.");
      } catch (e) {
        toast(e.message, true);
      }
    }
    await go("payments");
    history.replaceState({}, "", location.pathname);
  }
}
function login() {
  document.body.classList.toggle(
    "dark",
    localStorage.getItem("senubia-theme") === "dark",
  );
  $("#root").innerHTML =
    `<section class="login"><div class="login-side"><img src="./icon.svg" alt="SENUBIA"><h1>Tu comunidad educativa,<br>en un solo lugar.</h1><p>SENUBIA · Sistema Educativo en la Nube con IA.<br>Gestión académica, Aula Virtual, administración y personal.</p></div><div class="login-form"><form id="loginForm" class="login-card"><h2>${esc(portalInfo?.name || "Bienvenido a SENUBIA")}</h2><p>Ingresá con la cuenta que te asignó tu institución.</p>${field("email", "Correo electrónico", "", "email", true)}${field("password", "Contraseña", "", "password", true)}<button class="primary full">Ingresar</button><p id="loginError" class="form-error" role="alert"></p><p class="legal">Acceso privado. No compartas tu cuenta. Si olvidaste la contraseña, solicitá el restablecimiento al administrador institucional.</p>${button("Cambiar tema", "theme", "", "link", "moon")}</form><footer class="footer">SENUBIA Una innovación de <a href="https://electronicagambino.com/" target="_blank" rel="noopener noreferrer">Electrónica Gambino</a></footer></div></section>`;
  $("#loginForm").onsubmit = async (ev) => {
    ev.preventDefault();
    const btn = ev.target.querySelector("button");
    btn.disabled = true;
    try {
      const data = Object.fromEntries(new FormData(ev.target));
      await api("login", { ...data, portal: PORTAL_SLUG });
      await boot();
    } catch (e) {
      $("#loginError").textContent = e.message;
    } finally {
      btn.disabled = false;
    }
  };
}
function renderShell() {
  document.body.classList.toggle(
    "dark",
    localStorage.getItem("senubia-theme") === "dark",
  );
  let nav = button("Inicio", "go", "home", "nav", "home");
  if (state.user.superadmin)
    nav +=
      `<div class="nav-group">SaaS · SuperAdmin</div>` +
      [
        ["institutions", "Instituciones"],
        ["plans", "Planes y suscripciones"],
        ["platformpayments", "Cobros de suscripciones"],
        ["platformconfig", "Cobros de SENUBIA"],
      ]
        .map((x) => button(x[1], "go", x[0], "nav", "shield"))
        .join("");
  if (state.tenant_id)
    for (const [name, items] of groups) {
      const filtered = items.filter((x) => visible(x[0]));
      if (filtered.length)
        nav +=
          `<div class="nav-group">${esc(name)}</div>` +
          filtered
            .map((x) =>
              button(
                x[1],
                "go",
                x[0],
                "nav",
                ["users", "payments", "payslip"].includes(x[0])
                  ? "users"
                  : "records",
              ),
            )
            .join("");
    }
  $("#root").innerHTML =
    `<header class="top"><div class="brand">${button("", "menu", "", "iconbtn", "menu")}<img src="./icon.svg" alt="SENUBIA"><div><strong>SENUBIA</strong><small>Sistema Educativo en la Nube con IA</small></div></div><span class="spacer"></span>${state.tenants.length ? `<select id="tenantSelect" class="tenant-select" aria-label="Institución">${state.tenants.map((t) => `<option value="${t.id}" ${Number(t.id) === Number(state.tenant_id) ? "selected" : ""}>${esc(t.name)}</option>`).join("")}</select>` : ""}<span class="badge" title="${esc(roleNames())}">${state.user.superadmin ? "SuperAdmin" : esc(state.role_names[state.roles[0]] || "Usuario")}</span><div class="tools"><span class="fullscreen">${button("", "fullscreen", "", "iconbtn", "expand")}</span>${button("", "theme", "", "iconbtn", "moon")}${button("", "go", "notice", "iconbtn", "bell")}${button(state.user.name.substring(0, 1).toUpperCase(), "go", "profile", "avatar")}${button("", "logout", "", "iconbtn", "logout")}</div></header><div class="shell senubia-layout ${localStorage.getItem("senubia-sidebar") === "compact" ? "sidebar-compact" : ""}"><aside id="sitraSidebar">${nav}<div class="aside-bottom"><div class="status"><span class="dot ${navigator.onLine ? "on" : ""}"></span>${navigator.onLine ? "Conectado" : "Sin conexión"}</div><p class="aside-version">SENUBIA 0.1.2 · Piloto</p>${button("Instalar aplicación", "install", "", "nav", "download")}${button("Contraer / Expandir", "collapse", "", "nav", "left")}</div></aside><main><div id="content"></div><footer class="footer">SENUBIA Una innovación de <a href="https://electronicagambino.com/" target="_blank" rel="noopener noreferrer">Electrónica Gambino</a></footer></main></div><nav class="mobile-dock" aria-label="Navegación móvil">${[
      ["home", "Inicio", "home"],
      ["lesson", "Aula", "records"],
      ["notice", "Avisos", "bell"],
      ["profile", "Perfil", "user"],
      ["menu", "Menú", "menu"],
    ]
      .map((x) =>
        button(x[1], x[0] === "menu" ? "menu" : "go", x[0], "dock-link", x[2]),
      )
      .join("")}</nav>`;
  $("#tenantSelect")?.addEventListener("change", async (ev) => {
    try {
      const t = state.tenants.find(
        (t) => Number(t.id) === Number(ev.target.value),
      );
      location.assign(institutionUrl(t.slug));
    } catch (e) {
      toast(e.message, true);
    }
  });
}
async function go(k) {
  if (k !== "menu" && !visible(k) && !state.user.superadmin)
    throw Error("Módulo no disponible para tu perfil.");
  if (
    !state.tenant_id &&
    ![
      "home",
      "statistics",
      "audit",
      "notice",
      "shield",
      "users",
      "institutions",
      "plans",
      "platformpayments",
      "platformconfig",
      "settings",
      "integrations",
      "profile",
    ].includes(k)
  ) {
    if (state.user.superadmin) k = "institutions";
    else throw Error("Tu cuenta necesita una institución asignada.");
  }
  route = k;
  navWrite0215(k);
  page = 1;
  query = "";
  $("#sitraSidebar")?.classList.remove("open");
  document
    .querySelectorAll('[data-cmd="go"]')
    .forEach((b) => b.classList.toggle("active", b.dataset.arg === k));
  $("#content").innerHTML = '<section class="panel">Cargando…</section>';
  try {
    if (state.modules[k] && k!=="notice") await resourcePage(k);
    else
      await (
        {
          home: dashboard,
          plans: planPage,
          institutions: institutionPage,
          payments: paymentsPage,
          platformpayments: () => paymentsPage(true),
          billing: billingPage,
          paymentconfig: () => paymentConfig(false),
          platformconfig: () => paymentConfig(true),
          users: usersPage,
          audit: auditPage,
          migration: migrationPage,
          settings:systemPage,integrations:integrationsPage,shield:rolesPage,chat:chatPage,statistics:statisticsPage,notice:notificationsPage,
          profile: profilePage,
        }[k] || dashboard
      )();
  } catch (e) {
    $("#content").innerHTML =
      `<section class="panel"><h2>No se pudo cargar</h2><p>${esc(e.message)}</p>${button("Reintentar", "go", k)}</section>`;
  }
}
function heading(title, subtitle = "", actions = "") {
  return `<div class="heading"><div><h1>${esc(title)}</h1><p>${esc(subtitle)}</p></div><div class="actions">${actions}</div></div>`;
}
async function dashboard() {
  const d = await api("dashboard");
  $("#content").innerHTML =
    heading("Panel institucional", tenant()?.name) +
    (!d.writable
      ? '<div class="notice">La suscripción está pendiente o vencida. Administración puede renovarla en Mi suscripción. Los datos se conservan disponibles para consulta.</div>'
      : "") +
    `<div class="cards">${[
      [d.students_active ?? d.counts.student, "Alumnos activos visibles"],
      [d.counts.course, "Cursos / Materias"],
      [d.counts.task, "Tareas y evaluaciones"],
      [d.counts.payslip, "Recibos disponibles"],
    ]
      .map(
        (x) =>
          `<section class="card"><span class="symbol">${icon("records")}</span><strong class="value">${x[0]}</strong><label>${x[1]}</label></section>`,
      )
      .join(
        "",
      )}</div><div class="grid2"><section class="panel"><h2>Tu espacio de trabajo</h2><p>Accedé a los módulos habilitados desde el menú. Cada institución utiliza sus propios usuarios y medios de cobro.</p><p>${esc(roleNames())}</p>${button("Mi perfil", "go", "profile")}${visible("lesson") ? button("Aula Virtual", "go", "lesson") : ""}</section><section class="panel"><h2>Suscripción y capacidad</h2>${d.subscription ? `<p><strong>${esc(d.subscription.name)}</strong></p><p>${d.students_active ?? "—"} / ${d.subscription.max_students ?? "Sin límite"} alumnos activos</p><p>Vigente hasta ${esc(d.subscription.ends_on)} · ${esc(d.subscription.status)}</p>${d.subscription.max_students ? `<progress value="${d.students_active || 0}" max="${d.subscription.max_students}"></progress>` : ""}` : "<p>Sin suscripción asignada o sin permiso para consultar sus detalles.</p>"}${has("admin", "accountant") ? button("Administrar suscripción", "go", "billing") : ""}</section></div><section class="panel"><h2>Asistente con IA</h2><p class="page-note">Abrí Calculín para acceder a la ayuda contextual y al recorrido guiado. La IA externa requiere habilitación y credenciales configuradas por el SuperAdmin.</p></section>`;
}
async function loadReferences(kind) {
  reference = {};
  const refs = new Set();
  for (const spec of Object.values(state.modules[kind].fields)) {
    const t = spec.split("|")[1];
    if (state.modules[t] || t === "user") refs.add(t);
  }
  await Promise.all(
    [...refs].map(async (t) => {
      reference[t] =
        t === "user"
          ? await api("users")
          : await api("list", null, { kind: t });
    }),
  );
}
function labelOf(kind, id) {
  const r = (reference[kind] || []).find((x) => String(x.id) === String(id));
  if (!r) return id ? `#${id}` : "—";
  return r.name || r.data.name || r.data.title || r.data.concept || `#${id}`;
}
function cellValue(key, value, spec) {
  const type = spec?.split("|")[1];
  if (type === "bool") return value ? "Sí" : "No";
  if (type === "money") return money(value);
  if (type === "file") return linkFile(value);
  if (type === "url") {
    // Legacy imported URLs may predate the server-side HTTPS validation.
    try {
      const url = new URL(String(value ?? ""));
      if (url.protocol !== "https:") return "—";
      return `<a href="${esc(url.href)}" target="_blank" rel="noopener noreferrer">Abrir enlace</a>`;
    } catch { return "—"; }
  }
  if (reference[type]) return esc(labelOf(type, value));
  return esc(value || "—");
}
async function resourcePage(kind) {
  await loadReferences(kind);
  rows = await api("list", null, { kind });
  const m = state.modules[kind];
  let extra = "";
  if (kind === "punch" && has("admin", "hr"))
    extra = button(
      "Importar marcaciones",
      "attendanceImport",
      "",
      "primary",
      "upload",
    );
  if (kind === "payslip")
    extra +=
      '<p class="page-note">Los empleados ven únicamente sus recibos publicados. La conformidad queda registrada como constancia interna. Las liquidaciones se cargan desde PDF; los cálculos salariales deben validarse con el responsable contable.</p>';
  if (kind === "clock")
    extra +=
      '<p class="page-note">Plantillas de importación CSV o TXT delimitado. La conexión automática por API o conector local y la importación XLSX no están incluidas en esta entrega.</p>';
  if (kind === "task")
    extra +=
      '<p class="page-note">Tareas y evaluaciones con entrega y corrección manual. Los cuestionarios autocorregidos se incorporarán en otra versión.</p>';
  $("#content").innerHTML =
    heading(
      m.title,
      "Datos de " + tenant().name,
      canWrite(kind)
        ? button("Agregar", "editResource", "new", "primary", "plus")
        : "",
    ) +
    extra +
    `<section class="panel tablepanel"><div class="tabletools"><input id="search" type="search" placeholder="Buscar en todos los registros" aria-label="Buscar">${button("Exportar CSV", "export", "", "secondary", "download")}</div><div id="resourceTable"></div></section>`;
  $("#search").addEventListener("input", (ev) => {
    query = ev.target.value.toLocaleLowerCase();
    page = 1;
    renderResourceTable();
  });
  renderResourceTable();
}
function filteredRows() {
  return rows.filter(
    (r) =>
      !query ||
      JSON.stringify(r.data || r)
        .toLocaleLowerCase()
        .includes(query),
  );
}
function renderResourceTable() {
  const m = state.modules[route],
    keys = Object.keys(m.fields)
      .filter(
        (k) => !["body", "notes", "answer", "feedback", "question"].includes(k),
      )
      .slice(0, 6),
    filtered = filteredRows(),
    start = (page - 1) * perPage;
  $("#resourceTable").innerHTML =
    `<div class="tablewrap"><table><thead><tr><th>ID</th>${keys.map((k) => `<th>${esc(m.fields[k].split("|")[0])}</th>`).join("")}${route === "payslip" ? "<th>Respuesta</th>" : ""}<th>Acciones</th></tr></thead><tbody>${
      filtered
        .slice(start, start + perPage)
        .map(
          (r) =>
            `<tr><td>${r.id}</td>${keys.map((k) => `<td>${cellValue(k, r.data[k], m.fields[k])}</td>`).join("")}${route === "payslip" ? `<td><span class="tag">${esc(r.data.response || "Pendiente de respuesta")}</span> v${r.data.version || 1}</td>` : ""}<td>${button("Ver", "viewResource", r.id, "link", "info")}${canWrite(route) && !(route === "payslip" && r.data.published) ? button("Editar", "editResource", r.id, "link", "edit") : ""}${route === "fee" ? button("Pagar", "payFee", r.id, "link") : ""}${route === "notice" ? button("Marcar leído", "readNotice", r.id, "link") : ""}</td></tr>`,
        )
        .join("") ||
      '<tr><td colspan="10" class="empty">No hay registros para mostrar.</td></tr>'
    }</tbody></table></div><div class="pager"><span>${filtered.length} registros · Página ${page} de ${Math.max(1, Math.ceil(filtered.length / perPage))}</span><div class="actions">${button("Anterior", "page", -1)}${button("Siguiente", "page", 1)}<select id="pageSize" aria-label="Registros por página">${[10, 25, 50, 100, 250].map((n) => `<option ${perPage === n ? "selected" : ""}>${n}</option>`).join("")}</select></div></div>`;
  $("#pageSize").onchange = (ev) => {
    perPage = Number(ev.target.value);
    page = 1;
    renderResourceTable();
  };
}
async function editResource(id, replacement = false) {
  const r = id === "new" ? null : rows.find((r) => String(r.id) === String(id));
  const m = state.modules[route];
  let html = '<form id="editForm" class="senubia-form">';
  for (const [key, spec] of Object.entries(m.fields)) {
    const p = spec.split("|"),
      type = p[1] || "textline",
      value = r?.data[key] ?? "",
      required = p.includes("required");
    if (type === "bool") html += check(key, p[0], value);
    else if (type === "file")
      html += `<label class="field">${esc(p[0])}${linkFile(value, "Archivo actual")}<input type="file" name="upload_${key}" accept="${route === "payslip" ? ".pdf" : ".pdf,.png,.jpg,.jpeg,.webp,.txt"}"><input type="hidden" name="${key}" value="${esc(value)}"></label>`;
    else if (reference[type])
      html += select(
        key,
        p[0],
        [
          ["", "Seleccionar…"],
          ...reference[type].map((x) => [
            x.id,
            x.name ||
              x.data.name ||
              x.data.title ||
              x.data.concept ||
              `#${x.id}`,
          ]),
        ],
        value,
      );
    else if (type.startsWith("select:"))
      html += select(
        key,
        p[0],
        type
          .substring(7)
          .split(",")
          .map((x) => [x, x]),
        value || type.substring(7).split(",")[0],
      );
    else if (type === "text")
      html += `<label class="field wide">${esc(p[0])}<textarea name="${key}" ${required ? "required" : ""}>${esc(value)}</textarea></label>`;
    else
      html += field(
        key,
        p[0],
        value,
        ["date", "datetime-local", "time", "url"].includes(type)
          ? type
          : type === "money"
            ? "number"
            : "text",
        required,
      );
  }
  html += "</form>";
  showModal(
    (replacement ? "Nueva versión de " : r ? "Editar: " : "Agregar: ") +
      m.title,
    html,
    async () => {
      const data = formValues();
      for (const [k, spec] of Object.entries(m.fields)) {
        if (spec.split("|")[1] === "file") {
          const f = $(`[name="upload_${k}"]`).files[0];
          if (f)
            data[k] = await upload(
              f,
              route === "payslip"
                ? "payslip"
                : route === "submission"
                  ? "submission"
                  : "material",
            );
        }
      }
      if (replacement) await api("payslip_replace", { id: r.id, data });
      else await api("save", { kind: route, id: r?.id, rev: r?.rev, data });
      toast("Cambios guardados en el servidor.");
      await go(route);
    },
  );
}
function viewResource(id) {
  const r = rows.find((r) => String(r.id) === String(id));
  if (!r) return;
  const m = state.modules[route];
  let html = Object.entries(m.fields)
    .map(
      ([k, s]) =>
        `<p><strong>${esc(s.split("|")[0])}</strong><br><span class="record-body">${cellValue(k, r.data[k], s)}</span></p>`,
    )
    .join("");
  if (route === "payslip") {
    html += `<p><strong>Neto: ${money(Number(r.data.gross) - Number(r.data.deductions))}</strong></p><p>Versión ${r.data.version || 1} · ${esc(r.data.response || "Pendiente de respuesta")}</p>`;
    if (r.data.published && Number(r.data.user_id) === Number(state.user.id))
      html +=
        button("Aceptar recibo", "receiptAccept", r.id, "primary", "check") +
        button("Solicitar revisión", "receiptReview", r.id);
    if (has("admin", "hr", "accountant"))
      html +=
        button("Responder revisión", "receiptAnswer", r.id) +
        button("Reemplazar recibo", "receiptReplace", r.id);
    html +=
      "<h3>Historial de respuestas</h3>" +
      (r.data.history || [])
        .map(
          (h) =>
            `<div class="receipt-history"><strong>${esc(h.response)}</strong><p>${esc(h.name)} · ${esc(h.at)}</p><p class="record-body">${esc(h.reason)}</p>${linkFile(h.file_id)}</div>`,
        )
        .join("") +
      '<p class="page-note">La aceptación es una constancia interna; no constituye firma digital ni impide solicitar una revisión posterior.</p>';
  }
  if (route === "task" && has("student"))
    html += button("Ir a mis entregas", "go", "submission", "primary");
  if (
    route === "notice" &&
    r.data.read_by &&
    has("admin", "director", "secretary")
  )
    html +=
      "<h3>Constancias de lectura</h3>" +
      Object.entries(r.data.read_by)
        .map(([u, t]) => `<p>${esc(u)} · ${esc(t)}</p>`)
        .join("");
  showModal(m.title + " #" + r.id, html);
}
async function receiptResponse(id, type) {
  const action =
    type === "accept"
      ? "Aceptado"
      : type === "review"
        ? "Revisión solicitada"
        : "";
  showModal(
    type === "accept"
      ? "Aceptar recibo"
      : type === "review"
        ? "Solicitar revisión"
        : "Responder revisión",
    `<form id="editForm">${
      action
        ? ""
        : select("response", "Estado", [
            ["En revisión", "En revisión"],
            ["Resuelto", "Resuelto"],
          ])
    }<label class="field">Observación<textarea name="reason" ${type === "accept" ? "" : "required"}></textarea></label><label class="field">Documentación de respaldo<input type="file" id="reviewFile" accept=".pdf,.png,.jpg,.webp,.txt"></label><p>Quedará registrada tu identidad, fecha y hora.</p></form>`,
    async () => {
      const b = formValues(),
        file = $("#reviewFile").files[0];
      await api("payslip_response", {
        id: Number(id),
        response: action || b.response,
        reason: b.reason,
        file_id: file ? await upload(file, "review") : null,
      });
      toast("Respuesta registrada.");
      await go("payslip");
    },
    "Confirmar",
  );
}
let subscriptionOverviewRows=[];
const billingCycles = [[1,"Mensual"],[3,"Trimestral"],[6,"Semestral"],[12,"Anual"]];
const subscriptionLabels={pending:"Pendiente",active:"Activa",expired:"Vencida",suspended:"Suspendida",cancelled:"Cancelada",authorized:"Autorizada",paused:"Suspendida",creating:"En preparación",approved:"Pago aprobado",rejected:"Pago rechazado",paid:"Pago aprobado",refunded:"Reembolsado",charged_back:"Contracargo",recycling:"Reintento de cobro",scheduled:"Programado",processed:"Procesado",review:"En revisión",in_process:"Procesando"};
function billLabel(s){return subscriptionLabels[s]||s||"—"}
function billAmount(v,c){return money(v,c||"ARS")+" "+esc(c||"ARS")}
function subscriptionActions(r,platform){
  if(!r.contract_id)return "";
  const arg=r.contract_id+":";
  let a=button("Consultar","manageSubscription",arg+"sync","link","refresh");
  if(r.contract_status==="authorized")a+=button("Pausar","manageSubscription",arg+"pause","link");
  if(r.contract_status==="paused")a+=button("Reactivar","manageSubscription",arg+"resume","link");
  if(r.contract_status!=="cancelled")a+=button("Cancelar","manageSubscription",arg+"cancel","link");
  return a;
}
function subscriptionTableRows(list,platform){
  return list.map(r=>'<tr><td>'+esc(r.tenant_name)+'</td><td>'+esc(r.contract_plan||r.plan_name||"Sin plan")+'</td><td>'+esc(billingCycles.find(x=>x[0]===Number(r.months))?.[1]||"Manual")+'</td><td>'+esc(r.amount!=null?billAmount(r.amount,r.currency):"—")+'</td><td><span class="tag '+(r.display_status==="active"?"done":"")+'">'+esc(billLabel(r.display_status))+'</span><br><small>'+esc(billLabel(r.contract_status))+' · '+esc(billLabel(r.payment_status))+'</small></td><td>'+esc(r.last_paid_at||"—")+'</td><td>'+esc(r.next_debit_at||r.ends_on||"—")+'</td><td>'+subscriptionActions(r,platform)+button("Historial","subscriptionHistory",r.tenant_id,"link","records")+'</td></tr>').join("")||'<tr><td colspan="8">Sin instituciones para estos filtros.</td></tr>';
}
function filteredSubscriptions(){
  const q=($("#subscriptionSearch")?.value||"").toLocaleLowerCase(),f=$("#subscriptionStatus")?.value||"";
  return subscriptionOverviewRows.filter(r=>(!f||r.display_status===f)&&[r.tenant_name,r.plan_name,r.contract_plan,billLabel(r.display_status)].join(" ").toLocaleLowerCase().includes(q));
}
function billingExport(rows,name){
 const cols=["tenant_name","contract_plan","plan_name","months","amount","currency","display_status","contract_status","payment_status","last_paid_at","next_debit_at","ends_on","method","created_at","paid_at","invoice_id","debit_date","coverage_end"];
 const cell=v=>{let x=String(v??"");if(/^[=+@\-]/.test(x))x="'"+x;return '"'+x.replace(/"/g,'""')+'"'};
 const csv=cols.map(cell).join(",")+"\r\n"+rows.map(r=>cols.map(k=>cell(r[k])).join(",")).join("\r\n");
 const url=URL.createObjectURL(new Blob(["\ufeff"+csv],{type:"text/csv;charset=utf-8"}));const a=document.createElement("a");a.href=url;a.download=name;a.click();URL.revokeObjectURL(url);
}
async function planPage() {
  [rows,subscriptionOverviewRows]=await Promise.all([api("plans"),api("subscription_overview",null,{scope:"platform"})]);
  const cards=rows.map(p=>'<section class="card"><h2>'+esc(p.name)+'</h2><p>'+esc(p.max_students?"Hasta "+p.max_students+" alumnos":"Cupo sin límite · configurable")+'</p><p class="tag '+(Number(p.enabled)?"done":"")+'">'+(Number(p.enabled)?"Publicado":"Sin publicar")+'</p>'+billingCycles.map(([m,label])=>{const c=(p.cycles||[]).find(x=>Number(x.months)===m);return '<div class="permission-line"><span><strong>'+label+'</strong><br>'+ (c?esc(billAmount(c.final_price,c.currency))+(Number(c.discount)>0?' · '+esc(c.discount)+'% OFF':'')+' · '+(Number(c.enabled)?'Activo':'Inactivo'):'Sin precio configurado')+'</span><span>'+button("Configurar","editBillingCycle",p.id+":"+m,"link","edit")+(c&&Number(c.enabled)&&Number(p.enabled)&&c.currency==="ARS"?button("Sincronizar MP","syncMPPlan",p.id+":"+m,"link","refresh"):"")+'</span></div>'}).join("")+'<p>'+button("Editar plan","editPlan",p.id)+'</p></section>').join("");
  $("#content").innerHTML=heading("Planes y suscripciones","Cupos de alumnos. Configurá cada ciclo, moneda y descuento sin modificar contratos ya autorizados.",button("Crear plan","editPlan","new","primary","plus"))+'<div class="cards plans">'+cards+'</div><section class="panel tablepanel"><h2>Instituciones suscriptas</h2><p>Los débitos automáticos solo se autorizan en el checkout oficial de Mercado Pago. También podés asignar períodos manuales o revisar transferencias.</p><div class="sitra-actions"><label class="field">Buscar institución<input id="subscriptionSearch" type="search" placeholder="Nombre o plan"></label>'+select("subscription_status","Estado",[["","Todos"],["active","Activa"],["pending","Pendiente"],["expired","Vencida"],["suspended","Suspendida"],["cancelled","Cancelada"]],"")+'<button class="secondary" id="exportSubscriptions">'+icon("download")+' Exportar CSV</button></div><div class="tablewrap"><table><thead><tr><th>Institución</th><th>Plan</th><th>Ciclo</th><th>Importe</th><th>Estado / pago</th><th>Último pago</th><th>Próximo débito / vencimiento</th><th>Acciones</th></tr></thead><tbody id="subscriptionRows">'+subscriptionTableRows(subscriptionOverviewRows,true)+'</tbody></table></div></section>';
  const status=$('select[name="subscription_status"]');status.id="subscriptionStatus";
  const update=()=>$("#subscriptionRows").innerHTML=subscriptionTableRows(filteredSubscriptions(),true);
  $("#subscriptionSearch").oninput=update;status.onchange=update;
  $("#exportSubscriptions").onclick=()=>billingExport(filteredSubscriptions(),"SENUBIA-suscripciones.csv");
}
function editPlan(id) {
  const p=rows.find(x=>String(x.id)===String(id))||{};
  showModal("Plan de suscripción",'<form id="editForm">'+field("name","Nombre",p.name||"","text",true)+field("max_students","Máximo de alumnos activos (vacío = sin límite)",p.max_students??"","number")+field("price","Precio base del ciclo predeterminado",p.price||0,"number",true)+select("months","Ciclo predeterminado",billingCycles,p.months||1)+check("enabled","Publicar plan para contratación",Number(p.enabled)===1)+'</form>',async()=>{await api("plans",{...formValues(),id:p.id});toast("Plan guardado.");await go("plans")});
}
function editBillingCycle(arg){
 const [id,m]=arg.split(":").map(Number),p=rows.find(x=>Number(x.id)===id),c=p?.cycles?.find(x=>Number(x.months)===m)||{};
 showModal("Configurar "+(billingCycles.find(x=>x[0]===m)?.[1]||"ciclo"),'<form id="editForm">'+field("price","Precio por período",c.price??"","number",true)+select("currency","Moneda",["ARS","USD","EUR","BRL","CLP","COP","MXN","UYU","PEN"].map(v=>[v,v]),c.currency||"ARS")+field("discount","Descuento (%)",c.discount||0,"number",true)+check("enabled","Ofrecer este ciclo",Number(c.enabled)===1)+'<p>Los importes no cambian contratos existentes. Checkout recurrente de Mercado Pago Argentina en ARS; otras monedas por transferencia según la cuenta receptora.</p></form>',async()=>{const r=await api("billing_cycle",{plan_id:id,months:m,...formValues()});toast("Ciclo guardado. Precio final: "+r.final_price);await go("plans")});
}
function syncMPPlan(arg){
 const [plan_id,months]=arg.split(":").map(Number);
 showModal("Sincronizar plan con Mercado Pago",'<form id="editForm">'+select("environment","Entorno",[["production","Producción"],["test","Prueba"]],"production")+check("confirmed","Confirmo la creación o actualización del plan remoto")+'<p>Esta operación sincroniza la plantilla recurrente; no crea suscripciones de clientes ni realiza cobros. Cada institución debe autorizar su propio contrato.</p></form>',async()=>{const b=formValues();if(!b.confirmed)throw Error("Confirmá la operación.");await api("mp_plan_sync",{plan_id,months,...b});toast("Plan sincronizado.");await go("plans")});
}
async function subscriptionHistory(id){
 const platform=route==="plans",data=await api("subscription_history",null,{tenant_id:id,scope:platform?"platform":"tenant"});
 const p=data.payments.map(x=>'<tr><td>'+esc(x.created_at)+'</td><td>'+esc(billAmount(x.amount,x.currency))+'</td><td>'+esc(billLabel(x.status))+'</td><td>'+esc(x.method||"—")+'</td><td>'+esc(x.paid_at||"—")+'</td></tr>').join("")||'<tr><td colspan="5">Sin pagos.</td></tr>';
 const c=data.charges.map(x=>'<tr><td>'+esc(x.debit_date||"—")+'</td><td>'+esc(billAmount(x.amount,x.currency))+'</td><td>'+esc(billLabel(x.invoice_status))+'</td><td>'+esc(billLabel(x.payment_status))+'</td><td>'+esc(x.environment)+'</td><td>'+esc(x.coverage_end||"—")+'</td></tr>').join("")||'<tr><td colspan="6">Sin facturas recurrentes.</td></tr>';
 showModal("Historial de suscripción",'<button type="button" class="secondary" id="billingHistoryCSV">'+icon("download")+' Exportar CSV</button><h3>Pagos y transferencias</h3><div class="tablewrap"><table><thead><tr><th>Fecha</th><th>Importe</th><th>Estado</th><th>Método</th><th>Acreditado</th></tr></thead><tbody>'+p+'</tbody></table></div><h3>Facturas recurrentes Mercado Pago</h3><div class="tablewrap"><table><thead><tr><th>Débito</th><th>Importe</th><th>Factura</th><th>Pago</th><th>Entorno</th><th>Período hasta</th></tr></thead><tbody>'+c+'</tbody></table></div>');
 $("#billingHistoryCSV").onclick=()=>billingExport([...data.payments,...data.charges],"SENUBIA-historial-"+id+".csv");
}
function manageSubscription(arg){
 const [id,operation]=arg.split(":");const platform=route==="plans";const label={sync:"Consultar",pause:"Pausar",resume:"Reactivar",cancel:"Cancelar"}[operation]||"Gestionar";
 showModal(label+" suscripción",'<p>'+(operation==="sync"?"Se consultará el contrato y sus facturas. No se inicia ningún cobro.":"La operación modifica los próximos débitos del contrato en Mercado Pago. No acredita pagos ni elimina el historial.")+'</p><form id="editForm">'+(operation==="sync"?"":check("confirmed","Confirmo "+label.toLocaleLowerCase()+" los próximos débitos"))+'</form>',async()=>{const b=formValues();if(operation!=="sync"&&!b.confirmed)throw Error("Confirmá el cambio.");const r=await api("mp_subscription_action",{id:Number(id),operation,confirmed:true},{scope:platform?"platform":"tenant"});toast("Mercado Pago: "+billLabel(r.status)+(r.payment_status?" · "+billLabel(r.payment_status):""));await go(route)},"Confirmar");
}

async function institutionPage() {
  rows = await api("tenants");
  $("#content").innerHTML =
    heading(
      "Instituciones",
      "Cada institución conserva sus usuarios, archivos, cobros y datos separados.",
      button("Importar padrón CUE", "cueImport", "", "primary", "plus")+button("Crear / abrir DEMO", "createDemo", "", "secondary", "plus"),
    ) +
    `<section class="panel tablepanel"><div class="tablewrap"><table><thead><tr><th>Institución</th><th>Código</th><th>Plan</th><th>Hasta</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>${rows.map((t) => `<tr><td>${esc(t.name)}<br><small>CUE: ${esc(t.cue||"Sin vincular")}</small></td><td><a href="${esc(institutionUrl(t.slug))}" target="_blank" rel="noopener">${esc(new URL(institutionUrl(t.slug)).host)}</a><br><small>${esc(t.slug)}</small></td><td>${esc(t.plan_name || "Sin asignar")}</td><td>${esc(t.ends_on || "—")}</td><td>${Number(t.active) ? esc(t.status || "Pendiente") : "Deshabilitada"}</td><td>${button("Editar", "editTenant", t.id, "link")}${button("Suscripción", "assignPlan", t.id, "link")}${Number(t.active) ? button("Administrar", "switchTenant", t.id, "link") : ""}</td></tr>`).join("") || '<tr><td colspan="6" class="empty">Creá la primera institución para comenzar.</td></tr>'}</tbody></table></div></section>`;
}
function editTenant(id) {
  const t = rows.find((x) => String(x.id) === String(id)) || {};
  showModal(
    "Institución",
    `<form id="editForm">${field("name", "Nombre", t.name || "", "text", true)}${field("slug", "Código único (letras minúsculas, números y guiones)", t.slug || "", "text", true)}${t.cue?`<p>CUE: ${esc(t.cue)} · ${esc(t.contact)}</p><p>${esc(t.evidence)}</p>${check("verified","Confirmo que verifiqué la representación institucional")}`:""}${check("active", "Habilitada", !t.id || Number(t.active) === 1)}</form>`,
    async () => {
      await api("tenants", { ...formValues(), id: t.id });
      state = await api("session");
      renderShell();
      await go("institutions");
      toast("Institución guardada.");
    },
  );
}
async function assignPlan(id) {
  const t = rows.find((x) => String(x.id) === String(id)),
    plans = await api("plans");
  const today = new Date().toLocaleDateString("sv-SE", {
    timeZone: "America/Argentina/Tucuman",
  });
  showModal(
    "Suscripción · " + t.name,
    `<form id="editForm">${select(
      "plan_id",
      "Plan",
      plans.map((p) => [
        p.id,
        p.name + " · " + (p.max_students || "Sin límite"),
      ]),
      t.plan_id,
    )}${field("starts_on", "Desde", t.starts_on || today, "date", true)}${field("ends_on", "Hasta", t.ends_on || today, "date", true)}${select(
      "status",
      "Estado",
      [
        ["active", "Activa"],
        ["suspended", "Suspendida"],
      ],
      t.status || "active",
    )}<p>Asignación manual del SuperAdmin. No registra un cobro ni emite un comprobante fiscal.</p></form>`,
    async () => {
      await api("assign_subscription", {
        ...formValues(),
        tenant_id: Number(id),
      });
      toast("Suscripción actualizada.");
      await go("institutions");
    },
  );
}
async function billingPage(){
  const [plans,d,summary]=await Promise.all([api("plans"),api("dashboard"),has("admin","accountant")?api("subscription_overview",null,{scope:"tenant"}):Promise.resolve([])]);
  const sub=summary[0];
  $("#content").innerHTML=heading("Mi suscripción","Renová por transferencia o autorizá el débito recurrente en el checkout oficial de Mercado Pago.")+
   '<section class="panel"><h2>'+esc(d.subscription?.name||"Sin plan asignado")+'</h2><p>'+esc(d.students_active??"—")+' alumnos activos · Vigencia hasta '+esc(d.subscription?.ends_on||"—")+'</p>'+
   (sub?'<p>Estado: <strong>'+esc(billLabel(sub.display_status))+'</strong> · '+esc(billLabel(sub.payment_status))+'</p><p>Último pago: '+esc(sub.last_paid_at||"—")+' · Próximo débito: '+esc(sub.next_debit_at||"—")+'</p>'+subscriptionActions(sub,false)+button("Historial","subscriptionHistory",sub.tenant_id,"secondary"):"")+'</section><div class="cards plans">'+
   (plans.map(p=>'<section class="card"><h2>'+esc(p.name)+'</h2><p>'+esc(p.max_students?"Hasta "+p.max_students+" alumnos":"Sin límite de alumnos configurado")+'</p>'+((p.cycles||[]).filter(c=>Number(c.enabled)).map(c=>'<div class="permission-line"><span><strong>'+esc(billingCycles.find(x=>x[0]===Number(c.months))?.[1]||c.months+" meses")+'</strong><br>'+esc(billAmount(c.final_price,c.currency))+(Number(c.discount)>0?' · '+esc(c.discount)+'% OFF':'')+'</span>'+(has("admin","accountant")?button("Contratar","buyPlan",p.id+":"+c.months,"primary"):"")+'</div>').join("")||'<p>Sin ciclos publicados.</p>')+'</section>').join("")||'<p>El proveedor todavía no publicó los precios de los planes.</p>')+'</div>';
}
let mpEnvironment="production";
async function recurringConfig(){
  scope="platform";
  const [settings,banks]=await Promise.all([api("payment_settings",null,{scope:"platform",environment:mpEnvironment}),api("banks",null,{scope:"platform"})]);
  rows=banks;
  const bankRows=banks.map(b=>'<tr><td>'+(b.logo_file_id?'<img class="logo-bank" src="./file.php?id='+Number(b.logo_file_id)+'" alt="'+esc(b.bank)+'">':icon("office"))+'</td><td>'+esc(b.bank)+'</td><td>'+esc(b.holder)+'</td><td>'+esc(b.cbu)+'</td><td>'+esc(b.alias)+'</td><td>'+(Number(b.active)?"Activa":"Inactiva")+'</td><td>'+button("Editar","editBank",b.id,"link")+'</td></tr>').join("");
  const credentialFields=[["public_key","Public Key"],["access_token","Access Token"],["application_id","Application ID (opcional)"],["client_id","Client ID OAuth (opcional)"],["client_secret","Client Secret OAuth (opcional)"],["webhook_secret","Secret de Webhooks"]];
  $("#content").innerHTML=heading("Cobros de SENUBIA","Suscripciones recurrentes de Mercado Pago y transferencias bancarias.")+
   '<section class="panel"><h2>Transferencias bancarias</h2>'+button("Agregar cuenta bancaria","editBank","new","primary","plus")+'<div class="tablewrap"><table><thead><tr><th>Logo</th><th>Banco</th><th>Titular</th><th>CBU / CVU</th><th>Alias</th><th>Estado</th><th></th></tr></thead><tbody>'+bankRows+'</tbody></table></div></section>'+
   '<section class="panel"><img class="payment-logo" src="./assets/mercadopago.png" alt="Mercado Pago"><h2>Mercado Pago · Suscripciones</h2>'+select("mp_environment","Entorno",[["production","Producción"],["test","Prueba"]],mpEnvironment)+
   '<form id="mpForm">'+credentialFields.map(([f,label])=>field(f,label+(settings["has_"+f]?" (configurado; vacío conserva)":"") ,"","password")).join("")+check("enabled","Habilitar contratos de este entorno",settings.enabled)+
   '<p>Última validación: '+esc(settings.validated_at||"Sin validar")+'</p><p>Webhook HTTPS (Planes y suscripciones + Pagos):</p><p class="record-body">'+esc(settings.webhook)+'</p><p class="page-note">Usá las credenciales de la aplicación de Suscripciones en su entorno correcto. El Access Token y el secreto se cifran; nunca se devuelven al navegador. La validación consulta /preapproval y /preapproval_plan, sin efectuar cobros. El entorno Prueba solo está disponible para SuperAdmin y no activa instituciones.</p><button class="primary">Guardar y validar</button><p id="mpError" class="form-error" role="alert"></p></form></section>';
  $('select[name="mp_environment"]').onchange=async ev=>{mpEnvironment=ev.target.value;await recurringConfig()};
  for(const input of $("#mpForm").querySelectorAll('input[type="password"]'))input.autocomplete="new-password";
  $("#mpForm").onsubmit=async ev=>{ev.preventDefault();const form=ev.target,submit=form.querySelector("button"),err=form.querySelector("#mpError");const b=Object.fromEntries(new FormData(form));b.enabled=form.elements.enabled.checked;submit.disabled=true;submit.textContent="Validando Suscripciones…";err.textContent="";
   try{await api("payment_settings",b,{scope:"platform",environment:mpEnvironment});for(const input of form.querySelectorAll('input[type="password"]'))input.value="";toast(b.enabled?"Conexión de Suscripciones validada sin cobros.":"Contratos nuevos deshabilitados.");if(form.isConnected)await recurringConfig()}
   catch(e){err.textContent=e.message}finally{submit.disabled=false;submit.textContent="Guardar y validar"}};
}
function checkoutRecurring(arg){
 const [id,environment]=String(arg).split(":");const p=rows.find(x=>String(x.id)===id);
 showModal("Autorizar suscripción recurrente",'<form id="editForm"><p>'+esc(p?billAmount(p.amount,p.currency):"")+' por el ciclo contratado. Mercado Pago solicitará el consentimiento y el medio de pago en su propio checkout.</p>'+
   (environment==="test"?'<p><strong>Entorno de prueba:</strong> no activa la institución ni registra ingresos reales. Usá únicamente las cuentas de prueba de la aplicación.</p>':'<p>El titular podrá gestionar la pausa o cancelación de próximos débitos.</p>')+
   check("recurring_consent","Quiero continuar al checkout y autorizar los débitos recurrentes")+'</form>',async()=>{const b=formValues();if(!b.recurring_consent)throw Error("Confirmá el consentimiento.");const r=await api("checkout",{id:Number(id),environment:environment||"production",recurring_consent:true});location.assign(r.url)},"Continuar a Mercado Pago");
}

async function paymentConfig(platform = false) {
  if(platform)return recurringConfig();
  scope = platform ? "platform" : "tenant";
  const [settings, banks] = await Promise.all([
    api("payment_settings", null, { scope }),
    api("banks", null, { scope }),
  ]);
  rows = banks;
  $("#content").innerHTML =
    heading(
      platform ? "Cobros de SENUBIA" : "Medios de cobro institucionales",
      platform
        ? "Cuentas para cobrar las suscripciones de las instituciones."
        : "Cuentas propias de la institución para cobrar las cuotas de sus alumnos.",
    ) +
    `<section class="panel"><h2>Transferencias bancarias</h2>${button("Agregar cuenta bancaria", "editBank", "new", "primary", "plus")}<div class="tablewrap"><table><thead><tr><th>Logo</th><th>Banco</th><th>Titular</th><th>CBU / CVU</th><th>Alias</th><th>Estado</th><th></th></tr></thead><tbody>${banks.map((b) => `<tr><td>${b.logo_file_id ? `<img class="logo-bank" src="./file.php?id=${b.logo_file_id}" alt="${esc(b.bank)}">` : icon("office")}</td><td>${esc(b.bank)}</td><td>${esc(b.holder)}</td><td>${esc(b.cbu)}</td><td>${esc(b.alias)}</td><td>${Number(b.active) ? "Activa" : "Inactiva"}</td><td>${button("Editar", "editBank", b.id, "link")}</td></tr>`).join("")}</tbody></table></div></section><section class="panel"><img class="payment-logo" src="./assets/mercadopago.png" alt="Mercado Pago"><h2>Mercado Pago</h2><form id="mpForm">${field("token", settings.has_token ? "Access Token (configurado; vacío conserva el actual)" : "Access Token", "", "password")}${field("secret", settings.has_secret ? "Secreto Webhook (configurado; vacío conserva el actual)" : "Secreto Webhook", "", "password")}${check("enabled", "Habilitar Mercado Pago", settings.enabled)}<p>Webhook (evento Order de Mercado Pago):</p><p class="record-body">${esc(settings.webhook)}</p><p class="page-note">Las credenciales se guardan cifradas en el servidor. Integración Checkout Pro · API de Orders. Copiá el Access Token de Producción (no la Public Key) desde la aplicación de Checkout Pro con API de Orders y el secreto de firma desde Webhooks, evento Order. Al habilitar Mercado Pago, SENUBIA verifica el acceso mediante una consulta de solo lectura, sin iniciar cobros.</p><button class="primary">Guardar configuración</button><p id="mpError" class="form-error"></p></form></section>`;
  for (const input of $("#mpForm").querySelectorAll('input[type="password"]')) input.autocomplete = "new-password";
  $("#mpForm").onsubmit = async (ev) => {
    ev.preventDefault();
    const form = ev.target;
    const submit = form.querySelector("button");
    const error = form.querySelector("#mpError");
    const b = Object.fromEntries(new FormData(form));
    b.enabled = form.elements.enabled.checked;
    error.textContent = "";
    submit.disabled = true;
    submit.textContent = b.enabled ? "Validando conexión con Mercado Pago…" : "Guardando…";
    try {
      await api("payment_settings", b, { scope: platform ? "platform" : "tenant" });
      form.elements.token.value = "";
      form.elements.secret.value = "";
      toast(b.enabled ? "Configuración guardada. Acceso a Orders validado." : "Configuración guardada. Cobros deshabilitados.");
      if (form.isConnected) await paymentConfig(platform);
    } catch (e) {
      error.textContent = e.message;
    } finally {
      submit.disabled = false;
      submit.textContent = "Guardar configuración";
    }
  };
}
function editBank(id) {
  const b = rows.find((x) => String(x.id) === String(id)) || {};
  showModal(
    "Cuenta bancaria",
    `<form id="editForm">${field("bank", "Banco / Billetera", b.bank || "", "text", true)}${field("holder", "Titular", b.holder || "", "text", true)}${field("cbu", "CBU / CVU (22 dígitos)", b.cbu || "", "text", true)}${field("alias", "Alias", b.alias || "")}<label class="field">Logo del banco<input type="file" id="bankLogo" accept=".png,.jpg,.jpeg,.webp"></label>${check("active", "Cuenta habilitada", !b.id || Number(b.active) === 1)}</form>`,
    async () => {
      const d = formValues(),
        file = $("#bankLogo").files[0];
      await api(
        "banks",
        {
          ...d,
          id: b.id,
          logo_file_id: file ? await upload(file, "logo") : b.logo_file_id,
        },
        { scope },
      );
      toast("Cuenta guardada.");
      await go(route);
    },
  );
}
async function paymentsPage(platform = false) {
  scope = platform ? "platform" : "tenant";
  rows = await api("payments", null, { scope });
  $("#content").innerHTML =
    heading(
      platform ? "Cobros de suscripciones" : "Pagos y comprobantes",
      platform
        ? "Transferencias sujetas a aprobación del SuperAdmin."
        : "Suscripciones de la institución y cuotas según tus permisos.",
    ) +
    `<section class="panel tablepanel"><div class="tablewrap"><table><thead><tr><th>ID</th><th>Concepto</th><th>Institución</th><th>Importe</th><th>Estado</th><th>Método</th><th>Acciones</th></tr></thead><tbody>${rows.map((p) => `<tr><td>${p.id}</td><td>${p.purpose === "subscription" ? "Suscripción" : "Cuota #" + p.resource_id}</td><td>${esc(p.tenant_name || tenant()?.name || "—")}</td><td>${money(p.amount,p.currency || "ARS")}</td><td><span class="tag ${p.status === "paid" ? "done" : ""}">${esc({ pending: "Pendiente", review: "En revisión", paid: "Pagado", rejected: "Rechazado" }[p.status] || p.status)}</span></td><td>${esc(p.method || "—")}</td><td>${button("Ver / Pagar", "paymentDetail", p.id, "link")}${p.status === "review" && (platform || (Number(p.owner_id) === Number(state.tenant_id) && has("admin", "accountant"))) ? button("Revisar", "reviewPayment", p.id, "link") : ""}</td></tr>`).join("") || '<tr><td colspan="7" class="empty">Sin operaciones de pago.</td></tr>'}</tbody></table></div></section>`;
}
async function createPayment(purpose, id) {
  const [item,months]=String(id).split(":");
  const storageKey="snb-pay:"+state.tenant_id+":"+purpose+":"+id;
  let key=sessionStorage.getItem(storageKey);if(!key){key=crypto.randomUUID();sessionStorage.setItem(storageKey,key)}
  const p = await api("payments", {
    purpose,
    plan_id: purpose === "subscription" ? Number(item) : null,
    ...(purpose==="subscription"&&months?{months:Number(months)}:{}),
    resource_id: purpose === "fee" ? Number(item) : null,
    request_key: key,
  });
  sessionStorage.removeItem(storageKey);
  await go("payments");
  await paymentDetail(p.id);
}
async function paymentDetail(id) {
  const p = rows.find((p) => String(p.id) === String(id));
  if (!p) return;
  if (
    route === "platformpayments" &&
    Number(p.tenant_id) !== Number(state.tenant_id)
  ) {
    showModal(
      "Pago #" + p.id,
      `<p>Institución: ${esc(p.tenant_name)}</p><p>Importe: ${money(p.amount,p.currency || "ARS")}</p><p>Estado: ${esc(p.status)}</p>${linkFile(p.proof_file_id, "Ver comprobante")}<p>${esc(p.review_note || "")}</p>${p.status === "review" ? button("Revisar transferencia", "reviewPayment", p.id, "primary") : ""}`,
    );
    return;
  }
  const o = await api("payment_options", null, { id });
  let html = `<p><strong>${money(p.amount,p.currency || "ARS")}</strong> · ${esc(p.status)}</p><p class="small">Referencia: ${esc(p.reference)}</p>${p.review_note ? `<p>${esc(p.review_note)}</p>` : ""}${linkFile(p.proof_file_id, "Comprobante presentado")}`;
  if (p.status !== "paid") {
    html +=
      "<h3>Transferencia</h3>" +
      o.banks
        .map(
          (b) =>
            `<section class="panel">${b.logo_file_id ? `<img class="logo-bank" src="./file.php?id=${b.logo_file_id}" alt="${esc(b.bank)}">` : ""}<p><strong>${esc(b.bank)}</strong> · ${esc(b.holder)}</p><p>CBU/CVU: ${esc(b.cbu)}<br>Alias: ${esc(b.alias)}</p>${["pending", "rejected"].includes(p.status) && !p.checkout_url ? button("Informar transferencia", "transferProof", p.id + ":" + b.id) : ""}</section>`,
        )
        .join("");
    if (!o.banks.length) html += "<p>No hay cuentas bancarias habilitadas.</p>";
    html += `<h3><img src="./assets/mercadopago.png" class="payment-logo" alt="Mercado Pago"></h3>${o.recurring&&!p.mp_order_id ? ((o.mercadopago&&(!o.contract||o.contract.environment==="production")?button("Autorizar débito automático","checkoutRecurring",p.id+":production","primary"):"")+(o.mp_test&&(!o.contract||o.contract.environment==="test")?button("Checkout de prueba","checkoutRecurring",p.id+":test","secondary"):"")+(o.contract?button("Consultar estado","verifyPayment",p.id):"")+(!o.mercadopago&&!o.mp_test&&!o.contract?"<p>Suscripciones de Mercado Pago aún no configuradas o moneda no admitida.</p>":"")) : (o.mercadopago||p.mp_order_id ? button("Pagar con Mercado Pago", "checkout", p.id, "primary") + button("Consultar estado", "verifyPayment", p.id) : "<p>Mercado Pago todavía no está configurado.</p>")}`;
  }
  showModal("Operación #" + p.id, html);
}
function transferProof(arg) {
  const [id, bank_id] = arg.split(":").map(Number);
  showModal(
    "Informar transferencia",
    `<form id="editForm"><p>El pago quedará pendiente hasta que el receptor revise el ingreso.</p><label class="field">Comprobante<input type="file" id="proofFile" accept=".pdf,.png,.jpg,.jpeg,.webp" required></label></form>`,
    async () => {
      formValues();
      const file_id = await upload($("#proofFile").files[0], "proof");
      await api("transfer", { id, bank_id, file_id });
      toast("Comprobante enviado para revisión.");
      await go("payments");
    },
    "Enviar comprobante",
  );
}
function reviewPayment(id) {
  const p = rows.find((p) => String(p.id) === String(id));
  showModal(
    "Revisar transferencia #" + id,
    `<p>${money(p.amount,p.currency || "ARS")} · ${esc(p.tenant_name || tenant()?.name)}</p>${linkFile(p.proof_file_id, "Descargar comprobante")}<form id="editForm">${select(
      "decision",
      "Resultado",
      [
        ["approve", "Aprobar: ingreso verificado"],
        ["reject", "Rechazar"],
      ],
    )}<label class="field">Observación<textarea name="note" required></textarea></label><p>Verificá el ingreso en la cuenta receptora antes de aprobar.</p></form>`,
    async () => {
      await api("review_payment", { id: Number(id), ...formValues() });
      toast("Revisión guardada.");
      await go(route);
    },
    "Confirmar revisión",
  );
}
function verifyPayment(id) {
  const p=rows.find(x=>String(x.id)===String(id));
  showModal(
    "Consultar pago en Mercado Pago",
    `<form id="editForm">${p?.purpose==="subscription"&&!p?.mp_order_id ? "<p>Se consultará el contrato recurrente y las facturas asociadas.</p>" : (p?.mp_order_id ? "<p>Orden: "+esc(p.mp_order_id)+"</p>" : field("mp_payment_id", "Número de pago anterior (si corresponde)", "", "text", false))}<p>Se consultará el estado y se validará que el importe y la referencia correspondan a esta operación.</p></form>`,
    async () => {
      const r = await api("verify_payment", {
        id: Number(id),
        ...formValues(),
      });
      toast(r.accredited ? "Pago acreditado." : "Estado de Mercado Pago: " + r.status + (r.status_detail ? " · " + r.status_detail : ""));
      await go("payments");
    },
    "Consultar",
  );
}
async function usersPage() {
  rows = await api("users");
  $("#content").innerHTML =
    heading(
      "Usuarios y roles",
      "Una cuenta puede tener varios roles dentro de la institución.",
      has("admin")
        ? button("Crear usuario", "editUser", "new", "primary", "plus") +
            (state.user.superadmin
              ? button("Vincular cuenta existente", "linkUser")
              : "")
        : "",
    ) +
    `<section class="panel tablepanel"><div class="tablewrap"><table><thead><tr><th>Nombre</th><th>Correo</th><th>Roles</th><th></th></tr></thead><tbody>${rows
      .map(
        (u) =>
          `<tr><td>${esc(u.name)}</td><td>${esc(u.email)}</td><td>${esc(
            JSON.parse(u.roles || "[]")
              .map((r) => state.role_names[r])
              .join(", "),
          )}</td><td>${has("admin") ? button("Roles / Contraseña", "editUser", u.id, "link") : ""}</td></tr>`,
      )
      .join("")}</tbody></table></div></section>`;
}
function roleChecks(roles = []) {
  return Object.entries(state.role_names)
    .map(([r, label]) => check("role_" + r, label, roles.includes(r)))
    .join("");
}
function editUser(id) {
  const u = rows.find((u) => String(u.id) === String(id)) || {};
  showModal(
    u.id ? "Permisos de " + u.name : "Crear usuario",
    `<form id="editForm">${field("name", "Nombre", u.name || "", "text", true)}${field("email", "Correo", u.email || "", "email", true)}${field("password", u.id ? "Nueva contraseña (vacío conserva la actual)" : "Contraseña inicial — mínimo 12 caracteres", "", "password", !u.id)}<p>En cuentas existentes esta pantalla modifica roles y contraseña, conserva nombre y correo.</p><h3>Roles</h3>${roleChecks(JSON.parse(u.roles || "[]"))}</form>`,
    async () => {
      const b = formValues();
      b.roles = Object.keys(state.role_names).filter((r) => b["role_" + r]);
      b.id = u.id;
      await api("users", b);
      toast("Usuario guardado.");
      await go("users");
    },
  );
}
function linkUser() {
  showModal(
    "Vincular cuenta existente",
    `<form id="editForm">${field("email", "Correo de la cuenta existente", "", "email", true)}${roleChecks()}</form>`,
    async () => {
      const b = formValues();
      b.roles = Object.keys(state.role_names).filter((r) => b["role_" + r]);
      await api("link_user", b);
      toast("Cuenta vinculada.");
      await go("users");
    },
  );
}
async function auditPage() {
  rows = await api("audit");
  $("#content").innerHTML =
    heading(
      "Auditoría",
      "Últimos 100 eventos de la institución. No incluye contraseñas ni credenciales.",
    ) +
    `<section class="panel tablepanel"><div class="tablewrap"><table><thead><tr><th>Fecha</th><th>Usuario</th><th>Acción</th><th>Detalle</th></tr></thead><tbody>${rows.map((a) => `<tr><td>${esc(a.created_at)}</td><td>${esc(a.name)}</td><td>${esc(a.action)}</td><td class="scroll-text">${esc(a.detail)}</td></tr>`).join("")}</tbody></table></div></section>`;
}
function profilePage() {
  $("#content").innerHTML =
    heading("Mi perfil", state.user.name) +
    `<section class="panel"><div class="profile"><span class="avatar">${esc(state.user.name[0])}</span><div><h2>${esc(state.user.name)}</h2><p>${esc(state.user.email)}</p><p>${state.user.superadmin ? "SuperAdmin" : esc(roleNames())}</p></div></div><div class="actions">${button("Cambiar contraseña", "changePassword")}${button("Instalar aplicación", "install")}${state.tenant_id ? button("Mis recibos", "go", "payslip") : ""}</div></section><section class="panel"><h2>Privacidad y uso</h2><p>Los datos pertenecen a la institución. Accedé desde un dispositivo de confianza y cerrá sesión al terminar. Para solicitar correcciones, eliminación o información sobre la retención de datos, contactá al responsable institucional.</p><p>Esta versión no almacena registros personales ni documentos en la caché offline.</p></section>`;
}
async function attendanceImport() {
  const clocks = await api("list", null, { kind: "clock" });
  let cached = null;
  showModal(
    "Importar marcaciones",
    `<form id="editForm">${select(
      "clock_id",
      "Plantilla del reloj",
      clocks.map((c) => [c.id, c.data.name]),
    )}<label class="field">Archivo CSV / TXT UTF-8 con encabezados<input type="file" id="attendanceFile" accept=".csv,.txt" required></label>${button("Validar y previsualizar", "previewAttendance")}<div id="importPreview" class="preview-json"></div></form>`,
    async () => {
      if (!cached) throw Error("Primero validá el archivo.");
      const r = await api("import_attendance", { ...cached, preview: false });
      toast(
        `${r.inserted} importadas · ${r.duplicates} duplicadas · ${r.errors.length} con error.`,
      );
      await go("punch");
    },
    "Importar filas válidas",
  );
  $("#attendanceFile").onchange = () => {
    cached = null;
    $("#importPreview").textContent = "";
  };
  $("#editForm [name=clock_id]").onchange = () => {
    cached = null;
  };
  $("#modalBody [data-cmd=previewAttendance]").onclick = async (ev) => {
    ev.stopPropagation();
    try {
      const b = formValues(),
        file = $("#attendanceFile").files[0];
      if (!file) throw Error("Seleccioná un archivo.");
      cached = { clock_id: Number(b.clock_id), csv: await file.text() };
      const r = await api("import_attendance", { ...cached, preview: true });
      $("#importPreview").textContent = JSON.stringify(r, null, 2);
    } catch (e) {
      cached = null;
      $("#formError").textContent = e.message;
    }
  };
}
function exportRows() {
  const data = filteredRows();
  if (!data.length) return toast("No hay registros para exportar.");
  const keys = Object.keys(state.modules[route].fields);
  const safe = (v) => {
    let s = String(v ?? "");
    if (/^[\t\r\n]|^[\s\uFEFF]*[=+\-@]/.test(s)) s = "'" + s;
    return '"' + s.replaceAll('"', '""') + '"';
  };
  const csv =
    "\uFEFF" +
    [["ID", ...keys], ...data.map((r) => [r.id, ...keys.map((k) => r.data[k])])]
      .map((row) => row.map(safe).join(";"))
      .join("\r\n");
  const url = URL.createObjectURL(
    new Blob([csv], { type: "text/csv;charset=utf-8" }),
  );
  const a = document.createElement("a");
  a.href = url;
  a.download = "SENUBIA_" + route + ".csv";
  a.click();
  URL.revokeObjectURL(url);
}
document.addEventListener("click", async (ev) => {
  const b = ev.target.closest("[data-cmd]");
  if (!b || b.dataset.cmd === "previewAttendance") return;
  const { cmd, arg } = b.dataset;
  b.disabled = true;
  try {
    switch (cmd) {
      case "go":
        await go(arg);
        break;
      case "theme":
        localStorage.setItem(
          "senubia-theme",
          document.body.classList.contains("dark") ? "light" : "dark",
        );
        document.body.classList.toggle("dark");
        break;
      case "menu":
        $("#sitraSidebar")?.classList.toggle("open");
        break;
      case "collapse":
        $(".shell").classList.toggle("sidebar-compact");
        localStorage.setItem(
          "senubia-sidebar",
          $(".shell").classList.contains("sidebar-compact")
            ? "compact"
            : "expanded",
        );
        break;
      case "fullscreen":
        if (document.fullscreenElement) await document.exitFullscreen();
        else await document.documentElement.requestFullscreen();
        break;
      case "install":
        window.SENUBIA_PWA?.manual();
        break;
      case "logout":
        await api("logout", {});
        try{sessionStorage.removeItem(navKey0215());sessionStorage.removeItem(navKey0215('grade'));}catch{}
        $("#modal").close();
        await boot();
        break;
      case "editResource":
        await editResource(arg);
        break;
      case "viewResource":
        viewResource(arg);
        break;
      case "page":
        page = Math.max(
          1,
          Math.min(
            Math.ceil(filteredRows().length / perPage) || 1,
            page + Number(arg),
          ),
        );
        renderResourceTable();
        break;
      case "export":
        exportRows();
        break;
      case "receiptAccept":
        await receiptResponse(arg, "accept");
        break;
      case "receiptReview":
        await receiptResponse(arg, "review");
        break;
      case "receiptAnswer":
        await receiptResponse(arg, "answer");
        break;
      case "receiptReplace":
        await editResource(arg, true);
        break;
      case "readNotice":
        await api("mark_read", { id: Number(arg) });
        toast("Lectura registrada.");
        break;
      case "editBillingCycle": editBillingCycle(arg); break;
      case "syncMPPlan": syncMPPlan(arg); break;
      case "subscriptionHistory": await subscriptionHistory(arg); break;
      case "manageSubscription": manageSubscription(arg); break;
      case "checkoutRecurring": checkoutRecurring(arg); break;
      case "editPlan":
        editPlan(arg);
        break;
      case "editTenant":
        editTenant(arg);
        break;
      case "assignPlan":
        await assignPlan(arg);
        break;
      case "switchTenant":
        const selected = state.tenants.find(
          (t) => Number(t.id) === Number(arg),
        );
        if(state.user.superadmin&&!PORTAL_SLUG){await api("select_tenant",{id:Number(arg)});state=await api("session");renderShell();await go("home");}else location.assign(institutionUrl(selected.slug));
        break;
      case "buyPlan":
        await createPayment("subscription", arg);
        break;
      case "payFee":
        await createPayment("fee", arg);
        break;
      case "editBank":
        editBank(arg);
        break;
      case "paymentDetail":
        await paymentDetail(arg);
        break;
      case "transferProof":
        transferProof(arg);
        break;
      case "reviewPayment":
        reviewPayment(arg);
        break;
      case "verifyPayment":
        verifyPayment(arg);
        break;
      case "checkout": {
        const r = await api("checkout", { id: Number(arg) });
        location.assign(r.url);
        break;
      }
      case "editUser":
        editUser(arg);
        break;
      case "linkUser":
        linkUser();
        break;
      case "attendanceImport":
        await attendanceImport();
        break;
      case "changePassword":
        showModal(
          "Cambiar contraseña",
          `<form id="editForm">${field("current", "Contraseña actual", "", "password", true)}${field("password", "Nueva contraseña — mínimo 12 caracteres", "", "password", true)}</form>`,
          async () => {
            await api("password", formValues());
            toast("Contraseña actualizada.");
          },
        );
        break;
    }
  } catch (e) {
    toast(e.message, true);
  } finally {
    b.disabled = false;
  }
});
$("#modalCancel").onclick = () => $("#modal").close();
$("#modalOK").onclick = async () => {
  const cb = modalSave;
  if (!cb) return;
  const btn = $("#modalOK");
  btn.disabled = true;
  try {
    await cb();
    if (modalSave === cb) $("#modal").close();
  } catch (e) {
    $("#formError").textContent = e.message;
  } finally {
    btn.disabled = false;
  }
};
window.addEventListener("online", () =>
  toast("Conexión restablecida. Podés volver a intentar la operación."),
);
window.addEventListener("offline", () =>
  toast("Sin conexión. Las operaciones requieren conexión al servidor.", true),
);
window.startSenubia = () => boot().catch((e) => {
  $("#root").innerHTML =
    `<main class="boot-error"><h1>No se pudo iniciar SENUBIA</h1><p>${esc(e.message)}</p><p>Comprobá la conexión y recargá la página.</p>${state?.user ? button("Cerrar sesión y usar otra cuenta", "logout") : ""}</main>`;
});

async function migrationPage() {
  const runs = await api("migration_runs");
  $("#content").innerHTML =
    heading(
      "Migración desde GENUBE",
      "Importaciones autorizadas por etapas. Validación previa, referencias de origen y registro de resultados.",
      button("Nueva importación", "startMigration", "", "primary", "upload"),
    ) +
    `<section class="panel"><p>Primero exportá los datos desde GENUBE. No hay una conexión directa ni una garantía de migración total sin analizar esas exportaciones.</p><p>Orden sugerido: usuarios → alumnos y personal → cursos → matrículas → notas/asistencia/cuotas → contenidos y documentos. Los datos sin conversión pueden conservarse como archivo de origen; eso no los convierte en funciones operativas.</p><p>Cada lote admite hasta 500 filas CSV/TXT UTF-8. Si contiene errores, no se aplica ningún cambio del lote.</p></section><section class="panel tablepanel"><div class="tablewrap"><table><thead><tr><th>Lote</th><th>Origen</th><th>Destino</th><th>Fecha</th><th>Informe</th></tr></thead><tbody>${runs.map((r) => `<tr><td>${r.id}</td><td>${esc(r.source)}</td><td>${esc(state.modules[r.kind]?.title || r.kind)}</td><td>${esc(r.created_at)}</td><td>${button("Descargar informe y originales", "migrationReport", r.id, "link")}</td></tr>`).join("")}</tbody></table></div></section>`;
}
function downloadJSON(value, name) {
  const url = URL.createObjectURL(
    new Blob([JSON.stringify(value, null, 2)], { type: "application/json" }),
  );
  const a = document.createElement("a");
  a.href = url;
  a.download = name;
  a.click();
  URL.revokeObjectURL(url);
}
function csvHeaders(text, sep) {
  const line = text.replace(/^\uFEFF/, "").split(/\r?\n/)[0] || "";
  const out = [];
  let current = "",
    quoted = false;
  for (let i = 0; i < line.length; i++) {
    const c = line[i];
    if (c === '"') {
      if (quoted && line[i + 1] === '"') {
        current += '"';
        i++;
      } else quoted = !quoted;
    } else if (c === sep && !quoted) {
      out.push(current.trim());
      current = "";
    } else current += c;
  }
  out.push(current.trim());
  return out;
}
async function startMigration() {
  let csv = "",
    headers = [],
    ready = null;
  showModal(
    "Migración · Elegir archivo",
    `<form id="editForm">${field("source", "Sistema / Exportación de origen", "GENUBE", "text", true)}${select("kind", "Destino", [["user", "Usuarios y roles"], ...Object.entries(state.modules).map(([k, v]) => [k, v.title]), ["archive", "Archivo de conservación sin conversión"]])}${select(
      "separator",
      "Separador",
      [
        [";", "Punto y coma"],
        [",", "Coma"],
        ["\t", "Tabulación"],
      ],
    )}<label class="field">Archivo CSV / TXT UTF-8<input id="migrationFile" type="file" accept=".csv,.txt" required></label><p>Conservá una copia de la exportación original. Los archivos Excel deben exportarse a CSV UTF-8.</p></form>`,
    async () => {
      const selection = formValues();
      const file = $("#migrationFile").files[0];
      if (!file) throw Error("Elegí un archivo.");
      csv = await file.text();
      headers = csvHeaders(csv, selection.separator);
      const defs =
        selection.kind === "user"
          ? {
              name: "Nombre",
              email: "Correo",
              roles: "Roles (códigos separados por comas)",
            }
          : selection.kind === "archive"
            ? {}
            : state.modules[selection.kind].fields;
      showModal(
        "Migración · Mapear columnas",
        `<form id="editForm">${select("map_external_id", "Identificador original (obligatorio)", [["", "Seleccionar…"], ...headers.map((h) => [h, h])], headers.includes("external_id") ? "external_id" : "")}<p>Mapeá cada campo o indicá un valor fijo. Las referencias deben usar identificadores de origen ya importados; para un ID de SENUBIA existente usá @ID.</p>${Object.entries(
          defs,
        )
          .map(
            ([key, label]) =>
              `<div class="grid2">${select("map_" + key, label.split("|")[0], [["", "Sin columna"], ...headers.map((h) => [h, h])], headers.includes(key) ? key : "")}${field("default_" + key, "Valor fijo si no se mapea", key === "active" ? "true" : key === "published" ? "false" : "")}</div>`,
          )
          .join(
            "",
          )}${button("Validar lote", "validateMigration")}<div id="migrationPreview" class="preview-json"></div></form>`,
        async () => {
          if (!ready) throw Error("Primero validá el lote.");
          const current = formValues();
          if (JSON.stringify(current) !== ready.form)
            throw Error("Cambiaste el mapeo. Volvé a validar.");
          const result = await api("migration", {
            ...ready.payload,
            preview: false,
          });
          downloadJSON(result, "SENUBIA_migracion_resultado.json");
          if (!result.committed)
            throw Error("El lote no se aplicó. Revisá el informe descargado.");
          toast(
            "Lote importado. Guardá el informe; puede incluir contraseñas iniciales de usuarios nuevos.",
          );
          await go("migration");
        },
        "Aplicar lote validado",
      );
      const runButton = $("#modalBody [data-cmd=validateMigration]");
      runButton.onclick = async (ev) => {
        ev.stopPropagation();
        runButton.disabled = true;
        try {
          const v = formValues();
          const mapping = {},
            defaults = {};
          for (const [k, val] of Object.entries(v)) {
            if (k.startsWith("map_") && val) mapping[k.slice(4)] = val;
            if (k.startsWith("default_")) defaults[k.slice(8)] = val;
          }
          const payload = { ...selection, csv, mapping, defaults };
          const report = await api("migration", { ...payload, preview: true });
          $("#migrationPreview").textContent = JSON.stringify(report, null, 2);
          ready = report.errors.length
            ? null
            : { payload, form: JSON.stringify(v) };
          if (report.errors.length)
            $("#formError").textContent =
              "Hay errores. Ningún registro fue importado.";
        } catch (e) {
          ready = null;
          $("#formError").textContent = e.message;
        } finally {
          runButton.disabled = false;
        }
      };
    },
    "Continuar al mapeo",
  );
}
document.addEventListener("click", async (ev) => {
  const btn = ev.target.closest("[data-cmd]");
  if (!btn) return;
  try {
    if (btn.dataset.cmd === "startMigration") await startMigration();
    if (btn.dataset.cmd === "migrationReport") {
      const r = await api("migration_export", null, {
        run_id: btn.dataset.arg,
      });
      downloadJSON(r, "SENUBIA_migracion_lote_" + btn.dataset.arg + ".json");
    }
  } catch (e) {
    toast(e.message, true);
  }
});
