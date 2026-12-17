<?php

namespace Alashqar\Idempotency\Stores;

use Alashqar\Idempotency\BeginResult;
use Alashqar\Idempotency\Contracts\Store;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Database-backed store. The UNIQUE constraint on `key` is the race guard:
 * two concurrent requests with the same key cannot both insert the row, so
 * exactly one wins (FRESH) and the loser reads the winner's row.
 */
class DatabaseStore implements Store
{
    public function __construct(
        private readonly string $table,
        private readonly int $ttl,
    ) {
    }

    private function query(): Builder
    {
        return DB::table($this->table);
    }

    public function begin(string $key, string $fingerprint): BeginResult
    {
        $now = Carbon::now();

        try {
            $this->query()->insert([
                'key' => $key,
                'request_fingerprint' => $fingerprint,
                'status' => 'processing',
                'created_at' => $now,
                'updated_at' => $now,
                'expires_at' => $now->copy()->addSeconds($this->ttl),
            ]);

            return BeginResult::fresh();
        } catch (QueryException $e) {
            if (! $this->isUniqueViolation($e)) {
                throw $e;
            }
        }

        $row = $this->query()->where('key', $key)->first();

        // Vanished between the failed insert and this read (e.g. cleaned up).
        if ($row === null) {
            return $this->begin($key, $fingerprint);
        }

        // Expired: recycle the slot as a brand new request.
        if ($row->expires_at !== null && Carbon::parse($row->expires_at)->isPast()) {
            $this->query()->where('key', $key)->delete();

            return $this->begin($key, $fingerprint);
        }

        // Same key, different request body = client error.
        if (! hash_equals((string) $row->request_fingerprint, $fingerprint)) {
            return BeginResult::mismatch();
        }

        if ($row->status === 'completed') {
            return BeginResult::replay(
                (int) $row->response_status,
                json_decode($row->response_headers ?? '[]', true) ?: [],
                (string) $row->response_body,
            );
        }

        return BeginResult::inProgress();
    }

    public function complete(string $key, int $status, array $headers, string $body): void
    {
        $this->query()->where('key', $key)->update([
            'status' => 'completed',
            'response_status' => $status,
            'response_headers' => json_encode($headers),
            'response_body' => $body,
            'updated_at' => Carbon::now(),
        ]);
    }

    public function forget(string $key): void
    {
        $this->query()->where('key', $key)->delete();
    }

    public function prune(): int
    {
        return $this->query()
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', Carbon::now())
            ->delete();
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        // SQLSTATE 23000 = integrity constraint violation (MySQL, SQLite, PgSQL).
        return (string) $e->getCode() === '23000';
    }
}
