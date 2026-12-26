<?php

declare(strict_types=1);

return [
    'wrong_code' => 'The code does not match. Copy it exactly from the file.',
    'requirements_missing' => 'Fix the points marked in red first.',
    'failed' => 'The installation failed. The details of the error are in the site/storage/logs folder. After fixing it you can continue from here.',
    'finished' => 'The installation is complete. Log in with the account you have just created.',
    'not_writable_title' => 'The installer cannot write files',
    'not_writable_text' => 'The site folder, or the storage folder in it, is not writable. Set their permissions to 755 in the file manager of cPanel, then reload the page.',
    'database_errors' => [
        'access_denied' => 'The database refused the login. Check the username and the password, and that the user was added to the database.',
        'unknown_database' => 'There is no database with this name. In cPanel the name usually starts with the name of the account, for example account_cms.',
        'unreachable' => 'The database server cannot be reached at this address.',
        'old_version' => 'This is not MariaDB, or it is too old. MariaDB 10.11 or newer is needed.',
        'in_use' => 'There is already an installation or another system in this database. Create an empty database.',
        'other' => 'Could not connect to the database. Check the details.',
    ],
];
