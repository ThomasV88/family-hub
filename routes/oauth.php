<?php

/*
| Sessionless OAuth endpoints (group `oauth`, no prefix): discovery documents and registration (plan 18-06), token
| (plan 18-11). The authorize/consent routes are NOT here: they are web routes (routes/web/oauth-authorize.php).
| Rule: every route is named, carries an `access:` rule and is never a closure (route:cache).
*/
