<?php

declare(strict_types=1);

return [
    'maintenance_title' => 'Maintenance',
    'maintenance_text' => 'The site is being updated. It will be back in a few minutes.',
    'errors' => [
        'check' => 'GitHub does not answer now. Try again later.',
        'download' => 'The download was interrupted. Try again, or upload the package from a file.',
        'no_release' => 'There is no newer version.',
        'development' => 'A development copy cannot be updated.',
        'upload' => 'The upload was interrupted. Choose the file again.',
        'disk' => 'A file could not be written. The server is probably out of space.',
        'not_a_zip' => 'This is not a valid zip file, or the upload was damaged.',
        'not_a_release' => 'This is not a release package of Straqe.',
        'unsigned' => 'The package is not signed. Run the release script on the computer that has the release key.',
        'bad_signature' => 'The signature of the package is not valid. It was not made with the release key, or it was changed.',
        'not_newer' => 'The version of the package is :version, which is not newer than the present one (:current).',
        'php' => 'This version needs PHP :version or newer. You can change it in cPanel.',
        'mariadb' => 'This version needs MariaDB :version or newer.',
        'damaged' => 'The package is damaged or was changed: :file',
        'not_ready' => 'The package has not been prepared. Upload it again.',
        'not_replaceable' => 'The system cannot replace the contents of this folder: :folder. Check the permissions. The site has not changed.',
    ],
];
