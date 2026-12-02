<?php

// Static checks of the log hardening for public shopping links (issue 31): the secret token travels in the URL path, so neither
// nginx nor php-fpm may write that path to an access log. No docker needed.

it('has an nginx location for /s/ without an access log and with the security headers', function () {
    $conf = file_get_contents(base_path('docker/nginx/snippets/laravel-locations.conf'));

    expect(preg_match('#location ~ \^/s/\[A-Za-z0-9_-\]\+\(/\.\*\)\?\$ \{(.*?)\n\}#s', $conf, $m))->toBe(1);
    expect($m[1])->toContain('access_log off;')
        ->and($m[1])->toContain('include /etc/nginx/snippets/security-headers-shared-link.conf;')
        ->and($m[1])->toContain('include /etc/nginx/snippets/fastcgi-app.conf;');
});

it('configures the php-fpm access format without the request URI', function () {
    $conf = file_get_contents(base_path('docker/app/php-fpm-access.conf'));
    $format = collect(explode("\n", $conf))
        ->reject(fn ($line) => str_starts_with(trim($line), ';'))
        ->first(fn ($line) => str_contains($line, 'access.format'));

    expect($conf)->toContain('[www]')->and($format)->not->toBeNull();
    foreach (['%r', '%q', '%Q'] as $forbidden) {
        expect($format)->not->toContain($forbidden);
    }
});

it('copies the php-fpm access format in the base stage so dev and prod load it after the image defaults', function () {
    $docker = file_get_contents(base_path('docker/app/Dockerfile'));
    $base = substr($docker, 0, strpos($docker, 'FROM base AS dev'));

    expect($base)->toContain('COPY docker/app/php-fpm-access.conf /usr/local/etc/php-fpm.d/zzz-access.conf');
    // glob order: the official zz-docker.conf and our zz-prod.conf both sort before zzz-access.conf.
    expect('zzz-access.conf' > 'zz-docker.conf' && 'zzz-access.conf' > 'zz-prod.conf')->toBeTrue();
});

it('asserts the /s/ location in the nginx template check script', function () {
    expect(file_get_contents(base_path('scripts/check-nginx-template.sh')))->toContain('access_log off;');
});
