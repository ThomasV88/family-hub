<?php

namespace App\Http\Controllers\Settings;

use App\Access\ApiAccessGrantService;
use App\Access\PermissionService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdatePermissionsRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class PermissionsController extends Controller
{
    public function update(UpdatePermissionsRequest $request, int $user, PermissionService $service, ApiAccessGrantService $apiAccess): RedirectResponse
    {
        // Resolved here, not by route model binding: binding runs before access:admin and would 404 non-admins.
        $member = User::query()->findOrFail($user);
        // One transaction: a refused flag (child without sign-in) leaves the module levels untouched as well.
        DB::transaction(function () use ($request, $member, $service, $apiAccess) {
            $service->save($request->user(), $member, $request->levels());
            if ($request->apiAccess() !== null) {
                $apiAccess->set($request->user(), $member, $request->apiAccess());
            }
        });

        return back()->with('toast', ['key' => 'permissions.saved']);
    }
}
