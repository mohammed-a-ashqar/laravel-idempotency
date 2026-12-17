<?php

namespace Alashqar\Idempotency\Console;

use Alashqar\Idempotency\Contracts\Store;
use Illuminate\Console\Command;

class PruneIdempotencyKeys extends Command
{
    protected $signature = 'idempotency:prune';

    protected $description = 'Delete expired idempotency keys.';

    public function handle(Store $store): int
    {
        $deleted = $store->prune();

        $this->info("Pruned {$deleted} expired idempotency key(s).");

        return self::SUCCESS;
    }
}
