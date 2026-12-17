<?php

namespace Alashqar\Idempotency\Stores;

use Alashqar\Idempotency\BeginResult;
use Alashqar\Idempotency\Contracts\Store;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Cache-backed store. Uses the atomic add() operation as the race guard:
 * only the first caller for a key succeeds. Best with an atomic shared cache
 * (Redis, Memcached). Keys are evicted after the TTL.
 */
class CacheStore implements Store
{
    public function __construct(
        private readonly Cache $cache,
        private readonly string $prefix,
        private readonly int $ttl,
    ) {
    }

    private function key(string $key): string
    {
        return $this->prefix.$key;
    }

    public function begin(string $key, string $fingerprint): BeginResult
    {
        $claimed = $this->cache->add(
            $this->key($key),
            json_encode(['status' => 'processing', 'fp' => $fingerprint]),
            $this->ttl,
        );

        if ($claimed) {
            return BeginResult::fresh();
        }

        $data = json_decode((string) $this->cache->get($this->key($key)), true);

        if (! is_array($data)) {
            return BeginResult::fresh();
        }

        if (! hash_equals((string) ($data['fp'] ?? ''), $fingerprint)) {
            return BeginResult::mismatch();
        }

        if (($data['status'] ?? '') === 'completed') {
            $response = $data['response'];

            return BeginResult::replay(
                (int) $response['status'],
                (array) $response['headers'],
                (string) $response['body'],
            );
        }

        return BeginResult::inProgress();
    }

    public function complete(string $key, int $status, array $headers, string $body): void
    {
        $data = json_decode((string) $this->cache->get($this->key($key)), true) ?: [];
        $data['status'] = 'completed';
        $data['response'] = ['status' => $status, 'headers' => $headers, 'body' => $body];

        $this->cache->put($this->key($key), json_encode($data), $this->ttl);
    }

    public function forget(string $key): void
    {
        $this->cache->forget($this->key($key));
    }

    public function prune(): int
    {
        // Cache entries expire on their own via their TTL.
        return 0;
    }
}
