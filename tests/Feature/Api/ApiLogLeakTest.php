<?php

use App\Access\AccessLevel;
use App\Api\Capability;
use App\Api\CapabilityRegistry;
use App\Api\Tokens\ApiClientProvisioner;
use App\Audit\AuditLogger;
use App\Http\Controllers\Api\CapabilityController;
use App\Models\User;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\Support\Api\ThrowingHandler;
use Tests\Support\ApiActor;
use Tests\Support\FailingAuditLogger;

beforeEach(function () {
    app(ApiClientProvisioner::class)->ensure();

    // Real file logging for this test, in the directory production uses.
    $this->logFile = storage_path('logs/api-leak-test.log');
    File::delete($this->logFile);
    config(['logging.default' => 'single', 'logging.channels.single.path' => $this->logFile, 'logging.channels.single.level' => 'debug']);

    // A test-only capability whose handler throws, registered through a replacement registry (no seam in production code).
    $boom = new Capability(
        name: 'api_boom', module: null, method: 'GET', uri: 'boom', scopes: [], level: AccessLevel::None,
        handler: ThrowingHandler::class, description: 'test', rules: ['what' => ['nullable', 'string']],
        coversReason: 'test only capability', readOnly: true,
    );
    $this->app->instance(CapabilityRegistry::class, new class($boom) extends CapabilityRegistry
    {
        public function __construct(private Capability $extra) {}

        public function all(): array
        {
            return [...parent::all(), $this->extra];
        }
    });
    Route::middleware('api')->prefix('api')->get('v1/boom', CapabilityController::class)
        ->defaults('_capability', 'api_boom')->middleware(['capability', 'throttle:api-default'])->name('api.api_boom');
});

afterEach(fn () => File::delete($this->logFile));

/** @return array<string, int> size of every log file under storage/logs (older content is not this test's business) */
function logOffsets(): array
{
    $offsets = [];
    foreach (glob(storage_path('logs/*.log')) ?: [] as $file) {
        $offsets[$file] = filesize($file);
    }

    return $offsets;
}

/** What every log file under storage/logs gained since $offsets was taken. */
function logGrowth(array $offsets): string
{
    $text = '';
    foreach (glob(storage_path('logs/*.log')) ?: [] as $file) {
        $from = $offsets[$file] ?? 0;
        if (filesize($file) > $from) {
            $handle = fopen($file, 'rb');
            fseek($handle, $from);
            $text .= stream_get_contents($handle);
            fclose($handle);
        }
    }

    return $text;
}

/** @return list<string> pieces of the secret that must never show up anywhere */
function secretPieces(string $jwt): array
{
    $pieces = [$jwt, 'Bearer '.$jwt, explode('.', $jwt)[1], explode('.', $jwt)[2]];
    for ($i = 0; $i + 20 <= strlen($jwt); $i += 10) {
        $pieces[] = substr($jwt, $i, 20);
    }

    // The JWT header is the same fixed text for every token and not a secret: skip pieces inside it.
    return array_values(array_filter($pieces, fn ($p) => $p === $jwt || ! str_contains(explode('.', $jwt)[0], $p)));
}

test('a handler exception on a Bearer call is a 500 envelope and leaves neither token nor header in logs or report context', function () {
    $jwt = ApiActor::token(User::factory()->admin()->create(), []);
    $offsets = logOffsets();
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
        $logged[] = ['message' => $event->message, 'context' => $event->context, 'exception' => isset($event->context['exception']) ? (string) $event->context['exception'] : ''];
    });
    $reported = [];
    $this->app->make(ExceptionHandler::class)->reportable(function (Throwable $e) use (&$reported) {
        $reported[] = $e;
    });

    $response = $this->getJson('/api/v1/boom?what=boom', ['Authorization' => 'Bearer '.$jwt, 'Accept' => 'application/json']);

    expect($response->status())->toBe(500)
        ->and($response->json('error.code'))->toBe('server_error')
        ->and($response->getContent())->not->toContain('LEAK-MARKER');

    $everything = logGrowth($offsets).json_encode($logged).implode("\n", array_map(fn ($e) => (string) $e.' '.$e->getMessage(), $reported));
    expect($logged)->not->toBe([], 'the exception was reported, so the scan is not vacuous');
    expect($everything)->not->toContain('Bearer ')
        ->and(preg_match('/authorization["\']?\s*(=>|:)/i', $everything))->toBe(0);
    foreach (secretPieces($jwt) as $piece) {
        expect($everything)->not->toContain($piece);
    }
});

test('an uncaught exception (failed audit write) is a server_error 500 without the exception message or token', function () {
    $jwt = ApiActor::token(User::factory()->admin()->create(), []);
    $offsets = logOffsets();
    $this->app->instance(AuditLogger::class, new FailingAuditLogger);

    $response = $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$jwt, 'Accept' => 'application/json']);

    expect($response->status())->toBe(500)
        ->and($response->json('error.code'))->toBe('server_error')
        ->and($response->getContent())->not->toContain('audit write failed')->not->toContain($jwt);
    foreach (secretPieces($jwt) as $piece) {
        expect(logGrowth($offsets))->not->toContain($piece);
    }
});

test('a 401 with a garbage token leaves no trace of it', function () {
    $offsets = logOffsets();
    $garbage = 'garbage'.bin2hex(random_bytes(20)).'.payload'.bin2hex(random_bytes(20)).'.sig'.bin2hex(random_bytes(20));

    $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$garbage])->assertUnauthorized();

    expect(logGrowth($offsets))->not->toContain($garbage)->not->toContain(substr($garbage, 0, 20));
});
