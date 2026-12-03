<?php

/*
 * Health documents, search, exports and AI (plan 17-17).
 * Module plans edit only their own file: move a route from 'pending' to a capability's covers, or to
 * 'excluded' with a reason of at least 15 characters (and list it in their SUMMARY). 'pending' disappears in 17-19.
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
    'pending' => [
        'health.people.ai.status',
        'health.documents.ai.run',
        'health.ai.cancel',
        'health.documents.ai.review',
        'health.ai.entries.accept',
        'health.ai.entries.reject',
        'health.ai.entries.undo',
        'health.documents.store',
        'health.documents.preview',
        'health.documents.file',
        'health.documents.page',
        'health.documents.update',
        'health.documents.destroy',
        'health.exports.show',
        'health.exports.print',
        'health.exports.download',
        'health.search',
        'health.documents.text',
        'health.documents.text.destroy',
    ],
];
