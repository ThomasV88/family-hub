<?php

namespace App\Http\Requests\Settings;

use App\Api\ApiScopes;
use App\Api\Tokens\Lifetime;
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
            'allow_delete' => ['sometimes', 'boolean'],
        ];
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
