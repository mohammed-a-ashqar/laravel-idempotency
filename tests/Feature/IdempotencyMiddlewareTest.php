<?php

use Illuminate\Support\Facades\Route;

/**
 * A fresh counter and two routes guarded by the middleware are registered
 * before each test. The counter proves whether the handler ran or was replayed.
 */
beforeEach(function () {
    cache()->forget('hits');

    Route::middleware('idempotency')->post('/charge', function () {
        $n = cache()->increment('hits');

        return response()->json(['charge_id' => 'ch_'.$n], 201);
    });

    Route::middleware('idempotency')->post('/boom', function () {
        cache()->increment('hits');

        return response()->json(['message' => 'boom'], 500);
    });
});

function idemKey(string $suffix): string
{
    return 'idem-'.str_pad($suffix, 12, '0');
}

it('executes once and replays the stored response for a repeated key', function () {
    $key = idemKey('a');

    $first = $this->withHeader('Idempotency-Key', $key)->postJson('/charge', ['amount' => 100]);
    $second = $this->withHeader('Idempotency-Key', $key)->postJson('/charge', ['amount' => 100]);

    $first->assertCreated();
    $second->assertCreated()->assertHeader('Idempotency-Replayed', 'true');

    expect($second->json('charge_id'))->toBe($first->json('charge_id'));
    expect(cache()->get('hits'))->toBe(1);
});

it('executes again for a different key', function () {
    $this->withHeader('Idempotency-Key', idemKey('b'))->postJson('/charge', ['amount' => 100]);
    $this->withHeader('Idempotency-Key', idemKey('c'))->postJson('/charge', ['amount' => 100]);

    expect(cache()->get('hits'))->toBe(2);
});

it('rejects a reused key carrying a different payload', function () {
    $key = idemKey('d');

    $this->withHeader('Idempotency-Key', $key)->postJson('/charge', ['amount' => 100])->assertCreated();
    $this->withHeader('Idempotency-Key', $key)->postJson('/charge', ['amount' => 999])->assertStatus(422);
});

it('passes through unsafe requests that carry no key', function () {
    $this->postJson('/charge', ['amount' => 100])->assertCreated();
    $this->postJson('/charge', ['amount' => 100])->assertCreated();

    expect(cache()->get('hits'))->toBe(2);
});

it('does not cache server errors so the client can safely retry', function () {
    $key = idemKey('e');

    $this->withHeader('Idempotency-Key', $key)->postJson('/boom')->assertStatus(500);
    $this->withHeader('Idempotency-Key', $key)->postJson('/boom')->assertStatus(500);

    // Ran both times — the failed attempt was not replayed.
    expect(cache()->get('hits'))->toBe(2);
});

it('rejects a key shorter than the minimum length', function () {
    $this->withHeader('Idempotency-Key', 'short')->postJson('/charge', ['amount' => 100])->assertStatus(400);
});
