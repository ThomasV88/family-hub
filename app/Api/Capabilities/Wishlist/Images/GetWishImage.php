<?php

namespace App\Api\Capabilities\Wishlist\Images;

use App\Api\ApiFile;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/** The wish picture (full or thumb JPEG) through WishImageAccess, the same visibility as the web route. No picture is a 404. */
class GetWishImage extends WishImageHandler
{
    public function handle(User $user, array $input): array|ApiFile
    {
        $wish = $this->visible($user, (int) $input['wish']);
        $variant = ($input['variant'] ?? 'full') === 'thumb' ? 'thumb' : 'full';
        $path = $variant === 'thumb' ? $wish->thumb_path : $wish->image_path;
        abort_if($path === null || $wish->image_status !== 'ready' || ! Storage::disk('local')->exists($path), 404);

        return new ApiFile('local', $path, 'image/jpeg', "wish-{$wish->id}-{$variant}.jpg");
    }
}
