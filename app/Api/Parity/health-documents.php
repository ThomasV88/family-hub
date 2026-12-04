<?php

/*
 * Health documents, search, exports and AI (plan 17-17).
 * A web route is either covered by a capability (its `covers`) or excluded here with a reason of at least 15 characters.
 * Plan 17-27 covers the batch lifecycle (store, show, status, destroy); the six item-review routes stay excluded until plan 17-34.
 * The AI consent routes live in health-records.php.
 */
return [
    'excluded' => [
        'health.batches.current' => 'Upload batch item review: covered by plan 17-34 in the same gap closure',
        'health.batches.choices' => 'Upload batch item review: covered by plan 17-34 in the same gap closure',
        'health.batches.adjustments' => 'Upload batch item review: covered by plan 17-34 in the same gap closure',
        'health.batches.rescan' => 'Upload batch item review: covered by plan 17-34 in the same gap closure',
        'health.batches.continue' => 'Upload batch item review: covered by plan 17-34 in the same gap closure',
        'health.batches.items.destroy' => 'Upload batch item review: covered by plan 17-34 in the same gap closure',
    ],
];
