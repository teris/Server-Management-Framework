<?php
declare(strict_types=1);
namespace Smf\WebUi\Modules\OpenSearch\Analytics;

final class CursorCodec
{
    private string $key;
    public function __construct(string $state)
    {
        if(!is_dir($state)&&!mkdir($state,0700,true)&&!is_dir($state))throw new AnalyticsException('storage',500);
        $file=fopen($state.'/analytics-cursor.key','c+b');
        if(!$file||!flock($file,LOCK_EX))throw new AnalyticsException('storage',500);
        try{
            @chmod($state.'/analytics-cursor.key',0600);$key=stream_get_contents($file);
            if($key===''){$key=random_bytes(32);rewind($file);if(fwrite($file,$key)!==32||!fflush($file))throw new AnalyticsException('storage',500);}
            if(strlen($key)!==32)throw new AnalyticsException('storage',500);$this->key=$key;
        }finally{flock($file,LOCK_UN);fclose($file);}
    }
    private static function encode(string $value): string{return rtrim(strtr(base64_encode($value),'+/','-_'),'=');}
    public function sign(array $context,array $data,int $anchor): string
    {
        $payload=self::encode(json_encode(['context'=>$context,'data'=>$data,'anchor'=>$anchor,'expires'=>time()+600],JSON_THROW_ON_ERROR));
        return $payload.'.'.self::encode(hash_hmac('sha256',$payload,$this->key,true));
    }
    public function verify(string $token,array $context): array
    {
        if(strlen($token)>32768||substr_count($token,'.')!==1)throw new AnalyticsException('cursor',409);
        [$payload,$signature]=explode('.',$token,2);
        if(!hash_equals(self::encode(hash_hmac('sha256',$payload,$this->key,true)),$signature))throw new AnalyticsException('cursor',409);
        $raw=base64_decode(strtr($payload,'-_','+/'),true);$data=$raw===false?null:json_decode($raw,true,32);
        if(!is_array($data)||($data['context']??null)!==$context||!is_int($data['expires']??null)||$data['expires']<time()||!is_int($data['anchor']??null)||!is_array($data['data']??null))throw new AnalyticsException('cursor',409);
        return $data;
    }
    public static function context(string $owner,array $source,string $widget,array $filters,array $parameters,string $search): array
    {
        return ['owner'=>$owner,'tenant'=>$source['tenant_id'],'source'=>$source['id'],'revision'=>(int)$source['revision'],'widget'=>$widget,'filters'=>FilterSet::hash($filters),'parameters'=>hash('sha256',json_encode($parameters,JSON_THROW_ON_ERROR)),'search'=>hash('sha256',$search)];
    }
}
