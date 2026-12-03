<?php

/*
 * Finance module (plan 17-15).
 * A web route is either covered by a capability (its `covers`) or excluded here with a reason of at least 15 characters.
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
];
