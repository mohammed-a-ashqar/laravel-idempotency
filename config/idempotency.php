<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Enabled
    |--------------------------------------------------------------------------
    | Master switch. When false the middleware passes every request straight
    | through without touching the store.
    */
    'enabled' => env('IDEMPOTENCY_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Header
    |--------------------------------------------------------------------------
    | The request header that carries the client-generated idempotency key.
    | "Idempotency-Key" is the de-facto industry standard (Stripe, PayPal...).
    */
    'header' => 'Idempotency-Key',

    /*
    |--------------------------------------------------------------------------
    | Protected methods
    |--------------------------------------------------------------------------
    | Only unsafe methods are made idempotent. Safe methods (GET, HEAD) are
    | already idempotent by definition and are never intercepted.
    */
    'methods' => ['POST', 'PUT', 'PATCH', 'DELETE'],

    /*
    |--------------------------------------------------------------------------
    | Store
    |--------------------------------------------------------------------------
    | "database" (default) is the strongest guarantee: a UNIQUE constraint on
    | the key is the real race-condition guard. "cache" uses an atomic add()
    | and suits very high throughput where a shared atomic cache is available.
    */
    'store' => env('IDEMPOTENCY_STORE', 'database'),

    'table' => 'idempotency_keys',

    'cache_store' => env('IDEMPOTENCY_CACHE_STORE', null),

    /*
    |--------------------------------------------------------------------------
    | Time to live (seconds)
    |--------------------------------------------------------------------------
    | How long a completed key is remembered and replayed. After this window
    | the same key is treated as a brand new request.
    */
    'ttl' => env('IDEMPOTENCY_TTL', 24 * 60 * 60),

    /*
    |--------------------------------------------------------------------------
    | Cacheable response statuses
    |--------------------------------------------------------------------------
    | Only responses with these status codes are stored and replayed. Server
    | errors (5xx) are deliberately excluded so the client can safely retry a
    | request that failed midway.
    */
    'cache_statuses' => [200, 201, 202, 204, 400, 409, 422],

    /*
    |--------------------------------------------------------------------------
    | Enforce
    |--------------------------------------------------------------------------
    | When true, an unsafe request without an Idempotency-Key is rejected with
    | 400. When false (default) the key is optional and such requests pass
    | through normally.
    */
    'enforce' => env('IDEMPOTENCY_ENFORCE', false),

];
