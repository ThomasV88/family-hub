<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Only the SHA-256 hash of the token is stored; the plaintext URL is shown once to the owner.
        Schema::create('shopping_share_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('list_id')->constrained('shopping_lists')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->string('name', 60);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('last_used_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();

            $table->index('list_id');
        });

        Schema::table('shopping_lists', function (Blueprint $table) {
            $table->foreignId('shopper_link_id')->nullable()->constrained('shopping_share_links')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('shopping_lists', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shopper_link_id');
        });
        Schema::dropIfExists('shopping_share_links');
    }
};
