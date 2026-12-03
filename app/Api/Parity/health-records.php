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
    'pending' => [
        'health.people.ai.status',
        'health.allergies.store',
        'health.allergies.update',
        'health.allergies.destroy',
        'health.people.restore',
        'health.archive.restore',
        'health.emergency.show',
        'health.medications.store',
        'health.medications.update',
        'health.medications.destroy',
        'health.vaccinations.store',
        'health.vaccinations.update',
        'health.vaccinations.destroy',
        'health.vaccinations.given',
        'health.visits.verify',
        'health.medications.verify',
        'health.allergies.verify',
        'health.vaccinations.verify',
        'health.visits.store',
        'health.visits.update',
        'health.visits.destroy',
        'health.index',
        'health.people.show',
        'health.people.store',
        'health.people.update',
        'health.people.destroy',
    ],
];
