<?php

use App\Access\AccessLevel;
use App\Mail\ShoppingListMail;
use App\Models\AuditEntry;
use App\Models\ShoppingCatalogItem;
use App\Models\ShoppingStore;
use App\Shopping\MemberRole;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ApiActor;
use Tests\Support\ImageFixtures;
use Tests\Support\ShoppingFixtures as F;

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->withoutMiddleware(PreventRequestForgery::class);
});

function smH($user, array $scopes = ['shopping:read', 'shopping:write'])
{
    app('auth')->forgetGuards();

    return ApiActor::headers($user, $scopes);
}

function smFile(string $bytes, string $name = 'pic.png'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $bytes);
}

/** A catalog item or store that already holds a stored picture. @return array{0: ShoppingCatalogItem, 1: string, 2: string} */
function smItemWithImage(): array
{
    $item = ShoppingCatalogItem::factory()->create();
    $full = "wish-images/shopping/catalog/{$item->id}/a-full.jpg";
    $thumb = "wish-images/shopping/catalog/{$item->id}/a-thumb.jpg";
    Storage::disk('local')->put($full, 'FULLBYTES');
    Storage::disk('local')->put($thumb, 'THUMBBYTES');
    $item->forceFill(['image_path' => $full, 'thumb_path' => $thumb, 'image_version' => 1])->save();

    return [$item, 'FULLBYTES', 'THUMBBYTES'];
}

test('a catalog picture downloads as a no-store attachment in both variants', function () {
    $user = F::user();
    [$item, $full, $thumb] = smItemWithImage();
    $h = smH($user, ['shopping:read']);

    $r = $this->get("/api/v1/shopping/catalog/{$item->id}/image?variant=full", $h)->assertOk();
    expect($r->streamedContent())->toBe($full);
    expect($r->headers->get('Cache-Control'))->toContain('no-store')
        ->and($r->headers->get('Content-Disposition'))->toContain('attachment')
        ->and($r->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($r->headers->get('Content-Type'))->toContain('image/jpeg');
    expect($this->get("/api/v1/shopping/catalog/{$item->id}/image?variant=thumb", $h)->streamedContent())->toBe($thumb);

    $this->get("/api/v1/shopping/catalog/{$item->id}/image", $h)->assertStatus(422);
    $this->get("/api/v1/shopping/catalog/{$item->id}/image?variant=huge", $h)->assertStatus(422);
    $this->get('/api/v1/shopping/catalog/999999/image?variant=full', $h)->assertNotFound();
    $none = ShoppingCatalogItem::factory()->create();
    $this->get("/api/v1/shopping/catalog/{$none->id}/image?variant=full", $h)->assertNotFound();
});

test('a store logo downloads and an upload needs the write scope', function () {
    $user = F::user();
    $store = ShoppingStore::factory()->create();
    $this->post("/api/v1/shopping/stores/{$store->id}/image", ['image' => smFile(ImageFixtures::pngTransparent())], smH($user, ['shopping:read']))->assertForbidden();

    $res = $this->post("/api/v1/shopping/stores/{$store->id}/image", ['image' => smFile(ImageFixtures::pngTransparent())], smH($user))->assertOk()
        ->assertJsonPath('id', $store->id)->assertJsonPath('has_image', true);
    $body = $res->getContent();
    expect($body)->not->toContain('wish-images')->not->toContain('"path"')->not->toContain('"disk"')->not->toContain('base64')->not->toContain('logo_path');

    $row = $store->fresh();
    expect(substr(Storage::disk('local')->get($row->logo_path), 0, 2))->toBe("\xFF\xD8");
    $r = $this->get("/api/v1/shopping/stores/{$store->id}/image?variant=thumb", smH($user, ['shopping:read']))->assertOk();
    expect($r->streamedContent())->toBe(Storage::disk('local')->get($row->logo_thumb_path));
});

test('a catalog upload is re-encoded, and a disguised or oversized file is refused with a message key', function () {
    $user = F::user();
    $item = ShoppingCatalogItem::factory()->create();
    $url = "/api/v1/shopping/catalog/{$item->id}/image";

    $this->post($url, ['image' => smFile(ImageFixtures::jpegWithExif(6, 800, 600))], smH($user))->assertOk()
        ->assertJsonPath('name', $item->name)->assertJsonPath('has_image', true);
    $stored = Storage::disk('local')->get($item->fresh()->image_path);
    expect(str_contains($stored, 'Exif'))->toBeFalse();

    $r = $this->post($url, ['image' => smFile('just text, not an image', 'x.png')], smH($user))->assertStatus(422);
    expect($r->json('error.errors'))->toBe(['image.image.err_type']);
    $r = $this->post($url, ['image' => UploadedFile::fake()->create('big.png', 5121)], smH($user))->assertStatus(422);
    expect($r->json('error.errors'))->toBe(['image.image.err_size']);
    $this->post($url, [], smH($user))->assertStatus(422);
    $this->post('/api/v1/shopping/catalog/999999/image', ['image' => smFile(ImageFixtures::jpeg())], smH($user))->assertNotFound();
});

test('uploads are limited to 20 a minute per member through the API', function () {
    $user = F::user();
    $item = ShoppingCatalogItem::factory()->create();
    RateLimiter::clear('api-shopping-images:'.$user->id);
    for ($i = 0; $i < 20; $i++) {
        $this->post("/api/v1/shopping/catalog/{$item->id}/image", [], smH($user))->assertStatus(422);
    }
    // Invalid bodies fail before the budget; real uploads spend it.
    for ($i = 0; $i < 20; $i++) {
        $this->post("/api/v1/shopping/catalog/{$item->id}/image", ['image' => smFile(ImageFixtures::jpeg())], smH($user))->assertOk();
    }
    $this->post("/api/v1/shopping/catalog/{$item->id}/image", ['image' => smFile(ImageFixtures::jpeg())], smH($user))->assertStatus(429)->assertHeader('Retry-After');
});

test('removing a picture needs the delete grant', function () {
    $user = F::user();
    [$item] = smItemWithImage();
    $store = ShoppingStore::factory()->create();
    $store->forceFill(['logo_path' => 'wish-images/shopping/stores/1/a-full.jpg', 'logo_thumb_path' => 'wish-images/shopping/stores/1/a-thumb.jpg'])->save();

    $this->deleteJson("/api/v1/shopping/catalog/{$item->id}/image", [], smH($user))->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope');
    expect($item->fresh()->image_path)->not->toBeNull();
    $this->deleteJson("/api/v1/shopping/catalog/{$item->id}/image", [], smH($user, ['shopping:write', 'delete']))->assertNoContent();
    expect($item->fresh()->image_path)->toBeNull();

    $this->deleteJson("/api/v1/shopping/stores/{$store->id}/image", [], smH($user))->assertForbidden();
    $this->deleteJson("/api/v1/shopping/stores/{$store->id}/image", [], smH($user, ['shopping:write', 'delete']))->assertNoContent();
    expect($store->fresh()->logo_path)->toBeNull();
});

test('a view-only member can look at pictures but not change them', function () {
    $user = F::user(AccessLevel::View);
    [$item] = smItemWithImage();
    $this->get("/api/v1/shopping/catalog/{$item->id}/image?variant=full", smH($user))->assertOk();
    $this->post("/api/v1/shopping/catalog/{$item->id}/image", ['image' => smFile(ImageFixtures::jpeg())], smH($user))->assertForbidden();
});

function smMailList($user)
{
    $list = F::list($user);
    F::item($list, ['name' => 'Milk']);

    return $list;
}

test('a member e-mails a list with the web address rules', function () {
    $user = F::user();
    $list = smMailList($user);
    $url = "/api/v1/shopping/lists/{$list->id}/mail";

    $this->postJson($url, ['addresses' => ['A@Example.test', 'a@example.test', 'b@example.test']], smH($user))->assertOk()->assertExactJson(['sent' => 2]);
    Mail::assertQueuedCount(2);
    Mail::assertQueued(ShoppingListMail::class);

    $r = $this->postJson($url, ['addresses' => ['not-an-address']], smH($user))->assertStatus(422);
    expect($r->json('error.errors'))->toBe(['addresses.0.mail.err_invalid']);
    $r = $this->postJson($url, ['addresses' => array_map(fn ($i) => "u$i@example.test", range(1, 6))], smH($user))->assertStatus(422);
    expect($r->json('error.errors'))->toContain('addresses.mail.err_too_many');
    $this->postJson($url, [], smH($user))->assertStatus(422);
    $this->postJson($url, ['addresses' => ['c@example.test']], smH($user, ['shopping:read']))->assertForbidden();
    Mail::assertQueuedCount(2);
});

test('a hidden or unknown list is a 404 and a list that may be seen but not mailed is a 403', function () {
    $owner = F::user();
    $stranger = F::user();
    $list = smMailList($owner);
    $this->postJson("/api/v1/shopping/lists/{$list->id}/mail", ['addresses' => ['a@example.test']], smH($stranger))->assertNotFound();
    $this->postJson('/api/v1/shopping/lists/999999/mail', ['addresses' => ['a@example.test']], smH($owner))->assertNotFound();

    $viewer = F::user();
    F::member($list, $viewer, MemberRole::Viewer);
    $this->postJson("/api/v1/shopping/lists/{$list->id}/mail", ['addresses' => ['a@example.test']], smH($viewer))->assertForbidden();
    Mail::assertNothingQueued();
});

test('the hourly mail budget is shared with the web in both directions', function () {
    $user = F::user();
    $list = smMailList($user);
    $hour = (int) config('shopping.mail.per_user_hour');
    $n = 0;
    $addr = function () use (&$n) {
        return ['m'.(++$n).'@example.test'];
    };

    // Web first: the whole hourly budget through the web route, then the API is refused.
    for ($i = 0; $i < $hour; $i++) {
        app('auth')->forgetGuards();
        $this->actingAs($user)->postJson("/shopping/lists/{$list->id}/mail", ['addresses' => $addr()])->assertStatus(303);
    }
    $this->postJson("/api/v1/shopping/lists/{$list->id}/mail", ['addresses' => $addr()], smH($user))->assertStatus(429)
        ->assertJsonPath('error.code', 'too_many_requests')->assertHeader('Retry-After');

    // And the other way round, for another member and a fresh budget.
    $other = F::user();
    $list2 = smMailList($other);
    for ($i = 0; $i < $hour; $i++) {
        $this->postJson("/api/v1/shopping/lists/{$list2->id}/mail", ['addresses' => $addr()], smH($other))->assertOk();
    }
    app('auth')->forgetGuards();
    $r = $this->actingAs($other)->postJson("/shopping/lists/{$list2->id}/mail", ['addresses' => $addr()])->assertStatus(429);
    expect($r->headers->get('Retry-After'))->not->toBeNull();
});

test('the per-address daily cap of the mailer answers 429 in the API shape', function () {
    $user = F::user();
    $list = smMailList($user);
    for ($i = 0; $i < (int) config('shopping.mail.per_recipient_day'); $i++) {
        $this->postJson("/api/v1/shopping/lists/{$list->id}/mail", ['addresses' => ['same@example.test']], smH($user))->assertOk();
    }
    $this->postJson("/api/v1/shopping/lists/{$list->id}/mail", ['addresses' => ['same@example.test']], smH($user))->assertStatus(429)
        ->assertJsonPath('error.code', 'too_many_requests');
});

test('the mail audit has no address and nothing with an address reaches the log', function () {
    $user = F::user();
    $list = smMailList($user);
    $logFile = storage_path('logs/laravel.log');
    $before = is_file($logFile) ? filesize($logFile) : 0;

    $this->postJson("/api/v1/shopping/lists/{$list->id}/mail", ['addresses' => ['secret.person@example.test']], smH($user))->assertOk();

    expect(AuditEntry::where('event', 'shopping_list_mailed')->count())->toBe(1)
        ->and(AuditEntry::where('event', 'api_call')->where('meta->capability', 'shopping_mail_list')->count())->toBe(1);
    foreach (AuditEntry::all() as $row) {
        expect(json_encode($row->meta))->not->toContain('secret.person')->not->toContain('example.test');
    }
    clearstatcache();
    $written = is_file($logFile) ? substr((string) file_get_contents($logFile), $before) : '';
    expect($written)->not->toContain('secret.person');
});
