<?php

namespace App\Api\Capabilities\Wishlist\Giving;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Wishlist\Giving\GiverWishResource;
use App\Models\User;
use App\Wishlist\Giving\GiverListPage;
use App\Wishlist\ViewerContext;
use App\Wishlist\WishlistMembers;

/** Another member's list as a giver. The caller's own list (and one they manage) is 404: the recipient never gets this view. */
class GetMemberList implements CapabilityHandler
{
    public function __construct(private readonly GiverListPage $page, private readonly WishlistMembers $members) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $ownerId = (int) $input['member'];
        $owner = in_array($ownerId, $this->members->ids($user), true) ? $this->members->findMember($ownerId) : null;
        if ($owner === null || ViewerContext::for($user)->isRecipientSideOf($owner->id)) {
            abort(404);
        }

        return GiverWishResource::listOf($this->page->propsFor($owner, $user));
    }
}
