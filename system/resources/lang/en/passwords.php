<?php

declare(strict_types=1);

// The texts must not reveal whether an e-mail address has an account, so
// "user" equals "token" (PasswordResetLinkResponse handles the request form).
return [
    'reset' => 'Your new password was saved.',
    'sent' => 'If there is an account with this e-mail address, we have sent it a password reset link.',
    'throttled' => 'You have asked for a link recently. Wait a little before asking for another.',
    'token' => 'This password reset link is invalid or has expired.',
    'user' => 'This password reset link is invalid or has expired.',
];
