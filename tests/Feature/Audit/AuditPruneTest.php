<?php

use App\Console\Commands\AuditPrune;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('deletes rows older than 2 years and keeps newer ones', function () {
    DB::table('audit_logs')->insert([
        ['event' => 'login_success', 'occurred_at' => now()->subYears(2)->subDay()],
        ['event' => 'login_failed', 'occurred_at' => now()->subYears(2)->addDay()],
        ['event' => 'lockout', 'occurred_at' => now()],
    ]);

    $this->artisan('audit:prune')->assertExitCode(0);

    expect(DB::table('audit_logs')->pluck('event')->all())->toEqualCanonicalizing(['login_failed', 'lockout']);
});

it('keeps api_call rows 1 year and every other row 2 years', function () {
    DB::table('audit_logs')->insert([
        ['event' => 'api_call', 'occurred_at' => now()->subYear()->subDay()],
        ['event' => 'api_call', 'occurred_at' => now()->subYear()->addDay()],
        ['event' => 'login_success', 'occurred_at' => now()->subYear()->subDay()],
        ['event' => 'login_success', 'occurred_at' => now()->subYears(2)->subDay()],
        ['event' => 'api_consent_recorded', 'occurred_at' => now()->subYear()->subDay()],
        ['event' => 'api_token_created', 'occurred_at' => now()->subYear()->subDay()],
        ['event' => 'api_consent_recorded', 'occurred_at' => now()->subYears(2)->subDay()],
    ]);

    $this->artisan('audit:prune')->assertExitCode(0);

    expect(DB::table('audit_logs')->where('event', 'api_call')->count())->toBe(1)
        ->and(DB::table('audit_logs')->where('event', 'api_call')->where('occurred_at', '>', now()->subYear())->count())->toBe(1)
        ->and(DB::table('audit_logs')->whereIn('event', ['login_success', 'api_consent_recorded', 'api_token_created'])->count())->toBe(3)
        ->and(DB::table('audit_logs')->count())->toBe(4);
});

it('refuses to run as the app role', function () {
    Artisan::registerCommand(new class extends AuditPrune
    {
        protected function currentRole(): string
        {
            return 'fh_app';
        }
    });
    DB::table('audit_logs')->insert(['event' => 'login_success', 'occurred_at' => now()->subYears(3)]);

    $this->artisan('audit:prune')
        ->expectsOutput('audit:prune must run with the owner role (migrate service)')
        ->assertExitCode(1);

    expect(DB::table('audit_logs')->count())->toBe(1);
});
