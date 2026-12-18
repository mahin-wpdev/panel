<?php
class ResellerTwoFactor
{
    private static function key(): string { global $db_pass; return hash('sha256',(string)$db_pass.'|JM-Reseller-TOTP-v1',true); }
    public static function generateSecret(): string {
        $alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';$bytes=random_bytes(20);$bits='';
        foreach(str_split($bytes) as $c)$bits.=str_pad(decbin(ord($c)),8,'0',STR_PAD_LEFT);
        $out='';foreach(str_split($bits,5) as $chunk)$out.=$alphabet[bindec(str_pad($chunk,5,'0'))];return $out;
    }
    private static function decode(string $secret): string {
        $alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';$secret=strtoupper(preg_replace('/[^A-Z2-7]/','',$secret));$bits='';
        foreach(str_split($secret) as $c){$v=strpos($alphabet,$c);if($v===false)throw new RuntimeException('Invalid authenticator secret.');$bits.=str_pad(decbin($v),5,'0',STR_PAD_LEFT);}
        $out='';foreach(str_split($bits,8) as $chunk){if(strlen($chunk)===8)$out.=chr(bindec($chunk));}return $out;
    }
    public static function code(string $secret, ?int $time=null): string {
        $counter=(int)floor(($time??time())/30);$binary=pack('N2',($counter>>32)&0xffffffff,$counter&0xffffffff);
        $hash=hash_hmac('sha1',$binary,self::decode($secret),true);$offset=ord($hash[19])&0x0f;
        $value=((ord($hash[$offset])&0x7f)<<24)|((ord($hash[$offset+1])&0xff)<<16)|((ord($hash[$offset+2])&0xff)<<8)|(ord($hash[$offset+3])&0xff);
        return str_pad((string)($value%1000000),6,'0',STR_PAD_LEFT);
    }
    public static function verify(string $secret,string $code): bool {
        $code=preg_replace('/\s+/','',trim($code));if(!preg_match('/^\d{6}$/',$code))return false;
        foreach([-30,0,30] as $offset)if(hash_equals(self::code($secret,time()+$offset),$code))return true;return false;
    }
    private static function encrypt(string $plain): string {
        $iv=random_bytes(12);$tag='';$cipher=openssl_encrypt($plain,'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,$iv,$tag);
        if($cipher===false)throw new RuntimeException('Could not protect authenticator secret.');
        return $iv.$tag.$cipher;
    }
    private static function decrypt(string $encrypted): string {
        if(strlen($encrypted)<29)throw new RuntimeException('Stored authenticator secret is invalid.');
        $plain=openssl_decrypt(substr($encrypted,28),'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,substr($encrypted,0,12),substr($encrypted,12,16));
        if($plain===false)throw new RuntimeException('Could not read authenticator secret.');return $plain;
    }
    public static function policy(int $uid): string {
        $q=ORM::get_db()->prepare('SELECT policy_mode FROM tbl_reseller_two_factor_policy WHERE user_id=? LIMIT 1');$q->execute([$uid]);$v=$q->fetchColumn();
        return in_array($v,['required','optional','disabled'],true)?$v:'optional';
    }
    public static function setPolicy(int $uid,int $actor,string $mode): void {
        if(!in_array($mode,['required','optional','disabled'],true))throw new InvalidArgumentException('Invalid 2FA policy.');
        if($mode==='required'&&!self::isEnabled($uid))throw new RuntimeException('Enable and verify this reseller authenticator first, then set Admin Required.');
        $old=self::policy($uid);$q=ORM::get_db()->prepare('INSERT INTO tbl_reseller_two_factor_policy(user_id,policy_mode,updated_by,updated_at) VALUES(?,?,?,NOW()) ON DUPLICATE KEY UPDATE policy_mode=VALUES(policy_mode),updated_by=VALUES(updated_by),updated_at=NOW()');$q->execute([$uid,$mode,$actor]);
        if($mode==='disabled')self::disable($uid);
        if($old!==$mode){$r=ORM::for_table('tbl_resellers')->where('user_id',$uid)->find_one();ResellerSettings::audit($r?(int)$r['id']:0,$actor,'admin','security','two_factor_policy_changed',['policy'=>$old],['policy'=>$mode]);}
    }
    public static function isEnabled(int $uid): bool {
        $q=ORM::get_db()->prepare('SELECT enabled FROM tbl_reseller_two_factor WHERE user_id=? LIMIT 1');$q->execute([$uid]);return (int)$q->fetchColumn()===1;
    }
    public static function secret(int $uid): ?string {
        $q=ORM::get_db()->prepare('SELECT secret_encrypted,enabled FROM tbl_reseller_two_factor WHERE user_id=? LIMIT 1');$q->execute([$uid]);$r=$q->fetch(PDO::FETCH_ASSOC);
        return $r&&(int)$r['enabled']===1?self::decrypt($r['secret_encrypted']):null;
    }
    public static function enable(int $uid,string $secret): void {
        $q=ORM::get_db()->prepare('INSERT INTO tbl_reseller_two_factor(user_id,secret_encrypted,enabled,confirmed_at,created_at,updated_at) VALUES(?,?,1,NOW(),NOW(),NOW()) ON DUPLICATE KEY UPDATE secret_encrypted=VALUES(secret_encrypted),enabled=1,confirmed_at=NOW(),updated_at=NOW()');
        $q->execute([$uid,self::encrypt($secret)]);
    }
    public static function disable(int $uid): void {
        $q=ORM::get_db()->prepare('DELETE FROM tbl_reseller_two_factor WHERE user_id=?');$q->execute([$uid]);
    }
    public static function provisioningUri(string $secret,string $account,string $issuer): string {
        return 'otpauth://totp/'.rawurlencode($issuer.':'.$account).'?secret='.$secret.'&issuer='.rawurlencode($issuer).'&algorithm=SHA1&digits=6&period=30';
    }
}
