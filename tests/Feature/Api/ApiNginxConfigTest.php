<?php

use App\Api\Capability;
use App\Api\CapabilityRegistry;

// Static checks of the nginx config for the REST API (plan 17-19): query strings (health search terms) must not reach the
// access log, and the document upload keeps the same 12m limit as the web upload. No docker needed.

function apiLocationsConf(): string
{
    return file_get_contents(base_path('docker/nginx/snippets/laravel-locations.conf'));
}

it('has an /api/ location without an access log, with the security headers and php handover', function () {
    expect(preg_match('#location \^~ /api/ \{(.*?)\n\}#s', apiLocationsConf(), $m))->toBe(1);

    expect($m[1])->toContain('access_log off;')
        ->and($m[1])->toContain('include /etc/nginx/snippets/security-headers.conf;')
        ->and($m[1])->toContain('include /etc/nginx/snippets/fastcgi-app.conf;')
        ->and($m[1])->not->toContain('security-headers-shared-link');
});

it('gives the API document upload a 12m limit and no access log', function () {
    expect(preg_match('#location ~ "\^/api/v1/health/people/\[0-9a-f-\]\{36\}/documents\$" \{(.*?)\n    \}#s', apiLocationsConf(), $m))->toBe(1);

    expect($m[1])->toContain('client_max_body_size 12m;')
        ->and($m[1])->toContain('access_log off;')
        ->and($m[1])->toContain('include /etc/nginx/snippets/security-headers.conf;')
        ->and($m[1])->toContain('include /etc/nginx/snippets/fastcgi-app.conf;');
});

it('matches the real API upload URI with the nested regex', function () {
    expect(preg_match('#^/api/v1/health/people/[0-9a-f-]{36}/documents$#', '/api/v1/health/people/'.fake()->uuid().'/documents'))->toBe(1);
});

it('writes no query string or credential in any nginx log format', function () {
    $all = '';
    foreach (array_merge(glob(base_path('docker/nginx/templates/*')), glob(base_path('docker/nginx/snippets/*'))) as $f) {
        $all .= file_get_contents($f);
    }
    expect($all)->not->toContain('log_format')->and($all)->not->toContain('http_authorization');

    $fpm = file_get_contents(base_path('docker/app/php-fpm-access.conf'));
    $format = collect(explode("\n", $fpm))->first(fn ($l) => str_starts_with(trim($l), 'access.format'));
    foreach (['%r', '%q', '%Q'] as $bad) {
        expect($format)->not->toContain($bad);
    }
});

it('asserts the /api/ location in the nginx template check script', function () {
    $script = file_get_contents(base_path('scripts/check-nginx-template.sh'));

    expect($script)->toContain('/api/ location')->and($script)->toContain('API document upload');
});

/** @return list<array{regex: string, limit: int}> the nested locations of the /api/ block */
function apiNestedLocations(): array
{
    preg_match('#location \^~ /api/ \{(.*?)\n\}#s', apiLocationsConf(), $block);
    preg_match_all('#location ~ "?(\^/api/[^\s"]+)"? \{(.*?)\n    \}#s', $block[1], $all, PREG_SET_ORDER);

    return array_map(fn ($m) => [
        'regex' => $m[1],
        'limit' => preg_match('#client_max_body_size (\d+)m;#', $m[2], $l) ? (int) $l[1] : 1,
        'body' => $m[2],
    ], $all);
}

/** @return list<int> limits (in m) of the nested locations matching the path */
function apiUploadLimitsFor(string $path): array
{
    $limits = [];
    foreach (apiNestedLocations() as $location) {
        if (preg_match('#'.str_replace('#', '\#', $location['regex']).'#', $path) === 1) {
            $limits[] = $location['limit'];
        }
    }

    return $limits;
}

function apiUploadSamplePath(string $path): string
{
    return preg_replace_callback('#\{(\w+)\}#', fn ($m) => in_array($m[1], ['person'], true) ? 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee' : '7', $path);
}

function apiUploadWebLimit(string $path): int
{
    return match (true) {
        str_contains($path, '/finance/') => 3,
        str_contains($path, '/health/') => 12,
        default => 8,
    };
}

/** @return list<Capability> */
function apiUploadCapabilities(): array
{
    return array_values(array_filter(
        (new CapabilityRegistry)->all(),
        fn ($c) => $c->method === 'POST' && (array_key_exists('file', $c->rules) || array_key_exists('image', $c->rules)),
    ));
}

it('gives every registered upload capability a nested /api/ location with a limit equal to the web one', function () {
    $uploads = apiUploadCapabilities();
    expect(count($uploads))->toBeGreaterThanOrEqual(7);

    foreach ($uploads as $c) {
        $path = apiUploadSamplePath($c->path());
        $limits = apiUploadLimitsFor($path);
        expect($limits)->toHaveCount(1, "{$c->name} ($path) must match exactly one nested location")
            ->and($limits[0])->toBeGreaterThanOrEqual(apiUploadWebLimit($path), "{$c->name} limit is below the web limit")
            ->and($limits[0])->toBeLessThanOrEqual(12);
    }
});

it('keeps access logs off in every nested /api/ location', function () {
    foreach (apiNestedLocations() as $location) {
        expect($location['body'])->toContain('access_log off;')
            ->and($location['body'])->toContain('include /etc/nginx/snippets/security-headers.conf;')
            ->and($location['body'])->toContain('include /etc/nginx/snippets/fastcgi-app.conf;');
    }
});

it('finds no location for an upload path that has none (sensitivity)', function () {
    expect(apiUploadLimitsFor('/api/v1/todo/lists/7/attachment'))->toBe([]);
});
