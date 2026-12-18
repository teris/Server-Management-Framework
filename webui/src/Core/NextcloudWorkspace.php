<?php
declare(strict_types=1);
namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Contracts\ResponseInterface;
use Smf\Sdk\Registry\ProviderRegistry;

/** Scope-specific, allowlisted read models; every request uses SDK Nextcloud. */
final class NextcloudWorkspace
{
    private static string $activeInstance = 'default';

    public const PAGE_SIZE=25;
    public static function identifier(mixed $id): bool
    {
        return is_string($id)&&$id!==''&&strlen($id)<=255&&mb_check_encoding($id,'UTF-8')&&!preg_match('/[\x00-\x1f\x7f\/\\\\]/',$id)&&!in_array($id,['.','..'],true);
    }
    public static function identifiers(array $data,string $key): array
    {
        if(!isset($data[$key])||!is_array($data[$key])||!array_is_list($data[$key]))throw new RuntimeException('nc_response_invalid');
        foreach($data[$key] as $id)if(!is_string($id)||$id===''||strlen($id)>255||!mb_check_encoding($id,'UTF-8')||preg_match('/[\x00-\x1f\x7f]/',$id))throw new RuntimeException('nc_response_invalid');
        return array_values(array_unique($data[$key]));
    }
    public static function user(array $raw,string $id): array
    {
        if((string)($raw['id']??'')!==$id)throw new RuntimeException('nc_response_invalid');
        $quota=is_array($raw['quota']??null)?$raw['quota']:[];$safeQuota=[];
        foreach(['used','total'] as $key)if(isset($quota[$key])&&is_numeric($quota[$key]))$safeQuota[$key]=(int)$quota[$key];
        return ['id'=>$id,'name'=>is_string($raw['displayname']??$raw['display-name']??null)?($raw['displayname']??$raw['display-name']):$id,
            'email'=>is_string($raw['email']??null)?$raw['email']:'','groups'=>array_key_exists('groups',$raw)?self::identifiers($raw,'groups'):[],
            'groups_available'=>array_key_exists('groups',$raw),'quota'=>$safeQuota,'enabled'=>is_bool($raw['enabled']??null)?$raw['enabled']:null];
    }
    /** App IDs that influence file sharing or storage and get a hint badge in the apps tab. */
    public const SHARE_APPS=['files_sharing','sharebymail','federatedfilesharing','files_external','groupfolders','files_trashbin','files_versions','files_reminders'];
    public static function isShareApp(string $id): bool
    {
        return in_array($id,self::SHARE_APPS,true);
    }
    /** Allowlisted, boolean-only projection of the files_sharing capability (no raw data). */
    public static function sharing(array $data): array
    {
        $caps=is_array($data['capabilities']??null)?$data['capabilities']:$data;
        $share=is_array($caps['files_sharing']??null)?$caps['files_sharing']:[];
        $public=is_array($share['public']??null)?$share['public']:[];
        $bool=static fn(mixed $value):?bool=>is_bool($value)?$value:null;
        return ['present'=>$share!==[],'api'=>$bool($share['api_enabled']??null),'public'=>$bool($public['enabled']??null),
            'public_upload'=>$bool($public['upload']??null),'resharing'=>$bool($share['resharing']??null)];
    }
    /** Quota hint derived from existing user data: level ok|warning|critical|unlimited|unknown. */
    public static function quotaHint(array $quota): array
    {
        $used=$quota['used']??null;$total=$quota['total']??null;
        if($total===null)return ['level'=>'unknown','percent'=>null];
        if($total<0)return ['level'=>'unlimited','percent'=>null];
        if($total===0||$used===null)return ['level'=>'unknown','percent'=>null];
        $percent=(int)min(999,max(0,round($used*100/$total)));
        return ['level'=>$percent>=90?'critical':($percent>=75?'warning':'ok'),'percent'=>$percent];
    }
    public static function read(string $scope,callable $call,callable $project): array
    {
        try{
            /** @var ResponseInterface $reply */$reply=$call();$wire=$reply->jsonSerialize();
            if(!$wire['success']){
                $status=(int)$wire['status_code'];$ocs=preg_match('/^OCS error ([0-9]+)$/D',(string)($wire['error']??''),$m)?(int)$m[1]:0;
                $key=match(true){$status===401||in_array($ocs,[401,997],true)=>'nc_auth_failed',
                    $status===403||in_array($ocs,[403,998],true)=>'nc_'.$scope.'_forbidden',
                    ($status===404||in_array($ocs,[101,404],true))&&in_array($scope,['user','group'],true)=>'nc_not_found',default=>'nc_connection_failed'};
                return ['ok'=>false,'error'=>$key,'data'=>[]];
            }
            if(!is_array($wire['data']))throw new RuntimeException('nc_response_invalid');
            return ['ok'=>true,'data'=>$project($wire['data'])];
        }catch(\Throwable $error){return ['ok'=>false,'data'=>[],'error'=>$error->getMessage()==='nc_response_invalid'?'nc_response_invalid':'nc_connection_failed'];}
    }
    public static function load(ProviderRegistry $registry,string $view,int $offset=0,string $search='',string $id=''): array
    {
        $provider=$registry->get('nextcloud', self::$activeInstance)??throw new RuntimeException('provider_not_found');
        $key='nextcloud:workspace-v1:'.hash('sha256',json_encode([$view,$view==='group'?0:$offset,$view==='group'?'':$search,$id],JSON_THROW_ON_ERROR));
        return ReadCache::remember($key,static function()use($view,$offset,$search,$id,$provider):array{
            $list=static fn(string $kind,int $limit,int $start,string $query):array=>self::read($kind,static fn()=>$kind==='users'?$provider->listUsers(['limit'=>$limit,'offset'=>$start,'search'=>$query]):$provider->listGroups(['limit'=>$limit,'offset'=>$start,'search'=>$query]),static fn(array $data):array=>['ids'=>self::identifiers($data,$kind)]);
            if(in_array($view,['users','groups'],true)){
                $result=$list($view,self::PAGE_SIZE+1,$offset,$search);
                if($result['ok']){$result['data']['more']=count($result['data']['ids'])>self::PAGE_SIZE;$result['data']['ids']=array_slice($result['data']['ids'],0,self::PAGE_SIZE);}
                return $result;
            }
            if($view==='user')return self::read('user',static fn()=>$provider->getUsers($id),static fn(array $data):array=>self::user($data,$id));
            if($view==='group')return self::read('group',static fn()=>$provider->getGroups($id),static function(array $data):array{
                $ids=self::identifiers($data,'users');return ['ids'=>array_slice($ids,0,5000),'limited'=>count($ids)>5000];
            });
            return ['ok'=>true,'account'=>self::read('account',static fn()=>$provider->request('GET','/ocs/v2.php/cloud/user'),static function(array $data):array{
                    if(!self::identifier($data['id']??null))throw new RuntimeException('nc_response_invalid');return ['id'=>$data['id']];
                }),
                'status'=>self::read('status',static fn()=>$provider->status(),static function(array $data):array{
                    $version=$data['versionstring']??$data['version']??null;if(!is_string($version))throw new RuntimeException('nc_response_invalid');
                    return ['version'=>mb_substr($version,0,128),'maintenance'=>is_bool($data['maintenance']??null)?$data['maintenance']:null,'upgrade'=>is_bool($data['needsDbUpgrade']??null)?$data['needsDbUpgrade']:null];
                }),'users'=>$list('users',6,0,''),'groups'=>$list('groups',6,0,'')];
        });
    }
    public static function show(array $route,Auth $auth,array $catalog,bool $submitted,array $providers,ProviderRegistry $registry,Inventory $inventory,DatabaseManager $database): void
    {
        $instanceContext = $route['instance_context'] ?? InstanceContext::resolve('nextcloud', $registry);
        self::$activeInstance = (string) ($instanceContext['instance'] ?? 'default');
        if(!$registry->get('nextcloud', self::$activeInstance)){http_response_code(404);throw new RuntimeException('provider_not_found');}
        if(!$auth->allows('view')){http_response_code(403);throw new RuntimeException('action_forbidden');}
        $view=$_GET['view']??'';
        if(!is_string($view)||!in_array($view,['','overview','users','groups','user','group','apps','action'],true)){http_response_code(400);throw new RuntimeException('nc_view_invalid');}
        if($view==='')$view='overview';
        if($view==='action'){self::action($registry,$auth,$database);return;}
        if($submitted){http_response_code(405);throw new RuntimeException('method_unavailable');}
        $offset=filter_var($_GET['offset']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>10000]]);$offset=$offset===false?0:(int)(floor($offset/self::PAGE_SIZE)*self::PAGE_SIZE);
        $search=is_string($_GET['search']??null)?mb_substr(trim($_GET['search']),0,128):'';$id='';
        if(in_array($view,['user','group'],true)){
            $id=$_GET['id']??'';if(!self::identifier($id)){http_response_code(400);throw new RuntimeException('nc_id_invalid');}
        }
        if(($_GET['refresh']??'')==='1')ReadCache::clearProvider('nextcloud');
        $state=$view==='apps'?self::loadApps($registry,$search):self::load($registry,$view,$offset,$search,$id);
        if(($state['error']??'')==='nc_not_found')http_response_code(404);
        if($view==='group'&&$state['ok']){
            $rows=$state['data']['ids'];if($search!=='')$rows=array_values(array_filter($rows,static fn(string $value):bool=>mb_stripos($value,$search)!==false));
            natcasesort($rows);$state['data']['more']=count($rows)>$offset+self::PAGE_SIZE;$state['data']['ids']=array_slice(array_values($rows),$offset,self::PAGE_SIZE);
        }
        require $route['directory'].'/view.php';
    }

    public static function loadApps(ProviderRegistry $registry,string $search=''): array
    {
        $provider=$registry->get('nextcloud', self::$activeInstance)??throw new RuntimeException('provider_not_found');
        return ReadCache::remember('nextcloud:apps-v2:'.hash('sha256',$search),static function()use($provider,$search):array{
            $apps=self::read('apps',static fn()=>$provider->getAppsStatus(),static function(array $data)use($search):array{
                $ids=self::identifiers($data,'apps');
                if($search!=='')$ids=array_values(array_filter($ids,static fn(string $id):bool=>mb_stripos($id,$search)!==false));
                return ['ids'=>array_slice($ids,0,200),'more'=>count($ids)>200];
            });
            $caps=self::read('status',static fn()=>$provider->capabilities(),static function(array $data):array{
                $version=is_array($data['version']??null)?($data['version']['string']??$data['version']['major']??null):null;
                return ['version'=>is_string($version)?mb_substr($version,0,128):null,'sharing'=>self::sharing($data)];
            });
            return ['ok'=>$apps['ok'],'error'=>$apps['error']??null,'data'=>$apps['data']??['ids'=>[]],'capabilities'=>$caps];
        });
    }

    private static function action(ProviderRegistry $registry,Auth $auth,DatabaseManager $database): void
    {
        if(!$auth->allows('operate')){http_response_code(403);throw new RuntimeException('action_forbidden');}
        $action=$_GET['action']??'';
        if(!is_string($action)||!in_array($action,['enable_user','disable_user','enable_app','disable_app'],true))throw new RuntimeException('action_forbidden');
        $id=$_GET['id']??'';
        if(!self::identifier($id))throw new RuntimeException('nc_id_invalid');
        $error=null;
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            try{
                if(!Csrf::valid($_POST['csrf']??null))throw new RuntimeException('csrf_failed');
                ActionPolicy::write($auth);
                $intent=$_SESSION['nc_action']??null;
                if(!$intent||!hash_equals((string)$intent['token'],View::text('intent_token'))
                    ||$intent['action']!==$action||$intent['id']!==$id
                    ||$intent['actor']!==$auth->username()||time()-(int)$intent['created']>600){
                    throw new RuntimeException('draft_expired');
                }
                unset($_SESSION['nc_action']);
                $provider=$registry->get('nextcloud', self::$activeInstance)??throw new RuntimeException('provider_not_found');
                $response=match($action){
                    'enable_user'=>$provider->enableUser($id),
                    'disable_user'=>$provider->disableUser($id),
                    'enable_app'=>$provider->enableApp($id),
                    'disable_app'=>$provider->disableApp($id),
                };
                $success=(bool)$response->jsonSerialize()['success'];
                AuditTrail::record($database,$auth->username(),'nextcloud',$action,$id,$success,['action'=>$action]);
                if(!$success)throw new RuntimeException('provider_error');
                ReadCache::clearProvider('nextcloud');
                $redirect=str_contains($action,'_user')?['view'=>'user','id'=>$id]:['view'=>'apps'];
                header('Location: '.View::url('nextcloud',$redirect),true,303);
                return;
            }catch(\Throwable $exception){
                if(in_array($exception->getMessage(),['csrf_failed','action_forbidden'],true))throw $exception;
                $error=View::error($exception);
            }
        }
        $intent=['token'=>bin2hex(random_bytes(24)),'created'=>time(),'actor'=>$auth->username(),'action'=>$action,'id'=>$id];
        $_SESSION['nc_action']=$intent;
        $providerId='nextcloud';
        $deleteLike=in_array($action,['disable_user','disable_app'],true);
        $target=['id'=>$id,'name'=>$id];
        $fields=['id'=>$id];
        $error=$error;
        require dirname(__DIR__,2).'/views/provider-home-confirm.php';
    }
}
