<?php
declare(strict_types=1);
namespace Smf\WebUi\Core;
use RuntimeException;

final class ProxmoxForms
{
    public static function field(string $key,string $type='text',string $default='',bool $required=false,array $extra=[]): array
    {
        return ['label'=>'pve_'.$key,'type'=>$type,'default'=>$default,'required'=>$required]+$extra;
    }
    public static function bridges(array $metadata): array
    {
        $options=[];
        foreach($metadata['network']??[] as $row)if(in_array($row['type']??'',['bridge','OVSBridge','vnet'],true))$options[$row['iface']]=$row['iface'].(empty($row['cidr'])?'':' · '.$row['cidr']).(!empty($row['bridge_vlan_aware'])?' · VLAN':'');
        foreach($metadata['vnets']??[] as $row)if(isset($row['vnet']))$options[$row['vnet']]=$row['vnet'].' · SDN';
        return $options;
    }
    public static function cpuTypes(array $metadata): array
    {
        $result=[''=>t('pve_provider_default')];foreach($metadata['cpu_types']??[] as $row)if(isset($row['name']))$result[$row['name']]=$row['name'];return $result;
    }
    public static function creation(string $kind,array $metadata): array
    {
        $fields=[
            'vlan'=>self::field('vlan','number','',false,['min'=>1,'max'=>4094]),
            'ip4'=>self::field('ip4','text','dhcp',false,['help'=>'pve_ip_help']),
            'gateway4'=>self::field('gateway4'),
            'ip6'=>self::field('ip6','text','',false,['help'=>'pve_ipv6_help']),
            'gateway6'=>self::field('gateway6'),
            'firewall'=>self::field('firewall','checkbox','0'),
            'onboot'=>self::field('onboot','checkbox','0'),
            'description'=>self::field('description','textarea'),
        ];
        if($kind==='vm')$fields+=[
            'cpu_type'=>self::field('cpu_type','select','',false,['options'=>self::cpuTypes($metadata)]),
            'sockets'=>self::field('sockets','number','1',true,['min'=>1,'max'=>16]),
            'net_model'=>self::field('net_model','select','virtio',true,['options'=>array_combine(['virtio','e1000','e1000e','rtl8139','vmxnet3'],['VirtIO','Intel E1000','Intel E1000E','Realtek RTL8139','VMXNET3'])]),
            'boot_order'=>self::field('boot_order','select','disk',true,['options'=>['disk'=>t('pve_boot_disk'),'cdrom'=>t('pve_boot_cdrom'),'network'=>t('pve_boot_network')]]),
            'cloud_init'=>self::field('cloud_init','checkbox','0'),
            'ci_user'=>self::field('ci_user'),
            'ci_password'=>self::field('ci_password','password'),
            'ssh_public_key'=>self::field('ssh_public_key','textarea','',false),
        ];
        else $fields+=['unprivileged'=>self::field('unprivileged','checkbox','1')];
        return $fields;
    }
    public static function ip(string $value,bool $v6=false,bool $allowEmpty=true): string
    {
        if(($allowEmpty&&$value==='')||in_array($value,$v6?['dhcp','auto','manual']:['dhcp','manual'],true))return $value;
        if(!str_contains($value,'/'))throw new RuntimeException('pve_invalid_ip');
        [$ip,$mask]=explode('/',$value,2);
        if(!filter_var($ip,FILTER_VALIDATE_IP,$v6?FILTER_FLAG_IPV6:FILTER_FLAG_IPV4)||!ctype_digit($mask)||(int)$mask>($v6?128:32))throw new RuntimeException('pve_invalid_ip');return $value;
    }
    public static function gateway(string $value,bool $v6=false): string
    {
        if($value!==''&&!filter_var($value,FILTER_VALIDATE_IP,$v6?FILTER_FLAG_IPV6:FILTER_FLAG_IPV4))throw new RuntimeException('pve_invalid_ip');return $value;
    }
    public static function key(string $key): void
    {
        if($key!==''&&!preg_match('~^(ssh-ed25519|ssh-rsa|ecdsa-sha2-nistp(?:256|384|521)) [a-zA-Z0-9+/=]+(?: [^\r\n]*)?$~D',$key))throw new RuntimeException('resource_validation');
    }
    public static function creationPayload(string $kind,array $values,array $payload): array
    {
        $values+=array_map(static fn($field)=>$field['default']??'',self::creation($kind,[]));
        $ip4=self::ip($values['ip4']);$ip6=self::ip($values['ip6'],true);$gw4=self::gateway($values['gateway4']);$gw6=self::gateway($values['gateway6'],true);
        if(($gw4!==''&&in_array($ip4,['','dhcp','manual'],true))||($gw6!==''&&in_array($ip6,['','dhcp','auto','manual'],true)))throw new RuntimeException('pve_invalid_ip');
        if($values['description']!=='')$payload['description']=$values['description'];
        if($values['onboot']==='1')$payload['onboot']=1;
        $network=$payload['net0'];
        if($kind==='vm'){
            $network=preg_replace('/^virtio,/',$values['net_model'].',',$network);
            if($values['cpu_type']!=='')$payload['cpu']=$values['cpu_type'];
            $payload['sockets']=(int)$values['sockets'];
            if($values['boot_order']==='cdrom'&&($values['iso']??'')==='')throw new RuntimeException('resource_validation');
            $payload['boot']='order='.match($values['boot_order']){'network'=>'net0;scsi0','cdrom'=>'ide2;scsi0;net0',default=>'scsi0'.(($values['iso']??'')!==''?';ide2':'').';net0'};
            if($values['cloud_init']==='1'){
                $payload['ide0']=$values['storage'].':cloudinit';
                if($values['ci_user']!==''){
                    if(!preg_match('/^[a-z_][a-z0-9_-]{0,31}$/D',$values['ci_user']))throw new RuntimeException('resource_validation');$payload['ciuser']=$values['ci_user'];
                }
                if($values['ci_password']!=='')$payload['cipassword']=$values['ci_password'];
                self::key($values['ssh_public_key']);if($values['ssh_public_key']!=='')$payload['sshkeys']=rawurlencode($values['ssh_public_key']);
                $payload['ipconfig0']='ip='.($ip4?:'dhcp').($gw4!==''?',gw='.$gw4:'').($ip6!==''?',ip6='.$ip6:'').($gw6!==''?',gw6='.$gw6:'');
            }elseif($values['ci_user']!==''||$values['ci_password']!==''||$values['ssh_public_key']!=='')throw new RuntimeException('pve_cloud_init_required');
        }else{
            $network=preg_replace('/,ip=dhcp$/',',ip='.($ip4?:'dhcp'),$network).($gw4!==''?',gw='.$gw4:'').($ip6!==''?',ip6='.$ip6:'').($gw6!==''?',gw6='.$gw6:'');
            $payload['unprivileged']=$values['unprivileged']==='1'?1:0;
        }
        if($values['vlan']!=='')$network.=',tag='.$values['vlan'];
        if($values['firewall']==='1')$network.=',firewall=1';$payload['net0']=$network;
        return $payload;
    }
}
