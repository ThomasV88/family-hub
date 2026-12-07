<?php

namespace App\Http\Controllers\Wishlist\Owner;

use App\Http\Controllers\Controller;
use App\Http\Requests\Wishlist\MemberDatesRequest;
use App\Wishlist\Occasions\MemberDatesService;
use Illuminate\Http\RedirectResponse;

class MemberDatesController extends Controller
{
    /** Access was decided in MemberDatesRequest::authorize (self, designated manager or admin, with wishlist edit). */
    public function update(MemberDatesRequest $request, int $member, MemberDatesService $service): RedirectResponse
    {
        $data = $request->validated();

        $service->update($request->user(), $member, $data);

        return back(303)->with('toast', ['key' => 'occasions.toast.dates_saved']);
    }
}
