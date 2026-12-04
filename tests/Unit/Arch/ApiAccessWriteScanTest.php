<?php

/** users.api_access is written only by ApiAccessGrantService (plus the migration and the staging seeder). */
function apiAccessWriteOffenders(array $files): array
{
    $offenders = [];
    foreach ($files as $name => $code) {
        $code = preg_replace('~/\*.*?\*/|//[^\n]*|#(?!\[)[^\n]*~s', '', $code);
        $assign = '~[\'"]api_access[\'"]\s*=>(?!\s*[\'"]boolean[\'"])~';
        $query = '~(->update\s*\(|upsert\s*\(|insert\s*\(|insertOrIgnore\s*\(|->fill\s*\(|::create\s*\()[^;]*api_access~s';
        if (preg_match($assign, $code) || preg_match($query, $code) || preg_match('~->api_access\s*=[^=]~', $code)) {
            $offenders[] = $name;
        }
    }

    return $offenders;
}

function apiAccessAppFiles(): array
{
    $root = dirname(__DIR__, 3);
    $allowed = ['app/Access/ApiAccessGrantService.php'];
    $files = [];
    foreach (['app', 'routes'] as $dir) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$dir", FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $rel = str_replace("$root/", '', $f->getPathname());
            if ($f->getExtension() === 'php' && ! in_array($rel, $allowed, true)) {
                $files[$rel] = file_get_contents($f->getPathname());
            }
        }
    }

    return $files;
}

it('finds no write of api_access outside ApiAccessGrantService', function () {
    // Reads such as 'api_access' => (bool) $member->api_access in the members payload are mapping keys, handled below.
    $offenders = array_values(array_diff(apiAccessWriteOffenders(apiAccessAppFiles()), ['app/Http/Controllers/Settings/MembersController.php']));
    expect($offenders)->toBe([]);
});

it('is not vacuous: flags writes and passes reads', function () {
    expect(apiAccessWriteOffenders([
        'a' => '<?php $u->forceFill(["api_access" => true])->save();',
        'b' => '<?php User::where("id", 1)->update(["api_access" => true]);',
        'c' => '<?php $u->api_access = true;',
        'd' => '<?php if ($u->api_access) { return $u->api_access === true; } // forceFill(["api_access" => 1])',
    ]))->toBe(['a', 'b', 'c']);
});

it('keeps the members payload mapping the only other mention', function () {
    $code = file_get_contents(dirname(__DIR__, 3).'/app/Http/Controllers/Settings/MembersController.php');
    expect(substr_count($code, "'api_access' =>"))->toBe(1)->and($code)->toContain("'api_access' => (bool) \$member->api_access");
});
