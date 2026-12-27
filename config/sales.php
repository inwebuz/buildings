<?php

return [
    // Longest hold, in days, counted from now.
    'reservation_days' => [
        'default' => 3,
        'manager' => 7,
        'sales_head' => 60,
    ],

    // Currencies offered in contracts and payments. Add 'USD' once the lawyer and the accountant agree.
    'contract_currencies' => ['UZS'],
    'payment_currencies' => ['UZS'],

    // Defaults of the contract form, not public promises.
    'instalment' => [
        'down_percent' => 30,
        'months' => 12,
        'max_months' => 60,
    ],

    // For how many days a published exchange rate may be used when there is no newer one.
    'rate_valid_days' => 10,
    'rate_url' => 'https://cbu.uz/ru/arkhiv-kursov-valyut/json/USD/',
];
