<?php

// Contacts shown on the public site. Empty values are hidden.
return [
    'phone' => env('SITE_PHONE'),
    'email' => env('SITE_EMAIL'),
    'address' => ['ru' => env('SITE_ADDRESS_RU'), 'uz' => env('SITE_ADDRESS_UZ'), 'en' => env('SITE_ADDRESS_EN')],
];
