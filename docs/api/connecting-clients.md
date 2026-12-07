# Connecting AI assistants and scripts (API and MCP)

Family Hub exposes every module through a REST API (`/api`, OpenAPI in `docs/api/openapi.json`) and an MCP server (`/mcp`, tool list in `docs/api/mcp-tools.md`). Both use the same permission rules as the web app: the effective right is the token's scope AND the member's live permission level AND record-level visibility. Demoting a member narrows every token of that member at once.

## Who can connect

- A member with the **API access** permission (granted by the admin; the admin always has it) connects an AI assistant (OAuth, below).
- Only the **family admin** creates personal tokens (Settings > API access), for themselves or, on behalf of, another member. Creation needs recent re-authentication and sends an e-mail.
- Kill switch (Settings > API access): on / sensitive off / off.

## Connect ChatGPT or Claude (OAuth 2.1, PKCE)

1. In the assistant add a custom MCP connector with the URL `https://<host>/mcp` (staging: `https://family-hub-stage.vostack.dev/mcp`). Leave client credentials empty; the client registers itself (restricted registration: only ChatGPT, Claude and loopback redirects are accepted).
2. The assistant opens the Family Hub sign-in (password, Google, TOTP). Then the consent screen lists modules with read/write ticks. Defaults: to-do, shopping, recipes and wishlist read and write on; deletion, finance, health and health documents off. Sensitive scopes need recent re-authentication. The member gets an e-mail on every grant.
3. Manage and revoke under Settings > Connected apps. Revocation is immediate (calls then fail with 401).

Access tokens last 60 minutes in production and 2 minutes on staging (forces refresh during acceptance). Refresh tokens rotate on every use; a reused refresh token revokes the whole chain.

## What an assistant can never do

Share-link creation, administration of members, permissions, settings and tokens, and over MCP: file/upload/AI-run capabilities, attestations, health deletes. Deletion needs the separate delete grant. See `app/Api/Parity/mcp-exclusions.php`.

## Troubleshooting

- 401 on `/mcp` is correct without a token (it carries `WWW-Authenticate` with `resource_metadata`).
- Connector fails to start auth: check Cloudflare (WAF skip rule, Bot Fight Mode) in `docs/ops/server.md`; run `BASE_URL=https://<host> bash scripts/smoke-mcp.sh` from outside your own network.
- Registration refused: Dynamic client registration has caps; see `OAUTH_DCR_ENABLED` and `php artisan oauth:client:create` in `docs/ops/server.md`.

## Rule for developers

Every app change that adds or changes a capability must also surface in the API and MCP (see CLAUDE.md). `tests/Feature/Api/ApiParityTest.php`, `php artisan api:openapi --check` and `php artisan mcp:tools --check` fail the build when it does not.
