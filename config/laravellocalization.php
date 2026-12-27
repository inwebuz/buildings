<?php

return [
    'supportedLocales' => [
        'ru' => ['name' => 'Russian', 'script' => 'Cyrl', 'native' => 'Русский', 'regional' => 'ru_RU'],
        'uz' => ['name' => 'Uzbek', 'script' => 'Latn', 'native' => 'Oʻzbekcha', 'regional' => 'uz_UZ'],
        'en' => ['name' => 'English', 'script' => 'Latn', 'native' => 'English', 'regional' => 'en_US'],
    ],
    'hideDefaultLocaleInURL' => true,
    'useAcceptLanguageHeader' => false,
    'localesOrder' => ['ru', 'uz', 'en'],
    'localesMapping' => [],
    'utf8suffix' => '.UTF-8',
];
