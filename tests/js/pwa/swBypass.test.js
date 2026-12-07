import { describe, it, expect } from 'vitest';
import { isBypassed } from '../../../resources/js/swBypass';

describe('isBypassed', () => {
    it.each(['/mcp', '/mcp/', '/oauth/authorize', '/oauth/token', '/.well-known/oauth-protected-resource/mcp', '/api/v1/me'])(
        'bypasses %s',
        (path) => expect(isBypassed(path)).toBe(true),
    );

    it.each(['/', '/todo', '/oauthx', '/mcpx', '/settings/connected-apps', '/apis'])('does not bypass %s', (path) =>
        expect(isBypassed(path)).toBe(false),
    );
});
