<?php

namespace App\Http\Controllers\Shopping\Shared;

use App\Http\Controllers\Controller;
use App\Models\ShoppingShareLink;
use App\Shopping\ItemState;
use App\Shopping\Share\SharedListPayload;
use App\Shopping\Share\SharedShopping;
use App\Shopping\Share\ShareLinkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public, sessionless shopping page for the holder of a share link. Never reads the signed-in user, the session or a
 * log: the token in the URL is the only credential. Validation failures are abort(422), because a ValidationException
 * would redirect with session errors. Writes redirect to the page itself (no Referer under no-referrer).
 */
class SharedListController extends Controller
{
    public function show(Request $request, string $token, ShareLinkService $links): Response
    {
        $link = $this->resolve($request, $token, $links);

        return Inertia::render('Shopping/Shared', SharedListPayload::for($link, $token));
    }

    public function lock(Request $request, string $token, ShareLinkService $links, SharedShopping $shopping): RedirectResponse
    {
        $shopping->start($this->resolve($request, $token, $links));

        return redirect('/s/'.$token, 303);
    }

    public function state(Request $request, string $token, int $item, ShareLinkService $links, SharedShopping $shopping): RedirectResponse
    {
        $link = $this->resolve($request, $token, $links);
        $raw = $request->input('state');
        $state = is_string($raw) ? ItemState::tryFrom($raw) : null;
        abort_if($state === null, 422);

        $shopping->setItemState($link, $item, $state);

        return redirect('/s/'.$token, 303);
    }

    public function finish(Request $request, string $token, ShareLinkService $links, SharedShopping $shopping): RedirectResponse
    {
        $shopping->finish($this->resolve($request, $token, $links));

        return redirect('/s/'.$token, 303);
    }

    private function resolve(Request $request, string $token, ShareLinkService $links): ShoppingShareLink
    {
        $missKey = 'shopping-share-miss:'.$request->ip();
        abort_if(RateLimiter::tooManyAttempts($missKey, (int) config('shopping.share.miss_max')), 429);

        $link = $links->findActiveByToken($token);
        if ($link === null) {
            RateLimiter::hit($missKey, (int) config('shopping.share.miss_decay_seconds'));
            abort(404);
        }
        $links->touch($link);

        return $link;
    }
}
