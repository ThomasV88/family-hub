<?php

/*
 * Health records (plan 17-16).
 * Module plans edit only their own file: move a route from 'pending' to a capability's covers, or to
 * 'excluded' with a reason of at least 15 characters (and list it in their SUMMARY). 'pending' disappears in 17-19.
 */
return [
    'excluded' => [
        'health.people.ai_consent.update' => 'Per-person consent to AI processing is a privacy decision taken in the web UI',
    ],
    'pending' => [],
];
