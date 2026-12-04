<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Our own registry of OAuth clients: the consent screen shows display_name from OUR config, never the client-supplied name.
        Schema::create('oauth_client_profiles', function (Blueprint $table) {
            $table->uuid('client_id')->primary();
            $table->foreign('client_id')->references('id')->on('oauth_clients')->cascadeOnDelete();
            $table->string('platform', 20);
            $table->string('display_name', 60);
            $table->string('source', 10);
            $table->string('redirect_host', 255);
            $table->timestampTz('registered_at');
            $table->timestampTz('last_consent_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('oauth_client_profiles');
    }
};
