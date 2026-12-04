<?php

use App\Access\AccessLevel;
use App\Access\Module;
use App\Access\Preset;
use App\Api\CapabilityRunner;
use App\Models\FinanceAccount;
use App\Models\MedicalSubject;
use App\Models\Task;
use App\Models\User;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\Support\McpClient;
use Tests\Support\OauthFlow;

/*
 * Phase 19 log scan. Canary payloads (all start with RTLCANARY) travel through representative flows: free text written
 * and read over MCP and REST, a canary in a query string, in a rejected body, as an invalid bearer, in a failing
 * request and in a forced server error. None of them may appear in an application log line, a log event, audit_logs,
 * failed_jobs, jobs, sessions, notifications or the response of an error. (They legitimately live in their own domain
 * table, e.g. tasks.title: that is the data itself and is asserted to prove the flow really ran.)
 */

beforeEach(function () {
    Notification::fake();
    config(['app.url' => 'https://fh.example', 'app.debug' => false]);
    $this->logFile = storage_path('logs/redteam-scan-test.log');
    File::delete($this->logFile);
    config(['logging.default' => 'single', 'logging.channels.single.path' => $this->logFile, 'logging.channels.single.level' => 'debug']);
    Log::forgetChannel('single');
});

afterEach(function () {
    File::delete($this->logFile);
    EncryptCookies::flushState();
});

/** @return array<string, string> sink name => text */
function rtlSinks(string $logFile, array $logged): array
{
    $table = fn (string $t) => ! Schema::hasTable($t) ? '' : DB::table($t)->get()->map(fn ($r) => json_encode((array) $r))->implode("\n");

    return [
        'laravel log file' => is_file($logFile) ? (string) file_get_contents($logFile) : '',
        'log events' => json_encode($logged),
        'audit_logs' => $table('audit_logs'),
        'sessions' => $table('sessions'),
        'failed_jobs' => $table('failed_jobs'),
        'jobs' => $table('jobs'),
        'notifications' => $table('notifications'),
        'notification_outbox' => $table('notification_outbox'),
    ];
}

/** @param  array<string, string>  $needles name => text */
function rtlFindings(array $needles, array $sinks): array
{
    $found = [];
    foreach ($sinks as $sink => $text) {
        foreach ($needles as $name => $needle) {
            if ($needle !== '' && str_contains($text, $needle)) {
                $found[] = "$name in $sink";
            }
        }
    }

    return $found;
}

test('canary payloads in bodies, queries, bearers, failures and a forced server error reach no log, audit row, job or session', function () {
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged) {
        $logged[] = ['message' => $e->message, 'context' => $e->context, 'exception' => isset($e->context['exception']) ? (string) $e->context['exception'] : ''];
    });
    Log::info('redteam scan probe');

    $member = User::factory()->withPreset(Preset::Parent)->withGrant(Module::Finance, AccessLevel::Edit)->withGrant(Module::Health, AccessLevel::Edit)->create(['locale' => 'en']);
    $c = OauthFlow::connect($this, $member, ['todo:read', 'todo:write', 'finance:read', 'finance:write', 'health:read', 'health:write']);
    $bearer = $c['access_token'];
    $rid = bin2hex(random_bytes(6));
    $canary = fn (string $what) => "RTLCANARY-{$what}-{$rid}";
    $account = FinanceAccount::factory()->withMembers($member)->create();
    $subject = MedicalSubject::factory()->withMember($member)->create();
    $mcp = new McpClient($this, $bearer);
    $rest = function (string $method, string $url, array $body = [], ?string $token = null) use ($bearer) {
        app('auth')->forgetGuards();
        app()->forgetScopedInstances();

        return test()->json($method, $url, $body, ['Authorization' => 'Bearer '.($token ?? $bearer), 'Accept' => 'application/json']);
    };

    // Free text written over MCP and REST, then read back.
    $mcp->callTool('todo_create_task', ['title' => $canary('mcp-title'), 'idempotency_key' => 'rtl-0001'.$rid]);
    $mcp->callTool('todo_list_tasks', ['q' => $canary('mcp-query')]);
    $mcp->callTool('health_create_visit', ['person' => $subject->id, 'visited_on' => '2026-01-02', 'specialty_key' => 'general_practice', 'notes' => $canary('health-notes'), 'idempotency_key' => 'rtl-0002'.$rid]);
    $mcp->callTool('health_get_person', ['person' => $subject->id]);
    $rest('POST', '/api/v1/finance/transactions', ['kind' => 'expense', 'amount' => '3', 'booked_on' => '2026-03-20', 'description' => $canary('finance-desc'), 'account_id' => $account->id]);
    $rest('GET', '/api/v1/finance/transactions?q='.$canary('rest-query').'&account='.$account->id);

    // Failures that echo or carry the values: validation errors, a wrong tool, bad arguments, malformed JSON, an invalid bearer.
    $mcp->callTool('todo_create_task', ['title' => $canary('invalid-args'), 'due_date' => $canary('bad-date'), 'idempotency_key' => 'rtl-0003'.$rid]);
    $mcp->callTool($canary('unknown-tool'), ['x' => $canary('unknown-arg')]);
    $rest('POST', '/api/v1/todo/tasks', ['title' => $canary('rest-invalid'), 'due_date' => $canary('rest-bad-date')])->assertStatus(422);
    $rest('GET', '/api/v1/todo/tasks', [], $canary('bearer'));
    app('auth')->forgetGuards();
    $this->call('POST', '/mcp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$bearer], '{"jsonrpc":"2.0","method":"tools/call","params":{"name":"'.$canary('malformed'));
    (new McpClient($this, $canary('mcp-bearer')))->send('tools/list');

    // A forced server error while a canary is in the request: the response must stay generic and the log free of the payload.
    app()->bind(CapabilityRunner::class, fn () => throw new RuntimeException('forced failure '.$canary('exception-message-not-ours')));
    $res = $rest('POST', '/api/v1/todo/tasks', ['title' => $canary('before-500')]);
    expect($res->getStatusCode())->toBe(500)->and($res->getContent())->not->toContain('RTLCANARY')->and($res->getContent())->not->toContain('forced failure')->and($res->getContent())->not->toContain('vendor/');
    $res = $mcp->callToolRaw('todo_create_task', ['title' => $canary('before-500-mcp'), 'idempotency_key' => 'rtl-0004'.$rid]);
    expect($res->getContent())->not->toContain('vendor/')->and($res->getContent())->not->toContain('/var/www');
    app()->forgetInstance(CapabilityRunner::class);

    // The scanner's needles: the request canaries, and the token secrets themselves (signature part and the whole).
    $needles = [];
    foreach (['mcp-query', 'rest-query', 'invalid-args', 'bad-date', 'unknown-tool', 'unknown-arg', 'rest-invalid', 'rest-bad-date', 'bearer', 'malformed', 'mcp-bearer', 'before-500', 'before-500-mcp'] as $k) {
        $needles[$k] = $canary($k);
    }
    // Written values live in their domain tables by design; they must not be copied into audit rows or logs.
    foreach (['mcp-title', 'health-notes', 'finance-desc'] as $k) {
        $needles[$k] = $canary($k);
    }
    $needles['access token'] = $bearer;
    $needles['access token signature'] = explode('.', $bearer)[2];
    $needles['refresh token'] = $c['refresh_token'];
    $needles['bearer header'] = 'Bearer '.$bearer;

    $sinks = rtlSinks($this->logFile, $logged);
    // Non-vacuous: the flows ran and the sinks recorded them.
    expect(Task::where('title', $canary('mcp-title'))->exists())->toBeTrue()
        ->and(DB::table('medical_visits')->where('notes', $canary('health-notes'))->exists())->toBeTrue()
        ->and(DB::table('finance_transactions')->where('description', $canary('finance-desc'))->exists())->toBeTrue()
        ->and($sinks['laravel log file'])->toContain('redteam scan probe')
        ->and(DB::table('audit_logs')->where('event', 'api_call')->count())->toBeGreaterThan(5)
        ->and(collect($logged)->contains(fn ($l) => str_contains($l['exception'], 'forced failure')))->toBeTrue('the forced error was logged');

    expect(rtlFindings($needles, $sinks))->toBe([]);
});

test('the scan is sensitive: a canary planted in each sink is found', function () {
    $planted = 'RTLCANARY-planted-'.bin2hex(random_bytes(6));
    expect(rtlFindings(['p' => $planted], rtlSinks($this->logFile, [])))->toBe([]);
    Log::error('x '.$planted);
    DB::table('audit_logs')->insert(['event' => 'planted', 'meta' => json_encode(['t' => $planted])]);
    $found = rtlFindings(['p' => $planted], rtlSinks($this->logFile, []));
    expect($found)->toContain('p in laravel log file')->and($found)->toContain('p in audit_logs');
});
