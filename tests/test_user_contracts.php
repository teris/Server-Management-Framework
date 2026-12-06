<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/bootstrap.php';require_once dirname(__DIR__).'/src/core/UserAdministration.php';require_once dirname(__DIR__).'/src/core/ProviderUserActions.php';
$checks=0;function userCheck($ok,$name){global$checks;$checks++;if(!$ok)throw new RuntimeException('Failed: '.$name);}
testLogin('backend',1);
class UserAdapterFixture {
    public array $calls=[];public bool $fail=false;public $host='https://fixture.invalid';
    public function __call($name,$arguments){$this->calls[]=[$name,$arguments];if($this->fail)return['success'=>false,'error'=>'FIXTURE_REJECTION'];if(in_array($name,['getClients','getUsers','getProxmoxUsers'],true))return[['userid'=>'fixture@pve','email'=>'fixture@example.invalid','password'=>'fixture-must-not-leak']];return['success'=>true];}
    public function createUser($data){return $this->__call(__FUNCTION__,[$data]);}
    public function createProxmoxUser($data){return $this->__call(__FUNCTION__,[$data]);}
    public function getClients($filter=[]){return $this->__call(__FUNCTION__,[$filter]);}
    public function createClient($data){return $this->__call(__FUNCTION__,[$data]);}
    public function updateClient($id,$data){return $this->__call(__FUNCTION__,[$id,$data]);}
    public function deleteClient($id){return $this->__call(__FUNCTION__,[$id]);}
    public function updateProxmoxUser($id,$data){return $this->__call(__FUNCTION__,[$id,$data]);}
    public function deleteProxmoxUser($id){return $this->__call(__FUNCTION__,[$id]);}
    public function removeUser($email){return $this->__call(__FUNCTION__,[$email]);}
    public function getUsers(){return $this->__call(__FUNCTION__,[]);}
    public function getProxmoxUsers(){return $this->__call(__FUNCTION__,[]);}
    public function makeRequest($method,$url,$data=null){$this->calls[]=[__FUNCTION__,[$method,$url,$data]];return $this->fail?false:['data'=>null];}
}
$adapters=[];foreach(['proxmox','ispconfig','ogp']as$provider){$adapters[$provider]=new UserAdapterFixture();$pairs[$provider]=[$adapters[$provider],$adapters[$provider]];}$manager=new ServiceManager($pairs);
foreach(['getISPConfigUsers','editOGPUser','editProxmoxUser','editISPConfigUser','deleteOGPUser','deleteISPConfigUser','createISPConfigUser','updateOGPUserPassword','updateProxmoxUserPassword','updateISPConfigUserPassword']as$method)userCheck(method_exists($manager,$method),'legacy method implemented: '.$method);
userCheck(ProviderResult::succeeded($manager->createOGPUser('newuser','Provider test password','First','Last',['email'=>'new@example.invalid'])),'old OGP creation signature accepted');userCheck(is_array($adapters['ogp']->calls[0][1][0]),'OGP receives a payload rather than a scalar username');
userCheck(ProviderResult::succeeded($manager->createProxmoxUser(['username'=>'newuser','password'=>'Provider test password'])),'payload creation signature remains valid');
userCheck(ProviderResult::succeeded($manager->editISPConfigUser(7,'changed@example.invalid','Changed')),'ISPConfig edit reaches existing update contract');$last=end($adapters['ispconfig']->calls);userCheck($last[0]==='updateClient'&&$last[1][0]===7&&$last[1][1]['email']==='changed@example.invalid','ISPConfig id and payload order correct');
userCheck($manager->updateOGPUserPassword('x@example.invalid','Provider test password')['error']==='UNSUPPORTED_OPERATION','unsupported OGP password operation rejected');userCheck($manager->editOGPUser('x@example.invalid','y@example.invalid','Name')['success']===false,'unsupported OGP edit does not report success');
userCheck(ProviderResult::succeeded($manager->updateProxmoxUserPassword('fixture@pve','Provider test password')),'Proxmox password endpoint succeeds');$last=end($adapters['proxmox']->calls);userCheck($last[1][0]==='PUT'&&str_ends_with($last[1][1],'/access/password')&&$last[1][2]['userid']==='fixture@pve','dedicated Proxmox password endpoint and user id used');
userCheck(!$manager->updateProxmoxUserPassword('root@pam','Provider test password')['success'],'unmanaged authentication realm cannot be reset');
$actions=new ProviderUserActions($manager);
foreach(['proxmox'=>'fixture@pve','ispconfig'=>'7','ogp'=>'fixture@example.invalid']as$provider=>$id){
 foreach(['list','create','delete']as$action){$result=$actions->execute($provider,$action,['external_id'=>$id,'username'=>'created','name'=>'Created','email'=>'created@example.invalid','password'=>'Provider test password']);userCheck($result['success'],'offered provider action '.$provider.'/'.$action);if($action==='list')userCheck(strpos(json_encode($result),'fixture-must-not-leak')===false,'provider listing filters credentials');}
}
$blocked=false;try{$actions->execute('proxmox','delete',['external_id'=>'../root@pve']);}catch(InvalidArgumentException$e){$blocked=true;}userCheck($blocked,'malformed external identity rejected before transport');
$adapters['proxmox']->fail=true;$result=$actions->execute('proxmox','delete',['external_id'=>'fixture@pve']);userCheck(!$result['success'],'truthy provider error array is not treated as success');$adapters['proxmox']->fail=false;
$service=new UserAdministration($db,$manager,new EmailTemplateManager($db,fn()=>true));$created=$service->save('backend',['username'=>'partial-test','email'=>'partial@example.invalid','role'=>'user','active'=>'y','password'=>'Local test user password']);$id=$created['id'];
foreach(['proxmox'=>'fixture@pve','ispconfig'=>'7']as$provider=>$external)$db->prepare('INSERT INTO user_permissions (user_id,permission_type,resource_id,granted_by) VALUES (?,?,?,1)')->execute([$id,$provider,$external]);
$adapters['ispconfig']->fail=true;$result=$service->delete('backend',$id,['proxmox','ispconfig']);userCheck(!$result['success'],'partial external deletion is reported');userCheck((int)$db->query('SELECT COUNT(*) FROM users WHERE id='.$id)->fetchColumn()===1,'partial deletion retains local account');userCheck((int)$db->query('SELECT COUNT(*) FROM user_permissions WHERE user_id='.$id)->fetchColumn()===2,'partial deletion retains recovery mappings');
$adapters['ispconfig']->fail=false;userCheck($service->delete('backend',$id,[])['success'],'explicit local-only removal detaches without additional provider calls');
$all=implode('',array_map(fn($a)=>json_encode($a->calls),$adapters));userCheck(strpos(json_encode($actions->execute('ogp','password',[])),'Provider test password')===false,'unsupported action response contains no password');
class OgpCredentialTransportFixture extends OGPGet {
    public array $calls=[];public bool $reject=false;
    public function __construct(){$this->host='https://ogp.example.invalid';$this->user='fixture-operator';$this->password='fixture-panel-password';$this->token=str_repeat('b',64);}
    public function createTokenForTest():void{$this->authenticate();}
    public function makeRequest($method,$url,$data=null){$this->calls[]=[$method,$url,$data];return $this->reject?['status'=>'400','message'=>'Invalid login information']:['status'=>'200','message'=>str_contains($url,'token/create')?str_repeat('c',64):'admin'];}
}
$ogpTransport=new OgpCredentialTransportFixture();$ogpTransport->testToken();$call=$ogpTransport->calls[0];userCheck($call[0]==='POST'&&$call[2]['token']===str_repeat('b',64),'existing OGP adapter checks token in POST body');userCheck(!str_contains($call[1],str_repeat('b',64)),'existing OGP adapter never places token in URL');$ogpTransport->createTokenForTest();$call=$ogpTransport->calls[1];userCheck($call[0]==='POST'&&$call[2]['password']==='fixture-panel-password'&&!str_contains($call[1],'fixture-panel-password'),'explicit OGP authentication keeps panel credentials in POST body');$ogpTransport->reject=true;$blocked=false;try{$ogpTransport->createTokenForTest();}catch(Exception $e){$blocked=true;}userCheck($blocked,'OGP authentication cannot accept an error message as token');
class OvhMacFixture {
    public function makeRequest(string $method, string $url, mixed $data = null): array
    {
        if ($method !== 'GET') throw new RuntimeException('Unexpected fixture write');
        $mac = '/dedicated/server/fixture/virtualMac';
        return match (rawurldecode(parse_url($url, PHP_URL_PATH))) {
            '/1.0/dedicated/server' => ['fixture'],
            '/1.0' . $mac => ['02:00:00:00:00:01'],
            '/1.0' . $mac . '/02:00:00:00:00:01' => ['type' => 'ovh'],
            '/1.0' . $mac . '/02:00:00:00:00:01/virtualAddress' => ['192.0.2.1'],
            '/1.0' . $mac . '/02:00:00:00:00:01/virtualAddress/192.0.2.1' => ['virtualMachineName' => 'fixture-vm'],
            default => throw new RuntimeException('Unknown OVH fixture path'),
        };
    }
}
$ovhFixture = new OvhMacFixture();
$inventory = (new ServiceManager(['ovh' => [$ovhFixture, $ovhFixture]]))->getCompleteVirtualMacInfo();
$userMac = $inventory['fixture']['virtualMacs'][0];
userCheck($userMac instanceof VirtualMac && $inventory['fixture']['totalIPs'] === 1 &&
    $userMac->ips[0] === ['ipAddress' => '192.0.2.1', 'virtualMachineName' => 'fixture-vm'],
    'OVH inventory maps MAC and IP data without treating DTOs as identifiers');
class OvhMacWriteFixture extends OVHPost {
    public array $requests = [];
    public function __construct() {}
    public function makeRequest($method, $url, $data = null) {
        $this->requests[] = [$method, $url, $data];
        return ['taskId' => 1];
    }
}
$ovhWrite = new OvhMacWriteFixture();
userCheck(!ProviderResult::succeeded($ovhWrite->createVirtualMac('fixture', 'fixture-vm')) && !$ovhWrite->requests,
    'OVH MAC setup requires an additional IPv4 address before contacting the provider');
$ovhWrite->createVirtualMac('fixture', 'fixture-vm', 'ovh', '192.0.2.1');
$ovhWrite->addVirtualMacIP('fixture', '02:00:00:00:00:01', '192.0.2.2', 'fixture-vm');
userCheck($ovhWrite->requests[0][2] === ['ipAddress' => '192.0.2.1', 'virtualMachineName' => 'fixture-vm', 'type' => 'ovh'] &&
    $ovhWrite->requests[1][2] === ['ipAddress' => '192.0.2.2', 'virtualMachineName' => 'fixture-vm'],
    'OVH MAC creation and IP assignment use the documented wire fields');
echo json_encode(['checks'=>$checks,'failed'=>0,'live_provider_mutations'=>0])."\n";
