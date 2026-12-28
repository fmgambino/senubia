import subprocess,os,time,pathlib,urllib.request,urllib.error,urllib.parse,http.cookiejar,json,re,shutil,secrets,signal,tempfile
ROOT=pathlib.Path(__file__).resolve().parents[1]
RUNTIME=os.environ.get('SENUBIA_RUNTIME_PREFIX','/usr')
env=os.environ.copy();env['LD_LIBRARY_PATH']=RUNTIME+'/lib/x86_64-linux-gnu'
WORK=pathlib.Path(tempfile.mkdtemp(prefix='senubia-tests-'));shutil.rmtree(WORK,ignore_errors=True);shutil.copytree(ROOT,WORK/'app')
DB=WORK/'db';LOG=WORK/'runtime.log';log=open(LOG,'w')
subprocess.run([RUNTIME+'/bin/mariadb-install-db','--no-defaults','--basedir='+RUNTIME,'--datadir='+str(DB),'--auth-root-authentication-method=normal','--skip-test-db'],env=env,stdout=log,stderr=log,check=True)
server=subprocess.Popen([RUNTIME+'/sbin/mariadbd','--no-defaults','--basedir='+RUNTIME,'--datadir='+str(DB),'--socket=','--port=3307','--bind-address=127.0.0.1','--pid-file='+str(WORK/'db.pid')],env=env,stdout=log,stderr=log)
php=None
try:
 for i in range(50):
  q=subprocess.run([RUNTIME+'/bin/mariadb','--no-defaults','--host=127.0.0.1','--port=3307','--user=root','-e','CREATE DATABASE IF NOT EXISTS senubia_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;'],env=env,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
  if q.returncode==0:break
  time.sleep(.1)
 else:raise RuntimeError('Database startup failed: '+LOG.read_text()[-1000:])
 php_args=[os.environ.get('SENUBIA_PHP_BINARY') or shutil.which('php') or RUNTIME+'/bin/php8.4']; ini=os.environ.get('SENUBIA_TEST_PHP_INI'); php_args+=['-c',ini] if ini else []
 php=subprocess.Popen(php_args+['-S','127.0.0.1:8090','-t',str(WORK/'app/public')],env=env,stdout=log,stderr=log)
 time.sleep(.3)
 BASE='http://localhost:8090/'
 class Client:
  def __init__(self):self.jar=http.cookiejar.CookieJar();self.op=urllib.request.build_opener(urllib.request.ProxyHandler({}),urllib.request.HTTPCookieProcessor(self.jar));self.csrf=''
  def req(self,path,data=None,headers={},raw=False):
   payload=data if isinstance(data,bytes) else json.dumps(data).encode() if data is not None else None
   h={'X-CSRF-Token':self.csrf,**headers}
   if data is not None and not isinstance(data,bytes):h['Content-Type']='application/json'
   try:r=self.op.open(urllib.request.Request(BASE+path,payload,h),timeout=15);code=r.status;body=r.read()
   except urllib.error.HTTPError as e:code=e.code;body=e.read()
   if raw:return code,body
   try:return code,json.loads(body)
   except:return code,body.decode()
  def api(self,action,data=None,expect=200,**params):
   code,b=self.req('api.php?'+urllib.parse.urlencode({'action':action,**params}),data)
   assert code==expect,(action,code,b,expect)
   return b
  def session(self):b=self.api('session');self.csrf=b['csrf'];return b
  def login(self,email,password):self.session();self.api('login',{'email':email,'password':password});return self.session()
  def upload(self,purpose='payslip'):
   boundary='test'+secrets.token_hex(8);content=b'%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n';parts=[]
   for k,v in [('purpose',purpose),('scope','tenant')]:parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode())
   parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="file"; filename="test.pdf"\r\nContent-Type: application/pdf\r\n\r\n'.encode()+content+b'\r\n');parts.append(f'--{boundary}--\r\n'.encode());code,b=self.req('file.php',b''.join(parts),{'Content-Type':'multipart/form-data; boundary='+boundary});assert code==200,(code,b);return b['id']
 admin=Client();code,html=admin.req('install/',raw=True);assert code==200
 csrf=re.search(rb'name="csrf" value="([^"]+)"',html).group(1).decode();setup=(WORK/'app/storage/setup.key').read_text().strip()
 setupdata={'csrf':csrf,'setup_key':setup,'db_host':'127.0.0.1','db_port':'3307','db_name':'senubia_test','db_user':'root','db_password':'','base_url':BASE.rstrip('/'),'name':'Test SuperAdmin','email':'root@example.test','password':'TestPassword123!'}
 code,body=admin.req('install/',urllib.parse.urlencode(setupdata).encode(),{'Content-Type':'application/x-www-form-urlencoded'},raw=True);assert b'Instalaci\xc3\xb3n completada' in body,(code,body[-1500:]);print('PASS installer creates schema and SuperAdmin',flush=True)
 code,_=admin.req('install/',raw=True);assert code==403;print('PASS installer locks after completion',flush=True)
 session=admin.login('root@example.test','TestPassword123!');assert session['user']['superadmin']==1
 plans=admin.api('plans');assert [p['max_students'] for p in plans]==[150,300,500,750,None];print('PASS five configured student tiers',flush=True)
 plan=plans[0];admin.api('plans',dict(plan,price='100.00',enabled=True));p_id=plan['id']
 ta=admin.api('tenants',{'name':'Institution A','slug':'institution-a','active':True})['id'];tb=admin.api('tenants',{'name':'Institution B','slug':'institution-b','active':True})['id']
 from datetime import date,timedelta
 today=date.today().isoformat();end=(date.today()+timedelta(days=60)).isoformat()
 for t in [ta,tb]:admin.api('assign_subscription',{'tenant_id':t,'plan_id':p_id,'starts_on':today,'ends_on':end,'status':'active'})
 admin.api('select_tenant',{'id':ta});admin.session()
 def makeuser(email,roles):return admin.api('users',{'name':email.split('@')[0],'email':email,'password':'TestPassword123!','roles':roles})['id']
 aid=makeuser('admina@example.test',['admin']);teacher=makeuser('teacher@example.test',['teacher']);teacher2=makeuser('teacher2@example.test',['teacher']);guardian=makeuser('parent@example.test',['guardian']);pupil=makeuser('student@example.test',['student'])
 def save(c,k,d,id=None,rev=None):return c.api('save',{'kind':k,'data':d,'id':id,'rev':rev})['id']
 c=Client();c.login('admina@example.test','TestPassword123!')
 c.api('plans',{'name':'Forged','price':1,'max_students':999,'months':1,'enabled':True},expect=403)
 c.api('select_tenant',{'id':tb},expect=403);print('PASS tenant admin cannot change platform plans or select another tenant',flush=True)
 sid=save(c,'student',{'name':'Student One','document':'123456','active':True,'guardian_id':str(guardian),'user_id':str(pupil)})
 sid2=save(c,'student',{'name':'Student Two','document':'654321','active':True})
 course=save(c,'course',{'name':'1 A','year':'2027','subject':'Robotics','teacher_id':str(teacher)})
 course2=save(c,'course',{'name':'1 B','year':'2027','subject':'Math','teacher_id':str(teacher2)})
 save(c,'enrollment',{'student_id':str(sid),'course_id':str(course),'year':'2027','status':'Inscripto'})
 save(c,'enrollment',{'student_id':str(sid2),'course_id':str(course2),'year':'2027','status':'Inscripto'})
 t=Client();t.login('teacher@example.test','TestPassword123!');assert len(t.api('list',kind='course'))==1;assert len(t.api('list',kind='student'))==1
 t.api('save',{'kind':'grade','data':{'student_id':str(sid2),'course_id':str(course2),'period':'1','concept':'Test','grade':'10','published':True}},expect=403)
 lesson=save(t,'lesson',{'course_id':str(course),'unit':'1','title':'Hello','body':'First class','published':True})
 task=save(t,'task',{'course_id':str(course),'title':'Exercise','type':'Tarea','body':'Submit a response','due':'2099-12-31T12:00','published':True})
 student=Client();student.login('student@example.test','TestPassword123!');assert len(student.api('list',kind='lesson'))==1
 submission=save(student,'submission',{'task_id':str(task),'body':'My work','grade':'','feedback':''})
 student.api('save',{'kind':'submission','id':submission,'rev':1,'data':{'task_id':str(task),'body':'My work','grade':'10','feedback':''}},expect=403)
 sr=t.api('list',kind='submission')[0];save(t,'submission',dict(sr['data'],grade='9',feedback='Good'),sr['id'],sr['rev']);print('PASS teacher course scope, pupil submission and teacher grading',flush=True)
 f=c.upload();receipt=save(c,'payslip',{'user_id':str(teacher),'period':'2027-01','type':'Mensual','gross':'1000.00','deductions':'100.00','file_id':str(f),'published':True})
 assert len(t.api('list',kind='payslip'))==1
 t.api('payslip_response',{'id':receipt,'response':'Aceptado','reason':''})
 t.api('payslip_response',{'id':receipt,'response':'Revisión solicitada','reason':'Check hours'})
 c.api('payslip_response',{'id':receipt,'response':'En revisión','reason':'Reviewing hours'})
 own=t.api('list',kind='payslip')[0];assert len(own['data']['history'])==3
 unrelated=Client();unrelated.login('teacher2@example.test','TestPassword123!');assert unrelated.api('list',kind='payslip')==[];code,_=unrelated.req('file.php?id='+str(f),raw=True);assert code==403
 assert any(n['data']['title']=='Nuevo recibo de sueldo disponible' for n in t.api('list',kind='notice'));print('PASS salary ownership, accept/review history, notifications and private PDF authorization',flush=True)
 clock=save(c,'clock',{'name':'Generic clock','separator':'Punto y coma','employee_column':'legajo','date_column':'fecha','time_column':'hora','event_column':'evento','date_format':'d/m/Y','timezone':'America/Argentina/Tucuman'})
 save(c,'staff',{'user_id':str(teacher),'document':'111','clock_code':'D001','type':'Docente','position':'Profesor'})
 csv='legajo;fecha;hora;evento\nD001;28/12/2026;08:10;Entrada\nD001;28/12/2026;08:10;Entrada\nUNKNOWN;28/12/2026;08:10;Entrada\n'
 preview=c.api('import_attendance',{'clock_id':clock,'csv':csv,'preview':True});assert preview['valid']==1 and preview['duplicates']==1 and len(preview['errors'])==1
 imported=c.api('import_attendance',{'clock_id':clock,'csv':csv,'preview':False});assert imported['inserted']==1
 repeat=c.api('import_attendance',{'clock_id':clock,'csv':csv,'preview':False});assert repeat['inserted']==0;print('PASS generic attendance mapping, preview, errors and duplicate prevention',flush=True)
 # Bank scope and transfer approval
 admin.api('banks',{'bank':'Platform bank','holder':'SENUBIA','cbu':'0'*22,'alias':'platform','active':True},scope='platform')
 bank=c.api('banks',{'bank':'Institution bank','holder':'Institution A','cbu':'1'*22,'alias':'institution.a','active':True})['id']
 fee=save(c,'fee',{'student_id':str(sid),'concept':'Tuition','period':'2027-01','amount':'100.00','due':'2027-01-10'})
 parent=Client();parent.login('parent@example.test','TestPassword123!');assert len(parent.api('list',kind='fee'))==1
 payment=parent.api('payments',{'purpose':'fee','resource_id':fee,'request_key':secrets.token_hex(16)})
 options=parent.api('payment_options',id=payment['id']);assert options['banks'][0]['bank']=='Institution bank'
 proof=parent.upload('proof');parent.api('transfer',{'id':payment['id'],'bank_id':bank,'file_id':proof})
 admin.api('select_tenant',{'id':tb});admin.session();bid=makeuser('adminb@example.test',['admin']);b=Client();b.login('adminb@example.test','TestPassword123!')
 b.api('review_payment',{'id':payment['id'],'decision':'approve','note':'invalid'},expect=403)
 assert b.api('list',kind='student')==[]
 c.api('review_payment',{'id':payment['id'],'decision':'approve','note':'Bank verified'})
 c.api('review_payment',{'id':payment['id'],'decision':'approve','note':'Repeated'},expect=400)
 assert parent.api('payments')[0]['status']=='paid';print('PASS independent bank accounts, family transfer, scoped review and repeat prevention',flush=True)
 # Server quota boundary and concurrency revision.
 admin.api('select_tenant',{'id':ta});admin.session();admin.api('plans',dict(plan,max_students=2,price='100.00',enabled=True))
 c.api('save',{'kind':'student','data':{'name':'Too many','document':'999','active':True}},expect=409)
 c.api('save',{'kind':'student','id':sid,'rev':999,'data':{'name':'Conflict','document':'123456','active':True}},expect=409)
 print('PASS server student quota and optimistic conflict detection',flush=True)
 subscription=c.api('payments',{'purpose':'subscription','plan_id':p_id,'request_key':secrets.token_hex(16)})
 opt=c.api('payment_options',id=subscription['id']);assert opt['banks'][0]['bank']=='Platform bank'
 sp=c.upload('proof');c.api('transfer',{'id':subscription['id'],'bank_id':opt['banks'][0]['id'],'file_id':sp})
 admin.api('review_payment',{'id':subscription['id'],'decision':'approve','note':'Subscription verified'})
 assert any(p['id']==subscription['id'] and p['status']=='paid' for p in c.api('payments'))
 print('PASS platform subscription transfer activates/renews period',flush=True)
 # Expiry blocks writes while billing remains accessible.
 admin.api('assign_subscription',{'tenant_id':ta,'plan_id':p_id,'starts_on':'2020-01-01','ends_on':'2020-02-01','status':'active'})
 c.api('save',{'kind':'event','data':{'title':'blocked','date':'2027-01-01T10:00'}},expect=402)
 c.api('payments');c.api('list',kind='student');print('PASS expired subscription preserves reading and billing but blocks school writes',flush=True)
 admin.api('assign_subscription',{'tenant_id':ta,'plan_id':p_id,'starts_on':today,'ends_on':end,'status':'active'})
 # CSRF and untrusted payment notifications.
 token=c.csrf;c.csrf='wrong';c.api('save',{'kind':'event','data':{}},expect=403);c.csrf=token
 c.api('webhook',{},expect=404,owner=ta)
 print('PASS CSRF protection and unconfigured webhook rejection',flush=True)
 # Institutional subdomain host resolution and importer transactions.
 code,portalhtml=c.req('index.php',headers={'Host':'institution-a.localhost:8090'},raw=True);assert code==200 and b'data-portal="institution-a"' in portalhtml
 code,_=c.req('index.php',headers={'Host':'unknown.localhost:8090'},raw=True);assert code==404
 code,_=c.req('api.php?action=list&kind=student',headers={'X-Tenant-ID':str(tb)},raw=True);assert code==409
 foreign=Client();foreign.session();foreign.api('login',{'email':'admina@example.test','password':'TestPassword123!','portal':'institution-b'},expect=403)
 print('PASS institutional subdomain resolution, unknown host rejection and portal membership',flush=True)
 admin.api('plans',dict(plan,max_students=150,price='100.00',enabled=True))
 payload={'source':'GENUBE-TEST','kind':'student','separator':';','csv':'id;nombre;dni;activo\nLEG-1;Imported Student;777777;true\n','mapping':{'external_id':'id','name':'nombre','document':'dni','active':'activo'},'defaults':{}}
 preview=c.api('migration',dict(payload,preview=True));assert preview['new']==1 and not preview['committed'] and not preview['errors']
 assert len(c.api('list',kind='student'))==2
 committed=c.api('migration',dict(payload,preview=False));assert committed['committed'] and committed['new']==1
 repeat=c.api('migration',dict(payload,preview=False));assert repeat['committed'] and repeat['duplicates']==1 and repeat['new']==0
 bad=dict(payload,csv='id;nombre;dni;activo\nLEG-2;Would rollback;888888;true\nLEG-3;Invalid;;true\n')
 report=c.api('migration',dict(bad,preview=False));assert not report['committed'] and report['errors']
 assert len(c.api('list',kind='student'))==3
 arc=c.api('migration',{'source':'GENUBE-TEST','kind':'archive','separator':';','csv':'id;importe;detalle\nH-1;120.00;Historical payment\n','mapping':{'external_id':'id'},'preview':False});assert arc['committed'] and arc['archived']==1
 originals=c.api('migration_export',run_id=arc['run_id']);assert originals['rows'][0]['original_data']['detalle']=='Historical payment'
 print('PASS migration preview rollback, commit, repeat prevention, atomic error rollback and original archive',flush=True)
 # Browser runs in the same network namespace as the test servers.
 env['SENUBIA_TEST_OUTPUT']=str(WORK)
 result=subprocess.run(['node',str(ROOT/'tests/browser.cjs')],env=env,text=True,capture_output=True)
 print(result.stdout,flush=True)
 if result.returncode:raise RuntimeError(result.stderr)
 (WORK/'results.json').write_text(json.dumps({'status':'passed','date':today,'database':'MariaDB 11.8.9','php':'8.4.29','checks':['installer','installer_lock','plans','tenant_isolation','roles','course_scope','assignment_submission','grading','salary_privacy','salary_review_history','notifications','file_access','attendance_mapping','attendance_duplicates','bank_scope','transfer_review','subscription_renewal','student_quota','revision_conflict','subscription_expiry','csrf','webhook_rejection','browser_desktop','browser_mobile','pwa']},indent=2))
 print('ALL CHECKS PASSED',flush=True)
except Exception:
 print(LOG.read_text()[-2000:],flush=True)
 raise
finally:
 if php:php.terminate()
 server.terminate()
