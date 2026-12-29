<?php

declare(strict_types=1);

// The document library in the admin (M18).
return [
    'sources' => ['version' => 'Version', 'released' => 'Day of the release', 'file' => 'File type and size', 'valid_until' => 'Valid until', 'box' => 'Download box', 'history' => 'Earlier versions'],
    'lists' => ['all' => 'Every document', 'category' => 'Category', 'type' => 'Type', 'product' => 'Those of the product (on its page)'],
    'columns' => ['version' => 'Version', 'access' => 'Who can see it', 'until' => 'Valid until', 'downloads' => 'Downloads'],
    'access' => ['all' => 'Everybody', 'signed_in' => 'Anybody signed in', 'people' => 'Chosen people', 'users' => 'Users of the admin', 'link' => 'Only with an expiring link', 'buyers' => 'Buyers'],
    'no_file' => 'No file',
    'expired' => 'expired',
    'emails' => 'E-mail addresses',
    'days' => 'Valid for (days)',
    'privacy' => 'Documents (confirmations, links)',
    'readers' => ['read' => 'Read', 'link' => 'Expiring link', 'name' => 'Name', 'email' => 'E-mail address', 'note' => 'Note', 'language' => 'Language', 'when' => 'Time'],
    'expiry' => ['subject' => 'Documents that run out', 'text' => 'These documents run out soon, or already have. Upload a new version or change how long they are valid.', 'card' => 'Documents running out', 'note' => 'expired, or within 30 days'],
    'shop' => ['privacy' => 'Notices of new document versions'],
    'gaps' => ['product' => 'Product', 'type' => 'Document type', 'reason' => 'What is wrong', 'missing' => 'Missing', 'expired' => 'Expired'],
    'errors' => [
        'no_files' => 'Add at least one file and choose its language.',
        'same_language' => 'A version can have only one file in a language.',
    ],
];
