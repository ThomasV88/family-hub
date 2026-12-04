<?php

use App\Api\ApiDenied;
use Tests\TestCase;

uses(TestCase::class);

test('details are rendered next to the code, message and errors', function () {
    $denied = new ApiDenied('conflict', [], ['ai_notice_required'], ['providers' => ['codex'], 'flag' => true]);
    $body = $denied->body('en');

    expect($denied->status())->toBe(409)
        ->and($body['error']['code'])->toBe('conflict')
        ->and($body['error']['errors'])->toBe(['ai_notice_required'])
        ->and($body['error']['details'])->toBe(['providers' => ['codex'], 'flag' => true]);
});

test('without details the body has no details key', function () {
    $body = (new ApiDenied('conflict', [], ['ai_notice_required']))->body('en');

    expect($body['error'])->not->toHaveKey('details')
        ->and(array_keys($body['error']))->toBe(['code', 'message', 'errors']);
});

test('details accept only plain data', function () {
    expect(fn () => new ApiDenied('conflict', [], [], ['x' => new stdClass]))->toThrow(InvalidArgumentException::class);
    expect(fn () => new ApiDenied('conflict', [], [], ['x' => fn () => 1]))->toThrow(InvalidArgumentException::class);
    expect(fn () => new ApiDenied('conflict', [], [], ['x' => [['deep' => 1]]]))->toThrow(InvalidArgumentException::class);
    expect(fn () => new ApiDenied('conflict', [], [], ['x' => [new stdClass]]))->toThrow(InvalidArgumentException::class);
    expect(fn () => new ApiDenied('conflict', [], [], [0 => 'a']))->toThrow(InvalidArgumentException::class);
});
