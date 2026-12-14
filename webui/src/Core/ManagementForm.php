<?php
declare(strict_types=1);
namespace Smf\WebUi\Core;

use RuntimeException;

/** Shared validated forms, optimistic concurrency and single-use mutation reviews. */
final class ManagementForm
{
    public static function revision(array $record): string
    {
        ksort($record);return hash('sha256',json_encode($record,JSON_THROW_ON_ERROR));
    }
    public static function values(array $fields,array $input): array
    {
        $values=[];
        foreach($fields as $key=>$field){
            $value=$input[$key]??($field['default']??'');
            if($field['type']==='checkbox')$value=isset($input[$key])&&in_array($input[$key],['1',1,true],true)?'1':'0';
            if(!is_scalar($value))throw new RuntimeException('mg_invalid');
            $value=(string)$value;
            if($field['type']!=='password')$value=trim($value);
            if(str_contains($value,"\0")||strlen($value)>($field['max_length']??65536)||(($field['required']??false)&&$value===''))throw new RuntimeException('mg_invalid');
            if($value!==''&&$field['type']==='number'&&(!preg_match('/^-?[0-9]+$/D',$value)||(int)$value<($field['min']??0)||(int)$value>($field['max']??2147483647)))throw new RuntimeException('mg_invalid');
            if($field['type']==='select'&&!array_key_exists($value,$field['options']))throw new RuntimeException('mg_invalid');
            if($value!==''&&$field['type']==='email'&&!filter_var($value,FILTER_VALIDATE_EMAIL))throw new RuntimeException('mg_invalid');
            if(isset($field['pattern'])&&$value!==''&&!preg_match($field['pattern'],$value))throw new RuntimeException('mg_invalid');
            $values[$key]=$value;
        }
        return $values;
    }
    public static function show(string $provider,string $operation,array $arguments,Auth $auth,DatabaseManager $database,callable $load,callable $fieldsFor,callable $validate,callable $execute,string $redirect,string $title,string $module='core',string $impact='mg_impact'): void
    {
        if(!$auth->allows('operate')){http_response_code(403);throw new RuntimeException('action_forbidden');}
        $record=$load();$fields=$fieldsFor($record);$revision=self::revision($record);$values=[];
        foreach($fields as $key=>$field)$values[$key]=($field['type']==='password'||!empty($field['secret']))?'':(string)($field['default']??$record[$key]??'');
        $error=null;$draft=null;$submitted=($_SERVER['REQUEST_METHOD']??'GET')==='POST';
        $scope=hash('sha256',json_encode([$provider,$operation,$arguments],JSON_THROW_ON_ERROR));
        if($submitted){
            try{
                if(!Csrf::valid($_POST['csrf']??null))throw new RuntimeException('csrf_failed');
                if(View::text('action')==='commit'){
                    ActionPolicy::write($auth);$token=View::text('draft_token');$draft=$_SESSION['management_drafts'][$token]??null;
                    if(!$draft||$draft['scope']!==$scope||$draft['actor']!==$auth->username()||time()-$draft['created']>600)throw new RuntimeException('draft_expired');
                    unset($_SESSION['management_drafts'][$token]);
                    if(!hash_equals($draft['revision'],$revision))throw new RuntimeException('mg_conflict');
                    $values=self::values($fields,$draft['values']);$validate($values,$record);
                    $next=$execute($values,$record);ReadCache::clear();
                    $database->record($auth->username(),$provider,'management_'.$operation,(string)($arguments['id']??$values['name']??$values['domain']??$values['username']??$arguments['node']??''),true);
                    if(!isset($_SESSION['notice']))$_SESSION['notice']='mg_saved';
                    header('Location: '.(is_string($next)&&str_starts_with($next,'?route=')?$next:$redirect),true,303);return;
                }
                if(View::text('action')!=='review')throw new RuntimeException('mg_invalid');
                if(!hash_equals(View::text('revision'),$revision))throw new RuntimeException('mg_conflict');
                $values=self::values($fields,$_POST);$validate($values,$record);
                $token=bin2hex(random_bytes(24));$draft=['scope'=>$scope,'actor'=>$auth->username(),'created'=>time(),'revision'=>$revision,'values'=>$values,'token'=>$token];
                $_SESSION['management_drafts']=array_filter($_SESSION['management_drafts']??[],static fn($item)=>time()-$item['created']<600);
                $_SESSION['management_drafts']=array_slice($_SESSION['management_drafts'],-7,null,true);$_SESSION['management_drafts'][$token]=$draft;
            }catch(\Throwable $exception){
                $key=$exception->getMessage();$translated=LanguageManager::getInstance()->translate($module,$key);$error=$translated!==$key?$translated:View::error($exception);http_response_code($exception->getMessage()==='mg_conflict'?409:400);
                if(View::text('action')==='commit')$database->record($auth->username(),$provider,'management_'.$operation,(string)($arguments['id']??''),false);
                $draft=null;
            }
        }
        $targetUrl=View::url($provider,$arguments);$backUrl=$redirect;
        require dirname(__DIR__,2).'/views/management-form.php';
    }
}
