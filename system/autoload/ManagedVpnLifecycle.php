<?php
/**
 * Managed VPN expiry/revocation worker.
 * Intentionally manages wg-mgmt only; wg0 is never addressed.
 */
final class ManagedVpnLifecycle
{
    private const INTERFACE = 'wg-mgmt';
    private const WG = '/usr/bin/wg';
    private const WG_QUICK = '/usr/bin/wg-quick';
    private const LOCK = '/run/lock/jm-managed-vpn-lifecycle.lock';

    public static function processExpired(int $limit = 100, bool $dryRun = false): array
    {
        if (!function_exists('posix_geteuid') || posix_geteuid() !== 0) {
            throw new RuntimeException('Managed VPN lifecycle worker must run as root.');
        }
        $limit = max(1, min(500, $limit));
        $lock = fopen(self::LOCK, 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) fclose($lock);
            return ['locked' => true, 'checked' => 0, 'revoked' => 0, 'expired' => 0, 'errors' => 0];
        }

        $stats = ['locked' => false, 'checked' => 0, 'revoked' => 0, 'expired' => 0, 'errors' => 0];
        try {
            self::assertInterfaceAvailable();
            $db = ORM::get_db();
            $sql = "SELECT id, customer_id, reseller_id, status, expires_at
                    FROM tbl_managed_vpn_subscriptions
                    WHERE status = 'active' AND expires_at <= NOW()
                    ORDER BY expires_at ASC, id ASC LIMIT " . (int)$limit;
            $subscriptions = $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);

            foreach ($subscriptions as $subscription) {
                $stats['checked']++;
                try {
                    $sitesQuery = $db->prepare(
                        "SELECT * FROM tbl_managed_vpn_sites WHERE subscription_id = ? ORDER BY id ASC"
                    );
                    $sitesQuery->execute([(int)$subscription['id']]);
                    $sites = $sitesQuery->fetchAll(PDO::FETCH_ASSOC);

                    foreach ($sites as $site) {
                        $state = (string)$site['provisioning_state'];
                        $status = (string)$site['status'];
                        if ($state === 'revoked' || $status === 'revoked' || $status === 'expired') {
                            continue;
                        }
                        if (!in_array($state, ['pending', 'queued', 'provisioned'], true)) {
                            throw new RuntimeException('Site ' . (int)$site['id'] . ' has an unsupported provisioning state.');
                        }
                        if ($dryRun) {
                            echo 'DRY_RUN would expire site=' . (int)$site['id'] . ' state=' . $state . PHP_EOL;
                            continue;
                        }

                        if ($state === 'provisioned') {
                            self::removePeer($site);
                            require_once __DIR__ . '/ManagedVpnPublicAccess.php';
                            ManagedVpnPublicAccess::disable($site);
                            self::removeSiteSnat((string)$site['lan_cidr'],(int)$site['id']);
                            $stats['revoked']++;
                        }

                        $update = $db->prepare(
                            "UPDATE tbl_managed_vpn_sites
                             SET status = 'expired', provisioning_state = 'revoked',
                                 revoked_at = COALESCE(revoked_at, NOW()),
                                 provisioning_error = NULL, updated_at = NOW()
                             WHERE id = ?"
                        );
                        $update->execute([(int)$site['id']]);
                        self::event($db, $site, 'peer_expired', [
                            'reason' => 'subscription_expired',
                            'subscription_id' => (int)$subscription['id'],
                            'peer_removed' => ($state === 'provisioned')
                        ]);
                    }

                    if (!$dryRun) {
                        $update = $db->prepare(
                            "UPDATE tbl_managed_vpn_subscriptions
                             SET status = 'expired', updated_at = NOW()
                             WHERE id = ? AND status = 'active' AND expires_at <= NOW()"
                        );
                        $update->execute([(int)$subscription['id']]);
                        if ($update->rowCount() > 0) {
                            $stats['expired']++;
                            self::event($db, [
                                'id' => 0,
                                'customer_id' => (int)$subscription['customer_id'],
                                'reseller_id' => (int)$subscription['reseller_id']
                            ], 'subscription_expired', [
                                'subscription_id' => (int)$subscription['id']
                            ]);
                            try {
                                if (!class_exists('CustomerEventNotifications')) require_once __DIR__ . '/CustomerEventNotifications.php';
                                CustomerEventNotifications::notify((int)$subscription['customer_id'],'customer_managed_vpn_expired',[
                                    'expiry'=>(string)$subscription['expires_at'],
                                    'package'=>'JM Broadband Managed VPN'
                                ],'managed-vpn-expired:'.$subscription['id']);
                            } catch (Throwable $notifyError) {
                                error_log('[ManagedVpn expiry notification] '.$notifyError->getMessage());
                            }
                        }
                    }
                } catch (Throwable $error) {
                    $stats['errors']++;
                    error_log('Managed VPN expiry failed for subscription ' . (int)$subscription['id'] . ': ' . $error->getMessage());
                }
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        return $stats;
    }

    private static function removeSiteSnat(string $lanCidr,int $siteId): void
    {
        $config='/etc/nftables.conf';
        $rule='oifname "wg-mgmt" ip saddr 10.201.0.0/16 ip daddr '.$lanCidr.' snat to 10.201.10.1';
        $contents=@file_get_contents($config);
        if(is_string($contents) && strpos($contents,$rule)!==false){
            $backup=$config.'.pre-jm-managed-vpn-expire-'.$siteId;
            if(!is_file($backup) && !@copy($config,$backup)) throw new RuntimeException('Could not back up nftables config before SNAT cleanup.');
            $updated=str_replace("        ".$rule."\n",'',$contents);
            if(file_put_contents($config,$updated,LOCK_EX)===false) throw new RuntimeException('Could not persist SNAT cleanup.');
        }
        $live=self::run(['/usr/sbin/nft','-a','list','chain','ip','nat','postrouting'],10);
        if($live['code']!==0) throw new RuntimeException('Could not inspect nftables before SNAT cleanup.');
        foreach(preg_split('/\\r?\\n/',trim($live['out']))?:[] as $line){
            if(strpos($line,$rule)!==false && preg_match('/# handle (\\d+)$/',$line,$m)){
                $del=self::run(['/usr/sbin/nft','delete','rule','ip','nat','postrouting','handle',$m[1]],10);
                if($del['code']!==0) throw new RuntimeException('Could not remove expired site SNAT rule.');
            }
        }
    }

    private static function assertInterfaceAvailable(): void
    {
        $result = self::run([self::WG, 'show', self::INTERFACE], 10);
        if ($result['code'] !== 0) {
            throw new RuntimeException('WireGuard interface wg-mgmt is unavailable.');
        }
    }

    private static function removePeer(array $site): void
    {
        $interface = (string)($site['wg_interface'] ?? '');
        if ($interface !== self::INTERFACE) {
            throw new RuntimeException('Refusing to touch a non-managed WireGuard interface.');
        }
        $publicKey = (string)($site['peer_public_key'] ?? '');
        if (!preg_match('/^[A-Za-z0-9+\/]{43}=$/', $publicKey)) {
            throw new RuntimeException('Invalid peer public key for site ' . (int)$site['id'] . '.');
        }
        $present = self::run([self::WG, 'show', self::INTERFACE, 'allowed-ips'], 10);
        if ($present['code'] !== 0) throw new RuntimeException('Unable to inspect active WireGuard peer routes.');
        $allowed = null;
        foreach (preg_split('/\r?\n/', trim($present['out'])) ?: [] as $line) {
            $parts = preg_split('/\s+/', trim($line), 2);
            if (count($parts) === 2 && $parts[0] === $publicKey) {
                $allowed = trim($parts[1]);
                break;
            }
        }
        $peerExists = ($allowed !== null && $allowed !== '');

        if ($peerExists) {
            $remove = self::run([self::WG, 'set', self::INTERFACE, 'peer', $publicKey, 'remove'], 15);
            if ($remove['code'] !== 0) throw new RuntimeException('WireGuard refused to remove peer for site ' . (int)$site['id'] . '.');
        }

        $save = self::run([self::WG_QUICK, 'save', self::INTERFACE], 20);
        if ($save['code'] !== 0) {
            if ($peerExists) {
                $restore = self::run([self::WG, 'set', self::INTERFACE, 'peer', $publicKey, 'allowed-ips', $allowed], 15);
                if ($restore['code'] === 0) self::run([self::WG_QUICK, 'save', self::INTERFACE], 20);
            }
            throw new RuntimeException('Could not persist peer removal; runtime peer rollback was attempted.');
        }
    }

    private static function event(PDO $db, array $source, string $type, array $details): void
    {
        $q = $db->prepare(
            "INSERT INTO tbl_managed_vpn_events
             (site_id, customer_id, reseller_id, actor_type, actor_id, event_type, details)
             VALUES (?, ?, ?, 'system', 0, ?, ?)"
        );
        $q->execute([
            (int)($source['id'] ?? 0),
            (int)($source['customer_id'] ?? 0),
            (int)($source['reseller_id'] ?? 0),
            $type,
            json_encode($details, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)
        ]);
    }

    private static function run(array $command, int $timeout): array
    {
        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open($command, $descriptors, $pipes, null, ['PATH' => '/usr/sbin:/usr/bin:/sbin:/bin']);
        if (!is_resource($process)) return ['code' => 127, 'out' => '', 'err' => 'process start failed'];
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $out = ''; $err = ''; $started = time();
        do {
            $out .= stream_get_contents($pipes[1]);
            $err .= stream_get_contents($pipes[2]);
            $status = proc_get_status($process);
            if (!$status['running']) break;
            if ((time() - $started) > $timeout) {
                proc_terminate($process, 9);
                $err .= ' command timed out';
                break;
            }
            usleep(100000);
        } while (true);
        $out .= stream_get_contents($pipes[1]);
        $err .= stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $code = proc_close($process);
        return ['code' => $code, 'out' => trim($out), 'err' => trim($err)];
    }
}
