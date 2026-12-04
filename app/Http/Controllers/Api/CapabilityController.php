<?php

namespace App\Http\Controllers\Api;

use App\Api\ApiContext;
use App\Api\Capability;
use App\Api\CapabilityRunner;
use App\Http\Controllers\Controller;
use App\Http\Middleware\Api\EnsureCapabilityBound;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/** The one controller behind every generated API route: it hands the call to the fail-closed CapabilityRunner. */
class CapabilityController extends Controller
{
    public function __invoke(Request $request): Response
    {
        /** @var Capability $capability set by EnsureCapabilityBound */
        $capability = $request->attributes->get(EnsureCapabilityBound::ATTRIBUTE);
        $params = array_intersect_key($request->route()->parameters(), $capability->params);

        // Resolved per call, not injected: the router keeps one controller instance per route, and the runner's scoped
        // dependencies (kill switch, gate) must be fresh for every request.
        $result = app(CapabilityRunner::class)->run($capability, $request->user(), app(ApiContext::class), $this->input($request), $params, $request->header('Idempotency-Key'));

        if ($result['file'] !== null) {
            $file = $result['file'];
            $headers = ['Content-Type' => $file->mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff'];
            if ($file->bytes !== null) {
                return response($file->bytes, 200, $headers + [
                    'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $file->downloadName, 'download'),
                ]);
            }

            return Storage::disk($file->disk)->response($file->path, $file->downloadName, $headers, 'attachment');
        }

        if ($result['status'] === 204) {
            return response()->noContent(204, $result['headers']);
        }

        return response()->json($result['body'], $result['status'], $result['headers']);
    }

    /** @return array<string, mixed> */
    private function input(Request $request): array
    {
        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            return $request->query();
        }

        $body = $request->isJson() ? $request->json()->all() : $request->post();

        return [...$body, ...$request->allFiles()];
    }
}
