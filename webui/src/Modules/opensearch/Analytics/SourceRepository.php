<?php
declare(strict_types=1);
namespace Smf\WebUi\Modules\OpenSearch\Analytics;

use Smf\WebUi\Core\{Auth, DatabaseManager};

final class SourceRepository
{
    public function __construct(public readonly DatabaseManager $database) {}

    public function rows(string $sql, array $parameters = []): array
    {
        $statement=$this->database->getConnection()->prepare($sql);
        $statement->execute($parameters);
        return $statement->fetchAll();
    }

    public static function id(mixed $id): string
    {
        if (!is_string($id) || !preg_match('/^[a-z][a-z0-9_-]{0,63}$/D',$id)) throw new AnalyticsException('invalid');
        return $id;
    }

    public static function catalog(): array
    {
        $project=dirname(__DIR__,5);
        $path=getenv('SMF_ANALYTICS_SYSTEMS_CONFIG') ?: $project.'/config/analytics.systems.example.json';
        $catalog=json_decode(file_get_contents($path),true,64,JSON_THROW_ON_ERROR);
        if (($catalog['version']??null)!==1 || !is_array($catalog['systems']??null)) throw new AnalyticsException('configuration');
        return $catalog['systems'];
    }

    public static function validate(array $config): array
    {
        if(array_diff(array_keys($config),['system_type','provider','timezone','currency','amount_basis','amount_scale','excluded_order_states','locale','datasets','widgets']))throw new AnalyticsException('configuration');
        if(isset($config['provider'])&&$config['provider']!=='opensearch')throw new AnalyticsException('configuration');
        if(isset($config['locale'])&&!in_array($config['locale'],['de','en'],true))throw new AnalyticsException('configuration');
        if (strlen(json_encode($config,JSON_THROW_ON_ERROR))>131072) throw new AnalyticsException('invalid');
        if (!is_array($config['datasets']??null) || !$config['datasets'] || count($config['datasets'])>12 || !is_array($config['widgets']??null)) throw new AnalyticsException('configuration');
        if (!in_array($config['amount_basis']??'', ['gross','net'],true) || !preg_match('/^[A-Z]{3}$/D',$config['currency']??'')) throw new AnalyticsException('configuration');
        if (!in_array($config['timezone']??'',\DateTimeZone::listIdentifiers(),true)) throw new AnalyticsException('configuration');
        $scale=$config['amount_scale']??1;
        if ((!is_int($scale)&&!is_float($scale))||$scale<=0||$scale>1000)throw new AnalyticsException('configuration');
        foreach($config['datasets'] as $name=>$dataset) {
            self::id($name);
            if(!is_array($dataset)||!is_array($dataset['index_patterns']??null)||!$dataset['index_patterns']||count($dataset['index_patterns'])>20)throw new AnalyticsException('configuration');
            if(array_diff(array_keys($dataset),['index_patterns','preferred_alias','time_mode','timestamp_field','scope','fields','nested_path','fixed_filters','fixed_currency','converted_value'])||!array_is_list($dataset['index_patterns']))throw new AnalyticsException('configuration');
            foreach($dataset['index_patterns'] as $pattern)if(!is_string($pattern)||!preg_match('/^[a-z0-9][a-z0-9_.*?-]{0,199}$/D',$pattern))throw new AnalyticsException('configuration');
            if(isset($dataset['preferred_alias'])&&(!is_string($dataset['preferred_alias'])||!self::indexAllowed($dataset['preferred_alias'],$dataset['index_patterns'])))throw new AnalyticsException('configuration');
            if(!in_array($dataset['time_mode']??'', ['events','current_snapshot'],true)||!is_array($dataset['fields']??null))throw new AnalyticsException('configuration');
            foreach($dataset['fields'] as $alias=>$field){self::id($alias);self::fields($field);}
            if($dataset['time_mode']==='events')self::fields($dataset['timestamp_field']??null);
            if(!empty($dataset['nested_path'])){if(!is_string($dataset['nested_path']))throw new AnalyticsException('configuration');self::fields($dataset['nested_path']);}
            $scope=$dataset['scope']??[];if(!is_array($scope))throw new AnalyticsException('configuration');
            if(array_diff(array_keys($scope),($scope['mode']??'')==='term'?['mode','field','values']:['mode']))throw new AnalyticsException('configuration');
            if(($scope['mode']??'')==='term'){
                if(!is_string($scope['field']??null))throw new AnalyticsException('configuration');self::fields($scope['field']);
                if(!is_array($scope['values']??null)||!array_is_list($scope['values'])||!$scope['values']||count($scope['values'])>100)throw new AnalyticsException('configuration');
                foreach($scope['values'] as $value)if(!is_scalar($value)||strlen((string)$value)>190||str_contains((string)$value,'REPLACE_'))throw new AnalyticsException('configuration');
            }elseif(($scope['mode']??'')!=='dedicated_indices')throw new AnalyticsException('configuration');
            $fixed=$dataset['fixed_filters']??[];
            if(!is_array($fixed)||!array_is_list($fixed)||count($fixed)>30)throw new AnalyticsException('configuration');
            foreach($fixed as $filter) {
                if(!is_array($filter)||!in_array($filter['operator']??'',['eq','ne','gte','lte','exists'],true))throw new AnalyticsException('configuration');
                if(array_diff(array_keys($filter),['field','operator','value'])||($filter['operator']!=='exists'&&!is_scalar($filter['value']??null)))throw new AnalyticsException('configuration');
                if(!is_string($filter['field']??null))throw new AnalyticsException('configuration');self::fields($filter['field']);
                if(!is_scalar($filter['value']??true))throw new AnalyticsException('configuration');
            }
        }
        foreach($config['widgets'] as $id=>$settings){
            self::id($id);
            if(!isset(WidgetRegistry::definitions()[$id])||!is_array($settings)||!isset($config['datasets'][$settings['dataset']??'']))throw new AnalyticsException('configuration');
        }
        if(isset($config['excluded_order_states'])&&(!is_array($config['excluded_order_states'])||count($config['excluded_order_states'])>30))throw new AnalyticsException('configuration');
        foreach($config['excluded_order_states']??[] as $value)if(!is_string($value)||strlen($value)>190)throw new AnalyticsException('configuration');
        return $config;
    }

    private static function fields(mixed $field): void
    {
        if(is_array($field)&&!array_is_list($field))throw new AnalyticsException('configuration');
        $values=is_array($field)?$field:[$field];
        if(!$values||count($values)>12)throw new AnalyticsException('configuration');
        foreach($values as $value)if(!is_string($value)||!preg_match('/^[A-Za-z_@][A-Za-z0-9_@.-]{0,189}$/D',$value))throw new AnalyticsException('configuration');
    }

    public static function indexAllowed(string $index,array $patterns): bool
    {
        if(!preg_match('/^[a-z0-9][a-z0-9_.-]{0,199}$/D',$index))return false;
        foreach($patterns as $pattern)if(fnmatch($pattern,$index))return true;
        return false;
    }

    public function sources(Auth $auth): array
    {
        return $this->rows('SELECT s.tenant_id, s.id, s.name, s.system_type, s.enabled, s.revision, t.name AS tenant_name, m.role FROM webui_analytics_sources s JOIN webui_analytics_tenants t ON t.id=s.tenant_id JOIN webui_analytics_memberships m ON m.tenant_id=s.tenant_id WHERE m.username=? AND t.enabled=1 ORDER BY t.name,s.name',[$auth->username()]);
    }

    public function access(Auth $auth,string $tenant,string $id,bool $enabled=true): array
    {
        self::id($tenant);self::id($id);
        if(!$auth->allows('analytics'))throw new AnalyticsException('forbidden',403);
        $rows=$this->rows('SELECT s.*, m.role AS member_role FROM webui_analytics_sources s JOIN webui_analytics_tenants t ON t.id=s.tenant_id JOIN webui_analytics_memberships m ON m.tenant_id=s.tenant_id WHERE s.tenant_id=? AND s.id=? AND m.username=? AND t.enabled=1',[$tenant,$id,$auth->username()]);
        $source=$rows[0]??null;
        if(!$source)throw new AnalyticsException('forbidden',403);
        if($enabled&&!(bool)$source['enabled'])throw new AnalyticsException('disabled',409);
        $source['config']=self::validate(json_decode($source['config_json'],true,64,JSON_THROW_ON_ERROR));
        return $source;
    }

    public function saveSource(Auth $auth,array $input): void
    {
        if(!$auth->allows('configure'))throw new AnalyticsException('forbidden',403);
        $tenant=self::id($input['tenant_id']??null);$id=self::id($input['id']??null);$type=self::id($input['system_type']??null);
        if(!is_string($input['name']??null)||!is_string($input['tenant_name']??$tenant)||!is_array($input['config']??null))throw new AnalyticsException('invalid');
        $name=trim($input['name']);$tenantName=trim($input['tenant_name']??$tenant);
        if($name===''||mb_strlen($name)>120||$tenantName===''||mb_strlen($tenantName)>120||!is_bool($input['enabled']??null))throw new AnalyticsException('invalid');
        $config=self::validate($input['config']??[]);
        $connection=$this->database->getConnection();$connection->beginTransaction();
        try{
            if(!$this->rows('SELECT id FROM webui_analytics_tenants WHERE id=?',[$tenant]))$connection->prepare('INSERT INTO webui_analytics_tenants (id,name,enabled,revision,created_at,updated_at) VALUES (?,?,1,1,?,?)')->execute([$tenant,$tenantName,time(),time()]);
            if(!$this->rows('SELECT username FROM webui_analytics_memberships WHERE tenant_id=? AND username=?',[$tenant,$auth->username()]))$this->addMember($tenant,$auth->username(),'manager');
            $old=$this->rows('SELECT revision FROM webui_analytics_sources WHERE tenant_id=? AND id=?',[$tenant,$id]);
            $json=json_encode($config,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            if($old){
                $revision=$input['revision']??0;if((int)$old[0]['revision']!==$revision)throw new AnalyticsException('conflict',409);
                $statement=$connection->prepare('UPDATE webui_analytics_sources SET name=?,system_type=?,enabled=?,revision=revision+1,config_json=?,validation_json=?,updated_at=? WHERE tenant_id=? AND id=? AND revision=?');
                $statement->execute([$name,$type,$input['enabled'],$json,'{}',time(),$tenant,$id,$revision]);
                if($statement->rowCount()!==1)throw new AnalyticsException('conflict',409);
            }else $connection->prepare('INSERT INTO webui_analytics_sources (tenant_id,id,name,system_type,provider_id,enabled,revision,config_json,validation_json,updated_at) VALUES (?,?,?,?,?, ?,1,?,?,?)')->execute([$tenant,$id,$name,$type,'opensearch',$input['enabled'],$json,'{}',time()]);
            $connection->commit();
        }catch(\Throwable $error){if($connection->inTransaction())$connection->rollBack();throw $error;}
        $this->database->record($auth->username(),'opensearch','analytics_source_saved',$tenant.':'.$id,true);
    }

    public function addMember(string $tenant,string $username,string $role): void
    {
        self::id($tenant);
        if(!in_array($role,['viewer','analyst','manager'],true)||!preg_match('/^[a-zA-Z0-9._-]{1,128}$/D',$username))throw new AnalyticsException('invalid');
        $sql='INSERT INTO webui_analytics_memberships (tenant_id,username,role,revision,created_at) VALUES (?,?,?,1,?)';
        $sql.=$this->database->getDriverType()==='mysql'?' ON DUPLICATE KEY UPDATE role=VALUES(role),revision=revision+1':' ON CONFLICT (tenant_id,username) DO UPDATE SET role=excluded.role,revision=webui_analytics_memberships.revision+1';
        $this->database->getConnection()->prepare($sql)->execute([$tenant,$username,$role,time()]);
    }

    public function adminState(Auth $auth): array
    {
        if(!$auth->allows('configure'))throw new AnalyticsException('forbidden',403);
        return ['tenants'=>$this->rows('SELECT * FROM webui_analytics_tenants ORDER BY id'),'sources'=>$this->rows('SELECT * FROM webui_analytics_sources ORDER BY tenant_id,id'),'memberships'=>$this->rows('SELECT tenant_id,username,role FROM webui_analytics_memberships ORDER BY tenant_id,username'),'catalog'=>self::catalog()];
    }
}
