'use strict';
// Espacios de trabajo y observabilidad, separados de la gestión educativa.
let workspaceRole='', noticeFilter='all', auditOffset=0, auditLimit=25, auditFilters={}, statsDays=7;
let statsTimer=null, statsBusy=false, statsGeneration=0, auditResult=null, statsResult=null;
const personaLabel=r=>r==='superadmin'?'SuperAdmin':(state.role_names[r]||r);
const workspaceDescriptions={
 superadmin:'Instituciones, suscripciones y operación de la plataforma.',
 admin:'Gestión institucional, usuarios y actividad escolar.',
 director:'Seguimiento académico y comunicación institucional.',
 secretary:'Alumnos, matrículas y organización administrativa.',
 teacher:'Tus materias, tareas, comunicaciones y recibos.',
 accountant:'Cuotas, gastos, haberes y gestión de cobros.',
 hr:'Personal, novedades, marcaciones y recibos de haberes.',
 preceptor:'Asistencia, convivencia y seguimiento de alumnos.',
 student:'Tus cursos, evaluaciones, calificaciones y cuotas.',
 guardian:'Seguimiento de los alumnos a tu cargo y sus cuotas.',
 staff:'Tus recibos, novedades, asistencia y comunicaciones.'
};
const workspaceActions={
 superadmin:['institutions','plans','statistics','audit','settings'],admin:['student','users','shield','notice','billing'],
 director:['grade','student_attendance','conduct','notice','audit'],secretary:['student','enrollment','course','notice'],
 teacher:['grade','course','task','submission','payslip'],accountant:['fee','payments','expense','paymentconfig'],
 hr:['staff','leave','punch','payslip'],preceptor:['student_attendance','conduct','student','notice'],
 student:['lesson','task','grade','fee'],guardian:['student','grade','fee','payments'],staff:['payslip','leave','punch','notice']
};
const workspaceLabels={institutions:'Instituciones',plans:'Suscripciones',statistics:'Estadísticas PWA',audit:'Auditoría',settings:'Configuraciones',users:'Usuarios',shield:'Roles y Permisos',notice:'Notificaciones',billing:'Mi suscripción',payments:'Pagos',paymentconfig:'Medios de cobro'};
async function dashboard(){
 const d=await api('workspace',null,{role:workspaceRole});
 $('#content').innerHTML=heading('Panel institucional',`${state.user.name} · ${personaLabel(d.profile)} · ${tenant()?.name||'Plataforma SENUBIA'}`)+
 `<section class="panel"><h2>Dashboard · ${esc(personaLabel(d.profile))}</h2><p>${esc(workspaceDescriptions[d.profile]||'Tu espacio personal de trabajo.')}</p>${d.roles.length>1&&!state.user.superadmin?select('dashboardRole','Ver dashboard de mi rol',d.roles.map(r=>[r,personaLabel(r)]),d.profile):''}</section>`+
 `<div class="metric-grid">${d.cards.map(c=>`<section class="panel metric-card"><span>${esc(c.label)}</span><strong>${Number(c.value)}</strong>${visible(c.kind)?button('Abrir módulo','go',c.kind,'link','right'):''}</section>`).join('')}<section class="panel metric-card"><span>Notificaciones sin leer</span><strong>${d.unread}</strong>${button('Ver notificaciones','go','notice','link','bell')}</section></div>`+
 `<section class="panel"><h2>Accesos de tu perfil</h2><div class="workspace-links">${(workspaceActions[d.profile]||[]).filter(visible).map(k=>button(workspaceLabels[k]||state.modules[k]?.title||k,'go',k,'secondary',k==='statistics'?'home':'right')).join('')}${button('Mi perfil','go','profile','secondary','user')}</div></section>`+
 `<div class="grid2"><section class="panel"><h2>Tu actividad reciente</h2><ul class="workspace-list">${d.activity.map(a=>`<li><strong>${esc(a.action)}</strong><br><small>${esc(a.created_at)}</small></li>`).join('')||'<li>Todavía no hay acciones registradas.</li>'}</ul></section><section class="panel"><h2>Datos recientes de tu espacio</h2><ul class="workspace-list">${d.recent.map(r=>`<li>${esc(r.title)} <small>· ${esc(state.modules[r.kind]?.title||r.kind)}</small></li>`).join('')||'<li>Los datos aparecerán al comenzar a utilizar tus módulos.</li>'}</ul><p class="stat-note">Solo se incluyen datos que tu cuenta está autorizada a consultar.</p></section></div>`;
 $('[name=dashboardRole]')?.addEventListener('change',async ev=>{workspaceRole=ev.target.value;await dashboard()});
}
const legacyUsersPage=usersPage;
usersPage=async function(){
 if(state.tenant_id)return legacyUsersPage();
 const list=await api('directory',null,{scope:'global'});
 $('#content').innerHTML=heading('Usuarios','Directorio global de cuentas y sus instituciones',button('Administrar instituciones','go','institutions'))+
 `<section class="panel tablepanel"><div class="tablewrap"><table><thead><tr><th>Nombre</th><th>Correo</th><th>Acceso</th><th>Instituciones y roles</th></tr></thead><tbody>${list.map(u=>`<tr><td>${esc(u.name)}</td><td>${esc(u.email)}</td><td>${u.superadmin?'SuperAdmin':u.active?'Cuenta habilitada':'Cuenta deshabilitada'}</td><td>${u.memberships.map(m=>`${esc(m.name)}: ${esc(JSON.parse(m.roles).map(personaLabel).join(', '))}`).join('<br>')||'Sin membresías institucionales'}</td></tr>`).join('')}</tbody></table></div><p>Para crear o editar miembros y sus roles, abrí la institución correspondiente.</p></section>`;
};
async function rolesPage(){
 const global=state.user.superadmin&&!state.tenant_id;
 if(!global){await permissionsPage();return;}
 $('#content').innerHTML=heading('Roles y Permisos','Seleccioná una institución para editar sus permisos y asignaciones.')+`<section class="panel"><h2>Instituciones habilitadas</h2>${state.tenants.filter(t=>Number(t.active)).map(t=>`<div class="permission-line"><span>${esc(t.name)}</span>${button('Editar permisos','openRoleTenant',t.id,'primary','shield')}${button('Asignar roles','openUserTenant',t.id,'secondary','users')}</div>`).join('')||'<p>No hay instituciones habilitadas.</p>'}${button('Crear / abrir institución DEMO','createDemo','','secondary','plus')}</section>`;

}
async function notificationsPage(){
 const all=await api('notifications');const list=all.filter(n=>noticeFilter!=='unread'||!n.read);
 $('#content').innerHTML=heading('Notificaciones','Bandeja personal · avisos de plataforma y de tu institución',`${has('admin','director','teacher','secretary','preceptor','accountant','hr')?button('Nueva notificación','workspaceCompose','','primary','plus'):''}${button('Marcar todas leídas','readNotices','all')}`)+
 `<div class="tabs">${button('Todas ('+all.length+')','noticeFilter','all',noticeFilter==='all'?'active':'secondary')}${button('Sin leer ('+all.filter(n=>!n.read).length+')','noticeFilter','unread',noticeFilter==='unread'?'active':'secondary')}</div>`+
 list.map(n=>`<section class="panel ${n.read?'':'notice-unread'}"><div class="stats-status"><h2>${esc(n.title)}</h2><span class="badge">${n.read?'Leída':'Sin leer'}</span></div><p class="stat-note">${esc(n.sender)} · ${esc(n.created_at)}</p><p class="notice-text">${esc(n.body)}</p>${!n.read?button('Marcar como leída','readNotices',n.key,'secondary','check'):''}</section>`).join('')+(list.length?'':'<section class="panel"><p>No hay notificaciones en esta vista.</p></section>');
}
refreshNotices=async function(){
 if(!state?.user||state.pending)return;
 try{const notices=await api('notifications');const unread=notices.filter(n=>!n.read);const count=$('#noticeCount');if(count){count.hidden=!unread.length;count.textContent=unread.length}if($('#noticePreview'))$('#noticePreview').innerHTML=unread.slice(0,4).map(n=>`<div><strong>${esc(n.title)}</strong><br><small>${esc(n.body.slice(0,100))}</small></div>`).join('')||'Sin notificaciones nuevas.';}catch{}
};
async function composeWorkspaceNotice(){
 if(state.tenant_id)return composeNotice();
 showModal('Notificación de plataforma',`<form id="editForm">${field('title','Asunto','','text',true)}<label class="field">Mensaje<textarea name="body" required maxlength="10000"></textarea></label>${select('tenant_id','Destinatarios',[[0,'Todas las instituciones'],...state.tenants.map(t=>[t.id,t.name])])}</form>`,async()=>{await api('platform_notice',formValues());toast('Notificación enviada.');await notificationsPage();await refreshNotices()},'Enviar');
}
function auditPager024(d){return `<div class="pager pager024"><span>${d.total?auditOffset+1:0}–${Math.min(auditOffset+auditLimit,d.total)} de ${d.total}</span><div class="actions"><label>Mostrar <select class="audit-limit024">${[5,10,25,50,100,250,500,1000].map(n=>'<option '+(n===auditLimit?'selected':'')+'>'+n+'</option>').join('')}</select></label>${button('Anterior','auditPage',String(Math.max(0,auditOffset-auditLimit)),'secondary','left')}${button('Siguiente','auditPage',String(auditOffset+auditLimit<d.total?auditOffset+auditLimit:auditOffset),'secondary','right')}</div></div>`}
async function auditPage(){
 const d=await api('audit_query',null,{...auditFilters,offset:auditOffset,limit:auditLimit});auditResult=d;
 $('#content').innerHTML=heading('Auditoría',`${d.total} eventos · historial de accesos, cambios y operaciones`,button('Exportar página CSV','exportAudit','','secondary','download'))+
 `<form id="auditFilters" class="filter-grid">${field('q','Usuario o acción',auditFilters.q||'')}${field('from','Desde',auditFilters.from||'','date')}${field('to','Hasta',auditFilters.to||'','date')}${state.user.superadmin?select('tenant_id','Ámbito',[['','Toda la plataforma'],[0,'SENUBIA'],...state.tenants.map(t=>[t.id,t.name])],auditFilters.tenant_id??''):''}<button class="primary">Filtrar</button></form>`+
 `<section class="panel tablepanel">${auditPager024(d)}<div class="tablewrap"><table><thead><tr><th>Fecha</th><th>Ámbito</th><th>Usuario</th><th>Acción</th><th>Detalle</th></tr></thead><tbody>${d.rows.map(a=>`<tr><td>${esc(a.created_at)}</td><td>${esc(a.institution||'SENUBIA')}</td><td>${esc(a.name||'Cuenta no disponible')}</td><td>${esc(a.action)}</td><td class="scroll-text">${esc(a.detail)}</td></tr>`).join('')||'<tr><td colspan="5">Sin eventos para este filtro.</td></tr>'}</tbody></table></div>${auditPager024(d)}</section>`;
 document.querySelectorAll('.audit-limit024').forEach(el=>el.onchange=()=>{auditLimit=Number(el.value);auditOffset=0;auditPage().catch(e=>toast(e.message,true))});
 $('#auditFilters').onsubmit=async ev=>{ev.preventDefault();auditFilters=Object.fromEntries(new FormData(ev.target));auditOffset=0;await auditPage()};
}
function bytesLabel(n){if(n===null||n===undefined)return 'No disponible';return new Intl.NumberFormat('es-AR',{maximumFractionDigits:2}).format(n/1048576)+' MB'}
function statBars(title,list){const max=Math.max(1,...list.map(x=>Number(x.value)));return `<section class="panel"><h2>${esc(title)}</h2>${list.map(x=>`<div class="stats-bar"><span>${esc(x.label)}</span><progress max="${max}" value="${Number(x.value)}"></progress><strong>${Number(x.value)}</strong></div>`).join('')||'<p>Sin visitas registradas en el período.</p>'}</section>`}
async function statisticsPage(){
 if(!state.user.superadmin)throw Error('Acceso exclusivo del SuperAdmin.');
 const generation=++statsGeneration;statsBusy=true;
 try{const d=await api('statistics',null,{days:statsDays});if(route!=='statistics'||generation!==statsGeneration)return;statsResult=d;
 $('#content').innerHTML=heading('Estadísticas PWA','Estado de SENUBIA y audiencia registrada por esta instalación',button('Actualizar ahora','refreshStatistics','','primary','home')+button('Exportar métricas JSON','exportStatistics','','secondary','download'))+
 `<section class="panel stats-status"><div><span class="badge">${esc(d.health.application)} · MySQL ${esc(d.health.database)}</span><p>Actualización cada ${d.refresh_seconds} segundos · última consulta <time>${esc(new Date(d.generated_at).toLocaleTimeString('es-AR'))}</time></p><p id="statisticsError" role="status"></p></div>${select('statsDays','Período',[[1,'Últimas 24 horas'],[7,'Últimos 7 días'],[30,'Últimos 30 días'],[90,'Últimos 90 días']],statsDays)}</section>`+
 `<div class="metric-grid">${[[d.views,'Páginas vistas · período'],[d.visitors,'Visitantes únicos aproximados'],[d.active,'Activos · últimos 5 minutos'],[bytesLabel(d.health.storage.bytes),'Archivos privados'+(d.health.storage.partial?' · medición parcial':'')],[bytesLabel(d.health.database_bytes),'Base de datos · estimación'],[d.health.query_ms+' ms','Consulta de diagnóstico']].map(([value,label])=>`<section class="panel metric-card"><span>${esc(label)}</span><strong>${esc(value)}</strong></section>`).join('')}</div>`+
 `<div class="grid2">${statBars('Visitas por día · UTC',d.series)}${statBars('Procedencia · dominio de referencia',d.groups.source)}${statBars('Dispositivos',d.groups.device)}${statBars('Módulos visitados',d.groups.page)}</div>`+
 `<section class="panel"><h2>Actividad en tiempo real · ventana de 5 minutos</h2><div class="tablewrap"><table><thead><tr><th>Módulo</th><th>Dispositivo</th><th>Procedencia</th><th>Última actividad UTC</th></tr></thead><tbody>${d.live.map(v=>`<tr><td>${esc(v.page)}</td><td>${esc(v.device)}</td><td>${esc(v.source)}</td><td>${esc(v.seen_at)}</td></tr>`).join('')||'<tr><td colspan="4">Sin actividad reciente.</td></tr>'}</tbody></table></div></section>`+
 `<section class="panel"><h2>Servidor y almacenamiento</h2><p>Versión PWA: ${esc(d.health.version)} · PHP ${esc(d.health.php)}</p><p>Archivos medidos: ${d.health.storage.files} · medición ${new Date(d.health.storage.measured_at*1000).toLocaleTimeString('es-AR')}</p><p>Espacio libre del sistema de archivos: ${bytesLabel(d.health.filesystem_free_bytes)}.</p><p class="stat-note">Este espacio corresponde al volumen del servidor; no representa el cupo contratado de Hostinger. La cuota del plan no está disponible desde PHP. Los archivos se miden como máximo una vez por minuto; la base usa una estimación del motor.</p></section>`+
 `<section class="panel"><h2>Cómo se cuentan las visitas</h2><p>Visita de acceso y navegación entre módulos, con deduplicación de 3 segundos. Una sesión activa envía presencia cada 30 segundos mientras la pestaña está visible. El visitante se aproxima por sesión de navegador, no por persona identificada.</p><p>No se guardan IP, correo, parámetros de URL ni ubicación precisa. La procedencia muestra el dominio referente, si el navegador lo facilita; Directo / interno incluye navegación propia. No se inventan países o ciudades. Retención de visitas: ${d.retention_days} días. Los bots reconocidos se excluyen; los bloqueadores o visitas sin sesión pueden producir diferencias.</p></section>`;
 $('[name=statsDays]').onchange=async ev=>{statsDays=Number(ev.target.value);await statisticsPage()};
 }finally{statsBusy=false}
}
const workspaceGo=go;
go=async function(k){clearInterval(statsTimer);statsTimer=null;statsGeneration++;await workspaceGo(k);if(state?.user&&!state.pending){api('visit',{page:route,source:document.referrer}).catch(()=>{});if(route==='statistics')statsTimer=setInterval(()=>{if(document.visibilityState==='visible'&&!statsBusy)statisticsPage().catch(e=>{if($('#statisticsError'))$('#statisticsError').textContent='No se pudo refrescar: '+e.message})},10000)}};
const workspaceShell=renderShell;
renderShell=function(){workspaceShell();document.querySelectorAll('#sitraSidebar .nav').forEach(b=>{b.title=b.textContent.trim();b.setAttribute('aria-label',b.title)});const status=$('#syncStatus');if(status)status.title=navigator.onLine?'Servidor conectado':'Sin conexión'};
document.addEventListener('click',async ev=>{
 const b=ev.target.closest('[data-cmd]');if(!b)return;const {cmd,arg}=b.dataset;
 try{switch(cmd){
 case 'createDemo':{if(!confirm('Crear o abrir una institución con datos ficticios, sin CUE real ni suscripción comercial?'))break;const d=await api('demo_create',{});await api('select_tenant',{id:d.id});state=await api('session');renderShell();await go('home');break;}
 case 'openRoleTenant':case 'openUserTenant':{await api('select_tenant',{id:Number(arg)});state=await api('session');renderShell();await go(cmd==='openRoleTenant'?'shield':'users');break;}
 case 'rolePermissions':await permissionsPage();break;
 case 'workspaceCompose':await composeWorkspaceNotice();break;
 case 'noticeFilter':noticeFilter=arg;await notificationsPage();break;
 case 'readNotices':await api('notifications',arg==='all'?{all:true}:{keys:[arg]});await notificationsPage();await refreshNotices();break;
 case 'auditPage':auditOffset=Number(arg);await auditPage();break;
 case 'exportAudit':{const list=[['Fecha','Institución','Usuario','Acción','Detalle'],...auditResult.rows.map(a=>[a.created_at,a.institution||'SENUBIA',a.name,a.action,a.detail])];const safe=v=>{let s=String(v??'');if(/^[\t\r\n]|^[\s\uFEFF]*[=+@\-]/.test(s))s="'"+s;return '"'+s.replaceAll('"','""')+'"'};downloadBlob('\ufeff'+list.map(r=>r.map(safe).join(';')).join('\r\n'),'SENUBIA_auditoria.csv','text/csv');break}
 case 'refreshStatistics':await statisticsPage();break;
 case 'exportStatistics':downloadJSON(statsResult,'SENUBIA_estadisticas.json');break;
 case 'logout':clearInterval(statsTimer);statsGeneration++;workspaceRole='';break;
 }}catch(e){toast(e.message,true)}
});
function downloadBlob(content,name,type){const url=URL.createObjectURL(new Blob([content],{type}));const a=document.createElement('a');a.href=url;a.download=name;a.click();setTimeout(()=>URL.revokeObjectURL(url),1000)}
setInterval(()=>{if(state?.user&&!state.pending&&document.visibilityState==='visible')api('visit',{page:route||'home',heartbeat:true}).catch(()=>{})},30000);
window.startSenubia();
