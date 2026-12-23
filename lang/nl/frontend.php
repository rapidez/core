<?php

return [
    'cart' => [
        'add'    => 'toegevoegd aan de winkelwagen.',
        'remove' => 'verwijderd van de winkelwagen.',
        'coupon' => [
            'applied' => 'Kortingscode succesvol toegepast!',
        ],
    ],
    'errors' => [
        'wrong'           => 'Er ging iets fout, probeer het opnieuw.',
        'session_expired' => 'Je sessie is verlopen, log opnieuw in.',
        'cart_expired'    => 'Je winkelwagen is verlopen, voeg de producten opnieuw toe.',
        'file_too_large'  => 'Het bestand is te groot. De maximale bestandsgrootte is :size MB.',
    ],
    'checkout' => [
        'no_shipping_method' => 'Geen verzendmethode geselecteerd.',
        'no_payment_method'  => 'Geen betaalmethode geselecteerd.',
    ],
    'account' => [
        'password_mismatch' => 'De wachtwoorden komen niet overeen.',
        'email_password'    => 'Je hebt geen email of wachtwoord opgegeven.',
        'email'             => 'Een email adres is verplicht.',
        'login_failed'      => 'Het gegeven e-mailadres en wachtwoord komen niet overeen.',
    ],

    'asc'       => 'oplopend',
    'desc'      => 'aflopend',
    'relevance' => 'Relevantie',
    'all'       => 'Alles',
    'price'     => 'Prijs',

    'search' => [
        'title' => 'Zoeken naar',
    ],

    'sorting' => [
        'created_at' => [
            'asc'  => 'Oudste',
            'desc' => 'Nieuwste',
        ],
        'name' => [
            'asc'  => 'Naam A-Z',
            'desc' => 'Naam Z-A',
        ],
    ],
];
