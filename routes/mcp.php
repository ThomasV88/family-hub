<?php

/*
| The MCP transport (plan 18-07). Loaded without a group: each route picks the `mcp` group (bearer authenticated) or
| `mcp-public` (no auth, for the 405 answers) itself.
| Rule: every route is named, carries an `access:` rule and is never a closure (route:cache).
*/
