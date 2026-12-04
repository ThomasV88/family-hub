<?php

use App\Access\Preset;
use App\Models\User;
use App\Models\Wish;
use App\Models\WishlistGroup;
use App\Models\WishlistManager;
use App\Models\WishUrl;
use App\Wishlist\Catalog\FetchLinkPreview;
use App\Wishlist\Catalog\FetchWishImage;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ApiActor;
use Tests\Support\ImageFixtures;
use Tests\Support\WishlistPrivacy;

// Wish pictures and link previews through the API (plan 17-35). Disk and queue are faked; no network is ever touched.

beforeEach(function () {
    Storage::fake('local');
    Queue::fake();
    $this->withoutMiddleware(PreventRequestForgery::class);
});

function wmH(User $user, array $scopes = ['wishlist:read', 'wishlist:write'])
{
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();

    return ApiActor::headers($user, $scopes);
}

function wmUser(string $name, Preset $preset = Preset::Parent): User
{
    return User::factory()->withPreset($preset)->create(['name' => $name]);
}

function wmFile(string $bytes, string $name = 'pic.png'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $bytes);
}

function wmWithImage(Wish $wish): Wish
{
    WishlistPrivacy::ensureImage($wish);

    return $wish->fresh();
}

test('the owner, a manager and a giver download a visible wish picture and an outsider gets 404', function () {
    $owner = wmUser('Olga');
    $manager = wmUser('Milan');
    WishlistManager::factory()->create(['owner_id' => $owner->id, 'manager_id' => $manager->id]);
    $giver = wmUser('Gita', Preset::Child);
    $wish = wmWithImage(Wish::factory()->create(['owner_id' => $owner->id]));
    $url = "/api/v1/wishlist/wishes/{$wish->id}/image";

    foreach ([$owner, $manager, $giver] as $viewer) {
        $r = $this->get("$url?variant=full", wmH($viewer, ['wishlist:read']))->assertOk();
        expect($r->streamedContent())->toBe('FULL-'.$wish->id)
            ->and($r->headers->get('Content-Type'))->toContain('image/jpeg')
            ->and($r->headers->get('Content-Disposition'))->toContain('attachment');
        expect($this->get("$url?variant=thumb", wmH($viewer, ['wishlist:read']))->streamedContent())->toBe('THUMB-'.$wish->id);
    }

    // A wish of a group the caller does not belong to, and an unknown id, are the same 404; a missing variant is a 422.
    $group = WishlistGroup::factory()->withMembers([wmUser('Hanna')])->shared()->create();
    $hidden = wmWithImage(Wish::factory()->forGroup($group)->create());
    $this->get("/api/v1/wishlist/wishes/{$hidden->id}/image?variant=full", wmH($owner, ['wishlist:read']))->assertNotFound();
    $this->get('/api/v1/wishlist/wishes/999999/image?variant=full', wmH($owner, ['wishlist:read']))->assertNotFound();
    $this->get($url, wmH($owner, ['wishlist:read']))->assertStatus(422);
    $none = Wish::factory()->create(['owner_id' => $owner->id]);
    $this->get("/api/v1/wishlist/wishes/{$none->id}/image?variant=full", wmH($owner, ['wishlist:read']))->assertNotFound();
    $this->get("$url?variant=full", wmH($owner, ['wishlist:write']))->assertForbidden();
});

test('a received wish picture is visible to the recipient side only, like the web', function () {
    $owner = wmUser('Olga');
    $giver = wmUser('Gita', Preset::Child);
    $wish = wmWithImage(Wish::factory()->create(['owner_id' => $owner->id, 'received_at' => now()]));
    $url = "/api/v1/wishlist/wishes/{$wish->id}/image?variant=full";

    $this->get($url, wmH($owner, ['wishlist:read']))->assertOk();
    $this->get($url, wmH($giver, ['wishlist:read']))->assertNotFound();
});

test('the picture the recipient downloads is byte-identical before and after a giver reserves', function () {
    $ctx = WishlistPrivacy::scenario();
    $wish = wmWithImage($ctx['wish']);
    $url = "/api/v1/wishlist/wishes/{$wish->id}/image?variant=full";

    $before = $this->get($url, wmH($ctx['owner'], ['wishlist:read']));
    $beforeBody = $before->streamedContent();
    $beforeHeaders = $before->headers->all();
    WishlistPrivacy::seedReservationWithCoBuy($wish, $ctx['giver'], $ctx['giver2']);
    $after = $this->get($url, wmH($ctx['owner'], ['wishlist:read']));

    expect($after->streamedContent())->toBe($beforeBody);
    foreach (['content-type', 'content-disposition', 'cache-control', 'content-length'] as $header) {
        expect($after->headers->get($header))->toBe($before->headers->get($header), $header);
    }
    expect(json_encode(array_keys($beforeHeaders)))->not->toContain('reserv');
});

test('an upload is re-encoded and stored as uploaded, a disguised file is refused with a message key', function () {
    $owner = wmUser('Olga');
    $wish = Wish::factory()->create(['owner_id' => $owner->id]);
    $url = "/api/v1/wishlist/wishes/{$wish->id}/image";

    $this->post($url, ['image' => wmFile(ImageFixtures::jpegWithExif(6, 800, 600))], wmH($owner))->assertOk()
        ->assertExactJson(['id' => $wish->id, 'has_image' => true]);
    $row = $wish->fresh();
    expect($row->image_source)->toBe('uploaded')->and($row->image_status)->toBe('ready');
    expect(str_contains(Storage::disk('local')->get($row->image_path), 'Exif'))->toBeFalse();
    expect($this->get("$url?variant=full", wmH($owner))->streamedContent())->toBe(Storage::disk('local')->get($row->image_path));

    $r = $this->post($url, ['image' => wmFile('just text, not an image', 'x.png')], wmH($owner))->assertStatus(422);
    expect($r->json('error.errors'))->toBe(['image.wishlist.image.err_type']);
    $r = $this->post($url, ['image' => UploadedFile::fake()->create('big.png', 5121)], wmH($owner))->assertStatus(422);
    expect($r->json('error.errors'))->toBe(['image.wishlist.image.err_size']);
    $this->post($url, [], wmH($owner))->assertStatus(422);
    $this->post('/api/v1/wishlist/wishes/999999/image', ['image' => wmFile(ImageFixtures::jpeg())], wmH($owner))->assertNotFound();
    $this->post($url, ['image' => wmFile(ImageFixtures::jpeg())], wmH($owner, ['wishlist:read']))->assertForbidden();
});

test('a giver who may see a wish but not edit it gets 403 on upload and a hidden wish gets 404', function () {
    $owner = wmUser('Olga');
    $giver = wmUser('Gita', Preset::Child);
    $wish = Wish::factory()->create(['owner_id' => $owner->id]);
    $this->post("/api/v1/wishlist/wishes/{$wish->id}/image", ['image' => wmFile(ImageFixtures::jpeg())], wmH($giver))->assertForbidden();
    expect($wish->fresh()->image_path)->toBeNull();

    $group = WishlistGroup::factory()->withMembers([wmUser('Hanna')])->shared()->create();
    $hidden = Wish::factory()->forGroup($group)->create();
    $this->post("/api/v1/wishlist/wishes/{$hidden->id}/image", ['image' => wmFile(ImageFixtures::jpeg())], wmH($giver))->assertNotFound();
});

test('uploads are limited to 20 a minute per member through the API', function () {
    $owner = wmUser('Olga');
    $wish = Wish::factory()->create(['owner_id' => $owner->id]);
    RateLimiter::clear('api-wish-images:'.$owner->id);
    for ($i = 0; $i < 20; $i++) {
        $this->post("/api/v1/wishlist/wishes/{$wish->id}/image", ['image' => wmFile(ImageFixtures::jpeg())], wmH($owner))->assertOk();
    }
    $this->post("/api/v1/wishlist/wishes/{$wish->id}/image", ['image' => wmFile(ImageFixtures::jpeg())], wmH($owner))->assertStatus(429)->assertHeader('Retry-After');
});

test('removing a picture needs the delete grant', function () {
    $owner = wmUser('Olga');
    $wish = wmWithImage(Wish::factory()->create(['owner_id' => $owner->id]));
    $url = "/api/v1/wishlist/wishes/{$wish->id}/image";

    $this->deleteJson($url, [], wmH($owner))->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope');
    expect($wish->fresh()->image_path)->not->toBeNull();
    $this->deleteJson($url, [], wmH($owner, ['wishlist:write', 'delete']))->assertNoContent();
    $row = $wish->fresh();
    expect($row->image_path)->toBeNull()->and($row->image_status)->toBe('none');
});

test('a picture fetch is queued through the web job, refused for a hand-uploaded picture and limited by the ai throttle', function () {
    $owner = wmUser('Olga');
    $wish = Wish::factory()->create(['owner_id' => $owner->id]);
    WishUrl::factory()->create(['wish_id' => $wish->id]);
    $url = "/api/v1/wishlist/wishes/{$wish->id}/image/fetch";

    $this->postJson($url, [], wmH($owner))->assertStatus(202)->assertExactJson(['id' => $wish->id, 'queued' => true]);
    Queue::assertPushed(FetchWishImage::class, fn ($job) => $job->wishId === $wish->id);
    expect($wish->fresh()->image_status)->toBe('pending');

    $manual = Wish::factory()->create(['owner_id' => $owner->id, 'image_source' => 'uploaded']);
    $this->postJson("/api/v1/wishlist/wishes/{$manual->id}/image/fetch", [], wmH($owner))->assertStatus(409)->assertJsonPath('error.code', 'conflict');

    $noLink = Wish::factory()->create(['owner_id' => $owner->id]);
    $this->postJson("/api/v1/wishlist/wishes/{$noLink->id}/image/fetch", [], wmH($owner))->assertStatus(202)->assertJsonPath('queued', false);
    Queue::assertPushed(FetchWishImage::class, 1);

    // 10 an hour per token: the 1st call above plus the next 8 that pass the gate, then the budget is spent.
    $giver = wmUser('Gita', Preset::Child);
    $h = wmH($owner);
    $statuses = [];
    for ($i = 0; $i < 12; $i++) {
        $statuses[] = $this->postJson($url, [], $h)->getStatusCode();
    }
    expect(array_count_values($statuses))->toHaveKey(429)
        ->and(in_array(409, $statuses, true))->toBeFalse();
    expect($this->postJson("/api/v1/wishlist/wishes/{$wish->id}/image/fetch", [], wmH($giver))->getStatusCode())->toBe(403);
});

test('a link preview is started through the web service, polled, and its thumbnail is read from the cache', function () {
    $user = wmUser('Olga');
    $h = fn () => wmH($user);

    $token = $this->postJson('/api/v1/wishlist/link-preview', ['url' => 'https://shop.example/item'], $h())->assertStatus(202)->json('token');
    expect($token)->toMatch('/^[A-Za-z0-9]{40}$/');
    Queue::assertPushed(FetchLinkPreview::class, fn ($job) => $job->userId === $user->id);

    $this->getJson("/api/v1/wishlist/link-preview?token=$token", $h())->assertOk()
        ->assertExactJson(['status' => 'pending', 'title' => null, 'description' => null, 'has_image' => false, 'failures' => []]);
    $this->get("/api/v1/wishlist/link-preview/image?token=$token", $h())->assertNotFound();

    Cache::put(FetchLinkPreview::key($token), [
        'status' => 'done', 'user' => $user->id, 'title' => 'Lego', 'description' => 'A set', 'image' => true,
        'thumb' => base64_encode('THUMBJPEG'), 'failures' => [],
    ], 300);
    $this->getJson("/api/v1/wishlist/link-preview?token=$token", $h())->assertOk()
        ->assertJsonPath('status', 'done')->assertJsonPath('title', 'Lego')->assertJsonPath('description', 'A set')->assertJsonPath('has_image', true);
    $r = $this->get("/api/v1/wishlist/link-preview/image?token=$token", wmH($user, ['wishlist:read']))->assertOk();
    expect($r->baseResponse->getContent() ?: $r->streamedContent())->toBe('THUMBJPEG')
        ->and($r->headers->get('Content-Type'))->toContain('image/jpeg');

    // Another member's token is a 404 on both reads.
    $other = wmUser('Pavol');
    $this->getJson("/api/v1/wishlist/link-preview?token=$token", wmH($other))->assertNotFound();
    $this->get("/api/v1/wishlist/link-preview/image?token=$token", wmH($other))->assertNotFound();
});

test('link preview input is checked and the start is limited by the ai throttle', function () {
    $user = wmUser('Olga');
    foreach (['', 'javascript:alert(1)', 'ftp://x.example/a', 'https://'.str_repeat('a', 2050)] as $bad) {
        $this->postJson('/api/v1/wishlist/link-preview', ['url' => $bad], wmH($user))->assertStatus(422);
    }
    $this->postJson('/api/v1/wishlist/link-preview', [], wmH($user))->assertStatus(422);
    $this->getJson('/api/v1/wishlist/link-preview?token=short', wmH($user))->assertStatus(422);
    $this->postJson('/api/v1/wishlist/link-preview', ['url' => 'https://a.example/x'], wmH($user, ['wishlist:read']))->assertForbidden();

    $statuses = [];
    $h = wmH($user); // one token: the budget is per token
    for ($i = 0; $i < 12; $i++) {
        $statuses[] = $this->postJson('/api/v1/wishlist/link-preview', ['url' => 'https://a.example/x'], $h)->getStatusCode();
    }
    expect(array_slice($statuses, 0, 10))->each->toBe(202)->and(array_slice($statuses, 10))->each->toBe(429);
});
