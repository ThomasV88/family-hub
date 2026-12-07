<?php

/** Token minting stays in one place (T-17-16): createToken() only in ApiTokenService, issue() only inside app/Api/Tokens. */
function apiTokenSourceLines(string $dir): array
{
    $hits = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        foreach (file($file->getPathname()) as $line) {
            $trim = ltrim($line);
            if (str_starts_with($trim, '*') || str_starts_with($trim, '//') || str_starts_with($trim, '/*')) {
                continue;
            }
            $hits[] = [str_replace(dirname(__DIR__, 3).'/', '', $file->getPathname()), $line];
        }
    }

    return $hits;
}

it('calls createToken only inside ApiTokenService', function () {
    $offenders = collect(apiTokenSourceLines(dirname(__DIR__, 3).'/app'))
        ->filter(fn ($h) => str_contains($h[1], 'createToken(') && $h[0] !== 'app/Api/Tokens/ApiTokenService.php')
        ->pluck(0)->unique()->values()->all();

    expect($offenders)->toBe([]);
});

it('calls ApiTokenService::issue only inside app/Api/Tokens', function () {
    $lines = collect(apiTokenSourceLines(dirname(__DIR__, 3).'/app'));
    $users = $lines->filter(fn ($h) => str_contains($h[1], 'ApiTokenService'))->pluck(0)->unique();
    $offenders = $lines
        ->filter(fn ($h) => str_contains($h[1], '->issue(') && $users->contains($h[0]) && ! str_starts_with($h[0], 'app/Api/Tokens/'))
        ->pluck(0)->unique()->values()->all();

    expect($offenders)->toBe([]);
});
