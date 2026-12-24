<?php

namespace Tests\Feature;

use App\Exceptions\IdempotencyConflictException;
use App\Exceptions\IdempotencyPayloadMismatchException;
use App\Models\IdempotencyKey;
use App\Services\Idempotency\IdempotencyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class IdempotencyLeaseTest extends TestCase
{
    use RefreshDatabase;

    private function request(string $key, array $payload = []): Request
    {
        return Request::create('/test-idempotency', 'POST', array_merge([
            'idempotency_key' => $key,
            'cart_items' => [['product_id' => 1, 'quantity' => 1]],
        ], $payload));
    }

    public function test_duplicate_processing_key_returns_conflict_without_creating_another_record(): void
    {
        $service = app(IdempotencyService::class);
        $first = $service->claim($this->request('same-key'), 'pos:staff:4');

        try {
            $service->claim($this->request('same-key'), 'pos:staff:4');
            $this->fail('Expected an in-flight duplicate request to conflict.');
        } catch (IdempotencyConflictException $exception) {
            $this->assertNull($exception->resourceId);
        }

        $this->assertSame(1, IdempotencyKey::count());
        $this->assertSame('processing', $first['record']->fresh()->status);
    }

    public function test_key_cannot_be_reused_for_a_different_payload(): void
    {
        $service = app(IdempotencyService::class);
        $service->claim($this->request('payload-key'), 'pos:staff:4');

        $this->expectException(IdempotencyPayloadMismatchException::class);
        $service->claim($this->request('payload-key', ['cart_items' => [['product_id' => 1, 'quantity' => 2]]]), 'pos:staff:4');
    }

    public function test_failed_key_without_resource_is_reclaimed_with_a_new_lease_token(): void
    {
        $service = app(IdempotencyService::class);
        $first = $service->claim($this->request('retry-key'), 'pos:staff:4');
        $this->assertTrue($service->releaseWithoutResource($first['record'], $first['lease_token']));

        $retry = $service->claim($this->request('retry-key'), 'pos:staff:4');

        $this->assertSame('acquired', $retry['state']);
        $this->assertNotSame($first['lease_token'], $retry['lease_token']);
        $this->assertSame('processing', $retry['record']->status);
    }

    public function test_expired_unattached_lease_can_be_reclaimed_and_fences_the_old_worker(): void
    {
        $service = app(IdempotencyService::class);
        $first = $service->claim($this->request('stale-key'), 'pos:staff:4');
        $first['record']->update(['expires_at' => now()->subSecond()]);

        $retry = $service->claim($this->request('stale-key'), 'pos:staff:4', 120, true);

        $this->assertSame('acquired', $retry['state']);
        $this->assertNotSame($first['lease_token'], $retry['lease_token']);
        $this->assertFalse($service->complete($first['record'], $first['lease_token'], 71, ['reference_no' => 'STALE']));
        $this->assertSame($retry['lease_token'], $retry['record']->fresh()->lease_token);
    }

    public function test_attached_resource_blocks_lease_reclaim_and_cross_sale_completion(): void
    {
        $service = app(IdempotencyService::class);
        $claim = $service->claim($this->request('resource-key'), 'checkout:customer:4', 120, false);
        $this->assertTrue($service->attachResource($claim['record'], $claim['lease_token'], 19));
        $claim['record']->update(['expires_at' => now()->subMinute()]);

        $this->assertFalse($service->complete($claim['record'], $claim['lease_token'], 20, ['reference' => 'wrong-sale']));

        try {
            $service->claim($this->request('resource-key'), 'checkout:customer:4', 120, true);
            $this->fail('Expected an attached checkout resource to block lease reclaim.');
        } catch (IdempotencyConflictException $exception) {
            $this->assertSame(19, $exception->resourceId);
        }
    }
}
