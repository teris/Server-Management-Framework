<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use Smf\Sdk\Config\ConfigLoader;
use Smf\Sdk\Registry\ProviderRegistry;

/** Local route metadata only: no provider calls, resource names or secret query values. */
final class ShellNavigation
{
    /** @param array<string, mixed> $providers runtime key or legacy type → provider */
    private static function hasProvider(array $providers, string $route): bool
    {
        if (isset($providers[$route])) {
            return true;
        }
        if (!isset(ProviderRegistry::CLASSES[$route])) {
            return false;
        }
        foreach ($providers as $key => $_) {
            if (ConfigLoader::providerType((string) $key) === $route) {
                return true;
            }
        }
        return false;
    }

    private const VIEWS = [
        'overview'=>'overview', 'detail'=>'shell_detail', 'resources'=>'shell_resources',
        'config'=>'shell_configuration', 'configuration'=>'shell_configuration', 'settings'=>'settings',
        'logs'=>'shell_logs', 'templates'=>'shell_templates', 'community'=>'pve_community',
        'analytics'=>'shell_analytics', 'design'=>'shell_design', 'api'=>'api_tools',
        'create'=>'shell_create', 'wizard'=>'shell_create', 'manage'=>'shell_edit',
        'action'=>'actions', 'node'=>'node', 'edit'=>'shell_edit', 'delete'=>'delete',
        'vps'=>'shell_vps', 'dedicated'=>'shell_dedicated', 'domains'=>'shell_domains', 'ips'=>'shell_ips',
        'users'=>'shell_users', 'groups'=>'shell_groups', 'apps'=>'shell_apps',
        'cron'=>'shell_cron', 'mail'=>'shell_mail',
    ];
    private const TABS = [
        'overview'=>'overview', 'resources'=>'shell_resources', 'network'=>'shell_network',
        'snapshots'=>'shell_snapshots', 'backups'=>'shell_backups', 'logs'=>'shell_logs',
        'console'=>'shell_console', 'config'=>'shell_configuration', 'configuration'=>'shell_configuration',
        'settings'=>'settings', 'query'=>'shell_query', 'raw'=>'shell_raw',
    ];
    private const ENTITIES = [
        'clients'=>'shell_clients', 'websites'=>'shell_websites', 'domains'=>'shell_domains',
        'ftp'=>'shell_ftp', 'ssh'=>'shell_ssh', 'databases'=>'shell_databases',
        'database_users'=>'shell_database_users', 'mail_domains'=>'shell_mail_domains',
        'mailboxes'=>'shell_mailboxes', 'forwards'=>'shell_forwards', 'zones'=>'shell_zones',
        'dns_records'=>'shell_dns_records', 'servers'=>'shell_servers', 'cron'=>'shell_cron',
    ];
    private const GLOBALS = [
        ''=>'overview', 'fleet'=>'fleet_title', 'profile'=>'my_profile', 'settings'=>'settings', 'connections'=>'connections',
        'setup'=>'new_connection', 'config'=>'configuration', 'users'=>'user_management', 'raw'=>'developer_tools','playbooks'=>'playbooks_title','maintenance_window'=>'module_title',
        'providersetup'=>'module_title', 'audit'=>'audit_title', 'state-backup'=>'state_backup_title',
    ];

    private static function value(array $query, string $key): string
    {
        return is_string($query[$key]??null) && strlen($query[$key])<=128 ? $query[$key] : '';
    }

    private static function identifier(string $value): bool
    {
        return (bool)preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,127}$/D', $value);
    }

    public static function context(string $route, array $query, array $providers, Auth $auth): array
    {
        $home=$auth->allows('view') ? ['label'=>t('overview'),'url'=>'?'] : ['label'=>t('my_profile'),'url'=>'?route=profile'];
        $crumbs=[$home];$recent=null;$view=self::value($query,'view');$tab=self::value($query,'tab');
        $title=t(self::GLOBALS[$route]??('provider_'.$route));
        $isProvider=self::hasProvider($providers,$route)&&($auth->allows('view')||$route==='opensearch'&&$auth->allows('analytics'));
        if($isProvider){
            $providerTitle=t('provider_'.$route);$title=$providerTitle;
            $crumbs[]=['label'=>$providerTitle,'url'=>View::url($route)];$safe=['route'=>$route];
            $instance=self::value($query,'instance');
            if($instance!==''&&ConfigLoader::isInstanceId($instance)&&$instance!=='default'){
                $runtimeKey=ConfigLoader::runtimeKey($route,$instance);
                $crumbs[]=[
                    'label'=>InstanceLabel::resolve(null,$runtimeKey,$instance),
                    'url'=>View::url($route,['instance'=>$instance]),
                ];
                $safe['instance']=$instance;
            }
            $entity=self::value($query,'entity');
            $service=self::value($query,'service');
            $zone=self::value($query,'zone');
            if($route==='nextcloud'&&in_array($view,['users','groups','user','group','apps'],true)){
                $list=match(true){
                    in_array($view,['users','user'],true)=>'users',
                    in_array($view,['groups','group'],true)=>'groups',
                    default=>'apps',
                };
                $crumbs[]=['label'=>t('nc_tab_'.$list,module:'nextcloud'),'url'=>View::url($route,['view'=>$list])];
                if(in_array($view,['user','group'],true)){$crumbs[]=['label'=>t('shell_detail'),'url'=>null];$safe=[];}
                else $safe['view']=$list;
            }
            if($route==='ispconfig'&&isset(self::ENTITIES[$entity])){
                $crumbs[]=['label'=>t(self::ENTITIES[$entity]),'url'=>View::url($route,['view'=>'resources','entity'=>$entity])];
                $safe+=['view'=>'resources','entity'=>$entity];
            }
            if($route==='ovh'&&in_array($view,['vps','dedicated','domains','ips'],true)){
                $crumbs[]=['label'=>t(self::VIEWS[$view]),'url'=>View::url($route,['view'=>$view])];
                $safe=['route'=>$route,'view'=>$view];
                if($service!==''&&self::identifier($service)&&in_array($view,['vps','dedicated'],true)){
                    $crumbs[]=['label'=>t('shell_resource_id',['id'=>$service]),'url'=>View::url($route,['view'=>$view,'service'=>$service])];
                    $safe['service']=$service;
                }
                if($zone!==''&&self::identifier($zone)&&$view==='domains'){
                    $crumbs[]=['label'=>$zone,'url'=>View::url($route,['view'=>'domains','zone'=>$zone])];
                    $safe['zone']=$zone;
                }
            }
            if($route==='opensearch'&&in_array($view,['analytics','design','api'],true)){
                $crumbs[]=['label'=>t(self::VIEWS[$view]),'url'=>View::url($route,['view'=>$view])];
                $safe=['route'=>$route,'view'=>$view];
            }
            if($view==='detail'){
                $id=self::value($query,'id');$node=self::value($query,'node');$kind=self::value($query,'kind');$environment=self::value($query,'environment');
                $valid=in_array($route,['proxmox','ispconfig','portainer','docker'],true)&&self::identifier($id);
                if($route==='proxmox')$valid=$valid&&ctype_digit($id)&&self::identifier($node)&&in_array($kind,['qemu','lxc'],true);
                if($route==='portainer')$valid=$valid&&ctype_digit($environment);
                if($route==='ispconfig')$valid=$valid&&isset(self::ENTITIES[$entity])&&ctype_digit($id);
                if($route==='docker')$valid=$valid&&preg_match('/^[A-Za-z0-9]{6,128}$/D',$id);
                if($valid){
                    $args=['view'=>'detail','id'=>$id];
                    if($route==='proxmox')$args+=['node'=>$node,'kind'=>$kind];
                    if($route==='ispconfig')$args['entity']=$entity;
                    if($route==='portainer'&&ctype_digit($environment))$args['environment']=$environment;
                    $label=t($route==='proxmox'?($kind==='qemu'?'shell_vm_id':'shell_lxc_id'):'shell_resource_id',['id'=>$id]);
                    $crumbs[]=['label'=>$label,'url'=>View::url($route,$args)];$safe=['route'=>$route]+$args;
                }else $safe=[];
            }elseif($view==='node'){
                $node=self::value($query,'node');
                if($route==='proxmox'&&self::identifier($node)){
                    $crumbs[]=['label'=>t('shell_node_name',['node'=>$node]),'url'=>View::url($route,['view'=>'node','node'=>$node])];
                    $safe=['route'=>$route,'view'=>'node','node'=>$node];
                }else $safe=[];
            }elseif($view!==''&&$view!=='overview'&&isset(self::VIEWS[$view])&&!($route==='ispconfig'&&$view==='resources'&&isset(self::ENTITIES[$entity]))&&!($route==='ovh'&&in_array($view,['vps','dedicated','domains','ips'],true))&&!($route==='opensearch'&&in_array($view,['analytics','design','api'],true))&&!($route==='nextcloud'&&in_array($view,['users','groups','apps'],true))){
                $label=$view==='manage'?match(self::value($query,'operation')){'add'=>'shell_create','delete'=>'delete',default=>'shell_edit'}:self::VIEWS[$view];
                $crumbs[]=['label'=>t($label),'url'=>null];$safe['view']=$view;
            }
            if(isset(self::TABS[$tab])){
                $crumbs[]=['label'=>t(self::TABS[$tab]),'url'=>null];if($safe)$safe['tab']=$tab;
            }
            $allowedViews=['','overview','resources','detail','node','templates','community','analytics','logs','configuration','settings','vps','dedicated','domains','ips','users','groups','apps','design','api'];
            if(!in_array($view,$allowedViews,true)&&!($route==='nextcloud'&&in_array($view,['users','groups','apps'],true)))$safe=[];
            if($view==='resources'&&$route==='ispconfig'&&!isset(self::ENTITIES[$entity]))$safe=[];
            if(self::value($query,'operation')!==''||self::value($query,'action')!=='')$safe=[];
            $extraKeys=['route','view','tab','entity','service','zone','node','kind','id','environment','instance'];
            if($safe&&!array_diff(array_keys($query),array_merge(array_keys($safe),$extraKeys)))$recent=View::url($route,array_diff_key($safe,['route'=>true]));
            if(count($crumbs)>2)$title=$providerTitle.' · '.implode(' · ',array_column(array_slice($crumbs,2),'label'));
        }elseif(isset(self::GLOBALS[$route])){
            $allowed=match($route){
                'fleet'=>$auth->allows('view'),
                'connections','setup','config','providersetup'=>$auth->allows('configure'),
                'users'=>$auth->allows('users'),
                'raw'=>$auth->allows('raw'),
                'audit'=>$auth->role()==='admin',
                'state-backup'=>$auth->role()==='admin',
                ''=>$auth->allows('view'),
                default=>$auth->role()!==null,
            };
            if($route==='providersetup')$title=t('module_title',module:'providersetup');
            if($route==='audit')$title=t('audit_title');
            if($route==='state-backup')$title=t('state_backup_title');
            if($route!=='')$crumbs[]=['label'=>$title,'url'=>View::url($route)];
            if(isset(self::VIEWS[$view])){$title.=' · '.t(self::VIEWS[$view]);$crumbs[]=['label'=>t(self::VIEWS[$view]),'url'=>null];}
            if($allowed&&in_array($route,['','fleet','profile','settings','connections','users','raw','providersetup','audit','state-backup'],true)&&$view===''&&!array_diff(array_keys($query),['route','provider','path','mode','target','step','done','type','tag','instance']))$recent=$route===''?'?':View::url($route);
        }else{
            $label=t('provider_'.$route);$title=$label!==('provider_'.$route)?$label:t('workspace');$recent=null;
        }
        if($auth->role()===null)return ['title'=>t('app_name'),'breadcrumbs'=>[],'recent'=>null];
        return ['title'=>$title,'breadcrumbs'=>$crumbs,'recent'=>$recent];
    }

    public static function recentItems(array $urls, array $providers, Auth $auth): array
    {
        $items=[];$seen=[];
        foreach(array_slice($urls,0,8) as $url){
            if(!is_string($url)||strlen($url)>1024||!str_starts_with($url,'?')||str_contains($url,'#'))continue;
            parse_str(substr($url,1),$query);$route=self::value($query,'route');
            $context=self::context($route,$query,$providers,$auth);$canonical=$context['recent'];
            if($canonical===null||isset($seen[$canonical]))continue;$seen[$canonical]=true;
            $items[]=['title'=>$context['title'],'group'=>t('shell_recently_visited'),'url'=>$canonical,'recent'=>true];
        }
        return $items;
    }
}
