<?php

declare(strict_types=1);

// Paying online: on the pages of the shop, the forms and the bookings.
return [
    'gateways' => [
        'barion' => 'Barion',
        'simplepay' => 'SimplePay (Bankkarte)',
        'stripe' => 'Stripe (Bankkarte)',
        'revolut' => 'Revolut (Karte, Apple Pay, Google Pay)',
        'paypal' => 'PayPal',
        'mollie' => 'Mollie (Karte, iDEAL, Bancontact und mehr)',
    ],
    'refunded' => 'Der Betrag wurde erstattet.',
    'next' => 'Weiter',
    'method' => 'Zahlungsart',
    'title' => 'Zahlung',
    'due' => 'Zu zahlen: :total.',
    'error' => 'Die Zahlungsseite ist gerade nicht erreichbar. Ihre Angaben sind gespeichert; bitte versuchen Sie es in einigen Minuten erneut.',
    'test' => 'Testmodus: Es findet keine echte Zahlung statt.',
    'button' => 'Jetzt bezahlen',
    'paid' => 'Zahlung erfolgreich, vielen Dank!',
    'id' => ':name, Transaktionsnummer: :id',
    'authorized' => 'Zahlung erfolgreich, vielen Dank! Die endgültige Bestätigung des Anbieters trifft in wenigen Minuten ein, wir senden Ihnen dazu eine E-Mail.',
    'processing' => 'Sie haben die Zahlung gestartet, wir warten auf die Bestätigung. Sobald sie eintrifft, erhalten Sie eine E-Mail; bitte zahlen Sie bis dahin nicht erneut.',
    'failed' => "Zahlung fehlgeschlagen.\n:name, Transaktionsnummer: :id\nBitte prüfen Sie Ihre Angaben. Sind alle korrekt, kann Ihnen die kartenausgebende Bank den Grund der Ablehnung nennen.",
    'cancelled' => 'Sie haben die Zahlung abgebrochen. Es wurde nichts abgebucht.',
    'expired' => 'Die Zeit für die Zahlung ist abgelaufen. Es wurde nichts abgebucht.',
    'unfinished' => 'Die Zahlung ist noch nicht abgeschlossen.',
    'simplepay_logo' => 'SimplePay-Zahlungsinformationen',
    // What the provider gets of a form or a booking.
    'data' => [
        'barion' => 'Bezeichnung und Betrag der Zahlung',
        'simplepay' => 'Name, E-Mail-Adresse, Kennung und Betrag der Zahlung',
        'stripe' => 'Bezeichnung und Betrag der Zahlung',
        'revolut' => 'Bezeichnung und Betrag der Zahlung',
        'paypal' => 'Bezeichnung und Betrag der Zahlung',
        'mollie' => 'Bezeichnung und Betrag der Zahlung',
    ],
    // Barion's and SimplePay's own required texts.
    'statements' => [
        'barion' => 'Sie bezahlen auf der Seite von Barion; Ihre Kartendaten erreichen uns nicht. Wir übermitteln Ihren Namen, Ihre E-Mail-Adresse und :data. Anbieter ist die Barion Payment Zrt., ein von der Ungarischen Nationalbank beaufsichtigtes Institut, Zulassungsnummer: H-EN-I-1064/2013.',
        'simplepay' => "Mit dem Start der Zahlung akzeptiere ich die Erklärung zur Datenübermittlung:\nIch nehme zur Kenntnis, dass die folgenden personenbezogenen Daten, die der Verantwortliche :company (:seat) in der Nutzerdatenbank von :site speichert, an die SimplePay Zrt. als Auftragsverarbeiter übermittelt werden: :data.\nArt und Zweck der Verarbeitung durch den Auftragsverarbeiter finden Sie in der Datenschutzerklärung von SimplePay: https://simplepay.hu/adatkezelesi-tajekoztatok/",
        'stripe' => 'Sie bezahlen auf der Seite von Stripe; Ihre Kartendaten erreichen uns nicht. Wir übermitteln Ihre E-Mail-Adresse und :data.',
        'revolut' => 'Du bezahlst auf der Seite von Revolut; deine Kartendaten erreichen uns nicht. Wir übermitteln deine E-Mail-Adresse sowie :data.',
        'paypal' => 'Du bezahlst auf der Seite von PayPal; deine Karten- und Kontodaten erreichen uns nicht. Wir übermitteln :data.',
        'mollie' => 'Du bezahlst auf der Seite von Mollie; deine Karten- und Kontodaten erreichen uns nicht. Wir übermitteln :data.',
    ],
];
