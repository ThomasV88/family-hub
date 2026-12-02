<?php

namespace App\Http\Controllers\Shopping;

use App\Http\Controllers\Controller;
use App\Http\Requests\Shopping\StoreShareLinkRequest;
use App\Shopping\Share\ShareLinkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Owner side: create and revoke public links. The full URL goes back once, as a one-shot flash on the owner's session. */
class ShareLinkController extends Controller
{
    public function store(StoreShareLinkRequest $request, int $list, ShareLinkService $service): RedirectResponse
    {
        $result = $service->create($request->user(), $list, (string) $request->validated('name'));

        return back(303)
            ->with('flash_data', ['shareLink' => ['url' => ShareLinkService::url($result['token']), 'name' => $result['link']->name]])
            ->with('toast', ['key' => 'shopping.toast.share_created']);
    }

    public function destroy(Request $request, int $list, int $link, ShareLinkService $service): RedirectResponse
    {
        $service->revoke($request->user(), $list, $link);

        return back(303)->with('toast', ['key' => 'shopping.toast.share_revoked']);
    }
}
