<?php

return [
    'required' => 'Заполните поле «:attribute».',
    'string' => 'Поле «:attribute» должно содержать текст.',
    'in' => 'Выберите допустимое значение поля «:attribute».',
    'enum' => 'Выберите допустимое значение поля «:attribute».',
    'integer' => 'Поле «:attribute» должно быть целым числом.',
    'numeric' => 'Поле «:attribute» должно быть числом.',
    'email' => 'Укажите корректный email.',
    'unique' => 'Такое значение поля «:attribute» уже есть.',
    'distinct' => 'Значение поля «:attribute» повторяется.',
    'regex' => 'Недопустимый формат поля «:attribute».',
    'alpha_dash' => 'Поле «:attribute» может содержать только буквы, цифры, дефис и подчёркивание.',
    'array' => 'Поле «:attribute» заполнено неверно.',
    'image' => 'Поле «:attribute» должно быть изображением.',
    'min' => [
        'numeric' => 'Поле «:attribute» должно быть не меньше :min.',
        'string' => 'Поле «:attribute» должно быть не короче :min символов.',
        'array' => 'Поле «:attribute»: нужно не меньше :min элементов.',
    ],
    'max' => [
        'numeric' => 'Поле «:attribute» должно быть не больше :max.',
        'string' => 'Поле «:attribute» не должно превышать :max символов.',
        'array' => 'Поле «:attribute»: не больше :max элементов.',
        'file' => 'Файл «:attribute» не должен превышать :max КБ.',
    ],
    'between' => ['numeric' => 'Поле «:attribute» должно быть от :min до :max.'],
];
