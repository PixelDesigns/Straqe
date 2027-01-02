<?php

declare(strict_types=1);

// What the site keeps in a browser and which services get data (Core\Privacy\Disclosures), for the visitors.
return [
    'basis' => [
        'interest' => 'Berechtigtes Interesse (ohne Cookie und Kennung; abschaltbar)',
        'necessary' => 'Notwendig (ohne Einwilligung)',
        'statistics' => 'Einwilligung in Statistik',
        'marketing' => 'Einwilligung in Marketing',
        'action' => 'Auf eigene Handlung des Besuchers',
        'contract' => 'Vertragserfüllung, gesetzliche Pflicht',
    ],
    'tablet' => [
        'purpose' => 'Dass der Besucher ein iPad verwendet (sein Browser gibt sich als Mac aus). Nur dort, wo die Darstellung vom System abhängt.',
        'kept' => '1 Jahr',
    ],
    'theme' => [
        'purpose' => 'Merkt sich den hellen oder dunklen Modus, den der Besucher mit dem Schalter gewählt hat.',
        'kept' => 'bis der Besucher ihn löscht',
    ],
    'consent' => [
        'purpose' => 'Merkt sich die Auswahl zu den Cookies. Wenn du etwas akzeptiert hast, enthält es auch eine Zufallszahl, mit der sich die Einwilligung nachweisen lässt.',
        'kept' => '6 Monate',
    ],
    'ga4' => [
        'purpose' => 'Google Analytics: Besucherstatistik (Google Ireland Ltd.).',
        'kept' => 'höchstens 2 Jahre',
    ],
    'gtm' => [
        'purpose' => 'Google Tag Manager: lädt die darin eingestellten Mess- und Werbe-Tags (Google Ireland Ltd.).',
        'kept' => 'hängt von den Tags ab',
    ],
    'pixel' => [
        'purpose' => 'Meta Pixel: Messung und Ausrichtung von Werbung (Meta Platforms Ireland Ltd.).',
        'kept' => '3 Monate',
    ],
    'measured' => [
        'purpose' => 'Welche Einkäufe den Messcodes schon gemeldet wurden, damit keiner doppelt zählt.',
        'kept' => 'bis zum Widerruf der Einwilligung, höchstens 30 Einkäufe',
    ],
    'lead' => [
        'purpose' => 'Woher der Besucher kam (Kampagne, verweisende Seite), zusammen mit einem Formular oder einer Bestellung.',
        'kept' => 'bis der Browser geschlossen wird; die Werbe-Kennung 90 Tage',
    ],
    'popup' => [
        'purpose' => 'Der Tag, an dem ein Pop-up geschlossen wurde, damit es sich nicht wieder öffnet.',
        'kept' => 'nach der eingestellten Häufigkeit',
    ],
    'cart' => [
        'purpose' => 'Die Nummer des Warenkorbs und die Anzahl der Artikel darin.',
        'kept' => '30 Tage',
    ],
    'customer' => [
        'purpose' => 'Die Sitzung des angemeldeten Kunden.',
        'kept' => '30 Tage',
    ],
    'captcha' => [
        'purpose' => 'Hält Roboter von den Formularen fern; wird erst geladen, wenn der Besucher das Formular benutzt.',
        'kept' => 'nach Angabe des Anbieters',
    ],
    'newsletter' => [
        'purpose' => 'Verwaltung der Newsletter-Abonnenten: Name und E-Mail-Adresse.',
        'kept' => 'bis zur Abmeldung',
    ],
    'payment' => [
        'purpose' => 'Online-Zahlung: Betrag der Bestellung, Name, E-Mail-Adresse und Rechnungsadresse des Kunden.',
        'kept' => 'nach Angabe des Anbieters',
    ],
    'invoice' => [
        'purpose' => 'Ausstellen der Rechnung: Name, Adresse und Steuernummer des Kunden und die Positionen der Bestellung.',
        'kept' => '8 Jahre (Buchführungspflicht)',
    ],
    'pickup' => [
        'purpose' => 'Auswahl der Abholstation und Zustellung des Pakets: Name, Adresse, Telefonnummer, E-Mail-Adresse. Die Karte des Anbieters wird erst beim Anklicken geladen.',
        'kept' => 'nach Angabe des Anbieters',
    ],
    'video' => [
        'purpose' => 'Abspielen eines Videos von YouTube, Vimeo, TikTok, Facebook oder Instagram; wird erst beim Klick auf die Wiedergabetaste geladen.',
        'kept' => 'nach Angabe des Anbieters',
    ],
    'podcast' => [
        'purpose' => 'Abspielen eines Podcasts; wird erst beim Klick auf „Player laden“ geladen.',
        'kept' => 'nach Angabe des Anbieters',
    ],
    'background_video' => [
        'purpose' => 'Ein YouTube-Video als Hintergrund eines Seitenabschnitts; wird erst nach Zustimmung zu Marketing-Cookies oder beim Klick auf die Wiedergabetaste geladen.',
        'kept' => 'nach Angabe des Anbieters',
    ],
    'map' => [
        'purpose' => 'Anzeige einer Karte von Google oder OpenStreetMap; wird erst beim Klick auf „Karte laden“ geladen.',
        'kept' => 'nach Angabe des Anbieters',
    ],
    'password' => [
        'purpose' => 'Merkt sich, dass eine passwortgeschützte Seite geöffnet wurde.',
        'kept' => 'bis der Browser geschlossen wird',
    ],
    'kept' => 'Gespeichert für',
    'why' => 'Wann es gesetzt wird',
    'open' => 'Cookie-Einstellungen öffnen',
    'scopes' => ['all' => 'Cookies und externe Dienste', 'storage' => 'Nur die Cookies'],
    'groups' => ['storage' => 'Cookies und der Speicher des Browsers', 'services' => 'Externe Dienste', 'own' => 'Eigene Messung, ohne Cookies'],
    'clarity' => [
        'purpose' => 'Microsoft Clarity: wie Besucher die Seite benutzen, mit Heatmaps und Sitzungsaufzeichnungen (Microsoft).',
        'kept' => 'nach Angabe des Anbieters, meist 1 Jahr',
    ],
    'hotjar' => [
        'purpose' => 'Hotjar / Contentsquare: wie Besucher die Seite benutzen, mit Heatmaps und Sitzungsaufzeichnungen (Contentsquare).',
        'kept' => 'nach Angabe des Anbieters, meist 1 Jahr',
    ],
    'tiktok' => [
        'purpose' => 'TikTok Pixel: Messung und Ausrichtung von Werbung (TikTok).',
        'kept' => '13 Monate ab der letzten Verwendung',
    ],
    'linkedin' => [
        'purpose' => 'LinkedIn Insight Tag: Messung und Ausrichtung von Werbung (LinkedIn).',
        'kept' => 'von 7 Tagen bis 1 Jahr',
    ],
    'custom' => [
        'name' => 'Weiterer Messcode',
        'purpose' => 'Der eigene Mess- oder Werbecode der Website.',
        'kept' => 'nach Angabe des Anbieters',
    ],
    'events' => ['all' => 'alles akzeptiert', 'some' => 'teilweise akzeptiert', 'refused' => 'abgelehnt', 'withdrawn' => 'widerrufen'],
    // The columns of the consents' list (ConsentLog).
    'log' => ['Zeitpunkt', 'Nummer', 'Frühere Nummer', 'Auswahl', 'Statistik', 'Marketing', 'Sprache', 'Version', 'Titel des Banners', 'Text des Banners', 'Wofür gefragt wurde', 'Aufgeführte Cookies'],
    'visits' => [
        'name' => 'Eigene Besuchszählung',
        'purpose' => 'Wie oft jede Seite geöffnet wurde und woher die Besucher kamen. Es entstehen nur Tagessummen: kein Cookie, keine Kennung des Besuchers, die IP-Adresse wird nicht gespeichert.',
        'kept' => '25 Monate',
    ],
    'visits_off' => [
        'purpose' => 'Merkt sich, dass der Besucher die eigene Zählung abgeschaltet hat.',
        'kept' => 'bis der Besucher sie wieder einschaltet',
        'do' => 'Meine Besuche nicht zählen',
        'undo' => 'Deine Besuche werden nicht gezählt. Wieder einschalten',
    ],
];
