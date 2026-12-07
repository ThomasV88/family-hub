<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Per-member permission to connect AI apps over OAuth. Off for everyone until an administrator turns it on.
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('api_access')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('api_access');
        });
    }
};
