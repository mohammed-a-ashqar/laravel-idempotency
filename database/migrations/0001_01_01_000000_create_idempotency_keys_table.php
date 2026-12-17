<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(config('idempotency.table', 'idempotency_keys'), function (Blueprint $table) {
            $table->id();
            // The UNIQUE constraint here is the real concurrency guard:
            // two simultaneous requests with the same key cannot both insert.
            $table->string('key')->unique();
            $table->string('request_fingerprint', 64);
            $table->string('status', 20)->default('processing'); // processing | completed
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->text('response_headers')->nullable();
            $table->longText('response_body')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('idempotency.table', 'idempotency_keys'));
    }
};
