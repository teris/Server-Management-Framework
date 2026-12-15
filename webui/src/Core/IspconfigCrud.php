<?php
declare(strict_types=1);
namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Providers\Provider;
use Smf\Sdk\Registry\ProviderRegistry;

final class IspconfigCrud
{
    public const PREFIXES=['clients'=>'client','websites'=>'sites_web_domain','domains'=>'domains_domain','ftp'=>'sites_ftp_user','ssh'=>'sites_shell_user','databases'=>'sites_database','database_users'=>'sites_database_user','mail_domains'=>'mail_domain','mailboxes'=>'mail_user','forwards'=>'mail_forward','zones'=>'dns_zone','cron'=>'sites_cron'];
    public const DNS_TYPES=['a','aaaa','caa','cname','mx','ns','ptr','srv','txt','ds','sshfp','tlsa','naptr','dname'];
    public static function canEdit(string $entity,Auth $auth): bool{return $auth->allows('operate')&&($entity!=='clients'||$auth->allows('configure'))&&($entity==='dns_records'||isset(self::PREFIXES[$entity]));}
    private static function data(Provider $provider,string $method,array $payload): mixed
    {
        $result=$provider->rpc($method,$payload)->jsonSerialize();
        if(!$result['success'])throw new RuntimeException(preg_match('/permission|not.*allow|access.*denied/i',$result['error']??'')?'ic_write_denied':'ic_write_failed');return $result['data'];
    }
    public static function owner(Provider $provider,array $record): int
    {
        if(isset($record['client_id']))return (int)$record['client_id'];
        $group=(int)($record['sys_groupid']??0);if($group<=1)return 0;
        $result=$provider->rpc('client_get_by_groupid',['group_id'=>$group])->jsonSerialize();
        if(!$result['success']||!is_array($result['data'])||!isset($result['data']['client_id']))throw new RuntimeException('ic_owner_unavailable');return (int)$result['data']['client_id'];
    }
    public static function current(Provider $provider,string $entity,string $id,string $rrtype='a'): array
    {
        if($entity!=='dns_records')return IspconfigWorkspace::detail($provider,$entity,$id);
        $data=self::data($provider,'dns_'.$rrtype.'_get',['primary_id'=>(int)IspconfigWorkspace::validId($id)]);
        if(is_array($data)&&array_is_list($data))$data=$data[0]??null;
        if(!is_array($data)||(string)($data['id']??'')!==$id||strtolower($data['type']??'')!==$rrtype)throw new RuntimeException('ic_not_found');return IspconfigWorkspace::sanitize($data);
    }
    public static function show(array $route,Auth $auth,array $catalog,bool $submitted,array $providers,ProviderRegistry $registry,Inventory $inventory,DatabaseManager $database): void
    {
        $entity=$_GET['entity']??'';$operation=$_GET['operation']??'edit';$rrtype=$_GET['rrtype']??'a';
        if(!is_string($entity)||!self::canEdit($entity,$auth)){http_response_code(403);throw new RuntimeException('action_forbidden');}
        if(!is_string($operation)||!in_array($operation,['add','edit','delete'],true)||!is_string($rrtype)||!in_array($rrtype,self::DNS_TYPES,true))throw new RuntimeException('ic_invalid_target');
        $id=$operation==='add'?'':IspconfigWorkspace::validId($_GET['id']??'');$provider=$registry->get('ispconfig')??throw new RuntimeException('provider_not_found');
        $args=['view'=>'manage','entity'=>$entity,'operation'=>$operation,'rrtype'=>$rrtype];if($id!=='')$args['id']=$id;
        foreach(['client','website','zone','return_client'] as $key)if(isset($_GET[$key]))$args[$key]=IspconfigWorkspace::validId($_GET[$key]);
        $load=static function()use($provider,$entity,$operation,$id,$rrtype,$args):array{
            $row=$operation==='add'?[]:self::current($provider,$entity,$id,$rrtype);
            if($operation!=='add'&&$entity!=='clients')$row['_owner']=self::owner($provider,$row);
            if($operation==='add'){
                if(isset($args['client'])){IspconfigWorkspace::detail($provider,'clients',$args['client']);$row['_owner']=(int)$args['client'];}
                if(isset($args['website'])){$site=IspconfigWorkspace::detail($provider,'websites',$args['website']);$row['_owner']=self::owner($provider,$site);$row['parent_domain_id']=$site['domain_id'];$row['server_id']=$site['server_id'];}
                if(isset($args['zone'])){$zone=IspconfigWorkspace::detail($provider,'zones',$args['zone']);$row['zone']=$zone['id'];$row['server_id']=$zone['server_id'];$row['_owner']=self::owner($provider,$zone);}
            }
            return $row;
        };
        $fieldsFor=static function(array $record)use($operation,$provider,$entity,$auth,$args,$registry):array{
            $fields=$operation==='delete'?[]:self::fields($provider,$entity,$record,$auth,$operation==='add',$args);
            if($operation==='add'&&in_array($entity,['websites','domains'],true))$fields['dns_provider']=DnsTargets::choiceField($registry);
            return $fields;
        };
        $validate=static function(array $values,array $record)use($provider,$entity,$operation,$id,$rrtype,$auth,$args):void{self::recipe($provider,$entity,$operation,$id,$rrtype,$values,$record,$auth,$args);};
        $execute=static function(array $values,array $record)use($provider,$entity,$operation,$id,$rrtype,$auth,$args,$inventory):?string{
            $recipe=self::recipe($provider,$entity,$operation,$id,$rrtype,$values,$record,$auth,$args);self::data($provider,$recipe['method'],$recipe['payload']);
            if($operation==='add'&&in_array($entity,['websites','domains'],true)&&($values['dns_provider']??'')!=='')return IspconfigDnsWizard::handoff($auth,$inventory,$values['dns_provider'],$values['domain'],$values);
            return null;
        };
        $redirect=isset($args['return_client'])?View::url('ispconfig',['view'=>'detail','entity'=>'clients','id'=>$args['return_client']]):View::url('ispconfig',['view'=>$operation==='edit'&&$entity!=='dns_records'?'detail':'resources','entity'=>$entity==='dns_records'?'zones':$entity]+($operation==='edit'&&$id!==''?['id'=>$id]:[]));
        if($entity==='dns_records'&&isset($args['zone']))$redirect=View::url('ispconfig',['view'=>'detail','entity'=>'zones','id'=>$args['zone']]);
        ManagementForm::show('ispconfig','ic_'.$operation,$args,$auth,$database,$load,$fieldsFor,$validate,$execute,$redirect,'ic_action_'.$operation,'ispconfig',$operation==='delete'?'ic_delete_impact':'ic_change_impact');
    }
    public static function fields(Provider $provider,string $entity,array $record,Auth $auth,bool $create,array $args=[]): array
    {
        $fields=IspconfigFields::fields($entity,$record,$auth);
        $field=static fn(string $name,string $type='text',string $default='',bool $required=false,array $extra=[])=>['label'=>'ic_form_'.$name,'help'=>'ic_help_assignment','type'=>$type,'default'=>$default,'required'=>$required,'section'=>'assignment','section_label'=>'ic_group_assignment']+$extra;
        $clients=['0'=>t('ic_auto_owner',module:'ispconfig')];$clientRows=IspconfigWorkspace::collection($provider,'clients');
        if(!$clientRows['ok'])throw new RuntimeException('ic_read_failed');
        foreach($clientRows['rows'] as $client){$cid=(string)$client['client_id'];$cached=ReadCache::peek('ispconfig:record-v1:clients:'.$cid)??$client;$clients[$cid]=IspconfigWorkspace::title('clients',$cached);}
        if($entity!=='clients'&&$create)$fields=['client_id'=>$field('client','select',(string)($record['_owner']??'0'),true,['options'=>$clients])]+$fields;
        elseif($entity==='clients'&&isset($fields['parent_client_id']))$fields['parent_client_id']=$field('reseller','select',(string)($record['parent_client_id']??'0'),false,['options'=>$clients]);
        $servers=[];$serverRows=IspconfigWorkspace::collection($provider,'servers');if(!$serverRows['ok'])throw new RuntimeException('ic_read_failed');foreach($serverRows['rows'] as $server)$servers[(string)$server['server_id']]=$server['server_name']??(string)$server['server_id'];
        foreach($fields as $key=>&$spec){
            if($key==='server_id'||preg_match('/^default_(?:web|mail|dns|db|xmpp|slave_dns)server$/D',$key)){
                $spec['type']='select';$spec['options']=$key==='server_id'?$servers:['0'=>t('none')]+$servers;if($spec['default']===''||!isset($spec['options'][$spec['default']]))$spec['default']=$key==='server_id'?(string)(array_key_first($servers)??''):'0';
            }
        }unset($spec);
        if(isset($fields['parent_domain_id'])){
            $sites=IspconfigWorkspace::collection($provider,'websites');if(!$sites['ok'])throw new RuntimeException('ic_read_failed');$options=['0'=>t('none')];
            foreach($sites['rows'] as $site)if(($site['type']??'vhost')==='vhost')$options[(string)$site['domain_id']]=$site['domain'];
            $fields['parent_domain_id']['type']='select';$fields['parent_domain_id']['options']=$options;$fields['parent_domain_id']['default']=(string)($record['parent_domain_id']??'0');
            if(in_array($entity,['ftp','ssh','databases'],true))$fields['parent_domain_id']['required']=true;
        }
        if($entity==='databases'){
            $users=IspconfigWorkspace::collection($provider,'database_users');if(!$users['ok'])throw new RuntimeException('ic_read_failed');$options=['0'=>t('none')];foreach($users['rows'] as $user)$options[(string)$user['database_user_id']]=$user['database_user'];
            foreach(['database_user_id','database_ro_user_id'] as $key)if(isset($fields[$key])){$fields[$key]['type']='select';$fields[$key]['options']=$options;}
        }
        if($entity==='websites'&&isset($fields['server_php_id'])){
            $server=(string)($record['server_id']??array_key_first($servers)??'0');$versions=IspconfigWorkspace::phpVersions($provider,$server);$options=['0'=>t('ic_default_php',module:'ispconfig')];foreach($versions['rows']??[] as $version)if(isset($version['server_php_id']))$options[(string)$version['server_php_id']]=$version['name']??(string)$version['server_php_id'];
            $fields['server_php_id']['type']='select';$fields['server_php_id']['options']=$options;
        }
        if($entity==='dns_records'){
            unset($fields['type']);$zones=IspconfigWorkspace::collection($provider,'zones');if(!$zones['ok'])throw new RuntimeException('ic_read_failed');$options=[];foreach($zones['rows'] as $zone)$options[(string)$zone['id']]=$zone['origin'];
            $fields['zone']=$field('zone','select',(string)($record['zone']??array_key_first($options)??''),true,['options'=>$options]);
            if($create)$fields=['rrtype'=>$field('rrtype','select',$args['rrtype']??'a',true,['options'=>array_combine(self::DNS_TYPES,array_map('strtoupper',self::DNS_TYPES))])]+$fields;
        }
        $required=match($entity){'clients'=>['username','contact_name'],'websites','domains','mail_domains'=>['domain'],'ftp','ssh'=>['username','parent_domain_id'],'databases'=>['database_name','database_user_id','parent_domain_id'],'database_users'=>['database_user'],'mailboxes'=>['email','login'],'forwards'=>['source','destination'],'zones'=>['origin','ns','mbox'],'dns_records'=>['zone','name','data'],default=>[]};
        foreach($required as $key)if(isset($fields[$key]))$fields[$key]['required']=true;
        if($create&&in_array($entity,['clients','ftp','mailboxes'],true)&&isset($fields['password']))$fields['password']['required']=true;
        if($create&&$entity==='database_users'&&isset($fields['database_password']))$fields['database_password']['required']=true;
        if($create&&$entity==='clients'&&isset($fields['limit_client']))$fields['limit_client']['default']='0';
        if($entity==='websites'&&isset($fields['type'])){$fields['type']['options']=['vhost'=>t('ic_website',module:'ispconfig')];$fields['type']['default']='vhost';}
        if($create&&$entity==='websites'){
            if(isset($fields['ip_address']))$fields['ip_address']['default']='*';
            if(isset($fields['php']))$fields['php']['default']='php-fpm';
        }
        if($create&&$entity==='zones'&&isset($fields['serial']))$fields['serial']['default']=gmdate('Ymd').'01';
        // Login is the complete email address, not an ISPConfig panel prefix.
        if($entity==='mailboxes'&&$create&&isset($fields['login']))$fields['login']['help']='ic_help_mail_login';
        foreach(['uid','gid','puser','pgroup','document_root','system_user','system_group','maildir','homedir'] as $key)unset($fields[$key]);
        foreach($fields as &$spec)if($spec['type']==='select'&&!array_key_exists($spec['default'],$spec['options'])){
            if($spec['default']==='')$spec['default']=(string)(array_key_first($spec['options'])??'');
            else $spec['options'][$spec['default']]=$spec['default'];
        }unset($spec);
        return $fields;
    }
    public static function recipe(Provider $provider,string $entity,string $operation,string $id,string $rrtype,array $v,array $current,Auth $auth,array $args=[]): array
    {
        if(!self::canEdit($entity,$auth))throw new RuntimeException('action_forbidden');
        $create=$operation==='add';$client=$entity==='clients'?0:($create?(int)($v['client_id']??$current['_owner']??0):(int)($current['_owner']??self::owner($provider,$current)));
        if($operation==='delete'){
            $method=($entity==='dns_records'?'dns_'.$rrtype:self::PREFIXES[$entity]).'_delete';$payload=[$entity==='clients'?'client_id':'primary_id'=>(int)$id];if($entity==='dns_records')$payload['update_serial']=true;return compact('method','payload');
        }
        foreach(['password','database_password','stats_password','backup_password','relay_pass'] as $secret)if(!empty($v[$secret])&&(strlen($v[$secret])<12||strlen($v[$secret])>512))throw new RuntimeException('ic_password_invalid');
        foreach(['domain','origin'] as $key)if(!empty($v[$key])){if(!preg_match('/^(?=.{1,254}$)(?:[A-Za-z0-9](?:[A-Za-z0-9-]*[A-Za-z0-9])?\.)+[A-Za-z0-9-]{2,63}\.?$/D',$v[$key]))throw new RuntimeException('ic_validation');}
        foreach(['email','source'] as $key)if(!empty($v[$key])&&!filter_var($v[$key],FILTER_VALIDATE_EMAIL))throw new RuntimeException('ic_validation');
        foreach(['cc','destination','sender_cc'] as $key)if(!empty($v[$key]))foreach(preg_split('/[\s,;]+/',$v[$key],-1,PREG_SPLIT_NO_EMPTY) as $address)if(!filter_var($address,FILTER_VALIDATE_EMAIL))throw new RuntimeException('ic_validation');
        if(!empty($v['username'])&&!preg_match($entity==='ssh'?'/^[a-zA-Z0-9_.-]{1,32}$/D':'/^[a-zA-Z0-9_.@+-]{1,64}$/D',$v['username']))throw new RuntimeException('ic_validation');
        if($entity==='ssh'&&$create&&empty($v['password'])&&empty($v['ssh_rsa']))throw new RuntimeException('ic_password_invalid');
        if(!empty($v['ssh_rsa']))foreach(preg_split('/\r?\n/',trim($v['ssh_rsa'])) as $key)ProxmoxForms::key(trim($key));
        $fields=self::fields($provider,$entity,$current,$auth,$create,$args);$params=[];
        foreach($fields as $key=>$spec){
            if(in_array($key,['client_id','rrtype'],true)||(!empty($spec['secret'])&&($v[$key]??'')===''))continue;
            $value=$v[$key]??$spec['default'];
            if(!$create&&(string)$value===(string)$spec['default'])continue;
            if($create&&$value===''&&!($spec['required']??false))continue;
            $params[$key]=$spec['type']==='number'?(int)$value:$value;
        }
        if(in_array($entity,['ftp','ssh','databases'],true)){
            $parent=IspconfigWorkspace::detail($provider,'websites',IspconfigWorkspace::validId($v['parent_domain_id']??$current['parent_domain_id']??''));$owner=self::owner($provider,$parent);
            if($client!==0&&$client!==$owner)throw new RuntimeException('ic_owner_mismatch');$client=$owner;
            if($create||isset($params['parent_domain_id'])){
                if($entity!=='databases')$params['server_id']=(int)$parent['server_id'];
                if($entity==='ftp')$params+=['uid'=>$parent['system_user']??'','gid'=>$parent['system_group']??'','dir'=>($v['dir']??'')?:($parent['document_root']??'')];
                if($entity==='ssh')$params+=['puser'=>$parent['system_user']??'','pgroup'=>$parent['system_group']??'','dir'=>($v['dir']??'')?:($parent['document_root']??'')];
            }
            if(in_array($entity,['ftp','ssh'],true)&&isset($params['dir'])){
                $root=rtrim($parent['document_root']??'','/');$dir=$params['dir'];if($root===''||str_contains($dir,'..')||($dir!==$root&&!str_starts_with($dir,$root.'/')))throw new RuntimeException('ic_directory_invalid');
            }
            if($entity==='databases')foreach(['database_user_id','database_ro_user_id'] as $key){$uid=(int)($v[$key]??$current[$key]??0);if($uid>0){$user=IspconfigWorkspace::detail($provider,'database_users',(string)$uid);if(self::owner($provider,$user)!==$owner)throw new RuntimeException('ic_owner_mismatch');}}
        }
        if($entity==='zones'){
            if(isset($params['origin']))$params['origin']=strtolower(rtrim($params['origin'],'.')).'.';
            if(isset($params['ns']))$params['ns']=rtrim($params['ns'],'.').'.';
            if(isset($params['mbox'])&&str_contains($params['mbox'],'@')){[$local,$domain]=explode('@',$params['mbox'],2);$params['mbox']=str_replace('.','\\.',$local).'.'.rtrim($domain,'.').'.';}
        }
        if($entity==='dns_records'){
            $rrtype=$create?($v['rrtype']??$rrtype):$rrtype;if(!in_array($rrtype,self::DNS_TYPES,true))throw new RuntimeException('ic_validation');
            $zone=IspconfigWorkspace::detail($provider,'zones',IspconfigWorkspace::validId($v['zone']??$current['zone']??''));$client=self::owner($provider,$zone);
            if($create)$params+=['server_id'=>(int)$zone['server_id'],'type'=>strtoupper($rrtype)];
            if(isset($params['data'])&&in_array($rrtype,['a','aaaa'],true)&&!filter_var($params['data'],FILTER_VALIDATE_IP,$rrtype==='a'?FILTER_FLAG_IPV4:FILTER_FLAG_IPV6))throw new RuntimeException('ic_validation');
        }
        if(!$create&&!$params)throw new RuntimeException('ic_no_changes');
        if($entity==='clients'){
            $reseller=(int)($v['parent_client_id']??$current['parent_client_id']??0);
            if(!$create&&(int)($current['limit_client']??0)!==0&&!isset($params['limit_client']))$params['limit_client']=(int)$current['limit_client'];
            $method='client_'.($create?'add':'update');$payload=$create?['reseller_id'=>$reseller,'params'=>$params]:['client_id'=>(int)$id,'reseller_id'=>$reseller,'params'=>$params];
        }else{
            $method=($entity==='dns_records'?'dns_'.$rrtype:self::PREFIXES[$entity]).'_'.($create?'add':'update');
            $payload=['client_id'=>$client];if(!$create)$payload['primary_id']=(int)$id;$payload['params']=$params;if($entity==='dns_records')$payload['update_serial']=true;
        }
        return compact('method','payload');
    }
}
