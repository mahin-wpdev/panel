<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../system/mobile/admin-recharge.php';

final class AdminRechargeIdempotencyTest extends TestCase
{
    public function testRequiresUuidIdempotencyKey(): void
    {
        self::assertTrue(jm_mobile_idempotency_key_valid('550e8400-e29b-41d4-a716-446655440000'));
        self::assertFalse(jm_mobile_idempotency_key_valid(''));
        self::assertFalse(jm_mobile_idempotency_key_valid('not-a-uuid'));
        self::assertFalse(jm_mobile_idempotency_key_valid(str_repeat('a', 65)));
    }

    public function testSamePayloadHasStableHashRegardlessOfFieldOrder(): void
    {
        $first = ['customer_id'=>10,'plan_id'=>20,'username'=>'customer'];
        $second = ['username'=>'customer','plan_id'=>20,'customer_id'=>10];
        self::assertSame(jm_mobile_recharge_payload_hash($first), jm_mobile_recharge_payload_hash($second));
    }

    public function testChangedPayloadProducesDifferentHash(): void
    {
        $first = ['customer_id'=>10,'plan_id'=>20,'username'=>'customer'];
        $second = ['customer_id'=>10,'plan_id'=>21,'username'=>'customer'];
        self::assertNotSame(jm_mobile_recharge_payload_hash($first), jm_mobile_recharge_payload_hash($second));
    }
}
