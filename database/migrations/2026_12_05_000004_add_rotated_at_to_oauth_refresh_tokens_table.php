<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // When a refresh token was exchanged: separates a retried refresh (grace window) from a late replay.
        Schema::table('oauth_refresh_tokens', function (Blueprint $table) {
            $table->timestampTz('rotated_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('oauth_refresh_tokens', function (Blueprint $table) {
            $table->dropColumn('rotated_at');
        });
    }

    public function getConnection(): ?string
    {
        return $this->connection ?? config('passport.connection');
    }
};
