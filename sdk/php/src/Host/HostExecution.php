<?php
declare(strict_types=1);
namespace Smf\Sdk\Host;

use Smf\Sdk\Http\Response;

/** Optional SSH runtime; credentials only cross anonymous process pipes. */
final class HostExecution
{
    public static function request(string $action,array $options): Response
    {
        if(!in_array($action,['probe','certbot','docker','start','status','input','cancel'],true))return Response::failure('ssh_invalid');
        $process=null;
        try{
            $input=json_encode(['action'=>$action,'options'=>$options],JSON_THROW_ON_ERROR);
            if(strlen($input)>2097152)return Response::failure('ssh_invalid');
            if(!function_exists('proc_open'))return Response::failure('ssh_runtime_missing');
            $process=@proc_open([getenv('SMF_SSH_PYTHON')?:'python3',__DIR__.'/host_runner.py'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
            if(!is_resource($process))return Response::failure('ssh_runtime_missing');
            $offset=0;while($offset<strlen($input)){$written=fwrite($pipes[0],substr($input,$offset));if(!$written)throw new \RuntimeException();$offset+=$written;}fclose($pipes[0]);
            stream_set_blocking($pipes[1],false);stream_set_blocking($pipes[2],false);$output='';
            $wait=in_array($action,['certbot','docker'],true)?min(300,max(45,(int)($options['timeout']??120))):45;
            $deadline=microtime(true)+$wait;
            $stderr='';
            do{
                $output.=stream_get_contents($pipes[1]);
                $stderr.=(string)stream_get_contents($pipes[2],65536);
                if(strlen($output)>2097152){proc_terminate($process);return Response::failure('ssh_protocol_error');}
                if(microtime(true)>$deadline){proc_terminate($process);return Response::failure('ssh_timeout');}
                $running=proc_get_status($process)['running'];if($running)usleep(10000);
            }while($running);
            $output.=stream_get_contents($pipes[1]);$stderr.=(string)stream_get_contents($pipes[2],65536);fclose($pipes[1]);fclose($pipes[2]);
            $code=proc_close($process);$process=null;
            try{
                $data=$output===false||$output===''?null:json_decode($output,true,64,JSON_THROW_ON_ERROR);
            }catch(\JsonException){
                return new Response(false,0,['output'=>substr(trim($stderr.$output),0,500)],'ssh_protocol_error','');
            }
            if(($code!==0&&$code!==-1)||!is_array($data)||!is_bool($data['success']??null)||!is_int($data['status_code']??null)){
                return new Response(false,0,['output'=>substr(trim($stderr.(string)$output),0,500)],'ssh_protocol_error','');
            }
            return new Response($data['success'],$data['status_code'],$data['data']??null,is_string($data['error']??null)?$data['error']:null,'');
        }catch(\Throwable){return Response::failure('ssh_runtime_failed');}
        finally{if(is_resource($process))proc_close($process);}
    }
}
