<?php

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
