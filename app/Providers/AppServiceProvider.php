<?php

namespace App\Providers;

use App\Access\AccessGate;
use App\Api\ApiAccess;
use App\Api\ApiContext;
use App\Api\ApiDenied;
use App\Api\ApiScopes;
use App\Medical\Ai\Agents\AgentRegistry;
use App\Models\Task;
use App\Oauth\RotatingRefreshTokenRepository;
use App\Observers\TaskReminderObserver;
use App\Push\PushSender;
use App\Push\WebPushSender;
use App\Recurrence\RecurrenceEngine;
use App\Recurrence\RRuleRecurrenceEngine;
use App\Shopping\Mail\ShoppingListMailer;
use App\Support\RequestInput;
use Carbon\CarbonInterval;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Passport\Bridge\RefreshTokenRepository;
use Laravel\Passport\Passport;
use LogicException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(AccessGate::class);
        $this->app->scoped(ApiAccess::class);
        $this->app->scoped(ApiContext::class, fn () => ApiContext::unbound());
        $this->app->singleton(RecurrenceEngine::class, RRuleRecurrenceEngine::class);
        $this->app->singleton(AgentRegistry::class);
        $this->app->bind(PushSender::class, WebPushSender::class);

        // The API is Bearer-token only and mounts its own routes (Phase 17); Passport's OAuth routes stay off.
        Passport::ignoreRoutes();

        // Rotating refresh tokens with a 10 s grace and reuse detection (phase 18). Passport resolves the repository from the container.
        $this->app->bind(RefreshTokenRepository::class, RotatingRefreshTokenRepository::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Password::defaults(function () {
            $rule = Password::min(12);

            return $this->app->environment(['production', 'staging']) ? $rule->uncompromised() : $rule;
        });

        Task::observe(TaskReminderObserver::class);

        $this->configurePassport();
        $this->configureRememberDuration();
        $this->configureLoginLimiter();
        $this->configureShoppingMailLimiter();
        $this->configureShoppingShareLimiters();
        $this->configureApiLimiters();
        $this->configureOauthLimiters();
    }

    /** Signing keys, scope vocabulary and token lifetimes (the 1-year Passport defaults are overridden, T-17-04). */
    private function configurePassport(): void
    {
        Passport::loadKeysFrom((string) config('api.keys_path'));
        Passport::tokensCan(ApiScopes::passportScopes());
        Passport::tokensExpireIn(CarbonInterval::minutes((int) config('api.access_token_minutes')));
        Passport::refreshTokensExpireIn(CarbonInterval::days((int) config('api.refresh_token_days')));
        Passport::personalAccessTokensExpireIn(CarbonInterval::days((int) config('api.personal_default_days')));
    }

    /** Remember cookie lives 30 days (the framework default is 400 days). */
    private function configureRememberDuration(): void
    {
        Auth::resolved(function ($auth) {
            $auth->guard('web')->setRememberDuration(43200);
        });
    }

    /** E-mailing a shopping list: per user per hour and per day; refusals are a translated 429 (key in the body). */
    private function configureShoppingMailLimiter(): void
    {
        RateLimiter::for('shopping-mail', function (Request $request) {
            $respond = fn (Request $r, array $headers) => ShoppingListMailer::limitResponse($headers);
            $by = (string) ($request->user()?->id ?? $request->ip());

            return [
                Limit::perHour((int) config('shopping.mail.per_user_hour'))->by('shopping-mail-h:'.$by)->response($respond),
                Limit::perDay((int) config('shopping.mail.per_user_day'))->by('shopping-mail-d:'.$by)->response($respond),
            ];
        });
    }

    /** Public shopping links: per IP and never keyed by the token (the key may reach the cache store). */
    private function configureShoppingShareLimiters(): void
    {
        RateLimiter::for('shopping-share-read', fn (Request $request) => Limit::perMinute((int) config('shopping.share.read_per_minute'))->by('ssr:'.$request->ip()));
        RateLimiter::for('shopping-share-write', fn (Request $request) => Limit::perMinute((int) config('shopping.share.write_per_minute'))->by('ssw:'.$request->ip()));
    }

    private function configureLoginLimiter(): void
    {
        $respond = function (Request $request, array $headers) {
            event(new Lockout($request));

            $seconds = (int) ($headers['Retry-After'] ?? 60);

            return back()
                ->withErrors(['throttle' => (string) max(1, (int) ceil($seconds / 60))])
                ->onlyInput('email');
        };

        RateLimiter::for('login', function (Request $request) use ($respond) {
            $email = RequestInput::email($request);

            // The strict limits are keyed on email AND ip, so a stranger hammering a known address from
            // elsewhere cannot lock the real owner out. Only a much higher cross-IP per-email ceiling
            // remains (distributed guessing); hitting it fires Lockout, which is audited.
            return [
                Limit::perMinute(5)->by($email.'|'.$request->ip())->response($respond),
                Limit::perMinutes(15, 10)->by('email-ip-15m:'.$email.'|'.$request->ip())->response($respond),
                Limit::perHour(50)->by('email:'.$email)->response($respond),
                Limit::perMinute(30)->by('ip:'.$request->ip())->response($respond),
            ];
        });
    }

    /**
     * REST API limits per token (grant id, never the IP), selected by the capability's `throttle` field. The key holds the
     * grant id only. Refusals are the 429 envelope.
     */
    private function configureApiLimiters(): void
    {
        $respond = fn (Request $request, array $headers) => response()->json((new ApiDenied('too_many_requests'))->body(), 429, $headers);
        $grant = fn () => (string) app(ApiContext::class)->grant->getKey();

        RateLimiter::for('api-default', fn () => Limit::perMinute((int) config('api.throttles.default'))->by('api-default:'.$grant())->response($respond));
        RateLimiter::for('api-sensitive', fn () => Limit::perMinute((int) config('api.throttles.sensitive'))->by('api-sensitive:'.$grant())->response($respond));
        RateLimiter::for('api-ai', fn () => [
            Limit::perHour((int) config('api.throttles.ai_hour'))->by('api-ai-h:'.$grant())->response($respond),
            Limit::perDay((int) config('api.throttles.ai_day'))->by('api-ai-d:'.$grant())->response($respond),
        ]);
    }

    /**
     * OAuth and MCP limits. Keys never hold a token, code or secret. Refusals on the oauth endpoints are RFC 6749 JSON.
     * oauth-token: per client_id (a UUID only, so the shared egress IPs of ChatGPT/Claude do not starve each other) and a
     * looser per-IP ceiling so random client_id values cannot open unlimited fresh buckets.
     */
    private function configureOauthLimiters(): void
    {
        $oauth = fn (Request $request, array $headers) => response()->json(['error' => 'temporarily_unavailable'], 429, array_intersect_key($headers, ['Retry-After' => 1]));

        RateLimiter::for('oauth-token', function (Request $request) use ($oauth) {
            $clientId = (string) $request->input('client_id');
            $by = preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $clientId) === 1 ? $clientId : (string) $request->ip();

            return [
                Limit::perMinute((int) config('oauth.token_per_minute'))->by('oauth-token:'.$by)->response($oauth),
                Limit::perMinute((int) config('oauth.token_per_minute_ip'))->by('oauth-token-ip:'.$request->ip())->response($oauth),
            ];
        });
        RateLimiter::for('oauth-register', fn (Request $request) => Limit::perMinute((int) config('oauth.dcr.per_minute'))->by('oauth-register:'.$request->ip())->response($oauth));

        $respond = fn (Request $request, array $headers) => response()->json((new ApiDenied('too_many_requests'))->body(), 429, $headers);
        RateLimiter::for('mcp-transport', function (Request $request) use ($respond) {
            // The route throttle runs after the group's auth middleware, which binds the context; unbound falls back to the IP.
            try {
                $by = 'g'.app(ApiContext::class)->grant->getKey();
            } catch (LogicException) {
                $by = 'ip'.$request->ip();
            }

            return Limit::perMinute((int) config('api.mcp.transport_per_minute'))->by('mcp-transport:'.$by)->response($respond);
        });
    }
}
