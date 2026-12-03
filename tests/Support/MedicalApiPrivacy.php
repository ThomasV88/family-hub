<?php

namespace Tests\Support;

use App\Access\Module;
use App\Api\Capability;
use App\Api\CapabilityRegistry;
use App\Models\User;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The medical leak scenarios (MedicalPrivacy: scenario, area seeds, normalise, scannable) replayed with real bearer
 * tokens. The class only reads the registry, so every Health capability a later plan registers is picked up the moment it
 * exists: a read capability by readCapabilities()/capture(), any capability with route parameters by hiddenIdProbe().
 * A route parameter nobody provides makes urls() and the probe throw, so a new capability without providers fails loudly.
 * Later plans add providers with extend() and query variants with variants(); MedicalPrivacy itself is not edited.
 */
final class MedicalApiPrivacy
{
    /** Scopes of a holder who may do everything health: used for the probes so a scope can never be the reason for a 404. */
    public const ALL_SCOPES = ['health:read', 'health:write', 'health:documents', 'delete'];

    /** @var array<string, array{0: callable(array): string, 1: callable(array): string}> param => [visible, hidden] */
    private static array $providers = [];

    /** @var array<string, callable(array): list<array<string, string>>> capability => query variants */
    private static array $variants = [];

    /** Registers the visible and the hidden value of a route parameter (ctx is the MedicalPrivacy scenario context). */
    public static function extend(string $param, callable $visible, callable $hidden): void
    {
        self::$providers[$param] = [$visible, $hidden];
    }

    /** Registers extra query strings (name => value) a read capability is also captured with. */
    public static function variants(string $capability, callable $queries): void
    {
        self::$variants[$capability] = $queries;
    }

    /** @return array<string, array{0: callable(array): string, 1: callable(array): string}> */
    private static function providers(): array
    {
        return self::$providers + [
            'person' => [fn (array $c) => (string) $c['person']->getKey(), fn (array $c) => (string) $c['hidden']['person']],
            'visit' => [fn (array $c) => $c['visit'], fn (array $c) => $c['hidden']['visit']],
            'allergy' => [fn (array $c) => $c['allergy'], fn (array $c) => $c['hidden']['allergy']],
            'medication' => [fn (array $c) => $c['medication'], fn (array $c) => $c['hidden']['medication']],
            'vaccination' => [fn (array $c) => $c['vaccination'], fn (array $c) => $c['hidden']['vaccination']],
            'record' => [fn (array $c) => $c['archived_visit'], fn (array $c) => $c['hidden']['archived_visit']],
        ];
    }

    /** @return list<Capability> */
    private static function healthCapabilities(): array
    {
        return array_values(array_filter(
            app(CapabilityRegistry::class)->all(),
            fn (Capability $c) => $c->module === Module::Health,
        ));
    }

    /** @return list<string> every read-only Health capability of the registry */
    public static function readCapabilities(): array
    {
        return array_values(array_map(
            fn (Capability $c) => $c->name,
            array_filter(self::healthCapabilities(), fn (Capability $c) => $c->readOnly),
        ));
    }

    /** @return list<string> every Health capability that has route parameters (reads and writes) */
    public static function idCapabilities(): array
    {
        return array_values(array_map(
            fn (Capability $c) => $c->name,
            array_filter(self::healthCapabilities(), fn (Capability $c) => $c->params !== []),
        ));
    }

    /**
     * The URI with every parameter replaced by its visible value, except the ones in $override (param => value).
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<string, string>  $override
     */
    public static function url(Capability $cap, array $ctx, array $override = []): string
    {
        $uri = $cap->uri;
        foreach (array_keys($cap->params) as $param) {
            $provider = self::providers()[$param] ?? throw new RuntimeException("No medical API privacy provider for parameter {{$param}} of capability {$cap->name}");
            $uri = str_replace('{'.$param.'}', $override[$param] ?? $provider[0]($ctx), $uri);
        }

        return '/api/v1/'.$uri;
    }

    /**
     * Every read URL plus its query variants.
     *
     * @param  array<string, mixed>  $ctx
     * @return list<string>
     */
    public static function readUrls(array $ctx): array
    {
        $urls = [];
        foreach (self::healthCapabilities() as $cap) {
            if (! $cap->readOnly) {
                continue;
            }
            $url = self::url($cap, $ctx);
            $urls[] = $url;
            foreach ((self::$variants[$cap->name] ?? fn () => [])($ctx) as $query) {
                $urls[] = $url.'?'.http_build_query($query);
            }
        }

        return $urls;
    }

    /**
     * Calls every read capability as $viewer with a real token and returns the normalised responses by URL.
     *
     * @param  array<string, mixed>  $ctx
     * @param  list<string>  $scopes
     * @return array<string, string>
     */
    public static function capture(object $test, User $viewer, array $ctx, array $scopes = ['health:read']): array
    {
        $out = [];
        foreach (self::readUrls($ctx) as $url) {
            self::fresh();
            $out['api '.$url] = MedicalPrivacy::normalise($test->getJson($url, ApiActor::headers($viewer, $scopes)));
        }

        return $out;
    }

    /**
     * For every Health capability with route parameters and every hidden-capable parameter, the same call once with the
     * hidden value and once with a random uuid, everything else visible. Writes carry the web parity payload.
     *
     * @param  array<string, mixed>  $ctx
     * @param  list<string>  $scopes
     * @return list<array{label: string, hidden: string, random: string}>
     */
    public static function hiddenIdProbe(object $test, User $viewer, array $ctx, array $scopes = self::ALL_SCOPES): array
    {
        $out = [];
        foreach (self::healthCapabilities() as $cap) {
            if ($cap->params === []) {
                continue;
            }
            $payload = self::payload($cap, $ctx);
            foreach (array_keys($cap->params) as $param) {
                $hiddenValues = [self::providers()[$param][1]($ctx)];
                if ($param === 'person' && isset($ctx['hidden']['own_off'])) {
                    $hiddenValues[] = (string) $ctx['hidden']['own_off'];
                }
                foreach ($hiddenValues as $hiddenValue) {
                    $send = function (string $value) use ($test, $viewer, $cap, $ctx, $param, $payload, $scopes): string {
                        self::fresh();
                        $r = $test->json($cap->method, self::url($cap, $ctx, [$param => $value]), $payload, ApiActor::headers($viewer, $scopes));

                        return $r->getStatusCode()."\n".$r->getContent();
                    };
                    $out[] = ['label' => "{$cap->name} {{$param}}", 'hidden' => $send($hiddenValue), 'random' => $send((string) Str::uuid7())];
                }
            }
        }

        return $out;
    }

    /** @param  array<string, mixed>  $ctx @return array<string, mixed> */
    private static function payload(Capability $cap, array $ctx): array
    {
        if ($cap->method === 'GET') {
            return [];
        }
        $payload = $cap->covers === [] ? [] : MedicalPrivacy::payload($cap->covers[0], $ctx);
        if (array_key_exists('type', $cap->rules)) {
            $payload['type'] = 'visit';
        }

        return $payload;
    }

    /** Drops the cached guard, the scoped ApiContext and the throttle counters between tokens. */
    public static function fresh(): void
    {
        app('auth')->forgetGuards();
        app()->forgetScopedInstances();
        app('cache')->store()->flush();
    }
}
