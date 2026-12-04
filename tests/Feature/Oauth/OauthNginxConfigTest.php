<?php

// Static checks of the nginx config for MCP and OAuth (plan 18-03): codes, tokens and state must not reach the access log.

function oauthLocationsConf(): string
{
    return file_get_contents(base_path('docker/nginx/snippets/laravel-locations.conf'));
}

it('has one access-log-free PHP location each for /mcp, /oauth/ and /.well-known/', function (string $header) {
    $conf = oauthLocationsConf();
    expect(substr_count($conf, $header.' {'))->toBe(1);

    expect(preg_match('#'.preg_quote($header, '#').' \{(.*?)\n\}#s', $conf, $m))->toBe(1);
    expect($m[1])->toContain('access_log off;')
        ->and($m[1])->toContain('include /etc/nginx/snippets/security-headers.conf;')
        ->and($m[1])->toContain('include /etc/nginx/snippets/fastcgi-app.conf;')
        ->and($m[1])->not->toContain('security-headers-shared-link')
        ->and($m[1])->not->toContain('rewrite')
        ->and($m[1])->not->toContain('proxy_cache');
})->with(['location = /mcp', 'location ^~ /oauth/', 'location ^~ /.well-known/']);

it('keeps the dotfile deny except well-known and the /api/ block', function () {
    $conf = oauthLocationsConf();

    expect($conf)->toContain('location ~ /\.(?!well-known) {')
        ->and($conf)->toContain('location ^~ /api/ {');
});

it('asserts the new locations in the nginx template check script', function () {
    $script = file_get_contents(base_path('scripts/check-nginx-template.sh'));

    expect($script)->toContain('location = /mcp')->and($script)->toContain('/oauth/')->and($script)->toContain('/.well-known/');
});
