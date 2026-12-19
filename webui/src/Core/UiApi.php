<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Registry\ProviderRegistry;

final class UiApi
{
    public static function dispatch(string $route, Auth $auth, DatabaseManager $database, ?ProviderRegistry $registry, ?Inventory $inventory): never
    {
        if ($auth->role()===null) {
            JsonApi::fail('login_required', 401);
        }
        try {
            $method=$_SERVER['REQUEST_METHOD']??'GET';
            if(!in_array($method,['GET','POST'],true)) { http_response_code(405); throw new RuntimeException('method_unavailable'); }
            if($method==='POST'&&!Csrf::valid($_POST['csrf']??null)) {http_response_code(403);throw new RuntimeException('csrf_failed');}
            if($route==='ui-state') {
                if($method==='POST') {
                    if(View::text('action')==='preferences')UiState::savePreferences($database,$auth->username(),View::object('preferences'));
                    elseif(View::text('action')==='layout') {
                        $layout=json_decode(View::text('layout'),true,flags:JSON_THROW_ON_ERROR);
                        if(!is_array($layout))throw new RuntimeException('ui_state_invalid');
                        $revision=View::text('revision');
                        $expected=null;
                        if($revision!==''){
                            if(!ctype_digit($revision))throw new RuntimeException('ui_state_invalid');
                            $expected=(int)$revision;
                        }
                        UiState::saveLayout($database,$auth->username(),$layout,$expected);
                    } elseif(View::text('action')==='layout_template_save') {
                        $layout=json_decode(View::text('layout'),true,flags:JSON_THROW_ON_ERROR);
                        if(!is_array($layout))throw new RuntimeException('ui_state_invalid');
                        UiState::saveTemplate($database,$auth,View::text('name'),$layout);
                    } elseif(View::text('action')==='layout_template_delete') {
                        UiState::deleteTemplate($database,$auth,View::text('id'));
                    } elseif(View::text('action')==='layout_template_apply') {
                        $revision=View::text('revision');
                        if(!ctype_digit($revision))throw new RuntimeException('ui_state_invalid');
                        UiState::applyTemplate($database,$auth,View::text('id'),(int)$revision);
                    } elseif(View::text('action')==='favorite_pin') {
                        if(!$auth->allows('view')){http_response_code(403);throw new RuntimeException('action_forbidden');}
                        Favorites::pin($database,$auth->username(),View::text('provider'),View::text('label'),View::text('url'));
                    } elseif(View::text('action')==='favorite_unpin') {
                        if(!$auth->allows('view')){http_response_code(403);throw new RuntimeException('action_forbidden');}
                        Favorites::unpin($database,$auth->username(),View::text('id'));
                    } else throw new RuntimeException('ui_state_invalid');
                }
                $data=[
                    'preferences'=>UiState::preferences($database,$auth->username()),
                    'layout'=>UiState::layout($database,$auth->username()),
                    'layout_revision'=>UiState::layoutRevision($database,$auth->username()),
                    'favorites'=>Favorites::list($database,$auth->username()),
                    'templates'=>$auth->allows('view')?UiState::templates($database):[],
                ];
            } elseif($route==='provider-status'&&$method==='GET') {
                if(!$auth->allows('view')){http_response_code(403);throw new RuntimeException('action_forbidden');}
                session_write_close();
                $overview=new DashboardOverview($registry,$inventory);
                $lookupIds=[];
                $seenCards=[];
                foreach(InstanceContext::cardKeysByRuntime($registry) as $runtimeKey=>$cardKey){
                    if(isset($seenCards[$cardKey]))continue;
                    $seenCards[$cardKey]=true;
                    // Cache keys follow the runtime id used by overview snapshots.
                    $lookupIds[$cardKey]=$runtimeKey;
                }
                $rows=ProviderNavStatus::forProviders($overview,array_values($lookupIds));
                foreach($rows as &$row){
                    $row['id']=InstanceContext::cardKeyFor((string)$row['id'],$registry);
                }
                unset($row);
                $data=$rows;
            } elseif($route==='metrics'&&$method==='GET') {
                if(!$auth->allows('view')){http_response_code(403);throw new RuntimeException('action_forbidden');}
                $timeframe=$_GET['timeframe']??'1h';
                if(!is_string($timeframe)||!isset(MetricStore::WINDOWS[$timeframe]))throw new RuntimeException('ui_state_invalid');
                $preferences=UiState::preferences($database,$auth->username());
                $compare=($_GET['compare_previous']??'')===''?($preferences['compare_previous']===true):in_array((string)($_GET['compare_previous']??''),['1','true'],true);
                session_write_close();
                $coverage=MetricCollector::collect($registry,$inventory,$database,$timeframe);
                $cardMap=InstanceContext::cardKeysByRuntime($registry);
                $cardKeys=array_values(array_unique(array_values($cardMap)));
                $queryKeys=array_values(array_unique([...$cardKeys,...array_keys($registry->all())]));
                $alerts=MetricStore::alerts($database,$queryKeys,$preferences);
                foreach($alerts as &$alert){
                    $alert['provider']=InstanceContext::cardKeyFor((string)$alert['provider'],$registry);
                }
                unset($alert);
                MetricStore::recordThresholdActivity($database,$alerts,$preferences);
                $data=MetricStore::series($database,$queryKeys,$timeframe,$compare)+['coverage'=>$coverage,'alerts'=>$alerts];
                foreach(['series','series_previous'] as $seriesKey){
                    if(!isset($data[$seriesKey])||!is_array($data[$seriesKey]))continue;
                    foreach($data[$seriesKey] as &$row){
                        $row['provider']=InstanceContext::cardKeyFor((string)$row['provider'],$registry);
                    }
                    unset($row);
                }
                $activity=$auth->allows('configure')?$database->activity(15):$database->ownActivity($auth->username());
                $t=View::t(...);$escape=View::escape(...);
                ob_start();require dirname(__DIR__,2).'/views/widgets/activity.php';$data['activity_html']=ob_get_clean();
            } elseif($route==='navigation'&&$method==='GET') {
                $query=$_GET['q']??'';if(!is_string($query)||strlen($query)>200)throw new RuntimeException('ui_state_invalid');
                // Cache-only search: no provider polls and session lock already released by caller when applicable.
                session_write_close();
                $items=[['title'=>t('my_profile'),'group'=>t('account'),'url'=>'?route=profile','provider'=>'webui'],['title'=>t('settings'),'group'=>t('account'),'url'=>'?route=settings','provider'=>'webui']];
                if($auth->allows('view'))$items[]=['title'=>t('overview'),'group'=>t('infrastructure'),'url'=>'?','provider'=>'webui'];
                $navTypes=[];
                foreach(InstanceContext::cardKeysByRuntime($registry) as $runtimeKey=>$cardKey){
                    $type=\Smf\Sdk\Config\ConfigLoader::providerType($runtimeKey);
                    if(isset($navTypes[$type]))continue;
                    $navTypes[$type]=true;
                    if($auth->allows('view')||$type==='opensearch')$items[]=['title'=>ConnectionWizard::label($type),'group'=>t('infrastructure'),'url'=>View::url($type),'provider'=>$cardKey];
                }
                $modulesDir=dirname(__DIR__,2).'/src/Modules';
                if($auth->allows('configure')){
                    $items[]=['title'=>t('connections'),'group'=>t('workspace'),'url'=>'?route=connections','provider'=>'webui'];
                    $items[]=['title'=>t('module_title',module:'providersetup'),'group'=>t('workspace'),'url'=>'?route=providersetup','provider'=>'webui'];
                    if(ExtensionRegistry::isIdEnabled($database,$modulesDir,'audit'))$items[]=['title'=>t('audit_title'),'group'=>t('workspace'),'url'=>'?route=audit','provider'=>'webui'];
                }
                if($auth->role()==='admin'&&ExtensionRegistry::isIdEnabled($database,$modulesDir,'state_backup'))$items[]=['title'=>t('state_backup_title'),'group'=>t('workspace'),'url'=>'?route=state-backup','provider'=>'webui'];
                if($auth->role()==='admin'&&ExtensionRegistry::isIdEnabled($database,$modulesDir,'status_monitor'))$items[]=['title'=>t('status_config_title'),'group'=>t('workspace'),'url'=>'?route=status-config','provider'=>'webui'];
                if($auth->allows('view')&&ExtensionRegistry::isIdEnabled($database,$modulesDir,'fleet'))$items[]=['title'=>t('fleet_title'),'group'=>t('workspace'),'url'=>'?route=fleet','provider'=>'fleet'];
                if($auth->allows('view')&&$database->setting('module:playbooks',false)===true)$items[]=['title'=>t('module_title',module:'playbooks'),'group'=>t('workspace'),'url'=>'?route=playbooks','provider'=>'playbooks'];
                foreach(\Smf\WebUi\Core\ExtensionRegistry::enabledNavItems(dirname(__DIR__,2).'/src/Modules',$database,$auth) as $extNav){
                    if($extNav['id']==='playbooks')continue;
                    $title=t('module_title',module:$extNav['id']);
                    if($title==='module_title')$title=$extNav['label'];
                    $items[]=['title'=>$title,'group'=>t('workspace'),'url'=>$extNav['url'],'provider'=>$extNav['id']];
                }
                if($auth->allows('users'))foreach((new UserStore(getenv('SMF_WEBUI_USERS_FILE')?:dirname(__DIR__,3).'/config/webui-users.json'))->all() as $user)$items[]=['title'=>$user['username'],'group'=>t('user_management'),'url'=>View::url('users',['view'=>'edit','user'=>$user['username']]),'provider'=>'webui'];
                $inventoryItems=InventorySearch::items($registry->all(),$auth);
                foreach($inventoryItems as &$inventoryItem){
                    if(!isset($inventoryItem['provider'])&&isset($inventoryItem['url'])){
                        parse_str(ltrim((string)$inventoryItem['url'],'?'),$parts);
                        $inventoryItem['provider']=is_string($parts['route']??null)?$parts['route']:'webui';
                    }
                }
                unset($inventoryItem);
                $items=array_merge($items,$inventoryItems);
                if($auth->allows('raw')) {
                    $items[]=['title'=>t('developer_tools'),'group'=>t('workspace'),'url'=>'?route=raw','provider'=>'webui'];
                    $docsUrl=\Smf\WebUi\Core\DocsPortal::entryUrl();
                    if($docsUrl!==null){
                        $items[]=['title'=>t('documentation'),'group'=>t('developer_tools'),'url'=>$docsUrl,'provider'=>'webui'];
                    }
                    foreach($database->settingsWithPrefix('snippet:'.$auth->username().':') as $key=>$snippet)$items[]=['title'=>$snippet['title'],'group'=>t('query_snippets'),'url'=>View::url('raw',['tab'=>'query','snippet'=>substr($key,-32)]),'provider'=>'webui'];
                }
                $favorites=Favorites::navigationItems($database,$auth->username());
                $recent=$_GET['recent']??'[]';
                if(!is_string($recent)||strlen($recent)>8192)throw new RuntimeException('ui_state_invalid');
                $recent=json_decode($recent,true,16,JSON_THROW_ON_ERROR);
                if(!is_array($recent)||!array_is_list($recent)||count($recent)>8)throw new RuntimeException('ui_state_invalid');
                $recent=ShellNavigation::recentItems($recent,$registry->all(),$auth);
                $matches=static fn($item)=>$query===''||mb_stripos($item['title'],$query)!==false||(isset($item['provider'])&&mb_stripos((string)$item['provider'],$query)!==false);
                // D4: kind=action items only link to existing confirm pages (GET, no mutation); gated per permission.
                $writable=!ActionPolicy::readOnly();
                $actionGroup=t('palette_actions');
                $actionItems=[];
                if($auth->allows('view')&&$writable){
                    if($auth->allows('configure'))$actionItems[]=['title'=>t('palette_action_fleet_probe'),'group'=>$actionGroup,'url'=>View::url('fleet').'#fleet-probe-form','provider'=>'fleet','kind'=>'action','action'=>'fleet_probe','confirm'=>true];
                    if($auth->allows('operate'))$actionItems[]=['title'=>t('palette_action_fleet_operate'),'group'=>$actionGroup,'url'=>View::url('fleet').'#fleet-operate','provider'=>'fleet','kind'=>'action','action'=>'fleet_operate','confirm'=>true];
                }
                if($auth->role()==='admin')$actionItems[]=['title'=>t('palette_action_cache_clear'),'group'=>$actionGroup,'url'=>View::url('settings',['tab'=>'data']).'#cache-settings','provider'=>'settings','kind'=>'action','action'=>'cache_clear','confirm'=>false];
                $actionItems=array_merge(
                    array_values(array_filter($actionItems,$matches)),
                    InventorySearch::actions($registry->all(),$auth,$query,$writable)
                );
                $data=array_merge(
                    array_values(array_filter($favorites,$matches)),
                    array_values(array_filter($recent,$matches)),
                    array_slice($actionItems,0,12),
                    array_values(array_slice(array_filter($items,$matches),0,30))
                );
            } elseif($route==='notifications') {
                $preferences=UiState::preferences($database,$auth->username());
                if($method==='POST') {
                    $action=View::text('action');
                    if($action==='mark_read') {
                        if(!NotificationCenter::markRead($database,$auth->username(),View::text('id'))) {
                            throw new RuntimeException('notification_not_found');
                        }
                    } elseif($action==='mark_all_read') {
                        NotificationCenter::markAllRead($database,$auth->username());
                    } else {
                        throw new RuntimeException('ui_state_invalid');
                    }
                }
                $limit=isset($_GET['limit'])?(int)$_GET['limit']:30;
                $data=NotificationCenter::feed($database,$auth,$preferences,$limit);
            } else {http_response_code(405);throw new RuntimeException('method_unavailable');}
            JsonApi::ok($data);
        } catch(\Throwable $error) {
            JsonApi::fromThrowable($error);
        }
    }
}
