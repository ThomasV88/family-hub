<?php

namespace App\Http\Requests\Settings;

use App\Api\ApiScopes;
use App\Api\Tokens\Lifetime;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Authorisation is the access:admin route middleware; the service re-checks the actor. */
class StoreApiTokenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'],
            'scopes' => ['required', 'array', 'min:1', 'max:'.count(ApiScopes::all())],
            'scopes.*' => ['string', 'distinct', Rule::in(ApiScopes::all())],
            'lifetime' => ['required', Rule::enum(Lifetime::class)],
            'holder_id' => ['sometimes', 'integer', 'exists:users,id'],
            'allow_delete' => ['sometimes', 'boolean'],
        ];
    }

    /** The chosen holder, or null for the acting admin. */
    public function holder(): ?User
    {
        $id = $this->validated('holder_id');

        return $id === null ? null : User::query()->find($id);
    }

    /** @return list<string> the scopes, plus delete when allowed */
    public function scopeList(): array
    {
        $scopes = array_values($this->validated('scopes'));
        if ($this->boolean('allow_delete') && ! in_array(ApiScopes::DELETE, $scopes, true)) {
            $scopes[] = ApiScopes::DELETE;
        }

        return $scopes;
    }
}
