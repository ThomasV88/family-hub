<?php

/*
 * Health records (plan 17-16).
 * A web route is either covered by a capability (its `covers`) or excluded here with a reason of at least 15 characters.
 */
return [
    'excluded' => [
        'health.people.ai_consent.update' => 'Per-person consent to AI processing is a privacy decision taken in the web UI',
    ],
];
