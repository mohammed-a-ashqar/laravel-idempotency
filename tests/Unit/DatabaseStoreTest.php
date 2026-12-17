<?php

use Alashqar\Idempotency\Outcome;
use Alashqar\Idempotency\Stores\DatabaseStore;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->store = new DatabaseStore('idempotency_keys', 3600);
});

it('claims a key once and reports in-progress on the second attempt', function () {
    expect($this->store->begin('key-aaaaaaaa', 'fp')->outcome)->toBe(Outcome::FRESH);
    expect($this->store->begin('key-aaaaaaaa', 'fp')->outcome)->toBe(Outcome::IN_PROGRESS);
});

it('replays the stored response after completion', function () {
    $key = 'key-bbbbbbbb';
    $this->store->begin($key, 'fp');
    $this->store->complete($key, 201, ['Content-Type' => 'application/json'], '{"ok":true}');

    $result = $this->store->begin($key, 'fp');

    expect($result->outcome)->toBe(Outcome::REPLAY)
        ->and($result->status)->toBe(201)
        ->and($result->body)->toBe('{"ok":true}');
});

it('detects a fingerprint mismatch', function () {
    $key = 'key-cccccccc';
    $this->store->begin($key, 'fingerprint-A');

    expect($this->store->begin($key, 'fingerprint-B')->outcome)->toBe(Outcome::MISMATCH);
});

it('releases a key with forget so it can be claimed again', function () {
    $key = 'key-dddddddd';
    $this->store->begin($key, 'fp');
    $this->store->forget($key);

    expect($this->store->begin($key, 'fp')->outcome)->toBe(Outcome::FRESH);
});

it('prunes only expired keys', function () {
    DB::table('idempotency_keys')->insert([
        'key' => 'expired-key',
        'request_fingerprint' => 'fp',
        'status' => 'completed',
        'created_at' => Carbon::now()->subDay(),
        'updated_at' => Carbon::now()->subDay(),
        'expires_at' => Carbon::now()->subHour(),
    ]);
    $this->store->begin('live-key-xx', 'fp'); // expires in the future

    expect($this->store->prune())->toBe(1);
    expect($this->store->begin('live-key-xx', 'fp')->outcome)->toBe(Outcome::IN_PROGRESS);
});
