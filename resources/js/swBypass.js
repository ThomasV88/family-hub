// Paths the service worker must never answer: the OAuth consent flow, the discovery documents, the MCP endpoint and the REST API.
const PREFIXES = ['/oauth/', '/.well-known/', '/api/', '/mcp/'];

export function isBypassed(pathname) {
    if (pathname === '/mcp') return true;
    return PREFIXES.some((prefix) => pathname.startsWith(prefix));
}
