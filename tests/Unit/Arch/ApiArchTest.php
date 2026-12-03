<?php

use Illuminate\Support\Facades\File;
use Tests\TestCase;

uses(TestCase::class);

// Phase 17 static guarantees (T-17-13): capability handlers reach data only through Query classes and Actions.

/** @return array<string, string> relative path => PHP code without comments */
function apiArchCode(string $dir): array
{
    $out = [];
    $path = base_path($dir);
    if (! is_dir($path)) {
        return $out;
    }
    foreach (File::allFiles($path) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        $code = '';
        foreach (token_get_all((string) file_get_contents($file->getPathname())) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $code .= is_array($token) ? $token[1] : $token;
        }
        $out[str_replace(base_path().'/', '', $file->getPathname())] = $code;
    }

    return $out;
}

/** @param list<string> $needles @return list<string> */
function apiArchHits(array $sources, array $needles): array
{
    $hits = [];
    foreach ($sources as $path => $code) {
        foreach ($needles as $needle) {
            if (str_contains($code, $needle)) {
                $hits[] = "{$path} uses {$needle}";
            }
        }
    }

    return $hits;
}

it('keeps capability handlers free of requests, Inertia, session and raw queries', function () {
    expect(apiArchHits(apiArchCode('app/Api/Capabilities'), [
        'Illuminate\Http\Request', 'Inertia', 'session(', 'Session::', 'DB::', '::query(', '->newQuery(',
    ]))->toBe([]);
});

it('keeps API resources on explicit allowlists, never toArray()', function () {
    expect(apiArchHits(apiArchCode('app/Api/Resources'), ['toArray(']))->toBe([]);
});

it('creates tokens only inside ApiTokenService', function () {
    $sources = apiArchCode('app');
    unset($sources['app/Api/Tokens/ApiTokenService.php']);

    expect(apiArchHits($sources, ['createToken(']))->toBe([]);
});

it('reads no environment variables inside the API layer', function () {
    $sources = apiArchCode('app/Api') + apiArchCode('app/Http/Middleware/Api');

    expect(apiArchHits($sources, ['env(']))->toBe([]);
});

it('detects a forbidden pattern (the scan is not vacuous)', function () {
    expect(apiArchHits(['x.php' => '<?php DB::table("a"); Foo::query();'], ['DB::', '::query(']))->toHaveCount(2);
});
