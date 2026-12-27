<?php

declare(strict_types=1);

// Paying online: on the pages of the shop, the forms and the bookings.
return [
    'gateways' => [
        'barion' => 'Barion',
        'simplepay' => 'SimplePay (bank card)',
        'stripe' => 'Stripe (bank card)',
        'revolut' => 'Revolut (card, Apple Pay, Google Pay)',
        'paypal' => 'PayPal',
        'mollie' => 'Mollie (card, iDEAL, Bancontact and more)',
    ],
    'refunded' => 'The amount has been refunded.',
    'next' => 'Continue',
    'method' => 'Payment method',
    'title' => 'Payment',
    'due' => 'To pay: :total.',
    'error' => 'The payment page is not available right now. We have your details; please try again in a few minutes.',
    'test' => 'Test mode: no real payment is made.',
    'button' => 'Pay now',
    'paid' => 'Payment successful, thank you!',
    'id' => ':name, transaction ID: :id',
    'authorized' => 'Payment successful, thank you! The final confirmation of the provider arrives within a few minutes and we will send you an e-mail about it.',
    'processing' => 'You have started the payment and we are waiting for its confirmation. We will send you an e-mail when it arrives; please do not pay again until then.',
    'failed' => "Payment failed.\n:name, transaction ID: :id\nPlease check the details you entered. If they are all correct, the bank that issued your card can tell you why it was declined.",
    'cancelled' => 'You cancelled the payment. You have not been charged.',
    'expired' => 'The time for the payment has run out. You have not been charged.',
    'unfinished' => 'The payment is not complete yet.',
    'simplepay_logo' => 'SimplePay payment information',
    // What the provider gets of a form or a booking.
    'data' => [
        'barion' => 'the name and the amount of the payment',
        'simplepay' => 'name, e-mail address, ID and amount of the payment',
        'stripe' => 'the name and the amount of the payment',
        'revolut' => 'the name and the amount of the payment',
        'paypal' => 'the name and the amount of the payment',
        'mollie' => 'the name and the amount of the payment',
    ],
    // Barion's and SimplePay's own required texts.
    'statements' => [
        'barion' => 'You pay on the page of Barion; your card details never reach us. We pass on your name, your e-mail address and :data. The service is provided by Barion Payment Zrt., an institution supervised by the National Bank of Hungary, licence number: H-EN-I-1064/2013.',
        'simplepay' => "By starting the payment I accept the data transfer statement:\nI acknowledge the following personal data stored in the user account of the data controller :company (:seat) in the user database of :site will be handed over to SimplePay Plc. and is trusted as data processor. The data transferred by the data controller are the following: :data.\nThe nature and purpose of the data processing activity performed by the data processor in the SimplePay Privacy Policy can be found at the following link: https://simplepay.hu/adatkezelesi-tajekoztatok/",
        'stripe' => 'You pay on the page of Stripe; your card details never reach us. We pass on your e-mail address and :data.',
        'revolut' => 'You pay on the page of Revolut; your card details never reach us. We pass on your e-mail address and :data.',
        'paypal' => 'You pay on the page of PayPal; your card and account details never reach us. We pass on :data.',
        'mollie' => 'You pay on the page of Mollie; your card and account details never reach us. We pass on :data.',
    ],
];
