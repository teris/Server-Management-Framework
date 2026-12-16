<?php
declare(strict_types=1);
use Smf\WebUi\Core\{Auth,DatabaseManager,LanguageManager};
use Smf\WebUi\Modules\OpenSearch\Analytics\{AnalyticsException,DashboardStateRepository,ExportService,FilterSet,KpiAlertService,LayoutTemplates,SourceRepository,WidgetRegistry};
require dirname(__DIR__).'/bootstrap.php';
function checkAnalytics(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function rejectsAnalytics(callable $run,string $reason):void{try{$run();}catch(AnalyticsException $error){checkAnalytics($error->reason===$reason,'unexpected rejection: '.$error->reason);return;}throw new RuntimeException('Expected '.$reason);}
$project=dirname(__DIR__,2);
$databases=[new DatabaseManager('sqlite::memory:')];
if($dsn=getenv('SMF_TEST_DB_DSN'))$databases[]=new DatabaseManager($dsn,getenv('SMF_TEST_DB_USER')?:null,getenv('SMF_TEST_DB_PASSWORD')?:null);
$users=['Admin'=>['password_hash'=>'fixture','role'=>'admin'],'Analyst'=>['password_hash'=>'fixture','role'=>'analytics'],'analyst'=>['password_hash'=>'fixture','role'=>'analytics']];
$config=SourceRepository::catalog()['shopware6']['source_defaults'];
foreach($databases as $database){
    $database->migrate($project);$database->migrate($project);$repository=new SourceRepository($database);
    $tenant='contract-'.bin2hex(random_bytes(5));$auth=new Auth($users,sys_get_temp_dir());$_SESSION=['user'=>'Admin','credential'=>Auth::credential($users['Admin'])];
    $input=['tenant_id'=>$tenant,'id'=>'shop','name'=>'Fixture','system_type'=>'shopware6','enabled'=>true,'config'=>$config];
    try{
        $repository->saveSource($auth,$input);$source=$repository->access($auth,$tenant,'shop');
        checkAnalytics($source['enabled']==1&&$source['member_role']==='manager','source and boolean persistence');
        $input['revision']=1;$repository->saveSource($auth,$input);rejectsAnalytics(fn()=>$repository->saveSource($auth,$input),'conflict');
        $repository->addMember($tenant,'Analyst','analyst');$repository->addMember($tenant,'analyst','viewer');
        $_SESSION=['user'=>'Analyst','credential'=>Auth::credential($users['Analyst'])];$source=$repository->access($auth,$tenant,'shop');
        checkAnalytics($source['member_role']==='analyst','case-sensitive membership');checkAnalytics(!$auth->allows('view')&&$auth->allows('analytics'),'restricted account permissions');
        $states=new DashboardStateRepository($repository);$state=$states->load($auth,$source);$state['layout'][0]['width']=12;
        $saved=$states->save($auth,$source,0,$state['layout'],['sku'=>'A']);checkAnalytics($saved['layout'][0]['width']===12&&$saved['filters']['sku']==='A','layout persistence');
        rejectsAnalytics(fn()=>$states->save($auth,$source,0,$state['layout'],[]),'conflict');
        $alerts=KpiAlertService::evaluate([['key'=>'order_count','value'=>12,'format'=>'integer']],['alert_enabled'=>true,'alert_kpi'=>'order_count','alert_op'=>'gte','alert_value'=>10]);
        checkAnalytics(count($alerts)===1&&$alerts[0]['kpi']==='order_count','kpi threshold hit');
        checkAnalytics(KpiAlertService::evaluate([['key'=>'order_count','value'=>5,'format'=>'integer']],['alert_enabled'=>true,'alert_kpi'=>'order_count','alert_op'=>'gte','alert_value'=>10])===[],'kpi threshold miss');
        $recorded=KpiAlertService::record($repository,$auth,$source,'order_kpis',$alerts);
        checkAnalytics($recorded[0]['activity_recorded']===true,'kpi activity recorded');
        $deduped=KpiAlertService::record($repository,$auth,$source,'order_kpis',$alerts);
        checkAnalytics($deduped[0]['activity_recorded']===false,'kpi activity deduped');
        $_SESSION=['user'=>'Admin','credential'=>Auth::credential($users['Admin'])];$adminSource=$repository->access($auth,$tenant,'shop');
        $templates=new LayoutTemplates($repository);
        $adminState=$states->load($auth,$adminSource);$layout=$adminState['layout'];
        $savedTemplates=$templates->save($auth,$adminSource,'Retail default',$layout);
        checkAnalytics(count($savedTemplates['templates'])===1,'layout template saved');
        $_SESSION=['user'=>'analyst','credential'=>Auth::credential($users['analyst'])];$viewer=$repository->access($auth,$tenant,'shop');
        checkAnalytics($states->load($auth,$viewer)['revision']===0,'viewer layout empty before apply');
        $applied=$templates->apply($auth,$viewer,$savedTemplates['templates'][0]['id'],0);
        checkAnalytics($applied['state']['revision']===1&&count($applied['state']['layout'])===count($layout),'template copied to user layout');
        $_SESSION=['user'=>'Admin','credential'=>Auth::credential($users['Admin'])];$adminSource=$repository->access($auth,$tenant,'shop');
        checkAnalytics($states->load($auth,$adminSource)['revision']===$adminState['revision'],'admin personal layout unchanged by viewer apply');
        $_SESSION=['user'=>'analyst','credential'=>Auth::credential($users['analyst'])];$other=$repository->access($auth,$tenant,'shop');checkAnalytics($other['member_role']==='viewer','lowercase account remains distinct');
        $exportDir=sys_get_temp_dir().'/smf-analytics-export-'.bin2hex(random_bytes(4));
        $exports=new ExportService($repository,$exportDir);
        $listed=$exports->listForSource($auth,$other);
        checkAnalytics(isset($listed['jobs'],$listed['worker']['timer_unit'])&&$listed['active']===0,'export list worker status');
        $_SESSION=['user'=>'Analyst','credential'=>Auth::credential($users['Analyst'])];
        $database->getConnection()->prepare('DELETE FROM webui_analytics_memberships WHERE tenant_id=? AND username=?')->execute([$tenant,'Analyst']);
        checkAnalytics(!$repository->rows('SELECT username FROM webui_analytics_dashboards WHERE tenant_id=? AND username=?',[$tenant,'Analyst']),'membership deletion cascades analyst layout');
        rejectsAnalytics(fn()=>$repository->access($auth,'unknown','shop'),'forbidden');
        echo 'Analytics database contracts passed: '.$database->getDriverType()."\n";
    }finally{$database->getConnection()->prepare('DELETE FROM webui_analytics_tenants WHERE id=?')->execute([$tenant]);$database->getConnection()->prepare('DELETE FROM webui_activity WHERE target LIKE ?')->execute([$tenant.':%']);}
}
$filter=FilterSet::normalize(['period'=>'custom','from'=>'2026-03-29','to'=>'2026-03-29'],$config,1797076800);
checkAnalytics(strtotime($filter['to_utc'])-strtotime($filter['from_utc'])===23*3600,'DST calendar day');
rejectsAnalytics(fn()=>FilterSet::normalize(['period'=>'custom','from'=>'2026-02-30','to'=>'2026-03-01'],$config),'invalid');
$bad=$config;$bad['datasets']['products']['scope']=['mode'=>'term','field'=>'tenant','values'=>['REPLACE_WITH_TENANT']];rejectsAnalytics(fn()=>SourceRepository::validate($bad),'configuration');
rejectsAnalytics(fn()=>WidgetRegistry::parameters('revenue_trend',['interval'=>'minute']),'invalid');
rejectsAnalytics(fn()=>WidgetRegistry::parameters('revenue_trend',['compare_previous'=>'yes']),'invalid');
checkAnalytics(WidgetRegistry::parameters('revenue_trend',['compare_previous'=>true])['compare_previous']===true,'compare_previous accepted');
checkAnalytics(WidgetRegistry::parameters('order_kpis',['alert_enabled'=>true,'alert_kpi'=>'order_count','alert_op'=>'gte','alert_value'=>10.5])['alert_value']===10.5,'kpi alert params accepted');
rejectsAnalytics(fn()=>WidgetRegistry::parameters('order_kpis',['alert_op'=>'eq']),'invalid');
checkAnalytics(ExportService::safeError('forbidden')==='forbidden'&&ExportService::safeError('/tmp/secret')==='export_failed'&&ExportService::safeError(null)===null,'export error allowlist');
checkAnalytics(ExportService::cell(' =SUM(A1)')==="' =SUM(A1)"&&ExportService::cell(-12)==='-12','CSV formula protection preserves numbers');
foreach(['de','en'] as $language){LanguageManager::getInstance()->setLanguage($language);$texts=LanguageManager::getInstance()->loadModuleTranslations('opensearch');foreach(WidgetRegistry::definitions() as $definition)checkAnalytics(isset($texts[$definition['title_key']]),'translated widget title');foreach(['analytics_param_alert_enabled','analytics_exports_title','analytics_template_apply','analytics_error_template_missing'] as $key)checkAnalytics(isset($texts[$key]),'translated '.$key);}
echo "Analytics contracts passed.\n";
