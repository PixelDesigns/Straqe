<?php

declare(strict_types=1);

// Was ein Besucher von einem Formular liest, auf Deutsch.
return [
    'defaults' => [
        'submit' => 'Senden',
        'success' => 'Vielen Dank, wir haben Ihre Nachricht erhalten und antworten bald.',
        'name' => 'Name',
        'email' => 'E-Mail-Adresse',
        'message' => 'Nachricht',
        'notify_subject' => 'Neue Einsendung: {urlap}',
        'notify_body' => "Eine neue Einsendung ist über das Formular „{urlap}“ eingegangen ({oldal}).\n\n{minden_mezo}",
        'confirm_subject' => 'Wir haben Ihre Nachricht erhalten',
        'confirm_body' => 'Vielen Dank, wir haben Ihre Nachricht erhalten und antworten bald.',
    ],
    'mail' => [
        'files' => 'Angehängte Dateien (nach der Anmeldung herunterladbar):',
        'open' => 'Im Admin öffnen',
    ],
    'public' => [
        'no_room' => 'Wir können gerade keine weiteren Dateien annehmen. Bitte versuchen Sie es später oder senden Sie sie per E-Mail.',
        'pay_off' => 'Die Online-Zahlung ist gerade nicht verfügbar. Bitte versuchen Sie es später.',
        'pay_choose' => 'Bitte wählen Sie eine Zahlungsart.',
        'trap' => 'Dieses Feld leer lassen',
        'choose' => 'Bitte wählen…',
        'yes' => 'Ja',
        'invalid' => 'Bitte prüfen Sie die rot markierten Felder.',
        'too_many' => 'Von hier kamen zu viele Einsendungen. Bitte versuchen Sie es in einer Minute erneut.',
        'file_limits' => ':types · höchstens :size MB',
        'captcha' => 'Bitte bestätigen Sie, dass Sie kein Roboter sind, und senden Sie erneut.',
        'last_name' => 'Nachname',
        'next' => 'Weiter',
        'back' => 'Zurück',
        'step' => 'Schritt {n} von {total}',
        'first_name' => 'Vorname',
        'file_content' => 'Der Inhalt von :attribute passt nicht zum Dateityp.',
    ],
];
