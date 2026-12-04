<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // OAuth grants (phase 18) live in the same ledger: no Passport access token row of their own, a client instead.
        // client_id has no foreign key: it is the Passport client uuid and stays readable in the audit trail after the client is gone.
        Schema::table('api_grants', function (Blueprint $table) {
            $table->char('token_id', 80)->nullable()->change();
            $table->uuid('client_id')->nullable();
            $table->index('client_id');
        });

        DB::statement("alter table api_grants add constraint api_grants_kind_columns_check check ((kind <> 'personal' or token_id is not null) and (kind <> 'oauth' or client_id is not null))");
        DB::statement("create unique index api_grants_oauth_active_unique on api_grants (user_id, client_id) where kind = 'oauth' and revoked_at is null");
    }

    public function down(): void
    {
        DB::statement('drop index if exists api_grants_oauth_active_unique');
        DB::statement('alter table api_grants drop constraint if exists api_grants_kind_columns_check');
        DB::statement("delete from api_grants where kind = 'oauth' or token_id is null");

        Schema::table('api_grants', function (Blueprint $table) {
            $table->dropIndex(['client_id']);
            $table->dropColumn('client_id');
            $table->char('token_id', 80)->nullable(false)->change();
        });
    }
};
