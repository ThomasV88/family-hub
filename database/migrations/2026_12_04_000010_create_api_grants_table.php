<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The ledger of API tokens. Holds ids, the chosen scopes and times only: the token itself is never stored here.
        // token_id points at Passport's oauth_access_tokens row; no foreign key because passport:purge deletes those rows.
        Schema::create('api_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->char('token_id', 80)->unique();
            $table->string('kind', 20)->default('personal');
            $table->string('name', 60);
            $table->jsonb('scopes');
            $table->string('lifetime', 20);
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('last_used_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->foreignId('revoked_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index('user_id');
            $table->index('revoked_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_grants');
    }
};
