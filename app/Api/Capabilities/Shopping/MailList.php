<?php

namespace App\Api\Capabilities\Shopping;

use App\Api\ApiDenied;
use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Http\Requests\Shopping\MailListRequest;
use App\Models\User;
use App\Shopping\Mail\MailQuota;
use App\Shopping\Mail\ShoppingListMailer;
use App\Shopping\Queries\ListQuery;
use App\Shopping\ShoppingAccess;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\ValidationException;

/**
 * E-mails a list like the web route: the list lookup (hidden or unknown is 404, no right to mail is 403), the web's address
 * rules (MailListRequest) and the per-member hourly/daily budget shared with the web (MailQuota). Addresses are never audited
 * or logged here; ShoppingListMailer writes the address-free audit row.
 */
class MailList implements CapabilityHandler
{
    public function __construct(private readonly ShoppingAccess $access, private readonly ShoppingListMailer $mailer, private readonly MailQuota $quota) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $list = ListQuery::visibleTo($user)->whereKey((int) $input['list'])->first();
        abort_if($list === null || ! $this->access->canView($user, $list), 404);
        abort_unless($this->access->canMail($user, $list), 403);

        $request = ShoppingForm::resolve(MailListRequest::class, $user, 'POST', 'shopping/lists/{list}/mail', ['list' => (string) $list->id], ['addresses' => $input['addresses'] ?? []]);

        $wait = $this->quota->attempt($user);
        if ($wait !== null) {
            throw new ApiDenied('too_many_requests', ['Retry-After' => (string) $wait]);
        }

        try {
            $sent = $this->mailer->send($user, $list, $request->validated()['addresses']);
        } catch (HttpResponseException $e) {
            // The per-address daily cap of the mailer: the web answers with its own JSON 429, the API with its error shape.
            throw new ApiDenied('too_many_requests', array_filter(['Retry-After' => $e->getResponse()->headers->get('Retry-After')]));
        } catch (ValidationException $e) {
            throw new ApiDenied('validation_failed', [], ShoppingForm::errorKeys($e->errors()));
        }

        return ['sent' => $sent];
    }
}
