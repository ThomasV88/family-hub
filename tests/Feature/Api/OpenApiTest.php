<?php

use App\Api\ApiScopes;
use App\Api\CapabilityRegistry;
use App\Api\OpenApi\Exporter;
use App\Api\OpenApi\RuleMapper;
use App\Models\User;
use Illuminate\Validation\Rule;

function oaDoc(): array
{
    return json_decode(file_get_contents(base_path('docs/api/openapi.json')), true, 512, JSON_THROW_ON_ERROR);
}

it('has the committed description in sync with the registry (api:openapi --check)', function () {
    $this->artisan('api:openapi', ['--check' => true])->assertExitCode(0);
});

it('check fails and says so when the committed file differs', function () {
    $path = base_path('docs/api/openapi.json');
    $original = file_get_contents($path);
    try {
        file_put_contents($path, str_replace('"v1"', '"v0"', $original));
        $this->artisan('api:openapi', ['--check' => true])->assertExitCode(1);
    } finally {
        file_put_contents($path, $original);
    }
});

it('generates the same bytes twice', function () {
    expect(app(Exporter::class)->json())->toBe(app(Exporter::class)->json());
});

it('describes optional refusal details in the error schema', function () {
    $doc = json_decode(app(Exporter::class)->json(), true, 512, JSON_THROW_ON_ERROR);
    $details = $doc['components']['schemas']['Error']['properties']['error']['properties']['details'];

    expect($details['type'])->toBe('object')
        ->and($details['additionalProperties'])->toBeTrue()
        ->and($details['description'])->toContain('never input values');
});

it('describes every capability once with operationId, bearer scopes and error responses', function () {
    $doc = oaDoc();
    $all = app(CapabilityRegistry::class)->all();
    expect($doc['openapi'])->toBe('3.1.0')->and($doc['servers'][0]['url'])->toBe('/api/v1');

    $ops = [];
    foreach ($doc['paths'] as $path => $methods) {
        foreach ($methods as $method => $op) {
            $ops[$op['operationId']] = [$path, $method, $op];
        }
    }
    expect(count($ops))->toBe(count($all));

    foreach ($all as $c) {
        [$path, $method, $op] = $ops[$c->name];
        expect($path)->toBe('/'.$c->uri)->and($method)->toBe(strtolower($c->method))
            ->and($op['security'])->toBe([['bearerAuth' => $c->requiredScopes()]])
            ->and($op['x-scopes'])->toBe($c->requiredScopes())
            ->and($op['x-destructive'])->toBe($c->destructive)
            ->and($op['x-read-only'])->toBe($c->readOnly)
            ->and($op['responses'])->toHaveKeys([(string) $c->successStatus, '401', '403', '404', '422', '429']);
        if ($c->destructive) {
            expect($op['x-scopes'])->toContain(ApiScopes::DELETE);
        }
        if ($c->responseType === 'file') {
            expect($op['responses'][(string) $c->successStatus]['content']['application/octet-stream']['schema']['format'])->toBe('binary');
        }
    }
});

it('resolves every $ref and adds no extra paths', function () {
    $doc = oaDoc();
    $refs = [];
    array_walk_recursive($doc, function ($v, $k) use (&$refs) {
        if ($k === '$ref') {
            $refs[] = $v;
        }
    });
    expect($refs)->not->toBeEmpty();
    foreach (array_unique($refs) as $ref) {
        $node = $doc;
        foreach (explode('/', ltrim($ref, '#/')) as $part) {
            expect($node)->toHaveKey($part);
            $node = $node[$part];
        }
    }
    $expected = array_unique(array_map(fn ($c) => '/'.$c->uri, app(CapabilityRegistry::class)->all()));
    expect(array_keys($doc['paths']))->toEqualCanonicalizing(array_values($expected));
});

it('contains no token, secret or host', function () {
    $raw = file_get_contents(base_path('docs/api/openapi.json'));
    expect($raw)->not->toMatch('/eyJ[A-Za-z0-9_-]{10,}|Bearer [A-Za-z0-9._-]{20,}|https?:\/\/|vostack|@[a-z0-9-]+\.[a-z]{2,}/i');
});

it('maps rules to schema and throws on a rule it does not know', function () {
    $m = app(RuleMapper::class);
    $schema = $m->object([
        'title' => ['required', 'string', 'max:10'],
        'qty' => ['nullable', 'integer', 'between:1,5'],
        'kind' => ['sometimes', Rule::in(['a', 'b'])],
        'ids.*' => ['integer', 'distinct'],
        'n.day' => ['required', 'integer', 'min:1'],
    ]);
    expect($schema['required'])->toBe(['title'])
        ->and($schema['properties']['title'])->toBe(['type' => 'string', 'maxLength' => 10])
        ->and($schema['properties']['qty'])->toBe(['type' => ['integer', 'null'], 'minimum' => 1, 'maximum' => 5])
        ->and($schema['properties']['kind']['enum'])->toBe(['a', 'b'])
        ->and($schema['properties']['ids']['items']['type'])->toBe('integer')
        ->and($schema['properties']['ids']['uniqueItems'])->toBeTrue()
        ->and($schema['properties']['n']['required'])->toBe(['day']);

    expect(fn () => $m->object(['x' => ['string', 'ends_with:x']]))->toThrow(LogicException::class, 'ends_with:x');
});

it('lets the administrator download the committed description as a no-store attachment', function () {
    $admin = User::factory()->admin()->create();
    $response = $this->actingAs($admin)->get('/settings/api-access/openapi.json')->assertOk();

    expect($response->headers->get('Content-Disposition'))->toContain('attachment')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(file_get_contents($response->getFile()->getPathname()))->toBe(file_get_contents(base_path('docs/api/openapi.json')));
});

it('refuses everyone but the administrator the description download', function () {
    $this->get('/settings/api-access/openapi.json')->assertRedirect();
    $this->actingAs(User::factory()->create())->get('/settings/api-access/openapi.json')->assertForbidden();
});

it('is not an API route and is excluded from parity with a reason', function () {
    $core = require app_path('Api/Parity/core.php');
    expect($core['excluded']['settings.api_access.openapi'])->toContain('not a data capability');
    expect(collect(app(CapabilityRegistry::class)->all())->pluck('uri')->contains('settings/api-access/openapi.json'))->toBeFalse();
});
