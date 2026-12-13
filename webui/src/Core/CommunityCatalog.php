<?php
declare(strict_types=1);
namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Http\UnifiedRestClient;

/** Official public catalogue adapter. Remote JavaScript is never executed. */
final class CommunityCatalog
{
    public const TTL=43200;
    public function __construct(private readonly string $state,private readonly mixed $fetcher=null){}
    private function fetch(string $url): string
    {
        if($this->fetcher!==null)return ($this->fetcher)($url);
        $result=(new UnifiedRestClient(['timeout'=>25,'tls'=>['verify_ssl'=>true]]))->send('GET',$url,null,['accept'=>'application/json,text/html,text/plain','user-agent'=>'SMF/4.0.0'])->jsonSerialize();
        if(!$result['success'])throw new RuntimeException('pve_catalog_unavailable');return $result['raw'];
    }
    private function cached(string $key,callable $load,bool $refresh=false): array
    {
        $dir=$this->state.'/community-cache';if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new RuntimeException('pve_catalog_unavailable');
        $path=$dir.'/'.hash('sha256',$key).'.json';$old=is_file($path)?json_decode(file_get_contents($path),true):null;
        if(!$refresh&&is_array($old)&&time()-($old['fetched_at']??0)<self::TTL)return $old+['stale'=>false];
        $lock=fopen($path.'.lock','c');if(!$lock)throw new RuntimeException('pve_catalog_unavailable');
        try{
            if(!flock($lock,LOCK_EX|LOCK_NB)){if($old)return $old+['stale'=>true];throw new RuntimeException('pve_catalog_syncing');}
            try{$data=['fetched_at'=>time(),'data'=>$load()];$tmp=tempnam($dir,'.catalog-');if(!$tmp)throw new RuntimeException('pve_catalog_unavailable');file_put_contents($tmp,json_encode($data,JSON_THROW_ON_ERROR));chmod($tmp,0600);rename($tmp,$path);return $data+['stale'=>false];}
            catch(\Throwable $error){if($old&&!in_array($error->getMessage(),['pve_script_disabled','pve_script_invalid'],true))return $old+['stale'=>true];throw $error;}
        }finally{flock($lock,LOCK_UN);fclose($lock);}
    }
    /** Return one balanced JSON value, respecting quoted strings and escapes. */
    public static function jsonAt(string $text,int $start): array
    {
        $level=0;$quoted=false;$escaped=false;$length=strlen($text);
        for($i=$start;$i<$length;$i++){
            $char=$text[$i];
            if($quoted){if($escaped)$escaped=false;elseif($char==='\\')$escaped=true;elseif($char==='"')$quoted=false;}
            elseif($char==='"')$quoted=true;
            elseif($char==='['||$char==='{')$level++;
            elseif($char===']'||$char==='}'){if(--$level===0){$value=json_decode(substr($text,$start,$i-$start+1),true,128,JSON_THROW_ON_ERROR);if(!is_array($value))throw new RuntimeException('pve_catalog_unavailable');return $value;}}
        }
        throw new RuntimeException('pve_catalog_unavailable');
    }
    public static function parse(string $html): array
    {
        if(strlen($html)>16777216)throw new RuntimeException('pve_catalog_unavailable');
        $rsc='';$offset=0;
        while(($position=strpos($html,'self.__next_f.push(',$offset))!==false){
            $start=strpos($html,'[',$position);if($start===false)break;
            $chunk=self::jsonAt($html,$start);if(($chunk[0]??null)===1&&is_string($chunk[1]??null))$rsc.=$chunk[1];$offset=$start+1;
        }
        if(!preg_match('/"initData"\s*:\s*\{/',$rsc,$match,PREG_OFFSET_CAPTURE))throw new RuntimeException('pve_catalog_unavailable');
        $start=strpos($rsc,'{',$match[0][1]);$data=self::jsonAt($rsc,$start);
        if(!is_array($data['categories']??null)||!is_array($data['scripts']??null)||count($data['scripts'])>20000)throw new RuntimeException('pve_catalog_unavailable');
        $categories=[];foreach($data['categories'] as $row)if(is_string($row['id']??null)&&is_string($row['name']??null))$categories[$row['id']]=['id'=>$row['id'],'name'=>strip_tags($row['name']),'description'=>strip_tags($row['description']??'')];
        $scripts=[];
        foreach($data['scripts'] as $row){
            if(!is_string($row['slug']??null)||!preg_match('/^[a-z0-9][a-z0-9._-]{0,149}$/D',$row['slug']))continue;
            $type=is_array($row['type']??null)?($row['type']['type']??''):$row['type'];if(!in_array($type,['lxc','vm','pve','turnkey','addon'],true))continue;
            if(isset($row['platforms'])&&!in_array('pve',$row['platforms'],true))continue;
            $scripts[]=['slug'=>$row['slug'],'name'=>strip_tags((string)($row['name']??$row['slug'])),'description'=>strip_tags((string)($row['description']??'')),'type'=>$type,'categories'=>array_values(array_intersect($row['categories']??[],array_keys($categories))),'is_dev'=>!empty($row['is_dev']),'architectures'=>$row['architectures']??[]];
        }
        return ['categories'=>array_values($categories),'scripts'=>$scripts];
    }
    public function catalogue(bool $refresh=false): array{return $this->cached('catalogue-v1',fn()=>self::parse($this->fetch('https://community-scripts.org/categories')),$refresh);}
    public function detail(string $slug,bool $refresh=false): array
    {
        if(!preg_match('/^[a-z0-9][a-z0-9._-]{0,149}$/D',$slug))throw new RuntimeException('pve_script_invalid');
        return $this->cached('script-v1:'.$slug,function()use($slug):array{
            $data=json_decode($this->fetch('https://community-scripts.org/api/script-detail?slug='.rawurlencode($slug)),true,128,JSON_THROW_ON_ERROR);
            $script=$data['script']??null;if(!is_array($script)||($script['slug']??'')!==$slug)throw new RuntimeException('pve_script_invalid');
            if(!empty($script['is_deleted'])||!empty($script['is_disabled'])||!empty($script['is_dev']))throw new RuntimeException('pve_script_disabled');
            unset($script['repository_data'],$script['default_passwd']);return $script;
        },$refresh);
    }
    public static function scriptUrl(string $type,string $slug,?string $override=null): string
    {
        $prefix=match($type){'lxc'=>'ct','vm'=>'vm','pve'=>'tools/pve','addon'=>'tools/addon','turnkey'=>'turnkey',default=>throw new RuntimeException('pve_script_invalid')};
        $path=$prefix.'/'.$slug.'.sh';
        if($override){
            $base='https://raw.githubusercontent.com/community-scripts/ProxmoxVE/main/';
            if(str_starts_with($override,$base))$path=substr($override,strlen($base));
            elseif(str_starts_with($override,'https://github.com/community-scripts/ProxmoxVE/raw/main/'))$path=substr($override,strlen('https://github.com/community-scripts/ProxmoxVE/raw/main/'));
            elseif(!str_contains($override,'://'))$path=ltrim($override,'/');
            else throw new RuntimeException('pve_script_invalid');
        }
        if(!preg_match('~^(?:ct|vm|turnkey|tools/(?:pve|addon))/[a-zA-Z0-9][a-zA-Z0-9._/-]{0,199}\.sh$~D',$path)||str_contains($path,'..'))throw new RuntimeException('pve_script_invalid');
        return 'https://raw.githubusercontent.com/community-scripts/ProxmoxVE/main/'.$path;
    }
    public function source(string $url,bool $refresh=false): array
    {
        if(!preg_match('~^https://raw\.githubusercontent\.com/community-scripts/ProxmoxVE/main/(?:ct|vm|turnkey|tools/(?:pve|addon))/[a-zA-Z0-9._/-]+\.sh$~D',$url)||str_contains($url,'..'))throw new RuntimeException('pve_script_invalid');
        return $this->cached('source:'.$url,function()use($url):array{$code=$this->fetch($url);if(strlen($code)>524288||!str_starts_with($code,'#!/'))throw new RuntimeException('pve_script_invalid');return ['url'=>$url,'sha256'=>hash('sha256',$code),'code'=>$code];},$refresh);
    }
}
