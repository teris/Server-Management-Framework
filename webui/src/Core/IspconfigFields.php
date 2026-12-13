<?php
declare(strict_types=1);
namespace Smf\WebUi\Core;

/** Versioned ISPConfig API field dictionary, shared by details and CRUD forms. */
final class IspconfigFields
{
    public static function dictionary(): array
    {
        static $data=null;
        return $data??=json_decode(file_get_contents(dirname(__DIR__).'/Modules/ispconfig/fields.json'),true,64,JSON_THROW_ON_ERROR)['entities'];
    }
    public static function translationKeys(): array
    {
        $keys=['module'=>[],'core'=>[]];
        foreach(self::dictionary() as $fields)foreach($fields as $field){
            foreach(['label','help'] as $name)if(!empty($field[$name]))$keys['module'][]=$field[$name];
            foreach($field['options']??[] as $option)$keys[str_starts_with($option,'@')?'core':'module'][]=ltrim($option,'@');
        }
        return array_map(static fn(array $items):array=>array_values(array_unique($items)),$keys);
    }
    public static function describe(string $entity,string $field): array
    {
        $description=self::dictionary()[$entity][$field]??null;
        if($description)return $description;
        foreach(self::dictionary() as $fields)if(isset($fields[$field]))return $fields[$field];
        return ['label'=>'ic_extra_attribute','help'=>'ic_help_readonly','type'=>'text','readonly'=>true,'secret'=>false,'default'=>''];
    }
    public static function label(string $entity,string $field): string{return t(self::describe($entity,$field)['label'],module:'ispconfig');}
    public static function fields(string $entity,array $record,Auth $auth): array
    {
        $result=[];
        foreach(self::dictionary()[$entity]??[] as $name=>$spec){
            if($spec['readonly']||($spec['admin_only']&&!$auth->allows('configure')))continue;
            $spec['default']=!empty($spec['secret'])?'':(isset($record[$name])?(is_array($record[$name])?implode(',',$record[$name]):(string)$record[$name]):(string)$spec['default']);
            if(isset($spec['options'])){
                foreach($spec['options'] as &$value)$value=str_starts_with($value,'@')?t(substr($value,1)):t($value,module:'ispconfig');unset($value);
                if(!array_key_exists($spec['default'],$spec['options'])){
                    if(!array_key_exists($name,$record))$spec['default']=(string)(array_key_first($spec['options'])??'');
                    else $spec['options'][$spec['default']]=$spec['default'];
                }
            }
            $group=array_key_first(IspconfigWorkspace::groups([$name=>'']));
            $spec['section']=$group;$spec['section_label']='ic_group_'.$group;
            $result[$name]=$spec;
        }
        return $result;
    }
}
