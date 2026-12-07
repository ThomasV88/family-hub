<?php

use App\Oauth\RedirectAllowlist;
use Tests\TestCase;

uses(TestCase::class);

it('maps allowlisted uris to a platform', function (string $uri, string $platform) {
    expect((new RedirectAllowlist)->platformFor($uri))->toBe($platform);
})->with([
    ['https://chatgpt.com/connector_platform_oauth_redirect', 'chatgpt'],
    ['https://chatgpt.com/connector/oauth/abc_DEF-123', 'chatgpt'],
    ['https://claude.ai/api/mcp/auth_callback', 'claude'],
    ['https://claude.com/api/mcp/auth_callback', 'claude'],
    ['http://localhost:33418/callback', 'local'],
    ['http://127.0.0.1:8080/', 'local'],
    ['http://[::1]:5000/cb', 'local'],
]);

it('refuses everything else', function (mixed $uri) {
    expect((new RedirectAllowlist)->platformFor($uri))->toBeNull();
})->with([
    'http chatgpt' => ['http://chatgpt.com/connector_platform_oauth_redirect'],
    'suffix host' => ['https://chatgpt.com.evil.example/connector/oauth/x'],
    'embedded' => ['https://evil.example/?u=https://claude.ai/api/mcp/auth_callback'],
    'extra path' => ['https://claude.ai/api/mcp/auth_callback/extra'],
    'query' => ['https://claude.ai/api/mcp/auth_callback?x=1'],
    'fragment' => ['https://claude.ai/api/mcp/auth_callback#f'],
    'two segments' => ['https://chatgpt.com/connector/oauth/a/b'],
    'userinfo' => ['https://user@claude.ai/api/mcp/auth_callback'],
    'loopback lookalike' => ['http://localhost.evil.example:80/cb'],
    'https loopback' => ['https://localhost:443/cb'],
    'no port' => ['http://localhost/cb'],
    'port too big' => ['http://localhost:70000/cb'],
    'uppercase host' => ['https://CLAUDE.AI/api/mcp/auth_callback'],
    'uppercase chatgpt' => ['https://ChatGPT.com/connector/oauth/x'],
    'trailing newline' => ["https://chatgpt.com/connector/oauth/x\n"],
    'too long' => ['https://chatgpt.com/connector/oauth/'.str_repeat('a', 520)],
    'array' => [['https://claude.ai/api/mcp/auth_callback']],
    'int' => [5],
    'null' => [null],
    'empty' => [''],
]);
