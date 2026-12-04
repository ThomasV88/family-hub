<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Stored results of write capabilities, per grant and capability, for 24 hours. `response` is encrypted (finance data).
        Schema::create('api_idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_grant_id')->constrained('api_grants')->cascadeOnDelete();
            $table->string('capability', 64);
            $table->string('key', 80);
            $table->char('request_hash', 64);
            $table->unsignedSmallInteger('status')->nullable();
            $table->text('response')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['api_grant_id', 'capability', 'key']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_idempotency_keys');
    }
};
