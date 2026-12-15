<?php
declare(strict_types=1);
namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Registry\ProviderRegistry;

final class CommunityScripts
{
    public const READ_ACTIONS=['catalogue','detail','jobs','status','probe'];
    private const SECRET_PARAMETERS=['password','ssh_public_key'];
    private static function string(array $data,string $key,string $default=''): string
    {
        $value=$data[$key]??$default;if(!is_string($value)||strlen($value)>65536||str_contains($value,"\0"))throw new RuntimeException('pve_script_invalid');return $value;
    }
    private static function object(array $data,string $key): array{if(!is_array($data[$key]??null))throw new RuntimeException('pve_script_invalid');return $data[$key];}
    private static function find(CommunityCatalog $catalogue,string $slug): array
    {
        $result=$catalogue->catalogue();foreach($result['data']['scripts'] as $script)if($script['slug']===$slug&&!$script['is_dev'])return $script;
        throw new RuntimeException('pve_script_invalid');
    }
    private static function variant(array $detail,string $variant): array
    {
        $methods=$detail['install_methods']??[];foreach($methods as $method)if(($method['type']??'default')===$variant)return $method;
        if($variant==='default'&&!$methods)return ['type'=>'default','resources'=>[],'script'=>null];throw new RuntimeException('pve_script_invalid');
    }
    private static function source(CommunityCatalog $catalogue,array $script,array $detail,string $variant): array
    {
        $method=self::variant($detail,$variant);$url=CommunityCatalog::scriptUrl($script['type'],$script['slug'],is_string($method['script']??null)?$method['script']:null);
        return $catalogue->source($url);
    }
    public static function parameterFields(array $script,array $detail,array $metadata,array $source): array
    {
        $fields=[];$type=$script['type'];$method=self::variant($detail,'default');$resources=$method['resources']??[];
        $advanced=in_array($type,['lxc','turnkey','vm'],true)&&preg_match('/build\.func|vm_start_script/',$source['code']);
        if($advanced){
            $fields=[
                'ctid'=>['type'=>'number','default'=>(int)($metadata['next_id']??100),'min'=>100,'max'=>999999999],
                'hostname'=>['type'=>'text','default'=>preg_replace('/[^a-z0-9-]/','-',$script['slug'])],
                'cpu'=>['type'=>'number','default'=>max(1,(int)($resources['cpu']??2)),'min'=>1,'max'=>128],
                'ram'=>['type'=>'number','default'=>max(128,(int)($resources['ram']??2048)),'min'=>128,'max'=>1048576],
                'disk'=>['type'=>'number','default'=>max(1,(int)($resources['hdd']??8)),'min'=>1,'max'=>65536],
                'storage'=>['type'=>'select','default'=>'','options'=>[]],
                'bridge'=>['type'=>'select','default'=>array_key_first(ProxmoxForms::bridges($metadata))??'','options'=>ProxmoxForms::bridges($metadata)],
                'vlan'=>['type'=>'text','default'=>''],
                'password'=>['type'=>'password','default'=>''],
                'ssh_public_key'=>['type'=>'textarea','default'=>''],
                'ip4'=>['type'=>'text','default'=>'dhcp'],
                'gateway4'=>['type'=>'text','default'=>''],
            ];
            foreach($metadata['storage']??[] as $storage)if(($storage['active']??1)&&in_array($type==='vm'?'images':'rootdir',explode(',',$storage['content']??''),true))$fields['storage']['options'][$storage['storage']]=$storage['storage'];
            $fields['storage']['default']=array_key_first($fields['storage']['options'])??'';
            if($type!=='vm'){
                $fields['unprivileged']=['type'=>'select','default'=>'1','options'=>['1'=>t('pve_unprivileged'),'0'=>t('pve_privileged')]];
                $fields['template_storage']=['type'=>'select','default'=>'','options'=>[]];foreach($metadata['storage']??[] as $storage)if(($storage['active']??1)&&in_array('vztmpl',explode(',',$storage['content']??''),true))$fields['template_storage']['options'][$storage['storage']]=$storage['storage'];$fields['template_storage']['default']=array_key_first($fields['template_storage']['options'])??'';
            }else{
                foreach(['iso_storage'=>'iso','snippet_storage'=>'snippets'] as $name=>$content){$fields[$name]=['type'=>'select','default'=>'','options'=>[''=>t('pve_provider_default')]];foreach($metadata['storage']??[] as $storage)if(($storage['active']??1)&&in_array($content,explode(',',$storage['content']??''),true))$fields[$name]['options'][$storage['storage']]=$storage['storage'];}
            }
        }
        foreach($detail['app_vars']??[] as $app){
            $name=$app['name']??'';if(!is_string($name)||!preg_match('/^var_[a-zA-Z0-9_]{1,60}$/D',$name)||count($fields)>100)continue;
            $field=['type'=>in_array($app['type']??'', ['boolean','select'],true)?'select':'text','default'=>(string)($app['default']??''),'label'=>strip_tags((string)($app['label']??$name)),'help'=>strip_tags((string)($app['help']??''))];
            if(($app['type']??'')==='boolean')$field['options']=['no'=>t('disabled'),'yes'=>t('enabled')];
            elseif(($app['type']??'')==='select'){$field['options']=[];foreach($app['options']??[] as $option)if(is_scalar($option))$field['options'][(string)$option]=(string)$option;}
            if(preg_match('/pass|pw$|secret|token|key/i',$name))$field['type']='password';
            $fields[$name]=$field;
        }
        return ['advanced'=>(bool)$advanced,'fields'=>$fields];
    }
    public static function environment(array $script,array $detail,array $metadata,array $source,string $mode,array $parameters): array
    {
        $definition=self::parameterFields($script,$detail,$metadata,$source);$fields=$definition['fields'];
        if(!in_array($mode,['standard','advanced'],true)||($mode==='advanced'&&!$definition['advanced'])||array_diff(array_keys($parameters),array_keys($fields)))throw new RuntimeException('pve_script_invalid');
        $environment=['mode'=>'default','PHS_SILENT'=>'1'];$method=self::variant($detail,'default');$resources=$method['resources']??[];
        if(!empty($resources['os']))$environment['var_os']=strtolower($resources['os']);if(!empty($resources['version']))$environment['var_version']=(string)$resources['version'];
        if($script['type']==='vm')$environment+=['VM_UNATTENDED'=>'1','VM_START'=>'yes'];
        if($mode==='standard')return $environment;
        $v=[];foreach($fields as $key=>$field){
            $value=$parameters[$key]??$field['default'];if(!is_string($value)&&!is_int($value))throw new RuntimeException('pve_script_invalid');$value=(string)$value;
            if(str_contains($value,"\0")||strlen($value)>16384)throw new RuntimeException('pve_script_invalid');
            if($field['type']==='number'&&(!ctype_digit($value)||(int)$value<$field['min']||(int)$value>$field['max']))throw new RuntimeException('pve_script_invalid');
            if($field['type']==='select'&&!array_key_exists($value,$field['options']))throw new RuntimeException('pve_script_invalid');$v[$key]=$value;
        }
        if(!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9-]{0,62}$/D',$v['hostname']))throw new RuntimeException('pve_script_invalid');
        if($v['vlan']!==''&&(!ctype_digit($v['vlan'])||(int)$v['vlan']<1||(int)$v['vlan']>4094))throw new RuntimeException('pve_script_invalid');
        ProxmoxForms::key($v['ssh_public_key']);ProxmoxForms::ip($v['ip4']);ProxmoxForms::gateway($v['gateway4']);
        if($v['password']!==''&&(strlen($v['password'])<12||strlen($v['password'])>512))throw new RuntimeException('pve_script_invalid');
        if($script['type']==='vm'){
            $map=['ctid'=>'VM_VMID','hostname'=>'VM_HOSTNAME','cpu'=>'VM_CORES','ram'=>'VM_RAM','disk'=>'VM_DISK_SIZE','storage'=>'VM_STORAGE','bridge'=>'VM_BRIDGE','vlan'=>'VM_VLAN'];
            foreach($map as $field=>$wire)$environment[$wire]=$v[$field].($field==='disk'?'G':'');
            if($v['iso_storage']!=='')$environment['VM_ISO_STORAGE']=$v['iso_storage'];if($v['snippet_storage']!=='')$environment['CLOUDINIT_SNIPPET_STORAGE']=$v['snippet_storage'];
            if($v['password']!==''||$v['ssh_public_key']!==''||$v['ip4']!=='dhcp')$environment+=['VM_CLOUD_INIT'=>'yes','CLOUDINIT_ENABLE'=>'yes','CLOUDINIT_USER'=>'root','CLOUDINIT_PASSWORD'=>$v['password'],'CLOUDINIT_SSH_KEYS'=>$v['ssh_public_key'],'CLOUDINIT_NETWORK_MODE'=>$v['ip4']==='dhcp'?'dhcp':'static','CLOUDINIT_IP'=>$v['ip4'],'CLOUDINIT_GW'=>$v['gateway4']];
        }else{
            $map=['ctid'=>'var_ctid','hostname'=>'var_hostname','cpu'=>'var_cpu','ram'=>'var_ram','disk'=>'var_disk','storage'=>'var_container_storage','template_storage'=>'var_template_storage','bridge'=>'var_brg','vlan'=>'var_vlan','unprivileged'=>'var_unprivileged','password'=>'var_pw','ssh_public_key'=>'var_ssh_authorized_key','ip4'=>'var_net','gateway4'=>'var_gateway'];foreach($map as $field=>$wire)$environment[$wire]=$v[$field];$environment['var_ssh']=$v['ssh_public_key']!==''?'yes':'no';
        }
        foreach($v as $key=>$value)if(str_starts_with($key,'var_'))$environment[$key]=$value;
        return $environment;
    }
    public static function show(array $route,Auth $auth,array $catalog,bool $submitted,array $providers,ProviderRegistry $registry,Inventory $inventory,DatabaseManager $database): void
    {
        $state=getenv('SMF_WEBUI_STATE_DIR')?:dirname(__DIR__,3).'/var/webui';$catalogue=new CommunityCatalog($state);$provider=$registry->get('proxmox');$jobs=new CommunityJobs($database,$provider,$state);
        if(($_GET['view']??'')!=='community-api'){
            if($submitted){http_response_code(405);throw new RuntimeException('method_unavailable');}
            $nodes=$inventory->snapshot('proxmox')['nodes']??[];$translations=array_replace(LanguageManager::getInstance()->loadModuleTranslations('core'),LanguageManager::getInstance()->loadModuleTranslations('proxmox'));
            require dirname(__DIR__).'/Modules/proxmox/community.php';return;
        }
        header('Content-Type: application/json; charset=UTF-8');
        try{
            if(!$submitted||!Csrf::valid($_POST['csrf']??null))throw new RuntimeException('csrf_failed');
            $input=json_decode(View::text('payload'),true,64,JSON_THROW_ON_ERROR);if(!is_array($input))throw new RuntimeException('pve_script_invalid');$action=self::string($input,'action');
            if(in_array($action,self::READ_ACTIONS,true)&&session_status()===PHP_SESSION_ACTIVE)session_write_close();
            if($action==='catalogue')$result=$catalogue->catalogue();
            elseif($action==='sync'){
                if(!$auth->allows('operate'))throw new RuntimeException('action_forbidden');$result=$catalogue->catalogue(true);
            }elseif($action==='jobs')$result=$auth->allows('operate')?$jobs->list($auth):[];
            elseif($action==='status')$result=$jobs->status($auth,self::string($input,'id'),(int)($input['offset']??0));
            elseif($action==='retry'){
                ActionPolicy::write($auth);$result=$jobs->retryPlan($auth,self::string($input,'id'));
                $database->record($auth->username(),'proxmox','community_retry_prepared',$result['slug'],true);
            }
            elseif(in_array($action,['input','cancel'],true))$result=$jobs->control($auth,self::string($input,'id'),$action,self::string($input,'text'));
            elseif($action==='probe'){
                if(!$auth->allows('operate'))throw new RuntimeException('action_forbidden');
                $connection=self::object($input,'connection');$probe=$provider->hostRequest('probe',['host'=>self::string($connection,'host'),'port'=>(int)($connection['port']??22),'username'=>self::string($connection,'username','root')])->jsonSerialize();
                if(!$probe['success'])throw new RuntimeException('pve_ssh_probe_failed');$result=$probe['data'];
            }elseif(in_array($action,['detail','prepare','start'],true)){
                $script=self::find($catalogue,self::string($input,'slug'));$detailResult=$catalogue->detail($script['slug']);$detail=$detailResult['data'];$sourceResult=self::source($catalogue,$script,$detail,'default');$source=$sourceResult['data'];
                if($detailResult['stale']||$sourceResult['stale'])throw new RuntimeException('pve_catalog_stale');
                $node=self::string($input,'node');$snapshot=$inventory->snapshot('proxmox',$action==='start');if(!in_array($node,array_column($snapshot['nodes']??[],'node'),true))throw new RuntimeException('resource_target_invalid');
                $metadata=$inventory->metadata('proxmox',$node);$definition=self::parameterFields($script,$detail,$metadata,$source);
                if($action==='detail')$result=['script'=>$script,'notes'=>array_map(static fn($note)=>strip_tags((string)($note['text']??'')),$detail['notes']??[]),'parameters'=>$definition,'url'=>$source['url'],'sha256'=>$source['sha256'],'containers'=>array_values(array_map(static fn($guest)=>['id'=>$guest['id'],'name'=>$guest['name']],array_filter($snapshot['guests']??[],static fn($guest)=>$guest['type']==='lxc'&&$guest['node']===$node&&$guest['status']==='running')))];
                else{
                    if(!$auth->allows('operate'))throw new RuntimeException('action_forbidden');
                    $mode=self::string($input,'mode','standard');$parameters=self::object($input,'parameters');$environment=self::environment($script,$detail,$metadata,$source,$mode,$parameters);
                    $container=self::string($input,'container');
                    $targets=$detail['execute_in']??['pve'];
                    if(!is_array($targets))throw new RuntimeException('pve_script_invalid');
                    if($container===''&&!in_array('pve',$targets,true))throw new RuntimeException('pve_target_container_required');
                    if($container!==''&&!in_array('lxc',$targets,true)&&!in_array('ct',$targets,true))throw new RuntimeException('resource_target_invalid');
                    if($container!==''){
                        if($script['type']!=='addon'||!in_array($container,array_column(array_filter($snapshot['guests']??[],static fn($guest)=>$guest['type']==='lxc'&&$guest['node']===$node&&$guest['status']==='running'),'id'),true))throw new RuntimeException('resource_target_invalid');
                    }
                    $secretKeys=self::SECRET_PARAMETERS;foreach($definition['fields'] as $name=>$field)if($field['type']==='password')$secretKeys[]=$name;
                    $publicParameters=array_diff_key($parameters,array_flip($secretKeys));$plan=['slug'=>$script['slug'],'name'=>$script['name'],'node'=>$node,'mode'=>$mode,'parameters'=>$publicParameters,'sha256'=>$source['sha256'],'url'=>$source['url'],'container'=>$container!==''?(int)$container:null];
                    $retry=self::string($input,'retry_of');
                    if($retry!==''){
                        $old=$jobs->retryPlan($auth,$retry);
                        if($old['slug']!==$script['slug']||$old['node']!==$node)throw new RuntimeException('pve_retry_unavailable');
                        $plan['retry_of']=$retry;
                    }
                    if($action==='prepare'){
                        $token=bin2hex(random_bytes(24));$_SESSION['community_plans']=array_filter($_SESSION['community_plans']??[],static fn($entry)=>time()-$entry['created']<600);$_SESSION['community_plans']=array_slice($_SESSION['community_plans'],-7,null,true);$_SESSION['community_plans'][$token]=['actor'=>$auth->username(),'created'=>time(),'plan'=>$plan,'parameters_hash'=>hash_hmac('sha256',json_encode($parameters,JSON_THROW_ON_ERROR),$token)];
                        $result=['token'=>$token,'plan'=>$plan,'secrets_supplied'=>!empty($parameters['password'])||!empty($parameters['ssh_public_key'])];
                    }else{
                        ActionPolicy::write($auth);$token=self::string($input,'token');$saved=$_SESSION['community_plans'][$token]??null;
                        if(!$saved||$saved['actor']!==$auth->username()||time()-$saved['created']>600||$saved['plan']!==$plan||!hash_equals($saved['parameters_hash']??'',hash_hmac('sha256',json_encode($parameters,JSON_THROW_ON_ERROR),$token)))throw new RuntimeException('draft_expired');
                        unset($_SESSION['community_plans'][$token]);
                        if($mode==='advanced'&&in_array((string)($parameters['ctid']??''),array_column($snapshot['guests']??[],'id'),true))throw new RuntimeException('pve_id_in_use');
                        $raw=self::object($input,'connection');$connection=['host'=>self::string($raw,'host'),'port'=>(int)($raw['port']??22),'username'=>self::string($raw,'username'),'password'=>self::string($raw,'password'),'private_key'=>self::string($raw,'private_key'),'passphrase'=>self::string($raw,'passphrase'),'fingerprint'=>self::string($raw,'fingerprint')];
                        if($connection['username']===''||($connection['password']===''&&$connection['private_key']==='')||!preg_match('~^SHA256:[A-Za-z0-9+/]{43}$~D',$connection['fingerprint'])||($input['fingerprint_confirmed']??false)!==true)throw new RuntimeException('pve_ssh_required');
                        if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
                        $result=$jobs->create($auth,$plan,$connection,$source['code'],$environment);
                    }
                }
            }else throw new RuntimeException('pve_script_invalid');
            echo json_encode(['success'=>true,'data'=>$result],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
        }catch(\Throwable $error){
            $code=$error->getMessage();
            if(in_array($code,['csrf_failed','action_forbidden','read_only_notice','login_required'],true)){
                JsonApi::fail($code, $code==='login_required'?401:403);
            }
            if(http_response_code()<400)http_response_code(400);
            $message=t($code,module:'proxmox');
            JsonApi::fail('request_failed', http_response_code()>=400?http_response_code():400, $message===$code?View::error($error):$message);
        }
        exit;
    }
}
