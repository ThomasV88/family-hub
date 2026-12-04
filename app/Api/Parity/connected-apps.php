<?php

/*
 * Phase 18, owned by plan 18-12 (connected apps settings).
 * Route names added here are web-only protocol or settings routes, excluded with a reason of at least 15 characters;
 * never family data operations (those are capabilities).
 */
return [
    'excluded' => [
        'settings.connected_apps' => 'Connection administration is web-only, like token administration in phase 17',
        'settings.connected_apps.destroy' => 'Connection administration is web-only, like token administration in phase 17',
        'settings.connected_apps.revoke_all' => 'Connection administration is web-only, like token administration in phase 17',
    ],
];
