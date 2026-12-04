<?php

namespace App\Http\Controllers\Wishlist\Owner;

use App\Http\Controllers\Controller;
use App\Wishlist\Catalog\LinkPreviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Autofill of the wish form from its first link. Writes nothing to wishes; results live in the cache for 5 minutes. */
class LinkPreviewController extends Controller
{
    public function start(Request $request, LinkPreviewService $previews): JsonResponse
    {
        $data = $request->validate(['url' => ['required', 'string', 'max:2048', 'regex:#^https?://\S+$#i']]);

        return response()->json(['token' => $previews->start($request->user(), $data['url'])]);
    }

    public function show(Request $request, string $token, LinkPreviewService $previews): JsonResponse
    {
        return response()->json($previews->status($request->user(), $token) ?? abort(404));
    }

    /** The picture found on the link, as a small thumbnail, served from our own origin (the browser never contacts the remote site). */
    public function image(Request $request, string $token, LinkPreviewService $previews): Response
    {
        $bytes = $previews->thumbnail($request->user(), $token) ?? abort(404);

        return response($bytes, 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
