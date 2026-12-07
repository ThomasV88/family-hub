<?php

namespace App\Api\Capabilities\Wishlist\Images;

use App\Api\ApiDenied;
use App\Api\ApiFile;
use App\Models\User;
use App\Wishlist\Catalog\ImageProcessor;
use App\Wishlist\Catalog\ImageRejected;
use App\Wishlist\Catalog\WishImageAccess;
use App\Wishlist\Catalog\WishImageStore;
use App\Wishlist\Catalog\WishImageWriteFailed;
use App\Wishlist\Catalog\WishQuery;
use App\Wishlist\WishAccess;
use Illuminate\Support\Facades\RateLimiter;

/** Sets the picture of a wish through the web rules, ImageProcessor (sniffing, re-encoding, limits) and WishImageStore. */
class UploadWishImage extends WishImageHandler
{
    public function __construct(
        WishQuery $wishes,
        WishImageAccess $imageAccess,
        WishAccess $access,
        private readonly ImageProcessor $processor,
        private readonly WishImageStore $store,
    ) {
        parent::__construct($wishes, $imageAccess, $access);
    }

    public function handle(User $user, array $input): array|ApiFile
    {
        $wish = $this->editable($user, (int) $input['wish']);
        $file = $this->uploadedFile($input);

        $key = 'api-wish-images:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, self::UPLOADS_PER_MINUTE)) {
            throw new ApiDenied('too_many_requests', ['Retry-After' => (string) RateLimiter::availableIn($key)]);
        }
        RateLimiter::hit($key, 60);

        $bytes = @file_get_contents((string) $file->getRealPath());
        if ($bytes === false) {
            throw new ApiDenied('validation_failed', [], ['image.wishlist.image.err_upload']);
        }

        try {
            $processed = $this->processor->process($bytes, 5 * 1024 * 1024);
            $this->store->put($wish, $processed, 'uploaded', null);
        } catch (ImageRejected $e) {
            $message = match ($e->reason) {
                'too_large', 'too_many_pixels' => 'wishlist.image.err_size',
                'busy' => null,
                default => 'wishlist.image.err_type',
            };
            throw $message === null ? new ApiDenied('server_error') : new ApiDenied('validation_failed', [], ['image.'.$message]);
        } catch (WishImageWriteFailed) {
            throw new ApiDenied('server_error');
        }

        return ['id' => $wish->id, 'has_image' => true];
    }
}
