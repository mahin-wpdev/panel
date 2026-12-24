<?php
/** OLT access boundary; verified V-SOL and C-DATA FD11xx read-only inventory adapters. */
class OltManager {
    /* Credentials must survive service/server restarts; /tmp is deliberately
       not used because it is cleared on reboot. */
    private static function key(){
        $dir=trim((string)getenv('JM_OLT_SECURE_DIR'));if($dir==='')$dir=dirname(__DIR__).'/secure';$file=rtrim($dir,'/').'/olt-encryption.key';
        if(!is_dir($dir)&&!@mkdir($dir,0700,true))throw new Exception('OLT encryption storage is unavailable');
        $key=@file_get_contents($file);
        if($key===false||strlen($key)!==32){$key=random_bytes(32);if(@file_put_contents($file,$key,LOCK_EX)===false)throw new Exception('OLT encryption storage is unavailable');@chmod($file,0600);}
        return $key;
    }
    public static function encrypt($value){$iv=random_bytes(12);$tag='';$cipher=openssl_encrypt($value,'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,$iv,$tag);return base64_encode($iv.$tag.$cipher);}
    public static function decrypt($value){$raw=base64_decode((string)$value,true);if($raw===false||strlen($raw)<29)throw new Exception('Stored OLT credential is invalid');$plain=openssl_decrypt(substr($raw,28),'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16));if($plain===false)throw new Exception('Stored OLT credential cannot be decrypted');return $plain;}
    public static function validHost($host){return (bool)filter_var($host,FILTER_VALIDATE_IP)||(bool)preg_match('/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i',$host);}
    private static function supported($olt){
        $vendor=strtolower(trim((string)$olt['vendor']));
        return strtolower((string)$olt['protocol'])==='telnet'
            && ($vendor==='vsol' || in_array($vendor,['c-data','cdata','c data'],true));
    }
    private static function cdataRead($socket,$pattern,$seconds=8){
        $raw='';$end=microtime(true)+$seconds;stream_set_blocking($socket,false);
        $pagerPattern='/Press\s+any\s+key\s+to\s+continue[^\r\n]*|--\s*More\s*--|<---\s*More\s*--->/i';
        while(microtime(true)<$end && strlen($raw)<262144){
            $part=fread($socket,8192);
            if($part===false)throw new Exception('OLT read failed');
            if($part!=='')$raw.=$part;
            if(strpos($raw,"\xff\xfa\x18\x01\xff\xf0")!==false){
                if(fwrite($socket,"\xff\xfa\x18\x00VT100\xff\xf0")===false)throw new Exception('OLT terminal negotiation failed');
                $raw=str_replace("\xff\xfa\x18\x01\xff\xf0",'',$raw);
            }
            $clean=preg_replace('/\xff[\xfb\xfc\xfd\xfe]./s','',$raw);
            $clean=preg_replace('/\xff\xfa.*?\xff\xf0/s','',$clean);
            $clean=preg_replace('/\xff./s','',$clean);
            $clean=preg_replace('/\x1b\[[0-9;?]*[ -\/]*[@-~]/','',$clean);
            if(preg_match($pagerPattern,$clean)){
                // Remove the marker from the source buffer before acknowledging it.
                // Otherwise the same marker is detected on every read loop and
                // a burst of spaces can skip pages or leave the CLI out of sync.
                $updated=preg_replace($pagerPattern,'',$raw,1);
                if($updated===$raw)$updated=preg_replace($pagerPattern,'',$clean,1);
                $raw=$updated;
                if(fwrite($socket,' ')===false)throw new Exception('OLT pager acknowledgement failed');
                usleep(100000);
                continue;
            }
            if(preg_match($pattern,$clean))return $clean;
            if(feof($socket))throw new Exception('OLT connection closed before CLI prompt');
            usleep(50000);
        }
        throw new Exception('OLT response incomplete or timed out');
    }
    private static function cdataConnect($olt){
        $host=trim((string)($olt['management_host']??''));$port=(int)($olt['port']??0);
        if($host===''||in_array(strtolower($host),['127.0.0.1','::1','localhost'],true)){
            $host=trim((string)($olt['cli_host']??''));$port=(int)($olt['cli_port']??0);
        }
        $user=trim((string)($olt['username']??''));if($user==='')$user=trim((string)($olt['cli_username']??''));
        $encrypted=(string)($olt['encrypted_password']??'');if($encrypted==='')$encrypted=(string)($olt['encrypted_cli_password']??'');
        if(!self::validHost($host)||$port<1||$port>65535||$user===''||$encrypted==='')throw new Exception('OLT CLI connection details are incomplete');
        $socket=@fsockopen($host,$port,$errno,$error,8);
        if(!$socket)throw new Exception($errno===110?'Timeout':'Connection Failed');
        stream_set_timeout($socket,1);
        try{
            fwrite($socket,"\xff\xfb\x18\xff\xfb\x01\xff\xfd\x03");
            try { self::cdataRead($socket,'/Username:\s*$/i',12); } catch (Throwable $e) { throw new Exception('OLT username prompt timeout'); }
            if(fwrite($socket,$user."\r\n")===false)throw new Exception('OLT username write failed');
            try { self::cdataRead($socket,'/Password:\s*$/i',8); } catch (Throwable $e) { throw new Exception('OLT password prompt timeout'); }
            if(fwrite($socket,self::decrypt($encrypted)."\r\n")===false)throw new Exception('OLT password write failed');
            try {
                $authResponse=self::cdataRead($socket,'/(?:Username:\s*$|[A-Za-z0-9_.()\/-]+[>#]\s*$)/i',10);
                if (stripos($authResponse,'User name or password invalid')!==false || preg_match('/Username:\s*$/i',$authResponse)) throw new Exception('Authentication Failed');
            } catch (Throwable $e) {
                if ($e->getMessage()==='Authentication Failed') throw $e;
                throw new Exception('OLT CLI authentication failed or prompt unsupported');
            }
            return $socket;
        }catch(Throwable $e){fclose($socket);throw $e;}
    }
    private static function cdataCommand($socket,$command,$seconds=15){
        if(fwrite($socket,$command."\r\n")===false)throw new Exception('OLT command write failed');
        return self::cdataRead($socket,'/[A-Za-z0-9_.()\/-]+[>#]\s*$/i',$seconds);
    }
    public static function parseCdataOnlineOnus($output,$ponPort){
        if(preg_match('/(?:bad command|unknown command|invalid command|error:)/i',(string)$output))throw new Exception('C-DATA OLT rejected the ONU inventory command');
        // C-DATA FD1104SN prints PON ONU MAC TYPE CTC DIST SOFTWARE. Keep older output compatible.
        preg_match_all('/^\s*(?:\d+\s+)?(?:onu-)?(\d+)\s+((?:[0-9a-f]{2}[:-]){5}[0-9a-f]{2})\s+(\S+)\s+(\d+(?:\.\d+)?)\s+(\d+(?:\.\d+)?)\s*m?(?:\s+\S+)?\s*$/mi',(string)$output,$matches,PREG_SET_ORDER);
        if(!$matches && stripos((string)$output,'onuId')===false && stripos((string)$output,'no online')===false && stripos((string)$output,'no ont available')===false && !preg_match('/total\s*:\s*0/i',(string)$output)){
            throw new Exception('C-DATA ONU inventory response was incomplete');
        }
        $rows=[];
        foreach($matches as $row)$rows[]=['pon_port'=>(string)$ponPort,'onu_id'=>(string)$row[1],
            'mac_address'=>strtoupper(str_replace('-',':',$row[2])),'onu_type'=>(string)$row[3],
            'ctc_version'=>(string)$row[4],'distance'=>(float)$row[5]];
        return $rows;
    }
    private static function syncCdata($olt){
        $started=date('Y-m-d H:i:s');$log=self::syncLog($olt['id'],$started);$socket=null;
        try{
            $socket=self::cdataConnect($olt);$rows=[];
            // This site currently provisions only PON 1; avoid timeouts on unused PONs.
            for($port=1;$port<=1;$port++){
                $output=self::cdataCommand($socket,'show olt '.$port.' online-onu',60);
                $rows=array_merge($rows,self::parseCdataOnlineOnus($output,$port));
            }
            fclose($socket);$socket=null;
            $now=date('Y-m-d H:i:s');$seen=[];$found=0;$new=0;$moved=0;
            foreach($rows as $row){
                $mac=$row['mac_address'];$seen[$mac]=true;
                $pon=self::pon($olt['id'],$row['pon_port'],$now);
                $onu=ORM::for_table('tbl_onus')->where('olt_id',$olt['id'])->where('mac_address',$mac)->find_one();
                $isNew=!$onu;if(!$onu){$onu=ORM::for_table('tbl_onus')->create();$onu->created_at=$now;$new++;}
                $oldStatus=(string)$onu->status;$oldLocation=(string)$onu->pon_port.'/'.$onu->onu_id;
                $onu->olt_id=$olt['id'];$onu->pon_port_id=$pon->id;$onu->slot_number='1';
                $onu->pon_port=$row['pon_port'];$onu->onu_id=$row['onu_id'];$onu->mac_address=$mac;
                $onu->status='ONLINE';$onu->distance=$row['distance'];$onu->last_seen=$now;
                $onu->last_online_at=$now;$onu->updated_at=$now;$onu->save();
                if(!$isNew&&$oldLocation!==$row['pon_port'].'/'.$row['onu_id'])$moved++;
                if($isNew||$oldStatus!=='ONLINE'){
                    $history=ORM::for_table('tbl_onu_status_logs')->create();$history->onu_id=$onu->id;
                    $history->previous_status=$isNew?null:$oldStatus;$history->status='ONLINE';$history->recorded_at=$now;$history->save();
                }
                $found++;
            }
            // Reconcile only ONUs on the successfully polled active PON.
            $known=ORM::for_table('tbl_onus')->where('olt_id',$olt['id'])->where('pon_port','1')->find_many();
            foreach($known as $onu){
                $mac=strtoupper(str_replace('-',':',(string)$onu['mac_address']));
                if(isset($seen[$mac]) || (string)$onu['status']==='OFFLINE')continue;
                $old=(string)$onu['status'];$onu->status='OFFLINE';$onu->last_offline_at=$now;$onu->updated_at=$now;$onu->save();
                $history=ORM::for_table('tbl_onu_status_logs')->create();$history->onu_id=$onu->id;
                $history->previous_status=$old;$history->status='OFFLINE';$history->recorded_at=$now;$history->save();
            }
            if($log){$log->finished_at=$now;$log->status='success';$log->onu_found=$found;$log->onu_updated=$found;$log->new_onu=$new;$log->moved_onu=$moved;$log->save();}
            return ['found'=>$found,'new'=>$new,'moved'=>$moved];
        }catch(Throwable $e){
            if(is_resource($socket))fclose($socket);
            if($log){$log->finished_at=date('Y-m-d H:i:s');$log->status='failed';$log->error_message=substr($e->getMessage(),0,255);$log->save();}
            throw $e;
        }
    }
    private static function read($socket,$until,$seconds=8){
        $out='';$end=microtime(true)+$seconds;
        $pager='Press any key to continue (Q to quit)';
        stream_set_blocking($socket,false);
        while(microtime(true)<$end && strlen($out)<131072){
            $part=fread($socket,8192);
            if($part===false)throw new Exception('OLT read failed');
            if($part!=='')$out.=$part;
            if(stripos($out,$pager)!==false){
                $out=str_ireplace($pager,'',$out);
                if(fwrite($socket,' ')===false)throw new Exception('OLT pager failed');
            }
            if(preg_match('/'.preg_quote($until,'/').'\\s*$/i',$out))return $out;
            usleep(50000);
        }
        throw new Exception('OLT response incomplete or timed out');
    }
    private static function vsol($olt,$command){$socket=@fsockopen($olt['management_host'],(int)$olt['port'],$errno,$error,8);if(!$socket)throw new Exception($errno===110?'Timeout':'Connection Failed');stream_set_timeout($socket,1);$banner=self::read($socket,'Username:',8);if(stripos($banner,'Username:')===false){fclose($socket);throw new Exception('Unsupported Protocol');}fwrite($socket,(string)$olt['username']."\r\n");$password=self::read($socket,'Password:',8);if(stripos($password,'Password:')===false){fclose($socket);throw new Exception('Authentication Failed');}fwrite($socket,self::decrypt($olt['encrypted_password'])."\r\n");$login=self::read($socket,'epon#',10);if(stripos($login,'epon#')===false){fclose($socket);throw new Exception('Authentication Failed');}if($command===''){fclose($socket);return '';}fwrite($socket,$command."\r\n");$output=self::read($socket,'epon#',$command==='show olt 1 all-onu-info'?30:18);fclose($socket);return $output;}
    public static function test($olt){
        if(!self::supported($olt))return ['status'=>'Unsupported Protocol'];
        try{
            if(strtolower(trim((string)$olt['vendor']))==='vsol'){if(!self::validHost($olt['management_host']))return ['status'=>'Unsupported Protocol'];self::vsol($olt,'');}
            else{$socket=self::cdataConnect($olt);fclose($socket);}
            return ['status'=>'Connected'];
        }catch(Throwable $e){return ['status'=>in_array($e->getMessage(),['Timeout','Connection Failed','Authentication Failed','Unsupported Protocol','OLT CLI connection details are incomplete'],true)?$e->getMessage():'Connection Failed'];}
    }
    private static function pon($oltId,$port,$now){$pon=ORM::for_table('tbl_olt_pon_ports')->where('olt_id',$oltId)->where('slot_number','1')->where('port_number',(string)$port)->find_one();if(!$pon){$pon=ORM::for_table('tbl_olt_pon_ports')->create();$pon->olt_id=$oltId;$pon->slot_number='1';$pon->port_number=(string)$port;$pon->created_at=$now;}$pon->name='PON 1/'.$port;$pon->status='ONLINE';$pon->updated_at=$now;$pon->save();return $pon;}
    private static function syncLog($oltId,$started){try{$log=ORM::for_table('tbl_olt_sync_logs')->create();$log->olt_id=$oltId;$log->started_at=$started;$log->status='running';$log->onu_found=0;$log->onu_updated=0;$log->new_onu=0;$log->moved_onu=0;$log->save();return $log;}catch(Throwable $e){return null;}}
    public static function sync($olt){if(strtolower(trim((string)$olt['vendor']))==='c-data'&&strtolower((string)$olt['protocol'])==='telnet')return self::syncCdata($olt);if(!self::supported($olt))throw new Exception('Unsupported operation for this vendor/protocol');$started=date('Y-m-d H:i:s');$log=self::syncLog($olt['id'],$started);try{$all=self::vsol($olt,'show olt 1 all-onu-info');$online=self::vsol($olt,'show olt 1 online-onu');$optical=self::vsol($olt,'show olt 1 optical-online-onu');$distance=[];$power=[];preg_match_all('/^\s*(\d+)\s+(\d+)\s+([0-9a-f-]{17})\s+\S+\s+\S+\s+(\d+)\s*/mi',$online,$matches,PREG_SET_ORDER);foreach($matches as $row)$distance[$row[1].'/'.$row[2]]=(float)$row[4];preg_match_all('/^\s*(\d+)\s+(\d+)\s+([0-9a-f-]{17})\s+\S+\s+(-?[\d.]+)\s+(-?[\d.]+)/mi',$optical,$matches,PREG_SET_ORDER);foreach($matches as $row)$power[$row[1].'/'.$row[2]]=[(float)$row[4],(float)$row[5]];preg_match_all('/^\s*(\d+)\s+(\d+)\s+([0-9a-f-]{17})\s+(\S+)/mi',$all,$matches,PREG_SET_ORDER);if(!$matches || preg_match('/(?:bad command|unknown command|invalid command|Press any key to continue)/i',$all))throw new Exception('OLT inventory incomplete or invalid');$now=date('Y-m-d H:i:s');$found=0;$new=0;$moved=0;foreach($matches as $row){$port=(string)$row[1];$onuNo=(string)$row[2];$key=$port.'/'.$onuNo;$mac=strtoupper(str_replace('-',':',$row[3]));$pon=self::pon($olt['id'],$port,$now);$onu=ORM::for_table('tbl_onus')->where('olt_id',$olt['id'])->where('mac_address',$mac)->find_one();$isNew=!$onu;if(!$onu){$onu=ORM::for_table('tbl_onus')->create();$onu->created_at=$now;$new++;}$oldStatus=(string)$onu->status;$oldLocation=(string)$onu->pon_port.'/'.$onu->onu_id;$status=strtolower($row[4])==='online'?'ONLINE':(strtolower($row[4])==='powerdown'?'OFFLINE':'UNKNOWN');$onu->olt_id=$olt['id'];$onu->pon_port_id=$pon->id;$onu->slot_number='1';$onu->pon_port=$port;$onu->onu_id=$onuNo;$onu->mac_address=$mac;$onu->status=$status;if(isset($distance[$key]))$onu->distance=$distance[$key];if(isset($power[$key])){$onu->tx_power=$power[$key][0];$onu->rx_power=$power[$key][1];}$onu->last_seen=$now;if($status==='ONLINE')$onu->last_online_at=$now;else $onu->last_offline_at=$now;$onu->updated_at=$now;$onu->save();if(!$isNew&&$oldLocation!==$port.'/'.$onuNo)$moved++;if($isNew||$oldStatus!==$status){$history=ORM::for_table('tbl_onu_status_logs')->create();$history->onu_id=$onu->id;$history->previous_status=$isNew?null:$oldStatus;$history->status=$status;$history->recorded_at=$now;$history->save();}if(isset($power[$key])){$history=ORM::for_table('tbl_onu_power_logs')->create();$history->onu_id=$onu->id;$history->rx_power=$onu->rx_power;$history->tx_power=$onu->tx_power;$history->recorded_at=$now;$history->save();}$found++;}if($log){$log->finished_at=date('Y-m-d H:i:s');$log->status='success';$log->onu_found=$found;$log->onu_updated=$found;$log->new_onu=$new;$log->moved_onu=$moved;$log->save();}return ['found'=>$found,'new'=>$new,'moved'=>$moved];}catch(Throwable $e){if($log){$log->finished_at=date('Y-m-d H:i:s');$log->status='failed';$log->error_message=substr($e->getMessage(),0,255);$log->save();}throw $e;}}
}
