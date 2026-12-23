<?php

namespace App\Services\Idempotency;

use App\Exceptions\IdempotencyConflictException;
use App\Exceptions\IdempotencyPayloadMismatchException;
use App\Models\IdempotencyKey;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class IdempotencyService
{
    /**
     * Atomically claims a request key. A claim owns a short lease token, which
     * must be presented when attaching a resource, completing, or releasing it.
     */
    public function claim(
        Request $request,
        string $scope,
        int $leaseSeconds = 120,
        bool $allowLeaseReclaim = true
    ): array {
        $key = trim((string) ($request->header('Idempotency-Key') ?: $request->input('idempotency_key')));
        if ($key === '' || strlen($key) > 191) {
            Log::warning('Idempotency claim rejected because the request key was missing or too long.', [
                'scope' => $scope,
                'has_header_key' => $request->header('Idempotency-Key') !== null,
                'has_body_key' => $request->filled('idempotency_key'),
                'key_length' => strlen($key),
            ]);

            throw ValidationException::withMessages([
                'idempotency_key' => 'We could not safely confirm this request. Please refresh the page and try again.',
            ]);
        }

        $requestHash = hash('sha256', json_encode($request->except(['_token', 'idempotency_key']), JSON_UNESCAPED_SLASHES));
        $now = now();
        $expiresAt = $now->copy()->addSeconds($leaseSeconds);
        $leaseToken = (string) Str::uuid();

        try {
            $record = IdempotencyKey::query()->create([
                'scope' => $scope,
                'key' => $key,
                'request_hash' => $requestHash,
                'status' => 'processing',
                'expires_at' => $expiresAt,
                'lease_token' => $leaseToken,
            ]);

            return $this->acquired($record, $leaseToken);
        } catch (QueryException $exception) {
            if (!$this->isUniqueViolation($exception)) {
                throw $exception;
            }
        }

        $record = IdempotencyKey::query()
            ->where('scope', $scope)
            ->where('key', $key)
            ->firstOrFail();

        if (!hash_equals($record->request_hash, $requestHash)) {
            throw new IdempotencyPayloadMismatchException();
        }

        if ($record->status === 'completed') {
            return [
                'state' => 'completed',
                'record' => $record,
                'lease_token' => null,
            ];
        }

        // A failed request that never created a durable resource can safely be retried.
        if ($record->status === 'failed' && $record->resource_id === null) {
            $claimed = IdempotencyKey::query()
                ->whereKey($record->id)
                ->where('status', 'failed')
                ->whereNull('resource_id')
                ->update([
                    'status' => 'processing',
                    'request_hash' => $requestHash,
                    'response' => null,
                    'expires_at' => $expiresAt,
                    'lease_token' => $leaseToken,
                    'updated_at' => $now,
                ]);

            if ($claimed === 1) {
                $record->refresh();

                return $this->acquired($record, $leaseToken);
            }
        }

        // Lease reclamation is only allowed before any resource was attached.
        // The caller must still lock and verify this lease before mutating stock.
        if ($allowLeaseReclaim
            && $record->status === 'processing'
            && $record->resource_id === null
            && $this->isExpired($record->expires_at, $now)) {
            $claimed = IdempotencyKey::query()
                ->whereKey($record->id)
                ->where('status', 'processing')
                ->whereNull('resource_id')
                ->where('expires_at', '<=', $now)
                ->update([
                    'expires_at' => $expiresAt,
                    'lease_token' => $leaseToken,
                    'updated_at' => $now,
                ]);

            if ($claimed === 1) {
                $record->refresh();

                return $this->acquired($record, $leaseToken);
            }
        }

        throw new IdempotencyConflictException(
            $scope,
            $key,
            $record->resource_id ? (int) $record->resource_id : null
        );
    }

    public function attachResource(IdempotencyKey $record, string $leaseToken, int $resourceId): bool
    {
        return IdempotencyKey::query()
            ->whereKey($record->id)
            ->where('status', 'processing')
            ->where('lease_token', $leaseToken)
            ->whereNull('resource_id')
            ->update([
                'resource_id' => $resourceId,
                'updated_at' => now(),
            ]) === 1;
    }

    public function complete(IdempotencyKey $record, string $leaseToken, int $resourceId, array $response): bool
    {
        return IdempotencyKey::query()
            ->whereKey($record->id)
            ->where('status', 'processing')
            ->where('lease_token', $leaseToken)
            ->where(function ($query) use ($resourceId) {
                $query->whereNull('resource_id')
                    ->orWhere('resource_id', $resourceId);
            })
            ->update([
                'status' => 'completed',
                'resource_id' => $resourceId,
                'response' => $response,
                'expires_at' => null,
                'lease_token' => null,
                'updated_at' => now(),
            ]) === 1;
    }

    public function releaseWithoutResource(IdempotencyKey $record, string $leaseToken): bool
    {
        return IdempotencyKey::query()
            ->whereKey($record->id)
            ->where('status', 'processing')
            ->where('lease_token', $leaseToken)
            ->whereNull('resource_id')
            ->update([
                'status' => 'failed',
                'expires_at' => null,
                'lease_token' => null,
                'updated_at' => now(),
            ]) === 1;
    }

    private function acquired(IdempotencyKey $record, string $leaseToken): array
    {
        return [
            'state' => 'acquired',
            'record' => $record,
            'lease_token' => $leaseToken,
        ];
    }

    private function isExpired(?Carbon $expiresAt, Carbon $now): bool
    {
        return $expiresAt !== null && $expiresAt->lte($now);
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? '');
        $driverCode = (string) ($exception->errorInfo[1] ?? '');

        return in_array($sqlState, ['23000', '23505'], true)
            || in_array($driverCode, ['1062', '19'], true);
    }
}
