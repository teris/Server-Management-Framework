<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Registry\ProviderRegistry;

/** Deterministic, reviewable read pipelines. Never guesses or executes write operations. */
final class QueryPipeline
{
    public const CONCURRENCY = 2;

    public function __construct(private readonly ProviderRegistry $registry, private readonly array $catalog) {}

    public function validate(array $plan): array
    {
        $steps = $plan['steps'] ?? null;
        if (!is_array($steps) || !array_is_list($steps) || !$steps || count($steps) > 4) throw new RuntimeException('query_invalid');
        $ids=[];
        foreach ($steps as $step) {
            if (!is_array($step) || array_diff(array_keys($step), ['id','provider','operation','parameters','query','payload','filters'])) throw new RuntimeException('query_invalid');
            if (!is_string($step['id'] ?? null) || !preg_match('/^[a-z][a-z0-9_]{0,20}$/D', $step['id']) || isset($ids[$step['id']])) throw new RuntimeException('query_invalid');
            $ids[$step['id']]=true;
            $id = $step['provider'] ?? '';
            if (!is_string($id) || $this->registry->get($id) === null) throw new RuntimeException('provider_not_found');
            $operation = $step['operation'] ?? '';
            if (!is_string($operation)) throw new RuntimeException('query_invalid');
            $special = in_array($operation, ['@portainer_memory','@website_certificates'], true);
            if ($special && (($operation === '@portainer_memory' && $id !== 'portainer') || ($operation === '@website_certificates' && $id !== 'ispconfig'))) throw new RuntimeException('query_invalid');
            if (!$special) {
                $spec = $this->catalog[$id]['operations'][$operation] ?? null;
                if (!$spec || ($spec['method'] !== 'GET' && !($spec['read_only'] ?? false) && !($id === 'opensearch' && $operation === 'search'))) throw new RuntimeException('query_read_only');
                if (!$this->registry->get($id)->supportsOperation($spec)) throw new RuntimeException('operation_unavailable');
            }
            foreach (['parameters','query','payload'] as $name) if (isset($step[$name]) && !is_array($step[$name])) throw new RuntimeException('query_invalid');
            if (!is_array($step['filters'] ?? []) || count($step['filters'] ?? []) > 10) throw new RuntimeException('query_invalid');
            foreach ($step['filters'] ?? [] as $filter) {
                if (!is_array($filter) || !is_string($filter['field'] ?? null) || !preg_match('/^[a-zA-Z0-9_.-]{1,128}$/D', $filter['field']) || !in_array($filter['operator'] ?? '', ['eq','ne','gt','gte','lt','lte','contains'], true) || !is_scalar($filter['value'] ?? null)) throw new RuntimeException('query_invalid');
            }
        }
        if (isset($plan['join'])) {
            $join=$plan['join'];
            if (!is_array($join) || !isset($ids[$join['left'] ?? ''], $ids[$join['right'] ?? '']) || !in_array($join['mode'] ?? 'left', ['left','inner'], true)) throw new RuntimeException('query_invalid');
            foreach (['left_field','right_field'] as $field) if (!preg_match('/^[a-zA-Z0-9_.-]{1,128}$/D', $join[$field] ?? '')) throw new RuntimeException('query_invalid');
        }
        if (strlen(json_encode($plan,JSON_THROW_ON_ERROR)) > 65536) throw new RuntimeException('query_invalid');
        return $plan;
    }

    public static function field(array $row, string $path): mixed
    {
        foreach (explode('.', $path) as $key) {
            if (!is_array($row) || !array_key_exists($key,$row)) return null;
            $row=$row[$key];
        }
        return $row;
    }

    public static function filter(array $rows, array $filters): array
    {
        foreach ($filters as $filter) $rows=array_values(array_filter($rows,static function ($row) use ($filter): bool {
            $value=self::field($row,$filter['field']); $target=$filter['value'];
            if ($value===null || !is_scalar($value)) return false;
            return match ($filter['operator']) {
                'eq'=>(string)$value===(string)$target, 'ne'=>(string)$value!==(string)$target,
                'contains'=>mb_stripos((string)$value,(string)$target)!==false,
                'gt','gte','lt','lte'=>is_numeric($value)&&is_numeric($target)&&match($filter['operator']) {'gt'=>$value>$target,'gte'=>$value>=$target,'lt'=>$value<$target,'lte'=>$value<=$target},
            };
        }));
        return $rows;
    }

    private static function data(\Smf\Sdk\Contracts\ResponseInterface $response): array
    {
        $result=$response->jsonSerialize();
        if (!$result['success'] || !is_array($result['data'])) throw new RuntimeException('query_provider_failed');
        return $result['data'];
    }

    private function runStep(array $step): array
    {
        $id=$step['provider']; $provider=$this->registry->get($id); $operation=$step['operation'];
        if ($operation==='@website_certificates') {
            $sites=self::data($provider->listWebsites(['primary_id'=>['type'=>'vhost']])); $rows=[]; $unknown=false;
            foreach (array_slice($sites,0,200) as $site) {
                $certificate=function_exists('openssl_x509_parse')&&!empty($site['ssl_cert']) ? @openssl_x509_parse($site['ssl_cert']) : false;
                $expiry=is_array($certificate)?($certificate['validTo_time_t']??null):null;
                if (($site['ssl'] ?? 'n') === 'y' && $expiry === null) $unknown=true;
                $rows[]=['domain'=>$site['domain']??'', 'ssl_enabled'=>($site['ssl']??'n')==='y','letsencrypt'=>($site['ssl_letsencrypt']??'n')==='y',
                    'expires_at'=>$expiry===null?null:gmdate('c',$expiry),'days_remaining'=>$expiry===null?null:(int)floor(($expiry-time())/86400)];
            }
            return ['rows'=>$rows,'limited'=>$unknown||count($sites)>200];
        }
        if ($operation==='@portainer_memory') {
            $environment=(string)($step['parameters']['environment']??'');
            if (!preg_match('/^[1-9][0-9]*$/D',$environment)) throw new RuntimeException('resource_target_invalid');
            $containers=self::data($provider->listContainers($environment)); $rows=[]; $read=0; $limited=false;
            foreach (array_slice($containers,0,200) as $container) {
                $row=['id'=>(string)$container['Id'],'name'=>ltrim((string)($container['Names'][0]??$container['Id']),'/'),'state'=>$container['State']??'', 'memory_percent'=>null];
                if ($row['state']==='running' && $read<10) {
                    $read++;
                    try {
                        $stats=self::data($provider->request('GET','/endpoints/'.$environment.'/docker/containers/'.rawurlencode($row['id']).'/stats',query:['stream'=>'false','one-shot'=>'true']));
                        $usage=$stats['memory_stats']['usage']??null; $limit=$stats['memory_stats']['limit']??null;
                        $cache=$stats['memory_stats']['stats']['inactive_file']??$stats['memory_stats']['stats']['total_inactive_file']??$stats['memory_stats']['stats']['cache']??0;
                        if (is_numeric($usage)&&is_numeric($limit)&&$limit>0) $row['memory_percent']=max(0,100*($usage-min($usage,$cache))/$limit);
                    } catch (\Throwable) { $limited=true; }
                } elseif ($row['state']==='running') $limited=true;
                $rows[]=$row;
            }
            return ['rows'=>$rows,'limited'=>$limited||count($containers)>200];
        }
        $spec=$this->catalog[$id]['operations'][$operation]; $parameters=$step['parameters']??[];
        $endpoint=preg_replace_callback('/\{([a-z_]+)\}/',static function ($match) use ($parameters): string {
            $value=$parameters[$match[1]]??null;
            if ((!is_string($value)&&!is_int($value))||in_array((string)$value,['','.','..'],true)) throw new RuntimeException('query_invalid');
            return rawurlencode((string)$value);
        },$spec['path']);
        $query=($step['query']??[])+($spec['query']??[]);
        if ($id==='opensearch'&&$operation==='search') $query['size']=min(200,max(1,(int)($query['size']??100)));
        $response=$spec['method']==='RPC' ? $provider->rpc($endpoint,$step['payload']??[]) : $provider->request($spec['method'],$endpoint,$step['payload']??null,$query);
        $data=self::data($response); $limited=false;
        if ($id==='proxmox') $data=$data['data']??[];
        if (isset($data['hits']['hits'])&&is_array($data['hits']['hits'])) {
            $total=$data['hits']['total']['value']??$data['hits']['total']??count($data['hits']['hits']);
            $limited=!is_numeric($total)||$total>count($data['hits']['hits'])||($data['hits']['total']['relation']??'eq')!=='eq';
            $data=array_map(static fn ($row)=>($row['_source']??[])+['_id'=>$row['_id']??''],$data['hits']['hits']);
        }
        elseif (isset($data['users'])&&is_array($data['users'])) $data=array_map(static fn ($value)=>['id'=>$value],$data['users']);
        elseif (isset($data['groups'])&&is_array($data['groups'])) $data=array_map(static fn ($value)=>['id'=>$value],$data['groups']);
        if (!array_is_list($data)) $data=[$data];
        $rows=array_map(static fn ($row)=>is_array($row)?$row:['value'=>$row],array_slice($data,0,200));
        return ['rows'=>$rows,'limited'=>$limited||count($data)>=200];
    }

    /**
     * Steps are fetch-independent (join happens after). Execute in waves of CONCURRENCY
     * and merge results by step id for deterministic ordering.
     */
    public function execute(array $plan): array
    {
        $plan = $this->validate($plan);
        $results = [];
        $errors = [];
        $limited = false;
        $waves = array_chunk($plan['steps'], self::CONCURRENCY);
        $maxConcurrent = 0;
        foreach ($waves as $wave) {
            $maxConcurrent = max($maxConcurrent, count($wave));
            // Process-synchronous: SDK HTTP is blocking; waves enforce the concurrency ceiling.
            foreach ($wave as $step) {
                try {
                    $result = $this->runStep($step);
                    $results[$step['id']] = self::filter($result['rows'], $step['filters'] ?? []);
                    $limited = $limited || $result['limited'];
                } catch (\Throwable) {
                    $results[$step['id']] = [];
                    $errors[] = ['step' => $step['id'], 'error' => 'query_provider_failed'];
                }
            }
        }
        $combined = [];
        if (isset($plan['join'])) {
            $join = $plan['join'];
            foreach ($results[$join['left']] as $left) {
                $found = false;
                $leftValue = self::field($left, $join['left_field']);
                foreach ($results[$join['right']] as $right) {
                    $rightValue = self::field($right, $join['right_field']);
                    if ($leftValue !== null && is_scalar($leftValue) && is_scalar($rightValue) && (string) $leftValue === (string) $rightValue) {
                        $combined[] = ['left' => $left, 'right' => $right];
                        $found = true;
                        if (count($combined) >= 500) {
                            $limited = true;
                            break 2;
                        }
                    }
                }
                if (!$found && ($join['mode'] ?? 'left') === 'left') {
                    $combined[] = ['left' => $left, 'right' => null];
                }
                if (count($combined) >= 500) {
                    $limited = true;
                    break;
                }
            }
        } else {
            foreach ($results as $step => $rows) {
                foreach ($rows as $row) {
                    $combined[] = ['step' => $step] + $row;
                }
            }
        }
        return [
            'steps' => $results,
            'rows' => array_slice($combined, 0, 500),
            'errors' => $errors,
            'limited' => $limited || count($combined) > 500,
            'concurrency' => self::CONCURRENCY,
            'max_concurrent' => $maxConcurrent,
        ];
    }

    public function natural(string $input, string $environment = '1'): array
    {
        $text=mb_strtolower($input);
        if (preg_match('/\b(start|stop|restart|reboot|delete|create|remove|neustart|löschen|anlegen|erstellen)\b/u',$text)) throw new RuntimeException('query_natural_unsupported');
        if (preg_match('/ssl|zertifikat|certificate/',$text)) return $this->validate(['steps'=>[['id'=>'certificates','provider'=>'ispconfig','operation'=>'@website_certificates','filters'=>[['field'=>'days_remaining','operator'=>'lte','value'=>30]]]]]);
        if (preg_match('/container|portainer/',$text)&&preg_match('/ram|memory/',$text)) {
            preg_match('/([0-9]{1,3})\s*%/',$text,$match); $threshold=min(100,(int)($match[1]??80));
            $plan=['steps'=>[['id'=>'containers','provider'=>'portainer','operation'=>'@portainer_memory','parameters'=>['environment'=>$environment],'filters'=>[['field'=>'memory_percent','operator'=>'gt','value'=>$threshold]]]]];
            if (preg_match('/opensearch|logs?|fehler|error/',$text)) {
                $plan['steps'][]=['id'=>'logs','provider'=>'opensearch','operation'=>'search','parameters'=>['index'=>'_all'],'payload'=>['size'=>100,'query'=>['bool'=>['filter'=>[['range'=>['@timestamp'=>['gte'=>'now-1h']]]],'must'=>[['query_string'=>['query'=>'error OR ERROR']]]]]]];
                $plan['join']=['left'=>'containers','left_field'=>'name','right'=>'logs','right_field'=>'container.name','mode'=>'left'];
            }
            return $this->validate($plan);
        }
        if (str_contains($text,'proxmox')&&preg_match('/\b(node|nodes|knoten)\b/',$text)) return $this->validate(['steps'=>[['id'=>'nodes','provider'=>'proxmox','operation'=>'list_nodes']]]);
        throw new RuntimeException('query_natural_unsupported');
    }
}
