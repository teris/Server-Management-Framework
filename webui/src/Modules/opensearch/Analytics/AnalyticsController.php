<?php
declare(strict_types=1);
namespace Smf\WebUi\Modules\OpenSearch\Analytics;

use Smf\Sdk\Registry\ProviderRegistry;
use Smf\WebUi\Core\{ActionPolicy,Auth,Csrf,DatabaseManager,Inventory,LanguageManager,OpenSearchAnalyticsPreview,ProviderController,View};
use function Smf\WebUi\Core\t;

final class AnalyticsController
{
    public const READ_ACTIONS=['bootstrap','widget','detail','export_status','export_list','admin_state','layout_templates'];

    public static function show(array $route,Auth $auth,array $catalog,bool $submitted,array $providers,ProviderRegistry $registry,Inventory $inventory,DatabaseManager $database): void
    {
        $view=$_GET['view']??'';
        if($view==='api'){
            if(!$auth->allows('view')){http_response_code(403);throw new \RuntimeException('action_forbidden');}
            ProviderController::show($route,$auth,$catalog,$submitted);return;
        }
        if(in_array($view,['design','analytics-document'],true)){OpenSearchAnalyticsPreview::show($route,$auth,$catalog,$submitted);return;}
        $repository=new SourceRepository($database);
        $state=getenv('SMF_WEBUI_STATE_DIR')?:dirname(__DIR__,5).'/var/webui';
        if($view==='analytics-api'){
            header('Content-Type: application/json; charset=UTF-8');
            try{
                if(!$submitted)throw new AnalyticsException('method',405);
                if(!Csrf::valid($_POST['csrf']??null))throw new AnalyticsException('csrf',403);
                $input=json_decode(View::text('payload'),true,64,JSON_THROW_ON_ERROR);
                if(!is_array($input)||!is_string($input['action']??null))throw new AnalyticsException('invalid');
                $action=$input['action'];
                // Release the session before contacting a provider; widgets may run concurrently.
                if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
                if($action==='admin_state')$result=$repository->adminState($auth);
                elseif($action==='source_save'){
                    self::confirm($input);$repository->saveSource($auth,self::object($input,'source'));$result=$repository->adminState($auth);
                }elseif($action==='membership_save'){
                    self::confirm($input);
                    if(!$auth->allows('configure'))throw new AnalyticsException('forbidden',403);
                    $tenant=SourceRepository::id($input['tenant_id']??null);$username=self::string($input,'username');$role=self::string($input,'role');
                    $users=new \Smf\WebUi\Core\UserStore(getenv('SMF_WEBUI_USERS_FILE')?:dirname(__DIR__,5).'/config/webui-users.json');
                    if(!$users->get($username)||!$repository->rows('SELECT id FROM webui_analytics_tenants WHERE id=?',[$tenant]))throw new AnalyticsException('invalid');
                    if($role==='remove')$database->getConnection()->prepare('DELETE FROM webui_analytics_memberships WHERE tenant_id=? AND username=?')->execute([$tenant,$username]);
                    else $repository->addMember($tenant,$username,$role);
                    $database->record($auth->username(),'opensearch','analytics_membership_saved',$tenant.':'.$username,true);
                    $result=$repository->adminState($auth);
                }elseif(in_array($action,['export_status'],true))$result=(new ExportService($repository,$state))->status($auth,self::string($input,'id'));
                else{
                    $source=(new TenantAccess($repository))->source($auth,self::string($input,'tenant_id'),self::string($input,'source_id'));
                    $states=new DashboardStateRepository($repository);
                    $templates=new LayoutTemplates($repository);
                    if($action==='bootstrap')$result=['source'=>self::publicSource($source),'state'=>$states->load($auth,$source),'definitions'=>array_intersect_key(WidgetRegistry::definitions(),$source['config']['widgets']),'templates'=>$templates->list($auth,$source)['templates']];
                    elseif($action==='state_save'){
                        if(!is_int($input['revision']??null))throw new AnalyticsException('invalid');
                        $result=$states->save($auth,$source,$input['revision'],self::object($input,'layout'),self::object($input,'filters'));
                    }elseif($action==='export_list')$result=(new ExportService($repository,$state))->listForSource($auth,$source);
                    elseif($action==='layout_templates')$result=$templates->list($auth,$source);
                    elseif($action==='layout_template_save'){
                        self::confirm($input);
                        $result=$templates->save($auth,$source,self::string($input,'name'),self::object($input,'layout'));
                    }elseif($action==='layout_template_delete'){
                        self::confirm($input);
                        $result=$templates->delete($auth,$source,self::string($input,'id'));
                    }elseif($action==='layout_template_apply'){
                        self::confirm($input);
                        if(!is_int($input['revision']??null))throw new AnalyticsException('invalid');
                        $result=$templates->apply($auth,$source,self::string($input,'id'),$input['revision']);
                    }elseif(in_array($action,['widget','detail','export_create'],true)){
                        $widget=self::string($input,'widget');
                        if(!isset($source['config']['widgets'][$widget]))throw new AnalyticsException('invalid');
                        $params=WidgetRegistry::parameters($widget,self::object($input,'parameters'));
                        $raw=FilterSet::input(self::object($input,'filters'));
                        $search=self::string($input,'search','');
                        if(mb_strlen($search)>190||preg_match('/[\x00-\x1f\x7f]/',$search))throw new AnalyticsException('invalid');
                        if($action==='export_create')$result=(new ExportService($repository,$state))->create($auth,$source,$widget,$raw,$params,$search,LanguageManager::getInstance()->getCurrentLanguage());
                        else{
                            $codec=new CursorCodec($state);$context=CursorCodec::context($auth->username(),$source,$widget,$raw,$params,$search);
                            $token=self::string($input,'cursor','');$cursor=null;$anchor=0;
                            if($token!==''){$decoded=$codec->verify($token,$context);$cursor=$decoded['data'];$anchor=$decoded['anchor'];}
                            $filters=FilterSet::normalize($raw,$source['config'],$anchor);
                            $service=new OpenSearchAnalyticsService($route['provider_instance'],$auth->username());
                            $result=WidgetRegistry::get($widget)->run($service,$source,$filters,$params,$action==='detail',$cursor,$search);
                            if($cursor!==null&&$result['next']===$cursor)throw new AnalyticsException('cursor',409);
                            if($result['next']!==null)$result['next']=$codec->sign($context,$result['next'],$filters['anchor']);
                            if($action==='widget'){
                                $alerts=KpiAlertService::evaluate($result['kpis']??[],$params);
                                if($alerts)$result['alerts']=KpiAlertService::record($repository,$auth,$source,$widget,$alerts);
                                else $result['alerts']=[];
                            }
                        }
                    }else throw new AnalyticsException('invalid');
                }
                echo json_encode(['success'=>true,'data'=>$result],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
            }catch(\Throwable $error){
                $reason=$error instanceof AnalyticsException?$error->reason:'invalid';
                $status=$error instanceof AnalyticsException?$error->httpStatus:400;
                $code=match($reason){'csrf'=>'csrf_failed','forbidden'=>'action_forbidden',default=>'analytics_'.$reason};
                http_response_code($status);
                echo json_encode(['success'=>false,'code'=>$code,'reason'=>$reason,'error'=>t('analytics_error_'.$reason,module:'opensearch')],JSON_INVALID_UTF8_SUBSTITUTE);
            }
            exit;
        }
        if($view==='analytics-export'){
            try{
                $id=$_GET['id']??'';if(!is_string($id))throw new AnalyticsException('invalid');
                $file=(new ExportService($repository,$state))->download($auth,$id);
                header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="analytics-'.$id.'.csv"');
                header('Content-Length: '.filesize($file));readfile($file);exit;
            }catch(AnalyticsException $error){http_response_code($error->httpStatus);throw new \RuntimeException('action_forbidden');}
        }
        if($submitted||!in_array($view,['','analytics'],true)){http_response_code(404);throw new \RuntimeException('not_found');}
        $sources=$repository->sources($auth);$canConfigure=$auth->allows('configure');
        $translations=LanguageManager::getInstance()->loadModuleTranslations('opensearch');
        $tr=static fn(string $key):string=>View::escape(t($key,module:'opensearch'));
        $escape=View::escape(...);
        require $route['directory'].'/analytics.php';
    }
    private static function string(array $input,string $key,?string $default=null): string
    {
        $value=$input[$key]??$default;if(!is_string($value))throw new AnalyticsException('invalid');return $value;
    }
    private static function object(array $input,string $key): array
    {
        if(!is_array($input[$key]??null))throw new AnalyticsException('invalid');return $input[$key];
    }
    private static function confirm(array $input): void
    {
        if(($input['confirm']??false)!==true)throw new AnalyticsException('confirmation',400);
    }
    private static function publicSource(array $source): array
    {
        return array_intersect_key($source,array_flip(['tenant_id','id','name','system_type','revision','member_role']))+['timezone'=>$source['config']['timezone'],'currency'=>$source['config']['currency']];
    }
}
