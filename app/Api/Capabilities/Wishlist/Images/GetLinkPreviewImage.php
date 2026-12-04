<?php

namespace App\Api\Capabilities\Wishlist\Images;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Wishlist\Catalog\LinkPreviewService;

/** The thumbnail found on the link, from the cache (never a remote address). */
class GetLinkPreviewImage implements CapabilityHandler
{
    public function __construct(private readonly LinkPreviewService $previews) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $bytes = $this->previews->thumbnail($user, (string) $input['token']) ?? abort(404);

        return new ApiFile(disk: '', path: '', mime: 'image/jpeg', downloadName: 'link-preview.jpg', bytes: $bytes);
    }
}
