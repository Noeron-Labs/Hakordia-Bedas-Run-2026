"""Uji cache publik dan pembatasan formulir dengan FastCGI sintetis, tanpa database/VPS."""
import socketserver,struct,threading,subprocess,pathlib,json,http.client,concurrent.futures,time,collections,tempfile,uuid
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
class Server(socketserver.ThreadingTCPServer):allow_reuse_address=True;daemon_threads=True
backend=Server(('0.0.0.0',0),Handler);threading.Thread(target=backend.serve_forever,daemon=True).start()
work=tempfile.TemporaryDirectory(prefix='nginx-qa-',dir=root/'tmp')
conf=(root/'docker/nginx.conf').read_text().replace('app:9000','app:'+str(backend.server_address[1]));path=pathlib.Path(work.name)/'nginx.conf';path.write_text(conf)
name='hakordia-nginx-qa-'+uuid.uuid4().hex[:12]
cmd=['docker','run','--rm','-d','--name',name,'--add-host=app:host-gateway','-p','127.0.0.1::80','-v',str(path)+':/etc/nginx/conf.d/default.conf:ro','-v',str(root/'public')+':/var/www/html/public:ro','nginx:1.28-alpine']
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
 before=sum(calls.values())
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
 assert get('/daftar',h)[0]==200 and get('/daftar',h)[1].get('X-Hakordia-Cache')=='HIT'
 h={'X-Inertia':'true','X-Inertia-Version':'cookie','X-Test-Cookie':'1'}
 assert get(headers=h)[2]!=get(headers=h)[2], 'Set-Cookie response was cached'
 with concurrent.futures.ThreadPoolExecutor(max_workers=35) as pool:
  burst=list(pool.map(lambda n:get('/daftar',{'X-Inertia':'true'} if n%2 else {}),range(35)))
 assert any(r[0]==302 for r in burst) and any(r[0]==200 for r in burst),collections.Counter(r[0] for r in burst)
 assert all(r[1].get('Location')=='/waiting-room.html' for r in burst if r[0]==302)
 assert any(r[0]==409 and r[1].get('X-Inertia-Location')=='/waiting-room.html' for r in burst)
 with concurrent.futures.ThreadPoolExecutor(max_workers=20) as pool:
  assert all(r[0]==200 for r in pool.map(lambda _:get('/daftar',{'Cookie':'hakordia_active_form=synthetic'}),range(20)))
  assert all(r[0]==200 for r in pool.map(lambda _:get('/reservasi',method='POST'),range(20)))
  assert all(r[0]==200 for r in pool.map(lambda _:get('/daftar',{'X-Inertia-Partial-Component':'Register'}),range(20)))
 private1=get('/daftar',{'Cookie':'hakordia_active_form=synthetic'});private2=get('/daftar',{'Cookie':'hakordia_active_form=synthetic'})
 assert private1[2]!=private2[2] and private2[1].get('X-Hakordia-Cache')=='BYPASS'
 print(json.dumps({'result':'passed','checks':['HTML/JSON/poll isolated cached variants','Set-Cookie excluded','new form gate and Inertia redirect','active form priority','POST and partial poll unaffected','private form never cached'],'new_form_burst':dict(collections.Counter(r[0] for r in burst))}))
finally:
 subprocess.run(['docker','rm','-f',name],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL);backend.shutdown();backend.server_close();work.cleanup()
