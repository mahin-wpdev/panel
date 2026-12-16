<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../system/mobile/auth-core.php';

final class AuthHardeningTest extends TestCase
{
    public function testAccountRateLimitIsSharedAcrossIpsButIpKeysAreDistinct(): void
    {
        $first = jm_mobile_login_attempt_keys('Mahin', '192.0.2.10');
        $second = jm_mobile_login_attempt_keys('mahin', '192.0.2.11');
        self::assertSame($first['account'], $second['account']);
        self::assertNotSame($first['ip'], $second['ip']);
        self::assertSame($first['ip'], jm_mobile_login_attempt_keys('MAHIN', '192.0.2.10')['ip']);
    }

    public function testReuseOfRetiredRefreshTokenRevokesSession(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('PDO SQLite is required for the isolated session-family test.');
        }
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec('CREATE TABLE tbl_mobile_auth_retired_refresh (
            refresh_hash TEXT PRIMARY KEY, session_id INTEGER NOT NULL, expires_at TEXT NOT NULL
        )');
        $db->exec('CREATE TABLE tbl_mobile_auth_sessions (
            id INTEGER PRIMARY KEY, revoked_at TEXT NULL
        )');
        $db->exec("INSERT INTO tbl_mobile_auth_sessions(id,revoked_at) VALUES(7,NULL)");
        $hash = hash('sha256', 'previous-refresh-token');
        $insert = $db->prepare("INSERT INTO tbl_mobile_auth_retired_refresh(refresh_hash,session_id,expires_at)
            VALUES(?,?,datetime('now','+1 day'))");
        $insert->execute([$hash, 7]);

        self::assertTrue(jm_mobile_revoke_retired_refresh_session($db, $hash));
        self::assertNotFalse($db->query('SELECT revoked_at FROM tbl_mobile_auth_sessions WHERE id=7')->fetchColumn());
        self::assertFalse(jm_mobile_revoke_retired_refresh_session($db, hash('sha256', 'unknown-token')));
    }
}
