<?php
/**
 * Reads WireGuard peer handshakes from wg-mgmt only.
 * This class never inspects or changes wg0, wg-vps, or wg-jm-mgmt.
 */
final class ManagedVpnStatus
{
    private const INTERFACE = 'wg-mgmt';
    private const WG = '/usr/bin/wg';

    public static function parseLatestHandshakes(string $output): array
    {
        $result = [];
        foreach (preg_split('/\r?\n/', trim($output)) ?: [] as $line) {
            $parts = preg_split('/\s+/', trim($line));
            if (count($parts) !== 2) continue;
            if (!preg_match('/^[A-Za-z0-9+\/]{43}=$/D', $parts[0]) || !ctype_digit($parts[1])) continue;
            $result[$parts[0]] = (int)$parts[1];
        }
        return $result;
    }

    public static function sync(PDO $db): array
    {
        if (PHP_SAPI !== 'cli' || !function_exists('posix_geteuid') || posix_geteuid() !== 0) {
            throw new RuntimeException('Managed VPN status sync must run from the root CLI worker.');
        }
        $pipes = [];
        $process = proc_open([self::WG,'show',self::INTERFACE,'latest-handshakes'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,['PATH'=>'/usr/sbin:/usr/bin:/sbin:/bin']);
        if (!is_resource($process)) throw new RuntimeException('Could not start WireGuard status command.');
        fclose($pipes[0]);
        $output=stream_get_contents($pipes[1]); $error=stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $code=proc_close($process);
        if ($code !== 0) throw new RuntimeException('Could not read wg-mgmt peer handshakes: '.substr((string)$error,0,160));

        $handshakes=self::parseLatestHandshakes((string)$output);
        $db->prepare("UPDATE tbl_managed_vpn_sites SET last_handshake=NULL WHERE wg_interface=? AND status='active' AND provisioning_state='provisioned'")->execute([self::INTERFACE]);
        $update=$db->prepare("UPDATE tbl_managed_vpn_sites SET last_handshake=FROM_UNIXTIME(?) WHERE wg_interface=? AND peer_public_key=? AND status='active' AND provisioning_state='provisioned'");
        $online=0;
        foreach($handshakes as $publicKey=>$timestamp){
            if($timestamp<=0) continue;
            $update->execute([$timestamp,self::INTERFACE,$publicKey]);
            if($update->rowCount()>0) $online++;
        }
        return ['peers_seen'=>count($handshakes),'sites_with_handshake'=>$online];
    }
}
