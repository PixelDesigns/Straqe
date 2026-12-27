<?php

declare(strict_types=1);

// Online payment in the admin.
return [
    'title' => 'Online payment',
    'problems' => [
        'twice' => 'Another online payment arrived for something that had already been paid or refunded. Look at it and give it back if needed.',
        'mismatch' => 'A different amount or currency arrived than what had to be paid. We did not mark it as paid. Check it at the provider.',
        'cancelled' => 'The payment arrived after it had been cancelled. Refund it, or talk to the customer.',
    ],
    'checked' => 'We asked the provider.',
    'refund_sent' => 'The refund has been started.',
    'saved' => 'The settings of online payment have been saved.',
    'not_subscribed' => 'Saved, but the provider could not be told where to send its notifications: :problems. Check the key and the test mode, then enter the key again.',
    'errors' => [
        'busy' => 'The system is working on this payment right now. Try again in a minute.',
        'refund_amount' => 'At most this much can be refunded: :amount.',
        'refund_digits' => 'You cannot pay with that many decimals in this currency.',
        'price' => 'The amount has to be a number with at most 4 decimals.',
    ],
    'fields' => [
        'payee' => 'e-mail address of the Barion wallet',
        'merchant' => 'merchant ID',
        'company' => 'company name',
        'seat' => 'registered office',
        'client' => 'Client ID',
        'secret' => 'secret key',
    ],
    'statuses' => [
        'pending' => 'Waiting for payment',
        'paid' => 'Paid',
        'refunded' => 'Refunded',
        'unpaid' => 'Not paid',
    ],
];
