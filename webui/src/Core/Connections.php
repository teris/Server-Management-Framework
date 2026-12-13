<?php
declare(strict_types=1);
namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Registry\ProviderRegistry;

final class Connections
{
    public static function rememberCheck(DatabaseManager $database, string $id, array $check, string $revision): void
    {
        $database->saveSetting('connection-check:'.$id, [
            'revision'=>$revision, 'checked_at'=>time(), 'ok'=>($check['ok']??false)===true,
            'status'=>(int)($check['status']??0), 'duration_ms'=>(float)($check['duration_ms']??0),
            'error'=>in_array($check['error']??null,['overview_auth_failed','overview_forbidden','provider_error'],true)?$check['error']:null,
        ]);
    }
    public static function show(ConfigManager $config,array $catalog,array $providers,Auth $auth,DatabaseManager $database,bool $submitted): void
    {
        if ($auth->role() !== 'admin') throw new RuntimeException('action_forbidden');
        $source=$config->contents();$document=json_decode($source,true,flags:JSON_THROW_ON_ERROR);
        $revision=hash('sha256',$source);$error=null;
        if($submitted) {
            try {
                $id=View::text('provider');
                if(!isset($catalog[$id],$document['providers'][$id]))throw new RuntimeException('provider_not_found');
                if(!hash_equals($revision,View::text('revision')))throw new RuntimeException('configuration_changed');
                if(View::text('action')==='duplicate') {
                    ActionPolicy::confirmation();
                    $_SESSION['connection_draft']=['provider'=>$id,'entry'=>ConfigManager::duplicateEntry($document['providers'][$id]),
                        'created'=>time(),'checked'=>false,'revision'=>$revision,'token'=>bin2hex(random_bytes(24)),'duplicate'=>true];
                    header('Location: '.View::url('setup',['provider'=>$id]),true,303);return;
                }
                if(View::text('action')==='toggle') {
                    ActionPolicy::confirmation();
                    $document['providers'][$id]['enabled']=View::text('enabled')==='1';
                    foreach($document['providers'] as &$entry)$entry['auth']=(object)($entry['auth']??[]);unset($entry);
                    $config->save(json_encode($document,JSON_THROW_ON_ERROR),View::text('revision'));
                    $database->record($auth->username(),$id,'provider_saved',$id,true);ReadCache::clear();
                    header('Location: ?route=connections',true,303);return;
                }
                if(View::text('action')!=='test')throw new RuntimeException('request_failed');
                if(($document['providers'][$id]['enabled']??false)!==true)throw new RuntimeException('connection_disabled_test');
                $start=hrtime(true);
                try {$check=ProviderHealth::check($id,new ProviderRegistry(['providers'=>[$id=>$document['providers'][$id]]]));}
                catch(\Throwable) {$check=['ok'=>false,'status'=>0,'duration_ms'=>(hrtime(true)-$start)/1000000,'error'=>'provider_error'];}
                self::rememberCheck($database,$id,$check,$revision);
            } catch(\Throwable $exception) {$error=View::error($exception);}
        }
        $checks=$database->settingsWithPrefix('connection-check:');
        require dirname(__DIR__,2).'/views/connections.php';
    }
}
