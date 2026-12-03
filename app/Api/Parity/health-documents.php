<?php

/*
 * Health documents, search, exports and AI (plan 17-17).
 * Module plans edit only their own file: move a route from 'pending' to a capability's covers, or to
 * 'excluded' with a reason of at least 15 characters (and list it in their SUMMARY). 'pending' disappears in 17-19.
 * Plan 17-17 emptied the list: upload batches stay excluded; the AI consent routes live in health-records.php.
 */
return [
    'excluded' => [
        'health.batches.store' => 'Multi-file upload wizard; the same outcome is one file per health_upload_document call',
        'health.batches.show' => 'Multi-file upload wizard; the same outcome is one file per health_upload_document call',
        'health.batches.status' => 'Multi-file upload wizard; the same outcome is one file per health_upload_document call',
        'health.batches.current' => 'Multi-file upload wizard; the same outcome is one file per health_upload_document call',
        'health.batches.choices' => 'Multi-file upload wizard; the same outcome is one file per health_upload_document call',
        'health.batches.adjustments' => 'Multi-file upload wizard; the same outcome is one file per health_upload_document call',
        'health.batches.rescan' => 'Multi-file upload wizard; the same outcome is one file per health_upload_document call',
        'health.batches.continue' => 'Multi-file upload wizard; the same outcome is one file per health_upload_document call',
        'health.batches.items.destroy' => 'Multi-file upload wizard; the same outcome is one file per health_upload_document call',
        'health.batches.destroy' => 'Multi-file upload wizard; the same outcome is one file per health_upload_document call',
    ],
    'pending' => [],
];
