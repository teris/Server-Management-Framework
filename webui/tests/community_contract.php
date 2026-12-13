<?php
declare(strict_types=1);
use Smf\WebUi\Core\{CommunityCatalog,CommunityScripts,LanguageManager};
require dirname(__DIR__).'/bootstrap.php';
function verify(bool $ok,string $why): void{if(!$ok)throw new RuntimeException($why);}
$data=['categories'=>[['id'=>'containers','name'=>'Containers','description'=>'Safe category']],'scripts'=>[['slug'=>'docker','name'=>'Docker','type'=>['type'=>'lxc'],'categories'=>['containers'],'platforms'=>['pve']]]];
$rsc='1:{"initData":'.json_encode($data,JSON_THROW_ON_ERROR).'}';
$html='<script>self.__next_f.push('.json_encode([1,substr($rsc,0,50)]).')</script><script>self.__next_f.push('.json_encode([1,substr($rsc,50)]).')</script>';
$parsed=CommunityCatalog::parse($html);verify($parsed['scripts'][0]['slug']==='docker','RSC split parsing');
$metadata=['next_id'=>103,'network'=>[['iface'=>'vmbr0','type'=>'bridge'],['iface'=>'vmbr1','type'=>'OVSBridge']],'storage'=>[['storage'=>'fast','active'=>1,'content'=>'rootdir,images'],['storage'=>'local','active'=>1,'content'=>'vztmpl,iso']]];
$detail=['install_methods'=>[['type'=>'default','resources'=>['cpu'=>2,'ram'=>2048,'hdd'=>8,'os'=>'Debian','version'=>'13']]],'app_vars'=>[['name'=>'var_feature','label'=>'Feature','type'=>'boolean','default'=>'no']]];
$source=['code'=>'#!/bin/bash' . "\n" . 'source build.func'];
foreach(['de','en'] as $lang){
 LanguageManager::getInstance()->setLanguage($lang);
 $fields=CommunityScripts::parameterFields(['type'=>'lxc','slug'=>'docker'],$detail,$metadata,$source)['fields'];
 foreach($fields as $key=>$field)if(!str_starts_with($key,'var_'))verify(\Smf\WebUi\Core\t('pve_parameter_'.$key)!=='pve_parameter_'.$key,'parameter translation '.$lang.':'.$key);
}
$parameters=array_map(static fn($field)=>(string)$field['default'],$fields);$parameters['bridge']='vmbr1';$parameters['vlan']='20';$parameters['password']='fixture-secret-1234';$parameters['var_feature']='yes';
$env=CommunityScripts::environment(['type'=>'lxc','slug'=>'docker'],$detail,$metadata,$source,'advanced',$parameters);
verify($env['var_brg']==='vmbr1'&&$env['var_vlan']==='20'&&$env['var_pw']==='fixture-secret-1234'&&$env['var_os']==='debian'&&$env['var_feature']==='yes','CT environment');
$vmSource=['code'=>'#!/bin/bash'."\n".'vm_start_script'];$vmFields=CommunityScripts::parameterFields(['type'=>'vm','slug'=>'ubuntu-vm'],$detail,$metadata,$vmSource)['fields'];$vm=array_map(static fn($field)=>(string)$field['default'],$vmFields);
$env=CommunityScripts::environment(['type'=>'vm','slug'=>'ubuntu-vm'],$detail,$metadata,$vmSource,'advanced',$vm);
verify($env['VM_UNATTENDED']==='1'&&$env['VM_DISK_SIZE']==='8G'&&$env['VM_STORAGE']==='fast'&&!isset($env['var_cpu']),'VM environment');
foreach(['https://evil.example/x.sh','../../evil.sh','ct/../evil.sh'] as $bad){try{CommunityCatalog::scriptUrl('lxc','docker',$bad);throw new LogicException('not rejected');}catch(RuntimeException){}}
verify(CommunityCatalog::scriptUrl('lxc','docker')==='https://raw.githubusercontent.com/community-scripts/ProxmoxVE/main/ct/docker.sh','official URL');
$parameters['bridge']='not-a-bridge';try{CommunityScripts::environment(['type'=>'lxc','slug'=>'docker'],$detail,$metadata,$source,'advanced',$parameters);throw new LogicException('invalid bridge accepted');}catch(RuntimeException){}
echo "Community catalogue, variables and DE/EN contracts passed.\n";
