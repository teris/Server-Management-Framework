<?php
declare(strict_types=1);
namespace Smf\WebUi\Modules\OpenSearch\Analytics;

use Smf\Sdk\Providers\Provider;
use Smf\WebUi\Core\ReadCache;

/** Read-only analytics orchestration; HTTP and authentication remain in the public SDK. */
final class OpenSearchAnalyticsService
{
    private bool $partial=false;
    public function __construct(private readonly Provider $provider,private readonly string $owner){}

    private function wire(string $method,string $path,?array $body=null,array $query=[]): array
    {
        $wire=$this->provider->request($method,$path,$body,$query)->jsonSerialize();
        if(!$wire['success']){
            if(in_array($wire['status_code'],[401,403],true))throw new AnalyticsException('provider_forbidden',403);
            if($wire['status_code']===404)throw new AnalyticsException('missing_index',404);
            throw new AnalyticsException('provider_failed',502);
        }
        if(!is_array($wire['data']))throw new AnalyticsException('provider_failed',502);
        $data=$wire['data'];
        if(!empty($data['timed_out'])||($data['_shards']['failed']??0)>0)$this->partial=true;
        return $data;
    }

    private static function flatten(array $properties,string $prefix='',?string $nested=null): array
    {
        $result=[];
        foreach($properties as $key=>$value){
            if(!is_array($value))continue;
            $name=$prefix.$key;$path=($value['type']??'')==='nested'?$name:$nested;
            if(isset($value['type'])&&!in_array($value['type'],['object','nested'],true))$result[$name]=['type'=>$value['type'],'nested'=>$nested,'analyzer'=>$value['fields']['search']['analyzer']??''];
            $result+=self::flatten($value['properties']??[],$name.'.',$path);
            $result+=self::flatten($value['fields']??[],$name.'.',$nested);
        }
        return $result;
    }

    public function metadata(array $source,string $dataset,string $indexFilter=''): array
    {
        $settings=$source['config']['datasets'][$dataset]??throw new AnalyticsException('mapping_required',422);
        if($indexFilter!==''&&!preg_match('/^[a-z0-9][a-z0-9_.*?-]{0,199}$/D',$indexFilter))throw new AnalyticsException('invalid');
        $key='analytics:meta:v1:'.$source['tenant_id'].':'.$source['id'].':'.$source['revision'].':'.$dataset.':'.$indexFilter;
        $meta=ReadCache::remember($key,function()use($source,$dataset,$settings,$indexFilter):array{
            $index=$settings['preferred_alias']??implode(',',$settings['index_patterns']);
            try{$mapping=$this->wire('GET','/'.rawurlencode($index).'/_mapping');}
            catch(AnalyticsException $error){if($error->reason==='missing_index')return ['ok'=>false,'missing'=>true];throw $error;}
            if(!$mapping)return ['ok'=>false,'missing'=>true];
            $indices=array_keys($mapping);
            if($indexFilter!==''){
                $indices=array_values(array_filter($indices,static fn($name)=>fnmatch($indexFilter,$name)));
                if(!$indices)return ['ok'=>false,'missing'=>true];
                $mapping=array_intersect_key($mapping,array_flip($indices));
            }
            $all=[];$conflicts=[];$coverage=[];
            foreach($mapping as $record){
                $fields=self::flatten($record['mappings']['properties']??[]);
                foreach($fields as $field=>$spec){$coverage[$field]=($coverage[$field]??0)+1;if(isset($all[$field])&&$all[$field]['type']!==$spec['type'])$conflicts[$field]=true;else $all[$field]=$spec;}
            }
            foreach($all as $field=>$_)if(isset($conflicts[$field])||$coverage[$field]!==count($mapping))unset($all[$field]);
            $resolved=[];
            foreach($settings['fields'] as $alias=>$candidates){
                foreach((array)$candidates as $candidate){
                    if($candidate==='@localized_name')$candidate=self::localized($all,'name',$source['config']['locale']??'de');
                    if(isset($all[$candidate])){$resolved[$alias]=$candidate;break;}
                }
            }
            $timestamp=null;
            foreach((array)($settings['timestamp_field']??[]) as $candidate)if(in_array($all[$candidate]['type']??'', ['date','date_nanos'],true)){$timestamp=$candidate;break;}
            // Keep the alias as the query target: resolving it to backing indices
            // would discard any OpenSearch alias filter or routing restriction.
            return ['ok'=>true,'dataset'=>$dataset,'settings'=>$settings,'index'=>$settings['preferred_alias']??implode(',',$indices),'index_scope'=>isset($settings['preferred_alias'])&&$indexFilter!==''?$indices:[],'indices'=>count($indices),'fields'=>$resolved,'types'=>$all,'timestamp'=>$timestamp];
        },false,true);
        if(!empty($meta['missing']))throw new AnalyticsException('missing_index',404,['dataset'=>$dataset]);
        return $meta;
    }

    private static function localized(array $fields,string $prefix,string $locale): string
    {
        $fallback='';$language=str_starts_with($locale,'de')?'german':'english';
        foreach($fields as $field=>$spec)if(preg_match('/^'.preg_quote($prefix,'/').'\.[a-zA-Z0-9_]+$/D',$field)&&$spec['type']==='keyword'){
            $fallback=$fallback?:$field;if(str_contains($spec['analyzer'],$language))return $field;
        }
        return $fallback;
    }

    private function field(array $meta,string $alias,bool $numeric=false): string
    {
        $field=$meta['fields'][$alias]??throw new AnalyticsException('mapping_required',422,['dataset'=>$meta['dataset'],'field'=>$alias]);
        $type=$meta['types'][$field]['type']??'';
        if($numeric&&!in_array($type,['long','integer','short','byte','double','float','half_float','scaled_float','unsigned_long'],true))throw new AnalyticsException('mapping_required',422,['field'=>$alias]);
        if(!$numeric&&$type==='text')throw new AnalyticsException('mapping_required',422,['field'=>$alias]);
        return $field;
    }

    private function filters(array $source,array $meta,array $filters,string $search=''): array
    {
        $root=[];$nested=[];$settings=$meta['settings'];
        if($meta['index_scope'])$root[]=['terms'=>['_index'=>$meta['index_scope']]];
        $add=function(string $field,array $clause)use(&$root,&$nested,$meta):void{
            $path=$meta['types'][$field]['nested']??null;
            if($path)$nested[$path][]=$clause;else $root[]=$clause;
        };
        if($settings['time_mode']==='events'){
            if(!$meta['timestamp'])throw new AnalyticsException('mapping_required',422,['field'=>'timestamp']);
            $add($meta['timestamp'],['range'=>[$meta['timestamp']=>['gte'=>$filters['from_utc'],'lt'=>$filters['to_utc']]]]);
        }
        if(($settings['scope']['mode']??'')==='term'){
            $field=$settings['scope']['field'];
            if(!isset($meta['types'][$field])||!in_array($meta['types'][$field]['type'],['keyword','constant_keyword','long','integer'],true))throw new AnalyticsException('mapping_required',422,['field'=>'tenant_scope']);
            $add($field,['terms'=>[$field=>$settings['scope']['values']]]);
        }
        foreach($settings['fixed_filters']??[] as $filter){
            $field=$filter['field'];if(!isset($meta['types'][$field]))throw new AnalyticsException('mapping_required',422,['field'=>$field]);
            $clause=match($filter['operator']){'eq'=>['term'=>[$field=>$filter['value']]],'ne'=>['bool'=>['must_not'=>[['term'=>[$field=>$filter['value']]]]]],'gte','lte'=>['range'=>[$field=>[$filter['operator']=>$filter['value']]]],'exists'=>['exists'=>['field'=>$field]]};$add($field,$clause);
        }
        foreach(['category','manufacturer','sku'] as $alias)if(($filters[$alias]??'')!==''){$field=$this->field($meta,$alias);$add($field,['term'=>[$field=>$filters[$alias]]]);}
        if(in_array($meta['dataset'],['orders','prices'],true)){
            $currency=$filters['currency']?:$source['config']['currency'];
            if(isset($meta['fields']['currency'])){$field=$this->field($meta,'currency');$add($field,['term'=>[$field=>$currency]]);}
            elseif(($settings['fixed_currency']??null)!==$currency)throw new AnalyticsException('mapping_required',422,['field'=>'currency']);
        }
        if($meta['dataset']==='orders'&&($source['config']['excluded_order_states']??[])){
            $field=$this->field($meta,'state');$add($field,['bool'=>['must_not'=>[['terms'=>[$field=>$source['config']['excluded_order_states']]]]]]);
        }
        if($search!==''){
            $should=[];
            foreach(['sku','name','query'] as $alias)if(isset($meta['fields'][$alias])){
                $field=$this->field($meta,$alias);$value='*'.str_replace(['\\','*','?'],['\\\\','\\*','\\?'],mb_strtolower($search)).'*';
                $clause=['wildcard'=>[$field=>['value'=>$value,'case_insensitive'=>true]]];$path=$meta['types'][$field]['nested']??null;
                $should[]=$path?['nested'=>['path'=>$path,'query'=>$clause]]:$clause;
            }
            if($should)$root[]=['bool'=>['should'=>$should,'minimum_should_match'=>1]];
        }
        foreach($nested as $path=>$clauses)$root[]=['nested'=>['path'=>$path,'query'=>['bool'=>['filter'=>$clauses]]]];
        return ['query'=>$root?['bool'=>['filter'=>$root]]:['match_all'=>(object)[]],'nested'=>$nested];
    }

    private function search(array $source,array $meta,array $body,bool $cache=true,array $query=[]): array
    {
        $body+=['timeout'=>'4s','track_total_hits'=>true];
        $load=fn()=>$this->wire('POST','/'.rawurlencode($meta['index']).'/_search',$body,$query);
        $key='analytics:query:'.hash('sha256',json_encode([$this->owner,$source['tenant_id'],$source['id'],$source['revision'],$meta['index'],$body,$query],JSON_THROW_ON_ERROR));
        $data=$cache?ReadCache::remember($key,$load,false,true):$load();
        if(!empty($data['timed_out'])||($data['_shards']['failed']??0)>0)$this->partial=true;
        return $data;
    }

    public function run(string $widget,array $source,array $filters,array $parameters,bool $detail=false,?array $cursor=null,string $search=''): array
    {
        $this->partial=false;$started=hrtime(true);
        $dataset=$source['config']['widgets'][$widget]['dataset']??throw new AnalyticsException('invalid');
        try{
            $meta=$this->metadata($source,$dataset,$parameters['index_filter']??'');
            $result=match($widget){
                'search_kpis'=>$this->searchKpis($source,$meta,$filters,$detail,$cursor,$search),
                'top_search_terms','zero_result_searches'=>$this->terms($source,$meta,$filters,$parameters,$detail,$cursor,$search,$widget==='zero_result_searches'),
                'order_kpis'=>$this->orderKpis($source,$meta,$filters,$detail,$cursor,$search),
                'revenue_trend'=>$this->revenue($source,$meta,$filters,$parameters,$detail,$cursor,$search),
                'top_products'=>$this->topProducts($source,$meta,$filters,$parameters,$detail,$cursor,$search),
                'price_history'=>$this->prices($source,$meta,$filters,$parameters,$detail,$cursor,$search),
                'recent_price_changes'=>$this->changes($source,$meta,$filters,$parameters,$detail,$cursor,$search),
                'catalog_distribution'=>$this->distribution($source,$meta,$filters,$parameters,$detail,$cursor,$search),
                'stock_demand_alerts'=>$this->stock($source,$meta,$filters,$parameters,$detail,$cursor,$search),
            };
            $result+=['state'=>'ok','message'=>null,'kpis'=>[],'rows'=>[],'columns'=>[],'next'=>null,'series'=>[],'chart'=>$parameters['chart']??'table','meta'=>[]];
            if($this->partial){$result['state']='partial';$result['message']='partial';$result['next']=null;}
            elseif(!$result['rows']&&!$result['kpis']&&!$result['series']&&$result['state']==='ok'){$result['state']='empty';$result['message']='no_data';}
            $result['meta']+=['time_mode'=>$meta['settings']['time_mode'],'currency'=>$filters['currency']?:$source['config']['currency'],'amount_basis'=>$source['config']['amount_basis'],'indices'=>$meta['indices'],'duration_ms'=>round((hrtime(true)-$started)/1000000,1),'checked_at'=>gmdate('c')];
            return $result;
        }catch(AnalyticsException $error){
            if(!in_array($error->reason,['missing_index','mapping_required','sku_required','dependency_missing'],true))throw $error;
            return ['state'=>$error->reason==='missing_index'?'empty':'configuration','message'=>$error->reason,'details'=>$error->details,'rows'=>[],'columns'=>[],'kpis'=>[],'series'=>[],'next'=>null,'meta'=>['duration_ms'=>round((hrtime(true)-$started)/1000000,1),'checked_at'=>gmdate('c')]];
        }
    }

    private static function columns(array $types): array
    {
        $result=[];foreach($types as $key=>$type)$result[]=['key'=>$key,'label_key'=>'analytics_col_'.$key,'type'=>$type];return $result;
    }

    private static function total(array $data): int{return (int)($data['hits']['total']['value']??$data['hits']['total']??0);}

    private function searchKpis(array $source,array $meta,array $filters,bool $detail,?array $cursor,string $search): array
    {
        if($detail)return $this->documents($source,$meta,$filters,['query','hits','converted','sku'],$cursor,$search);
        $query=$this->filters($source,$meta,$filters);$body=['size'=>0,'query'=>$query['query']];
        if(isset($meta['fields']['converted']))$body['aggs']['converted']=['filter'=>['term'=>[$this->field($meta,'converted')=>$meta['settings']['converted_value']??true]]];
        $data=$this->search($source,$meta,$body);$count=self::total($data);$converted=isset($data['aggregations']['converted'])?(int)$data['aggregations']['converted']['doc_count']:null;
        return ['state'=>$converted===null?'partial':'ok','message'=>$converted===null?'attribution_missing':null,'kpis'=>[['key'=>'search_count','value'=>$count,'format'=>'integer'],['key'=>'search_conversion','value'=>$count&&$converted!==null?100*$converted/$count:null,'format'=>'percent']]];
    }

    private function terms(array $source,array $meta,array $filters,array $params,bool $detail,?array $cursor,string $search,bool $zero): array
    {
        $field=$this->field($meta,'query');$query=$this->filters($source,$meta,$filters,$search)['query'];
        if($zero){$hits=$this->field($meta,'hits',true);$query=['bool'=>['filter'=>[$query,['term'=>[$hits=>0]]]]];}
        $group=$detail?['composite'=>['size'=>100,'sources'=>[['term'=>['terms'=>['field'=>$field]]]]]+($cursor?['after'=>$cursor['after']]:[])]:['terms'=>['field'=>$field,'size'=>$params['limit'],'show_term_doc_count_error'=>true]];
        $group['aggs']['last_time']=['max'=>['field'=>$meta['timestamp']]];
        $data=$this->search($source,$meta,['size'=>0,'query'=>$query,'aggs'=>['rows'=>$group]]);$aggregation=$data['aggregations']['rows']??[];$rows=[];
        foreach($aggregation['buckets']??[] as $bucket)$rows[]=['term'=>$detail?$bucket['key']['term']:$bucket['key'],'count'=>(int)$bucket['doc_count'],'last_time'=>$bucket['last_time']['value']??null];
        return ['columns'=>self::columns(['term'=>'text','count'=>'integer','last_time'=>'date']),'rows'=>$rows,'x_key'=>'term','y_keys'=>['count'],'next'=>$detail&&$rows&&isset($aggregation['after_key'])?['after'=>$aggregation['after_key']]:null,'meta'=>['order'=>$detail?'key':'count','approximate'=>($aggregation['doc_count_error_upper_bound']??0)>0]];
    }

    private function monetary(array $source,array $meta,array $filters): array
    {
        $query=$this->filters($source,$meta,$filters);$path=$meta['settings']['nested_path']??null;
        if($path&&isset($query['nested'][$path])){
            $amount=$this->field($meta,'item_revenue',true);
            $aggregation=['nested'=>['path'=>$path],'aggs'=>['selected'=>['filter'=>['bool'=>['filter'=>$query['nested'][$path]]],'aggs'=>['amount'=>['sum'=>['field'=>$amount]],'orders'=>['reverse_nested'=>(object)[]]]]]];
            return ['query'=>$query['query'],'agg'=>$aggregation,'nested'=>true];
        }
        $amount=$this->field($meta,'amount',true);
        return ['query'=>$query['query'],'agg'=>['filter'=>['match_all'=>(object)[]],'aggs'=>['amount'=>['sum'=>['field'=>$amount]]]],'nested'=>false];
    }

    private static function monetaryValues(array $data,bool $nested): array
    {
        if($nested)return ['amount'=>(float)($data['selected']['amount']['value']??0),'count'=>(int)($data['selected']['orders']['doc_count']??0)];
        return ['amount'=>(float)($data['amount']['value']??0),'count'=>(int)($data['doc_count']??0)];
    }

    private function orderKpis(array $source,array $meta,array $filters,bool $detail,?array $cursor,string $search): array
    {
        if($detail)return $this->documents($source,$meta,$filters,['id','amount','currency','state'],$cursor,$search);
        $spec=$this->monetary($source,$meta,$filters);$data=$this->search($source,$meta,['size'=>0,'query'=>$spec['query'],'aggs'=>['money'=>$spec['agg']]]);
        $values=self::monetaryValues($data['aggregations']['money']??[],$spec['nested']);$amount=$values['amount']*($source['config']['amount_scale']??1);$count=$values['count'];
        return ['kpis'=>[['key'=>'revenue','value'=>$amount,'format'=>'money'],['key'=>'order_count','value'=>$count,'format'=>'integer'],['key'=>'aov','value'=>$count?$amount/$count:null,'format'=>'money']],'meta'=>['amount_scope'=>$spec['nested']?'line_items':'orders']];
    }

    private function revenue(array $source,array $meta,array $filters,array $params,bool $detail,?array $cursor,string $search): array
    {
        $spec=$this->monetary($source,$meta,$filters);
        $rows=$this->revenueRows($source,$meta,$filters,$params,$spec);
        if($search!=='')$rows=array_values(array_filter($rows,static fn($row)=>str_contains(gmdate('Y-m-d',(int)($row['time']/1000)),$search)));
        $series=[];
        if(!empty($params['compare_previous'])&&!$detail){
            $from=strtotime($filters['from_utc']);$to=strtotime($filters['to_utc']);$delta=max(0,$to-$from);
            $previous=$filters;$previous['from_utc']=gmdate('c',$from-$delta);$previous['to_utc']=gmdate('c',$from);
            $prior=$this->revenueRows($source,$meta,$previous,$params,$this->monetary($source,$meta,$previous));
            $series=[
                ['name'=>'analytics_series_current','points'=>array_map(static fn($row)=>['x'=>$row['time'],'y'=>$row['revenue']],$rows),'unit'=>'money'],
                ['name'=>'analytics_series_previous','points'=>array_map(static fn($row)=>['x'=>$row['time']+$delta*1000,'y'=>$row['revenue']],$prior),'unit'=>'money'],
            ];
        }
        return ['rows'=>$rows,'columns'=>self::columns(['time'=>'date','revenue'=>'money','count'=>'integer']),'series'=>$series,'x_key'=>'time','y_keys'=>['revenue'],'meta'=>['amount_scope'=>$spec['nested']?'line_items':'orders','compare_previous'=>!empty($params['compare_previous'])]];
    }

    private function revenueRows(array $source,array $meta,array $filters,array $params,array $spec): array
    {
        $histogram=['field'=>$meta['timestamp'],'calendar_interval'=>$params['interval'],'time_zone'=>$source['config']['timezone'],'min_doc_count'=>0];
        $histogram['extended_bounds']=['min'=>$filters['from_utc'],'max'=>gmdate('c',strtotime($filters['to_utc'])-1)];
        $data=$this->search($source,$meta,['size'=>0,'query'=>$spec['query'],'aggs'=>['rows'=>['date_histogram'=>$histogram,'aggs'=>['money'=>$spec['agg']]]]]);$rows=[];
        foreach($data['aggregations']['rows']['buckets']??[] as $bucket){$money=self::monetaryValues($bucket['money']??[],$spec['nested']);$rows[]=['time'=>$bucket['key'],'revenue'=>$money['amount']*($source['config']['amount_scale']??1),'count'=>$money['count']];}
        return $rows;
    }

    private function topProducts(array $source,array $meta,array $filters,array $params,bool $detail,?array $cursor,string $search): array
    {
        $sku=$this->field($meta,'sku');$quantity=$this->field($meta,'quantity',true);$revenue=$this->field($meta,'item_revenue',true);$path=$meta['types'][$sku]['nested']??null;
        $filtersSpec=$this->filters($source,$meta,$filters,$search);
        $terms=$detail?['composite'=>['size'=>100,'sources'=>[['sku'=>['terms'=>['field'=>$sku]]]]]+($cursor?['after'=>$cursor['after']]:[])]:['terms'=>['field'=>$sku,'size'=>$params['limit'],'order'=>[$params['sort']=>'desc']]];
        $terms['aggs']=['quantity'=>['sum'=>['field'=>$quantity]],'revenue'=>['sum'=>['field'=>$revenue]]];
        if(isset($meta['fields']['name']))$terms['aggs']['names']=['terms'=>['field'=>$this->field($meta,'name'),'size'=>1]];
        $aggs=['rows'=>$terms];
        if($path)$aggs=['items'=>['nested'=>['path'=>$path],'aggs'=>['selected'=>['filter'=>isset($filtersSpec['nested'][$path])?['bool'=>['filter'=>$filtersSpec['nested'][$path]]]:['match_all'=>(object)[]],'aggs'=>$aggs]]]];
        $data=$this->search($source,$meta,['size'=>0,'query'=>$filtersSpec['query'],'aggs'=>$aggs]);$aggregation=$path?($data['aggregations']['items']['selected']['rows']??[]):($data['aggregations']['rows']??[]);$rows=[];
        foreach($aggregation['buckets']??[] as $bucket)$rows[]=['sku'=>$detail?$bucket['key']['sku']:$bucket['key'],'name'=>$bucket['names']['buckets'][0]['key']??'','quantity'=>$bucket['quantity']['value']??0,'revenue'=>($bucket['revenue']['value']??0)*($source['config']['amount_scale']??1)];
        if($search!=='')$rows=self::matching($rows,$search);
        return ['rows'=>$rows,'columns'=>self::columns(['sku'=>'text','name'=>'text','quantity'=>'integer','revenue'=>'money']),'x_key'=>'sku','y_keys'=>[$params['sort']],'next'=>$detail&&isset($aggregation['after_key'])?['after'=>$aggregation['after_key']]:null,'meta'=>['order'=>$detail?'key':$params['sort']]];
    }

    private function prices(array $source,array $meta,array $filters,array $params,bool $detail,?array $cursor,string $search): array
    {
        $sku=$this->field($meta,'sku');$price=$this->field($meta,'new_price',true);
        $skus=$filters['sku']!==''?[$filters['sku']]:array_values(array_filter(array_map('trim',explode(',',$params['skus']))));
        if(!$skus)throw new AnalyticsException('sku_required',422);
        if(count($skus)>10)throw new AnalyticsException('invalid');
        if($detail)return $this->documents($source,$meta,$filters,['sku','name','old_price','new_price','currency'],$cursor,$search,['terms'=>[$sku=>$skus]],true);
        $query=$this->filters($source,$meta,$filters)['query'];$query=['bool'=>['filter'=>[$query,['terms'=>[$sku=>$skus]]]]];
        $data=$this->search($source,$meta,['size'=>0,'query'=>$query,'aggs'=>['skus'=>['terms'=>['field'=>$sku,'size'=>10],'aggs'=>['history'=>['date_histogram'=>['field'=>$meta['timestamp'],'calendar_interval'=>'day','time_zone'=>$source['config']['timezone']],'aggs'=>['last'=>['top_hits'=>['size'=>1,'sort'=>[[$meta['timestamp']=>'desc']],'_source'=>false,'fields'=>[$price]]]]]]]]]);
        $rows=[];$series=[];
        foreach($data['aggregations']['skus']['buckets']??[] as $group){$points=[];foreach($group['history']['buckets']??[] as $bucket){$value=$bucket['last']['hits']['hits'][0]['fields'][$price][0]??null;if(!is_numeric($value))continue;$value*=$source['config']['amount_scale']??1;$rows[]=['sku'=>$group['key'],'time'=>$bucket['key'],'price'=>$value];$points[]=['x'=>$bucket['key'],'y'=>$value];}$series[]=['name'=>$group['key'],'points'=>$points,'unit'=>'money'];}
        $warnings=[];
        if($params['include_sales']){
            try{$orderMeta=$this->metadata($source,'orders');$sales=$this->salesTimeline($source,$orderMeta,$filters,$skus);$series=array_merge($series,$sales);}
            catch(AnalyticsException $error){if(!in_array($error->reason,['missing_index','mapping_required'],true))throw $error;$warnings[]='sales_unavailable';}
        }
        return ['rows'=>$rows,'columns'=>self::columns(['sku'=>'text','time'=>'date','price'=>'money']),'series'=>$series,'x_key'=>'time','y_keys'=>['price'],'meta'=>['warnings'=>$warnings,'price_sampling'=>'last_event_per_day']];
    }

    private function salesTimeline(array $source,array $meta,array $filters,array $skus): array
    {
        $sku=$this->field($meta,'sku');$quantity=$this->field($meta,'quantity',true);$path=$meta['types'][$sku]['nested']??null;$spec=$this->filters($source,$meta,$filters);
        $bySku=['filter'=>['bool'=>['filter'=>array_merge($path?($spec['nested'][$path]??[]):[],[['terms'=>[$sku=>$skus]]])]],'aggs'=>['skus'=>['terms'=>['field'=>$sku,'size'=>10],'aggs'=>['quantity'=>['sum'=>['field'=>$quantity]]]]]];
        if($path)$inner=['nested'=>['path'=>$path],'aggs'=>['selected'=>$bySku]];else $inner=['filter'=>['match_all'=>(object)[]],'aggs'=>['selected'=>$bySku]];
        $data=$this->search($source,$meta,['size'=>0,'query'=>$spec['query'],'aggs'=>['days'=>['date_histogram'=>['field'=>$meta['timestamp'],'calendar_interval'=>'day','time_zone'=>$source['config']['timezone']],'aggs'=>['items'=>$inner]]]]);$series=[];
        foreach($data['aggregations']['days']['buckets']??[] as $day)foreach($day['items']['selected']['skus']['buckets']??[] as $bucket)$series[$bucket['key']][]=['x'=>$day['key'],'y'=>$bucket['quantity']['value']??0];
        $result=[];foreach($series as $key=>$points)$result[]=['name'=>$key,'points'=>$points,'unit'=>'quantity'];return $result;
    }

    private function changes(array $source,array $meta,array $filters,array $params,bool $detail,?array $cursor,string $search): array
    {
        $result=$this->documents($source,$meta,$filters,['sku','name','old_price','new_price','currency'],$cursor,$search,null,$detail,$detail?100:$params['limit']);
        foreach($result['rows'] as &$row){$row['difference']=is_numeric($row['old_price']??null)&&$row['old_price']!=0&&is_numeric($row['new_price']??null)?100*($row['new_price']-$row['old_price'])/$row['old_price']:null;}unset($row);
        $result['columns']=self::columns(['sku'=>'text','name'=>'text','old_price'=>'money','new_price'=>'money','difference'=>'percent','time'=>'date']);
        $result['x_key']='sku';$result['y_keys']=['old_price','new_price'];
        return $result;
    }

    private function distribution(array $source,array $meta,array $filters,array $params,bool $detail,?array $cursor,string $search): array
    {
        $alias=$params['group_by'];$field=$this->field($meta,$alias);$query=$this->filters($source,$meta,$filters)['query'];
        $group=$detail?['composite'=>['size'=>100,'sources'=>[['term'=>['terms'=>['field'=>$field]]]]]+($cursor?['after'=>$cursor['after']]:[])]:['terms'=>['field'=>$field,'size'=>$params['limit'],'show_term_doc_count_error'=>true]];
        $data=$this->search($source,$meta,['size'=>0,'query'=>$query,'aggs'=>['rows'=>$group]]);$aggregation=$data['aggregations']['rows']??[];$count=self::total($data);$rows=[];$ids=[];
        foreach($aggregation['buckets']??[] as $bucket){$id=$detail?$bucket['key']['term']:$bucket['key'];$ids[]=$id;$rows[]=['group'=>$id,'name'=>$id,'count'=>(int)$bucket['doc_count'],'share'=>$count?100*$bucket['doc_count']/$count:null];}
        $labels=$this->labels($source,$meta,$filters,$alias,$ids);foreach($rows as &$row)$row['name']=$labels[(string)$row['group']]??$row['group'];unset($row);
        if($search!=='')$rows=self::matching($rows,$search);
        return ['rows'=>$rows,'columns'=>self::columns(['group'=>'text','name'=>'text','count'=>'integer','share'=>'percent']),'x_key'=>'name','y_keys'=>['count'],'next'=>$detail&&isset($aggregation['after_key'])?['after'=>$aggregation['after_key']]:null,'meta'=>['total_products'=>$count,'multiple_categories'=>$alias==='category','order'=>$detail?'key':'count','approximate'=>($aggregation['doc_count_error_upper_bound']??0)>0]];
    }

    private function labels(array $source,array $meta,array $filters,string $alias,array $ids): array
    {
        if(!$ids)return [];$path=$alias==='category'?'categories':'manufacturer';$id=$path.'.id';
        $name=self::localized($meta['types'],$path.'.name',$source['config']['locale']??'de');if(!$name&&isset($meta['types'][$path.'.name']))$name=$path.'.name';
        if(!$name||!isset($meta['types'][$id])||($meta['types'][$id]['nested']??null)!==$path)return [];
        $query=$this->filters($source,$meta,$filters)['query'];
        $data=$this->search($source,$meta,['size'=>0,'query'=>$query,'aggs'=>['labels'=>['nested'=>['path'=>$path],'aggs'=>['selected'=>['filter'=>['terms'=>[$id=>$ids]],'aggs'=>['ids'=>['terms'=>['field'=>$id,'size'=>count($ids)],'aggs'=>['name'=>['terms'=>['field'=>$name,'size'=>1]]]]]]]]]]);$result=[];
        foreach($data['aggregations']['labels']['selected']['ids']['buckets']??[] as $bucket)$result[(string)$bucket['key']]=$bucket['name']['buckets'][0]['key']??$bucket['key'];return $result;
    }

    private function stock(array $source,array $meta,array $filters,array $params,bool $detail,?array $cursor,string $search): array
    {
        $stock=$this->field($meta,'stock',true);$sku=$this->field($meta,'sku');$query=$this->filters($source,$meta,$filters,$search)['query'];$query=['bool'=>['filter'=>[$query,['range'=>[$stock=>['lt'=>$params['minimum_stock']]]]]]];
        $all=$this->documents($source,$meta,$filters,['sku','name','stock'],$cursor,$search,['range'=>[$stock=>['lt'=>$params['minimum_stock']]]],$detail,$detail?100:100);
        $skus=array_values(array_unique(array_filter(array_column($all['rows'],'sku'))));$sales=$searches=[];$available=0;
        foreach(['orders','searches'] as $dataset){
            try{$demand=$this->metadata($source,$dataset);$amounts=$this->demand($source,$demand,$filters,$skus);if($dataset==='orders')$sales=$amounts;else $searches=$amounts;$available++;}
            catch(AnalyticsException $error){if(!in_array($error->reason,['missing_index','mapping_required'],true))throw $error;}
        }
        if(!$available)throw new AnalyticsException('dependency_missing',422);
        $rows=[];foreach($all['rows'] as $row){$key=(string)($row['sku']??'');$row['sales']=$sales[$key]??null;$row['searches']=$searches[$key]??null;if(($row['sales']!==null&&$row['sales']>=$params['minimum_sales'])||($row['searches']!==null&&$row['searches']>=$params['minimum_searches']))$rows[]=$row;}
        $all['rows']=$detail?$rows:array_slice($rows,0,$params['limit']);$all['columns']=self::columns(['sku'=>'text','name'=>'text','stock'=>'integer','searches'=>'integer','sales'=>'integer']);
        $all['x_key']='sku';$all['y_keys']=['stock','searches','sales'];
        $all['meta']=['demand_signals'=>$available,'candidate_sample'=>!$detail,'candidate_limit'=>100,'warnings'=>$available<2?['demand_partial']:[]];return $all;
    }

    private function demand(array $source,array $meta,array $filters,array $skus): array
    {
        if(!$skus)return [];$sku=$this->field($meta,'sku');$path=$meta['types'][$sku]['nested']??null;$spec=$this->filters($source,$meta,$filters);$group=['terms'=>['field'=>$sku,'size'=>count($skus)]];
        if($meta['dataset']==='orders')$group['aggs']['quantity']=['sum'=>['field'=>$this->field($meta,'quantity',true)]];
        $inner=['filter'=>['bool'=>['filter'=>array_merge($path?($spec['nested'][$path]??[]):[],[['terms'=>[$sku=>$skus]]])]],'aggs'=>['skus'=>$group]];
        $aggs=$path?['items'=>['nested'=>['path'=>$path],'aggs'=>['selected'=>$inner]]]:['selected'=>$inner];
        $data=$this->search($source,$meta,['size'=>0,'query'=>$spec['query'],'aggs'=>$aggs]);$buckets=$path?($data['aggregations']['items']['selected']['skus']['buckets']??[]):($data['aggregations']['selected']['skus']['buckets']??[]);$result=array_fill_keys($skus,0);
        foreach($buckets as $bucket)$result[(string)$bucket['key']]=$meta['dataset']==='orders'?($bucket['quantity']['value']??0):$bucket['doc_count'];return $result;
    }

    private function documents(array $source,array $meta,array $filters,array $aliases,?array $cursor,string $search,?array $extra=null,bool $paged=true,int $size=100): array
    {
        $fields=[];foreach($aliases as $alias)if(isset($meta['fields'][$alias])&&!($meta['types'][$meta['fields'][$alias]]['nested']??null))$fields[$alias]=$meta['fields'][$alias];
        $spec=$this->filters($source,$meta,$filters,$search);$query=$extra?['bool'=>['filter'=>[$spec['query'],$extra]]]:$spec['query'];
        $wireFields=array_values($fields);if($meta['timestamp'])$wireFields[]=$meta['timestamp'];
        $sort=$meta['timestamp']?[[$meta['timestamp']=>'desc'],['_index'=>'asc'],[$this->field($meta,'id')=>'asc']]:[['_index'=>'asc'],[$this->field($meta,'id')=>'asc']];
        $pit=null;
        if($paged){
            $pit=$cursor['pit']??null;
            if(!$pit){$created=$this->wire('POST','/'.rawurlencode($meta['index']).'/_search/point_in_time',null,['keep_alive'=>'5m','allow_partial_pit_creation'=>'false']);$pit=$created['pit_id']??throw new AnalyticsException('provider_failed',502);}
            $body=['size'=>$size,'query'=>$query,'sort'=>$sort,'_source'=>false,'fields'=>$wireFields,'pit'=>['id'=>$pit,'keep_alive'=>'5m'],'timeout'=>'4s','track_total_hits'=>true];
            if(isset($cursor['after']))$body['search_after']=$cursor['after'];
            try{$data=$this->wire('POST','/_search',$body);}catch(AnalyticsException $error){if($error->reason==='missing_index')throw new AnalyticsException('cursor',409);throw $error;}
        }else $data=$this->search($source,$meta,['size'=>$size,'query'=>$query,'sort'=>$sort,'_source'=>false,'fields'=>$wireFields]);
        $rows=[];
        foreach($data['hits']['hits']??[] as $hit){
            $row=[];foreach($fields as $alias=>$field)$row[$alias]=$hit['fields'][$field][0]??null;
            foreach(['amount','old_price','new_price'] as $money)if(is_numeric($row[$money]??null))$row[$money]*=$source['config']['amount_scale']??1;
            if($meta['timestamp'])$row['time']=$hit['fields'][$meta['timestamp']][0]??null;
            $rows[]=$row;
        }
        $types=[];foreach($fields as $alias=>$field)$types[$alias]=in_array($alias,['stock','hits','quantity'],true)?'integer':(in_array($alias,['amount','old_price','new_price'],true)?'money':'text');if($meta['timestamp'])$types['time']='date';
        return ['rows'=>$rows,'columns'=>self::columns($types),'next'=>$paged&&count($rows)===$size?['pit'=>$data['pit_id']??$pit,'after'=>end($data['hits']['hits'])['sort']??throw new AnalyticsException('provider_failed',502)]:null,'meta'=>['total_rows'=>self::total($data),'order'=>$meta['timestamp']?'time':'index']];
    }

    private static function matching(array $rows,string $search): array
    {
        return array_values(array_filter($rows,static fn($row)=>mb_stripos(implode(' ',array_filter($row,'is_scalar')),$search)!==false));
    }
}
