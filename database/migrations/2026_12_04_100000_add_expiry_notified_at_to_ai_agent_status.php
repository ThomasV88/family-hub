<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marks that the admins were already e-mailed about the current login expiry of an agent (one mail per expiry
 * episode, issue #34). A timestamp only, reset to null once the login reads as logged in again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_agent_status', function (Blueprint $table) {
            $table->timestampTz('expiry_notified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ai_agent_status', function (Blueprint $table) {
            $table->dropColumn('expiry_notified_at');
        });
    }
};
