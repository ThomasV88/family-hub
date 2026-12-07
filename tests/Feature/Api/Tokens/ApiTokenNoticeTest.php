<?php

use App\Api\Tokens\ApiClientProvisioner;
use App\Api\Tokens\ApiTokenService;
use App\Api\Tokens\Lifetime;
use App\Audit\AuditEvent;
use App\Models\ApiGrant;
use App\Models\AuditEntry;
use App\Models\User;
use App\Notifications\ApiTokenCreatedNotification;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    app(ApiClientProvisioner::class)->ensure();
});

test('the audit events are content free security events', function () {
    foreach ([AuditEvent::ApiTokenCreated, AuditEvent::ApiTokenRevoked, AuditEvent::ApiTokensRevokedAll] as $e) {
        expect($e->group())->toBe('security');
    }
    expect(AuditEvent::ApiTokenCreated->metaKeys())->toBe(['grant', 'holder', 'lifetime', 'scopes', 'sensitive'])
        ->and(AuditEvent::ApiTokenRevoked->metaKeys())->toBe(['grant', 'holder'])
        ->and(AuditEvent::ApiTokensRevokedAll->metaKeys())->toBe(['count']);
});

test('create, revoke and revoke-all write audit rows without the token or its name', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $service = app(ApiTokenService::class);

    $issued = $service->create($admin, 'Secret garage name', ['todo:read', 'finance:read'], Lifetime::D90);
    $service->revoke($admin, $issued->grant);
    $service->revokeAll($admin);

    $rows = AuditEntry::orderBy('id')->get();
    expect($rows->pluck('event')->all())->toBe(['api_token_created', 'api_token_revoked', 'api_tokens_revoked_all'])
        ->and($rows[0]->meta)->toEqual(['grant' => $issued->grant->id, 'holder' => $admin->id, 'lifetime' => 'd90', 'scopes' => 2, 'sensitive' => '1'])
        ->and($rows[2]->meta)->toEqual(['count' => 0]);
    $json = json_encode($rows);
    expect($json)->not->toContain(substr($issued->plainText, 0, 20))->not->toContain('Secret garage name');
});

test('creating a token notifies the creating admin once, in their language, without the token', function (string $locale, string $subject) {
    Notification::fake();
    $admin = User::factory()->admin()->create(['locale' => $locale]);

    $issued = app(ApiTokenService::class)->create($admin, 'Home script', ['todo:read', 'todo:write'], Lifetime::Y1);

    Notification::assertSentToTimes($admin, ApiTokenCreatedNotification::class, 1);
    Notification::assertSentTo($admin, ApiTokenCreatedNotification::class, function ($n) use ($admin, $subject, $issued) {
        $mail = $n->toMail($admin);
        $text = $mail->subject.' '.implode(' ', $mail->introLines);

        expect($mail->subject)->toBe($subject)
            ->and($text)->toContain('Home script')->toContain('todo:read, todo:write')
            ->and($text)->not->toContain(substr($issued->plainText, 0, 20));

        return true;
    });
})->with([
    ['en', 'A new API token was created'],
    ['sk', 'Bol vytvorený nový API token'],
    ['pl', 'Utworzono nowy token API'],
]);

test('the lifetime label is rendered per lifetime', function () {
    $admin = User::factory()->admin()->create(['locale' => 'en']);

    $mail = (new ApiTokenCreatedNotification('n', ['todo:read'], 'unlimited'))->toMail($admin);

    expect(implode(' ', $mail->introLines))->toContain('until revoked');
});

test('staging audit flags grants and Passport rows of a real user', function () {
    $synthetic = User::factory()->create(['email' => 'a.1@example.test']);
    ApiGrant::factory()->create(['user_id' => $synthetic->id]);
    $this->artisan('staging:audit')->assertExitCode(0);

    $real = User::factory()->create(['email' => 'user@real.sk']);
    ApiGrant::factory()->create(['user_id' => $real->id]);
    $this->artisan('staging:audit')->expectsOutputToContain('non-synthetic api_grants')->assertExitCode(1);
});

test('a token for another member mails the creating admin only and names the holder', function (string $locale) {
    Notification::fake();
    $admin = User::factory()->admin()->create(['locale' => $locale]);
    $peter = User::factory()->create(['name' => 'Peter Novak']);

    app(ApiTokenService::class)->create($admin, 'Peter script', ['todo:read'], Lifetime::D30, $peter);

    Notification::assertSentToTimes($admin, ApiTokenCreatedNotification::class, 1);
    Notification::assertNotSentTo($peter, ApiTokenCreatedNotification::class);
    Notification::assertSentTo($admin, ApiTokenCreatedNotification::class, function ($n) use ($admin) {
        expect(implode(' ', $n->toMail($admin)->introLines))->toContain('Peter Novak');

        return true;
    });
})->with(['en', 'sk', 'pl']);

test('a self token has no holder line', function () {
    $admin = User::factory()->admin()->create(['locale' => 'en']);

    $mail = (new ApiTokenCreatedNotification('n', ['todo:read'], 'd30'))->toMail($admin);

    expect(implode(' ', $mail->introLines))->not->toContain('acts as');
});
