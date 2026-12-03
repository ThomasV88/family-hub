<?php

namespace App\Api\Capabilities\Wishlist\Owner;

use App\Http\Requests\Wishlist\WishRequest;
use App\Models\User;
use App\Models\Wish;
use App\Wishlist\Catalog\WishQuery;
use App\Wishlist\WishAccess;
use Illuminate\Validation\ValidationException;

/** Owner-side wish lookup and input clean-up shared by the wish capabilities. Reservation-blind. */
class OwnerWishes
{
    public function __construct(private readonly WishQuery $wishes, private readonly WishAccess $access) {}

    /** A wish the user may edit (own, managed, or any group they belong to); everything else, and an unknown id, is one 404. */
    public function editable(User $user, int $id): Wish
    {
        $wish = $this->wishes->find($id);
        if ($wish === null || ! $this->access->canEditWish($user, $wish)) {
            abort(404);
        }

        return $wish;
    }

    /**
     * The web form's trimming rules: title trimmed, empty price is null, empty link rows dropped, links must be http(s).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function clean(array $input): array
    {
        if (is_string($input['title'] ?? null)) {
            $input['title'] = trim($input['title']);
        }
        if (is_string($input['price'] ?? null)) {
            $input['price'] = trim($input['price']) === '' ? null : trim($input['price']);
        }
        if (isset($input['urls']) && is_array($input['urls'])) {
            $rows = [];
            foreach ($input['urls'] as $row) {
                $url = is_string($row['url'] ?? null) ? trim($row['url']) : '';
                if ($url === '') {
                    continue;
                }
                if (! WishRequest::isWebUrl($url)) {
                    throw ValidationException::withMessages(['urls' => 'wishlist.error.url_invalid']);
                }
                $rows[] = ['url' => $url, 'label' => $row['label'] ?? null];
            }
            $input['urls'] = $rows;
        }

        return $input;
    }
}
