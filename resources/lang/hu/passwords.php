<?php

declare(strict_types=1);

// The texts must not reveal whether an e-mail address has an account, so
// "user" equals "token" (PasswordResetLinkResponse handles the request form).
return [
    'reset' => 'Az új jelszavadat elmentettük.',
    'sent' => 'Ha van fiók ezzel az e-mail-címmel, elküldtük rá a jelszó-visszaállító linket.',
    'throttled' => 'Nemrég már kértél linket. Várj egy kicsit, mielőtt újat kérsz.',
    'token' => 'Ez a jelszó-visszaállító link érvénytelen vagy lejárt.',
    'user' => 'Ez a jelszó-visszaállító link érvénytelen vagy lejárt.',
];
