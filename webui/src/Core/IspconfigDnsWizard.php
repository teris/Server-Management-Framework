<?php
declare(strict_types=1);
namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Registry\ProviderRegistry;

/** Optional follow-up of a confirmed domain create, independent of Playbooks. */
final class IspconfigDnsWizard
{
    public static function handoff(Auth $auth,Inventory $inventory,string $provider,string $domain,array $context=[]): string
    {
        $domain=strtolower(rtrim($domain,'.'));if(!DnsTargets::domain($domain)||!in_array($provider,DnsTargets::PROVIDERS,true))throw new RuntimeException('ic_dns_target_invalid');
        $id=bin2hex(random_bytes(24));
        $_SESSION['dns_handoffs']=array_slice(array_filter($_SESSION['dns_handoffs']??[],static fn($item)=>time()-$item['created']<600),-7,null,true);
        $_SESSION['dns_handoffs'][$id]=['actor'=>$auth->username(),'credential'=>$_SESSION['credential']??'','revision'=>$inventory->configurationRevision(),'created'=>time(),'domain'=>$domain,'provider'=>$provider,'ipv4'=>filter_var($context['ip_address']??'',FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)?$context['ip_address']:'','ipv6'=>filter_var($context['ipv6_address']??'',FILTER_VALIDATE_IP,FILTER_FLAG_IPV6)?$context['ipv6_address']:''];
        return View::url('ispconfig',['view'=>'dns-setup','handoff'=>$id]);
    }
    public static function suggestions(string $domain,array $values): array
    {
        if(!DnsTargets::domain($domain))throw new RuntimeException('ic_dns_target_invalid');$records=[];
        foreach(['ipv4'=>['A',FILTER_FLAG_IPV4],'ipv6'=>['AAAA',FILTER_FLAG_IPV6]] as $key=>[$type,$flag]){
            $value=trim((string)($values[$key]??''));if($value==='')continue;
            if(!filter_var($value,FILTER_VALIDATE_IP,$flag))throw new RuntimeException('ic_dns_address_invalid');
            $records[]=['type'=>$type,'name'=>$domain,'target'=>$value,'priority'=>0];
        }
        if(($values['www']??'')==='1'){
            if(!DnsTargets::domain('www.'.$domain))throw new RuntimeException('ic_dns_target_invalid');
            $records[]=['type'=>'CNAME','name'=>'www.'.$domain,'target'=>$domain,'priority'=>0];
        }
        $mail=strtolower(rtrim(trim((string)($values['mail']??'')),'.'));
        if($mail!==''){
            if(!DnsTargets::domain($mail))throw new RuntimeException('ic_dns_mail_invalid');
            $records[]=['type'=>'MX','name'=>$domain,'target'=>$mail,'priority'=>10];
        }
        if(!$records)throw new RuntimeException('ic_dns_records_required');return $records;
    }
    public static function context(Auth $auth,Inventory $inventory,string $id): array
    {
        $handoff=$_SESSION['dns_handoffs'][$id]??null;
        if(!$handoff||$handoff['actor']!==$auth->username()||!hash_equals($handoff['credential'],(string)($_SESSION['credential']??''))||$handoff['revision']!==$inventory->configurationRevision()||time()-$handoff['created']>600)throw new RuntimeException('ic_dns_handoff_expired');
        return $handoff;
    }
    public static function show(array $route,Auth $auth,array $catalog,bool $submitted,array $providers,ProviderRegistry $registry,Inventory $inventory,DatabaseManager $database): void
    {
        if(!$auth->allows('operate')){http_response_code(403);throw new RuntimeException('action_forbidden');}
        $id=is_string($_GET['handoff']??null)?$_GET['handoff']:'';$error=null;$handoff=null;$draft=null;$results=null;$zones=[];$choices=[];$target='';$values=[];
        try{
            $handoff=self::context($auth,$inventory,$id);$target=is_string($_GET['target']??null)?$_GET['target']:$handoff['provider'];
            if(!$submitted){
                $choices=DnsTargets::choices($registry);
                if(isset($choices[$target]))foreach(DnsTargets::zones($registry,$target) as $key=>$zone)if(DnsTargets::belongs($handoff['domain'],$zone['origin']))$zones[$key]=$zone;
            }elseif(in_array($target,DnsTargets::PROVIDERS,true)&&$registry->get($target)){
                // After selection, requests/commits contact only that DNS target.
                // The selected target is checked afresh by validate().
                $choices[$target]=ConnectionWizard::label($target);
            }
            $values=['ipv4'=>$handoff['ipv4'],'ipv6'=>$handoff['ipv6'],'www'=>'0','mail'=>''];
            if($submitted){
                if(!Csrf::valid($_POST['csrf']??null))throw new RuntimeException('csrf_failed');
                $action=View::text('action');
                if($action==='skip'){unset($_SESSION['dns_handoffs'][$id]);header('Location: ?route=ispconfig',true,303);return;}
                if($action==='review'){
                    if(!isset($choices[$target]))throw new RuntimeException('ic_dns_target_invalid');
                    foreach($values as $key=>$_)$values[$key]=View::text($key);
                    $records=self::suggestions($handoff['domain'],$values);$zoneId=View::text('zone');
                    $zone=DnsTargets::validate($registry,$target,$zoneId,$handoff['domain'],$records);
                    $draft=['token'=>bin2hex(random_bytes(24)),'provider'=>$target,'zone_id'=>$zoneId,'zone'=>$zone,'records'=>$records,'created'=>time()];
                    $_SESSION['dns_handoffs'][$id]['draft']=$draft;
                }elseif($action==='commit'){
                    ActionPolicy::write($auth);$draft=$handoff['draft']??null;
                    if(!$draft||time()-$draft['created']>600||!hash_equals($draft['token'],View::text('draft_token')))throw new RuntimeException('draft_expired');
                    // Refresh scope, health, zone ownership and collisions, never payload from POST.
                    ReadCache::clear();DnsTargets::validate($registry,$draft['provider'],$draft['zone_id'],$handoff['domain'],$draft['records'],$draft['zone']);
                    unset($_SESSION['dns_handoffs'][$id]);if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
                    $results=[];$failed=false;
                    foreach($draft['records'] as $record){
                        if($failed){$results[]=$record+['state'=>'skipped'];continue;}
                        try{DnsTargets::create($registry,$draft['provider'],$draft['zone_id'],$draft['zone'],$record);$state='accepted';}catch(\Throwable){$state='failed';$failed=true;}
                        $database->record($auth->username(),$draft['provider'],'dns_followup',$handoff['domain'].':'.$record['type'],$state==='accepted');$results[]=$record+['state'=>$state];
                    }
                    if($draft['provider']==='ovh'&&in_array('accepted',array_column($results,'state'),true)){
                        try{DnsTargets::publish($registry,$draft['provider'],$draft['zone_id']);$published=true;}catch(\Throwable){$published=false;}
                        $database->record($auth->username(),$draft['provider'],'dns_followup_publish',$handoff['domain'],$published);
                    }
                    ReadCache::clear();$target=$draft['provider'];$draft=null;
                }else throw new RuntimeException('mg_invalid');
            }
        }catch(\Throwable $exception){$key=$exception->getMessage();$translated=t($key,module:'ispconfig');$error=$translated===$key?View::error($exception):$translated;http_response_code(in_array($key,['csrf_failed','action_forbidden'],true)?403:400);$draft=null;}
        require dirname(__DIR__).'/Modules/ispconfig/dns-wizard.php';
    }
}
