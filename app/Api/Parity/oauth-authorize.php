<?php

/*
 * Phase 18, plan 18-08: the interactive OAuth consent in the browser. A member decides there whether an assistant may
 * connect; it is never exposed through the API.
 */
return [
    'excluded' => [
        'oauth.authorize' => 'Interactive OAuth consent in the browser, never exposed through the API',
        'oauth.authorize.approve' => 'Interactive OAuth consent in the browser, never exposed through the API',
        'oauth.authorize.deny' => 'Interactive OAuth consent in the browser, never exposed through the API',
    ],
];
