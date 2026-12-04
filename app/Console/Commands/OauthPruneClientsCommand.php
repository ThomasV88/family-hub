<?php

namespace App\Console\Commands;

use App\Oauth\ClientRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class OauthPruneClientsCommand extends Command
{
    protected $signature = 'oauth:prune-clients';

    protected $description = 'Delete dynamically registered OAuth clients that never completed consent';

    public function handle(): int
    {
        $old = now()->subMinutes((int) config('oauth.dcr.prune_pending_minutes'));
        $grace = now()->subMinutes((int) config('oauth.dcr.pending_grace_minutes'));
        // Never younger than the grace period, whatever the configured prune age.
        $cutoff = $old->lt($grace) ? $old : $grace;

        $ids = ClientRegistry::pending()->where('registered_at', '<', $cutoff)->pluck('client_id')->all();
        $count = 0;
        foreach (array_chunk($ids, 200) as $chunk) {
            DB::transaction(function () use ($chunk, &$count) {
                DB::table('oauth_auth_codes')->whereIn('client_id', $chunk)->delete();
                $count += DB::table('oauth_clients')->whereIn('id', $chunk)->delete(); // the profile cascades
            });
        }

        $this->line((string) $count);

        return self::SUCCESS;
    }
}
