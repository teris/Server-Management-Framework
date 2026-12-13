<?php
declare(strict_types=1);
namespace Smf\WebUi\Modules\OpenSearch\Analytics;

final class FilterSet
{
    public static function input(array $input): array
    {
        if(array_diff(array_keys($input),['period','from','to','category','manufacturer','sku','currency']))throw new AnalyticsException('invalid');
        $result=['period'=>$input['period']??'last_7_days','from'=>$input['from']??'','to'=>$input['to']??'','category'=>$input['category']??'','manufacturer'=>$input['manufacturer']??'','sku'=>$input['sku']??'','currency'=>$input['currency']??''];
        if(!in_array($result['period'],['today','last_7_days','last_30_days','custom'],true))throw new AnalyticsException('invalid');
        foreach($result as $value)if(!is_string($value)||mb_strlen($value)>190||preg_match('/[\x00-\x1f\x7f]/',$value))throw new AnalyticsException('invalid');
        if($result['currency']!==''&&!preg_match('/^[A-Z]{3}$/D',$result['currency']))throw new AnalyticsException('invalid');
        return $result;
    }

    public static function normalize(array $input,array $source,int $anchor=0): array
    {
        $input=self::input($input);$anchor=$anchor?:intdiv(time(),5)*5;
        $timezone=new \DateTimeZone($source['timezone']);
        $now=(new \DateTimeImmutable('@'.$anchor))->setTimezone($timezone);$today=$now->setTime(0,0);
        if($input['period']==='custom'){
            foreach(['from','to'] as $name){
                $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$input[$name],$timezone);
                if(!$date||$date->format('Y-m-d')!==$input[$name])throw new AnalyticsException('invalid');
                if($name==='from')$from=$date;else $to=$date->modify('+1 day');
            }
        }else{
            $from=$today->modify(match($input['period']){'today'=>'+0 days','last_7_days'=>'-6 days','last_30_days'=>'-29 days'});$to=$now;
        }
        if($to<$from||$to->getTimestamp()-$from->getTimestamp()>316224000)throw new AnalyticsException('invalid');
        return $input+['from_utc'=>$from->setTimezone(new \DateTimeZone('UTC'))->format('c'),'to_utc'=>$to->setTimezone(new \DateTimeZone('UTC'))->format('c'),'anchor'=>$anchor,'timezone'=>$source['timezone']];
    }

    public static function hash(array $filters): string{return hash('sha256',json_encode(self::input($filters),JSON_THROW_ON_ERROR));}
}
