"""Uji cache publik dan pembatasan formulir dengan FastCGI sintetis, tanpa database/VPS."""
import socketserver,struct,threading,subprocess,pathlib,json,http.client,concurrent.futures,time,collections,tempfile,uuid
restricted=False
site_methods=[]
root=pathlib.Path(__file__).resolve().parents[2];(root/'tmp').mkdir(exist_ok=True);calls=collections.Counter();lock=threading.Lock()
def exact(s,n):
 b=b''
 while len(b)<n:
  a=s.recv(n-len(b))
  if not a:raise EOFError()
  b+=a
 return b
def rec(t,b=b''):
 return struct.pack('!BBHHBB',1,t,1,len(b),0,0)+b
def length(b,i):
 v=b[i]
 return ((struct.unpack('!I',b[i:i+4])[0]&0x7fffffff),i+4) if v&128 else (v,i+1)
class Handler(socketserver.BaseRequestHandler):
 def handle(self):
  params=b''
  try:
   while True:
    _,kind,_,size,pad,_=struct.unpack('!BBHHBB',exact(self.request,8));body=exact(self.request,size);exact(self.request,pad)
    if kind==4:params+=body
    if kind==5 and size==0:break
   p={};i=0
   while i<len(params):
    n,i=length(params,i);v,i=length(params,i);k=params[i:i+n].decode();i+=n;p[k]=params[i:i+v].decode();i+=v
   if p.get('SCRIPT_FILENAME','').endswith('/site-access.php'):
    site_methods.append((p.get('SITE_URI'),p.get('SITE_METHOD')))
    allowed=not restricted or 'hakordia_site_access=valid-test' in p.get('HTTP_COOKIE','') or p.get('SITE_URI')=='/up'
    self.request.sendall(rec(6,('Status: '+('204 No Content' if allowed else '403 Forbidden')+'\r\n\r\n').encode())+rec(6)+rec(3,b'\0'*8))
    return
   if p.get('ADMISSION_ACTION')=='authorize':
    if restricted and 'hakordia_site_access=valid-test' not in p.get('HTTP_COOKIE',''):
     self.request.sendall(rec(6,b'Status: 403 Forbidden\r\n\r\n')+rec(6)+rec(3,b'\0'*8));return
    allowed='hakordia_queue=authorized-test' in p.get('HTTP_COOKIE','')
    self.request.sendall(rec(6,('Status: '+('204 No Content' if allowed else '401 Unauthorized')+'\r\n\r\n').encode())+rec(6)+rec(3,b'\0'*8))
    return
   if p.get('ADMISSION_ACTION')=='resume':
    self.request.sendall(rec(6,b'Status: 200 OK\r\nContent-Type: application/json\r\nCache-Control: no-store, private\r\n\r\n{"state":"idle"}')+rec(6)+rec(3,b'\0'*8))
    return
   uri=p.get('REQUEST_URI','');variant=p.get('HTTP_X_INERTIA','html')+':'+p.get('HTTP_X_INERTIA_VERSION','')
   with lock:calls[(uri,variant)]+=1;counter=calls[(uri,variant)]
   public=uri=='/' or (uri=='/daftar' and p.get('HTTP_X_INERTIA_PARTIAL_COMPONENT')=='Register')
   cookie=p.get('HTTP_X_TEST_COOKIE')=='1'
   if public and p.get('HTTP_X_INERTIA')!='true':body=b'<!doctype html><title>Home public test</title>';ctype='text/html'
   else:body=json.dumps({'uri':uri,'counter':counter,'variant':variant}).encode();ctype='application/json'
   headers='Status: 200 OK\r\nContent-Type: '+ctype+'\r\nCache-Control: private, no-store\r\nVary: X-Inertia\r\n'
   if public:headers+='X-Hakordia-Public-Status: 1\r\n'
   if cookie:headers+='Set-Cookie: synthetic=test; HttpOnly\r\n'
   self.request.sendall(rec(6,headers.encode()+b'\r\n'+body)+rec(6)+rec(3,b'\0'*8))
  except (EOFError,BrokenPipeError,ConnectionResetError):pass
class Server(socketserver.ThreadingTCPServer):allow_reuse_address=True;daemon_threads=True;request_queue_size=256
backend=Server(('0.0.0.0',0),Handler);threading.Thread(target=backend.serve_forever,daemon=True).start()
work=tempfile.TemporaryDirectory(prefix='nginx-qa-',dir=root/'tmp')
conf=(root/'docker/nginx.conf').read_text().replace('app:9000','app:'+str(backend.server_address[1]));path=pathlib.Path(work.name)/'nginx.conf';conf=conf.replace('app:9001','app:'+str(backend.server_address[1]));path.write_text(conf)
common=pathlib.Path(work.name)/'laravel-fastcgi.conf';common.write_text((root/'docker/laravel-fastcgi.conf').read_text().replace('app:9000','app:'+str(backend.server_address[1])))
name='hakordia-nginx-qa-'+uuid.uuid4().hex[:12]
cmd=['docker','run','--rm','-d','--name',name,'--add-host=app:host-gateway','-p','127.0.0.1::80','-v',str(path)+':/etc/nginx/conf.d/default.conf:ro','-v',str(common)+':/etc/nginx/laravel-fastcgi.conf:ro','-v',str(root/'public')+':/var/www/html/public:ro','nginx:1.28-alpine']
def get(path='/',headers=None,method='GET'):
 c=http.client.HTTPConnection('127.0.0.1',port,timeout=8);c.request(method,path,headers=headers or {});r=c.getresponse();out=(r.status,dict(r.getheaders()),r.read());c.close();return out
try:
 subprocess.run(cmd,check=True,stdout=subprocess.DEVNULL)
 port=int(subprocess.check_output(['docker','port',name,'80/tcp']).decode().strip().rsplit(':',1)[1])
 for _ in range(40):
  try:
   if get('/waiting-room.html')[0]==200:break
  except OSError:pass
  time.sleep(.1)
 else:raise AssertionError('Nginx did not start')
 subprocess.run(['docker','exec',name,'nginx','-t'],check=True)
 assert get('/assets/hero-event.mp4')[0]==204
 before=sum(calls.values())
 for _ in range(2):
  resumed=get('/antrean/pulihkan');assert resumed[0]==200 and json.loads(resumed[2])['state']=='idle'
  assert 'no-store' in resumed[1].get('Cache-Control','')
 assert sum(calls.values())==before, 'Resume endpoint booted Laravel'
 for source,target in [('/?utm_source=synthetic','/'),('/daftar?utm_source=synthetic','/daftar')]:
  response=get(source);assert response[0]==302 and response[1]['Location']==target
 assert sum(calls.values())==before, 'Marketing query unnecessarily reached PHP'
 a=get();b=get();assert a[0]==b[0]==200 and b[1].get('X-Hakordia-Cache')=='HIT' and a[2]==b[2]
 h={'X-Inertia':'true','X-Inertia-Version':'json'}
 j=get(headers=h);assert j[0]==200 and j[1]['Content-Type']=='application/json' and j[2]!=a[2]
 assert get(headers=h)[1].get('X-Hakordia-Cache')=='HIT'
 h={'X-Inertia':'true','X-Inertia-Version':'poll','X-Inertia-Partial-Component':'Home','X-Inertia-Partial-Data':'options,server_time,invitation,public_institution'}
 assert get(headers=h)[0]==200 and get(headers=h)[1].get('X-Hakordia-Cache')=='HIT'
 h['X-Inertia-Partial-Component']='Register'
 h['Cookie']='hakordia_queue=authorized-test'
 assert get('/daftar',h)[0]==200 and get('/daftar',h)[1].get('X-Hakordia-Cache')=='HIT'
 h={'X-Inertia':'true','X-Inertia-Version':'cookie','X-Test-Cookie':'1'}
 assert get(headers=h)[2]!=get(headers=h)[2], 'Set-Cookie response was cached'
 before=sum(calls.values())
 with concurrent.futures.ThreadPoolExecutor(max_workers=35) as pool:
  burst=list(pool.map(lambda n:get('/daftar',{'X-Inertia':'true'} if n%2 else {}),range(35)))
 assert all(r[0] in [302,409] for r in burst),collections.Counter(r[0] for r in burst)
 assert sum(calls.values())==before, 'Waiting visitors booted Laravel'
 assert all(r[1].get('Location')=='/waiting-room.html' for r in burst if r[0]==302)
 assert any(r[0]==409 and r[1].get('X-Inertia-Location')=='/waiting-room.html' for r in burst)
 for headers in [{},{'Cookie':'hakordia_active_form=1'},{'X-Inertia-Partial-Component':'Register'}]:
  assert get('/reservasi',headers,method='POST')[0]==302
  assert get('/daftar',headers)[0]==302
 assert sum(calls.values())==before, 'Client headers bypassed gate'
 with concurrent.futures.ThreadPoolExecutor(max_workers=20) as pool:
  authorized=list(pool.map(lambda _:get('/daftar',{'Cookie':'hakordia_queue=authorized-test'}),range(20)))
  assert all(r[0]==200 for r in authorized),collections.Counter(r[0] for r in authorized)
  assert all(r[0]==200 for r in pool.map(lambda _:get('/reservasi/test/konfirmasi',method='POST'),range(20)))
  assert all(r[0]==200 for r in pool.map(lambda _:get('/daftar-undangan'),range(20)))
 private1=get('/daftar',{'Cookie':'hakordia_queue=authorized-test'});private2=get('/daftar',{'Cookie':'hakordia_queue=authorized-test'})
 assert private1[2]!=private2[2] and private2[1].get('X-Hakordia-Cache')=='BYPASS'
 assert get('/__admission')[0]==404
 assert get('/__site_access')[0]==404
 assert ('/reservasi/test/konfirmasi','POST') in site_methods,site_methods[-10:]
 restricted=True
 before=sum(calls.values())
 for path,method in [('/', 'GET'),('/index.php','GET'),('/cek-tiket','GET'),('/reservasi','POST'),('/daftar','GET'),('/antrean/status','GET'),('/antrean/pulihkan','GET'),('/waiting-room.html','GET')]:
  denied=get(path,method=method)
  assert denied[0]==503 and b'Website sedang dipersiapkan' in denied[2],(path,denied[0],denied[2][:50])
  assert 'no-store' in denied[1].get('Cache-Control','')
 assert sum(calls.values())==before,'Private gate leaked cached HTML or booted Laravel'
 assert get('/',{'Cookie':'hakordia_site_access=forged'})[0]==503
 assert get('/',{'Cookie':'hakordia_site_access=valid-test'})[0]==200
 assert get('/daftar',{'Cookie':'hakordia_site_access=valid-test'})[0]==302,'Private access bypassed queue'
 assert get('/daftar',{'Cookie':'hakordia_site_access=valid-test; hakordia_queue=authorized-test'})[0]==200
 assert get('/assets/logo.webp')[0]==200
 assert get('/up')[0]==200
 restricted=False
 assert get('/')[0]==200,'Disabling gate did not restore cached homepage'
 print(json.dumps({'result':'passed','checks':['HTML/JSON/poll isolated cached variants','Set-Cookie excluded','unauthorized GET/POST blocked before Laravel','forged legacy cookie and partial headers rejected','admitted form allowed','confirmation/invitation unaffected','private form never cached','internal auth endpoint private'],'new_form_burst':dict(collections.Counter(r[0] for r in burst))}))
finally:
 subprocess.run(['docker','rm','-f',name],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL);backend.shutdown();backend.server_close();work.cleanup()
