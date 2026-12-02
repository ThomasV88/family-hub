<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Inertia\Inertia;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Inertia middleware for the sessionless /s/{token} pages. It shares only the language, the messages, the app name and
 * an empty error bag: no auth, help, avatars or flash, and nothing here reads the session or the signed-in user.
 */
class HandleSharedLinkInertiaRequests extends Middleware
{
    /** @var string */
    protected $rootView = 'app';

    public function handle(Request $request, Closure $next): SymfonyResponse
    {
        // A public page is never a signed-in page: its props may stay in the browser history.
        Inertia::encryptHistory(false);

        return parent::handle($request, $next);
    }

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        $locale = fn (): string => in_array(app()->getLocale(), SetLocale::SUPPORTED, true) ? app()->getLocale() : 'en';

        return [
            'locale' => $locale,
            'availableLocales' => SetLocale::SUPPORTED,
            'messages' => fn () => json_decode(File::get(lang_path($locale().'.json')), true, flags: JSON_THROW_ON_ERROR),
            'app' => [
                'name' => config('app.name'),
                'env' => app()->environment(),
            ],
            'errors' => (object) [],
        ];
    }
}
