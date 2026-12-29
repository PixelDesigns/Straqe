<?php

declare(strict_types=1);

return [
    'filters' => [
        'too_many' => 'At most :max filters can be saved for a list. Delete one that is no longer needed.',
    ],
    'yes' => 'yes',
    'no' => 'no',
    'deleted' => '(deleted)',
    'title' => 'Title',
    'slug' => 'URL part',
    'parent' => 'Parent',
    'published_at' => 'Time of publishing',
    'expires_at' => 'Expiry',
    'expiry_redirect' => 'Address after expiry',
    'access_otherwise' => '“If not met” address',
    // Accounts of modules, in the display conditions.
    'accounts' => [
        'customer' => 'Customer of the shop',
    ],
    'expires_in_past' => 'The expiry has to be in the future.',
    'copy_title' => ':title (copy)',
    'replace_search' => 'text to find',
    'replace_with' => 'replacement',
    'replaced' => 'Replaced in :count entries.',
    'replace_locked' => 'Skipped because they are being edited: :titles.',
    'duplicated' => 'The copy is ready, as a draft.',

    'all_content' => 'All content',
    'all_entries' => 'Every permission for every content type (including those added later)',
    'all_terms' => 'Manage every category and tag (including those added later)',
    'taxonomies' => 'Categories and tags',
    'manage_terms' => 'Manage: :name',
    'actions' => [
        'view' => 'View',
        'create' => 'Create',
        'edit' => 'Edit own',
        'edit_others' => 'Edit the content of others',
        'publish' => 'Publish',
        'delete' => 'Delete',
    ],

    'saved' => 'Saved.',
    'saved_draft' => 'The draft was saved.',
    'saved_scheduled' => 'Saved, it appears at the time you set.',
    'bulk_publish' => 'Published.',
    'bulk_draft' => 'Turned into draft.',
    'pinned' => 'Pinned to the dashboard.',
    'unpinned' => 'Unpinned from the dashboard.',
    'bulk_noindex' => 'Hidden from search engines.',
    'bulk_index' => 'It can appear in search engines again.',
    'bulk_trash' => 'Moved to the trash.',
    'bulk_restore' => 'Restored, as a draft.',
    'bulk_delete' => 'Permanently deleted.',
    'revision_restored' => 'The earlier version was restored.',
    'term_saved' => 'Saved.',
    'term_deleted' => 'Deleted.',
    'reindex_started' => 'Rebuilding has started in the background. It will be ready in a few minutes.',

    'errors' => [
        'has_children' => 'There are other pages under “:title”. Move or delete those first.',
        'bad_parent' => 'This parent cannot be chosen.',
        'own_child' => 'A page cannot be placed under itself.',
        'long_path' => 'The full address is too long. Shorten the URL part.',
        'unknown_type' => 'The definition of the content type “:type” is missing or faulty.',
        'locked' => ':name is editing this entry right now, so it was not saved. You can take over from them.',
        'incomplete' => '“:title” cannot be published because a required field is missing. Open it and fill it in.',
    ],
    'menus' => [
        'added' => 'Added to the menu “:menu”.',
        'too_many' => 'A menu can have at most :max items.',
        'too_deep' => 'A menu can be at most :max levels deep.',
        'invalid_item' => 'The menu item “:label” is faulty: its target or label is missing.',
        'saved' => 'The menu was saved.',
    ],
];
