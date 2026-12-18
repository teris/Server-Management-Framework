<?php
declare(strict_types=1);
namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Providers\Provider;
use Smf\Sdk\Registry\ProviderRegistry;

final class ProxmoxManagement
{
    public const APPLY_HOTPLUG = 'hotplug';
    public const APPLY_REBOOT = 'reboot_ok';
    public const APPLY_SHUTDOWN = 'shutdown_required';
    public const APPLY_COLD = 'cold_only';

    /** @return list<string> */
    public static function applyRanks(): array
    {
        return [self::APPLY_HOTPLUG, self::APPLY_REBOOT, self::APPLY_SHUTDOWN, self::APPLY_COLD];
    }

    /**
     * Conservative Proxmox apply class for a config/pending key.
     * Uncertain guest keys default to shutdown_required (reboot alone may be insufficient).
     */
    public static function applyClass(string $key, string $guestType = 'qemu', array $config = []): string
    {
        $key = strtolower($key);
        $formAlias = match ($key) {
            'cpu_type' => 'cpu',
            'ci_user' => 'ciuser',
            'ci_password' => 'cipassword',
            'ssh_public_key' => 'sshkeys',
            'net_model', 'net_name', 'bridge', 'vlan', 'mac', 'firewall', 'ip4', 'gateway4', 'ip6', 'gateway6', 'interface' => 'net0',
            'disk', 'grow_gib' => 'resize',
            default => $key,
        };
        if (in_array($formAlias, ['name', 'hostname', 'description', 'onboot', 'protection', 'tags', 'notes'], true)) {
            return self::APPLY_HOTPLUG;
        }
        if ($formAlias === 'balloon') {
            return self::APPLY_HOTPLUG;
        }
        if ($formAlias === 'swap' || ($guestType === 'lxc' && in_array($formAlias, ['cores', 'memory'], true))) {
            return self::APPLY_HOTPLUG;
        }
        if ($formAlias === 'resize' || preg_match('/^(?:scsi|virtio|sata|ide|rootfs|mp)\d*$/', $formAlias)) {
            return self::APPLY_HOTPLUG;
        }
        if (in_array($formAlias, ['boot', 'ciuser', 'cipassword', 'sshkeys', 'ipconfig0', 'ipconfig1', 'nameserver', 'searchdomain'], true)
            || preg_match('/^ipconfig\d+$/', $formAlias)) {
            return self::APPLY_REBOOT;
        }
        if (preg_match('/^net\d+$/', $formAlias)) {
            return self::APPLY_REBOOT;
        }
        if (in_array($formAlias, ['cpu', 'machine', 'bios', 'ostype', 'scsihw', 'vga', 'serial0', 'efidisk0', 'tpmstate0'], true)
            || ($guestType === 'qemu' && $formAlias === 'sockets')) {
            return self::APPLY_COLD;
        }
        if ($guestType === 'qemu' && in_array($formAlias, ['cores', 'memory', 'numa', 'affinity'], true)) {
            $hotplug = strtolower((string) ($config['hotplug'] ?? ''));
            if ($formAlias === 'cores' && (str_contains($hotplug, 'cpu') || $hotplug === '1')) {
                return self::APPLY_REBOOT;
            }
            if ($formAlias === 'memory' && (str_contains($hotplug, 'memory') || $hotplug === '1')) {
                return self::APPLY_REBOOT;
            }
            return self::APPLY_SHUTDOWN;
        }
        return self::APPLY_SHUTDOWN;
    }

    public static function applyWorst(array $classes): string
    {
        $rank = array_flip(self::applyRanks());
        $worst = self::APPLY_HOTPLUG;
        foreach ($classes as $class) {
            if (!isset($rank[$class])) {
                $class = self::APPLY_SHUTDOWN;
            }
            if ($rank[$class] >= $rank[$worst]) {
                $worst = $class;
            }
        }
        return $worst;
    }

    /** @param array<string,array> $fields */
    public static function applyChanges(array $fields, array $values): array
    {
        $classes = [];
        foreach ($fields as $key => $field) {
            if (!isset($field['apply'])) {
                continue;
            }
            $current = (string) ($values[$key] ?? '');
            $default = (string) ($field['default'] ?? '');
            if ($current === $default) {
                continue;
            }
            if (($field['type'] ?? '') === 'password' || !empty($field['secret'])) {
                if ($current === '') {
                    continue;
                }
            }
            $classes[$key] = (string) $field['apply'];
        }
        return $classes;
    }

    public static function applyNotice(string $class): string
    {
        return match ($class) {
            self::APPLY_HOTPLUG => 'pve_apply_notice_hotplug',
            self::APPLY_REBOOT => 'pve_apply_notice_reboot',
            self::APPLY_COLD => 'pve_apply_notice_cold',
            default => 'pve_apply_notice_shutdown',
        };
    }

    public static function read(Provider $provider,string $path,array $query=[],bool $refresh=false): array
    {
        return ReadCache::remember('pve:management:v1:'.$path.':'.json_encode($query),static fn()=>self::safe(Inventory::data($provider->request('GET',$path,query:$query),true)),$refresh);
    }
    public static function safe(array $data): array
    {
        if(isset($data['key'])&&is_string($data['key'])&&self::sensitive($data['key'])){
            foreach(['value','pending','old','new'] as $name)if(isset($data[$name]))$data[$name]='[redacted]';
        }
        foreach($data as $key=>&$value){
            if(is_string($key)&&self::sensitive($key)){$value='[redacted]';continue;}
            if(is_array($value))$value=self::safe($value);
        }unset($value);return $data;
    }
    private static function sensitive(string $key): bool
    {
        return (bool)preg_match('/password|passwd|secret|token|ssh[-_]?keys|ssh-public|private[-_]?key|^args$|^cicustom$/i',$key);
    }
    private static function write(Provider $provider,string $method,string $path,?array $payload=null): void
    {
        $result=$provider->request($method,$path,$payload)->jsonSerialize();if(!$result['success'])throw new RuntimeException('pve_write_failed');
    }
    public static function path(array $guest): string{return '/nodes/'.rawurlencode($guest['node']).'/'.$guest['type'].'/'.rawurlencode($guest['id']);}
    public static function args(array $guest,array $extra=[]): array{return $extra+['view'=>'detail','node'=>$guest['node'],'kind'=>$guest['type'],'id'=>$guest['id']];}
    public static function show(array $route,Auth $auth,array $catalog,bool $submitted,array $providers,ProviderRegistry $registry,Inventory $inventory,DatabaseManager $database): void
    {
        $view=$_GET['view']??'';
        if($view==='guest-api')ProxmoxGuestOverview::dispatch($auth,$registry,$inventory);
        if($view==='bulk'){ProxmoxBulk::show($registry,$inventory,$auth,$database);return;}
        if($view==='task-api'){
            header('Content-Type: application/json; charset=UTF-8');
            try{
                if($submitted||($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(405);throw new RuntimeException('method_unavailable');}
                $args=[];foreach(['node','kind','id','upid'] as $key){if(!is_string($_GET[$key]??null))throw new RuntimeException('resource_target_invalid');$args[$key]=$_GET[$key];}
                $guest=ResourceActions::find('proxmox',$args,$inventory);
                $start=filter_var($_GET['start']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>1000000]]);if($start===false)throw new RuntimeException('pve_task_invalid');
                $data=ProxmoxTasks::poll($registry->get('proxmox'),$guest['node'],$args['upid'],$guest['id'],$start);
                echo json_encode(['success'=>true,'data'=>$data],JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
            }catch(\Throwable $error){if(http_response_code()<400)http_response_code(400);echo json_encode(['success'=>false,'error'=>t($error->getMessage(),module:'proxmox')],JSON_INVALID_UTF8_SUBSTITUTE);}
            exit;
        }
        if(in_array($view,['community','community-api'],true)){CommunityScripts::show($route,$auth,$catalog,$submitted,$providers,$registry,$inventory,$database);return;}
        if(!in_array($view,['detail','manage','node'],true)){WorkspaceController::show($route,$auth,$catalog,$submitted,$providers,$registry,$inventory,$database);return;}
        $provider=$registry->get('proxmox')??throw new RuntimeException('provider_not_found');
        $node=is_string($_GET['node']??null)?$_GET['node']:'';
        $snapshot=$inventory->snapshot('proxmox');
        if(!in_array($node,array_column($snapshot['nodes']??[],'node'),true))throw new RuntimeException('resource_target_invalid');
        $metadata=$inventory->metadata('proxmox',$node);
        if($view==='node'){self::node($provider,$node,$metadata,$auth,$database,$inventory);return;}
        $parameters=['node'=>$node,'kind'=>is_string($_GET['kind']??null)?$_GET['kind']:'','id'=>is_string($_GET['id']??null)?$_GET['id']:''];
        $guest=ResourceActions::find('proxmox',$parameters,$inventory,$submitted);$path=self::path($guest);
        if($view==='manage'){self::manage($provider,$guest,$metadata,$auth,$database,$inventory);return;}
        if($submitted){http_response_code(405);throw new RuntimeException('method_unavailable');}
        $tab=$_GET['tab']??'overview';if(!is_string($tab)||!in_array($tab,['overview','resources','network','snapshots','backups','logs','console'],true))throw new RuntimeException('resource_target_invalid');
        $warnings=[];$config=[];$status=[];$extra=[];$warning=null;
        foreach(['config'=>'config','status'=>'status/current'] as $name=>$endpoint){
            try{
                $data=self::read($provider,$path.'/'.$endpoint);
                if(!$data||array_is_list($data))throw new RuntimeException('pve_detail_invalid');
                if($name==='config')$config=$data;else $status=$data;
            }catch(\Throwable){$warnings[]='pve_detail_'.$name.'_unavailable';}
        }
        $details=ProxmoxGuestDetails::model($guest,$config,$status);
        try{
            if($tab==='resources')$extra=self::read($provider,$path.'/pending');
            elseif($tab==='snapshots')$extra=self::read($provider,$path.'/snapshot');
            elseif($tab==='backups'){$backups=self::backupRows($provider,$node,$metadata,(string)$guest['id']);$extra=$backups['rows'];if($backups['failed'])$warning='pve_backup_storage_unavailable';}
            elseif($tab==='logs')$extra=self::read($provider,'/nodes/'.rawurlencode($node).'/tasks',['vmid'=>$guest['id'],'limit'=>50]);
        }catch(\Throwable){$warning='pve_optional_unavailable';}
        $console=self::consoleUrl($guest);
        require dirname(__DIR__).'/Modules/proxmox/management-detail.php';
    }
    /** Typed listBackups() per backup-capable storage; one unreadable storage does not hide the others. */
    public static function backupRows(Provider $provider,string $node,array $metadata,string $vmid): array
    {
        $rows=[];$failed=[];
        foreach($metadata['storage']??[] as $storage){
            $name=(string)($storage['storage']??'');
            if($name===''||!in_array('backup',explode(',',(string)($storage['content']??'')),true))continue;
            try{
                $items=ReadCache::remember('pve:management:v1:backups:'.$node.':'.$name.':'.$vmid,static fn()=>self::safe(Inventory::data($provider->listBackups($node,$name,['vmid'=>$vmid]),true)),false);
                foreach($items as $backup)if(is_array($backup))$rows[]=$backup+['storage'=>$name];
            }catch(\Throwable){$failed[]=$name;}
        }
        return ['rows'=>$rows,'failed'=>$failed];
    }
    public static function consoleUrl(array $guest): string
    {
        $project=dirname(__DIR__,3);$config=\Smf\Sdk\Config\ConfigLoader::read(getenv('SMF_PROVIDERS_CONFIG')?:$project.'/config/providers.json');
        $url=$config['providers']['proxmox']['endpoint']??'';$parts=parse_url($url);
        if(!isset($parts['scheme'],$parts['host'])||!in_array($parts['scheme'],['http','https'],true)||isset($parts['user']))return '';
        $base=preg_replace('~/api2/(?:json|extjs)/?$~','',$url);
        return rtrim($base,'/').'/?'.http_build_query(['console'=>$guest['type']==='qemu'?'kvm':'lxc','novnc'=>1,'node'=>$guest['node'],'vmid'=>$guest['id'],'resize'=>'off']);
    }
    public static function parseNetwork(string $value): array
    {
        $parts=explode(',',$value);$result=[];
        foreach($parts as $index=>$part){if(str_contains($part,'=')){[$key,$entry]=explode('=',$part,2);$result[$key]=$entry;}elseif($index===0)$result['model']=$part;}
        return $result;
    }
    private static function manage(Provider $provider,array $guest,array $metadata,Auth $auth,DatabaseManager $database,Inventory $inventory): void
    {
        $operation=$_GET['operation']??'';
        if(!is_string($operation)||!in_array($operation,['config','network','resize','snapshot_add','snapshot_rollback','snapshot_delete','template','clone','stop','backup','task_log'],true))throw new RuntimeException('action_forbidden');
        $path=self::path($guest);$args=self::args($guest,['view'=>'manage','operation'=>$operation]);
        foreach(['interface','snapshot'] as $name)if(isset($_GET[$name])){if(!is_string($_GET[$name])||!preg_match('/^[A-Za-z0-9_.-]{1,63}$/D',$_GET[$name]))throw new RuntimeException('resource_target_invalid');$args[$name]=$_GET[$name];}
        if($operation==='task_log'){
            $upid=$_GET['upid']??'';if(!is_string($upid))throw new RuntimeException('resource_target_invalid');
            $task=ProxmoxTasks::poll($provider,$guest['node'],$upid,$guest['id'],0);
            require dirname(__DIR__).'/Modules/proxmox/task-log.php';return;
        }
        $load=static function()use($provider,$path,$guest,$operation,$args):array{
            $config=self::read($provider,$path.'/config');
            if(in_array($operation,['template','stop','clone'],true))$config['_status']=self::read($provider,$path.'/status/current')['status']??'unknown';
            if(in_array($operation,['snapshot_rollback','snapshot_delete'],true)){
                $snapshots=self::read($provider,$path.'/snapshot');if(!in_array($args['snapshot']??'',array_column($snapshots,'name'),true))throw new RuntimeException('resource_target_invalid');
            }
            if($operation==='template'&&(($config['_status']??'')!=='stopped'||!empty($config['template'])))throw new RuntimeException('pve_template_stopped');
            return $config;
        };
        $fields=static fn(array $config):array=>self::fields($operation,$guest,$config,$metadata,$inventory,$args);
        $validate=static function(array $values,array $config)use($operation,$guest,$args,$inventory,$provider,$path):void{
            if($operation==='snapshot_add'){
                if($values['snapname']==='current'||in_array($values['snapname'],array_column(self::read($provider,$path.'/snapshot'),'name'),true))throw new RuntimeException('pve_snapshot_exists');
            }
            if($operation==='clone'){
                $snapshot=$inventory->snapshot('proxmox',true);
                if(in_array((string)$values['newid'],array_column($snapshot['guests']??[],'id'),true))throw new RuntimeException('pve_id_in_use');
                if($values['storage']!==''){
                    $target=$inventory->metadata('proxmox',$values['target']);$valid=[];
                    foreach($target['storage']??[] as $row)if(($row['active']??1)&&in_array($guest['type']==='qemu'?'images':'rootdir',explode(',',$row['content']??''),true))$valid[]=$row['storage'];
                    if(!in_array($values['storage'],$valid,true))throw new RuntimeException('pve_target_storage');
                }
            }
            self::recipe($operation,$guest,$config,$values,$args);
        };
        $execute=static function(array $values,array $config)use($provider,$operation,$guest,$args,$fields):void{
            $recipe=self::recipe($operation,$guest,$config,$values,$args);self::write($provider,$recipe['method'],$recipe['path'],$recipe['payload']);
            if(in_array($operation,['config','network','resize'],true)){
                $classes=self::applyChanges($fields($config),$values);
                if($classes){
                    $_SESSION['notice']=self::applyNotice(self::applyWorst(array_values($classes)));
                }
            }
        };
        $returnTab=match($operation){'config','resize'=>'resources','network'=>'network','snapshot_add','snapshot_rollback','snapshot_delete'=>'snapshots','backup'=>'backups',default=>'overview'};
        ManagementForm::show('proxmox','pve_'.$operation,$args,$auth,$database,$load,$fields,$validate,$execute,View::url('proxmox',self::args($guest,['tab'=>$returnTab])),'pve_action_'.$operation,module:'proxmox',impact:in_array($operation,['template','snapshot_rollback','snapshot_delete','stop'],true)?'pve_impact_destructive':'pve_impact');
    }
    public static function fields(string $operation,array $guest,array $config,array $metadata,Inventory $inventory,array $args=[]): array
    {
        $f=ProxmoxForms::field(...);$number=static fn(string $key,string $value,int $min=0,int $max=1048576)=>ProxmoxForms::field($key,'number',$value,true,['min'=>$min,'max'=>$max]);
        if($operation==='config'){
            $apply=static fn(string $key,array $field):array=>$field+['apply'=>self::applyClass($key,$guest['type'],$config),'apply_help'=>'pve_apply_help_'.self::applyClass($key,$guest['type'],$config)];
            $fields=[
                'name'=>$apply('name',$f('name','text',(string)($config[$guest['type']==='qemu'?'name':'hostname']??$guest['name']),true)),
                'cores'=>$apply('cores',$number('cores',(string)($config['cores']??1),1,128)),
                'memory'=>$apply('memory',$number('memory',(string)($config['memory']??512),128)),
                'onboot'=>$apply('onboot',$f('onboot','checkbox',(string)($config['onboot']??0))),
                'description'=>$apply('description',$f('description','textarea',(string)($config['description']??''))),
            ];
            if($guest['type']==='qemu'){
                $currentCpu=explode(',',$config['cpu']??'')[0];$options=ProxmoxForms::cpuTypes($metadata);if($currentCpu!=='')$options[$currentCpu]=$currentCpu;
                $fields+=[
                    'sockets'=>$apply('sockets',$number('sockets',(string)($config['sockets']??1),1,16)),
                    'cpu_type'=>$apply('cpu_type',$f('cpu_type','select',$currentCpu,false,['options'=>$options])),
                    'balloon'=>$apply('balloon',$number('balloon',(string)($config['balloon']??0))),
                    'boot'=>$apply('boot',$f('boot','text',(string)($config['boot']??''))),
                    'ci_user'=>$apply('ci_user',$f('ci_user','text',(string)($config['ciuser']??''))),
                    'ci_password'=>$apply('ci_password',$f('ci_password','password')),
                    'ssh_public_key'=>$apply('ssh_public_key',$f('ssh_public_key','textarea')),
                ];
            }else{
                $fields['swap']=$apply('swap',$number('swap',(string)($config['swap']??512)));
            }
            return $fields;
        }
        if($operation==='network'){
            $interface=$args['interface']??'';$old=$interface!==''?self::parseNetwork($config[$interface]??''):[];$options=[];
            for($i=0;$i<32;$i++)if(!isset($config['net'.$i])||'net'.$i===$interface)$options['net'.$i]='net'.$i;
            if($interface!==''&&!preg_match('/^net(?:[0-9]|[12][0-9]|3[01])$/D',$interface))throw new RuntimeException('resource_target_invalid');
            $apply=static fn(string $key,array $field):array=>$field+['apply'=>self::applyClass($key,$guest['type'],$config),'apply_help'=>'pve_apply_help_'.self::applyClass($key,$guest['type'],$config)];
            $bridges=ProxmoxForms::bridges($metadata);$fields=[
                'interface'=>$apply('interface',$f('interface','select',$interface?:array_key_first($options),true,['options'=>$options])),
                'bridge'=>$apply('bridge',$f('bridge','select',$old['bridge']??array_key_first($bridges)??'',true,['options'=>$bridges])),
                'vlan'=>$apply('vlan',$f('vlan','number',$old['tag']??'',false,['min'=>1,'max'=>4094])),
                'firewall'=>$apply('firewall',$f('firewall','checkbox',$old['firewall']??'0')),
                'mac'=>$apply('mac',$f('mac','text',$guest['type']==='qemu'?($old['virtio']??$old['e1000']??$old['e1000e']??$old['vmxnet3']??$old['rtl8139']??''):($old['hwaddr']??''))),
            ];
            if($guest['type']==='qemu'){
                $model='virtio';foreach(['virtio','e1000','e1000e','vmxnet3','rtl8139'] as $candidate)if(isset($old[$candidate]))$model=$candidate;
                $fields['net_model']=$apply('net_model',$f('net_model','select',$model,true,['options'=>array_combine(['virtio','e1000','e1000e','vmxnet3','rtl8139'],['VirtIO','E1000','E1000E','VMXNET3','RTL8139'])]));
            }else $fields+=[
                'net_name'=>$apply('net_name',$f('net_name','text',$old['name']??'eth'.substr($interface?:'net0',3),true)),
                'ip4'=>$apply('ip4',$f('ip4','text',$old['ip']??'dhcp')),
                'gateway4'=>$apply('gateway4',$f('gateway4','text',$old['gw']??'')),
                'ip6'=>$apply('ip6',$f('ip6','text',$old['ip6']??'')),
                'gateway6'=>$apply('gateway6',$f('gateway6','text',$old['gw6']??'')),
            ];
            return $fields;
        }
        if($operation==='resize'){
            $disks=[];foreach($config as $key=>$value)if(preg_match('/^(?:scsi|virtio|sata|ide|rootfs|mp)[0-9]*$/D',$key)&&is_string($value)&&!str_contains($value,'media=cdrom')&&!str_contains($value,'cloudinit')&&!str_starts_with($value,'none'))$disks[$key]=$key.' · '.$value;
            $apply=static fn(string $key,array $field):array=>$field+['apply'=>self::applyClass($key,$guest['type'],$config),'apply_help'=>'pve_apply_help_'.self::applyClass($key,$guest['type'],$config)];
            return ['disk'=>$apply('disk',$f('disk','select',array_key_first($disks)??'',true,['options'=>$disks])),'grow_gib'=>$apply('grow_gib',$number('grow_gib','10',1,65536))];
        }
        if($operation==='snapshot_add')return ['snapname'=>$f('snapname','text','',true,['pattern'=>'/^[A-Za-z][A-Za-z0-9_-]{0,39}$/D']),'description'=>$f('description','textarea')]+($guest['type']==='qemu'?['vmstate'=>$f('vmstate','checkbox','0')]:[]);
        if($operation==='clone'){
            $nodes=[];foreach($inventory->snapshot('proxmox')['nodes'] as $node)$nodes[$node['node']]=$node['node'];
            $storage=[''=>t('pve_provider_default')];foreach(array_keys($nodes) as $node)foreach($inventory->metadata('proxmox',$node)['storage']??[] as $row)if(($row['active']??1)&&in_array($guest['type']==='qemu'?'images':'rootdir',explode(',',$row['content']??''),true))$storage[$row['storage']]=$row['storage'];
            return ['newid'=>$number('newid',(string)($metadata['next_id']??100),100,999999999),'name'=>$f('name','text','',true),'target'=>$f('target','select',$guest['node'],true,['options'=>$nodes]),'full'=>$f('full','select','1',true,['options'=>['1'=>t('pve_full_clone')]+(!empty($config['template'])?['0'=>t('pve_linked_clone')]:[])]),'storage'=>$f('storage','select','',false,['options'=>$storage])];
        }
        if($operation==='backup'){
            $storage=[];foreach($metadata['storage']??[] as $row)if(in_array('backup',explode(',',$row['content']??''),true)&&($row['active']??1))$storage[$row['storage']]=$row['storage'];
            return ['storage'=>$f('storage','select',array_key_first($storage)??'',true,['options'=>$storage]),'backup_mode'=>$f('backup_mode','select','snapshot',true,['options'=>['snapshot'=>t('pve_mode_snapshot'),'suspend'=>t('pve_mode_suspend'),'stop'=>t('pve_mode_stop')]])];
        }
        return [];
    }
    public static function recipe(string $operation,array $guest,array $config,array $v,array $args=[]): array
    {
        $path=self::path($guest);$method='POST';$payload=[];
        if($operation==='config'){
            if(!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]{0,62}$/D',$v['name']))throw new RuntimeException('resource_validation');
            $method='PUT';$path.='/config';$payload=['cores'=>(int)$v['cores'],'memory'=>(int)$v['memory'],'onboot'=>(int)$v['onboot'],'description'=>$v['description'],($guest['type']==='qemu'?'name':'hostname')=>$v['name']];
            if(!empty($config['digest']))$payload['digest']=$config['digest'];
            if($guest['type']==='qemu'){
                $payload+=['sockets'=>(int)$v['sockets'],'balloon'=>(int)$v['balloon']];if((int)$v['balloon']>(int)$v['memory'])throw new RuntimeException('mg_invalid');
                if($v['cpu_type']!=='')$payload['cpu']=$v['cpu_type'].(str_contains($config['cpu']??'',',')?substr($config['cpu'],strpos($config['cpu'],',')):'');
                if($v['boot']!==''&&$v['boot']!==($config['boot']??'')){
                    if(!preg_match('/^order=(?:[a-z]+[0-9]+)(?:;[a-z]+[0-9]+)*$/D',$v['boot']))throw new RuntimeException('mg_invalid');
                    foreach(explode(';',substr($v['boot'],6)) as $device)if(!isset($config[$device]))throw new RuntimeException('mg_invalid');$payload['boot']=$v['boot'];
                }
                if($v['ci_user']!=='')$payload['ciuser']=$v['ci_user'];if($v['ci_password']!=='')$payload['cipassword']=$v['ci_password'];
                ProxmoxForms::key($v['ssh_public_key']);if($v['ssh_public_key']!=='')$payload['sshkeys']=rawurlencode($v['ssh_public_key']);
            }else $payload['swap']=(int)$v['swap'];
        }elseif($operation==='network'){
            $interface=$v['interface'];$old=self::parseNetwork($config[$interface]??'');$old=array_diff_key($old,array_flip(['model','virtio','e1000','e1000e','vmxnet3','rtl8139','hwaddr','name','bridge','tag','firewall','ip','gw','ip6','gw6']));
            if($v['mac']!==''&&!preg_match('/^(?:[0-9a-fA-F]{2}:){5}[0-9a-fA-F]{2}$/D',$v['mac']))throw new RuntimeException('mg_invalid');
            if($guest['type']==='qemu')$parts=[$v['net_model'].($v['mac']!==''?'='.$v['mac']:'')];
            else{
                if(!preg_match('/^[a-zA-Z][a-zA-Z0-9_.-]{0,14}$/D',$v['net_name']))throw new RuntimeException('mg_invalid');
                $parts=['name='.$v['net_name'],'ip='.(ProxmoxForms::ip($v['ip4'])?:'dhcp')];
                foreach(['gateway4'=>'gw','ip6'=>'ip6','gateway6'=>'gw6'] as $field=>$wire){$value=$field==='ip6'?ProxmoxForms::ip($v[$field],true):ProxmoxForms::gateway($v[$field],$field==='gateway6');if($value!=='')$parts[]=$wire.'='.$value;}
                if($v['mac']!=='')$parts[]='hwaddr='.$v['mac'];
            }
            $parts[]='bridge='.$v['bridge'];$parts[]='firewall='.$v['firewall'];if($v['vlan']!=='')$parts[]='tag='.$v['vlan'];foreach($old as $key=>$value)$parts[]=$key.'='.$value;
            $method='PUT';$path.='/config';$payload=[$interface=>implode(',',$parts)]+(isset($config['digest'])?['digest'=>$config['digest']]:[]);
        }elseif($operation==='resize'){$method='PUT';$path.='/resize';$payload=['disk'=>$v['disk'],'size'=>'+'.$v['grow_gib'].'G'];}
        elseif($operation==='snapshot_add'){$path.='/snapshot';$payload=['snapname'=>$v['snapname'],'description'=>$v['description']];if($guest['type']==='qemu')$payload['vmstate']=(int)$v['vmstate'];}
        elseif(in_array($operation,['snapshot_rollback','snapshot_delete'],true)){$path.='/snapshot/'.rawurlencode($args['snapshot']).($operation==='snapshot_rollback'?'/rollback':'');$method=$operation==='snapshot_delete'?'DELETE':'POST';}
        elseif($operation==='template'){$path.='/template';}
        elseif($operation==='stop'){$path.='/status/stop';}
        elseif($operation==='clone'){
            if(!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]{0,62}$/D',$v['name']))throw new RuntimeException('mg_invalid');
            if($v['full']==='0'&&empty($config['template']))throw new RuntimeException('mg_invalid');
            if($v['full']==='0'&&$v['storage']!=='')throw new RuntimeException('pve_linked_storage');
            if($guest['type']==='lxc'&&empty($config['template'])&&($config['_status']??'')!=='stopped')throw new RuntimeException('pve_clone_stopped');
            $path.='/clone';$payload=['newid'=>(int)$v['newid'],($guest['type']==='qemu'?'name':'hostname')=>$v['name'],'target'=>$v['target'],'full'=>(int)$v['full']];if($v['storage']!=='')$payload['storage']=$v['storage'];
        }elseif($operation==='backup'){$path='/nodes/'.rawurlencode($guest['node']).'/vzdump';$payload=['vmid'=>$guest['id'],'storage'=>$v['storage'],'mode'=>$v['backup_mode'],'compress'=>'zstd'];}
        else throw new RuntimeException('action_forbidden');
        return ['method'=>$method,'path'=>$path,'payload'=>$payload?:null];
    }
    private static function node(Provider $provider,string $node,array $metadata,Auth $auth,DatabaseManager $database,Inventory $inventory): void
    {
        $operation=$_GET['operation']??'';if(!is_string($operation))throw new RuntimeException('mg_invalid');
        if($operation===''){$networks=$metadata['network'];$storages=$metadata['storage'];require dirname(__DIR__).'/Modules/proxmox/node.php';return;}
        if(!$auth->allows('configure')){http_response_code(403);throw new RuntimeException('action_forbidden');}
        if(!in_array($operation,['network_add','network_edit','network_delete','network_apply','network_revert'],true))throw new RuntimeException('action_forbidden');
        $iface=$_GET['interface']??'';if(!is_string($iface)||($iface!==''&&!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:-]{0,29}$/D',$iface)))throw new RuntimeException('mg_invalid');
        $path='/nodes/'.rawurlencode($node).'/network';$args=['view'=>'node','node'=>$node,'operation'=>$operation,'interface'=>$iface];
        $load=static function()use($provider,$path,$iface,$operation):array{if(in_array($operation,['network_edit','network_delete'],true))return self::read($provider,$path.'/'.rawurlencode($iface));return ['network'=>self::read($provider,$path)];};
        $fields=static function(array $record)use($operation,$metadata):array{
            if(!in_array($operation,['network_add','network_edit'],true))return [];
            $f=ProxmoxForms::field(...);$interfaces=[''=>t('none')];foreach($metadata['network'] as $row)$interfaces[$row['iface']]=$row['iface'].' · '.$row['type'];
            $fields=['iface'=>$f('interface','text',(string)($record['iface']??''),true,['pattern'=>'/^[a-zA-Z][a-zA-Z0-9_.:-]{0,29}$/D']),'type'=>$f('interface_type','select',(string)($record['type']??'bridge'),true,['options'=>array_combine(['bridge','eth','bond','vlan','OVSBridge','OVSBond','OVSIntPort'],['Linux Bridge','Ethernet','Linux Bond','VLAN','OVS Bridge','OVS Bond','OVS Interface'])])];
            if($operation==='network_edit')$fields['type']['options']=[($record['type']??'eth')=>($record['type']??'eth')];
            foreach(['cidr','cidr6','gateway','gateway6','bridge_ports','bridge_vids','bond_slaves','bond_mode','comments','mtu','vlan-id','ovs_bridge','ovs_ports','ovs_bonds','ovs_options'] as $key)$fields[$key]=$f(str_replace('-','_',$key),'text',(string)($record[$key]??''));
            $fields['vlan-raw-device']=$f('vlan_raw_device','select',(string)($record['vlan-raw-device']??''),false,['options'=>$interfaces]);
            foreach(['autostart','bridge_vlan_aware'] as $key)$fields[$key]=$f($key,'checkbox',(string)($record[$key]??0));return $fields;
        };
        $validate=static function(array $v,array $record)use($operation,$iface):void{
            if($operation==='network_edit'&&$v['iface']!==$iface)throw new RuntimeException('mg_invalid');
            foreach(['cidr'=>false,'cidr6'=>true] as $key=>$v6)if(!empty($v[$key]))ProxmoxForms::ip($v[$key],$v6);
            foreach(['gateway'=>false,'gateway6'=>true] as $key=>$v6)if(!empty($v[$key]))ProxmoxForms::gateway($v[$key],$v6);
            if(!empty($v['mtu'])&&(!ctype_digit($v['mtu'])||(int)$v['mtu']<576||(int)$v['mtu']>65535))throw new RuntimeException('mg_invalid');
            if(!empty($v['vlan-id'])&&(!ctype_digit($v['vlan-id'])||(int)$v['vlan-id']<1||(int)$v['vlan-id']>4094))throw new RuntimeException('mg_invalid');
        };
        $execute=static function(array $v,array $record)use($operation,$provider,$path,$iface):void{
            $values=array_filter($v,static fn($value)=>$value!=='');
            if($operation==='network_add')self::write($provider,'POST',$path,$values);
            elseif($operation==='network_edit'){
                $changes=$values;unset($changes['iface'],$changes['type']);$delete=[];
                foreach($v as $key=>$value)if($value===''&&isset($record[$key])&&(string)$record[$key]!=='')$delete[]=$key;
                if($delete)$changes['delete']=implode(',',$delete);
                self::write($provider,'PUT',$path.'/'.rawurlencode($iface),$changes);
            }
            elseif($operation==='network_delete')self::write($provider,'DELETE',$path.'/'.rawurlencode($iface));
            elseif($operation==='network_apply')self::write($provider,'PUT',$path);
            else self::write($provider,'DELETE',$path);
        };
        ManagementForm::show('proxmox','pve_'.$operation,$args,$auth,$database,$load,$fields,$validate,$execute,View::url('proxmox',['view'=>'node','node'=>$node]),'pve_action_'.$operation,impact:'pve_network_impact');
    }
}
