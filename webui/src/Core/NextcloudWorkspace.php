<?php
declare(strict_types=1);
namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Contracts\ResponseInterface;
use Smf\Sdk\Registry\ProviderRegistry;

/** Scope-specific, allowlisted read models; every request uses SDK Nextcloud. */
final class NextcloudWorkspace
{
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
        $provider=$registry->get('nextcloud')??throw new RuntimeException('provider_not_found');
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
        if(!$registry->get('nextcloud')){http_response_code(404);throw new RuntimeException('provider_not_found');}
        if(!$auth->allows('view')){http_response_code(403);throw new RuntimeException('action_forbidden');}
        if($submitted){http_response_code(405);throw new RuntimeException('method_unavailable');}
        $view=$_GET['view']??'';if(!is_string($view)||!in_array($view,['','overview','users','groups','user','group'],true)){http_response_code(400);throw new RuntimeException('nc_view_invalid');}
        if($view==='')$view='overview';
        $offset=filter_var($_GET['offset']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>10000]]);$offset=$offset===false?0:(int)(floor($offset/self::PAGE_SIZE)*self::PAGE_SIZE);
        $search=is_string($_GET['search']??null)?mb_substr(trim($_GET['search']),0,128):'';$id='';
        if(in_array($view,['user','group'],true)){
            $id=$_GET['id']??'';if(!self::identifier($id)){http_response_code(400);throw new RuntimeException('nc_id_invalid');}
        }
        $state=self::load($registry,$view,$offset,$search,$id);
        if(($state['error']??'')==='nc_not_found')http_response_code(404);
        if($view==='group'&&$state['ok']){
            $rows=$state['data']['ids'];if($search!=='')$rows=array_values(array_filter($rows,static fn(string $value):bool=>mb_stripos($value,$search)!==false));
            natcasesort($rows);$state['data']['more']=count($rows)>$offset+self::PAGE_SIZE;$state['data']['ids']=array_slice(array_values($rows),$offset,self::PAGE_SIZE);
        }
        require $route['directory'].'/view.php';
    }
}
