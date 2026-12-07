<?php

// REST API error messages (stable codes). SK and PL are drafts for native review.
return [
    'error' => [
        'unauthenticated' => 'Sign in with a valid API token.',
        'api_disabled' => 'API access is switched off.',
        'api_sensitive_disabled' => 'API access to finance and health is switched off.',
        'insufficient_scope' => 'This token does not have the access this needs.',
        'forbidden' => 'You do not have permission for this.',
        'not_found' => 'Not found.',
        'validation_failed' => 'The data sent is not valid.',
        'conflict' => 'This conflicts with the current state.',
        'idempotency_conflict' => 'This idempotency key was already used for a different request.',
        'idempotency_in_progress' => 'The same request is still running. Try again in a moment.',
        'locked' => 'This is locked right now.',
        'too_many_requests' => 'Too many requests. Try again later.',
        'server_error' => 'Something went wrong. Nothing was changed.',
    ],
];
