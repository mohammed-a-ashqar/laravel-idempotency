# Laravel Idempotency

[![tests](https://github.com/mohammed-a-ashqar/laravel-idempotency/actions/workflows/tests.yml/badge.svg)](https://github.com/mohammed-a-ashqar/laravel-idempotency/actions)
[![Latest Version](https://img.shields.io/packagist/v/alashqar/laravel-idempotency.svg)](https://packagist.org/packages/alashqar/laravel-idempotency)
[![License](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

Make any Laravel endpoint **safe to retry**. One drop-in middleware guarantees
that a repeated request carrying the same `Idempotency-Key` executes **once** and
returns the **original** response — even under concurrent, duplicate calls.

## The problem

A customer taps **Pay** once. The server charges the card. The reply is lost on a
flaky connection, so the client retries automatically.

Result: **two charges**, and nobody made a mistake.

The fix is as simple as an elevator button — press it once or ten times, the
elevator still comes once. The client sends the same unique key with every retry;
the server runs the operation for the first key it sees and replays the stored
result for every repeat.

## What this package guarantees

- **Exactly-once execution** per key for unsafe methods (POST/PUT/PATCH/DELETE).
- **Concurrency-safe** — the real guard is a database `UNIQUE` constraint (or an
  atomic cache `add()`), not an `if` check that two requests can both pass.
- **Correct replays** — the stored status and body are returned verbatim.
- **Payload-mismatch protection** — reusing a key with a different body is `422`,
  never a silently wrong replay.
- **Safe failures** — a crashed request (5xx/exception) releases the key so the
  client can retry.

## Installation

```bash
composer require alashqar/laravel-idempotency
```

Publish and run the migration:

```bash
php artisan vendor:publish --tag=idempotency-migrations
php artisan migrate
```

Optionally publish the config:

```bash
php artisan vendor:publish --tag=idempotency-config
```

## Usage

Apply the `idempotency` middleware to any route that must not run twice:

```php
Route::middleware('idempotency')->post('/payments', [PaymentController::class, 'store']);
```

The client sends a unique key with the request and **the same key on every retry**:

```http
POST /payments HTTP/1.1
Idempotency-Key: 4f1a9c0e-8b2d-4a7e-9c33-2b6a1e8f0d55
Content-Type: application/json

{ "amount": 4200, "currency": "USD" }
```

- **First call** → the controller runs; the response is stored and returned.
- **Any repeat** → the stored response is returned with `Idempotency-Replayed: true`,
  and the controller never runs again.

## How it works

```
Request ──► begin(key, fingerprint)
                │
   ┌────────────┼───────────────────────────────┐
   ▼            ▼               ▼                 ▼
 FRESH      IN_PROGRESS       REPLAY           MISMATCH
   │            │               │                 │
 run the     409 (still      return the        422 (same key,
 handler,    processing)     stored response   different body)
 store it                    verbatim
```

The fingerprint is a SHA-256 of the method, path and body, so the same key with a
different payload is rejected instead of returning the wrong cached response.

## Configuration

| Key              | Default                              | Description                                             |
| ---------------- | ------------------------------------ | ------------------------------------------------------- |
| `enabled`        | `true`                               | Master switch.                                          |
| `header`         | `Idempotency-Key`                    | Request header carrying the key.                        |
| `methods`        | `POST, PUT, PATCH, DELETE`           | Methods made idempotent.                                |
| `store`          | `database`                           | `database` (UNIQUE constraint) or `cache` (atomic add). |
| `ttl`            | `86400`                              | Seconds a completed key is remembered and replayed.     |
| `cache_statuses` | `200,201,202,204,400,409,422`        | Response codes that are stored (5xx is never cached).   |
| `enforce`        | `false`                              | If `true`, an unsafe request without a key is `400`.    |

## Choosing a store

- **`database`** (default) — the strongest guarantee. Two concurrent requests
  with the same key cannot both insert the row, so exactly one wins. Recommended
  for payments and anything money-related.
- **`cache`** — uses an atomic `add()`; ideal for very high throughput on an
  atomic shared cache (Redis, Memcached).

## Pruning expired keys

Completed keys are kept for `ttl` seconds. Remove expired rows with the bundled
command:

```bash
php artisan idempotency:prune
```

Schedule it in `routes/console.php` (or the console kernel):

```php
Schedule::command('idempotency:prune')->daily();
```

The cache store needs no pruning — its entries expire on their own.

## Testing

```bash
composer install
composer test
```

The suite runs on an in-memory SQLite database via Orchestra Testbench and Pest,
and CI covers PHP 8.2/8.3 against Laravel 10 and 11.

## Security

Keys are opaque and never logged. Only the response **status**, **Content-Type**
and **body** are stored. Store a key the client controls; the package treats a
reused key with a different body as a client error rather than replaying a stale
result.

## License

MIT — see [LICENSE](LICENSE).
