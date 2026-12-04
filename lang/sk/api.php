<?php

// REST API error messages (stable codes). SK and PL are drafts for native review.
return [
    'error' => [
        'unauthenticated' => 'Prihláste sa platným API tokenom.',
        'api_disabled' => 'Prístup cez API je vypnutý.',
        'api_sensitive_disabled' => 'Prístup cez API k financiám a zdraviu je vypnutý.',
        'insufficient_scope' => 'Tento token nemá potrebný prístup.',
        'forbidden' => 'Na toto nemáte oprávnenie.',
        'not_found' => 'Nenájdené.',
        'validation_failed' => 'Odoslané údaje nie sú platné.',
        'conflict' => 'Toto je v rozpore s aktuálnym stavom.',
        'idempotency_conflict' => 'Tento idempotentný kľúč už bol použitý pre inú požiadavku.',
        'idempotency_in_progress' => 'Rovnaká požiadavka sa ešte spracúva. Skúste to o chvíľu znova.',
        'locked' => 'Toto je teraz zamknuté.',
        'too_many_requests' => 'Príliš veľa požiadaviek. Skúste neskôr.',
        'server_error' => 'Niečo sa pokazilo. Nič sa nezmenilo.',
    ],
];
