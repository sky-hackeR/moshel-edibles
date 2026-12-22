<?php

namespace App\Services\Idempotency;

use App\Models\IdempotencyKey;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class IdempotencyService
{
    public function claim(Request $request, string $scope): IdempotencyKey
    {
        $key = trim((string) ($request->header('Idempotency-Key') ?: $request->input('idempotency_key')));
        if ($key === '' || strlen($key) > 191) {
            throw ValidationException::withMessages(['idempotency_key' => 'A valid idempotency key is required.']);
        }

        $hash = hash('sha256', json_encode($request->except(['_token', 'idempotency_key']), JSON_UNESCAPED_SLASHES));
        $record = IdempotencyKey::firstOrCreate(
            ['scope' => $scope, 'key' => $key],
            ['request_hash' => $hash, 'status' => 'processing']
        );

        if ($record->wasRecentlyCreated) {
            return $record;
        }

        if (!hash_equals($record->request_hash, $hash)) {
            throw ValidationException::withMessages(['idempotency_key' => 'This key has already been used for a different request.']);
        }

        if ($record->status === 'completed') {
            return $record;
        }

        if ($record->status === 'failed') {
            $record->update(['request_hash' => $hash, 'status' => 'processing', 'resource_id' => null, 'response' => null]);
            return $record;
        }

        throw ValidationException::withMessages(['idempotency_key' => 'This request is already being processed.']);
    }

    public function fail(IdempotencyKey $record): void
    {
        $record->update(['status' => 'failed']);
    }

    public function complete(IdempotencyKey $record, int $resourceId, array $response): void
    {
        $record->update(['status' => 'completed', 'resource_id' => $resourceId, 'response' => $response]);
    }
}
