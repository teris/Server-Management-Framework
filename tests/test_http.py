import base64
import contextlib, hashlib, http.cookiejar, http.server, json, os, re, shutil, socket, sqlite3, ssl, subprocess, tempfile, threading, time, urllib.error, urllib.parse, urllib.request
from pathlib import Path
from php_runtime import php_command, fixture_environment
from tls_helpers import certificate_files

ROOT=Path(__file__).resolve().parents[1]
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs):return None
class Client:
    def __init__(self,base):
        self.base=base;self.jar=http.cookiejar.CookieJar();self.opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar),NoRedirect())
    def request(self,path,method='GET',data=None,headers=None):
        body=urllib.parse.urlencode(data).encode() if data is not None else None
        request=urllib.request.Request(self.base+path,data=body,method=method,headers=headers or {})
        try:r=self.opener.open(request,timeout=15)
        except urllib.error.HTTPError as e:r=e
        return r.code,r.read().decode('utf-8',errors='replace'),r.headers
    def token(self,path='/public/login.php'):
        code,body,_=self.request(path);assert code==200,(code,body[:100])
        match=re.search(r'name="csrf-token" content="([a-f0-9]+)"',body);assert match,'Missing CSRF metadata'
        return match[1]
    def sid(self):return next((c.value for c in self.jar if c.name=='server_mgmt_session'),None)
    def login(self,realm,name,password,remember=False):
        path='/src/login.php' if realm=='backend' else '/public/login.php';token=self.token(path)
        data={'csrf_token':token,'password':password,'action':'login',('username' if realm=='backend' else 'email'):name}
        if remember:data['remember']='1'
        return self.request(path,'POST',data)

class Provider(http.server.BaseHTTPRequestHandler):
    calls=[]
    def dispatch(self):
        self.calls.append((self.command,self.path))
        if self.path=='/api2/json/access/ticket':body={'data':{'ticket':'FAKE-sensitive-ticket','CSRFPreventionToken':'FAKE-sensitive-csrf'}}
        elif self.path.endswith('/config'):body={'data':{'vmgenid':'00000000-0000-0000-0000-000000000101'}}
        elif self.path.endswith('/status/current'):body={'data':{'status':'running','vmid':101,'password':'FAKE-response-secret','encryption_key':'FAKE-encryption-secret'}}
        elif self.path.endswith('/status/start'):body={'data':'UPID:isolated-test-task'}
        else:body={'data':[]}
        self.send_response(200);self.send_header('Content-Type','application/json');self.end_headers();self.wfile.write(json.dumps(body).encode())
    do_GET=dispatch;do_POST=dispatch
    def log_message(self,*args):pass

checks=[]
def check(ok,name):checks.append(name);assert ok,name
with tempfile.TemporaryDirectory(prefix='smf-http-') as tmp:
    tmp=Path(tmp);project=tmp/'app';shutil.copytree(ROOT,project,ignore=shutil.ignore_patterns('.git','.codex','node_modules','vendor','config.inc.php','__pycache__'))
    certs=certificate_files(tmp/'certs');provider=http.server.HTTPServer(('127.0.0.1',0),Provider)
    context=ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER);context.load_cert_chain(str(certs/'valid.pem'),str(certs/'valid.key'))
    provider.socket=context.wrap_socket(provider.socket,server_side=True);threading.Thread(target=provider.serve_forever,daemon=True).start()
    configuration=(project/'config/config.example.php').read_text();configuration=re.sub(r"const DB_TYPE\s*=\s*'[^']+';","const DB_TYPE = 'sqlite';",configuration)
    configuration=re.sub(r'const DB_SQLITE_USEING\s*=\s*false;','const DB_SQLITE_USEING = true;',configuration)
    configuration=re.sub(r"const DB_SQLITE_PATH\s*=\s*'[^']+';","const DB_SQLITE_PATH = 'database/http-test.sqlite';",configuration)
    configuration=re.sub(r"const PROXMOX_HOST\s*=\s*'[^']+';",f"const PROXMOX_HOST = 'https://localhost:{provider.server_port}';",configuration)
    configuration=re.sub(r"const PROXMOX_PASSWORD\s*=\s*'[^']+';","const PROXMOX_PASSWORD = 'FAKE-request-secret';",configuration)
    configuration=re.sub(r'const PROXMOX_USEING\s*=\s*false;','const PROXMOX_USEING = true;',configuration)
    config=tmp/'config.php';config.write_text(configuration)
    env=fixture_environment(SMF_CONFIG_FILE=str(config),SMF_PRIVATE_DIR=str(tmp/'private'),SMF_CA_FILE=str(certs/'ca.pem'))
    hashes=json.loads(subprocess.check_output(php_command()+['-r',"echo json_encode([password_hash('Backend test password',PASSWORD_DEFAULT),password_hash('Customer test password',PASSWORD_DEFAULT)]);"],text=True,env=env))
    db=sqlite3.connect(project/'database/http-test.sqlite');db.executescript((project/'install/database-structure-install-sqlite.sql').read_text())
    for uid,username,role in [(1,'admin','admin'),(2,'user','user')]:db.execute("INSERT INTO users (id,username,email,password_hash,full_name,role,active) VALUES (?,?,?,?,?,?,'y')",(uid,username,username+'@example.invalid',hashes[0],username,role))
    for cid in [1,2]:db.execute("INSERT INTO customers (id,first_name,last_name,email,password_hash,status) VALUES (?,?,?,?,?,'active')",(cid,'Customer',str(cid),f'{cid}@example.invalid',hashes[1]))
    db.commit()
    subprocess.run(php_command()+[str(project/'bin/security-migrate.php')],env=env,check=True,capture_output=True)
    fingerprint=json.loads(subprocess.check_output(php_command()+['-r',f"require {json.dumps(str(project/'framework.php'))};require {json.dumps(str(project/'src/core/ResourceAccess.php'))};echo json_encode(ResourceAccess::connectionId('proxmox'));"],env=env,text=True))
    assignment='a'*32;db.execute('INSERT INTO security_resource_assignments (id,subject_realm,subject_id,provider,connection_id,resource_type,external_id,metadata,can_write) VALUES (?,?,?,?,?,?,?,?,?)',(assignment,'customer',1,'proxmox',fingerprint,'qemu','101',json.dumps({'node':'node-a','instance_id':'00000000-0000-0000-0000-000000000101'}),1));db.commit()
    sock=socket.socket();sock.bind(('127.0.0.1',0));port=sock.getsockname()[1];sock.close();log=(tmp/'server.log').open('w+')
    server=subprocess.Popen(php_command()+['-d','log_errors=1','-d','display_errors=0','-S',f'127.0.0.1:{port}','-t',str(project)],cwd=project,env=env,stdout=log,stderr=log)
    try:
        client=Client(f'http://127.0.0.1:{port}')
        for _ in range(100):
            try:client.request('/public/login.php');break
            except urllib.error.URLError:time.sleep(.05)
        for path in ['/src/debug/index.php','/src/debug.php','/src/info.php','/src/auth.php','/src/install.php?force_install=true','/src/setup.php','/src/ajax_ip_mac_reverse.php','/src/inc/manualupdater.php','/src/module/file-editor/Module.php','/src/inc/users.php','/src/inc/users.php/path-info','/src/module/proxmox/templates/main.php/path-info','/test.php']:
            check(client.request(path)[0]==404,'direct execution blocked: '+path)
        check(client.request('/src/api/status.php')[0]==401,'internal status requires authentication')
        check(client.request('/src/download_zone.php?file=unrelated.txt')[0]==401,'temporary-file filename is not a public download')
        check(not Provider.calls,'anonymous requests never initialize providers')
        token=client.token();before=client.sid()
        check(client.request('/public/login.php','POST',{'email':'1@example.invalid','password':'Customer test password'})[0]==403,'password login rejects missing CSRF token')
        check(client.request('/public/contact.php','POST',{'csrf_token':'forged'})[0]==403,'public contact requires valid CSRF token')
        check(client.login('customer','1@example.invalid','Customer test password',True)[0]==303,'customer password login succeeds')
        check(client.sid()!=before,'customer HTTP login rotates session cookie')
        check(client.request('/public/profile.php','POST',{'csrf_token':token,'email':'changed@example.invalid','full_name':'Changed'})[0]==403,'pre-login CSRF token invalid after login')
        code,body,_=client.request(f'/src/api/resources.php?module=proxmox&id={assignment}');check(code==200 and json.loads(body)['data']['status']=='running','owner can read assigned VM through real provider adapter')
        check('FAKE-response-secret' not in body,'provider secret not exposed to owner')
        current=client.token('/public/profile.php')
        code,body,_=client.request('/src/api/resources.php','POST',{'module':'proxmox','id':assignment,'action':'start','csrf_token':current,'node':'wrong-node','vmid':999})
        check(code==200 and json.loads(body)['data']['accepted'],'authorized owner can request VM start')
        check(Provider.calls[-1]==('POST','/api2/json/nodes/node-a/qemu/101/status/start'),'forged node and VMID cannot change remote target')
        other=Client(client.base);check(other.login('customer','2@example.invalid','Customer test password')[0]==303,'second independent customer can login')
        prior=len(Provider.calls);check(other.request(f'/src/api/resources.php?module=proxmox&id={assignment}')[0]==404,'second customer cannot view first customer VM')
        othertoken=other.token('/public/profile.php');check(other.request('/src/api/resources.php','POST',{'module':'proxmox','id':assignment,'action':'stop','csrf_token':othertoken})[0]==404,'second customer cannot control first customer VM')
        check(len(Provider.calls)==prior,'foreign requests do not contact provider')
        backend=Client(client.base);check(backend.login('backend','user','Backend test password')[0]==303,'normal backend login succeeds')
        prior=len(Provider.calls);check(backend.request('/src/index.php')[0]==403,'normal backend user denied global admin interface');check(len(Provider.calls)==prior,'admin rejection precedes provider initialization')
        check(backend.request('/src/account.php')[0]==200,'normal backend user receives scoped account page')
        administrator=Client(client.base);check(administrator.login('backend','admin','Backend test password')[0]==303,'administrator can login')
        count=len(Provider.calls);check(administrator.request('/src/index.php?option=manualupdater')[0]==200,'administrator receives signature-gated update interface')
        csrf=administrator.token('/src/password_change.php')
        sessionfile=tmp/'private/sessions'/('sess_'+administrator.sid())
        serialized=sessionfile.read_text();serialized=re.sub(r'("last_activity";i:)\d+(;)',lambda m:m[1]+str(int(time.time())-120)+m[2],serialized,count=1);sessionfile.write_text(serialized)
        status,body,_=administrator.request('/src/index.php?heartbeat=1');remaining=json.loads(body)
        check(status==200 and remaining['remaining']<=remaining['timeout']-119,'heartbeat reports actual idle expiry without extending it')
        status,body,_=administrator.request('/src/index.php','POST',{'action':'extend_session','csrf_token':csrf});extended=json.loads(body)
        check(status==200 and extended['remaining']>=extended['timeout']-1,'explicit user activity extends server session')
        check(len(Provider.calls)==count,'session management does not initialize providers')
        check(remaining['timeout']==900 and extended['timeout']==900,'backend session has a 15 minute idle timeout')
        serialized=sessionfile.read_text()
        aged=re.sub(r'("last_activity";i:)\d+(;)',lambda m:m[1]+str(int(time.time())-120)+m[2],serialized,count=1)
        sessionfile.write_text(aged)
        code,body,_=administrator.request('/src/index.php','POST',{'core':'admin','action':'get_dashboard_stats','stat':'storage','csrf_token':csrf})
        check(code==200 and json.loads(body)['success'],'passive dashboard refresh succeeds')
        code,body,_=administrator.request('/src/index.php?heartbeat=1')
        check(code==200 and json.loads(body)['remaining']<=781,'dashboard refresh leaves backend expiry unchanged')
        aged=re.sub(r'("last_activity";i:)\d+(;)',lambda m:m[1]+str(int(time.time())-900)+m[2],serialized,count=1)
        sessionfile.write_text(aged)
        check(administrator.request('/src/index.php?heartbeat=1')[0]==401,'backend session is rejected at 900 seconds idle')
        check(administrator.login('backend','admin','Backend test password')[0]==303,'administrator can reauthenticate after idle expiry')
        token=administrator.token('/src/password_change.php'); status,body,_=administrator.request('/src/index.php','POST',{'plugin':'proxmox','action':'getContent','csrf_token':token}); check(status==200 and isinstance(json.loads(body).get('content'),str) and 'proxmox-content' in json.loads(body)['content'],'Proxmox rendering returns a string inside valid JSON')
        status, body, _ = administrator.request('/src/index.php','POST',{'core':'admin','action':'toggle_plugin',
            'plugin_key':'endpoints','enabled':'1','csrf_token':token})
        check(status==200 and json.loads(body)['success'],'endpoint test module is enabled for the fixture')
        status, content, _ = administrator.request('/src/index.php?option=modules&mod=endpoints')
        check(status==200 and 'endpoint-catalog' in content and 'endpoint-confirm-write' in content,
              'endpoint tester renders the framework catalog')
        endpoint = {'plugin':'endpoints','action':'proxy_endpoint','target_module':'proxmox',
                    'target_action':'get_proxmox_nodes','parameters':'{}','csrf_token':token}
        status, body, _ = administrator.request('/src/index.php','POST',endpoint)
        check(status==200 and json.loads(body)['success'] and ('GET','/api2/json/nodes') in Provider.calls,
              'endpoint proxy keeps the outer dispatcher and reaches the configured provider')
        rejected = {**endpoint,'target_action':'get_vm_status','parameters':json.dumps({'node':'pve/../../other','vmid':'100'})}
        calls = len(Provider.calls)
        status, body, _ = administrator.request('/src/index.php','POST',rejected)
        check(status==200 and not json.loads(body)['success'] and len(Provider.calls)==calls,'unsafe endpoint path values are rejected')
        lxc = {**endpoint,'target_action':'get_vm_status','parameters':json.dumps({'node':'node-a','vmid':'100','type':'lxc'})}
        status, body, _ = administrator.request('/src/index.php','POST',lxc)
        check(status==200 and json.loads(body)['success'] and Provider.calls[-1]==('GET','/api2/json/nodes/node-a/lxc/100/status/current'),
              'endpoint tester dispatches container status to the LXC API')
        check('FAKE-encryption-secret' not in body and '[redacted]' in body,'endpoint tester redacts provider encryption keys')
        calls = len(Provider.calls)
        writing = {**endpoint,'target_action':'clone_vm','parameters':json.dumps({'node':'pve','vmid':'100','newid':'101','name':'fixture'})}
        status, body, _ = administrator.request('/src/index.php','POST',writing)
        check(status==200 and not json.loads(body)['success'] and len(Provider.calls)==calls,'endpoint write cannot execute without confirmation')
        status, body, _ = administrator.request('/src/index.php','POST',{**endpoint,'target_module':'admin','target_action':'get_activity_log'})
        check(status==200 and json.loads(body)['success'],'local activity logs work without a provider call')
        check(client.request('/src/api/updates.php')[0]==401, 'customer cannot read framework updates')
        check(administrator.request('/src/api/updates.php')[0]==200, 'administrator can read framework updates')
        check(administrator.request('/src/api/status.php')[0]==200, 'administrator can read internal status')
        check(administrator.request('/src/api/certificates.php?view=local')[0]==200, 'administrator can read agent certificates')
        ticket_url = client.base + '/src/api/tickets.php'
        ticket_body = json.dumps({'subject':'HTTP fixture','email':'customer@example.invalid','priority':'low','message':'Fixture'}).encode()
        def create_ticket(payload):
            req = urllib.request.Request(ticket_url, data=payload, headers={'X-CSRF-Token':client.token('/public/profile.php'),'Content-Type':'application/json'})
            try: response = client.opener.open(req, timeout=10)
            except urllib.error.HTTPError as error: response = error
            return response.code, json.load(response)
        check(create_ticket(b'{"subject":[]}')[0]==400, 'public ticket endpoint validates JSON field types')
        issued = [create_ticket(ticket_body) for _ in range(2)]
        check(all(code==200 and data['success'] for code,data in issued) and
              len({data['ticket_number'] for _,data in issued})==2,'public ticket endpoint issues unique ticket numbers within one second')
        download = '/src/api/monitor-ingest.php?download=agent'
        check(client.request(download)[0] == 401, 'agent package requires an agent key')
        token = administrator.token('/src/password_change.php')
        status, body, _ = administrator.request('/src/api/monitor.php', 'POST',
                                                {'action': 'create', 'name': 'HTTP fixture', 'csrf_token': token})
        check(status == 200 and 'token' in json.loads(body), 'admin registers an installation key')
        agent = json.loads(body)
        status, body, headers = client.request(download, headers={'X-SMF-Agent-Token': agent['token']})
        check(status == 200 and headers.get_content_type() == 'application/octet-stream',
              'registered agent key downloads the installer without an admin session')
        check('\r' not in body and agent['token'] not in body, 'installer uses LF and contains no credentials')
        entries = re.findall(r"""base64 -d > "\$staging/([^"]+)" <<'SMF_FILE'\n(.*?)\nSMF_FILE""", body, re.S)
        check(len(entries) == 12, 'installer contains service, probe, updater and version files')
        for filename, encoded in entries:
            check(base64.b64decode(encoded.replace('\n', ''), validate=True) ==
                  (ROOT / 'integrations' / 'monitor-agent' / filename).read_bytes(),
                  'installer payload is byte-exact: ' + filename)
        # Older deployments replace the plugin catalogue with a private PHP configuration.
        legacy = tmp / 'private/config/system.local.php'
        legacy.write_text('<?php $plugins = [];')
        status, content, _ = administrator.request('/src/index.php?option=portainer')
        check(status == 200 and 'portainer-form' in content and 'aria-current="page"' in content,
              'Portainer is registered in the admin UI even when a legacy config replaces the module catalogue')
        status, inventory, _ = administrator.request('/src/index.php', 'POST',
            {'plugin': 'portainer', 'action': 'inventory', 'csrf_token': token})
        check(status == 200 and json.loads(inventory) == {'success': True, 'data': {'configured': False}},
              'Portainer inventory works through the shared module dispatcher without credentials')
        legacy.write_text("<?php $plugins = ['portainer' => ['enabled' => false]];")
        check(administrator.request('/src/api/monitor.php?view=portainer')[0] == 403,
              'an explicit Portainer module override disables the previous API entry point')
        legacy.unlink()
        # Monitor cards hide absent checks and the certificate archive uses the modular dispatcher.
        archive_target = 'a' * 64
        report = {'management_protocol': 1, 'checks': {
            'docker': {'state':'ok', 'summary':'3 running', 'metrics':{'running':3,'stopped':4}},
            'mysql': {'state':'absent', 'summary':'Fixture MySQL absent'},
            'php': {'state':'ok', 'summary':'Fixture', 'metrics':{'versions':[{'version':'8.5','workers':2,'limit':7}]}},
            'certificates': {'state':'critical','summary':'Fixture expired <test>','metrics':{
                 'archive_candidates':[archive_target],
                 'certificates':[{'archive_key':archive_target,'domain':'expired.fixture.example','days':-3}]}}
        }}
        def agent_report(payload):
            data = json.dumps(payload).encode()
            request = urllib.request.Request(client.base + '/src/api/monitor-ingest.php', data=data,
                headers={'X-SMF-Agent-Token':agent['token'],'Content-Type':'application/json'})
            with client.opener.open(request,timeout=10) as response:
                return json.load(response)
        agent_report(report)
        status, content, _ = administrator.request('/src/index.php?option=monitor')
        check(status == 200 and '3 / 7' in content and 'PHP 8.5-FPM' in content and '2 / 7' in content and
              'Fixture MySQL absent' not in content and 'data-monitor-report=' not in content,
              'compact cards show actual metrics, without details or absent checks')
        status, content, _ = administrator.request('/src/api/monitor.php?view=summary&server=' + agent['id'])
        card = json.loads(content)['reports'][agent['id']]
        check(status == 200 and 'data-status="critical"' in card and '<strong>Zertifikate</strong>' in card and
              'Fixture expired &lt;test&gt;' in card and 'Fixture MySQL absent' not in card,
              'refreshed card marks the critical check and escapes its reported reason')
        status, content, _ = administrator.request('/src/index.php?option=monitor&server=' + agent['id'])
        check(status == 200 and 'data-monitor-report=' in content and 'Fixture MySQL absent' not in content,
              'single-server view contains administrative and detail sections')
        status, content, _ = administrator.request('/src/index.php?option=modules&mod=certificates')
        check(status == 200 and 'cert-archive-confirm' in content, 'certificate screen is registered as a framework module')
        check(administrator.request('/src/index.php?option=system&tab=plugins')[0] == 303 and
              'name="plugin_key[]"' not in administrator.request('/src/index.php?option=system')[1],
              'old plugin management redirects to the current module centre')
        status, content, _ = administrator.request('/src/index.php?option=modules&mod=proxmox')
        check(status == 200 and 'href="?option=modules&amp;mod=proxmox"' in content and
              'Aktive Module' in content and 'data-module-toggle' not in content,
              'active provider module has a direct sidebar link')
        status, content, headers = administrator.request('/src/api/certificates.php?download=cleanup')
        check(status == 200 and 'smf-certificate-cleanup.py' in headers['Content-Disposition'] and
              content.startswith('#!/usr/bin/env python3') and 'def archive(' in content and 'def cleanup(' in content and
              client.request('/src/api/certificates.php?download=cleanup')[0] in (401,403),
              'agentless certificate cleanup is an authenticated standalone download')
        local_api = '/src/api/certificates.php?view=local'
        check(json.loads(administrator.request(local_api)[1])['servers'][0]['checks'].keys()=={'certificates'},
              'certificate module inventory exposes only certificate checks')
        def switch(module, enabled):
            return json.loads(administrator.request('/src/index.php','POST', {
                'core':'admin','action':'toggle_plugin','plugin_key':module,'enabled':enabled,'csrf_token':token})[1])
        check(switch('monitor','0')['success'] and administrator.request('/src/api/monitor.php')[0]==403 and
              administrator.request('/src/index.php?option=monitor')[0]==404 and
              json.loads(administrator.request(local_api)[1])['available'] is False,
              'monitor switch persists across dashboard and agent API requests')
        check(switch('monitor','1')['success'] and administrator.request('/src/api/monitor.php')[0]==200,
              'monitor can be re-enabled with its agents intact')
        check(switch('certificates','0')['success'] and administrator.request(local_api)[0]==403 and
              administrator.request('/src/api/monitor.php')[0]==200 and switch('certificates','1')['success'],
              'certificate module can be toggled independently of monitoring')
        base_archive = {'plugin':'certificates','action':'archive','host':agent['id'],'target':archive_target,'csrf_token':token}
        status, content, _ = administrator.request('/src/index.php','POST', base_archive)
        check(status == 200 and not json.loads(content)['success'], 'certificate archive requires explicit confirmation')
        status, content, _ = administrator.request('/src/index.php','POST', {**base_archive,'confirmed':'1'})
        queued = json.loads(content)
        check(status == 200 and queued['success'] and queued['data']['status']=='queued',
              'registered archive candidate can be queued through the certificate module')
        job = agent_report(report)['operation']
        check(job['action']=='archive' and job['target']==archive_target, 'agent receives the typed archive operation')
        cert_metrics = report['checks']['certificates']['metrics']
        cert_metrics['certificates'][0].update(id='expired.fixture.example', check_key=archive_target)
        cert_metrics['check_candidates'] = [archive_target]
        cert_metrics['delete_candidates'] = [archive_target]
        report['operation_result'] = {'id':job['id'],'status':'succeeded'}
        agent_report(report)
        status, response, _ = administrator.request('/src/index.php','POST', {**base_archive,'action':'check','confirmed':'1'})
        queued = json.loads(response)['data']
        check(status==200 and queued['action']=='check' and agent_report(report)['operation']['id']==queued['id'],
              'the certificate module queues a typed read-only check on the agent')
        report['operation_result'] = {'id':queued['id'],'status':'succeeded'}
        agent_report(report)
        delete = {**base_archive,'action':'delete','confirmed':'1'}
        status, response, _ = administrator.request('/src/index.php','POST', {**delete,'confirmation_name':'other.example'})
        check(status==200 and not json.loads(response)['success'], 'certificate deletion checks the exact stored name')
        status, response, _ = administrator.request('/src/index.php','POST', {**delete,'confirmation_name':'expired.fixture.example'})
        check(status==200 and json.loads(response)['data']['action']=='delete' and agent_report(report)['operation']['action']=='delete',
              'confirmed deletion is queued only for the advertised exact target')
        key = tmp / 'agent-signing.pem'
        package = project / 'deploy/agent-release.json'
        subprocess.run(['openssl','genpkey','-algorithm','RSA','-pkeyopt','rsa_keygen_bits:2048','-out',str(key)],
                       stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,check=True)
        subprocess.run(['python3',str(project/'bin/build-agent-release.py'),'--key',str(key),'--output',str(package)],
                       stdout=subprocess.DEVNULL,check=True)
        signed = json.loads(package.read_bytes())
        target = hashlib.sha256(base64.b64decode(signed['payload'])).hexdigest()
        trust = hashlib.sha256(signed['public_key'].encode()).hexdigest()
        version = json.loads(base64.b64decode(signed['payload']))['version']
        status, trusted_installer, _ = client.request(download, headers={'X-SMF-Agent-Token':agent['token']})
        check(status==200 and 'release-public.pem' in trusted_installer and 'version.txt' in trusted_installer,
              'initial installer provisions the signed release trust anchor')
        api = f'/src/api/monitor.php?view=agent-release&server={agent["id"]}'
        check(json.loads(administrator.request(api)[1])['state']=='bootstrap', 'old agents require initial setup')
        report['agent_release'] = {'version':'3.11.2','release_key':trust}
        agent_report(report)
        check(json.loads(administrator.request(api)[1])['digest']==target, 'newer signed release matches the per-agent key')
        inputs = {'id':agent['id'],'kind':'agent','operation':'upgrade','action':'operation','target':target,'csrf_token':token}
        check(administrator.request('/src/api/monitor.php','POST',inputs)[0]==400,'agent update needs explicit confirmation')
        status, response, _ = administrator.request('/src/api/monitor.php','POST',{**inputs,'confirmed':'1'})
        queued = json.loads(response)
        check(status==200 and queued['status']=='queued','admin can queue a verified version')
        release_route = f'/src/api/monitor-ingest.php?download=release&digest={target}&job={queued["id"]}'
        auth = {'X-SMF-Agent-Token':agent['token']}
        check(client.request(release_route,headers=auth)[0]==404,'queued update is not downloadable before agent claim')
        operation = agent_report(report)['operation']
        check(operation == {'id':queued['id'],'kind':'agent','target':target,'action':'upgrade'},'agent receives only the typed update')
        status, content, _ = client.request(release_route,headers=auth)
        check(status==200 and content.encode()==package.read_bytes(),'agent can fetch only the approved signed release')
        report['agent_release']['version'] = version
        report['operation_result'] = {'id':queued['id'],'status':'succeeded','detail':'Fixture upgraded'}
        agent_report(report)
        current_release=json.loads(administrator.request(api)[1])
        check(current_release['state']=='current' and current_release['jobs'][0]['status']=='succeeded' and
              client.request(release_route,headers=auth)[0]==404,'reconnected version completes and closes update authorization')
        check(client.request('/public/support.php?debug=1')[0]==404,'customer cannot enable internal support diagnostics')
        check(client.request('/public/dashboard.php?logout=1')[0]==405,'GET cannot log out customer')
        current=client.token('/public/profile.php');check(client.request('/public/dashboard.php','POST',{'action':'logout','csrf_token':current})[0]==303,'POST logout succeeds')
        check(client.request('/public/profile.php')[0]==303,'logout invalidates customer session')
        check(client.request('/public/profile.php/path-info')[0]==303,'PATH_INFO cannot bypass protected customer page')
        # A deliberate account and IP bucket shares limits across fresh sessions.
        limiter=Client(client.base)
        for attempt in range(5):
            csrf=limiter.token();status=limiter.request('/public/login.php','POST',{'email':'unknown@example.invalid','password':'wrong','csrf_token':csrf})[0]
            if status==429:break
        check(status==429,'login limit persists across browser sessions')
        csrf=limiter.token('/public/login.php/path-info')
        check(limiter.request('/public/login.php/path-info','POST',{'email':'unknown@example.invalid','password':'wrong','csrf_token':csrf})[0]==429,'PATH_INFO cannot bypass login rate limit')
        log.flush();contents=(tmp/'server.log').read_text();check(all(x not in contents for x in ['FAKE-request-secret','FAKE-sensitive-ticket','FAKE-sensitive-csrf','FAKE-response-secret']),'server logs contain no fixture provider credentials')
        print(json.dumps({'checks':len(checks),'failed':0,'provider_calls':len(Provider.calls)}))
    except Exception:
        log.flush();print((tmp/'server.log').read_text()[-5000:]);raise
    finally:
        server.terminate();server.wait(timeout=5);log.close();db.close();provider.shutdown();provider.server_close()
