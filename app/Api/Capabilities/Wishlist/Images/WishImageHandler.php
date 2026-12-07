<?php

namespace App\Api\Capabilities\Wishlist\Images;

use App\Api\ApiDenied;
use App\Api\CapabilityHandler;
use App\Http\Requests\Wishlist\UploadWishImageRequest;
use App\Models\User;
use App\Models\Wish;
use App\Wishlist\Catalog\WishImageAccess;
use App\Wishlist\Catalog\WishQuery;
use App\Wishlist\WishAccess;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;

/**
 * Shared lookup of the wish picture capabilities. Neither this class nor its children touch reservations: a picture answers
 * exactly the question the web picture route answers (may this member see this wish), so it can reveal nothing about reservations.
 * The web throttles uploads to 20 per minute per user; the API keeps its own counter of the same size.
 */
abstract class WishImageHandler implements CapabilityHandler
{
    public const UPLOADS_PER_MINUTE = 20;

    public function __construct(
        protected readonly WishQuery $wishes,
        protected readonly WishImageAccess $imageAccess,
        protected readonly WishAccess $access,
    ) {}

    /** A wish the member may see; everything else, and an unknown id, is one 404. */
    protected function visible(User $user, int $id): Wish
    {
        $wish = $this->wishes->find($id);
        abort_if($wish === null || ! $this->imageAccess->canSee($user, $wish), 404);

        return $wish;
    }

    /** A visible wish the member may also edit (403 for a visible wish they may not edit, as on the web). */
    protected function editable(User $user, int $id): Wish
    {
        $wish = $this->visible($user, $id);
        abort_unless($this->access->canEditWish($user, $wish), 403);

        return $wish;
    }

    /** The uploaded file validated with the web request's rules and message keys ("image.wishlist.image.err_type"). */
    protected function uploadedFile(array $input): UploadedFile
    {
        $request = new UploadWishImageRequest;
        $validator = Validator::make(['image' => $input['image'] ?? null], $request->rules(), $request->messages());
        if ($validator->fails()) {
            $keys = [];
            foreach ($validator->errors()->get('image') as $message) {
                $keys[] = 'image.'.(preg_match('/^[a-z_]+(\.[a-z_]+)+$/', (string) $message) === 1 ? $message : 'invalid');
            }
            throw new ApiDenied('validation_failed', [], array_values(array_unique($keys)));
        }
        $file = $input['image'];
        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            throw new ApiDenied('validation_failed', [], ['image.wishlist.image.err_upload']);
        }

        return $file;
    }
}
