<?php

namespace App\Http\Controllers\Wishlist\Owner;

use App\Http\Controllers\Controller;
use App\Wishlist\Catalog\WishQuery;
use App\Wishlist\Catalog\WishService;
use App\Wishlist\WishAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReceivedController extends Controller
{
    public function store(Request $request, int $wish, WishService $service, WishAccess $access): RedirectResponse
    {
        $user = $request->user();
        $model = $this->wishes()->find($wish) ?? abort(404);
        abort_unless($access->canEditWish($user, $model), 403);

        $service->markReceived($user, $model);

        return back(303)->with('toast', ['key' => 'wishlist.toast.received']);
    }

    public function destroy(Request $request, int $wish, WishService $service, WishAccess $access): RedirectResponse
    {
        $user = $request->user();
        $model = $this->wishes()->find($wish) ?? abort(404);
        abort_unless($access->canEditWish($user, $model), 403);

        $service->unmarkReceived($user, $model);

        return back(303)->with('toast', ['key' => 'wishlist.toast.unreceived']);
    }

    private function wishes(): WishQuery
    {
        return app(WishQuery::class);
    }
}
