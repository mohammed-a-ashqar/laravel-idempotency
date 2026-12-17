<?php

namespace Alashqar\Idempotency\Contracts;

use Alashqar\Idempotency\BeginResult;

/**
 * A backend that atomically claims idempotency keys and stores their results.
 */
interface Store
{
    /**
     * Atomically attempt to claim a key for a given request fingerprint.
     *
     * Implementations MUST be race-safe: of N simultaneous calls with the same
     * key, exactly one returns FRESH; the rest return IN_PROGRESS, REPLAY or
     * MISMATCH.
     */
    public function begin(string $key, string $fingerprint): BeginResult;

    /**
     * Persist the final response for a claimed key so it can be replayed.
     *
     * @param  array<string, string|null>  $headers
     */
    public function complete(string $key, int $status, array $headers, string $body): void;

    /**
     * Release a claimed key (e.g. after a failure) so the client may retry.
     */
    public function forget(string $key): void;

    /**
     * Delete every expired key and return how many were removed.
     *
     * Self-expiring stores (e.g. cache) may return 0.
     */
    public function prune(): int;
}
