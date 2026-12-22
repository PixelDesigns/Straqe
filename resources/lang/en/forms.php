<?php

declare(strict_types=1);

// What a visitor reads of a form, in English. The admin's texts stay in Hungarian (hu/forms.php).
return [
    'defaults' => [
        'submit' => 'Send',
        'success' => 'Thank you, we have received your message. We will reply soon.',
        'name' => 'Name',
        'email' => 'E-mail address',
        'message' => 'Message',
        'notify_subject' => 'New submission: {urlap}',
        'notify_body' => "A new submission arrived on the “{urlap}” form ({oldal}).\n\n{minden_mezo}",
        'confirm_subject' => 'We have received your message',
        'confirm_body' => 'Thank you, we have received your message and will reply soon.',
    ],
    'mail' => [
        'files' => 'Attached files (can be downloaded after signing in):',
        'open' => 'Open in the admin',
    ],
    'public' => [
        'no_room' => 'We cannot take more files right now. Please try later or send them by e-mail.',
        'trap' => 'Leave this field empty',
        'choose' => 'Choose…',
        'yes' => 'Yes',
        'invalid' => 'Please check the fields marked in red.',
        'too_many' => 'Too many submissions came from here. Please try again in a minute.',
        'file_limits' => ':types · at most :size MB',
        'captcha' => 'Please confirm that you are not a robot, then send again.',
        'last_name' => 'Last name',
        'next' => 'Next',
        'back' => 'Back',
        'step' => 'Step {n} of {total}',
        'first_name' => 'First name',
        'file_content' => 'The content of :attribute does not match the file type.',
    ],
];
