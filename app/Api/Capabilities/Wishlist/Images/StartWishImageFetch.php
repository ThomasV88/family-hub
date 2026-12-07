<?php

namespace App\Api\Capabilities\Wishlist\Images;

use App\Api\ApiFile;
use App\Models\User;
use App\Wishlist\Catalog\FetchWishImage;

/** Asks the server to look for a picture on the wish links. The fetch itself is the web's job (SafeFetcher guard, worker only). */
class StartWishImageFetch extends WishImageHandler
{
    public function handle(User $user, array $input): array|ApiFile
    {
        $wish = $this->editable($user, (int) $input['wish']);
        // An uploaded image is never replaced by an automatic one.
        abort_if($wish->image_source === 'uploaded', 409);
        if ($wish->urls()->doesntExist()) {
            return ['id' => $wish->id, 'queued' => false];
        }
        $wish->forceFill(['image_status' => 'pending'])->save();
        FetchWishImage::dispatch($wish->id);

        return ['id' => $wish->id, 'queued' => true];
    }
}
