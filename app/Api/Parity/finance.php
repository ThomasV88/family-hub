<?php

/*
 * Finance module (plan 17-15).
 * Module plans edit only their own file: move a route from 'pending' to a capability's covers, or to
 * 'excluded' with a reason of at least 15 characters (and list it in their SUMMARY). 'pending' disappears in 17-19.
 */
return [
    'excluded' => [
        'finance.import.index' => 'Interactive CSV import wizard with column mapping and preview, UI only',
        'finance.import.preview' => 'Interactive CSV import wizard with column mapping and preview, UI only',
        'finance.import.store' => 'Interactive CSV import wizard with column mapping and preview, UI only',
        'finance.import.show' => 'Interactive CSV import wizard with column mapping and preview, UI only',
        'finance.import.commit' => 'Interactive CSV import wizard with column mapping and preview, UI only',
        'finance.import.undo' => 'Interactive CSV import wizard with column mapping and preview, UI only',
        'finance.import.discard' => 'Interactive CSV import wizard with column mapping and preview, UI only',
    ],
    'pending' => [],
];
