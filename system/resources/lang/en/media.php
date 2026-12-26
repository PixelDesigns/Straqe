<?php

declare(strict_types=1);

return [
    'usage_blocks' => 'Builder content',
    'usage_variants' => 'Product variants',
    'errors' => [
        'type_not_allowed' => '“:name”: this type of file cannot be uploaded. You can change the allowed types on the Settings → Media library page.',
        'developer_only' => 'Only a developer can upload SVG and font files.',
        'empty' => '“:name” is an empty file.',
        'too_big' => '“:name” is larger than :max MB.',
        'content_mismatch' => 'The file is :type only by its name, not by its content. It was not uploaded.',
        'upload_lost' => 'The upload was interrupted. Try again.',
        'upload_broken' => 'A part of the upload was lost. Try again.',
        'too_many_pixels' => 'The image is too large: it can have at most :max megapixels.',
        'disk' => 'The file could not be written to the server. It may be out of space.',
        'replace_kind' => 'It can only be replaced with a file of the same kind (an image with an image, a document with a document).',
        'missing' => 'This file has been deleted in the meantime.',
        'folder_missing' => 'This folder has been deleted in the meantime.',
        'own_folder' => 'A folder cannot be moved into itself or into its own subfolder.',
        'folder_depth' => 'Folders can be at most :max levels deep.',
        'in_use' => ':count entries use this file. If you delete it, it will be missing there.',
    ],
];
