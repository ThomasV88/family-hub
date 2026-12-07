<?php

/** is_admin may only be changed through Eloquent models, so the RevokeTokensOnDemotion observer always runs. */
function adminRoleBypassOffenders(array $files): array
{
    $offenders = [];
    foreach ($files as $name => $code) {
        $code = preg_replace('~/\*.*?\*/|//[^\n]*|#(?!\[)[^\n]*~s', '', $code);
        $writes = '~(->update\s*\(|upsert\s*\(|insert\s*\(|insertOrIgnore\s*\(|DB::table\s*\(\s*[\'"]users[\'"]\s*\))[^;]*is_admin~s';
        if (preg_match($writes, $code) || preg_match('~is_admin[^;]*(->update\s*\(|upsert\s*\()~s', $code)) {
            $offenders[] = $name;
        }
    }

    return $offenders;
}

function adminRoleAppFiles(): array
{
    $files = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 3).'/app', FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->getExtension() === 'php') {
            $files[str_replace(dirname(__DIR__, 3).'/', '', $f->getPathname())] = file_get_contents($f->getPathname());
        }
    }

    return $files;
}

it('finds no query-builder or mass write of is_admin in app/', function () {
    expect(adminRoleBypassOffenders(adminRoleAppFiles()))->toBe([]);
});

it('is not vacuous: it flags bypassing samples and passes model writes', function () {
    expect(adminRoleBypassOffenders([
        'a' => '<?php User::where("id", 1)->update(["is_admin" => false]);',
        'b' => '<?php DB::table("users")->where("id", 1)->limit(1)->get(["is_admin"]);',
        'c' => '<?php $u->forceFill(["is_admin" => false])->save(); // ->update(is_admin)',
    ]))->toBe(['a', 'b']);
});
