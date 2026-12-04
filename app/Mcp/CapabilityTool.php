<?php

namespace App\Mcp;

use App\Access\AccessGate;
use App\Access\Module;
use App\Api\ApiAccess;
use App\Api\ApiContext;
use App\Api\ApiDenied;
use App\Api\Capability;
use App\Api\CapabilityRunner;
use App\Api\Idempotency;
use App\Api\OpenApi\Exporter;
use App\Api\OpenApi\RuleMapper;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Cache\RateLimiting\Unlimited;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use LogicException;

/**
 * One MCP tool per exposed capability. No business logic: it maps the arguments, applies the capability's named
 * limiter (the same budget per grant as REST) and delegates to CapabilityRunner with via = mcp, so scope, live level,
 * kill switch, validation and the audit row are exactly those of the REST API.
 */
final class CapabilityTool extends Tool
{
    /** The one tool whose oversized result is cut (extracted text) instead of refused. */
    public const TEXT_TOOL = 'health_get_document_text';

    public function __construct(private readonly Capability $cap) {}

    public function name(): string
    {
        return $this->cap->name;
    }

    public function title(): string
    {
        return ucfirst(str_replace('_', ' ', $this->cap->name));
    }

    public function description(): string
    {
        return $this->cap->description;
    }

    public function capability(): Capability
    {
        return $this->cap;
    }

    /**
     * Visible only when scopes, the member's live level (primary and secondary modules) and the kill switch all allow it.
     * A hidden tool is unknown to tools/call as well (the package answers "not found"), so it is no existence oracle.
     */
    public function shouldRegister(): bool
    {
        $user = auth('api')->user();
        $ctx = $this->context();
        if (! $user instanceof User || $ctx === null) {
            return false;
        }

        if (array_diff($this->cap->requiredScopes(), $ctx->scopes) !== []) {
            return false;
        }
        if (! app(ApiAccess::class)->mode()->allowsModule($this->cap->module)) {
            return false;
        }

        $gate = app(AccessGate::class);
        if ($this->cap->module !== null && ! $gate->allows($user, $this->cap->module, $this->cap->level)) {
            return false;
        }
        foreach ($this->cap->secondaryModules as $module => $level) {
            if (! $gate->allows($user, Module::from($module), $level)) {
                return false;
            }
        }

        return true;
    }

    /** The bound call context, or null outside an authenticated API request (the binding then throws). */
    private function context(): ?ApiContext
    {
        try {
            return app(ApiContext::class);
        } catch (LogicException) {
            return null;
        }
    }

    /** @return array<string, mixed> */
    public function annotations(): array
    {
        return [
            'readOnlyHint' => $this->cap->readOnly,
            'destructiveHint' => $this->cap->destructive,
            'idempotentHint' => $this->cap->readOnly,
            'openWorldHint' => false,
        ];
    }

    /** @return array<string, mixed> */
    public function inputSchema(): array
    {
        $object = app(RuleMapper::class)->object($this->cap->rules);
        foreach ($this->cap->params as $param => $type) {
            $object['properties'][$param] = $type === 'uuid' ? ['type' => 'string', 'format' => 'uuid'] : ['type' => 'integer'];
            $object['required'][] = $param;
        }
        if (Idempotency::accepted($this->cap)) {
            $object['properties']['idempotency_key'] = ['type' => 'string', 'minLength' => 8, 'maxLength' => 80, 'pattern' => '^[A-Za-z0-9._:-]+$', 'description' => Idempotency::DESCRIPTION];
            if (Idempotency::requiredForMcp($this->cap)) {
                $object['required'][] = 'idempotency_key';
            }
        }
        $object['properties'] = (object) ($object['properties'] ?? []);
        $object['additionalProperties'] = false;

        return $object;
    }

    /** @return array<string, mixed>|null */
    public function resultSchema(): ?array
    {
        $schema = app(Exporter::class)->responseSchema($this->cap);
        if ($schema !== null && $this->cap->name === self::TEXT_TOOL) {
            $schema['properties']['data']['properties']['truncated'] = ['type' => 'boolean'];
        }

        return $schema;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $out = [
            'name' => $this->name(),
            'title' => $this->title(),
            'description' => $this->description(),
            'inputSchema' => $this->inputSchema(),
        ];
        $output = $this->resultSchema();
        if ($output !== null) {
            $out['outputSchema'] = $output;
        }
        $out['annotations'] = ['title' => $this->title(), ...$this->annotations()];

        return $out;
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $user = auth('api')->user();
        $ctx = $this->context();
        if (! $user instanceof User || $ctx === null) {
            return Response::error(json_encode((new ApiDenied('unauthenticated'))->body(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
        $locale = $user->preferredLocale();

        $arguments = $request->all();
        $idempotencyKey = $arguments['idempotency_key'] ?? null;
        unset($arguments['idempotency_key']);
        $params = array_intersect_key($arguments, $this->cap->params);
        $input = array_diff_key($arguments, $params);

        $retryAfter = $this->throttle();
        if ($retryAfter !== null) {
            return $this->failure((new ApiDenied('too_many_requests', [], [], ['retry_after' => $retryAfter]))->body($locale));
        }

        $result = app(CapabilityRunner::class)->run($this->cap, $user, $ctx->withVia('mcp'), $input, $params, $idempotencyKey);
        $body = $result['body'];

        if ($result['status'] >= 400) {
            return $this->failure($body);
        }
        if ($body === []) {
            return Response::text('ok');
        }

        $max = (int) config('api.mcp.max_result_bytes');
        if ($this->encoded($body) > $max) {
            if ($this->cap->name !== self::TEXT_TOOL || ($body = $this->cut($body, $max)) === null) {
                $denied = new ApiDenied('validation_failed', [], ['result.too_large']);

                return Response::error(json_encode($denied->body($locale), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                    ."\nThe result is too large for one tool call. Call this tool again with a smaller limit or a narrower filter.");
            }
        }

        return Response::structured($body);
    }

    /**
     * The capability's named limiter, with the key derivation of Laravel's ThrottleRequests, so a grant has one budget
     * for REST and MCP. Returns the seconds to wait when the budget is used up, otherwise counts this call.
     */
    private function throttle(): ?int
    {
        $name = 'api-'.$this->cap->throttle;
        $limiter = RateLimiter::limiter($name);
        if ($limiter === null) {
            return null;
        }
        $limits = $limiter(request());
        if ($limits instanceof Unlimited || ! (is_array($limits) || $limits instanceof Limit)) {
            return null;
        }

        foreach (Collection::wrap($limits) as $limit) {
            $key = md5($name.$limit->key);
            if (RateLimiter::tooManyAttempts($key, $limit->maxAttempts)) {
                return max(1, RateLimiter::availableIn($key));
            }
            RateLimiter::hit($key, $limit->decaySeconds);
        }

        return null;
    }

    /** @param  array<string, mixed>  $body */
    private function failure(array $body): Response
    {
        return Response::error(json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** @param  array<string, mixed>  $body */
    private function encoded(array $body): int
    {
        return strlen((string) json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Cuts the page texts of a document-text body at a UTF-8 boundary so the JSON fits, and flags it.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>|null null when even the shell does not fit
     */
    private function cut(array $body, int $max): ?array
    {
        $pages = $body['data']['pages'] ?? null;
        if (! is_array($pages)) {
            return null;
        }
        $body['data']['truncated'] = true;
        $shell = $body;
        $shell['data']['pages'] = array_map(fn (array $p) => ['page' => $p['page'] ?? 0, 'text' => ''], $pages);
        $remaining = $max - $this->encoded($shell) - 64;
        if ($remaining <= 0) {
            return null;
        }

        $kept = [];
        foreach ($pages as $page) {
            $text = (string) ($page['text'] ?? '');
            $cost = fn (string $t) => strlen((string) json_encode($t, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) - 2;
            if ($remaining <= 0) {
                break;
            }
            if ($cost($text) > $remaining) {
                $text = mb_strcut($text, 0, $remaining, 'UTF-8');
                while ($text !== '' && $cost($text) > $remaining) {
                    $text = mb_strcut($text, 0, (int) (strlen($text) * 0.9), 'UTF-8');
                }
                $remaining = 0;
            } else {
                $remaining -= $cost($text);
            }
            $kept[] = [...$page, 'text' => $text];
        }
        $body['data']['pages'] = $kept;

        return $this->encoded($body) <= $max ? $body : null;
    }
}
