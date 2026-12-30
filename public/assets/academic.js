'use strict';
// SENUBIA 0.2.4 — gestión de legajos, calificaciones y planillas.
const sizes024=[5,10,25,50,100,250,500,1000];
const norm024=v=>String(v??'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().trim();
const refName024=(type,id)=>{const r=(reference[type]||[]).find(x=>String(x.id)===String(id));return r?(r.name||r.data?.name||r.data?.title||r.data?.concept||id):id||''};
let academicFilters={}, academicLevelOptions=[], gradeImportState=null, receiptBlob=null;
const fieldText024=(key,v,spec)=>{const t=spec?.split('|')[1];return t==='bool'?(v?'Sí':'No'):reference[t]?refName024(t,v):String(v??'')};
function action024(label,cmd,arg,sym,style=''){return `<button type="button" class="row-action ${style}" title="${esc(label)}" aria-label="${esc(label)}" data-cmd="${esc(cmd)}" data-arg="${esc(arg)}">${icon(sym)}<span>${esc(label)}</span></button>`}
function pager024(total,pos){const pages=Math.max(1,Math.ceil(total/perPage));return `<div class="pager pager024" data-position="${pos}"><span>${total} registros · Página ${page} de ${pages}</span><div class="actions"><label>Mostrar <select class="page-size024" aria-label="Registros por página">${sizes024.map(n=>`<option value="${n}" ${perPage===n?'selected':''}>${n}</option>`).join('')}</select></label>${action024('Anterior','page',-1,'left')}${action024('Siguiente','page',1,'right')}</div></div>`}
const originalResourcePage024=resourcePage;
resourcePage=async function(kind){
 academicFilters={};await originalResourcePage024(kind);
 if(kind==='student'){academicLevelOptions=await api('education_levels');if(has('guardian')&&!has('admin','secretary','teacher','director','preceptor'))$('#content h1').textContent='Alumnos a mi cargo';}
 const tools=$('.tabletools');if(!tools)return;
 const exportBtn=tools.querySelector('[data-cmd="export"]');if(exportBtn)exportBtn.innerHTML=icon('download')+'Exportar';
 if(kind==='grade'){
  if(canWrite(kind)){tools.insertAdjacentHTML('beforeend',button('Cargar planilla','gradeGrid024','','primary','edit')+button('Importar','gradeImport024','','secondary','upload'));}
  const fields=[['course_id','Materia','course'],['student_id','Alumno','student'],['period','Período',null],['concept','Evaluación',null],['published','Publicación',null]];
  tools.insertAdjacentHTML('afterend',`<div class="filters024">${fields.map(([k,l,t])=>select('filter_'+k,l,[['','Todos'],...(k==='published'?[['yes','Publicada'],['no','Borrador']]:t?(reference[t]||[]).map(r=>[r.id,refName024(t,r.id)]):[...new Set(rows.map(r=>r.data[k]).filter(Boolean))].map(x=>[x,x]))])).join('')}${button('Limpiar filtros','clearGrade024','','secondary','refresh')}</div>`);
  $('.filters024').addEventListener('change',e=>{if(e.target.name?.startsWith('filter_')){academicFilters[e.target.name.slice(7)]=e.target.value;page=1;renderResourceTable()}});
 }
 renderResourceTable();
};
filteredRows=function(){
 const specs=state.modules[route]?.fields||{};
 return rows.filter(r=>{
  const text=norm024([r.id,...Object.entries(r.data||{}).map(([k,v])=>fieldText024(k,v,specs[k]))].join(' '));
  if(query&&!norm024(query).split(/\s+/).every(x=>text.includes(x)))return false;
  return Object.entries(academicFilters).every(([k,v])=>!v||(k==='published'?(r.data.published?'yes':'no')===v:String(r.data[k]??'')===v));
 });
};
renderResourceTable=function(){
 const wrap=$('#resourceTable');if(!wrap)return;const m=state.modules[route];
 const keys=route==='student'?['name','document','level','active','guardian_id','secondary_guardian_id','user_id']:Object.keys(m.fields).filter(k=>!['body','notes','answer','feedback','question'].includes(k)).slice(0,8);
 const data=filteredRows();page=Math.min(Math.max(1,page),Math.max(1,Math.ceil(data.length/perPage)));
 const canDelete=has('admin')&&!['punch','payslip','fee','student','course','task','lesson','staff'].includes(route);
 wrap.innerHTML=pager024(data.length,'top')+`<div class="tablewrap"><table aria-label="${esc(m.title)}"><thead><tr><th>ID</th>${keys.map(k=>`<th>${esc(m.fields[k].split('|')[0])}</th>`).join('')}${route==='payslip'?'<th>Respuesta</th>':''}<th>Acciones</th></tr></thead><tbody>${data.slice((page-1)*perPage,page*perPage).map(r=>`<tr><td>${r.id}</td>${keys.map(k=>`<td>${cellValue(k,r.data[k],m.fields[k])}</td>`).join('')}${route==='payslip'?'<td>'+esc(r.data.response||'Pendiente')+' · v'+Number(r.data.version||1)+'</td>':''}<td class="row-actions">${action024('Ver','viewResource',r.id,'info')}${canWrite(route)&&!(route==='payslip'&&r.data.published)?action024('Editar','editResource',r.id,'edit'):''}${canDelete?action024('Eliminar','delete024',r.id,'trash','danger'):''}${route==='fee'?action024('Pagar','payFee',r.id,'check'):''}${route==='notice'?action024('Marcar leído','readNotice',r.id,'check'):''}</td></tr>`).join('')||'<tr><td colspan="'+(keys.length+3)+'" class="empty">No hay registros para mostrar.</td></tr>'}</tbody></table></div>`+pager024(data.length,'bottom');
 wrap.querySelectorAll('.page-size024').forEach(el=>el.onchange=()=>{perPage=Number(el.value);page=1;renderResourceTable()});
 wrap.querySelectorAll('[data-cmd="page"]').forEach(el=>el.disabled=(Number(el.dataset.arg)<0?page===1:page>=Math.ceil(data.length/perPage)));
};
const originalEdit024=editResource;
editResource=async function(id,replacement=false){
 if(route==='grade'&&id==='new')return gradeDialog024(false);
 if(route!=='student')return originalEdit024(id,replacement);
 const r=id==='new'?null:rows.find(x=>String(x.id)===String(id)),d=r?.data||{};
 const users=reference.user||[],asRole=role=>users.filter(x=>{try{return JSON.parse(x.roles||'[]').includes(role)}catch{return false}});
 const opts=(role,existing)=>[['','Sin vincular'],...asRole(role).map(x=>[x.id,x.name+' · '+x.email]),...(existing&&!asRole(role).some(x=>String(x.id)===String(existing))?[[existing,'Cuenta previamente vinculada #'+existing]]:[])];
 const levels=await api('education_levels');const levelOptions=[['','Seleccionar…'],...levels.map(x=>[x,x]),...(d.level&&!levels.includes(d.level)?[[d.level,d.level]]:[])];
 showModal(r?'Editar legajo académico':'Nuevo legajo académico',`<form id="editForm" class="senubia-form"><div class="wide identity024"><strong>Cuenta y legajo académico</strong><p>Vinculá una cuenta existente o creala con el legajo. El nombre académico queda bajo control de la institución.</p></div>${select('user_id','Cuenta del alumno',opts('student',d.user_id),d.user_id||'')}${field('name','Nombre completo',d.name||'','text',true)}${has('admin')&&!d.user_id?'<div class="wide"><label class="checkfield"><input name="create_account" type="checkbox"> Crear cuenta de acceso junto con el legajo</label><div id="newAccount024" hidden>'+field('account_email','Correo del alumno','','email')+field('account_password','Contraseña inicial (mín. 12 caracteres)','','password')+'</div></div>':''}${field('document','DNI / Documento',d.document||'','text',true)}<div class="level024">${select('level','Nivel educativo',levelOptions,d.level||'')}<button type="button" id="addLevel024" class="secondary" title="Agregar nivel" aria-label="Agregar nivel educativo">${icon('plus')}</button></div>${check('active','Alumno activo',r?!!d.active:true)}<div class="wide identity024"><strong>Responsables vinculados</strong><p>Ambas cuentas podrán consultar los alumnos a su cargo.</p></div>${select('guardian_id','Responsable principal',opts('guardian',d.guardian_id),d.guardian_id||'')}${field('guardian_relationship','Parentesco principal',d.guardian_relationship||'')}${select('secondary_guardian_id','Responsable adjunto',opts('guardian',d.secondary_guardian_id),d.secondary_guardian_id||'')}${field('secondary_guardian_relationship','Parentesco adjunto',d.secondary_guardian_relationship||'')}<label class="field wide">Observaciones<textarea name="notes">${esc(d.notes||'')}</textarea></label><div class="wide" id="levelNew024" hidden><label class="field">Nuevo nivel<input id="levelInput024" maxlength="100"></label><button type="button" id="saveLevel024" class="secondary">Guardar nivel</button></div></form>`,async()=>{const v=formValues();const {create_account,account_email,account_password,...data}=v;await api('save',{kind:'student',id:r?.id,rev:r?.rev,data,create_account,account_email,account_password});toast('Matrícula guardado.');await go('student')});
 const form=$('#editForm'),sync=()=>{const u=users.find(x=>String(x.id)===form.elements.user_id.value);if(u&&!form.elements.name.value.trim())form.elements.name.value=u.name;form.elements.name.readOnly=false};
 form.elements.user_id.onchange=sync;sync();if(form.elements.create_account){form.elements.create_account.onchange=()=>{const active=form.elements.create_account.checked;$('#newAccount024').hidden=!active;if(active){form.elements.user_id.value='';sync()}form.elements.user_id.disabled=active;form.elements.account_email.required=active;form.elements.account_password.required=active}}$('#addLevel024').onclick=()=>{$('#levelNew024').hidden=!$('#levelNew024').hidden;$('#levelInput024').focus()};
 $('#saveLevel024').onclick=async()=>{try{const v=$('#levelInput024').value.trim();const lv=await api('education_levels',{level:v});form.elements.level.innerHTML='<option value="">Seleccionar…</option>'+lv.map(x=>`<option value="${esc(x)}">${esc(x)}</option>`).join('');form.elements.level.value=v;$('#levelNew024').hidden=true}catch(e){$('#formError').textContent=e.message}};
};
const originalView024=viewResource;
viewResource=function(id){originalView024(id);if(route!=='payslip')return;const r=rows.find(x=>String(x.id)===String(id));if(!r?.data.file_id)return;
 const fileId=Number(r.data.file_id),box=document.createElement('section');box.className='receipt-view024';box.innerHTML='<h3>Recibo PDF</h3><p>Cargando documento…</p>';$('#modalBody').prepend(box);
 fetch('./file.php?id='+fileId,{credentials:'same-origin',cache:'no-store'}).then(async res=>{if(!res.ok||!res.headers.get('Content-Type')?.includes('application/pdf'))throw Error('No se pudo obtener el PDF.');const blob=await res.blob();if(!box.isConnected)return;if(receiptBlob)URL.revokeObjectURL(receiptBlob);receiptBlob=URL.createObjectURL(blob);box.innerHTML=`<h3>Recibo PDF</h3><a class="secondary pdf-download024" href="${receiptBlob}" download="Recibo_${fileId}.pdf">${icon('download')} Descargar PDF</a><iframe title="Visor de recibo de sueldo" src="${receiptBlob}" loading="eager"></iframe>`}).catch(e=>{if(box.isConnected)box.textContent=e.message});
};
$('#modal').addEventListener('close',()=>{if(receiptBlob){URL.revokeObjectURL(receiptBlob);receiptBlob=null}});
const oldProfile024=profilePage;
profilePage=async function(){await oldProfile024();if(!state.tenant_id||!state.roles.some(x=>['guardian','student'].includes(x)))return;const list=await api('list',null,{kind:'student'});const own=list.filter(r=>[r.data.user_id,r.data.guardian_id,r.data.secondary_guardian_id].some(x=>Number(x)===Number(state.user.id)));$('#content').insertAdjacentHTML('beforeend',`<section class="panel"><h2>${has('guardian')?'Alumnos a mi cargo':'Mi legajo académico'}</h2>${own.map(r=>`<div class="permission-line"><span><strong>${esc(r.data.name)}</strong><br><small>${esc(r.data.level||'Nivel pendiente')} · ${esc(r.data.document)}</small></span>${button('Consultar','go','student','secondary','info')}</div>`).join('')||'<p>No hay legajos vinculados a tu cuenta.</p>'}</section>`)};
function gradeValue027(value){
 if(value===null||value===undefined||String(value).trim()==='')return null;
 const raw=String(value).trim().replace(',','.');
 if(!/^(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)$/.test(raw))throw Error('Ingresá una nota numérica del 1 al 10.');
 const n=Number(raw);if(!Number.isFinite(n)||n<0||n>10||(n>0&&n<1))throw Error('La calificación debe estar entre 1 y 10.');
 return n===0?null:n;
}
const gradeFmt027=v=>v===null||v===undefined?'—':new Intl.NumberFormat('es-AR',{maximumFractionDigits:2}).format(Math.floor(Number(v)*100+1e-10)/100);
const gradeActivity027=(r,c)=>String(r.concept||'').replace(c==='Aptitudes'?/^(?:Aptitudes|Actitudes) · /:c==='Trabajos Prácticos'?/^(?:Trabajos Prácticos|Trabajo práctico) · /:new RegExp('^'+c+' · '),'');
async function gradeDialog024(importing=false,initialCourse=''){
 const courses=(reference.course||[]).filter(r=>(has('admin','secretary')||Number(r.data.teacher_id)===Number(state.user.id))&&(initialCourse||!gradeYear026||String(r.data.year)===gradeYear026));
 if(!courses.length)return toast('No tenés materias asignadas para calificar en el ciclo seleccionado.',true);
 gradeImportState={mode:importing,roster:[],fileRows:[],items:[],preview:null};
 const info=await api('grade_windows'); gradeWindows026=info;gradeClockOffset026=info.server_now-Math.floor(Date.now()/1000);
 showModal(importing?'Importar calificaciones':'Carga de calificaciones por materia',`<form id="editForm">${select('course_id','Materia',[['','Seleccionar…'],...courses.map(r=>[r.id,r.data.year+' · '+refName024('course',r.id)+' · '+(r.data.subject||'')])])}${select('category','Tipo de calificación',gradeTab026==='internal'?[['Aptitudes','Aptitudes'],['Responsabilidades','Responsabilidades'],['Trabajos Prácticos','Trabajos Prácticos'],['Evaluativo','Evaluativo'],['Carpeta','Carpeta']]:[['Oficial','Oficial']])}${select('period','Período',info.periods.filter(p=>gradeTab026!=='internal'||!p.startsWith('Recuperación')).map(p=>[p,p]))}${field('concept','Nombre de actividad',gradeTab026==='internal'?'':'Nota trimestral','text',true)}${select('annualComponent027','Componente de recuperación',[['Oral','Oral'],['Escrita','Escrita']],'Oral')}${check('published','Publicar calificaciones',false)}<div id="gradeClock026"></div>${importing?'<label class="field">Planilla CSV o Excel (.xlsx)<input id="gradeFile024" type="file" accept=".csv,.txt,.xlsx"></label><p class="page-note">Seleccioná las columnas de identificación, nota y devolución. La coincidencia se realiza por DNI, ID o nombre completo inequívoco.</p><div id="gradeMap024"></div>':''}<div id="gradeRows024"><p>Seleccioná la materia.</p></div><label class="checkfield"><input name="replace" type="checkbox"> Autorizar actualización y eliminación de notas existentes</label><button type="button" id="gradePreview024" class="secondary">Validar carga</button><p id="gradeStatus024" role="status"></p></form>`,async()=>{const p=gradePayload024();const pr=await api('grades_batch',{...p,preview:true});if(pr.existing.length&&!p.replace)throw Error('Hay '+pr.existing.length+' notas existentes. Marcá la autorización para actualizar o eliminar.');const r=await api('grades_batch',{...p,expected:pr.expected});toast(r.created+' nuevas · '+r.updated+' actualizadas · '+r.deleted+' eliminadas');await go('grade')},'Guardar calificaciones');
 const form=$('#editForm');
 const updateAccess=()=>{gradeDialogAccess026(form);if(!importing)gradeCurrent026()};form.elements.period.onchange=updateAccess;form.elements.category.onchange=updateAccess;form.elements.annualComponent027.onchange=updateAccess;form.elements.concept.oninput=()=>{if(!importing)gradeCurrent026()};updateAccess();
 form.elements.course_id.onchange=async()=>{try{gradeImportState.roster=await api('grade_roster',null,{course_id:form.elements.course_id.value});if(importing)gradeMatch024();else gradeGridRows024();updateAccess()}catch(e){$('#gradeStatus024').textContent=e.message;gradeImportState.roster=[]}};
 $('#gradePreview024').onclick=async()=>{try{const p=gradePayload024(),r=await api('grades_batch',{...p,preview:true});$('#gradeStatus024').textContent=r.created+' nuevas · '+r.updated+' a actualizar · '+r.deleted+' a eliminar · '+r.unchanged+' sin cambios. Revisá antes de guardar.';}catch(e){$('#gradeStatus024').textContent=e.message}};
 if(initialCourse&&courses.some(c=>String(c.id)===String(initialCourse))){form.elements.course_id.value=String(initialCourse);await form.elements.course_id.onchange();}
 if(importing)$('#gradeFile024').onchange=async e=>{try{const file=e.target.files[0];gradeImportState.fileRows=[];gradeImportState.items=[];gradeImportState.bad=[];$('#gradeMap024').innerHTML='';$('#gradeRows024').innerHTML='<p>Seleccioná una planilla válida.</p>';if(!file)return;const fd=new FormData();fd.append('sheet',file);const res=await fetch('./api.php?action=grade_sheet_parse',{method:'POST',headers:{'X-CSRF-Token':state.csrf},credentials:'same-origin',body:fd});const j=await res.json();if(!res.ok)throw Error(j.error);if(j.truncated)throw Error('La planilla alcanzó el límite de filas. Dividila en archivos de hasta 999 alumnos y un encabezado.');gradeImportState.fileRows=j.rows;gradeMap024();gradeMatch024()}catch(e){$('#gradeStatus024').textContent=e.message}};
}
function gradeGridRows024(){
 const list=gradeImportState.roster;
 $('#gradeRows024').innerHTML=`<div class="tablewrap grade-grid024"><table><thead><tr><th>Alumno</th><th>DNI</th><th>Nota actual</th><th>Nueva nota</th><th>Eliminar</th><th>Devolución</th></tr></thead><tbody>${list.map(r=>`<tr data-student="${r.id}"><td>${esc(r.name)}</td><td>${esc(r.document)}</td><td class="current-grade026">—</td><td><input aria-label="Nota de ${esc(r.name)}" class="grade-value024" inputmode="decimal" maxlength="60"></td><td><input type="checkbox" class="grade-clear027" aria-label="Eliminar nota de ${esc(r.name)}"></td><td><input aria-label="Devolución de ${esc(r.name)}" class="grade-notes024" maxlength="1000"></td></tr>`).join('')}</tbody></table></div>`;
}
function gradeMap024(){
 const box=$('#gradeMap024'),rows=gradeImportState.fileRows,header=rows[0]||[],opts=header.map((x,i)=>[i,'Columna '+(i+1)+' · '+String(x||'Sin título')]);
 const detect=(words)=>header.findIndex(x=>words.some(w=>norm024(x).includes(w)));
 const uid=detect(['dni','document','alumno','estudiante','nombre','matricula','legajo','id']),mark=detect(['nota','calificacion','promedio','grade']),notes=detect(['devolucion','observacion','comentario']);
 box.innerHTML=check('firstHeader024','La primera fila contiene encabezados',true)+select('matchCol024','Identificador',opts,uid>=0?uid:0)+select('gradeCol024','Calificación',opts,mark>=0?mark:Math.min(1,opts.length-1))+select('notesCol024','Devolución',[['','Sin devolución'],...opts],notes>=0?notes:'');box.onchange=gradeMatch024;
}
function gradeMatch024(){
 const st=gradeImportState,form=$('#editForm');if(!st.fileRows.length||!form.elements.matchCol024)return;
 const rows=st.fileRows.slice(form.elements.firstHeader024.checked?1:0),idCol=Number(form.elements.matchCol024.value),gradeCol=Number(form.elements.gradeCol024.value),noteCol=form.elements.notesCol024.value,used=new Set();let items=[],bad=[];
 if(idCol===gradeCol){st.items=[];st.bad=[{row:0,reason:'Las columnas de alumno y nota deben ser diferentes.'}];$('#gradeRows024').textContent=st.bad[0].reason;return;}
 rows.forEach((r,i)=>{const key=norm024(r[idCol]),mark=String(r[gradeCol]??'').trim();if(!key&&!mark)return;const matches=st.roster.filter(s=>[s.id,s.document,s.name].some(v=>norm024(v)===key));if(matches.length!==1||used.has(matches[0]?.id)){bad.push({row:i+1,key:r[idCol],reason:matches.length!==1?'Sin coincidencia única':'Alumno repetido'});return}let grade;try{grade=gradeValue027(mark)}catch(e){bad.push({row:i+1,key:r[idCol],reason:e.message});return}used.add(matches[0].id);items.push({student_id:matches[0].id,name:matches[0].name,grade,notes:noteCol===''?'':String(r[Number(noteCol)]??'')})});
 st.items=items;st.bad=bad;
 $('#gradeRows024').innerHTML=`<p><strong>${items.length} coincidencias válidas · ${bad.length} filas pendientes</strong></p><div class="tablewrap grade-grid024"><table><thead><tr><th>Alumno / fila</th><th>Nota o incidencia</th></tr></thead><tbody>${items.map(x=>'<tr><td>'+esc(x.name)+'</td><td>'+esc(x.grade===null?'Eliminar (vacía o cero)':gradeFmt027(x.grade))+'</td></tr>').join('')}${bad.map(x=>'<tr><td>'+esc(x.key||'Fila '+x.row)+'</td><td>'+esc(x.reason)+'</td></tr>').join('')}</tbody></table></div>`;
}
function gradePayload024(){
 const f=$('#editForm');if(!f.reportValidity()||!f.elements.course_id.value)throw Error('Completá materia, período y evaluación.');
 let items=gradeImportState.mode?gradeImportState.items:[...$('#gradeRows024').querySelectorAll('[data-student]')].filter(tr=>tr.querySelector('.grade-clear027')?.checked||tr.querySelector('.grade-value024').value.trim()!=='').map(tr=>({student_id:Number(tr.dataset.student),grade:tr.querySelector('.grade-clear027')?.checked?null:gradeValue027(tr.querySelector('.grade-value024').value),notes:tr.querySelector('.grade-notes024').value}));
 if(gradeImportState.mode&&gradeImportState.bad?.length)throw Error('Corregí las filas sin coincidencia o duplicadas antes de importar.');if(!items.length)throw Error('No hay notas para guardar.');
 return {course_id:Number(f.elements.course_id.value),period:f.elements.period.value,category:f.elements.category.value,concept:f.elements.concept.value,published:f.elements.published.checked,replace:f.elements.replace.checked,items:items.map(({student_id,grade,notes})=>({student_id,grade,notes}))};
}
function dl024(blob,name){const u=URL.createObjectURL(blob),a=document.createElement('a');a.href=u;a.download=name;a.click();setTimeout(()=>URL.revokeObjectURL(u),1000)}
function exportMatrix024(){const m=state.modules[route],keys=Object.keys(m.fields),d=filteredRows();return {title:m.title,header:['ID',...keys.map(k=>m.fields[k].split('|')[0])],records:d.map(r=>[r.id,...keys.map(k=>fieldText024(k,r.data[k],m.fields[k]))]),org:tenant()?.name||'SENUBIA',user:state.user.name,date:new Intl.DateTimeFormat('es-AR',{dateStyle:'short',timeStyle:'short',timeZone:'America/Argentina/Tucuman'}).format(new Date())}}
function xlsx024(matrix){
 const enc=new TextEncoder(),bytes=s=>enc.encode(s),xml=s=>esc(String(s??'').replace(/[\x00-\x08\x0B\x0C\x0E-\x1F]/g,'')),col=n=>{let s='';for(n++;n;n=Math.floor((n-1)/26))s=String.fromCharCode(65+(n-1)%26)+s;return s};
 const sheet='<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'+matrix.map((row,i)=>`<row r="${i+1}">${row.map((v,j)=>`<c r="${col(j)}${i+1}" t="inlineStr"><is><t xml:space="preserve">${xml(v)}</t></is></c>`).join('')}</row>`).join('')+'</sheetData></worksheet>';
 const files={'[Content_Types].xml':'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>','_rels/.rels':'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>','xl/workbook.xml':'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="SENUBIA" sheetId="1" r:id="rId1"/></sheets></workbook>','xl/_rels/workbook.xml.rels':'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>','xl/worksheets/sheet1.xml':sheet};
 const crc=b=>{let c=0xffffffff;for(const v of b){c^=v;for(let i=0;i<8;i++)c=(c>>>1)^((c&1)?0xedb88320:0)}return(c^0xffffffff)>>>0},parts=[],central=[];let offset=0;
 const head=(len)=>{const a=new Uint8Array(len),d=new DataView(a.buffer);return[a,(i,v)=>d.setUint16(i,v,true),(i,v)=>d.setUint32(i,v,true)]};
 for(const [name,value] of Object.entries(files)){const n=bytes(name),b=bytes(value),c=crc(b),[h,u16,u32]=head(30);u32(0,0x04034b50);u16(4,20);u32(14,c);u32(18,b.length);u32(22,b.length);u16(26,n.length);parts.push(h,n,b);const [ce,s16,s32]=head(46);s32(0,0x02014b50);s16(4,20);s16(6,20);s32(16,c);s32(20,b.length);s32(24,b.length);s16(28,n.length);s32(42,offset);central.push(ce,n);offset+=h.length+n.length+b.length;}
 const [end,e16,e32]=head(22);e32(0,0x06054b50);e16(8,Object.keys(files).length);e16(10,Object.keys(files).length);e32(12,central.reduce((a,b)=>a+b.length,0));e32(16,offset);return new Blob([...parts,...central,end],{type:'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'});
}
exportRows=function(){const d=exportMatrix024();if(!d.records.length)return toast('No hay registros para exportar.');showModal('Exportar planilla',`<p>${d.records.length} registros de la vista filtrada.</p><div class="actions">${button('CSV','exportFormat024','csv','secondary','download')}${button('Excel (.xlsx)','exportFormat024','xlsx','secondary','download')}${button('PDF / Imprimir','exportFormat024','pdf','primary','download')}</div>`)};
function exportFormat024(fmt){
 const d=exportMatrix024(),meta=[[d.org],[d.title],['Fecha y hora (Tucumán)',d.date],['Solicitante',d.user],[]],matrix=[...meta,d.header,...d.records],name='SENUBIA_'+route;
 if(fmt==='csv'){const safe=v=>{let s=String(v??'');if(/^[=+\-@\t\r]/.test(s))s="'"+s;return '"'+s.replaceAll('"','""')+'"'};dl024(new Blob(['\uFEFF'+matrix.map(row=>row.map(safe).join(';')).join('\r\n')],{type:'text/csv;charset=utf-8'}),name+'.csv')}
 if(fmt==='xlsx')dl024(xlsx024(matrix),name+'.xlsx');
 if(fmt==='pdf'){const w=window.open('','_blank');if(!w)return toast('Permití ventanas emergentes para imprimir.',true);const logo=new URL('./brand.php?kind=logo&tenant='+Number(state.tenant_id||0),document.baseURI).href;w.document.write(`<!doctype html><html lang="es"><head><meta charset="utf-8"><title>${esc(d.title)} — SENUBIA</title><style>@page{size:A4 landscape;margin:12mm}body{font:12px Arial;color:#153b54}header{display:flex;align-items:center;gap:16px;border-bottom:2px solid #075d91;margin-bottom:12px}img{max-width:95px;max-height:65px}h1{font-size:22px;margin:0}table{border-collapse:collapse;width:100%;font-size:10px}thead{display:table-header-group}th,td{border:1px solid #bccbd3;padding:5px;text-align:left;overflow-wrap:anywhere}th{background:#e5f0f7}tr{break-inside:avoid}p{margin:5px 0}</style></head><body><header><img src="${esc(logo)}" alt="Logo"><div><h1>${esc(d.org)} · ${esc(d.title)}</h1><p>Fecha y hora: ${esc(d.date)} · Usuario solicitante: ${esc(d.user)}</p></div></header><table><thead><tr>${d.header.map(v=>'<th>'+esc(v)+'</th>').join('')}</tr></thead><tbody>${d.records.map(r=>'<tr>'+r.map(v=>'<td>'+esc(v)+'</td>').join('')+'</tr>').join('')}</tbody></table></body></html>`);w.document.close();setTimeout(()=>{w.focus();w.print()},600)}
}
// Controles homogéneos para tablas de módulos especializados que ya tienen sus filas en memoria.
function decorateTables024(){
 document.querySelectorAll('#content .tablewrap').forEach(w=>{
  if(w.closest('#sheet028')||w.closest('#resourceTable')||w.dataset.enhanced024||w.closest('.grade-grid024')||route==='audit')return;
  const table=w.querySelector('table'),body=table?.tBodies[0];if(!body)return;
  w.dataset.enhanced024='1';const all=[...body.rows],controls=[];let pg=1,size=25,q='';
  const render=()=>{const matches=all.filter(r=>norm024(r.textContent).includes(norm024(q))),max=Math.max(1,Math.ceil(matches.length/size));pg=Math.max(1,Math.min(pg,max));all.forEach(r=>r.hidden=true);matches.slice((pg-1)*size,pg*size).forEach(r=>r.hidden=false);controls.forEach(c=>{c.querySelector('.count024').textContent=matches.length+' registros · Página '+pg+' de '+max;c.querySelector('select').value=size;c.querySelector('.prev024').disabled=pg===1;c.querySelector('.next024').disabled=pg===max;const inp=c.querySelector('input');if(inp!==document.activeElement)inp.value=q})};
  for(const pos of ['before','after']){const c=document.createElement('div');c.className='pager pager024 generic024';c.innerHTML=`<input type="search" placeholder="Buscar registros" aria-label="Buscar registros"><span class="count024"></span><div class="actions"><label>Mostrar <select aria-label="Registros por página">${sizes024.map(n=>'<option>'+n+'</option>').join('')}</select></label><button type="button" class="row-action prev024" aria-label="Anterior">${icon('left')} Anterior</button><button type="button" class="row-action next024" aria-label="Siguiente">Siguiente ${icon('right')}</button></div>`;w[pos](c);controls.push(c);c.querySelector('input').oninput=e=>{q=e.target.value;pg=1;render()};c.querySelector('select').onchange=e=>{size=Number(e.target.value);pg=1;render()};c.querySelector('.prev024').onclick=()=>{pg--;render()};c.querySelector('.next024').onclick=()=>{pg++;render()}}
  const headers=[...table.tHead?.rows[0]?.cells||[]],idx0=headers.findIndex(x=>norm024(x.textContent)==='acciones'),idx=idx0>=0?idx0:(headers.length&&all.some(r=>r.cells[headers.length-1]?.querySelector('button[data-cmd]'))?headers.length-1:-1);if(idx>=0&&headers[idx]&&!headers[idx].textContent.trim())headers[idx].textContent='Acciones';if(idx>=0)all.forEach(r=>{const cell=r.cells[idx];if(!cell)return;cell.classList.add('row-actions');cell.querySelectorAll('button').forEach(b=>{const text=b.textContent.trim();b.classList.add('row-action');b.title=text;b.setAttribute('aria-label',text);if(!b.querySelector('svg'))b.insertAdjacentHTML('afterbegin',icon(/edit/i.test(text)?'edit':/elimin/i.test(text)?'trash':/descarg/i.test(text)?'download':/ver/i.test(text)?'info':'check'))})});render();
 });
}
new MutationObserver(()=>decorateTables024()).observe($('#root'),{childList:true,subtree:true});
document.addEventListener('click',async e=>{const b=e.target.closest('[data-cmd]');if(!b)return;const a=b.dataset.arg;try{switch(b.dataset.cmd){case'gradeGrid024':await gradeDialog024(false);break;case'gradeImport024':await gradeDialog024(true);break;case'clearGrade024':academicFilters={};document.querySelectorAll('select[name^=filter_]').forEach(s=>s.value='');page=1;renderResourceTable();break;case'exportFormat024':exportFormat024(a);break;case'delete024':{const r=rows.find(x=>String(x.id)===String(a));if(!r)return;showModal('Eliminar registro','<p>Esta acción elimina el registro seleccionado y respeta las referencias existentes.</p>',async()=>{await api('delete',{id:r.id,rev:r.rev});toast('Registro eliminado');await go(route)},'Eliminar');break;}}}catch(err){toast(err.message,true)}});

// SENUBIA 0.2.6: libreta docente, calendario oficial y avisos.
let gradeTab026='official',gradeYear026='',gradeLevel026='',payYear026='',payMonth026='',gradeWindows026={windows:[],periods:[],server_now:0},gradeClockOffset026=0;
const category026=d=>d.category==='Actitudes'?'Aptitudes':d.category==='Trabajo práctico'?'Trabajos Prácticos':d.category||'Oficial';
const time026=t=>new Intl.DateTimeFormat('es-AR',{dateStyle:'short',timeStyle:'short',timeZone:'America/Argentina/Tucuman'}).format(new Date(Number(t)*1000));
const local026=t=>{const d=new Date(Number(t)*1000-3*3600000);return d.toISOString().slice(0,16)};
const now026=()=>Math.floor(Date.now()/1000)+gradeClockOffset026;
function status026(w){
 const now=now026(),left=Number(w.closes_at)-now,start=Number(w.opens_at)-now;
 if(!Number(w.enabled))return ['Deshabilitado','closed',0];
 if(start>0)return ['Apertura programada','scheduled',start];
 if(left<=0)return ['Vencido','closed',0];
 return ['Carga habilitada',left<=86400?'red':left<=259200?'yellow':'green',left];
}
function countdown026(seconds){const n=Math.max(0,seconds),days=Math.floor(n/86400),h=Math.floor(n/3600)%24,m=Math.floor(n/60)%60,s=n%60;return (days?days+' d ':'')+[h,m,s].map(x=>String(x).padStart(2,'0')).join(':')}
function windowCard026(w){
 const st=status026(w),c=(reference.course||[]).find(x=>Number(x.id)===Number(w.course_id));
 return '<article class="grade-window026 '+st[1]+'"><div><strong>'+esc(w.period)+' · '+esc(w.school_year)+'</strong><p>'+esc(c?c.data.name+' · '+c.data.subject:w.course_id?'Materia #'+w.course_id:'Todas las materias del ciclo')+'</p><small>Desde '+esc(time026(w.opens_at))+' · hasta '+esc(time026(w.closes_at))+'</small></div><div class="window-clock026" data-window="'+Number(w.id)+'"><strong>'+esc(st[0])+'</strong><span>'+countdown026(st[2])+'</span></div>'+(gradeWindows026.manager?action024('Editar','gradeWindowEdit026',w.id,'edit'):'')+'</article>';
}
function paintWindows026(){const el=$('#gradeWindows026');if(!el)return;const visible=gradeWindows026.windows.filter(w=>(!gradeYear026||w.school_year===gradeYear026));el.innerHTML=visible.map(windowCard026).join('')||'<p class="page-note">No hay ventanas oficiales programadas para este ciclo. La carga docente oficial permanece cerrada.</p>'}
function refreshGradeClocks026(){document.querySelectorAll('.window-clock026').forEach(el=>{const w=gradeWindows026.windows.find(w=>Number(w.id)===Number(el.dataset.window));if(!w)return;const st=status026(w);el.querySelector('strong').textContent=st[0];el.querySelector('span').textContent=countdown026(st[2]);const parent=el.closest('.grade-window026');if(parent)parent.className='grade-window026 '+st[1]});if($('#gradeClock026')&&$('#editForm')?.elements.category)gradeDialogAccess026($('#editForm'))}
setInterval(refreshGradeClocks026,1000);
function gradeDialogAccess026(f){
 const official=f.elements.category.value==='Oficial',course=(reference.course||[]).find(c=>String(c.id)===f.elements.course_id.value),p=f.elements.period.value;
 f.elements.concept.closest('label').hidden=official;f.elements.concept.required=!official;
 const annual=official&&['Recuperación Diciembre','Recuperación Febrero'].includes(p);f.elements.annualComponent027.closest('label').hidden=!annual;if(official)f.elements.concept.value=annual?f.elements.annualComponent027.value:(p.startsWith('Recuperación')?'Nota de recuperación':'Nota trimestral');
 f.elements.published.closest('label').hidden=!official;if(!official)f.elements.published.checked=false;
 const applicable=gradeWindows026.windows.filter(w=>course&&w.school_year===String(course.data.year)&&w.period===p&&(!w.course_id||Number(w.course_id)===Number(course.id)));
 const w=applicable.find(w=>['red','yellow','green'].includes(status026(w)[1]))||applicable.find(w=>status026(w)[1]==='scheduled')||applicable[0];
 const allowed=!!(w&&['red','yellow','green'].includes(status026(w)[1]));
 const el=$('#gradeClock026');if(el){if(!official&&!w)el.innerHTML='<p class="page-note">Libreta privada. La carga requiere un trimestre habilitado.</p>';else if(w){const st=status026(w);el.innerHTML='<div class="grade-window026 '+st[1]+'"><strong>'+esc(st[0])+' · '+countdown026(st[2])+'</strong><span>Vence '+esc(time026(w.closes_at))+'</span></div>'}else el.innerHTML='<p class="page-note">No hay una ventana oficial habilitada para esta materia y período.</p>'}
 $('#modalOK').disabled=!allowed;$('#gradePreview024').disabled=!allowed;
}
const priorResource026=resourcePage;
resourcePage=async function(kind){
 await priorResource026(kind);
 const tools=$('.tabletools');if(!tools)return;
 if(kind==='grade'){
  const courses=reference.course||[],years=[...new Set(courses.map(c=>String(c.data.year||'')).filter(Boolean))].sort().reverse(),levels=[...new Set(courses.map(c=>c.data.level).filter(Boolean))];
  if(!years.includes(gradeYear026))gradeYear026=years[0]||'';
  gradeLevel026='';
  const staff=has('admin','secretary','director','teacher');if(!staff)gradeTab026='official';
  if(staff){gradeWindows026=await api('grade_windows');gradeClockOffset026=gradeWindows026.server_now-Math.floor(Date.now()/1000);}
  tools.insertAdjacentHTML('beforebegin','<div class="grade-nav026"><div class="actions"><button type="button" class="primary" id="official026">Calificaciones oficiales</button>'+(staff?'<button type="button" class="secondary" id="internal026">Libreta docente</button>':'')+'</div><div class="filters024">'+select('gradeYear026','Ciclo lectivo',[['','Todos'],...years.map(x=>[x,x])],gradeYear026)+select('gradeLevel026','Nivel',[['','Todos'],...levels.map(x=>[x,x])])+'</div>'+(staff?'<section id="periodsPanel026"><div class="actions"><h3>Períodos de carga oficial</h3>'+(gradeWindows026.manager?button('Habilitar período','gradeWindowNew026','','primary','plus'):'')+'</div><div id="gradeWindows026"></div></section>':'')+'</div>');
  const sync=()=>{page=1;$('#official026').className=gradeTab026==='official'?'primary':'secondary';if($('#internal026'))$('#internal026').className=gradeTab026==='internal'?'primary':'secondary';if($('#periodsPanel026'))$('#periodsPanel026').hidden=gradeTab026==='internal';paintWindows026();renderResourceTable()};
  $('#official026').onclick=()=>{gradeTab026='official';sync()};if($('#internal026'))$('#internal026').onclick=()=>{gradeTab026='internal';sync()};
  document.querySelector('[name="gradeYear026"]').onchange=e=>{gradeYear026=e.target.value;sync()};document.querySelector('[name="gradeLevel026"]').onchange=e=>{gradeLevel026=e.target.value;sync()};
  if(staff)tools.insertAdjacentHTML('beforeend',button('Planilla anual por materia','gradeAnnual026','','secondary','info'));
  sync();
 }
 if(kind==='payslip'){
  payYear026='';payMonth026='';const years=[...new Set(rows.map(r=>payPeriod026(r.data.period)[0]).filter(Boolean))].sort().reverse();
  tools.insertAdjacentHTML('afterend','<div class="filters024">'+select('payYear026','Año',[['','Todos'],...years.map(x=>[x,x])])+select('payMonth026','Mes',[['','Todos'],...Array.from({length:12},(_,i)=>[String(i+1).padStart(2,'0'),new Intl.DateTimeFormat('es-AR',{month:'long',timeZone:'UTC'}).format(new Date(Date.UTC(2020,i,1)))])])+'</div>');
  document.querySelector('[name="payYear026"]').onchange=e=>{payYear026=e.target.value;page=1;renderResourceTable()};document.querySelector('[name="payMonth026"]').onchange=e=>{payMonth026=e.target.value;page=1;renderResourceTable()};
 }
};
function payPeriod026(p){const v=String(p||''),a=v.match(/\b(\d{4})[-/](\d{1,2})\b/),b=v.match(/\b(\d{1,2})[-/](\d{4})\b/);return a?[a[1],a[2].padStart(2,'0')]:b?[b[2],b[1].padStart(2,'0')]:[v.match(/\b\d{4}\b/)?.[0]||'','']}
const priorFiltered026=filteredRows;
filteredRows=function(){let result=priorFiltered026();if(route==='grade')result=result.filter(r=>{const c=(reference.course||[]).find(x=>Number(x.id)===Number(r.data.course_id));return (gradeTab026==='official'?category026(r.data)==='Oficial':category026(r.data)!=='Oficial')&&(!gradeYear026||String(c?.data.year)===gradeYear026)&&(!gradeLevel026||c?.data.level===gradeLevel026)});if(route==='payslip')result=result.filter(r=>{const [y,m]=payPeriod026(r.data.period);return (!payYear026||payYear026===y)&&(!payMonth026||payMonth026===m)});return result};
function gradeWindowEdit026(id){
 const w=gradeWindows026.windows.find(x=>Number(x.id)===Number(id)),courses=reference.course||[],year=w?.school_year||gradeYear026||String(new Date().getFullYear()),now=now026();
 showModal(w?'Modificar período oficial':'Habilitar período oficial','<form id="editForm">'+field('school_year','Ciclo lectivo',year,'number',true)+select('course_id','Alcance',[['','Todas las materias del ciclo'],...courses.map(c=>[c.id,c.data.year+' · '+c.data.name+' · '+c.data.subject])],w?.course_id||'')+select('period','Período',gradeWindows026.periods.map(p=>[p,p]),w?.period||'')+field('opens_at','Apertura (Argentina)',local026(w?.opens_at||now),'datetime-local',true)+field('closes_at','Vencimiento (Argentina)',local026(w?.closes_at||now+7*86400),'datetime-local',true)+check('enabled','Habilitado',w?!!Number(w.enabled):true)+'<p class="page-note">Los docentes reciben avisos en SENUBIA y por correo si el SMTP está configurado. Los horarios son de Tucumán.</p></form>',async()=>{const v=formValues();await api('grade_windows',{...v,id:w?.id,revision:w?.revision});toast('Período guardado');await go('grade')});
}
function gradeAnnual026(){
 const courses=(reference.course||[]).filter(c=>!gradeYear026||String(c.data.year)===gradeYear026);
 if(!courses.length)return toast('No hay materias para el ciclo seleccionado.',true);
 showModal('Planilla oficial anual',select('annualCourse026','Curso y materia',courses.map(c=>[c.id,c.data.year+' · '+c.data.name+' · '+c.data.subject]))+'<div id="annualRows026"></div><button class="secondary" type="button" id="annualXlsx026">'+icon('download')+' Exportar Excel</button>');
 let matrix=[];const draw=async()=>{const course=Number(document.querySelector('[name="annualCourse026"]').value),rs=rows.filter(r=>Number(r.data.course_id)===course&&category026(r.data)==='Oficial'),periods=gradeWindows026.periods;
 let ids=[...new Set(rs.map(r=>Number(r.data.student_id)))];let roster=[];if(canWrite('grade'))try{roster=await api('grade_roster',null,{course_id:course});ids=[...new Set([...ids,...roster.map(r=>Number(r.id))])]}catch{}
 const names=ids.map(id=>({id,name:roster.find(r=>Number(r.id)===id)?.name||refName024('student',id)})).sort((a,b)=>String(a.name).localeCompare(String(b.name),'es'));
 matrix=[['Alumno',...periods,'Otras notas históricas'],...names.map(s=>[s.name,...periods.map(p=>rs.filter(r=>Number(r.data.student_id)===s.id&&r.data.period===p).map(r=>r.data.grade).join(' / ')),rs.filter(r=>Number(r.data.student_id)===s.id&&!periods.includes(r.data.period)).map(r=>r.data.period+': '+r.data.grade).join(' · ')])];
 $('#annualRows026').innerHTML='<div class="tablewrap grade-grid024"><table><thead><tr>'+matrix[0].map(x=>'<th>'+esc(x)+'</th>').join('')+'</tr></thead><tbody>'+matrix.slice(1).map(row=>'<tr>'+row.map(x=>'<td>'+esc(x)+'</td>').join('')+'</tr>').join('')+'</tbody></table></div>'};
 document.querySelector('[name="annualCourse026"]').onchange=draw;$('#annualXlsx026').onclick=()=>{if(matrix.length)dl024(xlsx024([[tenant()?.name||'SENUBIA'],['Planilla oficial anual'],[time026(now026()),state.user.name],[],...matrix]),'SENUBIA_planilla_oficial.xlsx')};draw();
}
document.addEventListener('click',e=>{const b=e.target.closest('[data-cmd]');if(!b)return;switch(b.dataset.cmd){case'gradeWindowNew026':gradeWindowEdit026(0);break;case'gradeWindowEdit026':gradeWindowEdit026(b.dataset.arg);break;case'gradeAnnual026':gradeAnnual026();break}});
$('#modal').addEventListener('close',()=>{$('#modalOK').disabled=false});

function gradeCurrent026(){const f=$('#editForm');if(!f?.elements.category)return;const cat=f.elements.category.value,p=f.elements.period.value,course=Number(f.elements.course_id.value);const raw=f.elements.concept.value.trim(),concept=cat==='Oficial'?(p.startsWith('Recuperación')?'Nota de recuperación':'Nota trimestral'):(raw.startsWith(cat+' · ')?raw:cat+' · '+raw);document.querySelectorAll('#gradeRows024 [data-student]').forEach(tr=>{const old=rows.find(r=>Number(r.data.course_id)===course&&Number(r.data.student_id)===Number(tr.dataset.student)&&r.data.period===p&&r.data.concept===concept&&category026(r.data)===cat);const cell=tr.querySelector('.current-grade026');if(cell)cell.textContent=old?.data.grade||'—';});}
gradeAnnual026=function(){
 const courses=(reference.course||[]).filter(c=>(has('admin','secretary')||Number(c.data.teacher_id)===Number(state.user.id))&&(!gradeYear026||String(c.data.year)===gradeYear026));
 if(!courses.length)return toast('No hay materias asignadas.',true);
 showModal('Planilla anual por materia',select('course028','Materia',courses.map(c=>[c.id,c.data.year+' · '+c.data.name+' · '+c.data.subject]))+'<p>Los promedios se calculan desde la Libreta Docente. Seleccioná una celda de recuperación para editarla.</p><div id="matrix028"></div><button type="button" id="export028">Exportar Excel</button>');
 const course=()=>Number(document.querySelector('[name=course028]').value);let data=[],seq=0;
 const heads=['Aptitudes','Responsabilidades','Trabajos Prácticos','Nota trimestre','Recuperación','Definitiva'];
 const labels=[...Array.from({length:3},(_,i)=>heads.map(h=>(i+1)+'° '+h)).flat(),'Dic. oral','Dic. escrita','Dic. promedio','Feb. oral','Feb. escrita','Feb. promedio','Promedio final'];
 const edit=(i)=>i<18&&i%6===3?[(Math.floor(i/6)+1)+'° Trimestre','Nota trimestral']:i<18&&i%6===4?['Recuperación '+(Math.floor(i/6)+1)+'° Trimestre','Nota de recuperación']:([18,19,21,22].includes(i)?['Recuperación '+(i<21?'Diciembre':'Febrero'),i%3===0?'Oral':'Escrita']:null);
 const color=v=>v===null?'inherit':v<4?'#dc2626':v<6?'#16a34a':'#2563eb';
 const draw=async()=>{const n=++seq;try{const result=await api('grade_matrix028',null,{course_id:course()});if(n!==seq||!$('#matrix028'))return;data=result;
 $('#matrix028').innerHTML='<div class="tablewrap"><table style="min-width:1900px"><thead><tr><th rowspan="2">Alumno</th><th rowspan="2">Matrícula / DNI</th>'+[1,2,3].map(i=>'<th colspan="6">'+i+'° Trimestre</th>').join('')+'<th colspan="3">Diciembre</th><th colspan="3">Febrero</th><th rowspan="2">Promedio final</th></tr><tr>'+[...heads,...heads,...heads,'Oral','Escrita','Promedio','Oral','Escrita','Promedio'].map(h=>'<th>'+h+'</th>').join('')+'</tr></thead><tbody>'+data.map(s=>'<tr><td style="position:sticky;left:0;background:var(--surface,#fff);color:#334155">'+esc(s.name)+'</td><td>'+esc(s.document)+'</td>'+s.cells.map((v,i)=>'<td style="color:'+color(v)+';font-weight:600">'+(edit(i)&&canWrite('grade')?'<button type="button" data-s="'+s.id+'" data-i="'+i+'" style="color:'+color(v)+'">'+(v??'—')+'</button>':gradeFmt027(v))+'</td>').join('')+'</tr>').join('')+'</tbody></table></div>';
 $('#matrix028').querySelectorAll('[data-i]').forEach(b=>b.onclick=async()=>{const s=data.find(x=>x.id===Number(b.dataset.s)),[period,concept]=edit(Number(b.dataset.i));const old=s.records.find(r=>r.period===period&&r.concept===concept&&r.category==='Oficial');const v=prompt('Nota de '+s.name+' · '+period+' · '+concept,old?.grade??'');if(v===null)return;try{await api('grade_matrix028',{course_id:course(),student_id:s.id,period,concept,category:'Oficial',grade:gradeValue027(v),id:old?.id||0,rev:old?.rev||0});await draw()}catch(e){toast(e.message,true)}});
 }catch(e){if($('#matrix028'))$('#matrix028').textContent=e.message}};
 document.querySelector('[name=course028]').onchange=draw;$('#export028').onclick=()=>dl024(xlsx024([['Alumno','Matrícula / DNI',...labels],...data.map(s=>[s.name,s.document,...s.cells.map(v=>v??'')])]),'SENUBIA_planilla_anual.xlsx');draw();
};
const beforeGrade028=resourcePage;
resourcePage=async function(kind){
 if(kind!=='grade'||!has('teacher','admin','secretary')||!canWrite('grade'))return beforeGrade028(kind);
 await loadReferences(kind);
 gradeWindows026=await api('grade_windows');gradeClockOffset026=gradeWindows026.server_now-Math.floor(Date.now()/1000);
 const courses=(reference.course||[]).filter(c=>has('admin','secretary')||Number(c.data.teacher_id)===Number(state.user.id));
 const cats=['Aptitudes','Responsabilidades','Trabajos Prácticos'],heads=[...cats,'Examen Trimestral','Recuperación','Nota Definitiva'];
 const selected=new Set();let data=[],mode='official',pg=1,size=25,seq=0,busy=false;
 const subjects=[...new Set(courses.map(c=>c.data.subject))].sort();
 $('#content').innerHTML=heading('Calificaciones','Seleccioná materia y curso','')+'<section class="panel"><div class="filters024" style="justify-content:flex-end">'+select('subject028','Materia',[['','Seleccionar…'],...subjects.map(s=>[s,s])])+select('class028','Curso y división',[['','Seleccionar…']])+'</div><div class="actions"><button id="official028" class="primary">Calificaciones oficiales</button><button id="notebook028" class="secondary">Libreta docente</button></div><div id="studentWrap0218" hidden style="margin:12px 0"><label for="student0218">Alumno</label><select id="student0218" style="width:100%;max-width:100%"><option value="">Todos los alumnos</option></select></div><div class="tabletools"><input id="find028" type="search" placeholder="Buscar alumno o matrícula"><button id="import028">Importar</button><button id="export028">Exportar</button><button id="bulk028">Edición masiva</button><span id="selected028"></span><div hidden><button id="csv028">CSV</button><button id="excel028">Excel</button><button id="pdf028">PDF</button></div></div><div id="teacherWindows0211" aria-label="Ventanas de carga de notas" hidden></div><div id="status028" role="status"></div><div id="sheet028"></div></section>';
 const subject=document.querySelector('[name=subject028]'),course=document.querySelector('[name=class028]'),box=$('#sheet028'),status=$('#status028');
 const edit=i=>i<18&&i%6===3?[(Math.floor(i/6)+1)+'° Trimestre','Nota trimestral']:i<18&&i%6===4?['Recuperación '+(Math.floor(i/6)+1)+'° Trimestre','Nota de recuperación']:([18,19,21,22].includes(i)?['Recuperación '+(i<21?'Diciembre':'Febrero'),i%3===0?'Oral':'Escrita']:null);
 const labels=['Alumno','Matrícula',...Array.from({length:3},(_,i)=>heads.map(h=>(i+1)+'° '+h)).flat(),'Dic. oral','Dic. escrita','Dic. promedio','Feb. oral','Feb. escrita','Feb. promedio','Promedio final'];
 const pupil=$('#student0218');
 const filtered=()=>data.filter(s=>(!pupil.value||String(s.id)===pupil.value)&&norm024(s.name+' '+s.id+' '+s.document).includes(norm024($('#find028').value)));
 const csvCell027=v=>{let x=String(v??'');if(typeof v==='string'&&/^\s*[=+\-@]/.test(x))x="'"+x;return '"'+x.replace(/"/g,'""')+'"'};
 const matrix=()=>mode==='official'?[labels,...filtered().map(s=>[s.name,s.legajo||s.id,...s.cells.map(v=>v??'')])]:[['Alumno','Matrícula',...Array.from({length:3},(_,i)=>cats.map(c=>(i+1)+'° '+c)).flat(),'Actividades'],...filtered().map(s=>[s.name,s.legajo||s.id,...[0,6,12].flatMap(i=>s.cells.slice(i,i+3).map(v=>v??'')),s.records.filter(r=>cats.includes(r.category)).map(r=>r.period+' · '+r.category+' · '+gradeActivity027(r,r.category)+': '+gradeFmt027(r.grade)).join(' | ')])];
 const color=v=>v===null?'inherit':v<4?'#ef4444':v<6?'#22a06b':'#3182ce';
 const allowed=p=>gradeWindows026.windows.some(w=>w.period===p&&String(w.school_year)===String(courses.find(c=>String(c.id)===course.value)?.data.year)&&(!w.course_id||String(w.course_id)===course.value)&&Number(w.enabled)&&Number(w.opens_at)<=now026()&&Number(w.closes_at)>now026());
 const eligible=(s,i)=>{const e=edit(i);return !!e&&(e[0].startsWith('Recuperación')?s.eligible?.[e[0]]===true:true)};
 const save=async(s,period,category,concept,value,old)=>{if(busy)throw Error('Ya hay una operación en curso.');busy=true;const cid=Number(course.value);try{const result=await api('grade_matrix028',{course_id:cid,student_id:s.id,period,category,concept,grade:gradeValue027(value),id:old?.id||0,rev:old?.rev||0,published:category==='Oficial'});if(Number(course.value)===cid){data=result;status.textContent=gradeValue027(value)===null?'Nota eliminada':'Nota guardada';render()}}catch(e){if(Number(course.value)===cid){status.textContent=e.message;render()}throw e}finally{busy=false}};
 function paintTeacherWindows(){
 const el=$('#teacherWindows0211');if(!el)return;
 el.hidden=!course.value&&!gradeWindows026.manager;
 if(el.hidden){el.innerHTML='';return}
 const c=courses.find(x=>String(x.id)===course.value);
 const ws=gradeWindows026.windows.filter(w=>(!c||String(w.school_year)===String(c.data.year)&&(!w.course_id||String(w.course_id)===course.value))&&Number(w.enabled)&&(mode==='official'||!w.period.startsWith('Recuperación')));
 const active=ws.filter(w=>Number(w.opens_at)<=now026()&&Number(w.closes_at)>now026());
 const visible=gradeWindows026.manager?gradeWindows026.windows.filter(w=>(!c||String(w.school_year)===String(c.data.year)&&(!w.course_id||String(w.course_id)===course.value))&&(mode==='official'||!w.period.startsWith('Recuperación'))):active.length?active:ws.filter(w=>Number(w.opens_at)>now026());
 el.innerHTML='<div class="actions"><h3>Períodos de carga · hora Argentina</h3>'+(gradeWindows026.manager?button('Habilitar período','gradeWindowNew026','','primary','plus'):'')+'</div>'+(visible.length?visible.map(windowCard026).join(''):'<p>La carga está cerrada. Consultá a Secretaría.</p>');
 }
 const currentSignature027=()=>gradeWindows026.windows.map(w=>w.id+':'+(Number(w.enabled)&&Number(w.opens_at)<=now026()&&Number(w.closes_at)>now026())).join('|');
 let windowSignature=currentSignature027();
 const timer=setInterval(()=>{
 if(!box.isConnected){clearInterval(timer);return}
 const signature=currentSignature027();
 if(signature!==windowSignature){windowSignature=signature;if(!busy)render();}
 box.querySelectorAll('[data-i]').forEach(el=>{const e=edit(Number(el.dataset.i));if(e)el.disabled=!allowed(e[0]);});
 },1000);
 function render(){
 $('#studentWrap0218').hidden=!course.value;
 const previous=pupil.value; pupil.innerHTML='<option value="">Todos los alumnos</option>'+data.slice().sort((a,b)=>a.name.localeCompare(b.name,'es')).map(s=>'<option value="'+Number(s.id)+'">'+esc(s.name)+'</option>').join(''); if(data.some(s=>String(s.id)===previous))pupil.value=previous;
 $('#selected028').textContent=selected.size+' seleccionados';
 paintTeacherWindows();
 if(!course.value){box.innerHTML='<p>Seleccioná una materia y un curso.</p>';return}
 const all=filtered(),pages=Math.max(1,Math.ceil(all.length/size));pg=Math.min(pg,pages);
 const pager=()=>'<div class="pager"><span>'+all.length+' alumnos · Página '+pg+' de '+pages+'</span><div class="actions"><select class="size028">'+[5,10,25,50,100,250,500,1000].map(n=>'<option '+(n===size?'selected':'')+'>'+n+'</option>').join('')+'</select><button class="prev028" aria-label="Página anterior" title="Página anterior" '+(pg===1?'disabled':'')+'>⟨</button><button class="next028" aria-label="Página siguiente" title="Página siguiente" '+(pg===pages?'disabled':'')+'>⟩</button></div></div>';
 const subset=all.slice((pg-1)*size,pg*size);
 if(mode==='official'){
 box.innerHTML=pager()+'<div class="tablewrap"><table class="sheet028"><thead><tr><th rowspan="3"><input type="checkbox" class="all028" aria-label="Seleccionar página"></th><th rowspan="3">Alumno</th><th rowspan="3">Matrícula</th>'+[1,2,3].map(i=>'<th colspan="6">'+i+'° Trimestre</th>').join('')+'<th colspan="3" rowspan="2">Rec. Diciembre</th><th colspan="3" rowspan="2">Rec. Febrero</th><th rowspan="3">Promedio</th></tr><tr>'+[1,2,3].map(()=>'<th colspan="3">Informe parcial</th><th colspan="3">'+esc(subject.value)+'</th>').join('')+'</tr><tr>'+[...heads,...heads,...heads,'Oral','Escrita','Promedio','Oral','Escrita','Promedio'].map(h=>'<th>'+h+'</th>').join('')+'</tr></thead><tbody>'+subset.map(s=>'<tr><td><input type="checkbox" class="pick028" data-id="'+s.id+'" '+(selected.has(s.id)?'checked':'')+' aria-label="Seleccionar alumno"></td><td>'+esc(s.name)+'</td><td>'+esc(s.legajo||s.id)+'</td>'+s.cells.map((v,i)=>{const e=edit(i);return '<td style="color:'+color(v)+'">'+(e&&eligible(s,i)&&allowed(e[0])?'<input type="text" inputmode="decimal" maxlength="12" data-s="'+s.id+'" data-i="'+i+'" value="'+(v??'')+'" aria-label="'+esc(labels[i+2])+'" style="color:inherit">':gradeFmt027(v))+'</td>'}).join('')+'</tr>').join('')+'</tbody></table></div>'+pager();
 box.querySelectorAll('[data-i]').forEach(el=>{el.onkeydown=e=>{if(e.key==='Enter')el.blur()};el.onchange=()=>{const s=data.find(x=>x.id===Number(el.dataset.s)),[p,c]=edit(Number(el.dataset.i)),old=s.records.find(r=>r.period===p&&r.concept===c&&r.category==='Oficial');if(!old&&el.value.trim()==='')return;try{gradeValue027(el.value);save(s,p,'Oficial',c,el.value,old).catch(err=>toast(err.message,true))}catch(err){render();toast(err.message,true)}}});
 }else{
 box.innerHTML=pager()+'<div class="tablewrap notebookwrap0216"><table class="notebook0216"><thead><tr><th><input type="checkbox" class="all028" aria-label="Seleccionar página"></th><th>Alumno</th>'+cats.map(c=>'<th>'+esc(c)+'</th>').join('')+'</tr></thead><tbody>'+subset.map(s=>'<tr><td><input type="checkbox" class="pick028" data-id="'+s.id+'" '+(selected.has(s.id)?'checked':'')+' aria-label="Seleccionar alumno"></td><td class="student0216">'+esc(s.name)+'</td>'+cats.map((c,j)=>'<td data-category="'+esc(c)+'"><div class="activities0216">'+[1,2,3].map(t=>{const v=s.cells[(t-1)*6+j];return '<div style="color:'+color(v)+'"><small>'+t+'° Trimestre: </small><b>'+gradeFmt027(v)+'</b></div>'}).join('')+s.records.filter(r=>r.category===c).map(r=>'<div class="activity-row027"><button type="button" class="secondary activity0216" data-record="'+r.id+'" data-student="'+s.id+'" '+(!allowed(r.period)?'disabled':'')+'><span class="activitytext0216"><small>'+esc(r.period)+'</small><strong>'+esc(gradeActivity027(r,c))+'</strong></span><b style="color:'+color(r.grade)+'">'+esc(gradeFmt027(r.grade))+'</b></button><button type="button" class="row-action danger activity-delete027" data-del="'+r.id+'" data-student="'+s.id+'" title="Eliminar actividad" aria-label="Eliminar '+esc(gradeActivity027(r,c))+'" '+(!allowed(r.period)?'disabled':'')+'>'+icon('trash')+'</button></div>').join('')+'<button class="add0216" data-add="'+j+'" data-student="'+s.id+'">+ Actividad</button></div></td>').join('')+'</tr>').join('')+'</tbody></table></div>'+pager();
 box.querySelectorAll('[data-add],[data-record]').forEach(el=>el.onclick=()=>{
 const s=data.find(x=>x.id===Number(el.dataset.student)),old=s.records.find(r=>r.id===Number(el.dataset.record)),cat=old?.category||cats[Number(el.dataset.add)];
 if(old&&!allowed(old.period))return toast('Período cerrado.',true);
 const periods=[1,2,3].map(i=>i+'° Trimestre').filter(allowed);
 if(!periods.length)return toast('No hay trimestres habilitados.',true);
 showModal((old?'Editar actividad':'Nueva actividad')+' · '+cat+' · '+s.name,'<form id="editForm">'+select('period','Trimestre',periods.map(p=>[p,p]),old?.period||periods[0])+field('concept','Actividad',old?gradeActivity027(old,cat):'','text',true)+field('grade','Nota (1 a 10)',old?.grade??'','text',false)+'<p class="page-note">Cero o una nota vacía elimina la actividad existente.</p></form>',async()=>{
 const v=formValues(),n=gradeValue027(v.grade);if(!allowed(v.period)||old&&!allowed(old.period))throw Error('Período cerrado.');
 if(!old&&n===null)throw Error('Indicá una calificación del 1 al 10.');
 await save(s,v.period,cat,v.concept,n,old);toast(n===null?'Actividad eliminada':'Actividad guardada');
 },'Guardar actividad');
 $('#editForm').elements.grade.inputMode='decimal';
 });
 box.querySelectorAll('[data-del]').forEach(el=>el.onclick=()=>{
 const s=data.find(x=>x.id===Number(el.dataset.student)),old=s.records.find(r=>r.id===Number(el.dataset.del));
 if(!old||!allowed(old.period))return toast('Período cerrado.',true);
 showModal('Eliminar actividad','<p>¿Eliminar <strong>'+esc(gradeActivity027(old,old.category))+'</strong> de '+esc(s.name)+' ('+esc(old.period)+')?</p><p>Se recalcularán los promedios y la nota definitiva. La operación quedará registrada en Auditoría.</p>',async()=>{if(!allowed(old.period))throw Error('Período cerrado.');await save(s,old.period,old.category,old.concept,null,old);toast('Actividad eliminada')},'Eliminar actividad');
 });
 }
 box.querySelectorAll('.pick028').forEach(el=>el.onchange=()=>{const id=Number(el.dataset.id);if(el.checked)selected.add(id);else selected.delete(id);render()});box.querySelectorAll('.all028').forEach(el=>{el.checked=subset.length>0&&subset.every(s=>selected.has(s.id));el.onchange=()=>{subset.forEach(s=>el.checked?selected.add(s.id):selected.delete(s.id));render()}});
 box.querySelectorAll('.size028').forEach(e=>e.onchange=()=>{size=Number(e.value);pg=1;rememberGrade0215();render()});box.querySelectorAll('.prev028').forEach(e=>e.onclick=()=>{pg--;rememberGrade0215();render()});box.querySelectorAll('.next028').forEach(e=>e.onclick=()=>{pg++;rememberGrade0215();render()});
 }
 subject.onchange=()=>{pupil.value='';selected.clear();seq++;data=[];course.innerHTML='<option value="">Seleccionar…</option>'+courses.filter(c=>c.data.subject===subject.value).map(c=>'<option value="'+c.id+'">'+esc(c.data.name+' · '+c.data.year)+'</option>').join('');rememberGrade0215();render()};
 course.onchange=async()=>{pupil.value='';rememberGrade0215();selected.clear();const n=++seq;data=[];pg=1;render();if(!course.value)return;try{const [d,w]=await Promise.all([api('grade_matrix028',null,{course_id:course.value}),api('grade_windows')]);if(n!==seq)return;data=d;gradeWindows026=w;gradeClockOffset026=w.server_now-Math.floor(Date.now()/1000);windowSignature=currentSignature027();status.textContent='';render()}catch(e){status.textContent=e.message}};
 const rememberGrade0215=()=>navWrite0215(JSON.stringify({subject:subject.value,course:course.value,mode,pupil:pupil.value,search:$('#find028').value,size,pg}), 'grade');
 pupil.onchange=()=>{selected.clear();pg=1;$('#find028').value='';rememberGrade0215();render()};
  $('#find028').oninput=()=>{pg=1;rememberGrade0215();render()};$('#official028').onclick=()=>{mode='official';rememberGrade0215();$('#official028').className='primary';$('#notebook028').className='secondary';render()};$('#notebook028').onclick=()=>{mode='notebook';rememberGrade0215();$('#official028').className='secondary';$('#notebook028').className='primary';render()};
 $('#excel028').onclick=()=>dl024(xlsx024(matrix()),'SENUBIA_calificaciones.xlsx');$('#csv028').onclick=()=>dl024(new Blob(['\uFEFF'+matrix().map(r=>r.map(csvCell027).join(';')).join('\r\n')],{type:'text/csv;charset=utf-8'}),'SENUBIA_calificaciones.csv');$('#pdf028').onclick=()=>{const w=window.open('','_blank');if(!w)return toast('Habilitá ventanas emergentes.',true);w.document.write('<title>Calificaciones</title><style>@page{size:landscape}table{border-collapse:collapse;font:9px Arial}td,th{border:1px solid #aaa;padding:3px}</style><h2>'+esc(subject.value)+'</h2><table>'+matrix().map(r=>'<tr>'+r.map(v=>'<td>'+esc(v)+'</td>').join('')+'</tr>').join('')+'</table>');w.document.close();w.print()};
 $('#export028').onclick=()=>{
 if(!course.value)return toast('Seleccioná materia y curso.',true);
 const icons={csv:'<path d="M5 3h10l4 4v14H5zM14 3v5h5M8 12h8M8 16h8"/>',excel:'<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M4 9h16M4 15h16M10 9v12"/>',pdf:'<path d="M5 3h10l4 4v14H5zM14 3v5h5M8 16c3-1 5-6 4-6-2 0 0 7 4 6"/>'};
 showModal('Exportar calificaciones','<div class="export0214">'+[['csv','CSV','Datos separados por comas'],['excel','Excel','Libro de cálculo .xlsx'],['pdf','PDF','Imprimir o guardar PDF']].map(([k,t,d])=>'<button type="button" class="export-option0214 '+k+'" data-format="'+k+'"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'+icons[k]+'</svg><span><strong>'+t+'</strong><small>'+d+'</small></span></button>').join('')+'</div>');
 document.querySelectorAll('.export-option0214').forEach(el=>el.onclick=()=>{$('#'+el.dataset.format+'028').click();$('#modal').close()});
 };
 $('#bulk028').onclick=()=>{
 if(!course.value||!selected.size)return toast('Seleccioná uno o más alumnos.',true);
 const ids=[...selected],cid=Number(course.value),official=mode==='official';
 const opts=Array.from({length:25},(_,i)=>i).filter(i=>edit(i)).map(i=>[String(i),labels[i+2]]);
 const fields=official?select('column','Columna',opts):select('period','Trimestre',[1,2,3].map(i=>[i+'° Trimestre',i+'° Trimestre']))+select('category','Categoría',cats.map(c=>[c,c]))+field('concept','Actividad','','text',true);
 showModal('Edición masiva · '+ids.length+' alumnos','<form id="editForm">'+fields+field('grade','Nota (1 a 10; cero o vacía elimina)','','text',false)+'<p>Se actualizarán las notas existentes. Si dejás la nota vacía o ingresás cero, se eliminarán las calificaciones seleccionadas. Las notas no habilitadas se omitirán.</p></form>',async()=>{
 const v=formValues(),n=gradeValue027(v.grade);
 if(busy||Number(course.value)!==cid)throw Error('Curso modificado.');busy=true;let ok=0,errors=[];
 try{for(const id of ids){const s=data.find(x=>x.id===id);if(!s){errors.push(id+': alumno no disponible');continue}
 const i=Number(v.column),e=official?edit(i):[v.period,v.concept],cat=official?'Oficial':v.category;
 if(Number(course.value)!==cid||!e||!allowed(e[0])||official&&n!==null&&!eligible(s,i)){errors.push(s.name+': no habilitado');continue}
 const old=s.records.find(r=>r.period===e[0]&&r.category===cat&&(r.concept===e[1]||r.concept===cat+' · '+e[1]));
 try{const result=await api('grade_matrix028',{course_id:cid,student_id:id,period:e[0],category:cat,concept:e[1],grade:n,id:old?.id||0,rev:old?.rev||0,published:official});if(Number(course.value)===cid)data=result;ok++}catch(err){errors.push(s.name+': '+err.message)}
 }}finally{busy=false;if(Number(course.value)===cid){render();status.textContent=ok+' guardadas · '+errors.length+' omitidas/fallidas'+(errors.length?' · '+errors.join('; '):'');}}
 },'Aplicar notas');
 };
 $('#import028').onclick=()=>{if(!course.value)return toast('Seleccioná materia y curso.',true);gradeTab026=mode==='official'?'official':'internal';gradeDialog024(true,course.value)};
 render();
 try{
 const saved=JSON.parse(navRead0215('grade')||'null');
 if(saved&&subjects.includes(saved.subject)){
 subject.value=saved.subject;subject.onchange();
 if(saved.mode==='notebook')$('#notebook028').click();
 if(courses.some(c=>String(c.id)===String(saved.course)&&c.data.subject===saved.subject)){course.value=String(saved.course);await course.onchange();if(saved.pupil&&data.some(s=>String(s.id)===String(saved.pupil)))pupil.value=String(saved.pupil);if([5,10,25,50,100,250,500,1000].includes(Number(saved.size)))size=Number(saved.size);pg=Math.max(1,Number(saved.pg)||1);$('#find028').value=String(saved.search||'');rememberGrade0215();render();}
 }
 }catch(e){status.textContent=e.message}
};

const attendancePrevious0220=resourcePage;
resourcePage=async function(kind){
 if(kind!=='student_attendance')return attendancePrevious0220(kind);
 await loadReferences(kind);
 const courses=(reference.course||[]).filter(c=>has('admin')||has('preceptor')||Number(c.data.teacher_id)===Number(state.user.id));
 let ctx=null,data={students:[],records:[]},marks={},tab='take',busy=false;
 const today=new Intl.DateTimeFormat('en-CA',{timeZone:'America/Argentina/Tucuman',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date());
 const termOf=d=>{const m=Number(d.slice(5,7));return m<=5?1:m<=8?2:3};
 $('#content').innerHTML=heading('Asistencia de alumnos','Registro por materia y clase','')+'<section class="panel"><div class="actions"><button id="attNew0220">Nueva clase / cambiar curso</button><button id="attTake0220">Tomar asistencia</button><button id="attReport0220">Registro de asistencia</button><button id="attPdf0224" class="secondary"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h8"/></svg> Exportar PDF</button></div><div class="attFilters0221"><input id="attSearch0221" type="search" placeholder="Buscar alumno o matrícula" aria-label="Buscar alumno"><select id="attState0221" aria-label="Estado"><option value="">Todos los estados</option><option>Presente</option><option>Ausente</option><option>Tardanza</option><option>Justificada</option></select><div id="attHistoryFilters0221" hidden><label>Trimestre<select id="attTerm0221"><option value="">Todos</option><option value="1">1°</option><option value="2">2°</option><option value="3">3°</option></select></label><label>Desde<input type="date" id="attFrom0221"></label><label>Hasta<input type="date" id="attTo0221"></label><label>Clase<input type="number" min="1" id="attClass0221"></label></div><button id="attClear0221" class="secondary">Limpiar filtros</button></div><div id="attBody0220"></div></section>';
 const body=$('#attBody0220');
 const val=id=>$(id).value;
 const states=['Presente','Ausente','Tardanza'];
 const normMark=r=>({status:r?.status==='Justificada'?'Ausente':r?.status||'Presente',justified:!!r?.justified||r?.status==='Justificada',arrival:r?.arrival||'',reason:r?.reason||''});
 const matchState=(r,v)=>!v||(v==='Justificada'?normMark(r).justified:normMark(r).status===v);
 const badge=v=>'<span class="attBadge0223 att-'+v.toLowerCase()+'">'+esc(v)+'</span>';
 const matches=s=>norm024(s.name+' '+(s.matricula||s.id)+' '+(s.document||'')).includes(norm024(val('#attSearch0221')));
 const history=r=>matchState(r,val('#attState0221'))&&(!val('#attTerm0221')||Number(r.term||termOf(r.date))===Number(val('#attTerm0221')))&&(!val('#attFrom0221')||r.date>=val('#attFrom0221'))&&(!val('#attTo0221')||r.date<=val('#attTo0221'))&&(!val('#attClass0221')||Number(r.class_number)===Number(val('#attClass0221')));
 function render(){
 $('#attHistoryFilters0221').hidden=tab!=='report';
 if(!ctx){body.textContent='Seleccioná una materia y curso.';return}
 const c=courses.find(x=>Number(x.id)===ctx.course_id);
 const visible=data.students.filter(s=>matches(s)&&(tab==='take'?matchState(marks[s.id],val('#attState0221')):true));
 const title='<h3>'+esc(c.data.subject)+' · '+esc(c.data.name)+'</h3>';
 if(tab==='report'){
 const pct=(rs)=>rs.length?(100*rs.filter(r=>['Presente','Tardanza'].includes(r.status)).length/rs.length).toFixed(1)+'%':'—';
 body.innerHTML=title+'<p>Porcentaje sobre clases registradas. Tardanza cuenta como presente.</p><div class="tablewrap"><table><thead><tr><th>Alumno</th><th>1° Trim.</th><th>2° Trim.</th><th>3° Trim.</th><th>% Final</th></tr></thead><tbody>'+visible.map(s=>{const rs=data.records.filter(r=>Number(r.student_id)===s.id&&r.date.slice(0,4)===ctx.date.slice(0,4));return '<tr><td>'+esc(s.name)+'</td>'+[1,2,3].map(t=>'<td>'+pct(rs.filter(r=>Number(r.term||termOf(r.date))===t))+'</td>').join('')+'<td><strong>'+pct(rs)+'</strong></td></tr>'}).join('')+'</tbody></table></div><h3>Historial de clases</h3><div class="tablewrap"><table><thead><tr><th>Alumno</th><th>Fecha</th><th>Clase</th><th>Trimestre</th><th>Estado</th></tr></thead><tbody>'+data.records.filter(r=>history(r)&&visible.some(s=>s.id===Number(r.student_id))).sort((a,b)=>b.date.localeCompare(a.date)).map(r=>'<tr><td>'+esc(visible.find(s=>s.id===Number(r.student_id)).name)+'</td><td>'+esc(r.date)+'</td><td>'+esc(r.class_number||'—')+'</td><td>'+esc(r.term||termOf(r.date))+'</td><td>'+badge(normMark(r).status)+(normMark(r).justified?' '+badge('Justificada'):'')+(r.arrival?' · '+esc(r.arrival):'')+(r.reason?' · '+esc(r.reason):'')+'</td></tr>').join('')+'</tbody></table></div>';return}
 body.innerHTML=title+'<p>Clase N.º '+ctx.class_number+' · '+esc(ctx.date)+' · '+ctx.term+'° Trimestre</p><p id="attCount0220"></p><label><input type="checkbox" id="attAll0220"> Todos los alumnos visibles presentes</label><div class="attList0220">'+visible.map(s=>{const m=marks[s.id];return '<div class="attCard0223"><div class="attHead0223"><input type="checkbox" aria-label="Presente" data-student="'+s.id+'" '+(m.status!=='Ausente'?'checked':'')+'><strong>'+esc(s.name)+'</strong></div><div class="attControls0223"><select aria-label="Estado" data-status="'+s.id+'" class="attBadge0223 att-'+m.status.toLowerCase()+'">'+states.map(v=>'<option '+(m.status===v?'selected':'')+'>'+v+'</option>').join('')+'</select>'+(m.status!=='Presente'?'<label class="attBadge0223 att-justificada"><input type="checkbox" data-just="'+s.id+'" '+(m.justified?'checked':'')+'> Justificada</label>':'')+'</div>'+(m.status==='Tardanza'?'<label>Hora de llegada <input type="time" required data-arrival="'+s.id+'" value="'+esc(m.arrival)+'"></label>':'')+(m.justified?'<label>Motivo <input data-reason="'+s.id+'" maxlength="1000" value="'+esc(m.reason)+'"></label>':'')+'</div>'}).join('')+'</div><button id="attSave0220" class="primary">Guardar asistencia</button>';
 const update=()=>{$('#attCount0220').innerHTML=[...states,'Justificada'].map(v=>badge(v)+' '+Object.values(marks).filter(m=>matchState(m,v)).length).join(' · ');$('#attAll0220').checked=visible.length>0&&visible.every(s=>marks[s.id].status==='Presente')};
 const setStatus=(id,v)=>{const m=marks[id];m.status=v;if(v==='Presente'){m.justified=false;m.reason=''}if(v!=='Tardanza')m.arrival='';render()};
 body.querySelectorAll('[data-student]').forEach(el=>el.onchange=()=>setStatus(el.dataset.student,el.checked?'Presente':'Ausente'));
 body.querySelectorAll('[data-status]').forEach(el=>el.onchange=()=>setStatus(el.dataset.status,el.value));
 body.querySelectorAll('[data-just]').forEach(el=>el.onchange=()=>{const m=marks[el.dataset.just];m.justified=el.checked;if(!m.justified)m.reason='';render()});
 body.querySelectorAll('[data-arrival]').forEach(el=>el.oninput=()=>marks[el.dataset.arrival].arrival=el.value);
 body.querySelectorAll('[data-reason]').forEach(el=>el.oninput=()=>marks[el.dataset.reason].reason=el.value);
 $('#attAll0220').onchange=e=>{visible.forEach(s=>marks[s.id]=normMark({status:e.target.checked?'Presente':'Ausente'}));render()};
 $('#attSave0220').onclick=async()=>{if(busy)return;if(Object.values(marks).some(m=>m.status==='Tardanza'&&!m.arrival))return toast('Indicá la hora de llegada de cada tardanza.',true);busy=true;try{data=await api('student_attendance0220',{...ctx,marks});toast('Asistencia guardada');tab='report';render()}catch(e){toast(e.message,true)}finally{busy=false}};update();
 }
 function setup(){
 const subjects=[...new Set(courses.map(c=>c.data.subject))].sort();
 showModal('Tomar asistencia','<form id="editForm">'+select('attSubject','Materia',subjects.map(s=>[s,s]))+select('attCourse','Curso y división',[])+field('attNumber','Número de clase','1','number',true)+'<label class="field"><span><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg> Fecha</span><input name="attDate" type="date" required value="'+esc(today)+'"></label>'+select('attTerm','Trimestre',[1,2,3].map(n=>[n,n+'° Trimestre']),termOf(today))+'</form>',async()=>{
 const f=formValues();const cid=Number(f.attCourse),n=Number(f.attNumber);if(!cid||!Number.isInteger(n)||n<1||!f.attDate)throw Error('Completá los datos de la clase.');
 data=await api('student_attendance0220',null,{course_id:cid});ctx={course_id:cid,class_number:n,date:f.attDate,term:Number(f.attTerm)};marks={};
 data.students.forEach(s=>{const r=data.records.find(r=>Number(r.student_id)===s.id&&r.date===ctx.date&&(!r.class_number||Number(r.class_number)===n));marks[s.id]=normMark(r)});tab='take';render();
 },'Cargar alumnos');
 const f=$('#editForm'),sub=f.elements.attSubject,course=f.elements.attCourse;
 let seq=0;const suggest=async()=>{const k=++seq;if(!course.value)return;try{const d=await api('student_attendance0220',null,{course_id:course.value});if(k!==seq)return;const same=d.records.find(r=>r.date===f.elements.attDate.value&&r.class_number);f.elements.attNumber.value=same?.class_number||Math.max(0,...d.records.filter(r=>r.date.slice(0,4)===f.elements.attDate.value.slice(0,4)).map(r=>Number(r.class_number)||0))+1}catch(e){toast(e.message,true)}};
 sub.onchange=()=>{course.innerHTML=courses.filter(c=>c.data.subject===sub.value).map(c=>'<option value="'+c.id+'">'+esc(c.data.name+' · '+c.data.year)+'</option>').join('');suggest()};course.onchange=suggest;f.elements.attDate.onchange=()=>{f.elements.attTerm.value=termOf(f.elements.attDate.value);suggest()};sub.onchange();
 }
 ['#attSearch0221','#attState0221','#attTerm0221','#attFrom0221','#attTo0221','#attClass0221'].forEach(id=>$(id).oninput=render);
 $('#attClear0221').onclick=()=>{['#attSearch0221','#attState0221','#attTerm0221','#attFrom0221','#attTo0221','#attClass0221'].forEach(id=>$(id).value='');render()};
 $('#attPdf0224').onclick=()=>{
 if(!ctx)return toast('Seleccioná materia y curso.',true);
 const c=courses.find(x=>Number(x.id)===ctx.course_id),t=tenant()||{},year=ctx.date.slice(0,4);
 const students=data.students.filter(matches);
 const pct=rs=>rs.length?(100*rs.filter(r=>['Presente','Tardanza'].includes(r.status)).length/rs.length).toFixed(1)+'%':'—';
 const tr=xs=>'<tr>'+xs.map(x=>'<td>'+esc(String(x??'—'))+'</td>').join('')+'</tr>';
 const table=(heads,rows)=>'<table><thead><tr>'+heads.map(x=>'<th>'+esc(x)+'</th>').join('')+'</tr></thead><tbody>'+rows.join('')+'</tbody></table>';
 const annual=table(['Alumno','Matrícula','1° Trim.','2° Trim.','3° Trim.','% Final'],students.map(s=>{const rs=data.records.filter(r=>Number(r.student_id)===s.id&&r.date.slice(0,4)===year);return tr([s.name,s.matricula||s.id,...[1,2,3].map(n=>pct(rs.filter(r=>Number(r.term||termOf(r.date))===n))),pct(rs)])}));
 const records=data.records.filter(r=>history(r)&&r.date.slice(0,4)===year&&students.some(s=>s.id===Number(r.student_id))).sort((a,b)=>b.date.localeCompare(a.date));
 const detail=table(['Alumno','Fecha','Clase','Trim.','Estado','Justificada','Llegada','Motivo'],records.map(r=>{const m=normMark(r);return tr([students.find(s=>s.id===Number(r.student_id)).name,r.date,r.class_number||'—',r.term||termOf(r.date),m.status,m.justified?'Sí':'No',m.arrival||'—',m.reason||'—'])}));
 const filters=[['Alumno',val('#attSearch0221')],['Estado',val('#attState0221')],['Trimestre',val('#attTerm0221')],['Desde',val('#attFrom0221')],['Hasta',val('#attTo0221')],['Clase',val('#attClass0221')]].filter(x=>x[1]).map(x=>x.join(': ')).join(' · ')||'Sin filtros';
 const stamp=new Intl.DateTimeFormat('es-AR',{timeZone:'America/Argentina/Tucuman',dateStyle:'short',timeStyle:'medium'}).format(new Date());
 const w=window.open('','_blank');if(!w)return toast('Habilitá ventanas emergentes.',true);
 const logo=new URL('./brand.php?kind=logo&tenant='+Number(state.tenant_id),location.href).href;
 w.document.write('<!doctype html><html lang="es"><head><meta charset="utf-8"><title>Reporte de asistencia · SENUBIA</title><style>@page{size:A4 landscape;margin:14mm}body{font:11px Arial,sans-serif;color:#172b3b;margin:0}header{display:flex;align-items:center;gap:16px;border-bottom:3px solid #09628a;padding-bottom:12px}header img{width:65px;height:65px;object-fit:contain}h1{font-size:21px;margin:12px 0}h2{font-size:15px;margin:18px 0 8px}p{margin:5px 0}table{width:100%;border-collapse:collapse;margin-bottom:12px}th,td{border:1px solid #b9c8d2;padding:6px;text-align:left;overflow-wrap:anywhere}th{background:#e6f1f7}thead{display:table-header-group}tr{break-inside:avoid}footer{border-top:1px solid #aaa;padding-top:8px;margin-top:15px}button{margin:12px 0;padding:8px}@media print{button{display:none}}</style></head><body><header><img src="'+esc(logo)+'" alt="Logo institucional"><div><strong style="font-size:18px">'+esc(t.name||'SENUBIA')+'</strong><p>'+esc(t.cue?'CUE: '+t.cue:'Sistema de gestión educativa')+'</p></div></header><h1>Reporte de asistencia de alumnos</h1><p><strong>Materia:</strong> '+esc(c.data.subject)+' · <strong>Curso:</strong> '+esc(c.data.name)+' · <strong>Ciclo lectivo:</strong> '+esc(year)+'</p><p><strong>Fecha y hora de emisión:</strong> '+esc(stamp)+' (Argentina)</p><p><strong>Usuario solicitante:</strong> '+esc(state.user.name)+' · '+esc(roleNames())+'</p><p><strong>Filtros del historial:</strong> '+esc(filters)+'</p><button id="printReport">Imprimir / Guardar PDF</button><h2>Porcentajes de asistencia por trimestre y anual</h2>'+annual+'<p>Los porcentajes consideran todas las clases del ciclo lectivo para los alumnos seleccionados. Tardanza computa como asistencia.</p><h2>Historial de asistencias ('+records.length+' registros)</h2>'+detail+'<footer>SENUBIA · Reporte institucional generado por el sistema</footer></body></html>');
 w.document.close();w.document.getElementById('printReport').onclick=()=>w.print();const img=w.document.querySelector('header img');if(img.complete)w.print();else{img.onload=()=>w.print();img.onerror=()=>w.print();}
 };
 $('#attNew0220').onclick=setup;$('#attTake0220').onclick=()=>{tab='take';render()};$('#attReport0220').onclick=()=>{tab='report';render()};render();setup();
};
