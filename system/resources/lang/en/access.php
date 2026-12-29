<?php

declare(strict_types=1);

return [
    'steps' => [
        'active' => 'The account is active.',
        'invited' => 'They have not accepted the invitation yet, so they cannot log in.',
        'disabled' => 'The account is disabled, so they cannot log in.',
        'ended' => 'Their access has ended, the last day was: :day.',
        'given' => 'They were given this right personally: “:right”.',
        'taken' => 'This right was taken from them personally: “:right”.',
        'limited' => 'They may only edit the chosen contents, but this right reaches the whole site: “:right”.',
        'two_factor' => 'Their role requires two-factor authentication, but they have not set it up yet. Until then they only see the setup page.',
        'everyone' => 'Every logged-in user sees this.',
        'developer' => 'Their role is “:role”: the developer has access to everything.',
        'has_right' => 'The role “:role” has this permission: “:right”.',
        'has_group' => 'The role “:role” was given the whole group of permissions, which includes: “:right”.',
        'no_right' => 'The role “:role” does not have this permission: “:right”.',
        'developer_only' => 'Only the developer has this permission: “:right”.',
        'module_off' => 'The module “:name” is turned off, so nobody sees it.',
    ],
    'advice' => [
        'module' => 'Turn on the module on the Development → Modules page.',
        'invited' => 'Resend the invitation on the Users page.',
        'disabled' => 'Enable the account on the Users page.',
        'ended' => 'Give a later day when you edit the user.',
        'person' => 'Look at Users → Personal rights.',
        'two_factor' => 'They have to go through the setup at their next login.',
        'role' => 'Give the role “:role” this permission: “:right”, or give the user another role.',
        'developer_only' => 'This permission cannot be given to a role, only the Developer role has it.',
    ],
];
