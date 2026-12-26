<?php
/**
 * Public Winbox forwarding for managed devices. Winbox only; never exposes SSH/API/WebFig.
 * Uses a unique deterministic port per site and keeps nftables persistent.
 */
final class ManagedVpnPublicAccess
{
    private const CONFIG = '/etc/nftables.conf';
    private const EXTERNAL_IF = 'enp3s0';
    private const PUBLIC_PORT_BASE = 31000;
    private const PUBLIC_PORT_MAX = 60999;
    private const WG_GATEWAY = '10.201.10.1';
    private const NFT = '/usr/sbin/nft';

    public static function enable(PDO $db, int $siteId, string $vpnIp): int
    {
        if (PHP_SAPI !== 'cli' || !function_exists('posix_geteuid') || posix_geteuid() !== 0) {
            throw new RuntimeException('Public Winbox provisioning requires the root CLI worker.');
        }
        if (!filter_var($vpnIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || !preg_match('/^10\.201\.10\./', $vpnIp)) {
            throw new RuntimeException('Invalid managed VPN address for public Winbox.');
        }
        $q = $db->prepare('SELECT public_winbox_port FROM tbl_managed_vpn_sites WHERE id=?');
        $q->execute([$siteId]);
        $existing = $q->fetchColumn();
        if ($existing !== false && $existing !== null) {
            $port = (int)$existing;
        } else {
            $port = self::PUBLIC_PORT_BASE + $siteId;
            if ($port > self::PUBLIC_PORT_MAX) throw new RuntimeException('Public Winbox port pool exhausted.');
            $q = $db->prepare('SELECT id FROM tbl_managed_vpn_sites WHERE public_winbox_port=? AND id<>? LIMIT 1');
            $q->execute([$port, $siteId]);
            if ($q->fetchColumn()) throw new RuntimeException('Public Winbox port collision; manual allocation required.');
            $u = $db->prepare('UPDATE tbl_managed_vpn_sites SET public_winbox_port=? WHERE id=? AND (public_winbox_port IS NULL OR public_winbox_port=?)');
            $u->execute([$port, $siteId, $port]);
            if ($u->rowCount() !== 1) {
                $q = $db->prepare('SELECT public_winbox_port FROM tbl_managed_vpn_sites WHERE id=?');
                $q->execute([$siteId]);
                $port = (int)$q->fetchColumn();
                if ($port < self::PUBLIC_PORT_BASE || $port > self::PUBLIC_PORT_MAX) throw new RuntimeException('Could not reserve a unique public Winbox port.');
            }
        }
        $dnat = 'iifname "' . self::EXTERNAL_IF . '" tcp dport ' . $port . ' dnat to ' . $vpnIp . ':28291';
        $snat = 'oifname "wg-mgmt" ip daddr ' . $vpnIp . ' tcp dport 28291 snat to ' . self::WG_GATEWAY;
        self::ensurePersistentRule('prerouting', $dnat, $siteId);
        self::ensurePersistentRule('postrouting', $snat, $siteId);
        self::ensureLiveRule('prerouting', $dnat);
        self::ensureLiveRule('postrouting', $snat);
        return $port;
    }

    public static function disable(array $site): void
    {
        $port = (int)($site['public_winbox_port'] ?? 0);
        $vpnIp = (string)($site['vpn_address'] ?? '');
        if ($port < self::PUBLIC_PORT_BASE || $port > self::PUBLIC_PORT_MAX ||
            !filter_var($vpnIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) return;
        $dnat = 'iifname "' . self::EXTERNAL_IF . '" tcp dport ' . $port . ' dnat to ' . $vpnIp . ':28291';
        $snat = 'oifname "wg-mgmt" ip daddr ' . $vpnIp . ' tcp dport 28291 snat to ' . self::WG_GATEWAY;
        self::removePersistentRule('prerouting', $dnat, (int)$site['id']);
        self::removePersistentRule('postrouting', $snat, (int)$site['id']);
        self::removeLiveRule('prerouting', $dnat);
        self::removeLiveRule('postrouting', $snat);
    }

    private static function ensurePersistentRule(string $chain, string $rule, int $siteId): void
    {
        $contents = @file_get_contents(self::CONFIG);
        if (!is_string($contents) || strpos($contents, 'chain ' . $chain . ' {') === false) {
            throw new RuntimeException('nftables ' . $chain . ' chain is unavailable.');
        }
        if (strpos($contents, $rule) !== false) return;
        $backup = self::CONFIG . '.pre-public-winbox-site-' . $siteId;
        if (!is_file($backup) && !@copy(self::CONFIG, $backup)) throw new RuntimeException('Could not back up nftables config.');
        $start = strpos($contents, 'chain ' . $chain . ' {');
        $close = strpos($contents, "\n    }", $start);
        if ($close === false) throw new RuntimeException('Could not locate nftables ' . $chain . ' chain end.');
        $updated = substr_replace($contents, "\n        " . $rule, $close, 0);
        if (file_put_contents(self::CONFIG, $updated, LOCK_EX) === false) throw new RuntimeException('Could not persist public Winbox rule.');
        $check = self::run([self::NFT, '-c', '-f', self::CONFIG]);
        if ($check['code'] !== 0) {
            file_put_contents(self::CONFIG, $contents, LOCK_EX);
            throw new RuntimeException('nftables config validation failed: ' . substr($check['err'], 0, 180));
        }
    }

    private static function removePersistentRule(string $chain, string $rule, int $siteId): void
    {
        $contents = @file_get_contents(self::CONFIG);
        if (!is_string($contents) || strpos($contents, $rule) === false) return;
        $backup = self::CONFIG . '.pre-public-winbox-expire-' . $siteId;
        if (!is_file($backup) && !@copy(self::CONFIG, $backup)) throw new RuntimeException('Could not back up nftables config before Winbox cleanup.');
        $updated = str_replace("        " . $rule . "\n", '', $contents);
        if (file_put_contents(self::CONFIG, $updated, LOCK_EX) === false) throw new RuntimeException('Could not persist Winbox rule cleanup.');
        $check = self::run([self::NFT, '-c', '-f', self::CONFIG]);
        if ($check['code'] !== 0) {
            file_put_contents(self::CONFIG, $contents, LOCK_EX);
            throw new RuntimeException('nftables config validation failed after Winbox cleanup.');
        }
    }

    private static function ensureLiveRule(string $chain, string $rule): void
    {
        $listed = self::run([self::NFT, 'list', 'chain', 'ip', 'nat', $chain]);
        if ($listed['code'] !== 0) throw new RuntimeException('Could not inspect live nftables ' . $chain . ' chain.');
        if (strpos($listed['out'], $rule) !== false) return;
        $parts = preg_split('/\s+/', $rule);
        $added = self::run(array_merge([self::NFT, 'add', 'rule', 'ip', 'nat', $chain], $parts));
        if ($added['code'] !== 0) throw new RuntimeException('Could not activate public Winbox rule: ' . substr($added['err'], 0, 180));
    }

    private static function removeLiveRule(string $chain, string $rule): void
    {
        $listed = self::run([self::NFT, '-a', 'list', 'chain', 'ip', 'nat', $chain]);
        if ($listed['code'] !== 0) throw new RuntimeException('Could not inspect nftables before Winbox cleanup.');
        foreach (preg_split('/\r?\n/', $listed['out']) ?: [] as $line) {
            if (strpos($line, $rule) !== false && preg_match('/# handle (\d+)$/', $line, $m)) {
                $deleted = self::run([self::NFT, 'delete', 'rule', 'ip', 'nat', $chain, 'handle', $m[1]]);
                if ($deleted['code'] !== 0) throw new RuntimeException('Could not remove public Winbox rule.');
            }
        }
    }

    private static function run(array $command): array
    {
        $pipes = [];
        $proc = proc_open($command, [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, null, ['PATH'=>'/usr/sbin:/usr/bin:/sbin:/bin']);
        if (!is_resource($proc)) return ['code'=>127,'out'=>'','err'=>'process start failed'];
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        return ['code'=>proc_close($proc),'out'=>trim($out),'err'=>trim($err)];
    }
}
