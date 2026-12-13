<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Registry\ProviderRegistry;

final class QueryAssistant
{
    public static function show(Auth $auth, ProviderRegistry $registry, array $catalog, array $providerRoutes, DatabaseManager $database, bool $submitted): void
    {
        if (!$auth->allows('raw')) throw new RuntimeException('action_forbidden');
        $runner=new QueryPipeline($registry,$catalog);$error=null;$result=null;$draft=null;$prompt='';
        $prefix='snippet:'.$auth->username().':';$plan=['steps'=>[]];
        $snippetId=$_GET['snippet']??'';
        if(is_string($snippetId)&&preg_match('/^[a-f0-9]{32}$/D',$snippetId))$plan=$database->setting($prefix.$snippetId,['plan'=>$plan])['plan'];
        if($submitted) {
            try {
                $action=View::text('action');
                if($action==='execute') {
                    ActionPolicy::confirmation();$draft=$_SESSION['query_draft']??null;
                    if(!$draft||$draft['actor']!==$auth->username()||time()-$draft['created']>600||!hash_equals($draft['token'],View::text('draft_token')))throw new RuntimeException('draft_expired');
                    $plan=$runner->validate($draft['plan']);unset($_SESSION['query_draft']);
                    session_write_close();
                    $start=hrtime(true);$result=$runner->execute($plan);
                    RequestHistory::record($database,$auth->username(),'multi','QUERY','pipeline', $result['errors']?207:200,(hrtime(true)-$start)/1000000);
                    $database->record($auth->username(),'multi','query_executed','pipeline',!$result['errors']);
                    $draft=null;
                } elseif($action==='delete_snippet') {
                    ActionPolicy::confirmation();$id=View::text('snippet_id');
                    if(!preg_match('/^[a-f0-9]{32}$/D',$id))throw new RuntimeException('query_invalid');
                    $database->deleteSetting($prefix.$id);
                } else {
                    $prompt=View::text('prompt');
                    $decoded=$action==='natural'?null:json_decode(View::text('plan'),true,64,JSON_THROW_ON_ERROR);
                    if($action!=='natural'&&!is_array($decoded))throw new RuntimeException('query_invalid');
                    $plan=$action==='natural'?$runner->natural($prompt,View::text('environment')?:'1'):$runner->validate($decoded);
                    if($action==='save_snippet') {
                        $title=trim(View::text('title'));
                        if($title===''||strlen($title)>160||count($database->settingsWithPrefix($prefix))>=20)throw new RuntimeException('query_snippet_limit');
                        $database->saveSetting($prefix.bin2hex(random_bytes(16)),['title'=>$title,'plan'=>$plan,'created_at'=>time()]);
                    } else {
                        $draft=['actor'=>$auth->username(),'created'=>time(),'token'=>bin2hex(random_bytes(24)),'plan'=>$plan];
                        $_SESSION['query_draft']=$draft;
                    }
                }
            } catch(\Throwable $exception) { $error=View::error($exception); }
        }
        $snippets=$database->settingsWithPrefix($prefix);
        $operations=[];
        foreach($providerRoutes as $id=>$module)foreach($catalog[$id]['operations']??[] as $name=>$spec) {
            if($spec['method']!=='GET'&&!($spec['read_only']??false)&&!($id==='opensearch'&&$name==='search'))continue;
            if(!$module['provider_instance']->supportsOperation($spec))continue;
            $operations[$id][$name]=['label'=>t('operation_'.$name,module:$module['language_module']),'method'=>$spec['method'],'path'=>$spec['path']];
        }
        foreach(['portainer'=>['@portainer_memory','query_container_memory'],'ispconfig'=>['@website_certificates','query_website_certificates']] as $id=>[$name,$label])if(isset($providerRoutes[$id]))$operations[$id][$name]=['label'=>t($label),'method'=>'GET','path'=>'SDK'];
        require dirname(__DIR__,2).'/views/query-assistant.php';
    }
}
