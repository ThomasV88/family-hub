<?php

namespace App\Api\Capabilities\Wishlist\Giving;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Wishlist\Giving\CoBuyService;
use App\Wishlist\Money;
use Illuminate\Validation\ValidationException;

class SetContribution implements CapabilityHandler
{
    public function __construct(private readonly GiverWishes $wishes, private readonly CoBuyService $service) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $wish = $this->wishes->find($user, (int) $input['wish']);
        $amount = isset($input['amount']) && is_string($input['amount']) && trim($input['amount']) !== '' ? trim($input['amount']) : null;
        $minor = $amount === null ? null : Money::toMinor($amount);
        if ($amount !== null && ($minor === null || $minor <= 0)) {
            throw ValidationException::withMessages(['amount' => 'wishlist.error.share_invalid']);
        }

        $this->service->contribute($user, $wish, $minor);

        return $this->wishes->card($user, $wish);
    }
}
