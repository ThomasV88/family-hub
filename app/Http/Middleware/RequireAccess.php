<?php

namespace App\Http\Middleware;

use App\Access\AccessGate;
use App\Access\AccessLevel;
use App\Access\Module;
use App\Api\ApiContext;
use App\Api\ApiDenied;
use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Security\SafeIntended;
use App\Security\SensitiveGate;
use App\Security\SensitiveSession;
use App\Security\StaleGateResponse;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route rule guard (alias `access`):
 *   access:public | access:guest | access:authenticated | access:admin | access:module,<module>,<level> | access:recent
 *   | access:api (a member who may connect AI apps: User::mayUseApi) | access:bearer (a request authenticated by the api guard
 *   with a bound ApiContext; fail-closed marker for the sessionless /mcp routes)
 * `recent` demands a signed-in member whose last proof of identity is inside the confirm window.
 * Anything unknown or malformed denies (fail closed).
 */
class RequireAccess
{
    public function __construct(private readonly AccessGate $gate, private readonly AuditLogger $audit) {}

    public function handle(Request $request, Closure $next, string $rule, ?string $module = null, ?string $level = null): Response
    {
        // Before asking for the user: public routes (the sessionless /s/ links) must not touch the auth guard at all.
        if ($rule === 'public') {
            return $next($request);
        }

        if ($rule === 'bearer') {
            // Sessionless transport: never touches the web guard, never redirects.
            if ($request->user('api') === null || ! app()->bound(ApiContext::class)) {
                throw new ApiDenied('unauthenticated', ['WWW-Authenticate' => 'Bearer']);
            }

            return $next($request);
        }

        $user = $request->user();

        if ($rule === 'guest') {
            return $user ? redirect('/') : $next($request);
        }

        $moduleEnum = null;
        $levelEnum = null;
        if ($rule === 'module') {
            $moduleEnum = $module !== null ? Module::tryFrom($module) : null;
            $levelEnum = $level !== null ? AccessLevel::fromLabel($level) : null;
            $allowed = $moduleEnum && $levelEnum && $this->gate->allows($user, $moduleEnum, $levelEnum);
        } elseif ($rule === 'authenticated') {
            $allowed = $user !== null;
        } elseif ($rule === 'admin') {
            $allowed = $this->gate->isAdmin($user);
        } elseif ($rule === 'api') {
            $allowed = $user?->mayUseApi() === true;
        } elseif ($rule === 'recent') {
            $allowed = $user !== null;
        } else {
            $allowed = false;
        }

        if ($user === null) {
            return $this->toLogin($request);
        }

        if ($rule === 'recent' && ! app(SensitiveSession::class)->recentlyConfirmed()) {
            return $this->toConfirm($request);
        }

        if ($allowed && $moduleEnum !== null && $moduleEnum->sensitive()) {
            // After the allow decision (no-access members get 403, never a redirect), before the audit write
            // (a bounced request is not a read or a write).
            $bounce = app(SensitiveGate::class)->check($request, $user);
            if ($bounce !== null) {
                return $bounce;
            }
        }

        $this->afterDecision($request, $moduleEnum, $levelEnum, (bool) $allowed);

        abort_unless($allowed, 403);

        return $next($request);
    }

    /**
     * Audit write for health and finance, before the controller runs. Deliberately not wrapped in a
     * try/catch: if the row cannot be written the request fails (fail closed).
     */
    protected function afterDecision(Request $request, ?Module $module, ?AccessLevel $level, bool $allowed): void
    {
        if ($module === null || ! $module->audited()) {
            return;
        }

        $user = $request->user();

        if (! $allowed) {
            $this->audit->record(AuditEvent::AccessDenied, $user, $level ? ['level' => $level->label()] : [], null, $module);

            return;
        }

        // The document search is a POST only so that the query stays out of the URL; it reads, so it is audited as a read.
        $write = ! in_array($request->method(), ['GET', 'HEAD'], true) && $request->route()?->getName() !== 'health.search';

        // Thumbnails are fetched one per <img>; the person page and the file download already carry the subject row.
        if ($module === Module::Health && ! $write && $request->route()?->getName() === 'health.documents.preview') {
            return;
        }

        $this->audit->record(AuditEvent::forModule($module, $write), $user, $this->healthSubjectMeta($request, $module), null, $module);
    }

    /**
     * Which person and document a health request targets, so the log can answer "who opened whose record". Only
     * UUID-shaped route values are recorded (an id the request made up is still just an id, never content).
     *
     * @return array<string, string>
     */
    private function healthSubjectMeta(Request $request, Module $module): array
    {
        if ($module !== Module::Health) {
            return [];
        }
        $meta = [];
        foreach (['person' => 'subject', 'document' => 'document'] as $param => $key) {
            $value = $request->route($param);
            if (is_string($value) && Str::isUuid($value)) {
                $meta[$key] = strtolower($value);
            }
        }

        return $meta;
    }

    /** Stale proof of identity: 423 for JSON callers and Inertia writes (answered in place), otherwise to the confirm page (no audit row). */
    private function toConfirm(Request $request): Response
    {
        if (($request->expectsJson() && ! $request->header('X-Inertia')) || StaleGateResponse::inertiaWrite($request)) {
            return StaleGateResponse::make('confirm_required', $request->user());
        }

        $back = $request->isMethod('GET') ? $request->fullUrl() : (string) url()->previous();
        SafeIntended::remember($request, $back);

        return redirect(url('/confirm-access'));
    }

    private function toLogin(Request $request): Response
    {
        $cookie = config('session.cookie');
        $sent = $request->cookies->get($cookie);
        // A cookie whose session no longer exists makes StartSession issue a new id.
        if (is_string($sent) && $sent !== '' && $sent !== $request->session()->getId()) {
            $request->session()->flash('status', 'session_ended');
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            abort(401);
        }

        return $request->isMethod('GET') ? redirect()->guest('/login') : redirect('/login');
    }
}
