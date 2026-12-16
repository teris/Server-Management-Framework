<?php
declare(strict_types=1);
namespace Smf\WebUi\Modules\OpenSearch\Analytics;

use Smf\Sdk\Registry\ProviderRegistry;
use Smf\WebUi\Core\{Auth,LanguageManager};
use function Smf\WebUi\Core\t;

final class ExportService
{
    private const SAFE_ERRORS=['export_failed','forbidden','conflict','no_data','cursor','storage','disabled','invalid','mapping_required','missing_index','sku_required','dependency_missing','partial','provider_forbidden','provider_failed','configuration','export_limit','not_found','export_pending'];
    private string $directory;
    public function __construct(private readonly SourceRepository $repository,string $state)
    {
        $this->directory=$state.'/analytics-exports';
        if(!is_dir($this->directory)&&!mkdir($this->directory,0700,true)&&!is_dir($this->directory))throw new AnalyticsException('storage',500);
    }

    public static function safeError(mixed $error): ?string
    {
        return is_string($error)&&in_array($error,self::SAFE_ERRORS,true)?$error:($error===null||$error===''?null:'export_failed');
    }
    public function create(Auth $auth,array $source,string $widget,array $filters,array $parameters,string $search,string $language): array
    {
        if(!in_array($source['member_role'],['analyst','manager'],true))throw new AnalyticsException('forbidden',403);
        if(!isset($source['config']['widgets'][$widget]))throw new AnalyticsException('invalid');
        $count=$this->repository->rows("SELECT id FROM webui_analytics_exports WHERE username=? AND state IN ('queued','running') AND expires_at>?",[$auth->username(),time()]);
        if(count($count)>=3)throw new AnalyticsException('export_limit',429);
        $id=bin2hex(random_bytes(16));
        $request=['filters'=>FilterSet::input($filters),'parameters'=>WidgetRegistry::parameters($widget,$parameters),'search'=>$search,'language'=>in_array($language,['de','en'],true)?$language:'en'];
        $this->repository->database->getConnection()->prepare('INSERT INTO webui_analytics_exports (id,tenant_id,source_id,username,source_revision,widget_id,state,request_json,cursor_json,file_ref,rows_written,created_at,expires_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$id,$source['tenant_id'],$source['id'],$auth->username(),(int)$source['revision'],$widget,'queued',json_encode($request,JSON_THROW_ON_ERROR),'{}',$id.'.csv',0,time(),time()+3600]);
        $this->repository->database->record($auth->username(),'opensearch','analytics_export_created',$id,true);
        return $this->status($auth,$id);
    }
    private static function id(string $id): string
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$id))throw new AnalyticsException('invalid');return $id;
    }
    public function status(Auth $auth,string $id): array
    {
        self::id($id);
        $row=$this->repository->rows('SELECT * FROM webui_analytics_exports WHERE id=? AND username=?',[$id,$auth->username()])[0]??throw new AnalyticsException('not_found',404);
        $source=(new TenantAccess($this->repository))->source($auth,$row['tenant_id'],$row['source_id'],'export');
        if((int)$source['revision']!==(int)$row['source_revision'])throw new AnalyticsException('conflict',409);
        if((int)$row['expires_at']<time())$row['state']='expired';
        $cursor=json_decode($row['cursor_json'],true,64,JSON_THROW_ON_ERROR);
        $error=self::safeError($cursor['error']??null);
        return ['id'=>$id,'state'=>$row['state'],'rows_written'=>(int)$row['rows_written'],'expires_at'=>(int)$row['expires_at'],'error'=>$error,'widget_id'=>$row['widget_id']];
    }

    /** Recent export jobs for the current user on one source, plus worker/timer status hints. */
    public function listForSource(Auth $auth,array $source): array
    {
        $source=(new TenantAccess($this->repository))->source($auth,$source['tenant_id'],$source['id']);
        $rows=$this->repository->rows(
            'SELECT id,widget_id,state,rows_written,created_at,expires_at,cursor_json,source_revision FROM webui_analytics_exports WHERE username=? AND tenant_id=? AND source_id=? ORDER BY created_at DESC,id DESC LIMIT 12',
            [$auth->username(),$source['tenant_id'],$source['id']]
        );
        $jobs=[];$active=0;
        foreach($rows as $row){
            $state=(int)$row['expires_at']<time()?'expired':$row['state'];
            if(in_array($state,['queued','running'],true))$active++;
            $cursor=json_decode($row['cursor_json'],true,64,JSON_THROW_ON_ERROR);
            $jobs[]=[
                'id'=>$row['id'],
                'widget_id'=>$row['widget_id'],
                'state'=>$state,
                'rows_written'=>(int)$row['rows_written'],
                'created_at'=>(int)$row['created_at'],
                'expires_at'=>(int)$row['expires_at'],
                'error'=>self::safeError($cursor['error']??null),
                'revision_match'=>(int)$row['source_revision']===(int)$source['revision'],
            ];
        }
        $lock=$this->directory.'/worker.lock';
        $lockAge=is_file($lock)?max(0,time()-(int)filemtime($lock)):null;
        return [
            'jobs'=>$jobs,
            'active'=>$active,
            'limit'=>3,
            'worker'=>[
                'lock_present'=>is_file($lock),
                'lock_age_seconds'=>$lockAge,
                'timer_unit'=>'smf-analytics-export.timer',
                'service_unit'=>'smf-analytics-export.service',
                'cli'=>'php webui/bin/analytics-export.php',
            ],
        ];
    }
    public function download(Auth $auth,string $id): string
    {
        $status=$this->status($auth,$id);
        if($status['state']!=='ready')throw new AnalyticsException('export_pending',409);
        $path=$this->directory.'/'.self::id($id).'.csv';
        if(!is_file($path))throw new AnalyticsException('not_found',404);
        return $path;
    }

    public static function cell(mixed $value): string
    {
        if($value===null)return '';
        if(is_bool($value))return $value?'1':'0';
        if(is_int($value)||is_float($value))return (string)$value;
        $value=is_scalar($value)?(string)$value:json_encode($value,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        return preg_match('/^[\s]*[=+@-]/u',$value)?"'".$value:$value;
    }

    public function tick(ProviderRegistry $registry,string $usersFile): int
    {
        $lock=fopen($this->directory.'/worker.lock','c');
        if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){if($lock)fclose($lock);return 0;}
        try{
            $this->cleanup();
            // The exclusive worker lock proves no previous worker is still running.
            // Resume interrupted jobs from their durable file/cursor checkpoint.
            $this->repository->database->getConnection()->exec("UPDATE webui_analytics_exports SET state='queued' WHERE state='running'");
            $job=$this->repository->rows("SELECT * FROM webui_analytics_exports WHERE state='queued' AND expires_at>? ORDER BY created_at,id LIMIT 1",[time()])[0]??null;
            if(!$job)return 0;
            $claim=$this->repository->database->getConnection()->prepare("UPDATE webui_analytics_exports SET state='running' WHERE id=? AND state='queued'");$claim->execute([$job['id']]);if($claim->rowCount()!==1)return 0;
            try{
                $users=json_decode(file_get_contents($usersFile),true,64,JSON_THROW_ON_ERROR);$record=$users[$job['username']]??null;
                if(!$record||($record['enabled']??true)!==true)throw new AnalyticsException('forbidden',403);
                $_SESSION=['user'=>$job['username'],'credential'=>Auth::credential($record)];$auth=new Auth($users,dirname($this->directory));
                $source=(new TenantAccess($this->repository))->source($auth,$job['tenant_id'],$job['source_id'],'export');
                if((int)$source['revision']!==(int)$job['source_revision'])throw new AnalyticsException('conflict',409);
                $provider=$registry->get('opensearch')??throw new AnalyticsException('disabled',409);
                $request=json_decode($job['request_json'],true,64,JSON_THROW_ON_ERROR);$cursor=json_decode($job['cursor_json'],true,64,JSON_THROW_ON_ERROR);
                LanguageManager::getInstance()->setLanguage($request['language']);
                $widget=$job['widget_id'];$parameters=WidgetRegistry::parameters($widget,$request['parameters']);
                if(!isset($source['config']['widgets'][$widget]))throw new AnalyticsException('invalid');
                $anchor=$cursor['anchor']??(int)$job['created_at'];$filters=FilterSet::normalize($request['filters'],$source['config'],$anchor);
                $service=new OpenSearchAnalyticsService($provider,$job['username']);$path=$this->directory.'/'.self::id($job['id']).'.csv';
                $file=fopen($path,'c+b');if(!$file)throw new AnalyticsException('storage',500);
                @chmod($path,0600);$offset=$cursor['offset']??0;if(!ftruncate($file,$offset)||fseek($file,$offset)!==0){fclose($file);throw new AnalyticsException('storage',500);}
                $rows=(int)$job['rows_written'];$complete=false;$started=hrtime(true);
                try{
                    for($page=0;$page<5;$page++){
                        $result=WidgetRegistry::get($widget)->run($service,$source,$filters,$parameters,true,$cursor['data']??null,$request['search']);
                        if(in_array($result['state'],['configuration','partial','error'],true)||!$result['columns'])throw new AnalyticsException($result['message']??'no_data');
                        $columns=$cursor['columns']??$result['columns'];$currency=($result['meta']['currency']??$source['config']['currency']);
                        if($offset===0){
                            fwrite($file,"\xEF\xBB\xBF");
                            if(count(array_filter($columns,static fn($column)=>$column['type']==='money'))&&!in_array('currency',array_column($columns,'key'),true))$columns[]=['key'=>'currency','label_key'=>'analytics_col_currency','type'=>'text'];
                            fputcsv($file,array_map(static fn($column)=>t($column['label_key'],module:'opensearch'),$columns),';','"','');
                        }
                        foreach($result['rows'] as $row){$row+=['currency'=>$currency];fputcsv($file,array_map(static fn($column)=>self::cell($row[$column['key']]??null),$columns),';','"','');$rows++;}
                        $offset=ftell($file);$next=$result['next'];
                        if($next!==null&&$next===($cursor['data']??null))throw new AnalyticsException('cursor');
                        $cursor=['data'=>$next,'anchor'=>$anchor,'offset'=>$offset,'columns'=>$columns];
                        if($next===null){$complete=true;break;}
                        if((hrtime(true)-$started)/1000000000>15)break;
                    }
                    fflush($file);
                }finally{fclose($file);}
                $this->repository->database->getConnection()->prepare('UPDATE webui_analytics_exports SET state=?,cursor_json=?,rows_written=? WHERE id=?')->execute([$complete?'ready':'queued',json_encode($cursor,JSON_THROW_ON_ERROR),$rows,$job['id']]);
                if($complete)$this->repository->database->record($job['username'],'opensearch','analytics_export_ready',$job['id'],true);
            }catch(\Throwable $error){
                $reason=self::safeError($error instanceof AnalyticsException?$error->reason:null)??'export_failed';
                $this->repository->database->getConnection()->prepare("UPDATE webui_analytics_exports SET state='failed',cursor_json=? WHERE id=?")->execute([json_encode(['error'=>$reason],JSON_THROW_ON_ERROR),$job['id']]);
                $path=$this->directory.'/'.self::id($job['id']).'.csv';if(is_file($path))unlink($path);
            }
            return 1;
        }finally{flock($lock,LOCK_UN);fclose($lock);}
    }

    private function cleanup(): void
    {
        foreach($this->repository->rows('SELECT id FROM webui_analytics_exports WHERE expires_at<?',[time()]) as $row){
            $path=$this->directory.'/'.self::id($row['id']).'.csv';if(is_file($path))unlink($path);
        }
        $this->repository->database->getConnection()->prepare('DELETE FROM webui_analytics_exports WHERE expires_at<?')->execute([time()]);
        foreach(glob($this->directory.'/*.csv')?:[] as $path){
            $name=basename($path);if(preg_match('/^[a-f0-9]{32}\.csv$/D',$name)&&filemtime($path)<time()-3600&&!$this->repository->rows('SELECT id FROM webui_analytics_exports WHERE id=?',[substr($name,0,32)]))unlink($path);
        }
    }
}
