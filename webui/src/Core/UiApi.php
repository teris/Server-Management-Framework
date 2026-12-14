<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Registry\ProviderRegistry;

final class UiApi
{
    public static function dispatch(string $route, Auth $auth, DatabaseManager $database, ?ProviderRegistry $registry, ?Inventory $inventory): never
    {
        header('Content-Type: application/json; charset=UTF-8');
        if ($auth->role()===null) { http_response_code(401); echo json_encode(['success'=>false,'error'=>t('login_required')]); exit; }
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
                        UiState::saveLayout($database,$auth->username(),$layout);
                    } else throw new RuntimeException('ui_state_invalid');
                }
                $data=['preferences'=>UiState::preferences($database,$auth->username()),'layout'=>UiState::layout($database,$auth->username())];
            } elseif($route==='metrics'&&$method==='GET') {
                if(!$auth->allows('view')){http_response_code(403);throw new RuntimeException('action_forbidden');}
                $timeframe=$_GET['timeframe']??'1h';
                if(!is_string($timeframe)||!isset(MetricStore::WINDOWS[$timeframe]))throw new RuntimeException('ui_state_invalid');
                session_write_close();
                $coverage=MetricCollector::collect($registry,$inventory,$database,$timeframe);
                $data=MetricStore::series($database,array_keys($registry->all()),$timeframe)+['coverage'=>$coverage,'alerts'=>MetricStore::alerts($database,array_keys($registry->all()),UiState::preferences($database,$auth->username()))];
                $activity=$auth->allows('configure')?$database->activity(15):$database->ownActivity($auth->username());
                $t=View::t(...);$escape=View::escape(...);
                ob_start();require dirname(__DIR__,2).'/views/widgets/activity.php';$data['activity_html']=ob_get_clean();
            } elseif($route==='navigation'&&$method==='GET') {
                $query=$_GET['q']??'';if(!is_string($query)||strlen($query)>200)throw new RuntimeException('ui_state_invalid');
                $items=[['title'=>t('my_profile'),'group'=>t('account'),'url'=>'?route=profile'],['title'=>t('settings'),'group'=>t('account'),'url'=>'?route=settings']];
                if($auth->allows('view'))$items[]=['title'=>t('overview'),'group'=>t('infrastructure'),'url'=>'?'];
                foreach($registry->all() as $id=>$provider)if($auth->allows('view')||$id==='opensearch')$items[]=['title'=>ConnectionWizard::label($id),'group'=>t('infrastructure'),'url'=>View::url($id)];
                if($auth->allows('configure')){
                    $items[]=['title'=>t('connections'),'group'=>t('workspace'),'url'=>'?route=connections'];
                    $items[]=['title'=>t('module_title',module:'providersetup'),'group'=>t('workspace'),'url'=>'?route=providersetup'];
                }
                if($auth->allows('view')&&$database->setting('module:playbooks',false)===true)$items[]=['title'=>t('module_title',module:'playbooks'),'group'=>t('workspace'),'url'=>'?route=playbooks'];
                if($auth->allows('users'))foreach((new UserStore(getenv('SMF_WEBUI_USERS_FILE')?:dirname(__DIR__,3).'/config/webui-users.json'))->all() as $user)$items[]=['title'=>$user['username'],'group'=>t('user_management'),'url'=>View::url('users',['view'=>'edit','user'=>$user['username']])];
                $items=array_merge($items,InventorySearch::items($registry->all(),$auth));
                if($auth->allows('raw')) {
                    $items[]=['title'=>t('developer_tools'),'group'=>t('workspace'),'url'=>'?route=raw'];
                    foreach($database->settingsWithPrefix('snippet:'.$auth->username().':') as $key=>$snippet)$items[]=['title'=>$snippet['title'],'group'=>t('query_snippets'),'url'=>View::url('raw',['tab'=>'query','snippet'=>substr($key,-32)])];
                }
                $recent=$_GET['recent']??'[]';
                if(!is_string($recent)||strlen($recent)>8192)throw new RuntimeException('ui_state_invalid');
                $recent=json_decode($recent,true,16,JSON_THROW_ON_ERROR);
                if(!is_array($recent)||!array_is_list($recent)||count($recent)>8)throw new RuntimeException('ui_state_invalid');
                $recent=ShellNavigation::recentItems($recent,$registry->all(),$auth);
                $matches=static fn($item)=>$query===''||mb_stripos($item['title'],$query)!==false;
                $data=array_merge(array_values(array_filter($recent,$matches)),array_values(array_slice(array_filter($items,$matches),0,30)));
            } else {http_response_code(405);throw new RuntimeException('method_unavailable');}
            echo json_encode(['success'=>true,'data'=>$data],JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
        } catch(\Throwable $error) {
            if(http_response_code()<400)http_response_code(400);
            echo json_encode(['success'=>false,'error'=>View::error($error)],JSON_INVALID_UTF8_SUBSTITUTE);
        }
        exit;
    }
}
