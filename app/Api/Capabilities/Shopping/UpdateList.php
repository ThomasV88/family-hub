<?php

namespace App\Api\Capabilities\Shopping;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Shopping\ListService;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/** Same keys and the same reminder rule as the web form: only sent keys change, the reminder is the family-timezone wall clock. */
class UpdateList implements CapabilityHandler
{
    public const REMIND_FORMAT = 'Y-m-d\TH:i';

    public function __construct(private readonly ListService $lists, private readonly ListView $view) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $listId = (int) $input['list'];
        unset($input['list']);

        if (array_key_exists('remind_at', $input)) {
            if (is_string($input['remind_at'])) {
                $at = CarbonImmutable::createFromFormat(self::REMIND_FORMAT, $input['remind_at'], config('family.timezone'))->setTimezone('UTC');
                if ($at <= CarbonImmutable::now()) {
                    throw ValidationException::withMessages(['remind_at' => 'shopping.error.reminder_past']);
                }
                $input['remind_at'] = $at;
            } else {
                $input['remind_at'] = null;
            }
        }

        return $this->view->of($user, $this->lists->updateSettings($user, $listId, $input));
    }
}
