<?php
declare(strict_types=1);

use Smf\Sdk\Registry\ProviderRegistry;
use Smf\WebUi\Core\{DatabaseManager,ReadCache};
use Smf\WebUi\Modules\OpenSearch\Analytics\{ExportService,SourceRepository};

require dirname(__DIR__).'/bootstrap.php';
if(PHP_SAPI!=='cli')exit(1);
umask(0077);
$project=dirname(__DIR__,2);$state=getenv('SMF_WEBUI_STATE_DIR')?:$project.'/var/webui';
try{
    $database=DatabaseManager::fromEnvironment($state);$database->migrate($project);
    $path=getenv('SMF_PROVIDERS_CONFIG')?:$project.'/config/providers.json';
    ReadCache::configure($state,hash_file('sha256',$path));
    $registry=ProviderRegistry::fromFile($path);
    $count=(new ExportService(new SourceRepository($database),$state))->tick($registry,getenv('SMF_WEBUI_USERS_FILE')?:$project.'/config/webui-users.json');
    echo json_encode(['processed'=>$count],JSON_THROW_ON_ERROR)."\n";
}catch(Throwable){fwrite(STDERR,"Analytics export worker failed; check private service configuration.\n");exit(1);}
