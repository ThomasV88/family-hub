<?php

namespace App\Api;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** A refusal with a stable error code. The message is never built from input values. */
class ApiDenied extends RuntimeException
{
    public const STATUS = [
        'unauthenticated' => 401,
        'api_disabled' => 403,
        'api_sensitive_disabled' => 403,
        'insufficient_scope' => 403,
        'forbidden' => 403,
        'not_found' => 404,
        'validation_failed' => 422,
        'conflict' => 409,
        'locked' => 423,
        'too_many_requests' => 429,
        'server_error' => 500,
    ];

    /**
     * @param  array<string, string>  $headers
     * @param  list<string>  $errors  message keys or localized messages, never input values
     */
    public function __construct(
        public readonly string $errorCode,
        public readonly array $headers = [],
        public readonly array $errors = [],
    ) {
        parent::__construct($errorCode);
    }

    public static function insufficientScope(array $required): self
    {
        return new self('insufficient_scope', [
            'WWW-Authenticate' => 'Bearer error="insufficient_scope", scope="'.implode(' ', $required).'"',
        ]);
    }

    public function status(): int
    {
        return self::STATUS[$this->errorCode] ?? 500;
    }

    /** @return array{error: array<string, mixed>} */
    public function body(?string $locale = null): array
    {
        $error = ['code' => $this->errorCode, 'message' => __('api.error.'.$this->errorCode, [], $locale)];
        if ($this->errors !== []) {
            $error['errors'] = $this->errors;
        }

        return ['error' => $error];
    }

    /** Uses the request locale (SetApiLocale): asking auth() here would start the web guard on a sessionless route. */
    public function render(): JsonResponse
    {
        return response()->json($this->body(), $this->status(), $this->headers);
    }
}
