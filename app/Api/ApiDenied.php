<?php

namespace App\Api;

use App\Mcp\McpAuthChallenge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;

/**
 * A refusal with a stable error code. The message is never built from input values.
 * Optional `details` are machine-readable context (provider keys, flags, reason codes only); they must never carry
 * input values, tokens or personal data. Only plain data is accepted.
 */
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
        'idempotency_conflict' => 409,
        'idempotency_in_progress' => 409,
        'locked' => 423,
        'too_many_requests' => 429,
        'server_error' => 500,
    ];

    /**
     * @param  array<string, string>  $headers
     * @param  list<string>  $errors  message keys or localized messages, never input values
     * @param  array<string, mixed>  $details  plain data only (scalars, null, lists/maps of scalars)
     */
    public function __construct(
        public readonly string $errorCode,
        public readonly array $headers = [],
        public readonly array $errors = [],
        public readonly array $details = [],
    ) {
        self::guard($details, 0);
        parent::__construct($errorCode);
    }

    private static function guard(array $data, int $depth): void
    {
        if ($depth >= 2) {
            throw new InvalidArgumentException('ApiDenied details are nested too deeply.');
        }
        foreach ($data as $key => $value) {
            if ($depth === 0 && ! is_string($key)) {
                throw new InvalidArgumentException('ApiDenied details need string keys.');
            }
            if (is_array($value)) {
                foreach ($value as $inner) {
                    if (! is_scalar($inner) && $inner !== null) {
                        throw new InvalidArgumentException('ApiDenied details accept only plain data.');
                    }
                }
            } elseif (! is_scalar($value) && $value !== null) {
                throw new InvalidArgumentException('ApiDenied details accept only plain data.');
            }
        }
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

        if ($this->details !== []) {
            $error['details'] = $this->details;
        }

        return ['error' => $error];
    }

    /** Uses the request locale (SetApiLocale): asking auth() here would start the web guard on a sessionless route. */
    public function render(?Request $request = null): JsonResponse
    {
        $response = response()->json($this->body(), $this->status(), $this->headers);

        // The framework calls this method itself (before the registered renderers). On /mcp a 401 carries the OAuth
        // challenge so MCP clients can discover the authorization server; built from APP_URL only.
        if ($request !== null && $this->status() === 401 && $request->is('mcp', 'mcp/*')) {
            $response->headers->set('WWW-Authenticate', McpAuthChallenge::forRequest($request));
        }

        return $response;
    }
}
