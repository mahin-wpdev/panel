<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../system/mobile/sms-payment-ingest.php';

final class SmsPaymentIngestTest extends TestCase
{
    private function unusedPdo(): PDO
    {
        return new class extends PDO { public function __construct() {} };
    }

    protected function tearDown(): void
    {
        putenv('AUTORECHARGE_BKASH_PERSONAL_SENDER');
        putenv('AUTORECHARGE_BKASH_MERCHANT_SENDER');
        putenv('AUTORECHARGE_NAGAD_SENDER');
    }

    public function testDuplicateTrxIdIsRejectedByUniqueReceiptKey(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('PDO SQLite is required for the isolated unique-index test.');
        }
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec('CREATE TABLE tbl_mobile_payment_receipts (
            payment_method TEXT NOT NULL,
            transaction_id TEXT NOT NULL,
            device_id TEXT NOT NULL,
            local_id INTEGER NOT NULL,
            status TEXT NOT NULL,
            created_at TEXT,
            UNIQUE(payment_method, transaction_id)
        )');
        self::assertTrue(jm_sms_reserve_payment_receipt($db, 'bkash_personal', 'TRX123456', 'device-a', 1));
        self::assertFalse(jm_sms_reserve_payment_receipt($db, 'bkash_personal', 'TRX123456', 'device-b', 2));
        self::assertTrue(jm_sms_reserve_payment_receipt($db, 'nagad', 'TRX123456', 'device-b', 2));
    }

    public function testUnknownSenderIsNotCredited(): void
    {
        putenv('AUTORECHARGE_BKASH_PERSONAL_SENDER=16247');
        $metadata = [];
        self::assertSame('unverified', jm_sms_credit_payment(
            $this->unusedPdo(), 'device-a', 12, 'BANKSMS',
            'You have received Tk 500.00 from 01776159990. Ref USER123. Fee Tk 0.00. Balance Tk 1,730.50. TrxID P9K8L7M6N5',
            $metadata
        ));
    }

    public function testMalformedMessageIsNotCredited(): void
    {
        putenv('AUTORECHARGE_NAGAD_SENDER=NAGAD');
        $metadata = [];
        self::assertSame('unverified', jm_sms_credit_payment(
            $this->unusedPdo(), 'device-a', 13, 'NAGAD',
            'Received Tk 500.00 maybe paid, trx?', $metadata
        ));
        self::assertNull(jm_sms_parse_payment('Received Tk 500.00 maybe paid, trx?', 'nagad'));
    }

    public function testMoreThan120MessagesInTenMinutesIsRejected(): void
    {
        self::assertTrue(jm_sms_rate_limit_exceeded(120, 1));
        self::assertTrue(jm_sms_rate_limit_exceeded(110, 11));
        self::assertFalse(jm_sms_rate_limit_exceeded(119, 1));
        self::assertNull(jm_sms_parse_payment(str_repeat('A', 2049), 'bkash_personal'));
    }
}
