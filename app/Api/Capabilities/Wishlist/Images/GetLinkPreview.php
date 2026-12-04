<?php

namespace App\Api\Capabilities\Wishlist\Images;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Wishlist\Catalog\LinkPreviewService;

/** Status and result of a preview the caller started. Another member's token, like an unknown one, is a 404. */
class GetLinkPreview implements CapabilityHandler
{
    public function __construct(private readonly LinkPreviewService $previews) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $status = $this->previews->status($user, (string) $input['token']) ?? abort(404);
        if ($status['status'] !== 'done') {
            return ['status' => 'pending', 'title' => null, 'description' => null, 'has_image' => false, 'failures' => (object) []];
        }

        return [
            'status' => 'done',
            'title' => $status['title'],
            'description' => $status['description'],
            'has_image' => $status['image'],
            'failures' => $status['failures'],
        ];
    }
}
