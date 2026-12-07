<?php

namespace App\Console\Commands;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Oauth\ClientRegistry;
use App\Oauth\RedirectAllowlist;
use Illuminate\Console\Command;

class OauthClientCreateCommand extends Command
{
    protected $signature = 'oauth:client:create {platform : chatgpt|claude|local|other} {redirect_uri* : exact redirect URI} {--name= : display name, only for platform other}';

    protected $description = 'Pre-register a public OAuth client (use when dynamic registration is switched off)';

    public function handle(ClientRegistry $registry, RedirectAllowlist $allowlist, AuditLogger $audit): int
    {
        $platform = (string) $this->argument('platform');
        $uris = array_values((array) $this->argument('redirect_uri'));
        $name = $this->option('name');

        if (! in_array($platform, ['chatgpt', 'claude', 'local', 'other'], true)) {
            $this->error('Platform must be chatgpt, claude, local or other.');

            return self::FAILURE;
        }
        if ($platform === 'other' ? (! is_string($name) || trim($name) === '') : $name !== null) {
            $this->error($platform === 'other' ? 'Platform other needs --name.' : '--name is only allowed for platform other.');

            return self::FAILURE;
        }
        if (count($uris) > (int) config('oauth.dcr.max_redirect_uris')) {
            $this->error('Too many redirect URIs.');

            return self::FAILURE;
        }

        foreach ($uris as $uri) {
            $ok = $platform === 'other' ? $this->validOther($uri) : $allowlist->platformFor($uri) === $platform;
            if (! $ok) {
                $this->error('A redirect URI is not allowed for this platform.');

                return self::FAILURE;
            }
        }

        $client = $registry->register($platform, $uris, 'manual', $platform === 'other' ? trim((string) $name) : null);
        $audit->record(AuditEvent::OauthClientRegistered, null, ['client' => (string) $client->getKey(), 'platform' => $platform, 'source' => 'manual']);

        $this->line((string) $client->getKey());

        return self::SUCCESS;
    }

    private function validOther(string $uri): bool
    {
        if (strlen($uri) > 512 || preg_match('/[^\x21-\x7e]/', $uri) === 1 || str_contains($uri, '#')) {
            return false;
        }
        $p = parse_url($uri);

        return $p !== false && ($p['scheme'] ?? '') === 'https' && ($p['host'] ?? '') !== '' && ! isset($p['user']) && ! isset($p['pass']);
    }
}
