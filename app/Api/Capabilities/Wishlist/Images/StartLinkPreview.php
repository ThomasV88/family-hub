<?php

namespace App\Api\Capabilities\Wishlist\Images;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Wishlist\Catalog\LinkPreviewService;

/** Queues the link preview job (SSRF-guarded fetch in the worker). The input URL was validated as http(s) by the capability rules. */
class StartLinkPreview implements CapabilityHandler
{
    public function __construct(private readonly LinkPreviewService $previews) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        return ['token' => $this->previews->start($user, (string) $input['url'])];
    }
}
