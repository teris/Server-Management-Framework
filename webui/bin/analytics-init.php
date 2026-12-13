<?php
declare(strict_types=1);

use Smf\WebUi\Core\{Auth,DatabaseManager,UserStore};
use Smf\WebUi\Modules\OpenSearch\Analytics\SourceRepository;

require dirname(__DIR__).'/bootstrap.php';
if(PHP_SAPI!=='cli')exit(1);
umask(0077);
$project=dirname(__DIR__,2);$username=$argv[1]??'';
$file=getenv('SMF_WEBUI_USERS_FILE')?:$project.'/config/webui-users.json';
$users=json_decode(file_get_contents($file),true,flags:JSON_THROW_ON_ERROR);
if(!isset($users[$username])||($users[$username]['role']??'')!=='admin'||($users[$username]['enabled']??true)!==true){fwrite(STDERR,"An enabled existing administrator username is required.\n");exit(1);}
$_SESSION=['user'=>$username,'credential'=>Auth::credential($users[$username])];$auth=new Auth($users,getenv('SMF_WEBUI_STATE_DIR')?:$project.'/var/webui');
$database=DatabaseManager::fromEnvironment(getenv('SMF_WEBUI_STATE_DIR')?:$project.'/var/webui');$database->migrate($project);$repository=new SourceRepository($database);
if(!$repository->rows('SELECT id FROM webui_analytics_sources WHERE tenant_id=? AND id=?',['main','shopware-main'])){
    $catalog=SourceRepository::catalog();
    $repository->saveSource($auth,['tenant_id'=>'main','tenant_name'=>'SMF','id'=>'shopware-main','name'=>'Shopware 6','system_type'=>'shopware6','enabled'=>true,'config'=>$catalog['shopware6']['source_defaults']]);
    fwrite(STDOUT,"Initial analytics source created; no provider data changed.\n");
}else fwrite(STDOUT,"Existing analytics source preserved.\n");
